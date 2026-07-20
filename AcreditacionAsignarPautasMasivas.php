<?php











if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli) {
    die('Error: no se encontró la conexión $conn_acreditacion en DB/conexion.php');
}
if (!$dbPrincipal instanceof mysqli) {
    die('Error: no se encontró la conexión $conn en DB/conexion.php');
}

if (empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}




function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function entero($valor, int $default = 0): int { return is_numeric($valor) ? (int)$valor : $default; }
function decimalValor($valor, ?float $default = null): ?float
{
    if ($valor === null || $valor === '') { return $default; }
    $valor = str_replace(',', '.', (string)$valor);
    return is_numeric($valor) ? (float)$valor : $default;
}
function validarCsrf(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}
function bindParams(mysqli_stmt $stmt, string $types, array $params): bool
{
    if ($types === '') { return true; }
    $refs = [];
    foreach ($params as $k => $v) { $refs[$k] = &$params[$k]; }
    return $stmt->bind_param($types, ...$refs);
}
function existeTabla(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) { return false; }
    $tablaEsc = $db->real_escape_string($tabla);
    $res = $db->query("SHOW TABLES LIKE '{$tablaEsc}'");
    return $res && $res->num_rows > 0;
}
function columnasTabla(mysqli $db, string $tabla): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !existeTabla($db, $tabla)) { return []; }
    $cols = [];
    $res = $db->query("SHOW COLUMNS FROM `{$tabla}`");
    if ($res) {
        while ($row = $res->fetch_assoc()) { $cols[] = $row['Field']; }
    }
    return $cols;
}
function existeColumna(mysqli $db, string $tabla, string $col): bool
{
    return in_array($col, columnasTabla($db, $tabla), true);
}
function columnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
    $cols = columnasTabla($db, $tabla);
    foreach ($posibles as $c) {
        if (in_array($c, $cols, true)) { return $c; }
    }
    return null;
}
function nullableInt(int $v): ?int { return $v > 0 ? $v : null; }
function fechaCorta(?string $fecha): string
{
    if (!$fecha) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y', $ts) : '-';
}
function fechaHoraChile(?string $fecha): string
{
    if (!$fecha) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y H:i', $ts) : '-';
}
function cortarTexto($texto, int $largo = 100): string
{
    $texto = trim((string)$texto);
    if ($texto === '') { return ''; }
    if (function_exists('mb_strimwidth')) { return mb_strimwidth($texto, 0, $largo, '...', 'UTF-8'); }
    return strlen($texto) > $largo ? substr($texto, 0, $largo - 3) . '...' : $texto;
}

if (!function_exists('usuarioTienePermiso')) {
    function usuarioTienePermiso($menu_item, $componente = null): bool
    {
        $menu_permissions = $_SESSION['menu_permissions'] ?? [];
        if ($componente !== null) {
            return isset($menu_permissions[$menu_item]) && in_array($componente, (array)$menu_permissions[$menu_item], true);
        }
        return isset($menu_permissions[$menu_item]);
    }
}
function tienePermisoAcreditacion(?string $componente = null): bool
{
    $modulos = ['Acreditación', 'Acreditacion', 'Acreditación APS', 'Acreditacion APS', 'Calidad y Acreditación'];
    foreach ($modulos as $modulo) {
        if ($componente === null && usuarioTienePermiso($modulo)) { return true; }
        if ($componente !== null && usuarioTienePermiso($modulo, $componente)) { return true; }
    }
    return false;
}
function registrarAuditoriaAcreditacion(mysqli $db, int $usuarioId, string $accion, string $tabla, ?int $registroId, string $detalle): void
{
    if (!existeTabla($db, 'acreditacion_auditoria')) { return; }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $sql = "INSERT INTO acreditacion_auditoria (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
            VALUES (?, 'Asignación Masiva de Pautas', ?, ?, ?, ?, ?, NOW())";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('ississ', $usuarioId, $accion, $tabla, $registroId, $detalle, $ip);
        $stmt->execute();
        $stmt->close();
    }
}




