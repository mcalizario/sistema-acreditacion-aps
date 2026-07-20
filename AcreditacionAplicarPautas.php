<?php











if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli || !$dbPrincipal instanceof mysqli) {
    die('Error: no se encontraron las conexiones $conn_acreditacion y $conn en DB/conexion.php');
}

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}




function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function entero($valor, int $default = 0): int { return is_numeric($valor) ? (int)$valor : $default; }
function decimalValor($valor, float $default = 0): float { return is_numeric($valor) ? (float)$valor : $default; }
function validarCsrf(): bool { return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']); }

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

function fechaChile(?string $fecha): string
{
    if (empty($fecha)) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y', $ts) : '-';
}

function mesNombre(int $mes): string
{
    $m = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
    return $m[$mes] ?? '-';
}

function normalizarRutTexto(string $rut): string
{
    $rut = strtoupper(trim($rut));
    return str_replace(['.', ' '], '', $rut);
}

function esRutProbable(string $valor): bool
{
    $v = strtoupper(str_replace(['.', ' '], '', trim($valor)));
    return (bool)preg_match('/^[0-9]{7,9}-?[0-9K]$/', $v);
}


function normalizarFechaInput(?string $fecha): string
{
    $fecha = trim((string)$fecha);
    if ($fecha === '') { return ''; }
    $ts = strtotime($fecha);
    return $ts ? date('Y-m-d', $ts) : '';
}

function sumarDiasFecha(string $fechaBase, int $dias): ?string
{
    $fechaBase = normalizarFechaInput($fechaBase);
    if ($fechaBase === '') { return null; }
    $dias = max(0, $dias);
    try {
        $dt = new DateTime($fechaBase);
        if ($dias > 0) { $dt->modify('+' . $dias . ' days'); }
        return $dt->format('Y-m-d');
    } catch (Exception $e) {
        return null;
    }
}

function textoTipoSujeto(string $tipo): string
{
    $map = [
        'funcionario' => 'Funcionario observado',
        'paciente' => 'Paciente / registro clínico',
        'unidad' => 'Unidad / sector',
        'documento' => 'Documento / evidencia',
    ];
    return $map[$tipo] ?? 'Funcionario observado';
}

function requiereFirmaDesdeInstrumento(array $instrumento): int
{
    if (array_key_exists('requiere_firma', $instrumento) && $instrumento['requiere_firma'] !== null && $instrumento['requiere_firma'] !== '') {
        return (int)$instrumento['requiere_firma'] === 1 ? 1 : 0;
    }
    $tipo = (string)($instrumento['tipo_sujeto_evaluado'] ?? 'funcionario');
    $tipoInstrumento = (string)($instrumento['tipo_instrumento'] ?? 'digital');
     
     
    return ($tipo === 'funcionario' || $tipoInstrumento === 'induccion') ? 1 : 0;
}

function etiquetaSujetoAplicacion(array $app): array
{
    $tipo = (string)($app['tipo_sujeto_evaluado'] ?? 'funcionario');
    if ($tipo === 'paciente' || !empty($app['rut_paciente']) || !empty($app['nombre_paciente'])) {
        return [
            'titulo' => 'Paciente',
            'nombre' => limpiar($app['nombre_paciente'] ?? '') ?: 'Paciente / registro clínico',
            'rut' => normalizarRutTexto($app['rut_paciente'] ?? ''),
            'icono' => 'person-vcard',
        ];
    }
    if ($tipo === 'unidad') {
        return [
            'titulo' => 'Unidad / sector',
            'nombre' => limpiar($app['unidad_evaluada'] ?? '') ?: 'Unidad evaluada',
            'rut' => '',
            'icono' => 'building-check',
        ];
    }
    if ($tipo === 'documento') {
        return [
            'titulo' => 'Documento / evidencia',
            'nombre' => limpiar($app['observacion_general'] ?? '') ?: 'Documento / evidencia evaluada',
            'rut' => '',
            'icono' => 'file-earmark-check',
        ];
    }
    return [
        'titulo' => 'Funcionario',
        'nombre' => limpiar($app['funcionario_observado_nombre'] ?? '') ?: 'Funcionario observado',
        'rut' => normalizarRutTexto($app['funcionario_observado_rut'] ?? ''),
        'icono' => 'person-badge',
    ];
}

function obtenerInstrumentoConfig(mysqli $db, int $instrumentoId): ?array
{
    if ($instrumentoId <= 0) { return null; }
    $sql = "SELECT * FROM acreditacion_observacion_instrumentos WHERE id = ? LIMIT 1";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $instrumentoId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
    return null;
}

function parseFuncionarioLinea(string $linea): ?array
{
    $linea = trim($linea);
    if ($linea === '') { return null; }
    $partes = array_values(array_filter(array_map('trim', preg_split('/[;\t|]+/', $linea)), static function ($v) { return $v !== ''; }));
    if (empty($partes)) { return null; }

    $rut = ''; $nombre = ''; $cargo = ''; $correo = '';
    if (count($partes) === 1) {
        $nombre = $partes[0];
    } elseif (esRutProbable($partes[0])) {
        $rut = normalizarRutTexto($partes[0]);
        $nombre = $partes[1] ?? '';
        $cargo = $partes[2] ?? '';
        $correo = $partes[3] ?? '';
    } elseif (isset($partes[1]) && esRutProbable($partes[1])) {
        $nombre = $partes[0] ?? '';
        $rut = normalizarRutTexto($partes[1]);
        $cargo = $partes[2] ?? '';
        $correo = $partes[3] ?? '';
    } else {
        $nombre = $partes[0] ?? '';
        $rut = normalizarRutTexto($partes[1] ?? '');
        $cargo = $partes[2] ?? '';
        $correo = $partes[3] ?? '';
    }
    $correo = filter_var($correo, FILTER_VALIDATE_EMAIL) ? $correo : '';
    if ($nombre === '' && $rut === '') { return null; }
    return ['usuario_id'=>0, 'nombre'=>$nombre, 'rut'=>$rut, 'cargo'=>$cargo, 'correo'=>$correo];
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
    $modulos = ['Acreditación', 'Acreditacion', 'Acreditación APS', 'Acreditacion APS'];
    foreach ($modulos as $modulo) {
        if ($componente === null && usuarioTienePermiso($modulo)) { return true; }
        if ($componente !== null && usuarioTienePermiso($modulo, $componente)) { return true; }
    }
    return false;
}

function badgeEstadoAplicacion(string $estado): string
{
    $map = [
        'pendiente' => ['Pendiente','secondary','hourglass-split'],
        'en_proceso' => ['En proceso','info','play-circle'],
        'finalizada' => ['Finalizada','success','check-circle'],
        'anulada' => ['Anulada','dark','slash-circle'],
    ];
    $d = $map[$estado] ?? ['Sin estado','secondary','question-circle'];
    return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle"><i class="bi bi-'.$d[2].' me-1"></i>'.h($d[0]).'</span>';
}

function badgeCumplimiento($cumple, $porcentaje): string
{
    if ($cumple === null || $porcentaje === null) {
        return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Sin resultado</span>';
    }
    if ((int)$cumple === 1) {
        return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Cumple '.h(number_format((float)$porcentaje, 1, ',', '.')).'%</span>';
    }
    return '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-x-circle me-1"></i>No cumple '.h(number_format((float)$porcentaje, 1, ',', '.')).'%</span>';
}

function registrarAuditoriaAcreditacion(mysqli $db, int $usuarioId, string $accion, string $tabla, ?int $registroId, string $detalle): void
{
    if (!existeTabla($db, 'acreditacion_auditoria')) { return; }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $sql = "INSERT INTO acreditacion_auditoria (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
            VALUES (?, 'Pautas de Observación', ?, ?, ?, ?, ?, NOW())";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('ississ', $usuarioId, $accion, $tabla, $registroId, $detalle, $ip);
        $stmt->execute();
        $stmt->close();
    }
}