function asegurarTablasAsignacionMasiva(mysqli $db): array
{
    $errores = [];

    $queries = [];

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumentos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pauta_id INT NULL,
        caracteristica_id INT NULL,
        elemento_id INT NULL,
        punto_verificacion_id INT NULL,
        tipo_instrumento ENUM('digital','consolidado_excel','mixto','induccion') NOT NULL DEFAULT 'digital',
        codigo VARCHAR(80) NOT NULL,
        nombre VARCHAR(255) NOT NULL,
        descripcion TEXT NULL,
        origen_documento VARCHAR(255) NULL,
        fecha_creacion_pauta DATE NULL,
        fecha_proxima_revision DATE NULL,
        tiempo_estimado_minutos INT UNSIGNED NOT NULL DEFAULT 15,
        plazo_cumplimiento_dias INT UNSIGNED NOT NULL DEFAULT 5,
        tipo_sujeto_evaluado ENUM('funcionario','paciente','unidad','documento') NOT NULL DEFAULT 'funcionario',
        requiere_rut_paciente TINYINT(1) NOT NULL DEFAULT 0,
        requiere_firma TINYINT(1) NULL DEFAULT NULL,
        modalidad_pauta ENUM('observacion_responsable','autoaplicada','curso_induccion') NOT NULL DEFAULT 'observacion_responsable',
        asignacion_masiva_habilitada TINYINT(1) NOT NULL DEFAULT 0,
        requiere_respuesta_individual TINYINT(1) NOT NULL DEFAULT 0,
        puntaje_aprobacion DECIMAL(5,2) NULL DEFAULT NULL,
        version VARCHAR(50) NULL DEFAULT '1.0',
        umbral_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 75.00,
        estado ENUM('borrador','vigente','inactivo') NOT NULL DEFAULT 'borrador',
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_codigo (codigo),
        INDEX idx_modalidad (modalidad_pauta),
        INDEX idx_estado (estado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        criterio TEXT NOT NULL,
        ayuda TEXT NULL,
        obligatorio TINYINT(1) NOT NULL DEFAULT 1,
        requiere_fecha TINYINT(1) NOT NULL DEFAULT 0,
        tipo_respuesta ENUM('cumple_no_cumple','si_no','valor_numerico') NOT NULL DEFAULT 'cumple_no_cumple',
        activo TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_asignaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        establecimiento_id INT NULL,
        punto_verificacion_id INT NULL,
        unidad_evaluada VARCHAR(180) NULL,
        asignado_a_usuario_id INT NOT NULL,
        asignado_por INT NOT NULL,
        fecha_asignacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fecha_inicio DATE NULL,
        fecha_limite DATE NULL,
        instrucciones TEXT NULL,
        modalidad_asignacion ENUM('responsable_aplica','autoaplicada','curso_induccion') NOT NULL DEFAULT 'responsable_aplica',
        asignacion_lote_id VARCHAR(40) NULL,
        asignado_como ENUM('aplicador','respondiente') NOT NULL DEFAULT 'aplicador',
        requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0,
        observacion_resultado TEXT NULL,
        estado ENUM('pendiente','en_proceso','finalizada','vencida','anulada') NOT NULL DEFAULT 'pendiente',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_asignado (asignado_a_usuario_id),
        INDEX idx_lote (asignacion_lote_id),
        INDEX idx_modalidad (modalidad_asignacion),
        INDEX idx_estado (estado),
        INDEX idx_fecha_limite (fecha_limite)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_aplicaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        asignacion_id INT NULL,
        instrumento_id INT NOT NULL,
        establecimiento_id INT NOT NULL DEFAULT 0,
        unidad_evaluada VARCHAR(180) NOT NULL DEFAULT '',
        fecha_observacion DATE NOT NULL,
        rut_paciente VARCHAR(15) NULL,
        nombre_paciente VARCHAR(180) NULL,
        rut_funcionario_observado VARCHAR(15) NULL,
        funcionario_observado VARCHAR(180) NULL,
        aplicado_por INT NULL,
        fecha_inicio DATETIME NULL,
        fecha_cierre DATETIME NULL,
        porcentaje_cumplimiento DECIMAL(7,2) NULL,
        puntaje_obtenido DECIMAL(7,2) NULL,
        estado ENUM('pendiente','en_proceso','finalizada','anulada') NOT NULL DEFAULT 'pendiente',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_asignacion (asignacion_id),
        INDEX idx_instrumento (instrumento_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_respuestas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        aplicacion_id INT NOT NULL,
        item_id INT NOT NULL,
        respuesta ENUM('pendiente','cumple','no_cumple','no_aplica') NOT NULL DEFAULT 'pendiente',
        valor_numerico DECIMAL(10,2) NULL,
        observacion TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL DEFAULT NULL,
        INDEX idx_aplicacion (aplicacion_id),
        INDEX idx_item (item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    foreach ($queries as $sql) {
        if (!$db->query($sql)) { $errores[] = $db->error; }
    }

    $alters = [
        ['acreditacion_observacion_instrumentos', 'modalidad_pauta', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN modalidad_pauta ENUM('observacion_responsable','autoaplicada','curso_induccion') NOT NULL DEFAULT 'observacion_responsable' AFTER requiere_firma"],
        ['acreditacion_observacion_instrumentos', 'asignacion_masiva_habilitada', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN asignacion_masiva_habilitada TINYINT(1) NOT NULL DEFAULT 0 AFTER modalidad_pauta"],
        ['acreditacion_observacion_instrumentos', 'requiere_respuesta_individual', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN requiere_respuesta_individual TINYINT(1) NOT NULL DEFAULT 0 AFTER asignacion_masiva_habilitada"],
        ['acreditacion_observacion_instrumentos', 'puntaje_aprobacion', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN puntaje_aprobacion DECIMAL(5,2) NULL DEFAULT NULL AFTER requiere_respuesta_individual"],

        ['acreditacion_observacion_asignaciones', 'modalidad_asignacion', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN modalidad_asignacion ENUM('responsable_aplica','autoaplicada','curso_induccion') NOT NULL DEFAULT 'responsable_aplica' AFTER instrucciones"],
        ['acreditacion_observacion_asignaciones', 'asignacion_lote_id', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN asignacion_lote_id VARCHAR(40) NULL AFTER modalidad_asignacion"],
        ['acreditacion_observacion_asignaciones', 'asignado_como', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN asignado_como ENUM('aplicador','respondiente') NOT NULL DEFAULT 'aplicador' AFTER asignacion_lote_id"],
        ['acreditacion_observacion_asignaciones', 'requiere_respuesta_personal', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0 AFTER asignado_como"],
        ['acreditacion_observacion_asignaciones', 'observacion_resultado', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN observacion_resultado TEXT NULL AFTER requiere_respuesta_personal"],

        ['acreditacion_observacion_aplicaciones', 'porcentaje_cumplimiento', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN porcentaje_cumplimiento DECIMAL(7,2) NULL AFTER fecha_cierre"],
        ['acreditacion_observacion_aplicaciones', 'puntaje_obtenido', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN puntaje_obtenido DECIMAL(7,2) NULL AFTER porcentaje_cumplimiento"],

        ['acreditacion_observacion_respuestas', 'valor_numerico', "ALTER TABLE acreditacion_observacion_respuestas ADD COLUMN valor_numerico DECIMAL(10,2) NULL AFTER respuesta"],
        ['acreditacion_observacion_respuestas', 'updated_at', "ALTER TABLE acreditacion_observacion_respuestas ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at"],
    ];

    foreach ($alters as [$tabla, $columna, $sql]) {
        if (existeTabla($db, $tabla) && !existeColumna($db, $tabla, $columna)) {
            if (!$db->query($sql)) { $errores[] = $db->error; }
        }
    }

    return $errores;
}




function obtenerUsuariosAsignables(mysqli $db): array
{
    if (!existeTabla($db, 'usuarios')) { return []; }
    $idCol = columnaDisponible($db, 'usuarios', ['id_usuario','id','usuario_id']);
    if ($idCol === null) { return []; }

    $nombreCol = columnaDisponible($db, 'usuarios', ['nombre_completo','nombre','nombres','usuario','username']);
    $apellidoCol = columnaDisponible($db, 'usuarios', ['apellido','apellidos']);
    $correoCol = columnaDisponible($db, 'usuarios', ['correo','email','correo_electronico']);
    $activoCol = columnaDisponible($db, 'usuarios', ['activo','estado','habilitado']);

    $partesNombre = [];
    if ($nombreCol) { $partesNombre[] = "COALESCE(NULLIF(`{$nombreCol}`,''),'')"; }
    if ($apellidoCol) { $partesNombre[] = "COALESCE(NULLIF(`{$apellidoCol}`,''),'')"; }
    $exprNombre = !empty($partesNombre) ? "TRIM(CONCAT_WS(' ', " . implode(',', $partesNombre) . "))" : "CAST(`{$idCol}` AS CHAR)";
    if ($correoCol) { $exprNombre = "TRIM(CONCAT_WS(' · ', NULLIF({$exprNombre},''), NULLIF(`{$correoCol}`,'')))"; }

    $where = '';
    if ($activoCol) {
        $where = "WHERE (`{$activoCol}` IN (1, '1', 'activo', 'Activo', 'ACTIVO', 'habilitado', 'Habilitado') OR `{$activoCol}` IS NULL)";
    }

    $usuarios = [];
    $sql = "SELECT `{$idCol}` AS id, {$exprNombre} AS nombre FROM usuarios {$where} ORDER BY nombre ASC LIMIT 1500";
    if ($res = $db->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $id = (int)($r['id'] ?? 0);
            $nombre = trim((string)($r['nombre'] ?? ''));
            if ($id > 0) { $usuarios[] = ['id' => $id, 'nombre' => $nombre !== '' ? $nombre : 'Usuario ID '.$id]; }
        }
    }
    return $usuarios;
}

function obtenerEstablecimientosAsignables(mysqli $db): array
{
    $tabla = existeTabla($db, 'establecimientos') ? 'establecimientos' : (existeTabla($db, 'establecimiento') ? 'establecimiento' : '');
    if ($tabla === '') { return []; }
    $idCol = columnaDisponible($db, $tabla, ['id','id_establecimiento','establecimiento_id']);
    $nombreCol = columnaDisponible($db, $tabla, ['nombre','nombre_establecimiento','establecimiento','descripcion']);
    if ($idCol === null || $nombreCol === null) { return []; }

    $actCol = columnaDisponible($db, $tabla, ['activo','estado','habilitado']);
    $where = $actCol ? "WHERE (`{$actCol}` IN (1, '1', 'activo', 'Activo', 'ACTIVO', 'habilitado', 'Habilitado') OR `{$actCol}` IS NULL)" : '';
    $items = [];
    $sql = "SELECT `{$idCol}` AS id, `{$nombreCol}` AS nombre FROM `{$tabla}` {$where} ORDER BY `{$nombreCol}` ASC LIMIT 300";
    if ($res = $db->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $id = (int)($r['id'] ?? 0);
            $nombre = trim((string)($r['nombre'] ?? ''));
            if ($id > 0) { $items[] = ['id' => $id, 'nombre' => $nombre !== '' ? $nombre : 'Establecimiento ID '.$id]; }
        }
    }
    return $items;
}

function mapaPorId(array $items): array
{
    $map = [];
    foreach ($items as $it) {
        $id = (int)($it['id'] ?? 0);
        if ($id > 0) { $map[$id] = (string)($it['nombre'] ?? ('ID '.$id)); }
    }
    return $map;
}

function obtenerPautas(mysqli $db): array
{
    if (!existeTabla($db, 'acreditacion_observacion_instrumentos')) { return []; }
    $sql = "SELECT i.*,
                   COALESCE(it.total_items,0) AS total_items,
                   COALESCE(a.total_asignaciones,0) AS total_asignaciones,
                   COALESCE(a.total_pendientes,0) AS total_pendientes,
                   COALESCE(a.total_finalizadas,0) AS total_finalizadas
            FROM acreditacion_observacion_instrumentos i
            LEFT JOIN (
                SELECT instrumento_id, COUNT(*) AS total_items
                FROM acreditacion_observacion_items
                WHERE activo = 1
                GROUP BY instrumento_id
            ) it ON it.instrumento_id = i.id
            LEFT JOIN (
                SELECT instrumento_id,
                       COUNT(*) AS total_asignaciones,
                       SUM(CASE WHEN estado IN ('pendiente','en_proceso','vencida') THEN 1 ELSE 0 END) AS total_pendientes,
                       SUM(CASE WHEN estado = 'finalizada' THEN 1 ELSE 0 END) AS total_finalizadas
                FROM acreditacion_observacion_asignaciones
                WHERE estado <> 'anulada'
                GROUP BY instrumento_id
            ) a ON a.instrumento_id = i.id
            ORDER BY FIELD(i.estado,'vigente','borrador','inactivo'), i.codigo ASC, i.nombre ASC";
    $items = [];
    if ($res = $db->query($sql)) {
        while ($r = $res->fetch_assoc()) { $items[] = $r; }
    }
    return $items;
}

function obtenerPuntos(mysqli $db): array
{
    if (!existeTabla($db, 'acreditacion_puntos_verificacion')) { return []; }
    $sql = "SELECT id, codigo, nombre FROM acreditacion_puntos_verificacion ORDER BY codigo, nombre";
    $items = [];
    if ($res = $db->query($sql)) {
        while ($r = $res->fetch_assoc()) { $items[] = $r; }
    }
    return $items;
}

function textoModalidadPauta(string $m): string
{
    $map = [
        'observacion_responsable' => 'Responsable aplica',
        'autoaplicada' => 'Autoaplicada',
        'curso_induccion' => 'Curso / Inducción',
    ];
    return $map[$m] ?? $m;
}
function textoModalidadAsignacion(string $m): string
{
    $map = [
        'responsable_aplica' => 'Responsable aplica',
        'autoaplicada' => 'Autoaplicada',
        'curso_induccion' => 'Curso / Inducción',
    ];
    return $map[$m] ?? $m;
}
function badgeEstado(string $estado): string
{
    $map = [
        'pendiente' => 'warning',
        'en_proceso' => 'primary',
        'finalizada' => 'success',
        'vencida' => 'danger',
        'anulada' => 'secondary',
    ];
    $c = $map[$estado] ?? 'secondary';
    return '<span class="badge rounded-pill bg-'.$c.'-subtle text-'.$c.'-emphasis border border-'.$c.'-subtle">'.h($estado).'</span>';
}

function actualizarModalidadPauta(mysqli $db, array $data): array
{
    $id = entero($data['instrumento_id'] ?? 0);
    $modalidad = limpiar($data['modalidad_pauta'] ?? 'observacion_responsable');
    $puntaje = decimalValor($data['puntaje_aprobacion'] ?? null, null);
    $masiva = isset($data['asignacion_masiva_habilitada']) ? 1 : 0;
    $individual = isset($data['requiere_respuesta_individual']) ? 1 : 0;

    if (!in_array($modalidad, ['observacion_responsable','autoaplicada','curso_induccion'], true)) {
        $modalidad = 'observacion_responsable';
    }

    if ($modalidad === 'autoaplicada' || $modalidad === 'curso_induccion') {
        $masiva = 1;
        $individual = 1;
    }

    if ($id <= 0) { return ['ok'=>false, 'mensaje'=>'Pauta inválida.']; }

    $sql = "UPDATE acreditacion_observacion_instrumentos
            SET modalidad_pauta = ?, asignacion_masiva_habilitada = ?, requiere_respuesta_individual = ?,
                puntaje_aprobacion = ?, updated_at = NOW()
            WHERE id = ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) { return ['ok'=>false, 'mensaje'=>'Error preparando actualización: '.$db->error]; }
    bindParams($stmt, 'siidi', [$modalidad, $masiva, $individual, $puntaje, $id]);
    $ok = $stmt->execute();
    $msg = $stmt->error;
    $stmt->close();
    return $ok ? ['ok'=>true, 'mensaje'=>'Modalidad actualizada correctamente.'] : ['ok'=>false, 'mensaje'=>'No fue posible actualizar: '.$msg];
}

function asignarMasivo(mysqli $db, array $data, int $usuarioId): array
{
    $instrumentoId = entero($data['instrumento_id'] ?? 0);
    $modalidad = limpiar($data['modalidad_asignacion'] ?? 'responsable_aplica');
    $establecimientoId = entero($data['establecimiento_id'] ?? 0);
    $puntoId = entero($data['punto_verificacion_id'] ?? 0);
    $unidad = limpiar($data['unidad_evaluada'] ?? '');
    $fechaInicio = limpiar($data['fecha_inicio'] ?? date('Y-m-d'));
    $fechaLimite = limpiar($data['fecha_limite'] ?? '');
    $instrucciones = limpiar($data['instrucciones'] ?? '');

    $usuarios = $_POST['usuarios_ids'] ?? [];
    if (!is_array($usuarios)) { $usuarios = [$usuarios]; }

    $usuariosLimpios = [];
    foreach ($usuarios as $u) {
        $uid = entero($u);
        if ($uid > 0) { $usuariosLimpios[$uid] = $uid; }
    }
    $usuariosLimpios = array_values($usuariosLimpios);

    if ($instrumentoId <= 0) { return ['ok'=>false, 'mensaje'=>'Selecciona una pauta válida.']; }
    if (empty($usuariosLimpios)) { return ['ok'=>false, 'mensaje'=>'Debes seleccionar al menos un funcionario/responsable.']; }
    if (!in_array($modalidad, ['responsable_aplica','autoaplicada','curso_induccion'], true)) { $modalidad = 'responsable_aplica'; }

    $asignadoComo = $modalidad === 'responsable_aplica' ? 'aplicador' : 'respondiente';
    $requiereRespuestaPersonal = $modalidad === 'responsable_aplica' ? 0 : 1;
    $lote = 'LOT' . date('YmdHis') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

    $estVal = nullableInt($establecimientoId);
    $pvVal = nullableInt($puntoId);
    $fechaInicioVal = $fechaInicio !== '' ? $fechaInicio : date('Y-m-d');
    $fechaLimiteVal = $fechaLimite !== '' ? $fechaLimite : null;

    $insertadas = 0;
    $actualizadas = 0;
    $saltadas = 0;

    $db->begin_transaction();
    try {
        foreach ($usuariosLimpios as $uid) {
            $existenteId = 0;
            $sqlExiste = "SELECT id FROM acreditacion_observacion_asignaciones
                          WHERE instrumento_id = ?
                            AND asignado_a_usuario_id = ?
                            AND estado IN ('pendiente','en_proceso','vencida')
                            AND modalidad_asignacion = ?
                          LIMIT 1";
            if ($stmtE = $db->prepare($sqlExiste)) {
                bindParams($stmtE, 'iis', [$instrumentoId, $uid, $modalidad]);
                $stmtE->execute();
                $row = $stmtE->get_result()->fetch_assoc();
                $existenteId = (int)($row['id'] ?? 0);
                $stmtE->close();
            }

            if ($existenteId > 0) {
                $sqlUp = "UPDATE acreditacion_observacion_asignaciones
                          SET establecimiento_id = ?, punto_verificacion_id = ?, unidad_evaluada = ?,
                              fecha_inicio = ?, fecha_limite = ?, instrucciones = ?,
                              asignado_como = ?, requiere_respuesta_personal = ?,
                              estado = 'pendiente', updated_at = NOW()
                          WHERE id = ?";
                $stmtU = $db->prepare($sqlUp);
                if (!$stmtU) { throw new Exception($db->error); }
                bindParams($stmtU, 'iisssssii', [$estVal, $pvVal, $unidad, $fechaInicioVal, $fechaLimiteVal, $instrucciones, $asignadoComo, $requiereRespuestaPersonal, $existenteId]);
                if ($stmtU->execute()) { $actualizadas++; } else { $saltadas++; }
                $stmtU->close();
                continue;
            }

            $sqlIns = "INSERT INTO acreditacion_observacion_asignaciones
                    (instrumento_id, establecimiento_id, punto_verificacion_id, unidad_evaluada,
                     asignado_a_usuario_id, asignado_por, fecha_inicio, fecha_limite, instrucciones,
                     modalidad_asignacion, asignacion_lote_id, asignado_como, requiere_respuesta_personal, estado)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')";
            $stmt = $db->prepare($sqlIns);
            if (!$stmt) { throw new Exception($db->error); }
            bindParams(
                $stmt,
                'iiisiissssssi',
                [
                    $instrumentoId,
                    $estVal,
                    $pvVal,
                    $unidad,
                    $uid,
                    $usuarioId,
                    $fechaInicioVal,
                    $fechaLimiteVal,
                    $instrucciones,
                    $modalidad,
                    $lote,
                    $asignadoComo,
                    $requiereRespuestaPersonal
                ]
            );
            if ($stmt->execute()) { $insertadas++; } else { $saltadas++; }
            $stmt->close();
        }

        $modalidadPauta = $modalidad === 'responsable_aplica' ? 'observacion_responsable' : $modalidad;
        $masiva = count($usuariosLimpios) > 1 ? 1 : 0;
        $individual = $modalidad === 'responsable_aplica' ? 0 : 1;
        if ($stmtI = $db->prepare("UPDATE acreditacion_observacion_instrumentos
                                   SET modalidad_pauta = ?, asignacion_masiva_habilitada = ?, requiere_respuesta_individual = ?, updated_at = NOW()
                                   WHERE id = ?")) {
            bindParams($stmtI, 'siii', [$modalidadPauta, $masiva, $individual, $instrumentoId]);
            $stmtI->execute();
            $stmtI->close();
        }

        $db->commit();
        return [
            'ok' => true,
            'mensaje' => "Asignación procesada. Nuevas: {$insertadas}, actualizadas: {$actualizadas}, sin cambios/error: {$saltadas}. Lote: {$lote}"
        ];
    } catch (Exception $e) {
        $db->rollback();
        return ['ok'=>false, 'mensaje'=>'No fue posible completar la asignación masiva: '.$e->getMessage()];
    }
}

function anularAsignacion(mysqli $db, int $id): array
{
    if ($id <= 0) { return ['ok'=>false, 'mensaje'=>'Asignación inválida.']; }
    $sql = "UPDATE acreditacion_observacion_asignaciones SET estado = 'anulada', updated_at = NOW() WHERE id = ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) { return ['ok'=>false, 'mensaje'=>'Error preparando anulación: '.$db->error]; }
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $msg = $stmt->error;
    $stmt->close();
    return $ok ? ['ok'=>true, 'mensaje'=>'Asignación anulada correctamente.'] : ['ok'=>false, 'mensaje'=>'No fue posible anular: '.$msg];
}




$usuarioId = (int)($_SESSION['id_usuario'] ?? 0);
$rolSesion = (int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? ($_SESSION['usuario']['tipos_roles'] ?? 0));
$rolNombre = strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? ($_SESSION['usuario']['rol'] ?? '')));
$esAdmin = ($rolSesion === 1) || strpos($rolNombre, 'admin') !== false || strpos($rolNombre, 'super') !== false;

$puedeGestionar = $esAdmin
    || tienePermisoAcreditacion('Gestionar Pautas Observación')
    || tienePermisoAcreditacion('Diseñar Pautas Observación')
    || tienePermisoAcreditacion('Asignar Pautas Observación')
    || tienePermisoAcreditacion('Crear Pautas Observación');

if (!$puedeGestionar) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

$mensaje_exito = '';
$mensaje_error = '';
$mensaje_advertencia = '';

$erroresMig = asegurarTablasAsignacionMasiva($dbAcreditacion);
if (!empty($erroresMig)) {
    $mensaje_advertencia = 'Advertencia de base de datos: ' . implode(' | ', $erroresMig);
}




if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = limpiar($_POST['accion'] ?? '');

    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página.';
    } elseif ($accion === 'actualizar_modalidad') {
        $res = actualizarModalidadPauta($dbAcreditacion, $_POST);
        if (!empty($res['ok'])) {
            registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, 'actualizar_modalidad_pauta', 'acreditacion_observacion_instrumentos', entero($_POST['instrumento_id'] ?? 0), 'Se actualizó modalidad de pauta.');
            header('Location: AcreditacionAsignarPautasMasivas.php?ok=modalidad');
            exit();
        }
        $mensaje_error = $res['mensaje'] ?? 'No fue posible actualizar la modalidad.';
    } elseif ($accion === 'asignar_masivo') {
        $res = asignarMasivo($dbAcreditacion, $_POST, $usuarioId);
        if (!empty($res['ok'])) {
            registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, 'asignacion_masiva_pauta', 'acreditacion_observacion_asignaciones', null, $res['mensaje']);
            $_SESSION['msg_asignacion_masiva'] = $res['mensaje'];
            header('Location: AcreditacionAsignarPautasMasivas.php?ok=asignada&instrumento_id=' . entero($_POST['instrumento_id'] ?? 0));
            exit();
        }
        $mensaje_error = $res['mensaje'] ?? 'No fue posible asignar.';
    } elseif ($accion === 'anular_asignacion') {
        $res = anularAsignacion($dbAcreditacion, entero($_POST['asignacion_id'] ?? 0));
        if (!empty($res['ok'])) {
            registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, 'anular_asignacion_pauta', 'acreditacion_observacion_asignaciones', entero($_POST['asignacion_id'] ?? 0), 'Se anuló asignación.');
            header('Location: AcreditacionAsignarPautasMasivas.php?ok=anulada');
            exit();
        }
        $mensaje_error = $res['mensaje'] ?? 'No fue posible anular.';
    }
}

if (isset($_GET['ok'])) {
    $ok = limpiar($_GET['ok']);
    $mensajes = [
        'modalidad' => 'Modalidad de pauta actualizada correctamente.',
        'asignada' => $_SESSION['msg_asignacion_masiva'] ?? 'Asignación masiva creada correctamente.',
        'anulada' => 'Asignación anulada correctamente.',
    ];
    $mensaje_exito = $mensajes[$ok] ?? 'Operación realizada correctamente.';
    unset($_SESSION['msg_asignacion_masiva']);
}




$usuarios = obtenerUsuariosAsignables($dbPrincipal);
$usuariosMap = mapaPorId($usuarios);
$establecimientos = obtenerEstablecimientosAsignables($dbPrincipal);
$establecimientosMap = mapaPorId($establecimientos);
$puntos = obtenerPuntos($dbAcreditacion);
$puntosMap = mapaPorId(array_map(function($p){ return ['id'=>(int)$p['id'], 'nombre'=>trim(($p['codigo'] ?? 'PV').' · '.($p['nombre'] ?? ''))]; }, $puntos));

$pautas = obtenerPautas($dbAcreditacion);
$instrumentoId = entero($_GET['instrumento_id'] ?? ($_POST['instrumento_id'] ?? 0));
if ($instrumentoId <= 0 && !empty($pautas)) { $instrumentoId = (int)$pautas[0]['id']; }

$pautaActual = null;
foreach ($pautas as $p) {
    if ((int)$p['id'] === $instrumentoId) { $pautaActual = $p; break; }
}

$asignaciones = [];
if ($instrumentoId > 0 && existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones')) {
    $sql = "SELECT *
            FROM acreditacion_observacion_asignaciones
            WHERE instrumento_id = ?
            ORDER BY FIELD(estado,'pendiente','en_proceso','vencida','finalizada','anulada'), updated_at DESC, id DESC
            LIMIT 300";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $instrumentoId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $asignaciones[] = $r; }
        $stmt->close();
    }
}

$kpi = ['total_asignaciones'=>0, 'pendientes'=>0, 'finalizadas'=>0, 'cursos'=>0];
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones')) {
    if ($res = $dbAcreditacion->query("SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN estado IN ('pendiente','en_proceso','vencida') THEN 1 ELSE 0 END) AS pendientes,
        SUM(CASE WHEN estado = 'finalizada' THEN 1 ELSE 0 END) AS finalizadas,
        SUM(CASE WHEN modalidad_asignacion = 'curso_induccion' THEN 1 ELSE 0 END) AS cursos
        FROM acreditacion_observacion_asignaciones
        WHERE estado <> 'anulada'")) {
        $row = $res->fetch_assoc();
        $kpi['total_asignaciones'] = (int)($row['total'] ?? 0);
        $kpi['pendientes'] = (int)($row['pendientes'] ?? 0);
        $kpi['finalizadas'] = (int)($row['finalizadas'] ?? 0);
        $kpi['cursos'] = (int)($row['cursos'] ?? 0);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Asignación Masiva de Pautas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        :root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--green:#198754;--yellow:#ffc107;--shadow:0 10px 24px rgba(15,23,42,.065)}
        body{background:var(--bg);color:var(--navy)}
        .page-shell{padding:.9rem 1.1rem 2rem}
        .card-pro{background:var(--card);border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow)}
        .hero{border-top:4px solid var(--yellow)}
        .section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}
        .btn-round{border-radius:12px}
        .form-label{font-size:.75rem;font-weight:900;color:#26364f}
        .meta-pill{display:inline-flex;align-items:center;gap:.25rem;padding:.25rem .55rem;border-radius:999px;background:#f1f5f9;color:#334155;font-size:.73rem;font-weight:800;white-space:nowrap}
        .pauta-card{display:block;text-decoration:none;color:inherit;border:1px solid var(--border);border-radius:16px;background:#fff;padding:.85rem;transition:.18s ease}
        .pauta-card:hover{border-color:#93c5fd;box-shadow:0 8px 18px rgba(15,23,42,.08);transform:translateY(-1px)}
        .pauta-card.active{border-color:#0d6efd;box-shadow:0 0 0 3px rgba(13,110,253,.13)}
        .pauta-code{display:inline-flex;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:999px;padding:.18rem .5rem;font-size:.72rem;font-weight:900}
        .pauta-title{font-weight:950;line-height:1.25}
        .soft-box{border:1px solid #e2e8f0;background:#f8fafc;border-radius:16px;padding:.85rem}
        .mode-card{border:1px solid #dbe4ef;border-radius:16px;background:#fff;padding:.8rem;height:100%;cursor:pointer}
        .mode-card.active{border-color:#0d6efd;background:#f8fbff;box-shadow:0 0 0 3px rgba(13,110,253,.12)}
        .mode-card strong{display:block;font-size:.88rem}
        .mode-card small{color:#64748b;line-height:1.25}
        select[multiple]{min-height:260px}
        .table-sm td,.table-sm th{vertical-align:middle}
        .sticky-side{position:sticky;top:1rem}
        @media(max-width:1199px){.sticky-side{position:relative;top:0}.page-shell{padding:.65rem}}
    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>

<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Asignación de Pautas</div>
                    <h1 class="h4 fw-bold mb-1">Asignación Masiva, Autoaplicada y Tipo Curso</h1>
                    <p class="text-muted mb-0 small">Usa este módulo cuando una pauta deba ser aplicada por un responsable o contestada por cada funcionario asignado.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round"><i class="bi bi-ui-checks-grid me-1"></i>Diseñador</a>
                    <a href="AcreditacionMisPautas.php" class="btn btn-success btn-round"><i class="bi bi-person-check me-1"></i>Mis pautas</a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if ($mensaje_error): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
    <?php if ($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 border-0 shadow-sm"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Asignaciones</div><div class="h4 fw-bold mb-0"><?= (int)$kpi['total_asignaciones'] ?></div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Pendientes</div><div class="h4 fw-bold text-warning mb-0"><?= (int)$kpi['pendientes'] ?></div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Finalizadas</div><div class="h4 fw-bold text-success mb-0"><?= (int)$kpi['finalizadas'] ?></div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Curso / Inducción</div><div class="h4 fw-bold text-primary mb-0"><?= (int)$kpi['cursos'] ?></div></div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-4 col-xxl-3">
            <div class="sticky-side card card-pro">
                <div class="card-body p-3">
                    <div class="section-label mb-2">Selecciona pauta</div>
                    <div class="d-grid gap-2" style="max-height:70vh;overflow:auto;padding-right:.25rem">
                        <?php if (empty($pautas)): ?>
                            <div class="alert alert-info rounded-4 small mb-0">No hay pautas creadas.</div>
                        <?php endif; ?>
                        <?php foreach($pautas as $p): ?>
                            <a class="pauta-card <?= (int)$p['id']===$instrumentoId?'active':'' ?>" href="AcreditacionAsignarPautasMasivas.php?instrumento_id=<?= (int)$p['id'] ?>">
                                <span class="pauta-code"><?= h($p['codigo'] ?? 'S/C') ?></span>
                                <div class="pauta-title mt-1"><?= h($p['nombre'] ?? '') ?></div>
                                <div class="small text-muted mt-1"><?= h(textoModalidadPauta($p['modalidad_pauta'] ?? 'observacion_responsable')) ?> · <?= (int)($p['total_items'] ?? 0) ?> pregunta(s)</div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <span class="badge bg-light text-dark border"><?= (int)($p['total_asignaciones'] ?? 0) ?> asign.</span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?= (int)($p['total_pendientes'] ?? 0) ?> pend.</span>
                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><?= (int)($p['total_finalizadas'] ?? 0) ?> fin.</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-8 col-xxl-9">
            <?php if (!$pautaActual): ?>
                <div class="card card-pro"><div class="card-body p-5 text-center text-muted"><i class="bi bi-ui-checks-grid fs-1 d-block mb-2"></i>Selecciona o crea una pauta para asignar.</div></div>
            <?php else: ?>
                <div class="card card-pro mb-3">
                    <div class="card-body p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-3">
                            <div>
                                <span class="pauta-code"><?= h($pautaActual['codigo'] ?? 'S/C') ?></span>
                                <h2 class="h5 fw-bold mt-2 mb-1"><?= h($pautaActual['nombre'] ?? '') ?></h2>
                                <div class="small text-muted"><?= h(cortarTexto($pautaActual['descripcion'] ?? '', 170)) ?></div>
                            </div>
                            <div class="d-flex flex-wrap align-content-start gap-2">
                                <span class="meta-pill"><i class="bi bi-ui-checks"></i><?= (int)($pautaActual['total_items'] ?? 0) ?> preguntas</span>
                                <span class="meta-pill"><i class="bi bi-people"></i><?= (int)($pautaActual['total_asignaciones'] ?? 0) ?> asignaciones</span>
                            </div>
                        </div>

                        <form method="POST" class="soft-box mb-3">
                            <input type="hidden" name="accion" value="actualizar_modalidad">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="instrumento_id" value="<?= (int)$instrumentoId ?>">

                            <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-2">
                                <div>
                                    <div class="section-label">Configuración de flujo</div>
                                    <h6 class="fw-bold mb-0">¿Cómo se usará esta pauta?</h6>
                                </div>
                                <button class="btn btn-primary btn-sm btn-round"><i class="bi bi-save2 me-1"></i>Guardar modalidad</button>
                            </div>

                            <?php $modalidadActual = (string)($pautaActual['modalidad_pauta'] ?? 'observacion_responsable'); ?>
                            <div class="row g-2 mb-3">
                                <div class="col-md-4">
                                    <label class="mode-card d-block <?= $modalidadActual==='observacion_responsable'?'active':'' ?>">
                                        <input type="radio" name="modalidad_pauta" value="observacion_responsable" class="me-1" <?= $modalidadActual==='observacion_responsable'?'checked':'' ?>>
                                        <strong><i class="bi bi-clipboard-check me-1 text-primary"></i>Responsable aplica</strong>
                                        <small>Ej: Calidad o enfermera aplica pauta a paciente, funcionario, unidad o ficha.</small>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="mode-card d-block <?= $modalidadActual==='autoaplicada'?'active':'' ?>">
                                        <input type="radio" name="modalidad_pauta" value="autoaplicada" class="me-1" <?= $modalidadActual==='autoaplicada'?'checked':'' ?>>
                                        <strong><i class="bi bi-person-check me-1 text-success"></i>Autoaplicada</strong>
                                        <small>Cada funcionario asignado entra y responde su propia pauta.</small>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="mode-card d-block <?= $modalidadActual==='curso_induccion'?'active':'' ?>">
                                        <input type="radio" name="modalidad_pauta" value="curso_induccion" class="me-1" <?= $modalidadActual==='curso_induccion'?'checked':'' ?>>
                                        <strong><i class="bi bi-mortarboard me-1 text-warning"></i>Curso / Inducción</strong>
                                        <small>Tipo LMS: asignación masiva, preguntas y seguimiento por funcionario.</small>
                                    </label>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="asignacion_masiva_habilitada" id="masivaHab" <?= !empty($pautaActual['asignacion_masiva_habilitada'])?'checked':'' ?>>
                                        <label class="form-check-label fw-bold" for="masivaHab">Permitir asignación masiva</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="requiere_respuesta_individual" id="respInd" <?= !empty($pautaActual['requiere_respuesta_individual'])?'checked':'' ?>>
                                        <label class="form-check-label fw-bold" for="respInd">Cada funcionario debe responder</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Puntaje aprobación %</label>
                                    <input type="number" step="0.01" min="0" max="100" name="puntaje_aprobacion" class="form-control rounded-3" value="<?= h($pautaActual['puntaje_aprobacion'] ?? '') ?>" placeholder="Ej: 80">
                                </div>
                            </div>
                        </form>

                        <form method="POST" id="formAsignarMasivo">
                            <input type="hidden" name="accion" value="asignar_masivo">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="instrumento_id" value="<?= (int)$instrumentoId ?>">

                            <div class="soft-box">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                                    <div>
                                        <div class="section-label">Nueva asignación</div>
                                        <h6 class="fw-bold mb-0">Asignar pauta a uno o varios usuarios</h6>
                                        <div class="small text-muted">Para inducción o curso, selecciona todos los funcionarios y cada uno tendrá su propia pauta en “Mis pautas”.</div>
                                    </div>
                                    <button class="btn btn-success btn-round"><i class="bi bi-send-check me-1"></i>Asignar ahora</button>
                                </div>

                                <div class="row g-3">
                                    <div class="col-lg-4">
                                        <label class="form-label">Tipo de asignación</label>
                                        <select name="modalidad_asignacion" class="form-select rounded-3" id="modalidadAsignacion">
                                            <option value="responsable_aplica">Responsable aplica la pauta</option>
                                            <option value="autoaplicada">Autoaplicada por cada funcionario</option>
                                            <option value="curso_induccion">Curso / Inducción individual</option>
                                        </select>
                                    </div>
                                    <div class="col-lg-4">
                                        <label class="form-label">Establecimiento</label>
                                        <?php if (!empty($establecimientos)): ?>
                                            <select name="establecimiento_id" class="form-select rounded-3">
                                                <option value="0">Seleccione establecimiento</option>
                                                <?php foreach($establecimientos as $e): ?>
                                                    <option value="<?= (int)$e['id'] ?>"><?= h($e['nombre']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="number" min="0" name="establecimiento_id" class="form-control rounded-3" placeholder="ID establecimiento">
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-lg-4">
                                        <label class="form-label">Punto de verificación</label>
                                        <select name="punto_verificacion_id" class="form-select rounded-3">
                                            <option value="0">Usar punto principal de pauta</option>
                                            <?php foreach($puntos as $pv): ?>
                                                <option value="<?= (int)$pv['id'] ?>"><?= h(($pv['codigo'] ?? 'PV').' · '.cortarTexto($pv['nombre'] ?? '', 80)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-lg-8">
                                        <label class="form-label">Funcionarios / responsables a asignar</label>
                                        <input type="text" id="buscarUsuariosAsignacion" class="form-control rounded-3 mb-2" placeholder="Buscar en la lista por nombre o correo...">
                                        <select name="usuarios_ids[]" id="usuariosAsignacion" class="form-select rounded-3" multiple>
                                            <?php foreach($usuarios as $u): ?>
                                                <option value="<?= (int)$u['id'] ?>"><?= h($u['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="small text-muted mt-1">Puedes seleccionar varios con Ctrl + clic. Para inducción masiva, selecciona todos los funcionarios del grupo.</div>
                                    </div>

                                    <div class="col-lg-4">
                                        <label class="form-label">Unidad / sector</label>
                                        <input name="unidad_evaluada" class="form-control rounded-3 mb-2" placeholder="Ej: Toma de muestras, PRO Enfermería, Inducción institucional">
                                        <label class="form-label">Fecha inicio</label>
                                        <input type="date" name="fecha_inicio" class="form-control rounded-3 mb-2" value="<?= h(date('Y-m-d')) ?>">
                                        <label class="form-label">Fecha límite</label>
                                        <input type="date" name="fecha_limite" class="form-control rounded-3 mb-2">
                                        <label class="form-label">Instrucciones</label>
                                        <textarea name="instrucciones" rows="4" class="form-control rounded-3" placeholder="Ej: Cada funcionario debe responder esta pauta de inducción antes de la fecha límite."></textarea>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card card-pro">
                    <div class="card-body p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-3">
                            <div>
                                <div class="section-label">Seguimiento</div>
                                <h6 class="fw-bold mb-0">Asignaciones de esta pauta</h6>
                            </div>
                            <span class="meta-pill"><i class="bi bi-list-check"></i><?= count($asignaciones) ?> registro(s)</span>
                        </div>

                        <?php if (empty($asignaciones)): ?>
                            <div class="alert alert-info rounded-4 small mb-0">Esta pauta aún no tiene asignaciones.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Usuario</th>
                                            <th>Tipo</th>
                                            <th>Sector</th>
                                            <th>Fechas</th>
                                            <th>Estado</th>
                                            <th>Lote</th>
                                            <th class="text-end">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($asignaciones as $a): ?>
                                            <?php
                                                $uid = (int)($a['asignado_a_usuario_id'] ?? 0);
                                                $est = (int)($a['establecimiento_id'] ?? 0);
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?= h($usuariosMap[$uid] ?? ('Usuario ID '.$uid)) ?></strong>
                                                    <?php if ($est > 0): ?><div class="small text-muted"><?= h($establecimientosMap[$est] ?? ('Establecimiento ID '.$est)) ?></div><?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h(textoModalidadAsignacion($a['modalidad_asignacion'] ?? 'responsable_aplica')) ?></span>
                                                    <div class="small text-muted"><?= h($a['asignado_como'] ?? '') ?></div>
                                                </td>
                                                <td><?= h($a['unidad_evaluada'] ?: '-') ?></td>
                                                <td>
                                                    <div class="small"><strong>Inicio:</strong> <?= h(fechaCorta($a['fecha_inicio'] ?? '')) ?></div>
                                                    <div class="small"><strong>Límite:</strong> <?= h(fechaCorta($a['fecha_limite'] ?? '')) ?></div>
                                                </td>
                                                <td><?= badgeEstado($a['estado'] ?? '') ?></td>
                                                <td><span class="small text-muted"><?= h($a['asignacion_lote_id'] ?: '-') ?></span></td>
                                                <td class="text-end">
                                                    <?php if (($a['estado'] ?? '') !== 'anulada'): ?>
                                                        <form method="POST" class="d-inline formAnularAsignacion">
                                                            <input type="hidden" name="accion" value="anular_asignacion">
                                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="asignacion_id" value="<?= (int)$a['id'] ?>">
                                                            <button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-x-circle me-1"></i>Anular</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="text-muted small">Sin acción</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.mode-card').forEach(card => {
        card.addEventListener('click', () => {
            document.querySelectorAll('.mode-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
        });
    });

    const modalidad = document.getElementById('modalidadAsignacion');
    const usuarios = document.getElementById('usuariosAsignacion');
    modalidad?.addEventListener('change', () => {
        if (modalidad.value === 'responsable_aplica' && usuarios) {
            Swal.fire({
                icon: 'info',
                title: 'Responsable aplica',
                text: 'Este modo asigna responsables que aplicarán la pauta. Para inducción o curso, usa Autoaplicada o Curso / Inducción.',
                timer: 4200
            });
        }
    });

    document.getElementById('buscarUsuariosAsignacion')?.addEventListener('input', (e) => {
        const q = (e.target.value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        document.querySelectorAll('#usuariosAsignacion option').forEach(opt => {
            const txt = (opt.textContent || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            opt.hidden = q !== '' && !txt.includes(q);
        });
    });

    document.getElementById('formAsignarMasivo')?.addEventListener('submit', (e) => {
        const total = Array.from(document.querySelectorAll('#usuariosAsignacion option:checked')).length;
        if (total <= 0) {
            e.preventDefault();
            Swal.fire({icon:'warning', title:'Selecciona usuarios', text:'Debes seleccionar al menos un funcionario o responsable.'});
            return;
        }
    });

    document.querySelectorAll('.formAnularAsignacion').forEach(form => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: '¿Anular asignación?',
                text: 'No se eliminará el historial, solo quedará como anulada.',
                showCancelButton: true,
                confirmButtonText: 'Sí, anular',
                cancelButtonText: 'Cancelar'
            }).then(r => { if (r.isConfirmed) form.submit(); });
        });
    });
});
</script>
</body>
</html>