function asegurarTablasObservacion(mysqli $db): array
{
    $errores = [];
    $queries = [];

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumentos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pauta_id INT NULL,
        caracteristica_id INT NULL,
        elemento_id INT NULL,
        punto_verificacion_id INT NULL,
        codigo VARCHAR(80) NOT NULL,
        nombre VARCHAR(255) NOT NULL,
        descripcion TEXT NULL,
        version VARCHAR(50) NULL DEFAULT '1.0',
        umbral_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 75.00,
        estado ENUM('borrador','vigente','inactivo') NOT NULL DEFAULT 'borrador',
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_pauta (pauta_id),
        INDEX idx_caracteristica (caracteristica_id),
        INDEX idx_elemento (elemento_id),
        INDEX idx_punto (punto_verificacion_id),
        UNIQUE KEY uk_codigo (codigo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        criterio TEXT NOT NULL,
        ayuda TEXT NULL,
        obligatorio TINYINT(1) NOT NULL DEFAULT 1,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        CONSTRAINT fk_obs_items_instrumento FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_aplicaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        evaluacion_id INT NULL,
        establecimiento_id INT NOT NULL,
        unidad_evaluada VARCHAR(180) NOT NULL,
        fecha_observacion DATE NOT NULL,
        mes_evaluacion TINYINT UNSIGNED NOT NULL,
        anio_evaluacion SMALLINT UNSIGNED NOT NULL,
        evaluador_id INT NOT NULL,
        responsable_calidad_id INT NULL,
        funcionario_observado_usuario_id INT NULL,
        funcionario_observado_nombre VARCHAR(200) NOT NULL,
        funcionario_observado_rut VARCHAR(30) NULL,
        funcionario_observado_cargo VARCHAR(160) NULL,
        funcionario_observado_correo VARCHAR(180) NULL,
        funcionario_fecha_ingreso DATE NULL,
        fecha_limite DATE NULL,
        observacion_general TEXT NULL,
        estado ENUM('pendiente','en_proceso','finalizada','anulada') NOT NULL DEFAULT 'pendiente',
        total_items INT NOT NULL DEFAULT 0,
        cumple_items INT NOT NULL DEFAULT 0,
        no_cumple_items INT NOT NULL DEFAULT 0,
        no_aplica_items INT NOT NULL DEFAULT 0,
        porcentaje_cumplimiento DECIMAL(5,2) NULL,
        cumple_umbral TINYINT(1) NULL,
        finalizado_por INT NULL,
        fecha_finalizacion DATETIME NULL,
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_establecimiento (establecimiento_id),
        INDEX idx_periodo (mes_evaluacion, anio_evaluacion),
        INDEX idx_evaluador (evaluador_id),
        INDEX idx_responsable (responsable_calidad_id),
        CONSTRAINT fk_obs_app_instrumento FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_respuestas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        aplicacion_id INT NOT NULL,
        item_id INT NOT NULL,
        respuesta ENUM('pendiente','cumple','no_cumple','no_aplica') NOT NULL DEFAULT 'pendiente',
        observacion TEXT NULL,
        respondido_por INT NULL,
        fecha_respuesta DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_app_item (aplicacion_id, item_id),
        INDEX idx_item (item_id),
        CONSTRAINT fk_obs_resp_app FOREIGN KEY (aplicacion_id) REFERENCES acreditacion_observacion_aplicaciones(id) ON DELETE CASCADE,
        CONSTRAINT fk_obs_resp_item FOREIGN KEY (item_id) REFERENCES acreditacion_observacion_items(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_evidencias (
        id INT AUTO_INCREMENT PRIMARY KEY,
        aplicacion_id INT NOT NULL,
        nombre_original VARCHAR(255) NOT NULL,
        ruta_archivo VARCHAR(500) NOT NULL,
        tipo_mime VARCHAR(120) NULL,
        peso_bytes INT NULL,
        descripcion TEXT NULL,
        subido_por INT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_aplicacion (aplicacion_id),
        CONSTRAINT fk_obs_evi_app FOREIGN KEY (aplicacion_id) REFERENCES acreditacion_observacion_aplicaciones(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";


    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumento_vinculos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        pauta_id INT NULL,
        caracteristica_id INT NULL,
        elemento_id INT NULL,
        punto_verificacion_id INT NULL,
        tipo_vinculo VARCHAR(80) NOT NULL DEFAULT 'principal',
        observacion TEXT NULL,
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_caracteristica (caracteristica_id),
        INDEX idx_elemento (elemento_id),
        INDEX idx_punto (punto_verificacion_id),
        CONSTRAINT fk_obs_vinc_inst FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $queries[] = "CREATE TABLE IF NOT EXISTS acreditacion_observacion_consolidados (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        evaluacion_id INT NULL,
        establecimiento_id INT NULL,
        establecimiento_texto VARCHAR(220) NULL,
        unidad_evaluada VARCHAR(180) NOT NULL,
        periodo_fecha DATE NULL,
        mes_evaluacion TINYINT UNSIGNED NOT NULL,
        anio_evaluacion SMALLINT UNSIGNED NOT NULL,
        cumplidas DECIMAL(10,2) NOT NULL DEFAULT 0,
        total DECIMAL(10,2) NOT NULL DEFAULT 0,
        porcentaje_cumplimiento DECIMAL(7,2) NULL,
        cumple_umbral TINYINT(1) NULL,
        resultado_texto VARCHAR(80) NULL,
        observaciones TEXT NULL,
        origen_archivo VARCHAR(255) NULL,
        hoja_excel VARCHAR(150) NULL,
        fila_origen INT NULL,
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_establecimiento (establecimiento_id),
        INDEX idx_periodo (mes_evaluacion, anio_evaluacion),
        CONSTRAINT fk_obs_cons_inst FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE RESTRICT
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
        estado ENUM('pendiente','en_proceso','finalizada','vencida','anulada') NOT NULL DEFAULT 'pendiente',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_asignado (asignado_a_usuario_id),
        INDEX idx_estado (estado),
        INDEX idx_fecha_limite (fecha_limite),
        CONSTRAINT fk_obs_asig_inst FOREIGN KEY (instrumento_id)
            REFERENCES acreditacion_observacion_instrumentos(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    foreach ($queries as $sql) {
        if (!$db->query($sql)) { $errores[] = $db->error; }
    }

    $alters = [
        ['acreditacion_observacion_instrumentos', 'tipo_instrumento', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN tipo_instrumento ENUM('digital','consolidado_excel','mixto','induccion') NOT NULL DEFAULT 'digital' AFTER punto_verificacion_id"],
        ['acreditacion_observacion_instrumentos', 'origen_documento', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN origen_documento VARCHAR(255) NULL AFTER descripcion"],
        ['acreditacion_observacion_instrumentos', 'fecha_creacion_pauta', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN fecha_creacion_pauta DATE NULL AFTER origen_documento"],
        ['acreditacion_observacion_instrumentos', 'fecha_proxima_revision', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN fecha_proxima_revision DATE NULL AFTER fecha_creacion_pauta"],
        ['acreditacion_observacion_instrumentos', 'tiempo_estimado_minutos', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN tiempo_estimado_minutos INT UNSIGNED NOT NULL DEFAULT 15 AFTER fecha_proxima_revision"],
        ['acreditacion_observacion_instrumentos', 'plazo_cumplimiento_dias', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN plazo_cumplimiento_dias INT UNSIGNED NOT NULL DEFAULT 5 AFTER tiempo_estimado_minutos"],
        ['acreditacion_observacion_instrumentos', 'tipo_sujeto_evaluado', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN tipo_sujeto_evaluado ENUM('funcionario','paciente','unidad','documento') NOT NULL DEFAULT 'funcionario' AFTER plazo_cumplimiento_dias"],
        ['acreditacion_observacion_instrumentos', 'requiere_rut_paciente', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN requiere_rut_paciente TINYINT(1) NOT NULL DEFAULT 0 AFTER tipo_sujeto_evaluado"],
        ['acreditacion_observacion_instrumentos', 'requiere_firma', "ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN requiere_firma TINYINT(1) NULL DEFAULT NULL AFTER requiere_rut_paciente"],
        ['acreditacion_observacion_items', 'requiere_fecha', "ALTER TABLE acreditacion_observacion_items ADD COLUMN requiere_fecha TINYINT(1) NOT NULL DEFAULT 0 AFTER obligatorio"],
        ['acreditacion_observacion_items', 'tipo_respuesta', "ALTER TABLE acreditacion_observacion_items ADD COLUMN tipo_respuesta ENUM('cumple_no_cumple','si_no','valor_numerico') NOT NULL DEFAULT 'cumple_no_cumple' AFTER requiere_fecha"],
        ['acreditacion_observacion_respuestas', 'fecha_item', "ALTER TABLE acreditacion_observacion_respuestas ADD COLUMN fecha_item DATE NULL AFTER respuesta"],
        ['acreditacion_observacion_aplicaciones', 'asignacion_id', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN asignacion_id INT NULL AFTER id"],
        ['acreditacion_observacion_aplicaciones', 'rut_paciente', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN rut_paciente VARCHAR(15) NULL AFTER fecha_observacion"],
        ['acreditacion_observacion_aplicaciones', 'nombre_paciente', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN nombre_paciente VARCHAR(180) NULL AFTER rut_paciente"],
        ['acreditacion_observacion_aplicaciones', 'aplicado_por', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN aplicado_por INT NULL AFTER responsable_calidad_id"],
        ['acreditacion_observacion_aplicaciones', 'fecha_inicio', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN fecha_inicio DATETIME NULL AFTER aplicado_por"],
        ['acreditacion_observacion_aplicaciones', 'fecha_cierre', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN fecha_cierre DATETIME NULL AFTER fecha_inicio"],
        ['acreditacion_observacion_aplicaciones', 'funcionario_fecha_ingreso', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN funcionario_fecha_ingreso DATE NULL AFTER funcionario_observado_correo"],
        ['acreditacion_observacion_aplicaciones', 'firma_funcionario_data', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_funcionario_data LONGTEXT NULL AFTER observacion_general"],
        ['acreditacion_observacion_aplicaciones', 'firma_funcionario_nombre', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_funcionario_nombre VARCHAR(200) NULL AFTER firma_funcionario_data"],
        ['acreditacion_observacion_aplicaciones', 'firma_funcionario_rut', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_funcionario_rut VARCHAR(30) NULL AFTER firma_funcionario_nombre"],
        ['acreditacion_observacion_aplicaciones', 'firma_funcionario_fecha', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_funcionario_fecha DATETIME NULL AFTER firma_funcionario_rut"],
        ['acreditacion_observacion_aplicaciones', 'firma_funcionario_ip', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_funcionario_ip VARCHAR(80) NULL AFTER firma_funcionario_fecha"],
        ['acreditacion_observacion_aplicaciones', 'bloqueada', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN bloqueada TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_finalizacion"],
        ['acreditacion_observacion_aplicaciones', 'bloqueada_por', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN bloqueada_por INT NULL AFTER bloqueada"],
        ['acreditacion_observacion_aplicaciones', 'bloqueada_fecha', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN bloqueada_fecha DATETIME NULL AFTER bloqueada_por"],
    ];

    foreach ($alters as $a) {
        [$tabla, $columna, $sqlAlter] = $a;
        if (!existeColumna($db, $tabla, $columna)) {
            if (!$db->query($sqlAlter)) { $errores[] = $db->error; }
        }
    }

    return $errores;
}

function seedItemsGcl321(mysqli $db, int $instrumentoId): void
{
    $items = [
        [1, 'Manos y antebrazos libres sin accesorios.', 'Considerar reloj, anillos, pulseras u otros accesorios en manos o antebrazos.'],
        [2, 'Se encuentra sin esmalte de uñas.', 'Verificar ausencia de esmalte visible en uñas.'],
        [3, 'Se encuentra sin uñas gel.', 'Verificar ausencia de uñas gel.'],
        [4, 'Se encuentra sin uñas acrílicas.', 'Verificar ausencia de uñas acrílicas.'],
        [5, 'Prepara el dispensador de toalla de papel con cantidad suficiente.', 'Debe existir toalla de papel suficiente para el secado de manos.'],
        [6, 'Moja las manos y aplica jabón.', 'Aplicar cantidad suficiente para formar espuma.'],
        [7, 'Frota todas las superficies de las manos.', 'Incluir palmas, zonas interdigitales, punta de dedos y pulgares.'],
        [8, 'Duración del procedimiento de 40 a 60 segundos.', 'Medir o estimar la duración total del procedimiento.'],
        [9, 'Elimina espuma y excedente de jabón con agua.', 'Frotar las manos bajo el chorro de agua.'],
        [10, 'Seca las manos con papel desechable.', 'Incluir zonas interdigitales.'],
        [11, 'Cierra la llave con la misma toalla desechable utilizada.', 'Evitar recontaminación posterior al lavado.'],
        [12, 'Elimina la toalla desechable en contenedor de residuos domiciliarios.', 'Verificar eliminación adecuada de la toalla.'],
    ];

    $stmtCheck = $db->prepare("SELECT id FROM acreditacion_observacion_items WHERE instrumento_id = ? AND orden = ? LIMIT 1");
    $stmtInsert = $db->prepare("INSERT INTO acreditacion_observacion_items (instrumento_id, orden, criterio, ayuda, obligatorio, requiere_fecha, tipo_respuesta, activo) VALUES (?, ?, ?, ?, 1, 0, 'cumple_no_cumple', 1)");
    if (!$stmtCheck || !$stmtInsert) { return; }
    foreach ($items as $it) {
        [$orden, $criterio, $ayuda] = $it;
        $stmtCheck->bind_param('ii', $instrumentoId, $orden);
        $stmtCheck->execute();
        $res = $stmtCheck->get_result();
        if ($res && $res->num_rows > 0) { continue; }
        $stmtInsert->bind_param('iiss', $instrumentoId, $orden, $criterio, $ayuda);
        $stmtInsert->execute();
    }
    $stmtCheck->close();
    $stmtInsert->close();
}


function seedItemsInduccion(mysqli $db, int $instrumentoId): void
{
    $items = [
        [1, 'Bienvenida y recepción del personal nuevo o reintegrado a dirección y jefatura directa.', 'Registrar fecha y cumplimiento de la actividad.'],
        [2, 'Solicitud de datos personales: nombre completo, RUT, correo electrónico personal, número de teléfono, dirección, previsión y AFP.', 'Actividad administrativa de ingreso.'],
        [3, 'Solicitud de elaboración de credencial de identificación.', 'Registrar si se solicitó o gestionó credencial.'],
        [4, 'Creación de correo electrónico institucional, si corresponde.', 'Puede marcar No aplica si no corresponde.'],
        [5, 'Realizar enrolamiento de huella digital en reloj control, si corresponde.', 'Puede marcar No aplica si no corresponde.'],
        [6, 'Gestión de solicitud de Licencia Única RAYEN a Servicio de Salud de Magallanes, si corresponde.', 'Puede marcar No aplica si no corresponde.'],
        [7, 'Creación de usuario y clave en RAYEN según funciones que desempeñe, si corresponde.', 'Puede marcar No aplica si no corresponde.'],
        [8, 'Recorrido de planta física, reconocimiento de flujo de evacuación y presentación al equipo de salud, si corresponde.', 'Registrar fecha de inducción local.'],
        [9, 'Entrega de documentos institucionales relacionados a seguridad del usuario.', 'Incluye, según pauta local: CAL 1.1, INS 2.1, AOC 1.1, REG 1.1, RH 4.2, GCL 2.2, GCL 1.5, DP 1.2, DP 3.1 y DP 5.1.'],
        [10, 'Charla de inducción o entrega de tríptico.', 'Registrar fecha y evidencia si corresponde.'],
    ];

    $stmtCheck = $db->prepare("SELECT id FROM acreditacion_observacion_items WHERE instrumento_id = ? AND orden = ? LIMIT 1");
    $stmtInsert = $db->prepare("INSERT INTO acreditacion_observacion_items (instrumento_id, orden, criterio, ayuda, obligatorio, requiere_fecha, tipo_respuesta, activo) VALUES (?, ?, ?, ?, 1, 1, 'si_no', 1)");
    if (!$stmtCheck || !$stmtInsert) { return; }

    foreach ($items as $it) {
        [$orden, $criterio, $ayuda] = $it;
        $stmtCheck->bind_param('ii', $instrumentoId, $orden);
        $stmtCheck->execute();
        $res = $stmtCheck->get_result();
        if ($res && $res->num_rows > 0) { continue; }
        $stmtInsert->bind_param('iiss', $instrumentoId, $orden, $criterio, $ayuda);
        $stmtInsert->execute();
    }

    $stmtCheck->close();
    $stmtInsert->close();
}

function normalizarCodigoInstrumento(string $texto): string
{
    $texto = strtoupper(trim($texto));
    $texto = str_replace(
        ['Á','É','Í','Ó','Ú','Ñ','Ü',' ', '/', '.', ',', ':', ';', '(', ')', '–', '—', '_'],
        ['A','E','I','O','U','N','U','-', '-', '-', '-', '-', '-', '', '', '-', '-', '-'],
        $texto
    );
    $texto = preg_replace('/[^A-Z0-9\-]/', '', $texto);
    $texto = preg_replace('/-+/', '-', (string)$texto);
    return trim((string)$texto, '-');
}

function registrarVinculoInstrumento(mysqli $db, int $instrumentoId, int $pautaId, int $caracteristicaId, int $elementoId, int $puntoId, string $tipo, string $observacion, int $usuarioId): void
{
    if ($instrumentoId <= 0 || !existeTabla($db, 'acreditacion_observacion_instrumento_vinculos')) { return; }
    if ($pautaId <= 0 && $caracteristicaId <= 0 && $elementoId <= 0 && $puntoId <= 0) { return; }

    $sql = "INSERT INTO acreditacion_observacion_instrumento_vinculos
            (instrumento_id, pauta_id, caracteristica_id, elemento_id, punto_verificacion_id, tipo_vinculo, observacion, creado_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    if ($stmt = $db->prepare($sql)) {
        $pautaVal = $pautaId > 0 ? $pautaId : null;
        $carVal = $caracteristicaId > 0 ? $caracteristicaId : null;
        $elemVal = $elementoId > 0 ? $elementoId : null;
        $pvVal = $puntoId > 0 ? $puntoId : null;
        $stmt->bind_param('iiiiissi', $instrumentoId, $pautaVal, $carVal, $elemVal, $pvVal, $tipo, $observacion, $usuarioId);
        $stmt->execute();
        $stmt->close();
    }
}

function crearOActualizarInstrumento(mysqli $db, array $data, int $usuarioId): int
{
    $pauta_id = entero($data['pauta_id'] ?? 0);
    $caracteristica_id = entero($data['caracteristica_id'] ?? 0);
    $elemento_id = entero($data['elemento_id'] ?? 0);
    $punto_id = entero($data['punto_verificacion_id'] ?? 0);

     
     
     
    $pautaVal = $pauta_id > 0 ? $pauta_id : null;
    $caracteristicaVal = $caracteristica_id > 0 ? $caracteristica_id : null;
    $elementoVal = $elemento_id > 0 ? $elemento_id : null;
    $puntoVal = $punto_id > 0 ? $punto_id : null;

    $codigo = limpiar($data['codigo'] ?? '');
    $nombre = limpiar($data['nombre'] ?? '');
    $descripcion = limpiar($data['descripcion'] ?? '');
    $version = limpiar($data['version'] ?? '1.0');
    $umbral = decimalValor($data['umbral_porcentaje'] ?? 75, 75);
    $estado = limpiar($data['estado'] ?? 'vigente');
    $tipo = limpiar($data['tipo_instrumento'] ?? 'digital');
    $origen = limpiar($data['origen_documento'] ?? '');

    if (!in_array($estado, ['borrador','vigente','inactivo'], true)) { $estado = 'borrador'; }
    if (!in_array($tipo, ['digital','consolidado_excel','mixto','induccion'], true)) { $tipo = 'digital'; }
    if ($codigo === '' && $nombre !== '') { $codigo = normalizarCodigoInstrumento($nombre); }
    if ($codigo === '' || $nombre === '') { return 0; }

    $sql = "INSERT INTO acreditacion_observacion_instrumentos
            (pauta_id, caracteristica_id, elemento_id, punto_verificacion_id, tipo_instrumento, codigo, nombre, descripcion, origen_documento, version, umbral_porcentaje, estado, creado_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                pauta_id = VALUES(pauta_id),
                caracteristica_id = VALUES(caracteristica_id),
                elemento_id = VALUES(elemento_id),
                punto_verificacion_id = VALUES(punto_verificacion_id),
                tipo_instrumento = VALUES(tipo_instrumento),
                nombre = VALUES(nombre),
                descripcion = VALUES(descripcion),
                origen_documento = VALUES(origen_documento),
                version = VALUES(version),
                umbral_porcentaje = VALUES(umbral_porcentaje),
                estado = VALUES(estado),
                updated_at = NOW()";

    if (!$stmt = $db->prepare($sql)) {
        $_SESSION['debug_acreditacion_error'] = 'Prepare instrumento: ' . $db->error;
        return 0;
    }

    $stmt->bind_param('iiiissssssdsi', $pautaVal, $caracteristicaVal, $elementoVal, $puntoVal, $tipo, $codigo, $nombre, $descripcion, $origen, $version, $umbral, $estado, $usuarioId);

    if (!$stmt->execute()) {
        $_SESSION['debug_acreditacion_error'] = 'Execute instrumento: ' . $stmt->error;
        $stmt->close();
        return 0;
    }

    $instrumentoId = (int)$stmt->insert_id;
    $stmt->close();

    if ($instrumentoId <= 0) {
        if ($stmtSel = $db->prepare("SELECT id FROM acreditacion_observacion_instrumentos WHERE codigo = ? LIMIT 1")) {
            $stmtSel->bind_param('s', $codigo);
            $stmtSel->execute();
            $rowSel = $stmtSel->get_result()->fetch_assoc();
            $instrumentoId = (int)($rowSel['id'] ?? 0);
            $stmtSel->close();
        }
    }

    if ($instrumentoId > 0) {
        registrarVinculoInstrumento($db, $instrumentoId, $pauta_id, $caracteristica_id, $elemento_id, $punto_id, 'principal', 'Vínculo principal del instrumento.', $usuarioId);
    }

    return $instrumentoId;
}

function excelSerialToDate($valor): ?string
{
    if ($valor === null || $valor === '') { return null; }
    if (is_numeric($valor)) {
        $n = (float)$valor;
        if ($n > 20000 && $n < 60000) {
            $unix = ((int)$n - 25569) * 86400;
            return gmdate('Y-m-d', $unix);
        }
    }
    $txt = trim((string)$valor);
    if ($txt === '') { return null; }
    $ts = strtotime(str_replace('/', '-', $txt));
    return $ts ? date('Y-m-d', $ts) : null;
}

function porcentajeDesdeValor($valor, float $cumplidas, float $total): ?float
{
    if ($valor !== null && $valor !== '') {
        if (is_numeric($valor)) {
            $v = (float)$valor;
            return $v <= 1 ? round($v * 100, 2) : round($v, 2);
        }
        $txt = str_replace(['%', ',', ' '], ['', '.', ''], (string)$valor);
        if (is_numeric($txt)) { return round((float)$txt, 2); }
    }
    return $total > 0 ? round(($cumplidas / $total) * 100, 2) : null;
}

function xlsxColToIndex(string $ref): int
{
    $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
    $num = 0;
    for ($i = 0; $i < strlen($letters); $i++) { $num = $num * 26 + (ord($letters[$i]) - 64); }
    return max(0, $num - 1);
}

function leerXlsxBasico(string $archivo): array
{
    if (!class_exists('ZipArchive')) { throw new Exception('El servidor no tiene habilitada la extensión ZipArchive para leer archivos XLSX.'); }
    $zip = new ZipArchive();
    if ($zip->open($archivo) !== true) { throw new Exception('No se pudo abrir el archivo XLSX.'); }

    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sx = @simplexml_load_string($sharedXml);
        if ($sx) {
            $sharedChildren = $sx->children();
            foreach ($sharedChildren->si as $si) {
                $txt = '';
                if (isset($si->t)) {
                    $txt = (string)$si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $r) { $txt .= (string)$r->t; }
                }
                $shared[] = $txt;
            }
        }
    }

    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($workbookXml === false || $relsXml === false) { throw new Exception('El XLSX no contiene estructura workbook válida.'); }

    $rels = [];
    $rx = @simplexml_load_string($relsXml);
    if ($rx) {
        $relNodes = $rx->children();
        foreach ($relNodes->Relationship as $rel) {
            $attrs = $rel->attributes();
            $target = ltrim((string)$attrs['Target'], '/');
            $rels[(string)$attrs['Id']] = (strpos($target, 'xl/') === 0) ? $target : ('xl/' . $target);
        }
    }

    $sheets = [];
    $wx = @simplexml_load_string($workbookXml);
    if ($wx) {
        $wbChildren = $wx->children();
        foreach ($wbChildren->sheets->sheet as $sheet) {
            $attrs = $sheet->attributes();
            $ridAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string)$ridAttrs['id'];
            $nombre = (string)$attrs['name'];
            if (!isset($rels[$rid])) { continue; }
            $xmlSheet = $zip->getFromName($rels[$rid]);
            if ($xmlSheet === false) { continue; }
            $sx = @simplexml_load_string($xmlSheet);
            if (!$sx) { continue; }
            $rows = [];
            $sheetChildren = $sx->children();
            foreach ($sheetChildren->sheetData->row as $row) {
                $rIndex = (int)$row['r'];
                if ($rIndex <= 0) { $rIndex = count($rows) + 1; }
                if (!isset($rows[$rIndex])) { $rows[$rIndex] = []; }
                foreach ($row->c as $c) {
                    $ref = (string)$c['r'];
                    $col = xlsxColToIndex($ref);
                    $type = (string)$c['t'];
                    $val = isset($c->v) ? (string)$c->v : '';
                    if ($type === 's') {
                        $val = $shared[(int)$val] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $val = isset($c->is->t) ? (string)$c->is->t : '';
                    } elseif ($val !== '' && is_numeric($val)) {
                        $val = (float)$val;
                    }
                    $rows[$rIndex][$col] = $val;
                }
            }
            ksort($rows);
            $sheets[$nombre] = $rows;
        }
    }

    $zip->close();
    return $sheets;
}

function obtenerTextoFila(array $fila): string
{
    $partes = [];
    foreach ($fila as $v) {
        $t = trim((string)$v);
        if ($t !== '') { $partes[] = $t; }
    }
    return implode(' ', $partes);
}

function codigoDesdeTituloIndicador(string $titulo): string
{
    $t = strtoupper($titulo);
    if (preg_match('/(GCL)\s*([0-9]+)\.([0-9]+)\.([0-9]+)/', $t, $m)) {
        $base = $m[1] . '-' . $m[2] . '-' . $m[3] . '-' . $m[4];
    } elseif (preg_match('/(GCL)\s*([0-9]+)\.([0-9]+)/', $t, $m)) {
        $base = $m[1] . '-' . $m[2] . '-' . $m[3];
    } else {
        $base = 'INDICADOR';
    }
    if (strpos($t, 'ANTISEPT') !== false) { $base .= '-ANTISEPTICOS'; }
    elseif (strpos($t, 'PRECAUC') !== false) { $base .= '-PRECAUCIONES-ESTANDAR'; }
    elseif (strpos($t, 'HIGIENE') !== false) { $base .= '-HIGIENE-MANOS'; }
    return normalizarCodigoInstrumento($base);
}

function nombreDesdeTituloIndicador(string $titulo): string
{
    $titulo = trim($titulo);
    if ($titulo === '') { return 'Indicador de acreditación'; }
    $titulo = preg_replace('/^PLANILLA DE DATOS PARA LA EVALUACIÓN DEL INDICADOR\s*-\s*/iu', '', $titulo);
    return trim((string)$titulo);
}

function importarConsolidadoXlsx(mysqli $db, string $archivo, string $nombreArchivo, int $establecimientoId, string $establecimientoTextoForm, int $evaluacionId, int $pautaId, int $caracteristicaId, int $usuarioId, float $umbral, bool $reemplazar): array
{
    $sheets = leerXlsxBasico($archivo);
    $creados = 0; $omitidos = 0; $errores = [];

    foreach ($sheets as $sheetName => $rows) {
        $tituloActual = '';
        $establecimientoTexto = $establecimientoTextoForm;
        $unidad = trim(str_ireplace('PV ', '', $sheetName));
        $instrumentoId = 0;
        $headerActivo = false;

        foreach ($rows as $rowNum => $fila) {
            $texto = obtenerTextoFila($fila);
            if ($texto === '') { continue; }

            if (stripos($texto, 'CESFAM') !== false || stripos($texto, 'CECOSF') !== false || stripos($texto, 'POSTA') !== false) {
                $establecimientoTexto = trim($texto);
                if (strpos($establecimientoTexto, ' - ') !== false) {
                    $parts = array_map('trim', explode(' - ', $establecimientoTexto));
                    if (count($parts) >= 2 && $unidad === '') { $unidad = end($parts); }
                }
            }

            if (stripos($texto, 'PLANILLA DE DATOS PARA LA EVALUACIÓN DEL INDICADOR') !== false) {
                $tituloActual = $texto;
                $codigo = codigoDesdeTituloIndicador($tituloActual);
                $nombre = nombreDesdeTituloIndicador($tituloActual);
                $instrumentoId = crearOActualizarInstrumento($db, [
                    'pauta_id' => $pautaId,
                    'caracteristica_id' => $caracteristicaId,
                    'elemento_id' => 0,
                    'punto_verificacion_id' => 0,
                    'tipo_instrumento' => 'consolidado_excel',
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'descripcion' => 'Instrumento creado automáticamente desde consolidado Excel: ' . $nombreArchivo,
                    'origen_documento' => $nombreArchivo,
                    'version' => '1.0',
                    'umbral_porcentaje' => $umbral,
                    'estado' => 'vigente'
                ], $usuarioId);
                $headerActivo = false;
                continue;
            }

            if (stripos($texto, 'Mes/año') !== false) {
                $headerActivo = true;
                continue;
            }

            if (!$headerActivo || $instrumentoId <= 0) { continue; }

            $periodo = $fila[1] ?? null;
            $cumplidasRaw = $fila[2] ?? null;
            $totalRaw = $fila[3] ?? null;
            $porcentajeRaw = $fila[4] ?? null;
            $resultado = trim((string)($fila[5] ?? ''));
            $obs = trim((string)($fila[6] ?? ''));

            if (is_string($periodo) && preg_match('/total/i', $periodo)) { continue; }
            if ($periodo === null || $periodo === '' || $totalRaw === null || $totalRaw === '') { continue; }

            $fechaPeriodo = excelSerialToDate($periodo);
            if (!$fechaPeriodo) { $omitidos++; continue; }
            $cumplidas = is_numeric($cumplidasRaw) ? (float)$cumplidasRaw : 0;
            $total = is_numeric($totalRaw) ? (float)$totalRaw : 0;
            if ($total <= 0) { $omitidos++; continue; }
            $porcentaje = porcentajeDesdeValor($porcentajeRaw, $cumplidas, $total);
            $cumple = $porcentaje !== null ? (($porcentaje >= $umbral) ? 1 : 0) : null;
            $mes = (int)date('n', strtotime($fechaPeriodo));
            $anio = (int)date('Y', strtotime($fechaPeriodo));
            $unidadFinal = $unidad !== '' ? $unidad : $sheetName;

            if ($reemplazar) {
                if ($stmtDel = $db->prepare("DELETE FROM acreditacion_observacion_consolidados WHERE instrumento_id = ? AND establecimiento_id <=> ? AND unidad_evaluada = ? AND mes_evaluacion = ? AND anio_evaluacion = ?")) {
                    $stmtDel->bind_param('iisii', $instrumentoId, $establecimientoId, $unidadFinal, $mes, $anio);
                    $stmtDel->execute();
                    $stmtDel->close();
                }
            }

            $sql = "INSERT INTO acreditacion_observacion_consolidados
                    (instrumento_id, evaluacion_id, establecimiento_id, establecimiento_texto, unidad_evaluada, periodo_fecha, mes_evaluacion, anio_evaluacion, cumplidas, total, porcentaje_cumplimiento, cumple_umbral, resultado_texto, observaciones, origen_archivo, hoja_excel, fila_origen, creado_por)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            if ($stmt = $db->prepare($sql)) {
                $evalVal = $evaluacionId > 0 ? $evaluacionId : null;
                $estVal = $establecimientoId > 0 ? $establecimientoId : null;
                $stmt->bind_param('iiisssiidddissssii', $instrumentoId, $evalVal, $estVal, $establecimientoTexto, $unidadFinal, $fechaPeriodo, $mes, $anio, $cumplidas, $total, $porcentaje, $cumple, $resultado, $obs, $nombreArchivo, $sheetName, $rowNum, $usuarioId);
                if ($stmt->execute()) { $creados++; } else { $omitidos++; $errores[] = $stmt->error; }
                $stmt->close();
            }
        }
    }

    return ['creados'=>$creados, 'omitidos'=>$omitidos, 'errores'=>$errores];
}

function crearRespuestasPendientes(mysqli $db, int $aplicacionId, int $instrumentoId): void
{
    $sql = "INSERT IGNORE INTO acreditacion_observacion_respuestas (aplicacion_id, item_id, respuesta)
            SELECT ?, id, 'pendiente'
            FROM acreditacion_observacion_items
            WHERE instrumento_id = ? AND activo = 1
            ORDER BY orden ASC";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('ii', $aplicacionId, $instrumentoId);
        $stmt->execute();
        $stmt->close();
    }
}

function recalcularAplicacion(mysqli $db, int $aplicacionId): void
{
    $sqlInst = "SELECT a.instrumento_id, i.umbral_porcentaje
                FROM acreditacion_observacion_aplicaciones a
                INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
                WHERE a.id = ? LIMIT 1";
    $umbral = 75.00;
    if ($stmt = $db->prepare($sqlInst)) {
        $stmt->bind_param('i', $aplicacionId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) { $umbral = (float)$row['umbral_porcentaje']; }
        $stmt->close();
    }

    $sql = "SELECT
                SUM(CASE WHEN r.respuesta = 'cumple' THEN 1 ELSE 0 END) AS cumple,
                SUM(CASE WHEN r.respuesta = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
                SUM(CASE WHEN r.respuesta = 'no_aplica' THEN 1 ELSE 0 END) AS no_aplica,
                SUM(CASE WHEN r.respuesta IN ('cumple','no_cumple') THEN 1 ELSE 0 END) AS total_evaluable,
                SUM(CASE WHEN r.respuesta = 'pendiente' THEN 1 ELSE 0 END) AS pendientes
            FROM acreditacion_observacion_respuestas r
            WHERE r.aplicacion_id = ?";
    $cumple = 0; $noCumple = 0; $noAplica = 0; $total = 0; $pendientes = 0;
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $aplicacionId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $cumple = (int)$row['cumple'];
            $noCumple = (int)$row['no_cumple'];
            $noAplica = (int)$row['no_aplica'];
            $total = (int)$row['total_evaluable'];
            $pendientes = (int)$row['pendientes'];
        }
        $stmt->close();
    }

    $porcentaje = $total > 0 ? round(($cumple / $total) * 100, 2) : null;
    $cumpleUmbral = $porcentaje !== null ? (($porcentaje >= $umbral) ? 1 : 0) : null;
    $estado = $pendientes > 0 ? 'en_proceso' : 'finalizada';
    $fechaFinal = $pendientes > 0 ? null : date('Y-m-d H:i:s');

    $sqlUpd = "UPDATE acreditacion_observacion_aplicaciones
               SET total_items = ?, cumple_items = ?, no_cumple_items = ?, no_aplica_items = ?,
                   porcentaje_cumplimiento = ?, cumple_umbral = ?, estado = ?,
                   fecha_finalizacion = CASE WHEN ? IS NULL THEN fecha_finalizacion ELSE ? END,
                   updated_at = NOW()
               WHERE id = ?";
    if ($stmt = $db->prepare($sqlUpd)) {
        $stmt->bind_param('iiiidisssi', $total, $cumple, $noCumple, $noAplica, $porcentaje, $cumpleUmbral, $estado, $fechaFinal, $fechaFinal, $aplicacionId);
        $stmt->execute();
        $stmt->close();
    }
}


function importarConsolidadoCsv(mysqli $db, string $archivo, string $nombreArchivo, int $establecimientoId, string $establecimientoTexto, int $evaluacionId, int $pautaId, int $caracteristicaId, int $usuarioId, float $umbral, bool $reemplazar): array
{
    $creados = 0; $omitidos = 0; $errores = [];
    $fh = fopen($archivo, 'r');
    if (!$fh) { throw new Exception('No se pudo abrir el archivo CSV.'); }

    $delim = ';';
    $first = fgets($fh);
    if ($first === false) { fclose($fh); return ['creados'=>0,'omitidos'=>0,'errores'=>['Archivo vacío']]; }
    if (substr_count($first, ',') > substr_count($first, ';')) { $delim = ','; }
    rewind($fh);

    $header = null;
    $instrumentoId = 0;
    while (($row = fgetcsv($fh, 0, $delim)) !== false) {
        $row = array_map(static function($v){ return trim((string)$v); }, $row);
        if ($header === null) {
            $header = array_map(static function($v){ return strtolower(trim((string)$v)); }, $row);
            continue;
        }
        if (count(array_filter($row, static fn($v) => $v !== '')) === 0) { continue; }

        $get = function(array $posibles) use ($header, $row) {
            foreach ($posibles as $p) {
                $idx = array_search(strtolower($p), $header, true);
                if ($idx !== false) { return $row[$idx] ?? ''; }
            }
            return '';
        };

        $codigo = $get(['codigo','codigo_instrumento','indicador','código']);
        $nombre = $get(['instrumento','nombre','nombre_instrumento','indicador_nombre']);
        $unidad = $get(['unidad','unidad_evaluada','punto','punto_verificacion']);
        $periodo = $get(['mes/año','mes_anio','periodo','fecha','periodo_fecha']);
        $cumplidasRaw = $get(['cumplidas','cumple','n_cumplidas']);
        $totalRaw = $get(['total','evaluadas','n_total']);
        $porcentajeRaw = $get(['% cumplimiento','porcentaje','porcentaje_cumplimiento']);
        $resultado = $get(['cumple/no cumple','resultado','cumple_umbral']);
        $obs = $get(['observaciones','observacion']);

        if ($codigo === '' && $nombre !== '') { $codigo = normalizarCodigoInstrumento($nombre); }
        if ($codigo === '') { $codigo = 'CONSOLIDADO-CSV'; }
        if ($nombre === '') { $nombre = $codigo; }

        if ($instrumentoId <= 0 || $codigo !== '') {
            $instrumentoId = crearOActualizarInstrumento($db, [
                'pauta_id' => $pautaId,
                'caracteristica_id' => $caracteristicaId,
                'elemento_id' => 0,
                'punto_verificacion_id' => 0,
                'tipo_instrumento' => 'consolidado_excel',
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => 'Instrumento creado automáticamente desde consolidado CSV: ' . $nombreArchivo,
                'origen_documento' => $nombreArchivo,
                'version' => '1.0',
                'umbral_porcentaje' => $umbral,
                'estado' => 'vigente'
            ], $usuarioId);
        }

        $fechaPeriodo = excelSerialToDate($periodo);
        $cumplidas = is_numeric(str_replace(',', '.', $cumplidasRaw)) ? (float)str_replace(',', '.', $cumplidasRaw) : 0;
        $total = is_numeric(str_replace(',', '.', $totalRaw)) ? (float)str_replace(',', '.', $totalRaw) : 0;
        if ($instrumentoId <= 0 || !$fechaPeriodo || $unidad === '' || $total <= 0) { $omitidos++; continue; }

        $porcentaje = porcentajeDesdeValor($porcentajeRaw, $cumplidas, $total);
        $cumple = $porcentaje !== null ? (($porcentaje >= $umbral) ? 1 : 0) : null;
        $mes = (int)date('n', strtotime($fechaPeriodo));
        $anio = (int)date('Y', strtotime($fechaPeriodo));

        if ($reemplazar) {
            if ($stmtDel = $db->prepare("DELETE FROM acreditacion_observacion_consolidados WHERE instrumento_id = ? AND establecimiento_id <=> ? AND unidad_evaluada = ? AND mes_evaluacion = ? AND anio_evaluacion = ?")) {
                $stmtDel->bind_param('iisii', $instrumentoId, $establecimientoId, $unidad, $mes, $anio);
                $stmtDel->execute();
                $stmtDel->close();
            }
        }

        $sql = "INSERT INTO acreditacion_observacion_consolidados
                (instrumento_id, evaluacion_id, establecimiento_id, establecimiento_texto, unidad_evaluada, periodo_fecha, mes_evaluacion, anio_evaluacion, cumplidas, total, porcentaje_cumplimiento, cumple_umbral, resultado_texto, observaciones, origen_archivo, hoja_excel, fila_origen, creado_por)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CSV', NULL, ?)";
        if ($stmt = $db->prepare($sql)) {
            $evalVal = $evaluacionId > 0 ? $evaluacionId : null;
            $estVal = $establecimientoId > 0 ? $establecimientoId : null;
            $stmt->bind_param('iiisssiidddisssi', $instrumentoId, $evalVal, $estVal, $establecimientoTexto, $unidad, $fechaPeriodo, $mes, $anio, $cumplidas, $total, $porcentaje, $cumple, $resultado, $obs, $nombreArchivo, $usuarioId);
            if ($stmt->execute()) { $creados++; } else { $omitidos++; $errores[] = $stmt->error; }
            $stmt->close();
        }
    }
    fclose($fh);
    return ['creados'=>$creados, 'omitidos'=>$omitidos, 'errores'=>$errores];
}





$usuarioId = (int)($_SESSION['id_usuario'] ?? 0);
$rolSesion = (int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? ($_SESSION['usuario']['tipos_roles'] ?? 0));
$rolNombre = strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? ($_SESSION['usuario']['rol'] ?? '')));
$esAdmin = ($rolSesion === 1) || strpos($rolNombre, 'admin') !== false || strpos($rolNombre, 'super') !== false;

$puedeVer = $esAdmin
    || tienePermisoAcreditacion()
    || tienePermisoAcreditacion('Aplicar Pautas')
    || tienePermisoAcreditacion('Ver Aplicaciones Pautas')
    || tienePermisoAcreditacion('Pautas de Observación')
    || tienePermisoAcreditacion('Ver Pautas Observación');

$puedeAplicar = $esAdmin
    || tienePermisoAcreditacion('Aplicar Pautas')
    || tienePermisoAcreditacion('Gestionar Aplicaciones Pautas')
    || tienePermisoAcreditacion('Gestionar Pautas Observación');

$puedeAplicacionMasiva = $esAdmin
    || tienePermisoAcreditacion('Aplicación Masiva Pautas')
    || tienePermisoAcreditacion('Gestionar Aplicaciones Pautas')
    || tienePermisoAcreditacion('Gestionar Pautas Observación');

$puedeImportarConsolidado = $esAdmin
    || tienePermisoAcreditacion('Importar Consolidados Pautas')
    || tienePermisoAcreditacion('Gestionar Aplicaciones Pautas')
    || tienePermisoAcreditacion('Gestionar Pautas Observación');

$puedeGestionar = $puedeAplicar || $puedeAplicacionMasiva || $puedeImportarConsolidado;

$puedeEliminar = $esAdmin
    || tienePermisoAcreditacion('Eliminar Aplicaciones Pautas')
    || tienePermisoAcreditacion('Eliminar Pautas Observación');

$puedeVerTodos = $esAdmin || !empty($_SESSION['acceso_todos_establecimientos']) || tienePermisoAcreditacion('Ver Todos los Establecimientos');

if (!$puedeVer) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

$mensaje_exito = '';
$mensaje_error = '';
$mensaje_advertencia = '';
$erroresMig = asegurarTablasObservacion($dbAcreditacion);
if (!empty($erroresMig)) {
    $mensaje_advertencia = 'No se pudieron crear todas las tablas de observación automáticamente: ' . implode(' | ', $erroresMig);
}




function obtenerUsuariosSistema(mysqli $db): array
{
    if (!existeTabla($db, 'usuarios')) { return []; }
    $idCol = columnaDisponible($db, 'usuarios', ['id','id_usuario','usuario_id']);
    if (!$idCol) { return []; }
    $nombreCol = columnaDisponible($db, 'usuarios', ['nombre_cuenta','nombre','nombres','usuario','run']);
    $rutCol = columnaDisponible($db, 'usuarios', ['run','rut','rut_usuario']);
    $correoCol = columnaDisponible($db, 'usuarios', ['email','correo','correo_electronico','email_institucional']);
    $estadoCol = columnaDisponible($db, 'usuarios', ['estado','activo']);

    $select = ["`$idCol` AS id"];
    $select[] = $nombreCol ? "`$nombreCol` AS nombre" : "CAST(`$idCol` AS CHAR) AS nombre";
    $select[] = $rutCol ? "`$rutCol` AS rut" : "'' AS rut";
    $select[] = $correoCol ? "`$correoCol` AS correo" : "'' AS correo";
    $where = '';
    if ($estadoCol) {
        $where = "WHERE (`$estadoCol` = 1 OR `$estadoCol` = '1' OR LOWER(`$estadoCol`) IN ('activo','activa','habilitado','habilitada'))";
    }
    $sql = "SELECT " . implode(',', $select) . " FROM usuarios $where ORDER BY " . ($nombreCol ? "`$nombreCol`" : "`$idCol`") . " ASC LIMIT 3000";
    $out = [];
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) { $out[] = $row; }
    }
    return $out;
}

function obtenerEstablecimientosSistema(mysqli $db): array
{
    $tabla = existeTabla($db, 'establecimientos') ? 'establecimientos' : (existeTabla($db, 'establecimiento') ? 'establecimiento' : '');
    if ($tabla === '') { return []; }
    $idCol = columnaDisponible($db, $tabla, ['id','id_establecimiento','establecimiento_id']);
    $nombreCol = columnaDisponible($db, $tabla, ['nombre','establecimiento','nombre_establecimiento','descripcion','titulo']);
    if (!$idCol || !$nombreCol) { return []; }
    $tipoCol = columnaDisponible($db, $tabla, ['tipo','tipo_establecimiento','categoria']);
    $estadoCol = columnaDisponible($db, $tabla, ['estado','activo']);

    $select = ["`$idCol` AS id", "`$nombreCol` AS nombre"];
    $select[] = $tipoCol ? "`$tipoCol` AS tipo" : "'' AS tipo";
    $where = '';
    if ($estadoCol) {
        $where = "WHERE (`$estadoCol` = 1 OR `$estadoCol` = '1' OR LOWER(`$estadoCol`) IN ('activo','activa','habilitado','habilitada'))";
    }
    $sql = "SELECT " . implode(',', $select) . " FROM `$tabla` $where ORDER BY `$nombreCol` ASC";
    $out = [];
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) { $out[] = $row; }
    }
    return $out;
}

$usuarios = obtenerUsuariosSistema($dbPrincipal);
$mapUsuarios = [];
foreach ($usuarios as $u) { $mapUsuarios[(int)$u['id']] = $u; }
$usuarioActualNombre = $mapUsuarios[$usuarioId]['nombre'] ?? ($_SESSION['nombre_usuario'] ?? $_SESSION['nombre'] ?? $_SESSION['usuario_nombre'] ?? 'Usuario actual');
$usuarioActualRut = $mapUsuarios[$usuarioId]['rut'] ?? ($_SESSION['rut'] ?? '');
$establecimientos = obtenerEstablecimientosSistema($dbPrincipal);
$mapEst = [];
foreach ($establecimientos as $e) { $mapEst[(int)$e['id']] = $e; }




$pautas = [];
if (existeTabla($dbAcreditacion, 'acreditacion_pautas')) {
    $res = $dbAcreditacion->query("SELECT id, nombre, version, estado FROM acreditacion_pautas ORDER BY id DESC");
    if ($res) { while ($r = $res->fetch_assoc()) { $pautas[] = $r; } }
}

$caracteristicas = [];
if (existeTabla($dbAcreditacion, 'acreditacion_caracteristicas')) {
    $sql = "SELECT ca.id, ca.codigo, ca.nombre, ca.descripcion, ca.umbral_texto, ca.umbral_porcentaje,
                   c.codigo AS componente_codigo, a.codigo AS ambito_codigo, p.nombre AS pauta_nombre, p.id AS pauta_id
            FROM acreditacion_caracteristicas ca
            INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            INNER JOIN acreditacion_pautas p ON p.id = a.pauta_id
            ORDER BY a.codigo, c.codigo, ca.codigo";
    $res = $dbAcreditacion->query($sql);
    if ($res) { while ($r = $res->fetch_assoc()) { $caracteristicas[] = $r; } }
}

$elementos = [];
if (existeTabla($dbAcreditacion, 'acreditacion_elementos')) {
    $res = $dbAcreditacion->query("SELECT id, caracteristica_id, codigo, descripcion FROM acreditacion_elementos ORDER BY caracteristica_id, orden_visual, id");
    if ($res) { while ($r = $res->fetch_assoc()) { $elementos[] = $r; } }
}

$puntos = [];
if (existeTabla($dbAcreditacion, 'acreditacion_puntos_verificacion')) {
    $res = $dbAcreditacion->query("SELECT id, caracteristica_id, codigo, nombre FROM acreditacion_puntos_verificacion ORDER BY caracteristica_id, orden_visual, id");
    if ($res) { while ($r = $res->fetch_assoc()) { $puntos[] = $r; } }
}

$evaluaciones = [];
if (existeTabla($dbAcreditacion, 'acreditacion_evaluaciones')) {
    $res = $dbAcreditacion->query("SELECT id, pauta_id, establecimiento_id, nombre, responsable_id, fecha_inicio, fecha_cierre, estado FROM acreditacion_evaluaciones ORDER BY id DESC LIMIT 100");
    if ($res) { while ($r = $res->fetch_assoc()) { $evaluaciones[] = $r; } }
}




if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = limpiar($_POST['accion'] ?? '');
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $accionPermitida = false;

        if (in_array($accion, ['crear_aplicacion', 'guardar_respuestas', 'subir_evidencia', 'guardar_firma_funcionario', 'anular_aplicacion'], true)) {
            $accionPermitida = $puedeAplicar;
        } elseif ($accion === 'crear_aplicacion_masiva') {
            $accionPermitida = $puedeAplicacionMasiva;
        } elseif ($accion === 'importar_consolidado_excel') {
            $accionPermitida = $puedeImportarConsolidado;
        } elseif ($accion === 'eliminar_aplicacion') {
            $accionPermitida = $puedeEliminar;
        }

        if (!$accionPermitida) {
            $mensaje_error = 'No tienes permiso para aplicar pautas o realizar esta acción.';
        } else {
 

 

if ($accion === 'importar_consolidado_excel') {
            if (empty($_FILES['archivo_consolidado']['name'])) {
                $mensaje_error = 'Debes seleccionar un archivo Excel/CSV.';
            } else {
                $ext = strtolower(pathinfo($_FILES['archivo_consolidado']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['xlsx','csv'], true)) {
                    $mensaje_error = 'Formato no permitido. Usa XLSX o CSV.';
                } else {
                    try {
                        $establecimientoId = entero($_POST['establecimiento_id'] ?? 0);
                        $establecimientoTexto = '';
                        if ($establecimientoId > 0 && isset($mapEst[$establecimientoId])) {
                            $establecimientoTexto = limpiar($mapEst[$establecimientoId]['nombre'] ?? '');
                        }
                        if ($establecimientoTexto === '') { $establecimientoTexto = limpiar($_POST['establecimiento_texto'] ?? ''); }

                        if ($ext === 'xlsx') {
                            $resultadoImport = importarConsolidadoXlsx(
                                $dbAcreditacion,
                                $_FILES['archivo_consolidado']['tmp_name'],
                                basename($_FILES['archivo_consolidado']['name']),
                                $establecimientoId,
                                $establecimientoTexto,
                                entero($_POST['evaluacion_id'] ?? 0),
                                entero($_POST['pauta_id'] ?? 0),
                                entero($_POST['caracteristica_id'] ?? 0),
                                $usuarioId,
                                decimalValor($_POST['umbral_porcentaje'] ?? 75, 75),
                                isset($_POST['reemplazar_periodo'])
                            );
                        } else {
                            $resultadoImport = importarConsolidadoCsv(
                                $dbAcreditacion,
                                $_FILES['archivo_consolidado']['tmp_name'],
                                basename($_FILES['archivo_consolidado']['name']),
                                $establecimientoId,
                                $establecimientoTexto,
                                entero($_POST['evaluacion_id'] ?? 0),
                                entero($_POST['pauta_id'] ?? 0),
                                entero($_POST['caracteristica_id'] ?? 0),
                                $usuarioId,
                                decimalValor($_POST['umbral_porcentaje'] ?? 75, 75),
                                isset($_POST['reemplazar_periodo'])
                            );
                        }

                        registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, 'importar_consolidado_excel', 'acreditacion_observacion_consolidados', null, 'Importación Excel. Creados: '.$resultadoImport['creados'].'; omitidos: '.$resultadoImport['omitidos']);
                        header('Location: AcreditacionAplicarPautas.php?ok=consolidado&creados=' . (int)$resultadoImport['creados'] . '&omitidos=' . (int)$resultadoImport['omitidos']);
                        exit();
                    } catch (Exception $e) {
                        $mensaje_error = 'Error al importar consolidado: ' . $e->getMessage();
                    }
                }
            }
        }

 

if ($accion === 'crear_aplicacion' || $accion === 'crear_aplicacion_masiva') {
            $instrumento_id = entero($_POST['instrumento_id'] ?? 0);
            $instrumentoConfig = obtenerInstrumentoConfig($dbAcreditacion, $instrumento_id);

             
             
            $evaluacion_id = 0;
            $establecimiento_id = entero($_POST['establecimiento_id'] ?? 0);
            $asignacion_id = entero($_POST['asignacion_id'] ?? 0);
            $unidad = limpiar($_POST['unidad_evaluada'] ?? '');
            if ($unidad === '') { $unidad = 'Aplicación de pauta'; }
            $fecha_obs = normalizarFechaInput($_POST['fecha_observacion'] ?? date('Y-m-d'));
            $mes = $fecha_obs !== '' ? (int)date('n', strtotime($fecha_obs)) : (int)date('n');
            $anio = $fecha_obs !== '' ? (int)date('Y', strtotime($fecha_obs)) : (int)date('Y');
            $evaluador_id = $usuarioId;
            $responsable_id = $usuarioId;
            $aplicado_por = $usuarioId;
            $obs_general = limpiar($_POST['observacion_general'] ?? '');
            $fecha_ingreso_funcionario = normalizarFechaInput($_POST['funcionario_fecha_ingreso'] ?? '');

            $tipoSujeto = $instrumentoConfig ? (string)($instrumentoConfig['tipo_sujeto_evaluado'] ?? 'funcionario') : 'funcionario';
            if (!in_array($tipoSujeto, ['funcionario','paciente','unidad','documento'], true)) { $tipoSujeto = 'funcionario'; }
            $requiereRutPaciente = $instrumentoConfig ? (int)($instrumentoConfig['requiere_rut_paciente'] ?? 0) : 0;
            if ($tipoSujeto === 'paciente') { $requiereRutPaciente = 1; }
            $plazoDias = $instrumentoConfig ? max(0, (int)($instrumentoConfig['plazo_cumplimiento_dias'] ?? 5)) : 5;
            $fechaLimitePost = normalizarFechaInput($_POST['fecha_limite'] ?? '');
            $fechaLimiteAuto = $fechaLimitePost !== '' ? $fechaLimitePost : sumarDiasFecha($fecha_obs ?: date('Y-m-d'), $plazoDias);
            $fechaInicioVal = date('Y-m-d H:i:s');
            $fechaCierreVal = null;

            $rutPaciente = normalizarRutTexto($_POST['rut_paciente'] ?? '');
            $nombrePaciente = limpiar($_POST['nombre_paciente'] ?? '');

            $funcionarios = [];
            if ($accion === 'crear_aplicacion_masiva' && $tipoSujeto !== 'funcionario') {
                $mensaje_error = 'La asignación masiva solo está habilitada para pautas de funcionario. Para pautas de paciente, unidad o documento use Asignar individual.';
            } elseif ($accion === 'crear_aplicacion') {
                if ($tipoSujeto === 'paciente') {
                    $funcionarios[] = [
                        'usuario_id' => 0,
                        'nombre' => $nombrePaciente !== '' ? $nombrePaciente : 'Paciente / registro clínico',
                        'rut' => '',
                        'cargo' => 'Paciente / registro clínico',
                        'correo' => '',
                        'fecha_ingreso' => ''
                    ];
                } elseif ($tipoSujeto === 'unidad') {
                    $funcionarios[] = [
                        'usuario_id' => 0,
                        'nombre' => $unidad,
                        'rut' => '',
                        'cargo' => 'Unidad / sector evaluado',
                        'correo' => '',
                        'fecha_ingreso' => ''
                    ];
                } elseif ($tipoSujeto === 'documento') {
                    $funcionarios[] = [
                        'usuario_id' => 0,
                        'nombre' => 'Documento / evidencia evaluada',
                        'rut' => '',
                        'cargo' => 'Documento / evidencia',
                        'correo' => '',
                        'fecha_ingreso' => ''
                    ];
                } else {
                    $uid = entero($_POST['funcionario_usuario_id'] ?? 0);
                    $nombre = limpiar($_POST['funcionario_nombre'] ?? '');
                    $rut = normalizarRutTexto($_POST['funcionario_rut'] ?? '');
                    $cargo = limpiar($_POST['funcionario_cargo'] ?? '');
                    $correo = limpiar($_POST['funcionario_correo'] ?? '');
                    $fechaIngreso = normalizarFechaInput($_POST['funcionario_fecha_ingreso'] ?? $fecha_ingreso_funcionario ?? '');
                    if ($uid > 0 && isset($mapUsuarios[$uid])) {
                        $u = $mapUsuarios[$uid];
                        if ($nombre === '') { $nombre = limpiar($u['nombre'] ?? ''); }
                        if ($rut === '') { $rut = normalizarRutTexto($u['rut'] ?? ''); }
                        if ($correo === '') { $correo = limpiar($u['correo'] ?? ''); }
                    }
                    $funcionarios[] = ['usuario_id'=>$uid, 'nombre'=>$nombre, 'rut'=>$rut, 'cargo'=>$cargo, 'correo'=>$correo, 'fecha_ingreso'=>$fechaIngreso];
                }
            } else {
                $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['funcionarios_ids'] ?? [])))));
                foreach ($ids as $uid) {
                    if (!isset($mapUsuarios[$uid])) { continue; }
                    $u = $mapUsuarios[$uid];
                    $funcionarios[] = ['usuario_id'=>$uid, 'nombre'=>limpiar($u['nombre'] ?? ''), 'rut'=>normalizarRutTexto($u['rut'] ?? ''), 'cargo'=>'', 'correo'=>limpiar($u['correo'] ?? ''), 'fecha_ingreso'=>$fecha_ingreso_funcionario];
                }
                $manual = trim((string)($_POST['funcionarios_manual'] ?? ''));
                if ($manual !== '') {
                    foreach (preg_split('/\r\n|\r|\n/', $manual) as $linea) {
                        $f = parseFuncionarioLinea($linea);
                        if ($f) { $funcionarios[] = $f; }
                    }
                }
                $unicos = [];
                foreach ($funcionarios as $f) {
                    $key = !empty($f['usuario_id']) ? 'u:' . (int)$f['usuario_id'] : (!empty($f['rut']) ? 'r:' . strtoupper($f['rut']) : 'n:' . strtolower($f['nombre']));
                    if ($key !== 'n:') { $unicos[$key] = $f; }
                }
                $funcionarios = array_values($unicos);
            }

            if ($mensaje_error === '' && $instrumento_id <= 0) {
                $mensaje_error = 'Debes seleccionar una pauta de observación.';
            } elseif ($mensaje_error === '' && !$instrumentoConfig) {
                $mensaje_error = 'No se encontró la configuración de la pauta seleccionada.';
            } elseif ($mensaje_error === '' && $establecimiento_id <= 0) {
                $mensaje_error = 'Debes seleccionar establecimiento.';
            } elseif ($mensaje_error === '' && $fecha_obs === '') {
                $mensaje_error = 'Debes ingresar fecha de aplicación.';
            } elseif ($mensaje_error === '' && $requiereRutPaciente === 1 && $rutPaciente === '') {
                $mensaje_error = 'Esta pauta requiere RUT del paciente. Debes ingresarlo antes de crear la aplicación.';
            } elseif ($mensaje_error === '' && empty($funcionarios)) {
                $mensaje_error = $tipoSujeto === 'funcionario'
                    ? 'Debes seleccionar o ingresar al menos un funcionario observado.'
                    : 'No se pudo preparar el sujeto evaluado de la pauta.';
            } else if ($mensaje_error === '') {
                $creados = 0; $omitidos = 0;
                $dbAcreditacion->begin_transaction();
                try {
                    $sql = "INSERT INTO acreditacion_observacion_aplicaciones
                            (asignacion_id, instrumento_id, evaluacion_id, establecimiento_id, unidad_evaluada, fecha_observacion,
                             rut_paciente, nombre_paciente, mes_evaluacion, anio_evaluacion, evaluador_id, responsable_calidad_id,
                             aplicado_por, fecha_inicio, fecha_cierre,
                             funcionario_observado_usuario_id, funcionario_observado_nombre, funcionario_observado_rut,
                             funcionario_observado_cargo, funcionario_observado_correo, funcionario_fecha_ingreso,
                             fecha_limite, observacion_general, estado, creado_por)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?)";
                    $stmt = $dbAcreditacion->prepare($sql);
                    if (!$stmt) { throw new Exception($dbAcreditacion->error); }

                    foreach ($funcionarios as $f) {
                        $uid = (int)($f['usuario_id'] ?? 0);
                        $nombre = limpiar($f['nombre'] ?? '');
                        $rut = normalizarRutTexto($f['rut'] ?? '');
                        $cargo = limpiar($f['cargo'] ?? '');
                        $correo = limpiar($f['correo'] ?? '');
                        $fechaIngreso = normalizarFechaInput($f['fecha_ingreso'] ?? $fecha_ingreso_funcionario ?? '');
                        if ($nombre === '' && $rut === '' && $tipoSujeto === 'funcionario') { $omitidos++; continue; }

                        $asigVal = $asignacion_id > 0 ? $asignacion_id : null;
                        $evalIdVal = null;
                        $respIdVal = $responsable_id > 0 ? $responsable_id : null;
                        $aplicadoPorVal = $aplicado_por > 0 ? $aplicado_por : null;
                        $fechaCierreNull = null;
                        $uidVal = $uid > 0 ? $uid : null;
                        $fechaIngresoVal = $fechaIngreso !== '' ? $fechaIngreso : null;
                        $fechaLimiteVal = $fechaLimiteAuto ?: null;
                        $rutPacienteVal = $rutPaciente !== '' ? $rutPaciente : null;
                        $nombrePacienteVal = $nombrePaciente !== '' ? $nombrePaciente : null;

                        $stmt->bind_param('iiiissssiiiiississsssssi',
                            $asigVal, $instrumento_id, $evalIdVal, $establecimiento_id, $unidad, $fecha_obs,
                            $rutPacienteVal, $nombrePacienteVal, $mes, $anio, $evaluador_id, $respIdVal,
                            $aplicadoPorVal, $fechaInicioVal, $fechaCierreNull,
                            $uidVal, $nombre, $rut, $cargo, $correo, $fechaIngresoVal,
                            $fechaLimiteVal, $obs_general, $usuarioId
                        );
                        if (!$stmt->execute()) { $omitidos++; continue; }
                        $appId = (int)$stmt->insert_id;
                        crearRespuestasPendientes($dbAcreditacion, $appId, $instrumento_id);
                        recalcularAplicacion($dbAcreditacion, $appId);
                        $creados++;
                    }
                    $stmt->close();

                    if ($asignacion_id > 0 && existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones')) {
                        if ($stmtAsig = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_asignaciones SET estado = 'en_proceso', updated_at = NOW() WHERE id = ?")) {
                            $stmtAsig->bind_param('i', $asignacion_id);
                            $stmtAsig->execute();
                            $stmtAsig->close();
                        }
                    }

                    $dbAcreditacion->commit();
                    registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, $accion, 'acreditacion_observacion_aplicaciones', null, "Creadas {$creados}, omitidas {$omitidos}. Sujeto: {$tipoSujeto}.");
                    header('Location: AcreditacionAplicarPautas.php?instrumento_id=' . $instrumento_id . '&ok=aplicacion&creados=' . $creados . '&omitidos=' . $omitidos);
                    exit();
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'No fue posible crear aplicaciones: ' . $e->getMessage();
                }
            }
        }
        if ($accion === 'guardar_respuestas') {
            $aplicacion_id = entero($_POST['aplicacion_id'] ?? 0);
            $respuestas = $_POST['respuesta'] ?? [];
            $observaciones = $_POST['observacion'] ?? [];
            $fechasItem = $_POST['fecha_item'] ?? [];
            $firmaData = trim((string)($_POST['firma_funcionario_data'] ?? ''));
            $firmaNombre = limpiar($_POST['firma_funcionario_nombre'] ?? '');
            $firmaRut = normalizarRutTexto($_POST['firma_funcionario_rut'] ?? '');
            $ipFirma = $_SERVER['REMOTE_ADDR'] ?? '';

            if ($aplicacion_id <= 0 || !is_array($respuestas)) {
                $mensaje_error = 'Aplicación inválida.';
            } else {
                $appFirma = null;
                $sqlAppFirma = "SELECT a.id, a.estado, a.bloqueada, a.asignacion_id,
                                       a.funcionario_observado_nombre, a.funcionario_observado_rut,
                                       a.nombre_paciente, a.rut_paciente,
                                       i.tipo_sujeto_evaluado, i.tipo_instrumento, i.requiere_firma
                                FROM acreditacion_observacion_aplicaciones a
                                INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
                                WHERE a.id = ? LIMIT 1";
                if ($stmtApp = $dbAcreditacion->prepare($sqlAppFirma)) {
                    $stmtApp->bind_param('i', $aplicacion_id);
                    $stmtApp->execute();
                    $appFirma = $stmtApp->get_result()->fetch_assoc();
                    $stmtApp->close();
                }

                if (!$appFirma) {
                    $mensaje_error = 'No se encontró la aplicación de la pauta.';
                } elseif ((int)($appFirma['bloqueada'] ?? 0) === 1 || ($appFirma['estado'] ?? '') === 'anulada') {
                    $mensaje_error = 'Esta pauta ya está cerrada o anulada. No se pueden modificar respuestas.';
                } else {
                    $requiereFirma = requiereFirmaDesdeInstrumento($appFirma);
                    if ($requiereFirma === 1 && ($firmaData === '' || !preg_match('/^data:image\/(png|jpeg);base64,/', $firmaData))) {
                        $mensaje_error = 'Esta pauta requiere firma antes de guardar y cerrar el documento.';
                    } else {
                        $sujetoFirma = etiquetaSujetoAplicacion($appFirma);
                        if ($firmaNombre === '') { $firmaNombre = limpiar($sujetoFirma['nombre'] ?? ''); }
                        if ($firmaRut === '') { $firmaRut = normalizarRutTexto($sujetoFirma['rut'] ?? ''); }

                        $idsItems = array_map('intval', array_keys($respuestas));
                        $requiereFecha = [];
                        if (!empty($idsItems)) {
                            $in = implode(',', array_fill(0, count($idsItems), '?'));
                            $typesIn = str_repeat('i', count($idsItems));
                            $sqlReq = "SELECT id, requiere_fecha FROM acreditacion_observacion_items WHERE id IN ($in)";
                            if ($stmtReq = $dbAcreditacion->prepare($sqlReq)) {
                                bindParams($stmtReq, $typesIn, $idsItems);
                                $stmtReq->execute();
                                $resReq = $stmtReq->get_result();
                                while ($rowReq = $resReq->fetch_assoc()) {
                                    $requiereFecha[(int)$rowReq['id']] = (int)$rowReq['requiere_fecha'];
                                }
                                $stmtReq->close();
                            }
                        }

                        $pendientes = 0;
                        $faltanFechas = 0;
                        foreach ($respuestas as $itemId => $resp) {
                            $itemId = (int)$itemId;
                            $resp = limpiar($resp);
                            if (!in_array($resp, ['pendiente','cumple','no_cumple','no_aplica'], true)) { $resp = 'pendiente'; }
                            if ($resp === 'pendiente') { $pendientes++; }
                            $fechaItem = limpiar($fechasItem[$itemId] ?? '');
                            if (($requiereFecha[$itemId] ?? 0) === 1 && $resp !== 'pendiente' && $fechaItem === '') { $faltanFechas++; }
                        }

                        if ($pendientes > 0) {
                            $mensaje_error = 'No puedes cerrar la pauta con respuestas pendientes. Completa todos los criterios antes de cerrar.';
                        } elseif ($faltanFechas > 0) {
                            $mensaje_error = 'Debes completar la fecha en los criterios que la solicitan antes de cerrar.';
                        } else {
                            $dbAcreditacion->begin_transaction();
                            try {
                                $stmt = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_respuestas SET respuesta = ?, fecha_item = ?, observacion = ?, respondido_por = ?, fecha_respuesta = NOW(), updated_at = NOW() WHERE aplicacion_id = ? AND item_id = ?");
                                if (!$stmt) { throw new Exception($dbAcreditacion->error); }
                                foreach ($respuestas as $itemId => $resp) {
                                    $itemId = (int)$itemId;
                                    $resp = limpiar($resp);
                                    if (!in_array($resp, ['pendiente','cumple','no_cumple','no_aplica'], true)) { $resp = 'pendiente'; }
                                    $fechaItem = limpiar($fechasItem[$itemId] ?? '');
                                    $fechaItem = $fechaItem !== '' ? $fechaItem : null;
                                    $obs = limpiar($observaciones[$itemId] ?? '');
                                    $stmt->bind_param('sssiii', $resp, $fechaItem, $obs, $usuarioId, $aplicacion_id, $itemId);
                                    if (!$stmt->execute()) { throw new Exception($stmt->error); }
                                }
                                $stmt->close();

                                recalcularAplicacion($dbAcreditacion, $aplicacion_id);

                                if ($requiereFirma === 1) {
                                    $stmtCerrar = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_aplicaciones
                                        SET firma_funcionario_data = ?,
                                            firma_funcionario_nombre = ?,
                                            firma_funcionario_rut = ?,
                                            firma_funcionario_fecha = NOW(),
                                            firma_funcionario_ip = ?,
                                            estado = 'finalizada',
                                            finalizado_por = ?,
                                            fecha_finalizacion = NOW(),
                                            fecha_cierre = NOW(),
                                            bloqueada = 1,
                                            bloqueada_por = ?,
                                            bloqueada_fecha = NOW(),
                                            updated_at = NOW()
                                        WHERE id = ?");
                                    if (!$stmtCerrar) { throw new Exception($dbAcreditacion->error); }
                                    $stmtCerrar->bind_param('ssssiii', $firmaData, $firmaNombre, $firmaRut, $ipFirma, $usuarioId, $usuarioId, $aplicacion_id);
                                    if (!$stmtCerrar->execute()) { throw new Exception($stmtCerrar->error); }
                                    $stmtCerrar->close();
                                    $accionAuditoria = 'firmar_cerrar_pauta';
                                    $okRedirect = 'respuestas_firmadas';
                                    $detalleAuditoria = 'Se guardan respuestas, se firma digitalmente y se cierra la pauta.';
                                } else {
                                    $stmtCerrar = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_aplicaciones
                                        SET estado = 'finalizada',
                                            finalizado_por = ?,
                                            fecha_finalizacion = NOW(),
                                            fecha_cierre = NOW(),
                                            bloqueada = 1,
                                            bloqueada_por = ?,
                                            bloqueada_fecha = NOW(),
                                            updated_at = NOW()
                                        WHERE id = ?");
                                    if (!$stmtCerrar) { throw new Exception($dbAcreditacion->error); }
                                    $stmtCerrar->bind_param('iii', $usuarioId, $usuarioId, $aplicacion_id);
                                    if (!$stmtCerrar->execute()) { throw new Exception($stmtCerrar->error); }
                                    $stmtCerrar->close();
                                    $accionAuditoria = 'cerrar_pauta_sin_firma';
                                    $okRedirect = 'respuestas_cerradas';
                                    $detalleAuditoria = 'Se guardan respuestas y se cierra la pauta sin firma, según configuración del instrumento.';
                                }

                                if (!empty($appFirma['asignacion_id']) && existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones')) {
                                    if ($stmtAsig = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_asignaciones SET estado = 'finalizada', updated_at = NOW() WHERE id = ?")) {
                                        $asigId = (int)$appFirma['asignacion_id'];
                                        $stmtAsig->bind_param('i', $asigId);
                                        $stmtAsig->execute();
                                        $stmtAsig->close();
                                    }
                                }

                                registrarAuditoriaAcreditacion($dbAcreditacion, $usuarioId, $accionAuditoria, 'acreditacion_observacion_aplicaciones', $aplicacion_id, $detalleAuditoria);
                                $dbAcreditacion->commit();
                                header('Location: AcreditacionAplicarPautas.php?aplicacion_id=' . $aplicacion_id . '&ok=' . $okRedirect);
                                exit();
                            } catch (Exception $e) {
                                $dbAcreditacion->rollback();
                                $mensaje_error = 'No fue posible guardar y cerrar la pauta: ' . $e->getMessage();
                            }
                        }
                    }
                }
            }
        }

        if ($accion === 'subir_evidencia') {
            $aplicacion_id = entero($_POST['aplicacion_id'] ?? 0);
            $descripcion = limpiar($_POST['descripcion_evidencia'] ?? '');
            if ($aplicacion_id <= 0 || empty($_FILES['archivo_evidencia']['name'])) {
                $mensaje_error = 'Debes seleccionar archivo de evidencia.';
            } else {
                $baseDir = __DIR__ . '/uploads/acreditacion_observacion';
                if (!is_dir($baseDir)) { @mkdir($baseDir, 0775, true); }
                $original = basename($_FILES['archivo_evidencia']['name']);
                $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
                $permitidas = ['pdf','doc','docx','xls','xlsx','png','jpg','jpeg'];
                if (!in_array($ext, $permitidas, true)) {
                    $mensaje_error = 'Tipo de archivo no permitido. Use PDF, Word, Excel o imagen.';
                } else {
                    $safe = 'evidencia_' . $aplicacion_id . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                    $destino = $baseDir . '/' . $safe;
                    $rutaRel = 'uploads/acreditacion_observacion/' . $safe;
                    if (move_uploaded_file($_FILES['archivo_evidencia']['tmp_name'], $destino)) {
                        $mime = $_FILES['archivo_evidencia']['type'] ?? null;
                        $peso = (int)($_FILES['archivo_evidencia']['size'] ?? 0);
                        $stmt = $dbAcreditacion->prepare("INSERT INTO acreditacion_observacion_evidencias (aplicacion_id, nombre_original, ruta_archivo, tipo_mime, peso_bytes, descripcion, subido_por) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        if ($stmt) {
                            $stmt->bind_param('isssisi', $aplicacion_id, $original, $rutaRel, $mime, $peso, $descripcion, $usuarioId);
                            $stmt->execute();
                            $stmt->close();
                        }
                        header('Location: AcreditacionAplicarPautas.php?aplicacion_id=' . $aplicacion_id . '&ok=evidencia');
                        exit();
                    } else {
                        $mensaje_error = 'No se pudo guardar el archivo en el servidor.';
                    }
                }
            }
        }

        if ($accion === 'anular_aplicacion') {
            $aplicacion_id = entero($_POST['aplicacion_id'] ?? 0);
            if ($aplicacion_id > 0) {
                $stmt = $dbAcreditacion->prepare("UPDATE acreditacion_observacion_aplicaciones SET estado = 'anulada', updated_at = NOW() WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param('i', $aplicacion_id);
                    $stmt->execute();
                    $stmt->close();
                    header('Location: AcreditacionAplicarPautas.php?ok=anulada');
                    exit();
                }
            }
        }

        if ($accion === 'eliminar_aplicacion' && $puedeEliminar) {
            $aplicacion_id = entero($_POST['aplicacion_id'] ?? 0);
            if ($aplicacion_id > 0) {
                $stmt = $dbAcreditacion->prepare("DELETE FROM acreditacion_observacion_aplicaciones WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param('i', $aplicacion_id);
                    $stmt->execute();
                    $stmt->close();
                    header('Location: AcreditacionAplicarPautas.php?ok=eliminada');
                    exit();
                }
            }
        }
    }
}

    }

if (isset($_GET['ok'])) {
    $ok = limpiar($_GET['ok']);
    $mensajes = [
        'consolidado'=>'Consolidado Excel importado correctamente.',
        'aplicacion'=>'Aplicación registrada correctamente.',
        'respuestas'=>'Respuestas guardadas y cumplimiento recalculado.',
        'respuestas_firmadas'=>'Respuestas guardadas, pauta firmada y documento cerrado correctamente.',
        'respuestas_cerradas'=>'Respuestas guardadas y pauta cerrada correctamente. Esta pauta no requería firma.',
        'evidencia'=>'Evidencia subida correctamente.',
        'anulada'=>'Aplicación anulada correctamente.',
        'eliminada'=>'Aplicación eliminada definitivamente.'
    ];
    $mensaje_exito = $mensajes[$ok] ?? 'Operación realizada correctamente.';
    if ($ok === 'aplicacion' || $ok === 'consolidado') {
        $mensaje_exito .= ' Creadas: ' . (int)($_GET['creados'] ?? 0) . '. Omitidas: ' . (int)($_GET['omitidos'] ?? 0) . '.';
    }
}




$instrumentoId = entero($_GET['instrumento_id'] ?? 0);
$aplicacionId = entero($_GET['aplicacion_id'] ?? 0);
$filtroEst = entero($_GET['establecimiento_id'] ?? 0);
$filtroMes = entero($_GET['mes'] ?? 0);
$filtroAnio = entero($_GET['anio'] ?? 0);
$filtroEstado = limpiar($_GET['estado'] ?? '');
$filtroQ = limpiar($_GET['q'] ?? '');

$instrumentos = [];
$sql = "SELECT i.*, ca.codigo AS caracteristica_codigo, ca.nombre AS caracteristica_nombre, e.descripcion AS elemento_descripcion, pv.nombre AS punto_nombre
        FROM acreditacion_observacion_instrumentos i
        LEFT JOIN acreditacion_caracteristicas ca ON ca.id = i.caracteristica_id
        LEFT JOIN acreditacion_elementos e ON e.id = i.elemento_id
        LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = i.punto_verificacion_id
        ORDER BY FIELD(i.estado,'vigente','borrador','inactivo'), i.codigo ASC";
$res = $dbAcreditacion->query($sql);
if ($res) { while ($r = $res->fetch_assoc()) { $instrumentos[] = $r; } }
 
 
 


$instrumentoActual = null;
foreach ($instrumentos as $i) { if ((int)$i['id'] === $instrumentoId) { $instrumentoActual = $i; break; } }

$itemsInstrumento = [];
if ($instrumentoId > 0) {
    $stmt = $dbAcreditacion->prepare("SELECT * FROM acreditacion_observacion_items WHERE instrumento_id = ? ORDER BY orden ASC, id ASC");
    if ($stmt) {
        $stmt->bind_param('i', $instrumentoId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $itemsInstrumento[] = $r; }
        $stmt->close();
    }
}

$conteoItemsPorInstrumento = [];
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_items')) {
    $sqlConteoItems = "SELECT instrumento_id, SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) AS total_activos, COUNT(*) AS total_general
                       FROM acreditacion_observacion_items
                       GROUP BY instrumento_id";
    if ($resConteoItems = $dbAcreditacion->query($sqlConteoItems)) {
        while ($rowConteo = $resConteoItems->fetch_assoc()) {
            $conteoItemsPorInstrumento[(int)$rowConteo['instrumento_id']] = [
                'activos' => (int)($rowConteo['total_activos'] ?? 0),
                'total'   => (int)($rowConteo['total_general'] ?? 0),
            ];
        }
    }
}

$conteoAplicacionesPorInstrumento = [];
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_aplicaciones')) {
    $sqlConteoApps = "SELECT instrumento_id, COUNT(*) AS total,
                             SUM(CASE WHEN estado = 'finalizada' THEN 1 ELSE 0 END) AS finalizadas,
                             SUM(CASE WHEN estado IN ('pendiente','en_proceso') THEN 1 ELSE 0 END) AS abiertas
                      FROM acreditacion_observacion_aplicaciones
                      GROUP BY instrumento_id";
    if ($resConteoApps = $dbAcreditacion->query($sqlConteoApps)) {
        while ($rowConteo = $resConteoApps->fetch_assoc()) {
            $conteoAplicacionesPorInstrumento[(int)$rowConteo['instrumento_id']] = [
                'total'      => (int)($rowConteo['total'] ?? 0),
                'finalizadas' => (int)($rowConteo['finalizadas'] ?? 0),
                'abiertas'   => (int)($rowConteo['abiertas'] ?? 0),
            ];
        }
    }
}

$aplicacionActual = null;
$respuestasActual = [];
$evidenciasActual = [];
if ($aplicacionId > 0) {
    $stmt = $dbAcreditacion->prepare("SELECT a.*, i.nombre AS instrumento_nombre, i.codigo AS instrumento_codigo, i.umbral_porcentaje,
                                             i.tipo_sujeto_evaluado, i.requiere_rut_paciente, i.requiere_firma,
                                             i.tiempo_estimado_minutos, i.plazo_cumplimiento_dias, i.fecha_creacion_pauta, i.fecha_proxima_revision
                                      FROM acreditacion_observacion_aplicaciones a
                                      INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
                                      WHERE a.id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $aplicacionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $aplicacionActual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if ($aplicacionActual) {
        crearRespuestasPendientes($dbAcreditacion, $aplicacionId, (int)$aplicacionActual['instrumento_id']);
        $stmt = $dbAcreditacion->prepare("SELECT r.*, it.orden, it.criterio, it.ayuda, it.obligatorio, it.requiere_fecha, it.tipo_respuesta
                                          FROM acreditacion_observacion_respuestas r
                                          INNER JOIN acreditacion_observacion_items it ON it.id = r.item_id
                                          WHERE r.aplicacion_id = ?
                                          ORDER BY it.orden ASC, it.id ASC");
        if ($stmt) {
            $stmt->bind_param('i', $aplicacionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) { $respuestasActual[] = $r; }
            $stmt->close();
        }
        $stmt = $dbAcreditacion->prepare("SELECT * FROM acreditacion_observacion_evidencias WHERE aplicacion_id = ? ORDER BY created_at DESC");
        if ($stmt) {
            $stmt->bind_param('i', $aplicacionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) { $evidenciasActual[] = $r; }
            $stmt->close();
        }
    }
}

$aplicaciones = [];
$kpi = ['total'=>0,'pendiente'=>0,'en_proceso'=>0,'finalizada'=>0,'anulada'=>0,'cumplen'=>0,'no_cumplen'=>0,'promedio'=>0];
$where = [];
$types = '';
$params = [];
if ($instrumentoId > 0) { $where[] = 'a.instrumento_id = ?'; $types .= 'i'; $params[] = $instrumentoId; }
if ($filtroEst > 0) { $where[] = 'a.establecimiento_id = ?'; $types .= 'i'; $params[] = $filtroEst; }
if ($filtroMes > 0) { $where[] = 'a.mes_evaluacion = ?'; $types .= 'i'; $params[] = $filtroMes; }
if ($filtroAnio > 0) { $where[] = 'a.anio_evaluacion = ?'; $types .= 'i'; $params[] = $filtroAnio; }
if ($filtroEstado !== '') { $where[] = 'a.estado = ?'; $types .= 's'; $params[] = $filtroEstado; }
if ($filtroQ !== '') {
    $where[] = '(a.funcionario_observado_nombre LIKE ? OR a.funcionario_observado_rut LIKE ? OR a.rut_paciente LIKE ? OR a.nombre_paciente LIKE ? OR a.unidad_evaluada LIKE ?)';
    $types .= 'sssss'; $like = '%' . $filtroQ . '%'; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$sqlApps = "SELECT a.*, i.nombre AS instrumento_nombre, i.codigo AS instrumento_codigo, i.umbral_porcentaje,
                   i.tipo_sujeto_evaluado, i.requiere_rut_paciente, i.requiere_firma,
                   i.tiempo_estimado_minutos, i.plazo_cumplimiento_dias
            FROM acreditacion_observacion_aplicaciones a
            INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
            $whereSql
            ORDER BY a.fecha_observacion DESC, a.id DESC
            LIMIT 500";
$stmt = $dbAcreditacion->prepare($sqlApps);
if ($stmt) {
    if ($types !== '') { bindParams($stmt, $types, $params); }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) { $aplicaciones[] = $r; }
    $stmt->close();
}

$sumPorc = 0; $conPorc = 0;
foreach ($aplicaciones as $a) {
    $kpi['total']++;
    $estado = $a['estado'] ?? '';
    if (isset($kpi[$estado])) { $kpi[$estado]++; }
    if ($a['cumple_umbral'] !== null) {
        if ((int)$a['cumple_umbral'] === 1) { $kpi['cumplen']++; } else { $kpi['no_cumplen']++; }
    }
    if ($a['porcentaje_cumplimiento'] !== null) { $sumPorc += (float)$a['porcentaje_cumplimiento']; $conPorc++; }
}
$kpi['promedio'] = $conPorc > 0 ? round($sumPorc / $conPorc, 2) : 0;

$asignacionesUsuario = [];
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones')) {
    $whereAsig = "WHERE ag.estado IN ('pendiente','en_proceso')";
    $typesAsig = '';
    $paramsAsig = [];
    if (!$puedeVerTodos) {
        $whereAsig .= " AND ag.asignado_a_usuario_id = ?";
        $typesAsig .= 'i';
        $paramsAsig[] = $usuarioId;
    }
    $sqlAsig = "SELECT ag.*, i.codigo AS instrumento_codigo, i.nombre AS instrumento_nombre,
                       i.tipo_sujeto_evaluado, i.requiere_rut_paciente, i.requiere_firma,
                       i.tiempo_estimado_minutos, i.plazo_cumplimiento_dias
                FROM acreditacion_observacion_asignaciones ag
                INNER JOIN acreditacion_observacion_instrumentos i ON i.id = ag.instrumento_id
                {$whereAsig}
                ORDER BY COALESCE(ag.fecha_limite, '2999-12-31') ASC, ag.fecha_asignacion DESC
                LIMIT 100";
    if ($stmtAsig = $dbAcreditacion->prepare($sqlAsig)) {
        if ($typesAsig !== '') { bindParams($stmtAsig, $typesAsig, $paramsAsig); }
        $stmtAsig->execute();
        $resAsig = $stmtAsig->get_result();
        while ($rowAsig = $resAsig->fetch_assoc()) { $asignacionesUsuario[] = $rowAsig; }
        $stmtAsig->close();
    }
}

$consolidados = [];
$kpiConsolidado = ['total'=>0, 'cumplen'=>0, 'no_cumplen'=>0, 'promedio'=>0, 'cumplidas'=>0, 'evaluadas'=>0];
$whereC = [];
$typesC = '';
$paramsC = [];
if ($instrumentoId > 0) { $whereC[] = 'c.instrumento_id = ?'; $typesC .= 'i'; $paramsC[] = $instrumentoId; }
if ($filtroEst > 0) { $whereC[] = 'c.establecimiento_id = ?'; $typesC .= 'i'; $paramsC[] = $filtroEst; }
if ($filtroMes > 0) { $whereC[] = 'c.mes_evaluacion = ?'; $typesC .= 'i'; $paramsC[] = $filtroMes; }
if ($filtroAnio > 0) { $whereC[] = 'c.anio_evaluacion = ?'; $typesC .= 'i'; $paramsC[] = $filtroAnio; }
if ($filtroQ !== '') {
    $whereC[] = '(c.unidad_evaluada LIKE ? OR c.establecimiento_texto LIKE ? OR i.nombre LIKE ? OR i.codigo LIKE ?)';
    $typesC .= 'ssss'; $likeC = '%' . $filtroQ . '%'; $paramsC[] = $likeC; $paramsC[] = $likeC; $paramsC[] = $likeC; $paramsC[] = $likeC;
}
$whereCSql = $whereC ? 'WHERE ' . implode(' AND ', $whereC) : '';
$sqlCons = "SELECT c.*, i.nombre AS instrumento_nombre, i.codigo AS instrumento_codigo, i.umbral_porcentaje
            FROM acreditacion_observacion_consolidados c
            INNER JOIN acreditacion_observacion_instrumentos i ON i.id = c.instrumento_id
            $whereCSql
            ORDER BY c.anio_evaluacion DESC, c.mes_evaluacion DESC, c.id DESC
            LIMIT 500";
$stmtC = $dbAcreditacion->prepare($sqlCons);
if ($stmtC) {
    if ($typesC !== '') { bindParams($stmtC, $typesC, $paramsC); }
    $stmtC->execute();
    $resC = $stmtC->get_result();
    while ($r = $resC->fetch_assoc()) { $consolidados[] = $r; }
    $stmtC->close();
}
$sumPorcC = 0; $conPorcC = 0;
foreach ($consolidados as $cRow) {
    $kpiConsolidado['total']++;
    $kpiConsolidado['cumplidas'] += (float)$cRow['cumplidas'];
    $kpiConsolidado['evaluadas'] += (float)$cRow['total'];
    if ($cRow['cumple_umbral'] !== null) {
        if ((int)$cRow['cumple_umbral'] === 1) { $kpiConsolidado['cumplen']++; } else { $kpiConsolidado['no_cumplen']++; }
    }
    if ($cRow['porcentaje_cumplimiento'] !== null) { $sumPorcC += (float)$cRow['porcentaje_cumplimiento']; $conPorcC++; }
}
$kpiConsolidado['promedio'] = $conPorcC > 0 ? round($sumPorcC / $conPorcC, 2) : 0;

$anioActual = (int)date('Y');
$mesActual = (int)date('n');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Aplicar Pautas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        :root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--green:#198754;--yellow:#ffc107;--red:#dc3545;--radius:18px;--shadow:0 10px 24px rgba(15,23,42,.07)}
        body{background:var(--bg);color:var(--navy)}
        .page-shell{padding:.9rem 1.1rem 2rem}.card-pro{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}
        .hero{border-top:4px solid var(--yellow)}.section-label{font-size:.70rem;text-transform:uppercase;letter-spacing:.06rem;color:var(--muted);font-weight:900}.btn-round{border-radius:12px}.form-label{font-size:.76rem;font-weight:900;color:#26364f}.kpi .card-body{padding:.85rem}.kpi-val{font-size:1.45rem;font-weight:950;line-height:1}.meta-pill{display:inline-flex;align-items:center;gap:.25rem;padding:.25rem .55rem;border-radius:999px;background:#f1f5f9;color:#334155;font-size:.74rem;font-weight:700}.app-card{transition:.2s;overflow:hidden}.app-card:hover{transform:translateY(-2px);box-shadow:0 14px 32px rgba(15,23,42,.1)}.accent{width:6px;background:linear-gradient(180deg,#0d6efd,#20c997);flex-shrink:0}.accent.bad{background:linear-gradient(180deg,#dc3545,#ffc107)}.sticky-side{position:sticky;top:1rem}.empty{border:1px dashed #cbd5e1;border-radius:18px;background:#f8fafc}.table-sm td,.table-sm th{vertical-align:middle}.modal-header-dark{background:#141a22;color:#fff}.response-card{border:1px solid #dbe4ef;border-radius:16px;background:#fff}.response-card.cumple{border-left:5px solid #198754}.response-card.no_cumple{border-left:5px solid #dc3545}.response-card.no_aplica{border-left:5px solid #6c757d}.response-card.pendiente{border-left:5px solid #ffc107}
        .response-card.bloqueada{background:#fbfdff}.signature-pad{width:100%;height:220px;border:2px dashed #94a3b8;border-radius:16px;background:#fff;touch-action:none;cursor:crosshair}.signature-preview{max-height:120px;max-width:100%;object-fit:contain;border:1px solid #dbe4ef;border-radius:14px;background:#fff}.lock-banner{background:linear-gradient(135deg,#ecfdf5,#f8fafc);border:1px solid #bbf7d0;border-radius:16px}.pdf-action-card{background:#f8fafc;border:1px dashed #cbd5e1;border-radius:16px}
        .pauta-apply-card{height:100%;border:1px solid var(--border);border-radius:18px;background:#fff;padding:1rem;box-shadow:0 8px 18px rgba(15,23,42,.045);transition:.18s ease;cursor:pointer;outline:none}
        .pauta-apply-card:hover,.pauta-apply-card:focus{transform:translateY(-2px);border-color:#93c5fd;box-shadow:0 14px 28px rgba(15,23,42,.10)}
        .pauta-apply-card.selected{border-color:#0d6efd;box-shadow:0 0 0 3px rgba(13,110,253,.12),0 14px 28px rgba(15,23,42,.10)}
        .pauta-title{line-height:1.25;min-height:2.5rem}
        .pauta-desc{min-height:2.6rem}
        .apply-board-header{background:linear-gradient(135deg,#ffffff,#f8fbff);border:1px solid var(--border);border-radius:20px;padding:1rem;box-shadow:var(--shadow)}
        .pauta-compact-card{height:100%;border:1px solid var(--border);border-radius:20px;background:#fff;box-shadow:0 8px 22px rgba(15,23,42,.055);transition:.18s ease;overflow:hidden}
        .pauta-compact-card:hover{transform:translateY(-2px);border-color:#93c5fd;box-shadow:0 18px 34px rgba(15,23,42,.11)}
        .pauta-card-click{cursor:pointer}
        .pauta-card-top{padding:1rem 1rem .75rem;border-bottom:1px solid #eef2f7;background:linear-gradient(180deg,#fff,#fbfdff)}
        .pauta-card-body{padding:1rem}
        .pauta-code{font-size:.72rem;font-weight:900;letter-spacing:.02rem;max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .pauta-name{font-size:1rem;font-weight:950;line-height:1.22;margin:0;color:#0f172a}
        .pauta-actions{display:flex;gap:.5rem;flex-wrap:wrap;justify-content:flex-end}
        .mini-app-list{border-top:1px solid #e5e7eb;margin-top:.85rem;padding-top:.75rem}
        .mini-app-list{border-top:1px solid #e5e7eb;margin-top:.85rem;padding-top:.75rem}
        .mini-app-list summary{list-style:none;display:flex;align-items:center;gap:.45rem;padding:.35rem .55rem;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe}
        .mini-app-list summary::-webkit-details-marker{display:none}
        .mini-app-list summary::before{content:"\f282";font-family:"bootstrap-icons";font-size:.8rem;transition:.18s ease}
        .mini-app-list[open] summary::before{transform:rotate(90deg)}
        .mini-app-item{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.75rem;padding:.72rem .75rem;border:1px solid #dbe4ef;border-radius:16px;background:#f8fafc;margin-top:.55rem;width:100%;max-width:100%;overflow:hidden}
        .mini-app-item:hover{background:#fff;border-color:#93c5fd}
        .mini-app-info{min-width:0;max-width:100%;overflow:visible}
        .mini-app-nombre{font-size:.86rem;font-weight:950;line-height:1.22;white-space:normal;word-break:break-word;overflow:visible;text-overflow:clip;color:#0f172a}
        .mini-app-meta{font-size:.78rem;line-height:1.28;white-space:normal;word-break:break-word;overflow:visible;text-overflow:clip;color:#64748b}
        .mini-app-actions{display:flex;align-items:center;justify-content:flex-end;gap:.35rem;flex-wrap:wrap;max-width:100%;overflow:visible}
        .mini-app-actions .btn{white-space:nowrap}
        .min-w-0{min-width:0!important}
        .search-pauta{max-width:420px}
        @media(max-width:1399.98px){.mini-app-item{grid-template-columns:1fr}.mini-app-actions{justify-content:flex-start;width:100%;margin-top:.25rem}}
        @media(max-width:1199.98px){.sticky-side{position:relative;top:0}}@media(max-width:768px){.page-shell{padding:.65rem}.pauta-actions{justify-content:stretch}.pauta-actions .btn{flex:1 1 auto}.mini-app-item{align-items:flex-start}}

        






        html.modal-open,
        body.modal-open {
            overflow: hidden !important;
        }

        .modal {
            --bs-modal-margin: .45rem;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .modal.show {
            overflow: hidden !important;
        }

        .modal-backdrop {
            width: 100vw;
            height: 100vh;
        }

        .modal-acreditacion {
            width: min(1180px, calc(100vw - 18px));
            max-width: min(1180px, calc(100vw - 18px));
            height: calc(100vh - .9rem);
            height: calc(100dvh - .9rem);
            margin: .45rem auto !important;
            display: flex !important;
            align-items: stretch !important;
            pointer-events: none;
        }

        .modal-acreditacion .modal-content {
            width: 100%;
            height: 100%;
            max-height: 100%;
            display: flex !important;
            flex-direction: column !important;
            overflow: hidden !important;
            border-radius: 18px;
            pointer-events: auto;
        }

         
        .modal-acreditacion .modal-content > form,
        .modal-acreditacion form {
            height: 100%;
            max-height: 100%;
            min-height: 0;
            display: flex !important;
            flex-direction: column !important;
            overflow: hidden !important;
            margin: 0;
        }

        .modal-acreditacion .modal-header,
        .modal-acreditacion .modal-footer {
            flex: 0 0 auto !important;
            position: relative;
            z-index: 10;
        }

        .modal-acreditacion .modal-header {
            min-height: 74px;
        }

        .modal-acreditacion .modal-body {
            flex: 1 1 auto !important;
            min-height: 0 !important;
            height: auto !important;
            max-height: none !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
            padding-bottom: 1rem !important;
        }

        .modal-acreditacion .modal-footer {
            background: #fff;
            border-top: 1px solid #e5e7eb !important;
            box-shadow: 0 -8px 18px rgba(15, 23, 42, .05);
        }

        .modal-acreditacion .form-control,
        .modal-acreditacion .form-select {
            min-height: 38px;
        }

        .modal-acreditacion textarea.form-control {
            min-height: 84px;
        }

        .modal-acreditacion .select-masivo {
            min-height: 300px;
        }

         
        .modal-acreditacion .modal-body::-webkit-scrollbar {
            width: 10px;
        }
        .modal-acreditacion .modal-body::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 10px;
        }
        .modal-acreditacion .modal-body::-webkit-scrollbar-thumb {
            background: #94a3b8;
            border-radius: 10px;
        }
        .modal-acreditacion .modal-body::-webkit-scrollbar-thumb:hover {
            background: #64748b;
        }

        @media (max-width: 768px) {
            .modal-acreditacion {
                width: calc(100vw - 8px);
                max-width: calc(100vw - 8px);
                height: calc(100vh - .5rem);
                height: calc(100dvh - .5rem);
                margin: .25rem auto !important;
            }
            .modal-acreditacion .modal-header {
                padding: .85rem 1rem;
                min-height: 66px;
            }
            .modal-acreditacion .modal-body {
                padding: .85rem !important;
            }
            .modal-acreditacion .modal-footer {
                padding: .65rem .85rem;
            }
            .modal-acreditacion .modal-footer .btn {
                width: 100%;
            }
        }

    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Pautas de Observación</div>
                    <h1 class="h4 fw-bold mb-1">Aplicar Pautas de Acreditación</h1>
                    <p class="text-muted mb-0 small">Selecciona una pauta ya diseñada, aplícala al sujeto correspondiente (funcionario, paciente, unidad o documento) y cierra con firma solo cuando la pauta lo exija.</p>
                </div>
                <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle px-3 py-2">
                        <i class="bi bi-ui-checks-grid me-1"></i>Solo aplicación de pautas
                    </span>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito): ?><div class="alert alert-success rounded-4 shadow-sm border-0"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if ($mensaje_error): ?><div class="alert alert-danger rounded-4 shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
    <?php if ($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 shadow-sm border-0"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>

    <?php if ($aplicacionActual): ?>
        <?php
            $estNombre = $mapEst[(int)$aplicacionActual['establecimiento_id']]['nombre'] ?? 'Establecimiento no disponible';
            $evalNombre = $mapUsuarios[(int)$aplicacionActual['evaluador_id']]['nombre'] ?? '-';
            $respNombre = $mapUsuarios[(int)$aplicacionActual['responsable_calidad_id']]['nombre'] ?? '-';
            $requiereFirmaAplicacion = requiereFirmaDesdeInstrumento($aplicacionActual);
            $sujetoAplicacion = etiquetaSujetoAplicacion($aplicacionActual);
            $aplicacionBloqueada = ((int)($aplicacionActual['bloqueada'] ?? 0) === 1) || (($aplicacionActual['estado'] ?? '') === 'finalizada');
            $firmaNombreActual = $aplicacionActual['firma_funcionario_nombre'] ?: ($sujetoAplicacion['nombre'] ?? '');
            $firmaRutActual = $aplicacionActual['firma_funcionario_rut'] ?: ($sujetoAplicacion['rut'] ?? '');
            $fechaAplicacionActual = $aplicacionActual['fecha_observacion'] ?: date('Y-m-d');
        ?>
        <div class="card card-pro mb-3">
            <div class="card-body p-3 p-lg-4">
                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-start">
                    <div>
                        <div class="section-label mb-1">Aplicación de pauta</div>
                        <h2 class="h5 fw-bold mb-1"><?= h($aplicacionActual['instrumento_nombre']) ?></h2>
                        <div class="text-muted small"><?= h($estNombre) ?> · <?= h($aplicacionActual['unidad_evaluada']) ?> · <?= h(fechaChile($aplicacionActual['fecha_observacion'])) ?></div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                        <?= badgeEstadoAplicacion($aplicacionActual['estado']) ?>
                        <?= badgeCumplimiento($aplicacionActual['cumple_umbral'], $aplicacionActual['porcentaje_cumplimiento']) ?>
                        <?php if($aplicacionBloqueada): ?><span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-lock-fill me-1"></i><?= !empty($aplicacionActual['firma_funcionario_data']) ? 'Cerrada y firmada' : 'Cerrada sin firma' ?></span><?php endif; ?>
                        <a href="AcreditacionPautaPDF.php?aplicacion_id=<?= (int)$aplicacionActual['id'] ?>" target="_blank" class="btn btn-sm btn-outline-danger btn-round"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                        <a href="AcreditacionPautasAplicadas.php" class="btn btn-sm btn-outline-primary btn-round"><i class="bi bi-list-check me-1"></i>Pautas aplicadas</a>
                        <a href="AcreditacionAplicarPautas.php?instrumento_id=<?= (int)$aplicacionActual['instrumento_id'] ?>" class="btn btn-sm btn-outline-secondary btn-round"><i class="bi bi-arrow-left me-1"></i>Volver</a>
                    </div>
                </div>
                <hr>
                <div class="row g-2">
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-<?= h($sujetoAplicacion['icono'] ?? 'person-badge') ?>"></i><?= h($sujetoAplicacion['titulo'] ?? 'Sujeto') ?>: <?= h($sujetoAplicacion['nombre'] ?? '-') ?></span></div>
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-card-text"></i>RUT: <?= h(($sujetoAplicacion['rut'] ?? '') ?: '-') ?></span></div>
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-clock-history"></i>Tiempo estimado: <?= (int)($aplicacionActual['tiempo_estimado_minutos'] ?? 15) ?> min</span></div>
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-calendar-check"></i>Límite: <?= h(fechaChile($aplicacionActual['fecha_limite'] ?? '')) ?></span></div>
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-person-check"></i>Evaluador: <?= h($evalNombre) ?></span></div>
                    <div class="col-md-3"><span class="meta-pill"><i class="bi bi-shield-check"></i>Resp. Calidad: <?= h($respNombre) ?></span></div>
                </div>
                <?php if($aplicacionBloqueada): ?>
                    <div class="lock-banner p-3 mt-3 small">
                        <div class="fw-bold text-success mb-1"><i class="bi bi-lock-fill me-1"></i>Documento cerrado</div>
                        <?php if (!empty($aplicacionActual['firma_funcionario_data'])): ?>
                            Esta pauta fue firmada por <strong><?= h($firmaNombreActual) ?></strong><?= $firmaRutActual ? ' · RUT '.h($firmaRutActual) : '' ?>
                            el <strong><?= h(fechaChile($aplicacionActual['firma_funcionario_fecha'] ?? $aplicacionActual['fecha_finalizacion'] ?? '')) ?></strong>.
                        <?php else: ?>
                            Esta pauta fue cerrada sin firma porque el instrumento no la exige.
                        <?php endif; ?>
                        Las respuestas quedan bloqueadas para mantener trazabilidad. Para modificar se debe gestionar una nueva aplicación o reapertura autorizada en un módulo aparte.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-xl-8">
                <form method="POST" class="card card-pro" id="formRespuestasPauta" data-umbral="<?= h((string)($aplicacionActual['umbral_porcentaje'] ?? 0)) ?>" data-bloqueada="<?= $aplicacionBloqueada ? '1' : '0' ?>" data-requiere-firma="<?= $requiereFirmaAplicacion ? '1' : '0' ?>" data-fecha-aplicacion="<?= h($fechaAplicacionActual) ?>">
                    <input type="hidden" name="accion" value="guardar_respuestas">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="aplicacion_id" value="<?= (int)$aplicacionActual['id'] ?>">
                    <input type="hidden" name="firma_funcionario_data" id="firmaFuncionarioDataPost">
                    <input type="hidden" name="firma_funcionario_nombre" id="firmaFuncionarioNombrePost">
                    <input type="hidden" name="firma_funcionario_rut" id="firmaFuncionarioRutPost">
                    <div class="card-header bg-white border-0 pt-3 px-3"><h3 class="h6 fw-bold mb-0">Checklist de observación</h3></div>
                    <div class="card-body p-3 d-grid gap-3">
                        <?php foreach ($respuestasActual as $r): ?>
                            <div class="response-card <?= h($r['respuesta']) ?> <?= $aplicacionBloqueada ? 'bloqueada' : '' ?> p-3 js-response-card" data-item-id="<?= (int)$r['item_id'] ?>">
                                <div class="d-flex justify-content-between gap-2 mb-2">
                                    <div><strong>#<?= (int)$r['orden'] ?> <?= h($r['criterio']) ?></strong><?php if($r['obligatorio']): ?><span class="badge bg-danger-subtle text-danger-emphasis ms-2">Obligatoria</span><?php endif; ?></div>
                                </div>
                                <?php if (!empty($r['ayuda'])): ?><div class="small text-muted mb-2"><?= h($r['ayuda']) ?></div><?php endif; ?>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="form-label">Respuesta</label>
                                        <?php
                                            $tipoRespuestaItem = $r['tipo_respuesta'] ?? 'cumple_no_cumple';
                                            $labelCumple = 'Cumple';
                                            $labelNoCumple = 'No cumple';

                                            if ($tipoRespuestaItem === 'si_no') {
                                                $labelCumple = 'Sí';
                                                $labelNoCumple = 'No';
                                            } elseif ($tipoRespuestaItem === 'valor_numerico') {
                                                $labelCumple = 'Cumple / valor aceptado';
                                                $labelNoCumple = 'No cumple / valor observado';
                                            }
                                        ?>
                                        <select name="respuesta[<?= (int)$r['item_id'] ?>]" class="form-select rounded-3 js-respuesta-item" <?= $aplicacionBloqueada ? 'disabled' : '' ?>>
                                            <option value="pendiente" <?= $r['respuesta']==='pendiente'?'selected':'' ?>>Pendiente</option>
                                            <option value="cumple" <?= $r['respuesta']==='cumple'?'selected':'' ?>><?= h($labelCumple) ?></option>
                                            <option value="no_cumple" <?= $r['respuesta']==='no_cumple'?'selected':'' ?>><?= h($labelNoCumple) ?></option>
                                            <?php if ($tipoRespuestaItem !== 'si_no'): ?>
                                                <option value="no_aplica" <?= $r['respuesta']==='no_aplica'?'selected':'' ?>>No aplica</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Fecha <?= ((int)($r['requiere_fecha'] ?? 0) === 1) ? '<span class="text-danger">*</span>' : '' ?></label>
                                        <input type="date" name="fecha_item[<?= (int)$r['item_id'] ?>]" value="<?= h($r['fecha_item'] ?? '') ?>" class="form-control rounded-3 js-fecha-item" data-requiere-fecha="<?= (int)($r['requiere_fecha'] ?? 0) ?>" <?= ((int)($r['requiere_fecha'] ?? 0) === 1 && !$aplicacionBloqueada) ? 'required' : '' ?> <?= $aplicacionBloqueada ? 'readonly disabled' : '' ?>>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Observación</label>
                                        <input type="text" name="observacion[<?= (int)$r['item_id'] ?>]" value="<?= h($r['observacion']) ?>" class="form-control rounded-3" placeholder="Observación opcional" <?= $aplicacionBloqueada ? 'readonly disabled' : '' ?>>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="card-footer bg-white border-0 p-3 d-flex justify-content-end gap-2">
                        <?php if($aplicacionBloqueada): ?>
                            <a href="AcreditacionPautaPDF.php?aplicacion_id=<?= (int)$aplicacionActual['id'] ?>" target="_blank" class="btn btn-outline-danger btn-round"><i class="bi bi-file-earmark-pdf me-1"></i>Ver PDF</a>
                        <?php else: ?>
                            <button type="submit" class="btn btn-success btn-round"><i class="bi bi-pencil-square me-1"></i><?= $requiereFirmaAplicacion ? 'Guardar, firmar y cerrar pauta' : 'Guardar y cerrar pauta' ?></button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <div class="col-12 col-xl-4">
                <div class="card card-pro mb-3">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                            <h3 class="h6 fw-bold mb-0">Resultado en vivo</h3>
                            <span id="resultadoBadgeVivo" class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Sin calcular</span>
                        </div>
                        <div id="porcentajeVivo" class="display-6 fw-bold mb-1"><?= $aplicacionActual['porcentaje_cumplimiento'] !== null ? h(number_format((float)$aplicacionActual['porcentaje_cumplimiento'], 1, ',', '.')) . '%' : '0%' ?></div>
                        <div class="small text-muted mb-2">Umbral: <span id="umbralVivo"><?= h(number_format((float)$aplicacionActual['umbral_porcentaje'], 1, ',', '.')) ?>%</span></div>
                        <div id="detalleVivo" class="small text-muted mb-3">Se actualizará al cambiar las respuestas.</div>
                        <div class="progress mb-3" style="height:12px"><div id="barraResultadoVivo" class="progress-bar <?= ((int)$aplicacionActual['cumple_umbral']===1?'bg-success':'bg-danger') ?>" style="width:<?= h((string)min(100,(float)$aplicacionActual['porcentaje_cumplimiento'])) ?>%"></div></div>
                        <div class="row g-2 text-center">
                            <div class="col-6 col-lg-6"><div class="p-2 rounded-3 bg-success-subtle"><strong id="contadorCumpleVivo"><?= (int)$aplicacionActual['cumple_items'] ?></strong><div class="small">Sí / Cumple</div></div></div>
                            <div class="col-6 col-lg-6"><div class="p-2 rounded-3 bg-danger-subtle"><strong id="contadorNoCumpleVivo"><?= (int)$aplicacionActual['no_cumple_items'] ?></strong><div class="small">No / No cumple</div></div></div>
                            <div class="col-6 col-lg-6"><div class="p-2 rounded-3 bg-secondary-subtle"><strong id="contadorNoAplicaVivo"><?= (int)$aplicacionActual['no_aplica_items'] ?></strong><div class="small">N/A</div></div></div>
                            <div class="col-6 col-lg-6"><div class="p-2 rounded-3 bg-warning-subtle"><strong id="contadorPendienteVivo">0</strong><div class="small">Pendientes</div></div></div>
                        </div>
                        <div class="alert alert-info rounded-4 small mt-3 mb-0">
                            El cálculo se actualiza visualmente antes de guardar. Para dejarlo registrado debes presionar <strong><?= $requiereFirmaAplicacion ? 'Guardar, firmar y cerrar pauta' : 'Guardar y cerrar pauta' ?></strong>.
                        </div>
                    </div>
                </div>
                <?php if (!empty($aplicacionActual['firma_funcionario_data'])): ?>
                    <div class="card card-pro mb-3">
                        <div class="card-body p-3">
                            <h3 class="h6 fw-bold mb-2"><i class="bi bi-pen me-1"></i>Firma del funcionario</h3>
                            <div class="small text-muted mb-2">Toma de conocimiento / cierre de pauta</div>
                            <img src="<?= h($aplicacionActual['firma_funcionario_data']) ?>" class="signature-preview mb-2" alt="Firma funcionario">
                            <div class="small"><strong><?= h($firmaNombreActual) ?></strong></div>
                            <div class="small text-muted">RUT: <?= h($firmaRutActual ?: '-') ?> · <?= h(fechaChile($aplicacionActual['firma_funcionario_fecha'] ?? '')) ?></div>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="card card-pro">
                    <div class="card-body p-3">
                        <h3 class="h6 fw-bold mb-3">Evidencias de la aplicación</h3>
                        <?php if(!$aplicacionBloqueada): ?>
                            <form method="POST" enctype="multipart/form-data" class="mb-3">
                                <input type="hidden" name="accion" value="subir_evidencia">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="aplicacion_id" value="<?= (int)$aplicacionActual['id'] ?>">
                                <input type="file" name="archivo_evidencia" class="form-control rounded-3 mb-2" required>
                                <input type="text" name="descripcion_evidencia" class="form-control rounded-3 mb-2" placeholder="Descripción opcional">
                                <button class="btn btn-outline-primary btn-round w-100"><i class="bi bi-upload me-1"></i>Subir evidencia</button>
                            </form>
                        <?php else: ?>
                            <div class="pdf-action-card p-3 small text-muted mb-3">
                                La pauta está cerrada. Las respuestas ya no se modifican. Para respaldo formal utiliza el PDF desde Pautas Aplicadas.
                            </div>
                        <?php endif; ?>
                        <?php if (empty($evidenciasActual)): ?>
                            <div class="small text-muted">Sin evidencias adjuntas.</div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                            <?php foreach ($evidenciasActual as $ev): ?>
                                <a class="list-group-item list-group-item-action px-0" href="<?= h($ev['ruta_archivo']) ?>" target="_blank">
                                    <i class="bi bi-paperclip me-1"></i><?= h($ev['nombre_original']) ?>
                                    <div class="small text-muted"><?= h(fechaChile($ev['created_at'])) ?> <?= !empty($ev['descripcion']) ? '· '.h($ev['descripcion']) : '' ?></div>
                                </a>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="apply-board-header mb-3">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                <div>
                    <div class="section-label mb-1">Pautas disponibles para aplicar</div>
                    <h2 class="h5 fw-bold mb-1">Selecciona una pauta</h2>
                    <div class="small text-muted">
                        En esta pantalla <strong>no se crean ni editan pautas</strong>. Solo se selecciona una pauta existente, se asigna al responsable o sujeto correspondiente y luego se completa la aplicación.
                    </div>
                </div>
                <div class="d-flex flex-column flex-md-row gap-2 align-items-md-center">
                    <div class="input-group input-group-sm search-pauta">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" id="buscarPautaDisponible" class="form-control" placeholder="Buscar pauta por nombre o código...">
                    </div>
                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle px-3 py-2">
                        <?= count($instrumentos) ?> pauta(s)
                    </span>
                </div>
            </div>
        </div>

        <?php if (!empty($asignacionesUsuario)): ?>
            <div class="card card-pro mb-3">
                <div class="card-body p-3">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-3">
                        <div>
                            <div class="section-label mb-1">Asignaciones pendientes</div>
                            <h3 class="h6 fw-bold mb-0">Pautas asignadas para aplicar</h3>
                            <div class="small text-muted">Estas asignaciones fueron creadas desde el diseñador de pautas por Calidad o un encargado autorizado.</div>
                        </div>
                        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2"><?= count($asignacionesUsuario) ?> pendiente(s)</span>
                    </div>
                    <div class="row g-2">
                        <?php foreach(array_slice($asignacionesUsuario, 0, 6) as $asig): ?>
                            <?php
                                $estAsig = $mapEst[(int)($asig['establecimiento_id'] ?? 0)]['nombre'] ?? 'Establecimiento por definir';
                                $firmaAsig = requiereFirmaDesdeInstrumento($asig);
                                $tipoAsig = $asig['tipo_sujeto_evaluado'] ?? 'funcionario';
                            ?>
                            <div class="col-12 col-lg-6">
                                <div class="border rounded-4 p-3 bg-light h-100">
                                    <div class="d-flex justify-content-between gap-2 align-items-start">
                                        <div class="min-w-0">
                                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle mb-2"><?= h($asig['instrumento_codigo']) ?></span>
                                            <div class="fw-bold"><?= h($asig['instrumento_nombre']) ?></div>
                                            <div class="small text-muted"><?= h($estAsig) ?> · <?= h($asig['unidad_evaluada'] ?: 'Unidad por definir') ?></div>
                                            <div class="d-flex flex-wrap gap-1 mt-2">
                                                <span class="meta-pill"><i class="bi bi-person-lines-fill"></i><?= h(textoTipoSujeto($tipoAsig)) ?></span>
                                                <span class="meta-pill"><i class="bi bi-clock-history"></i><?= (int)($asig['tiempo_estimado_minutos'] ?? 15) ?> min</span>
                                                <span class="meta-pill"><i class="bi bi-calendar-check"></i>Límite <?= h(fechaChile($asig['fecha_limite'] ?? '')) ?></span>
                                                <span class="meta-pill"><i class="bi <?= $firmaAsig ? 'bi-pen' : 'bi-pen-fill text-muted' ?>"></i><?= $firmaAsig ? 'Con firma' : 'Sin firma' ?></span>
                                            </div>
                                        </div>
                                        <button type="button"
                                                class="btn btn-primary btn-sm btn-round js-aplicar-pauta"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalAplicacion"
                                                data-asignacion-id="<?= (int)$asig['id'] ?>"
                                                data-establecimiento-id="<?= (int)($asig['establecimiento_id'] ?? 0) ?>"
                                                data-unidad-evaluada="<?= h($asig['unidad_evaluada'] ?? '') ?>"
                                                data-fecha-limite="<?= h($asig['fecha_limite'] ?? '') ?>"
                                                data-instrumento-id="<?= (int)$asig['instrumento_id'] ?>"
                                                data-instrumento-codigo="<?= h($asig['instrumento_codigo']) ?>"
                                                data-instrumento-nombre="<?= h($asig['instrumento_nombre']) ?>"
                                                data-tipo-sujeto="<?= h($tipoAsig) ?>"
                                                data-requiere-rut-paciente="<?= (int)(($tipoAsig === 'paciente') ? 1 : ($asig['requiere_rut_paciente'] ?? 0)) ?>"
                                                data-requiere-firma="<?= (int)$firmaAsig ?>"
                                                data-tiempo-estimado="<?= (int)($asig['tiempo_estimado_minutos'] ?? 15) ?>"
                                                data-plazo-cumplimiento="<?= (int)($asig['plazo_cumplimiento_dias'] ?? 5) ?>">
                                            <i class="bi bi-play-circle me-1"></i>Aplicar
                                        </button>
                                    </div>
                                    <?php if(!empty($asig['instrucciones'])): ?>
                                        <div class="small text-muted mt-2"><strong>Instrucciones:</strong> <?= h($asig['instrucciones']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($instrumentos)): ?>
            <div class="empty p-5 text-center text-muted">
                <i class="bi bi-clipboard2-plus fs-1 d-block mb-3"></i>
                <h2 class="h5 fw-bold text-dark">No hay pautas disponibles para aplicar</h2>
                <p class="mb-0">Primero debes diseñar la pauta en <strong>AcreditacionPautas.php</strong>. Esta pantalla queda solo para asignar y aplicar pautas ya creadas.</p>
            </div>
        <?php else: ?>
            <div class="row g-3" id="contenedorPautasDisponibles">
                <?php foreach($instrumentos as $pauta): ?>
                    <?php
                        $pid = (int)$pauta['id'];
                        $itemsCount = (int)($conteoItemsPorInstrumento[$pid]['activos'] ?? 0);
                        $appsCount = (int)($conteoAplicacionesPorInstrumento[$pid]['total'] ?? 0);
                        $appsAbiertas = (int)($conteoAplicacionesPorInstrumento[$pid]['abiertas'] ?? 0);
                        $tipoPauta = $pauta['tipo_instrumento'] ?? 'digital';
                        $estadoPauta = $pauta['estado'] ?? 'vigente';
                        $tipoSujetoPauta = $pauta['tipo_sujeto_evaluado'] ?? 'funcionario';
                        $requiereRutPacientePauta = ($tipoSujetoPauta === 'paciente') ? 1 : (int)($pauta['requiere_rut_paciente'] ?? 0);
                        $requiereFirmaPauta = requiereFirmaDesdeInstrumento($pauta);
                        $tiempoEstimadoPauta = (int)($pauta['tiempo_estimado_minutos'] ?? 15);
                        $plazoCumplimientoPauta = (int)($pauta['plazo_cumplimiento_dias'] ?? 5);
                        $appsPauta = [];
                        foreach ($aplicaciones as $appTmp) {
                            if ((int)$appTmp['instrumento_id'] === $pid) { $appsPauta[] = $appTmp; }
                        }
                        $textoBusqueda = strtolower(($pauta['codigo'] ?? '') . ' ' . ($pauta['nombre'] ?? '') . ' ' . ($pauta['descripcion'] ?? ''));
                    ?>
                    <div class="col-12 col-md-6 col-xxl-4 js-pauta-card-wrap" data-search="<?= h($textoBusqueda) ?>">
                        <div class="pauta-compact-card">
                            <div class="pauta-card-top pauta-card-click"
                                 <?php if($puedeGestionar): ?>
                                 role="button" tabindex="0"
                                 data-bs-toggle="modal"
                                 data-bs-target="#modalAplicacion"
                                 data-instrumento-id="<?= $pid ?>"
                                 data-instrumento-codigo="<?= h($pauta['codigo']) ?>"
                                 data-instrumento-nombre="<?= h($pauta['nombre']) ?>"
                                 data-tipo-sujeto="<?= h($tipoSujetoPauta) ?>"
                                 data-requiere-rut-paciente="<?= (int)$requiereRutPacientePauta ?>"
                                 data-requiere-firma="<?= (int)$requiereFirmaPauta ?>"
                                 data-tiempo-estimado="<?= (int)$tiempoEstimadoPauta ?>"
                                 data-plazo-cumplimiento="<?= (int)$plazoCumplimientoPauta ?>"
                                 <?php endif; ?>>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle pauta-code" title="<?= h($pauta['codigo']) ?>"><?= h($pauta['codigo']) ?></span>
                                    <span class="badge rounded-pill <?= $estadoPauta === 'vigente' ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle' ?>"><?= h($estadoPauta) ?></span>
                                </div>
                                <h3 class="pauta-name"><?= h($pauta['nombre']) ?></h3>
                                <?php if (!empty($pauta['descripcion'])): ?>
                                    <div class="small text-muted mt-2"><?= h(mb_strimwidth($pauta['descripcion'], 0, 155, '...')) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="pauta-card-body">
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    <span class="meta-pill"><i class="bi bi-ui-checks"></i><?= $itemsCount ?> criterio(s)</span>
                                    <span class="meta-pill"><i class="bi bi-percent"></i>Umbral <?= h(number_format((float)$pauta['umbral_porcentaje'], 1, ',', '.')) ?>%</span>
                                    <span class="meta-pill"><i class="bi bi-display"></i><?= h($tipoPauta) ?></span>
                                    <span class="meta-pill"><i class="bi bi-person-lines-fill"></i><?= h(textoTipoSujeto($tipoSujetoPauta)) ?></span>
                                    <span class="meta-pill"><i class="bi bi-clock-history"></i><?= (int)$tiempoEstimadoPauta ?> min</span>
                                    <span class="meta-pill"><i class="bi bi-calendar-check"></i><?= (int)$plazoCumplimientoPauta ?> días</span>
                                    <span class="meta-pill"><i class="bi <?= $requiereFirmaPauta ? 'bi-pen' : 'bi-pen-fill text-muted' ?>"></i><?= $requiereFirmaPauta ? 'Con firma' : 'Sin firma' ?></span>
                                    <span class="meta-pill"><i class="bi bi-clipboard-check"></i><?= $appsCount ?> aplicación(es)</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                    <div class="small text-muted">
                                        <?= $appsAbiertas > 0 ? h($appsAbiertas.' pendiente(s) / en proceso') : 'Lista para asignar' ?>
                                    </div>
                                    <?php if($puedeGestionar): ?>
                                        <div class="pauta-actions">
                                            <button type="button"
                                                    class="btn btn-primary btn-sm btn-round js-aplicar-pauta"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalAplicacion"
                                                    data-instrumento-id="<?= $pid ?>"
                                                    data-instrumento-codigo="<?= h($pauta['codigo']) ?>"
                                                    data-instrumento-nombre="<?= h($pauta['nombre']) ?>"
                                                    data-tipo-sujeto="<?= h($tipoSujetoPauta) ?>"
                                                    data-requiere-rut-paciente="<?= (int)$requiereRutPacientePauta ?>"
                                                    data-requiere-firma="<?= (int)$requiereFirmaPauta ?>"
                                                    data-tiempo-estimado="<?= (int)$tiempoEstimadoPauta ?>"
                                                    data-plazo-cumplimiento="<?= (int)$plazoCumplimientoPauta ?>">
                                                <i class="bi bi-person-plus me-1"></i>Asignar
                                            </button>
                                            <?php if($puedeAplicacionMasiva && $tipoSujetoPauta === 'funcionario'): ?>
                                                <button type="button"
                                                        class="btn btn-outline-primary btn-sm btn-round js-aplicar-pauta"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalMasiva"
                                                        data-instrumento-id="<?= $pid ?>"
                                                        data-instrumento-codigo="<?= h($pauta['codigo']) ?>"
                                                        data-instrumento-nombre="<?= h($pauta['nombre']) ?>"
                                                        data-tipo-sujeto="<?= h($tipoSujetoPauta) ?>"
                                                        data-requiere-rut-paciente="<?= (int)$requiereRutPacientePauta ?>"
                                                        data-requiere-firma="<?= (int)$requiereFirmaPauta ?>"
                                                        data-tiempo-estimado="<?= (int)$tiempoEstimadoPauta ?>"
                                                        data-plazo-cumplimiento="<?= (int)$plazoCumplimientoPauta ?>">
                                                    <i class="bi bi-people me-1"></i>Masiva
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sin permiso para aplicar</span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($appsPauta)): ?>
                                    <details class="mini-app-list">
                                        <summary class="small fw-bold text-primary" role="button">
                                            Ver aplicaciones registradas de esta pauta (<?= count($appsPauta) ?>)
                                        </summary>
                                        <?php foreach(array_slice($appsPauta, 0, 6) as $a): ?>
                                            <?php
                                                $estNombre = $mapEst[(int)$a['establecimiento_id']]['nombre'] ?? 'Establecimiento no disponible';
                                                $bad = ($a['cumple_umbral'] !== null && (int)$a['cumple_umbral'] === 0);
                                                $sujMini = etiquetaSujetoAplicacion($a);
                                            ?>
                                            <div class="mini-app-item">
                                                <div class="mini-app-info">
                                                    <div class="mini-app-nombre"><?= h(($sujMini['titulo'] ?? 'Sujeto') . ': ' . ($sujMini['nombre'] ?? '-')) ?></div>
                                                    <div class="mini-app-meta">
                                                        <i class="bi bi-building me-1"></i><?= h($estNombre) ?>
                                                        <span class="mx-1">·</span>
                                                        <i class="bi bi-diagram-3 me-1"></i><?= h($a['unidad_evaluada']) ?>
                                                        <span class="mx-1">·</span>
                                                        <i class="bi bi-calendar3 me-1"></i><?= h(fechaChile($a['fecha_observacion'])) ?>
                                                        <?php if (!empty($sujMini['rut'])): ?>
                                                            <span class="mx-1">·</span><i class="bi bi-person-vcard me-1"></i><?= h($sujMini['rut']) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="mt-2 d-flex flex-wrap gap-1">
                                                        <?= badgeEstadoAplicacion($a['estado']) ?>
                                                        <?= badgeCumplimiento($a['cumple_umbral'], $a['porcentaje_cumplimiento']) ?>
                                                    </div>
                                                </div>
                                                <div class="mini-app-actions">
                                                    <a href="AcreditacionAplicarPautas.php?aplicacion_id=<?= (int)$a['id'] ?>" class="btn btn-success btn-sm btn-round" onclick="event.stopPropagation();">
                                                        <i class="bi bi-play-circle me-1"></i>Abrir
                                                    </a>
                                                    <?php if($puedeGestionar && $a['estado']!=='anulada'): ?>
                                                        <form method="POST" class="form-anular m-0" onclick="event.stopPropagation();">
                                                            <input type="hidden" name="accion" value="anular_aplicacion">
                                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="aplicacion_id" value="<?= (int)$a['id'] ?>">
                                                            <button class="btn btn-outline-danger btn-sm btn-round" title="Anular" type="submit"><i class="bi bi-slash-circle"></i></button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if($puedeEliminar): ?>
                                                        <form method="POST" class="form-eliminar m-0" onclick="event.stopPropagation();">
                                                            <input type="hidden" name="accion" value="eliminar_aplicacion">
                                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="aplicacion_id" value="<?= (int)$a['id'] ?>">
                                                            <button class="btn btn-danger btn-sm btn-round" title="Eliminar" type="submit"><i class="bi bi-trash3"></i></button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if (count($appsPauta) > 6): ?>
                                            <div class="small text-muted mt-2">Se muestran las últimas 6 aplicaciones de esta pauta.</div>
                                        <?php endif; ?>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="sinResultadosPautas" class="empty p-5 text-center text-muted mt-3 d-none">
                <i class="bi bi-search fs-1 d-block mb-3"></i>
                <h2 class="h5 fw-bold text-dark">No se encontraron pautas</h2>
                <p class="mb-0">Prueba con otro nombre o código.</p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>


 

 
<div class="modal fade" id="modalImportarConsolidado" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="accion" value="importar_consolidado_excel">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <div class="modal-header modal-header-dark rounded-top-4 border-0">
                    <div>
                        <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet me-2 text-warning"></i>Importar consolidado Excel</h5>
                        <div class="small text-white-50">Carga planillas con Mes/año, Cumplidas, Total, % Cumplimiento y Cumple/No cumple.</div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-warning rounded-4">
                        <strong>Importante:</strong> el consolidado no evalúa funcionario por funcionario. Registra resultados ya calculados por unidad/mes, útil para respaldar indicadores de la Pauta de Cotejo.
                    </div>
                    <div class="row g-3">
                        <div class="col-lg-4"><label class="form-label">Pauta de cotejo oficial</label><select name="pauta_id" class="form-select rounded-3"><option value="0">Sin vincular</option><?php foreach($pautas as $p): ?><option value="<?= (int)$p['id'] ?>"><?= h($p['nombre'].' '.$p['version']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-lg-8"><label class="form-label">Característica asociada</label><select name="caracteristica_id" class="form-select rounded-3"><option value="0">Sin vincular</option><?php foreach($caracteristicas as $c): ?><option value="<?= (int)$c['id'] ?>"><?= h(($c['codigo']?:'S/C').' · '.$c['nombre']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-lg-5"><label class="form-label">Establecimiento del consolidado</label><select name="establecimiento_id" class="form-select rounded-3"><option value="0">Usar texto del Excel / no vincular</option><?php foreach($establecimientos as $e): ?><option value="<?= (int)$e['id'] ?>"><?= h($e['nombre']) ?><?= !empty($e['tipo'])?' · '.h($e['tipo']):'' ?></option><?php endforeach; ?></select></div>
                        <div class="col-lg-3"><label class="form-label">Texto establecimiento si no existe</label><input name="establecimiento_texto" class="form-control rounded-3" placeholder="Ej: CECOSF Río Seco"></div>
                        <div class="col-lg-4"><label class="form-label">Evaluación acreditación relacionada</label><select name="evaluacion_id" class="form-select rounded-3"><option value="0">Sin evaluación asociada</option><?php foreach($evaluaciones as $ev): ?><option value="<?= (int)$ev['id'] ?>"><?= h('#'.$ev['id'].' · '.$ev['nombre'].' · '.fechaChile($ev['fecha_inicio'])) ?></option><?php endforeach; ?></select></div>
                        <div class="col-lg-3"><label class="form-label">Umbral %</label><input name="umbral_porcentaje" type="number" step="0.01" value="75" class="form-control rounded-3"></div>
                        <div class="col-lg-6"><label class="form-label">Archivo XLSX</label><input type="file" name="archivo_consolidado" accept=".xlsx,.csv" class="form-control rounded-3" required></div>
                        <div class="col-lg-3 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="reemplazar_periodo" id="reemplazar_periodo" checked>
                                <label class="form-check-label" for="reemplazar_periodo">Reemplazar mismo periodo</label>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mt-3">
                        Este importador reconoce hojas tipo “PV DENTAL”, “PV TOMA MUESTRAS”, “PV CECOSF” y bloques con el título “PLANILLA DE DATOS PARA LA EVALUACIÓN DEL INDICADOR”.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-success btn-round"><i class="bi bi-upload me-1"></i>Importar consolidado</button>
                </div>
            </form>
        </div>
    </div>
</div>

 

 
<div class="modal fade" id="modalAplicacion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <form method="POST">
                <input type="hidden" name="accion" value="crear_aplicacion">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="asignacion_id" class="js-asignacion-id-hidden" value="">
                <div class="modal-header modal-header-dark rounded-top-4 border-0">
                    <div>
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-clipboard-plus me-2 text-warning"></i>Asignar / aplicar pauta
                        </h5>
                        <div class="small text-white-50">El formulario cambia según la pauta: funcionario, paciente, unidad o documento; la firma solo se exige si la pauta lo requiere.</div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="alert alert-info rounded-4 mb-3">
                        <strong>Importante:</strong> el responsable/evaluador será automáticamente el usuario conectado que asigna y aplica la pauta.
                    </div>

                    <div class="alert alert-primary rounded-4 mb-3 js-pauta-modal-box">
                        <strong>Pauta seleccionada:</strong>
                        <span class="js-pauta-modal-nombre">Selecciona una pauta desde la tarjeta.</span>
                    </div>

                     
                    <input type="hidden" name="instrumento_id" class="js-instrumento-id-hidden" value="<?= $instrumentoId > 0 ? (int)$instrumentoId : '' ?>">

                    <div class="card border-0 bg-light rounded-4 mb-3">
                        <div class="card-body p-3">
                            <div class="section-label mb-2">Datos de aplicación</div>
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <label class="form-label">Establecimiento</label>
                                    <select name="establecimiento_id" class="form-select rounded-3" required>
                                        <option value="">Seleccionar establecimiento...</option>
                                        <?php foreach($establecimientos as $e): ?>
                                            <option value="<?= (int)$e['id'] ?>">
                                                <?= h($e['nombre']) ?><?= !empty($e['tipo'])?' · '.h($e['tipo']):'' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-3">
                                    <label class="form-label">Fecha de aplicación</label>
                                    <input type="date" name="fecha_observacion" value="<?= h(date('Y-m-d')) ?>" class="form-control rounded-3 js-fecha-aplicacion-modal" required>
                                </div>
                                <div class="col-lg-3">
                                    <label class="form-label">Fecha límite</label>
                                    <input type="date" name="fecha_limite" class="form-control rounded-3 js-fecha-limite-modal">
                                    <div class="small text-muted mt-1 js-plazo-hint">Se calcula según el plazo de la pauta.</div>
                                </div>
                                <div class="col-lg-6">
                                    <label class="form-label">Unidad / sector donde se aplica</label>
                                    <input name="unidad_evaluada" class="form-control rounded-3 js-unidad-modal" value="Aplicación de pauta" placeholder="Ej: Toma de muestras, PRO Enfermería, Dental" required>
                                </div>
                                <div class="col-lg-6">
                                    <label class="form-label">Responsable / evaluador</label>
                                    <input type="text" class="form-control rounded-3 bg-white" value="<?= h($usuarioActualNombre) ?>" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card border-0 bg-white rounded-4 shadow-sm js-bloque-funcionario">
                        <div class="card-body p-3">
                            <div class="section-label mb-2">Funcionario que recibe / será observado</div>
                            <div class="row g-3">
                                <div class="col-lg-12">
                                    <label class="form-label">Buscar funcionario registrado</label>
                                    <select name="funcionario_usuario_id" class="form-select rounded-3 selector-funcionario">
                                        <option value="0">Carga manual / no seleccionar</option>
                                        <?php foreach($usuarios as $u): ?>
                                            <option value="<?= (int)$u['id'] ?>"
                                                    data-nombre="<?= h($u['nombre']) ?>"
                                                    data-rut="<?= h($u['rut']) ?>"
                                                    data-correo="<?= h($u['correo']) ?>">
                                                <?= h($u['nombre']) ?><?= !empty($u['rut'])?' · '.h($u['rut']):'' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="small text-muted mt-1">Si el funcionario existe, selecciónalo y se completan nombre, RUT y correo. Si no existe, ingrésalo manualmente.</div>
                                </div>

                                <div class="col-lg-5">
                                    <label class="form-label">Nombre funcionario</label>
                                    <input name="funcionario_nombre" class="form-control rounded-3 js-funcionario-nombre">
                                </div>
                                <div class="col-lg-2">
                                    <label class="form-label">RUT</label>
                                    <input name="funcionario_rut" class="form-control rounded-3" placeholder="Ej: 12345678-9">
                                </div>
                                <div class="col-lg-3">
                                    <label class="form-label">Cargo</label>
                                    <input name="funcionario_cargo" class="form-control rounded-3" placeholder="Ej: Médico, TENS, Administrativo">
                                </div>
                                <div class="col-lg-2">
                                    <label class="form-label">Fecha ingreso</label>
                                    <input type="date" name="funcionario_fecha_ingreso" class="form-control rounded-3">
                                </div>
                                <div class="col-lg-6">
                                    <label class="form-label">Correo personal / institucional</label>
                                    <input type="email" name="funcionario_correo" class="form-control rounded-3">
                                </div>
                                <div class="col-lg-6">
                                    <label class="form-label">Observación general opcional</label>
                                    <input name="observacion_general" class="form-control rounded-3" placeholder="Ej: Inducción realizada según pauta institucional.">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card border-0 bg-white rounded-4 shadow-sm mt-3 js-bloque-paciente d-none">
                        <div class="card-body p-3">
                            <div class="section-label mb-2">Paciente / registro clínico evaluado</div>
                            <div class="row g-3">
                                <div class="col-lg-4">
                                    <label class="form-label">RUT paciente <span class="text-danger js-rut-paciente-obligatorio">*</span></label>
                                    <input name="rut_paciente" class="form-control rounded-3 js-rut-paciente" placeholder="Ej: 12345678-9">
                                </div>
                                <div class="col-lg-8">
                                    <label class="form-label">Nombre paciente / identificación del registro</label>
                                    <input name="nombre_paciente" class="form-control rounded-3 js-nombre-paciente" placeholder="Opcional. Se puede registrar solo RUT si corresponde.">
                                </div>
                            </div>
                            <div class="small text-muted mt-2">Este dato queda asociado a la aplicación real de la pauta, no al diseño de preguntas.</div>
                        </div>
                    </div>

                    <div class="alert alert-light border rounded-4 mt-3 mb-0 small js-info-firma-modal">
                        <i class="bi bi-info-circle me-1"></i>
                        Al abrir la aplicación se responderán los criterios de la pauta. La firma se solicitará solo si esta pauta la exige.
                    </div>
                </div>

                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary btn-round">
                        <i class="bi bi-save2 me-1"></i>Crear aplicación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

 
<div class="modal fade" id="modalMasiva" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <form method="POST">
                <input type="hidden" name="accion" value="crear_aplicacion_masiva">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="unidad_evaluada" value="Aplicación de pauta">
                <div class="modal-header modal-header-dark rounded-top-4 border-0">
                    <div>
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-people me-2 text-warning"></i>Asignación masiva de pauta
                        </h5>
                        <div class="small text-white-50">Crea una aplicación individual por cada funcionario seleccionado.</div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="alert alert-warning rounded-4">
                        <strong>Cómo funciona:</strong> se usará la misma pauta, establecimiento y fecha para todos los funcionarios seleccionados. El responsable/evaluador será el usuario conectado.
                    </div>

                    <div class="alert alert-primary rounded-4 mb-3 js-pauta-modal-box">
                        <strong>Pauta seleccionada:</strong>
                        <span class="js-pauta-modal-nombre">Selecciona una pauta desde la tarjeta.</span>
                    </div>

                     
                    <input type="hidden" name="instrumento_id" class="js-instrumento-id-hidden" value="<?= $instrumentoId > 0 ? (int)$instrumentoId : '' ?>">

                    <div class="card border-0 bg-light rounded-4 mb-3">
                        <div class="card-body p-3">
                            <div class="section-label mb-2">Datos generales</div>
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <label class="form-label">Establecimiento</label>
                                    <select name="establecimiento_id" class="form-select rounded-3" required>
                                        <option value="">Seleccionar establecimiento...</option>
                                        <?php foreach($establecimientos as $e): ?>
                                            <option value="<?= (int)$e['id'] ?>">
                                                <?= h($e['nombre']) ?><?= !empty($e['tipo'])?' · '.h($e['tipo']):'' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-3">
                                    <label class="form-label">Fecha de aplicación</label>
                                    <input type="date" name="fecha_observacion" value="<?= h(date('Y-m-d')) ?>" class="form-control rounded-3" required>
                                </div>
                                <div class="col-lg-3">
                                    <label class="form-label">Responsable / evaluador</label>
                                    <input type="text" class="form-control rounded-3 bg-white" value="<?= h($usuarioActualNombre) ?>" readonly>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Observación general opcional</label>
                                    <input name="observacion_general" class="form-control rounded-3" placeholder="Ej: Aplicación masiva según programación institucional.">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-lg-6">
                            <label class="form-label">Seleccionar funcionarios registrados</label>
                            <input type="search" class="form-control rounded-3 mb-2 buscador-masivo" placeholder="Buscar por nombre o RUT...">
                            <select name="funcionarios_ids[]" class="form-select rounded-3 select-masivo" multiple size="14">
                                <?php foreach($usuarios as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>">
                                        <?= h($u['nombre']) ?><?= !empty($u['rut'])?' · '.h($u['rut']):'' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="d-flex gap-2 mt-2">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-round btn-seleccionar-visibles">Seleccionar visibles</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-round btn-limpiar-seleccion">Limpiar</button>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label">O pegar lista desde Excel</label>
                            <textarea name="funcionarios_manual" class="form-control rounded-3" rows="16" placeholder="12.345.678-9; Juan Pérez; TENS; correo@cormupa.cl&#10;María Soto; 11.111.111-1; Enfermera; correo@cormupa.cl"></textarea>
                            <div class="small text-muted mt-2">Acepta RUT; Nombre; Cargo; Correo o Nombre; RUT; Cargo; Correo.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary btn-round">
                        <i class="bi bi-save2 me-1"></i>Crear aplicaciones
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($aplicacionActual && !$aplicacionBloqueada && !empty($requiereFirmaAplicacion)): ?>
 
<div class="modal fade" id="modalFirmaGuardar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header modal-header-dark rounded-top-4 border-0">
                <div>
                    <h5 class="modal-title fw-bold"><i class="bi bi-pen me-2 text-warning"></i>Firma y cierre de pauta</h5>
                    <div class="small text-white-50">La pauta quedará cerrada y no podrá volver a modificarse desde esta pantalla.</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-warning rounded-4 small">
                    <strong>Antes de firmar:</strong> verifica que las respuestas, fechas y observaciones estén correctas. Al confirmar se guardará el cálculo, la firma digital y el documento quedará bloqueado.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label">Nombre de quien firma</label>
                        <input type="text" id="firmaFuncionarioNombreModal" class="form-control rounded-3" value="<?= h($firmaNombreActual) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">RUT</label>
                        <input type="text" id="firmaFuncionarioRutModal" class="form-control rounded-3" value="<?= h($firmaRutActual) ?>">
                    </div>
                </div>
                <label class="form-label">Firma digital</label>
                <canvas id="canvasFirmaFuncionario" class="signature-pad"></canvas>
                <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                    <div class="small text-muted">Firma con mouse, dedo o lápiz táctil.</div>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-round" id="btnLimpiarFirma"><i class="bi bi-eraser me-1"></i>Limpiar firma</button>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Volver a revisar</button>
                <button type="button" class="btn btn-success btn-round" id="btnConfirmarFirmaGuardar"><i class="bi bi-lock-fill me-1"></i>Firmar, guardar y cerrar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {

    function sumarDiasIso(fechaIso, dias) {
        if (!fechaIso) return '';
        const d = new Date(fechaIso + 'T00:00:00');
        if (Number.isNaN(d.getTime())) return '';
        d.setDate(d.getDate() + (parseInt(dias || '0', 10) || 0));
        return d.toISOString().slice(0, 10);
    }

    function configurarFormularioPorTipo(modal, trigger) {
        const tipo = trigger.dataset.tipoSujeto || 'funcionario';
        const requiereRutPaciente = trigger.dataset.requiereRutPaciente === '1' || tipo === 'paciente';
        const requiereFirma = trigger.dataset.requiereFirma === '1';
        const plazo = parseInt(trigger.dataset.plazoCumplimiento || '5', 10) || 0;
        const tiempo = parseInt(trigger.dataset.tiempoEstimado || '15', 10) || 15;

        const bloqueFuncionario = modal.querySelector('.js-bloque-funcionario');
        const bloquePaciente = modal.querySelector('.js-bloque-paciente');
        const funcionarioNombre = modal.querySelector('.js-funcionario-nombre');
        const rutPaciente = modal.querySelector('.js-rut-paciente');
        const nombrePaciente = modal.querySelector('.js-nombre-paciente');
        const infoFirma = modal.querySelector('.js-info-firma-modal');
        const fechaAplicacion = modal.querySelector('.js-fecha-aplicacion-modal');
        const fechaLimite = modal.querySelector('.js-fecha-limite-modal');
        const plazoHint = modal.querySelector('.js-plazo-hint');
        const unidad = modal.querySelector('.js-unidad-modal');

        if (bloqueFuncionario) bloqueFuncionario.classList.toggle('d-none', tipo !== 'funcionario');
        if (bloquePaciente) bloquePaciente.classList.toggle('d-none', tipo !== 'paciente');
        if (funcionarioNombre) funcionarioNombre.required = tipo === 'funcionario';
        if (rutPaciente) rutPaciente.required = requiereRutPaciente;
        if (nombrePaciente) nombrePaciente.required = false;

        if (fechaAplicacion && fechaLimite) {
            const recalcular = () => {
                if (!fechaLimite.value) fechaLimite.value = sumarDiasIso(fechaAplicacion.value, plazo);
            };
            recalcular();
            fechaAplicacion.onchange = () => { fechaLimite.value = sumarDiasIso(fechaAplicacion.value, plazo); };
        }
        if (plazoHint) plazoHint.textContent = `Plazo de la pauta: ${plazo} día(s). Tiempo estimado: ${tiempo} minuto(s).`;
        if (infoFirma) {
            infoFirma.innerHTML = `<i class="bi bi-info-circle me-1"></i> Tipo de sujeto: <strong>${tipo}</strong>. ${requiereFirma ? 'Esta pauta solicitará firma al cerrar.' : 'Esta pauta no exigirá firma al cerrar.'}`;
        }
        if (unidad && unidad.value === 'Aplicación de pauta') {
            if (tipo === 'paciente') unidad.value = 'Atención clínica / registro paciente';
            if (tipo === 'unidad') unidad.value = 'Unidad / sector evaluado';
            if (tipo === 'documento') unidad.value = 'Documento / evidencia';
        }
    }

    function aplicarPautaEnModal(modal, trigger) {
        if (!modal || !trigger) return;
        const instrumentoId = trigger.dataset.instrumentoId || '';
        const codigo = trigger.dataset.instrumentoCodigo || '';
        const nombre = trigger.dataset.instrumentoNombre || '';
        const inputInstrumento = modal.querySelector('input[name="instrumento_id"]');
        if (inputInstrumento && instrumentoId !== '') {
            inputInstrumento.value = instrumentoId;
            inputInstrumento.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const inputAsig = modal.querySelector('input[name="asignacion_id"]');
        if (inputAsig) inputAsig.value = trigger.dataset.asignacionId || '';
        const unidad = modal.querySelector('input[name="unidad_evaluada"]');
        if (unidad && trigger.dataset.unidadEvaluada) unidad.value = trigger.dataset.unidadEvaluada;
        const fechaLimite = modal.querySelector('input[name="fecha_limite"]');
        if (fechaLimite && trigger.dataset.fechaLimite) fechaLimite.value = trigger.dataset.fechaLimite;
        const est = modal.querySelector('select[name="establecimiento_id"]');
        if (est && trigger.dataset.establecimientoId && trigger.dataset.establecimientoId !== '0') est.value = trigger.dataset.establecimientoId;
        const box = modal.querySelector('.js-pauta-modal-box');
        const label = modal.querySelector('.js-pauta-modal-nombre');
        if (box && label && (codigo || nombre)) {
            const firmaTxt = trigger.dataset.requiereFirma === '1' ? ' · Con firma' : ' · Sin firma';
            const sujetoTxt = trigger.dataset.tipoSujeto ? ' · ' + trigger.dataset.tipoSujeto : '';
            label.textContent = (codigo ? codigo + ' · ' : '') + nombre + sujetoTxt + firmaTxt;
            box.classList.remove('d-none');
        }
        configurarFormularioPorTipo(modal, trigger);
    }

    ['modalAplicacion', 'modalMasiva'].forEach(id => {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (trigger && trigger.dataset && trigger.dataset.instrumentoId) {
                aplicarPautaEnModal(modal, trigger);
            }
        });
        modal.addEventListener('hide.bs.modal', () => {
            if (document.activeElement && modal.contains(document.activeElement)) {
                document.activeElement.blur();
            }
        });
    });

    document.querySelectorAll('#modalAplicacion form, #modalMasiva form').forEach(form => {
        form.addEventListener('submit', (event) => {
            const input = form.querySelector('input[name="instrumento_id"]');
            if (!input || !input.value) {
                event.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Seleccione una pauta',
                    text: 'Debes presionar el botón Asignar o Masiva desde una tarjeta de pauta.',
                    confirmButtonText: 'Entendido'
                });
                return;
            }
            const rutPaciente = form.querySelector('.js-rut-paciente');
            if (rutPaciente && rutPaciente.required && !rutPaciente.value.trim()) {
                event.preventDefault();
                Swal.fire({ icon:'warning', title:'Falta RUT paciente', text:'Esta pauta requiere registrar el RUT del paciente antes de crear la aplicación.' });
                return;
            }
        });
    });

    document.querySelectorAll('.pauta-apply-card, .pauta-card-click').forEach(card => {
        card.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                const modal = document.getElementById('modalAplicacion');
                if (!modal) return;
                aplicarPautaEnModal(modal, card);
                bootstrap.Modal.getOrCreateInstance(modal).show(card);
            }
        });
    });

    const buscarPauta = document.getElementById('buscarPautaDisponible');
    if (buscarPauta) {
        const filtrarPautas = () => {
            const q = buscarPauta.value.trim().toLowerCase();
            let visibles = 0;
            document.querySelectorAll('.js-pauta-card-wrap').forEach(card => {
                const txt = (card.dataset.search || '').toLowerCase();
                const mostrar = q === '' || txt.includes(q);
                card.classList.toggle('d-none', !mostrar);
                if (mostrar) visibles++;
            });
            const empty = document.getElementById('sinResultadosPautas');
            if (empty) empty.classList.toggle('d-none', visibles !== 0);
        };
        buscarPauta.addEventListener('input', filtrarPautas);
        filtrarPautas();
    }

    document.querySelectorAll('.js-aplicar-pauta').forEach(btn => {
        btn.addEventListener('click', (event) => {
            event.stopPropagation();
        });
    });

    document.querySelectorAll('.selector-funcionario').forEach(sel => {
        sel.addEventListener('change', () => {
            const opt = sel.options[sel.selectedIndex]; const form = sel.closest('form'); if(!form || !opt) return;
            if(opt.value === '0') return;
            const set = (name,val) => { const el = form.querySelector(`[name="${name}"]`); if(el && !el.value) el.value = val || ''; };
            set('funcionario_nombre', opt.dataset.nombre); set('funcionario_rut', opt.dataset.rut); set('funcionario_correo', opt.dataset.correo);
        });
    });
    document.querySelectorAll('.buscador-masivo').forEach(inp => { inp.addEventListener('input',()=>{ const form=inp.closest('form'); const sel=form.querySelector('.select-masivo'); const q=inp.value.toLowerCase(); Array.from(sel.options).forEach(o=>{ o.hidden = q!=='' && !o.textContent.toLowerCase().includes(q); }); }); });
    document.querySelectorAll('.btn-seleccionar-visibles').forEach(btn => { btn.addEventListener('click',()=>{ const sel=btn.closest('form').querySelector('.select-masivo'); Array.from(sel.options).forEach(o=>{ if(!o.hidden) o.selected=true; }); }); });
    document.querySelectorAll('.btn-limpiar-seleccion').forEach(btn => { btn.addEventListener('click',()=>{ const sel=btn.closest('form').querySelector('.select-masivo'); Array.from(sel.options).forEach(o=>{o.selected=false;o.hidden=false;}); }); });
    document.querySelectorAll('.form-anular').forEach(f=>{ f.addEventListener('submit',e=>{ e.preventDefault(); Swal.fire({title:'¿Anular aplicación?',icon:'warning',showCancelButton:true,confirmButtonText:'Anular',cancelButtonText:'Cancelar',confirmButtonColor:'#dc3545'}).then(r=>{if(r.isConfirmed)f.submit();}); }); });
    document.querySelectorAll('.form-eliminar').forEach(f=>{ f.addEventListener('submit',e=>{ e.preventDefault(); Swal.fire({title:'¿Eliminar definitivamente?',html:'Se eliminará la aplicación, respuestas y evidencias asociadas.<br><strong>Esta acción no se puede deshacer.</strong>',icon:'error',showCancelButton:true,confirmButtonText:'Eliminar',cancelButtonText:'Cancelar',confirmButtonColor:'#dc3545'}).then(r=>{if(r.isConfirmed)f.submit();}); }); });
    function activarFiltroEstructura(prefix){
        const car = document.getElementById(prefix + '_caracteristica');
        if(!car) return;
        const filtrar = () => {
            const id = car.value;
            [prefix + '_elemento', prefix + '_punto'].forEach(sid=>{
                const s=document.getElementById(sid); if(!s) return;
                Array.from(s.options).forEach((o,i)=>{
                    if(i===0) return;
                    const show = !id || id==='0' || o.dataset.caracteristica === id;
                    o.hidden=!show;
                    if(!show && o.selected) s.value='0';
                });
            });
        };
        car.addEventListener('change', filtrar);
        filtrar();
    }
    activarFiltroEstructura('inst');
    activarFiltroEstructura('gen');




    
    const formRespuestasPauta = document.getElementById('formRespuestasPauta');
    const modalFirmaEl = document.getElementById('modalFirmaGuardar');
    const canvasFirma = document.getElementById('canvasFirmaFuncionario');
    const btnConfirmarFirma = document.getElementById('btnConfirmarFirmaGuardar');
    const btnLimpiarFirma = document.getElementById('btnLimpiarFirma');
    let firmaDibujada = false;
    let enviandoConFirma = false;
    let ctxFirma = null;

    function redimensionarCanvasFirma() {
        if (!canvasFirma) return;
        const rect = canvasFirma.getBoundingClientRect();
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvasFirma.width = Math.max(1, Math.floor(rect.width * ratio));
        canvasFirma.height = Math.max(1, Math.floor(rect.height * ratio));
        ctxFirma = canvasFirma.getContext('2d');
        ctxFirma.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctxFirma.lineWidth = 2.4;
        ctxFirma.lineCap = 'round';
        ctxFirma.lineJoin = 'round';
        ctxFirma.strokeStyle = '#0f172a';
        ctxFirma.fillStyle = '#ffffff';
        ctxFirma.fillRect(0, 0, rect.width, rect.height);
        firmaDibujada = false;
    }

    function puntoCanvas(event) {
        const rect = canvasFirma.getBoundingClientRect();
        const p = event.touches && event.touches.length ? event.touches[0] : event;
        return { x: p.clientX - rect.left, y: p.clientY - rect.top };
    }

    if (canvasFirma) {
        let dibujando = false;
        const iniciar = (event) => {
            event.preventDefault();
            if (!ctxFirma) redimensionarCanvasFirma();
            dibujando = true;
            const p = puntoCanvas(event);
            ctxFirma.beginPath();
            ctxFirma.moveTo(p.x, p.y);
        };
        const mover = (event) => {
            if (!dibujando || !ctxFirma) return;
            event.preventDefault();
            const p = puntoCanvas(event);
            ctxFirma.lineTo(p.x, p.y);
            ctxFirma.stroke();
            firmaDibujada = true;
        };
        const terminar = () => { dibujando = false; };
        canvasFirma.addEventListener('mousedown', iniciar);
        canvasFirma.addEventListener('mousemove', mover);
        window.addEventListener('mouseup', terminar);
        canvasFirma.addEventListener('touchstart', iniciar, { passive: false });
        canvasFirma.addEventListener('touchmove', mover, { passive: false });
        canvasFirma.addEventListener('touchend', terminar);
        if (btnLimpiarFirma) btnLimpiarFirma.addEventListener('click', redimensionarCanvasFirma);
        if (modalFirmaEl) modalFirmaEl.addEventListener('shown.bs.modal', () => setTimeout(redimensionarCanvasFirma, 80));
    }

    function validarRespuestasAntesDeFirmar(form) {
        const pendientes = [];
        const fechasFaltantes = [];
        form.querySelectorAll('.js-respuesta-item').forEach((select, idx) => {
            if (select.value === 'pendiente') pendientes.push(idx + 1);
            const card = select.closest('.js-response-card');
            const fecha = card ? card.querySelector('.js-fecha-item') : null;
            if (fecha && fecha.dataset.requiereFecha === '1' && select.value !== 'pendiente' && !fecha.value) fechasFaltantes.push(idx + 1);
        });
        if (pendientes.length > 0) return { ok:false, title:'Respuestas pendientes', text:'Completa todas las respuestas antes de cerrar. Pendientes: #' + pendientes.slice(0,8).join(', ') + (pendientes.length > 8 ? '...' : '') };
        if (fechasFaltantes.length > 0) return { ok:false, title:'Fechas obligatorias', text:'Completa la fecha en los criterios que la solicitan. Revisar: #' + fechasFaltantes.slice(0,8).join(', ') + (fechasFaltantes.length > 8 ? '...' : '') };
        return { ok:true };
    }

    if (formRespuestasPauta) {
        formRespuestasPauta.addEventListener('submit', (event) => {
            if (formRespuestasPauta.dataset.bloqueada === '1') {
                event.preventDefault();
                Swal.fire('Documento cerrado', 'Esta pauta ya fue cerrada. No se pueden modificar respuestas.', 'info');
                return;
            }
            if (enviandoConFirma) return;
            event.preventDefault();
            const validacion = validarRespuestasAntesDeFirmar(formRespuestasPauta);
            if (!validacion.ok) {
                Swal.fire({ icon:'warning', title:validacion.title, text:validacion.text, confirmButtonText:'Revisar' });
                return;
            }
            const requiereFirma = formRespuestasPauta.dataset.requiereFirma === '1';
            if (!requiereFirma) {
                Swal.fire({
                    icon: 'question',
                    title: 'Cerrar pauta sin firma',
                    text: 'Esta pauta no requiere firma. Se guardarán las respuestas y quedará cerrada/bloqueada.',
                    showCancelButton: true,
                    confirmButtonText: 'Guardar y cerrar',
                    cancelButtonText: 'Volver a revisar',
                    confirmButtonColor: '#198754'
                }).then(r => {
                    if (r.isConfirmed) {
                        enviandoConFirma = true;
                        formRespuestasPauta.submit();
                    }
                });
                return;
            }
            if (!modalFirmaEl) {
                Swal.fire('Firma no disponible', 'No se encontró el modal de firma. Recarga la página.', 'error');
                return;
            }
            bootstrap.Modal.getOrCreateInstance(modalFirmaEl).show();
        });
        formRespuestasPauta.querySelectorAll('.js-respuesta-item').forEach(select => {
            select.addEventListener('change', () => {
                const card = select.closest('.js-response-card');
                const fecha = card ? card.querySelector('.js-fecha-item') : null;
                if (fecha && !fecha.value && select.value !== 'pendiente') fecha.value = formRespuestasPauta.dataset.fechaAplicacion || new Date().toISOString().slice(0,10);
            });
        });
    }

    if (btnConfirmarFirma && formRespuestasPauta) {
        btnConfirmarFirma.addEventListener('click', () => {
            if (!firmaDibujada) {
                Swal.fire('Falta firma', 'El funcionario debe firmar antes de guardar y cerrar la pauta.', 'warning');
                return;
            }
            const nombre = document.getElementById('firmaFuncionarioNombreModal')?.value.trim() || '';
            if (!nombre) {
                Swal.fire('Falta nombre', 'Debe indicar el nombre de quien firma.', 'warning');
                return;
            }
            document.getElementById('firmaFuncionarioDataPost').value = canvasFirma.toDataURL('image/png');
            document.getElementById('firmaFuncionarioNombrePost').value = nombre;
            document.getElementById('firmaFuncionarioRutPost').value = document.getElementById('firmaFuncionarioRutModal')?.value.trim() || '';
            enviandoConFirma = true;
            formRespuestasPauta.submit();
        });
    }

    
    
    function actualizarResultadoPautaEnVivo() {
        const form = document.getElementById('formRespuestasPauta');
        if (!form) return;

        const selects = Array.from(form.querySelectorAll('.js-respuesta-item'));
        const umbral = parseFloat((form.dataset.umbral || '0').replace(',', '.')) || 0;

        let cumple = 0;
        let noCumple = 0;
        let noAplica = 0;
        let pendiente = 0;

        selects.forEach(select => {
            const val = select.value;
            const card = select.closest('.js-response-card');
            if (card) {
                card.classList.remove('cumple', 'no_cumple', 'no_aplica', 'pendiente');
                card.classList.add(val || 'pendiente');
            }

            if (val === 'cumple') cumple++;
            else if (val === 'no_cumple') noCumple++;
            else if (val === 'no_aplica') noAplica++;
            else pendiente++;
        });

        const evaluables = cumple + noCumple;
        const respondidos = cumple + noCumple + noAplica;
        const porcentaje = evaluables > 0 ? (cumple / evaluables) * 100 : 0;
        const porcentajeMostrar = porcentaje.toLocaleString('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
        const cumpleUmbral = evaluables > 0 && porcentaje >= umbral;

        const setText = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
        };

        setText('porcentajeVivo', porcentajeMostrar);
        setText('contadorCumpleVivo', cumple);
        setText('contadorNoCumpleVivo', noCumple);
        setText('contadorNoAplicaVivo', noAplica);
        setText('contadorPendienteVivo', pendiente);
        setText('detalleVivo', `${respondidos} respondida(s) · ${evaluables} evaluable(s) · ${pendiente} pendiente(s)`);

        const barra = document.getElementById('barraResultadoVivo');
        if (barra) {
            barra.style.width = Math.min(100, Math.max(0, porcentaje)) + '%';
            barra.classList.remove('bg-success', 'bg-danger', 'bg-warning');
            if (evaluables === 0) barra.classList.add('bg-warning');
            else barra.classList.add(cumpleUmbral ? 'bg-success' : 'bg-danger');
        }

        const badge = document.getElementById('resultadoBadgeVivo');
        if (badge) {
            badge.className = 'badge rounded-pill border';
            if (evaluables === 0) {
                badge.classList.add('bg-secondary-subtle', 'text-secondary-emphasis', 'border-secondary-subtle');
                badge.textContent = 'Sin resultado';
            } else if (cumpleUmbral) {
                badge.classList.add('bg-success-subtle', 'text-success-emphasis', 'border-success-subtle');
                badge.textContent = 'Cumple umbral';
            } else {
                badge.classList.add('bg-danger-subtle', 'text-danger-emphasis', 'border-danger-subtle');
                badge.textContent = 'No cumple umbral';
            }
        }
    }

    document.querySelectorAll('#formRespuestasPauta .js-respuesta-item').forEach(select => {
        select.addEventListener('change', actualizarResultadoPautaEnVivo);
    });
    actualizarResultadoPautaEnVivo();

    
    
    function prepararScrollModal(modal) {
        const dialog = modal.querySelector('.modal-dialog.modal-acreditacion');
        const content = modal.querySelector('.modal-content');
        const form = content ? content.querySelector(':scope > form') : null;
        const body = modal.querySelector('.modal-body');

        if (dialog) {
            dialog.style.height = 'calc(100dvh - .9rem)';
            dialog.style.display = 'flex';
            dialog.style.alignItems = 'stretch';
        }
        if (content) {
            content.style.height = '100%';
            content.style.display = 'flex';
            content.style.flexDirection = 'column';
            content.style.overflow = 'hidden';
        }
        if (form) {
            form.style.height = '100%';
            form.style.maxHeight = '100%';
            form.style.minHeight = '0';
            form.style.display = 'flex';
            form.style.flexDirection = 'column';
            form.style.overflow = 'hidden';
        }
        if (body) {
            body.style.flex = '1 1 auto';
            body.style.minHeight = '0';
            body.style.maxHeight = 'none';
            body.style.overflowY = 'auto';
            body.style.overflowX = 'hidden';
            body.scrollTop = 0;
        }
    }

    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('show.bs.modal', () => prepararScrollModal(modal));
        modal.addEventListener('shown.bs.modal', () => prepararScrollModal(modal));
    });
});
</script>
</body>
</html>
