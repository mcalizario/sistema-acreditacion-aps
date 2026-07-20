<?php






if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbPrincipal    = $conn ?? null;
$dbAcreditacion = $conn_acreditacion ?? null;

if (!$dbPrincipal instanceof mysqli) { die('Error: no se encontró $conn en DB/conexion.php'); }
if (!$dbAcreditacion instanceof mysqli) { die('Error: no se encontró $conn_acreditacion en DB/conexion.php'); }
if (!isset($_SESSION['id_usuario'])) { header('Location: index.php'); exit(); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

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

function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function usuarioActualId(): int { return (int)($_SESSION['id_usuario'] ?? 0); }
function validarCsrf(): bool { return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']); }
function rolAdminSesion(): bool
{
    $rol = (int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? 0);
    $rn  = strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? ''));
    return $rol === 1 || strpos($rn, 'admin') !== false || strpos($rn, 'super') !== false;
}

$esAdministrador = rolAdminSesion();
$puedeVer = $esAdministrador || usuarioTienePermiso('Acreditación', 'Auditoría') || usuarioTienePermiso('Acreditacion', 'Auditoría') || usuarioTienePermiso('Acreditación APS', 'Auditoría');
$puedeRestaurar = $esAdministrador || usuarioTienePermiso('Acreditación', 'Restaurar Auditoría') || usuarioTienePermiso('Acreditación', 'Restaurar') || usuarioTienePermiso('Acreditación APS', 'Restaurar Auditoría');

if (!$puedeVer) { header('Location: menu.php?error=acceso_denegado'); exit(); }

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
    $stmt = $db->prepare("SELECT COUNT(*) total FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1");
    if (!$stmt) { return false; }
    $stmt->bind_param('s', $tabla);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ((int)($row['total'] ?? 0)) > 0;
}

function columnasTabla(mysqli $db, string $tabla): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !existeTabla($db, $tabla)) { return []; }
    $cols = [];
    $res = $db->query("SHOW COLUMNS FROM `{$tabla}`");
    if ($res) { while ($row = $res->fetch_assoc()) { $cols[] = $row['Field']; } }
    return $cols;
}

function existeColumna(mysqli $db, string $tabla, string $columna): bool
{
    return in_array($columna, columnasTabla($db, $tabla), true);
}

function obtenerColumnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
    $cols = columnasTabla($db, $tabla);
    foreach ($posibles as $columna) { if (in_array($columna, $cols, true)) { return $columna; } }
    return null;
}

function asegurarTablaAuditoriaDetallada(mysqli $db): void
{
    $db->query("CREATE TABLE IF NOT EXISTS acreditacion_auditoria_detallada (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NULL,
        modulo VARCHAR(120) NOT NULL,
        accion VARCHAR(80) NOT NULL,
        tabla_afectada VARCHAR(120) NULL,
        registro_id INT NULL,
        detalle TEXT NULL,
        datos_anteriores MEDIUMTEXT NULL,
        datos_nuevos MEDIUMTEXT NULL,
        ip_usuario VARCHAR(80) NULL,
        user_agent TEXT NULL,
        restaurado TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_accion (accion),
        INDEX idx_tabla (tabla_afectada, registro_id),
        INDEX idx_usuario (usuario_id),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $alters = [
        ['usuario_id', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN usuario_id INT NULL AFTER id"],
        ['modulo', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN modulo VARCHAR(120) NOT NULL DEFAULT 'Acreditación' AFTER usuario_id"],
        ['accion', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN accion VARCHAR(80) NOT NULL DEFAULT 'evento' AFTER modulo"],
        ['tabla_afectada', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN tabla_afectada VARCHAR(120) NULL AFTER accion"],
        ['registro_id', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN registro_id INT NULL AFTER tabla_afectada"],
        ['detalle', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN detalle TEXT NULL AFTER registro_id"],
        ['datos_anteriores', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN datos_anteriores MEDIUMTEXT NULL AFTER detalle"],
        ['datos_nuevos', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN datos_nuevos MEDIUMTEXT NULL AFTER datos_anteriores"],
        ['ip_usuario', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN ip_usuario VARCHAR(80) NULL AFTER datos_nuevos"],
        ['user_agent', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN user_agent TEXT NULL AFTER ip_usuario"],
        ['restaurado', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN restaurado TINYINT(1) NOT NULL DEFAULT 0 AFTER user_agent"],
        ['created_at', "ALTER TABLE acreditacion_auditoria_detallada ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER restaurado"],
    ];
    foreach ($alters as [$col, $sql]) {
        if (!existeColumna($db, 'acreditacion_auditoria_detallada', $col)) { @$db->query($sql); }
    }

    if (existeTabla($db, 'acreditacion_auditoria') && !existeColumna($db, 'acreditacion_auditoria', 'restaurado')) {
        @$db->query("ALTER TABLE acreditacion_auditoria ADD COLUMN restaurado TINYINT(1) NOT NULL DEFAULT 0");
    }
}

function registrarAuditoriaSistema(mysqli $db, int $usuarioId, string $accion, string $tabla, ?int $registroId, string $detalle, ?array $antes = null, ?array $despues = null): void
{
    if (!existeTabla($db, 'acreditacion_auditoria_detallada')) { return; }
    $sql = "INSERT INTO acreditacion_auditoria_detallada
            (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, datos_anteriores, datos_nuevos, ip_usuario, user_agent, created_at)
            VALUES (?, 'Auditoría', ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    if ($stmt = $db->prepare($sql)) {
        $a = $antes ? json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $d = $despues ? json_encode($despues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $stmt->bind_param('ississsss', $usuarioId, $accion, $tabla, $registroId, $detalle, $a, $d, $ip, $ua);
        $stmt->execute();
        $stmt->close();
    }
}

function formatoFecha(?string $fecha): string
{
    if (empty($fecha)) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y H:i:s', $ts) : '-';
}

function jsonBonito($valor): string
{
    $valor = trim((string)$valor);
    if ($valor === '') { return '-'; }
    $json = json_decode($valor, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return $valor;
}

function truncar($txt, int $n = 180): string
{
    $txt = trim((string)$txt);
    if ($txt === '') { return ''; }
    if (function_exists('mb_strimwidth')) { return mb_strimwidth($txt, 0, $n, '...', 'UTF-8'); }
    return strlen($txt) > $n ? substr($txt, 0, $n - 3) . '...' : $txt;
}

function usuariosSistema(mysqli $db): array
{
    if (!existeTabla($db, 'usuarios')) { return [[], []]; }
    $idCol = obtenerColumnaDisponible($db, 'usuarios', ['id_usuario','id','usuario_id']);
    if (!$idCol) { return [[], []]; }
    $nom = obtenerColumnaDisponible($db, 'usuarios', ['nombre_completo','nombre_cuenta','nombre','nombres','usuario','username','run']);
    $ape = obtenerColumnaDisponible($db, 'usuarios', ['apellido','apellidos','apellido_paterno','apellido_materno']);
    $mail = obtenerColumnaDisponible($db, 'usuarios', ['correo','email','correo_electronico','mail','email_usuario']);
    $exprNombre = $nom ? "COALESCE(`{$nom}`,'')" : "CAST(`{$idCol}` AS CHAR)";
    if ($ape) { $exprNombre = "TRIM(CONCAT_WS(' ', {$exprNombre}, COALESCE(`{$ape}`,'')))"; }
    $exprMail = $mail ? "COALESCE(`{$mail}`,'')" : "''";

    $usuarios = [];
    $map = [];
    $sql = "SELECT `{$idCol}` AS id, {$exprNombre} AS nombre_usuario, {$exprMail} AS correo FROM usuarios ORDER BY nombre_usuario ASC LIMIT 2000";
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $id = (int)$row['id'];
            if ($id <= 0) { continue; }
            $nombre = trim((string)($row['nombre_usuario'] ?? '')) ?: 'Usuario #' . $id;
            $correo = trim((string)($row['correo'] ?? ''));
            $label = $nombre . ($correo !== '' ? ' · ' . $correo : '');
            $usuarios[] = ['id' => $id, 'nombre_usuario' => $label];
            $map[$id] = $label;
        }
    }
    return [$usuarios, $map];
}

function sqlTextoAuditoria(string $expr, ?string $alias = null): string
{
    $out = "CONVERT(({$expr}) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
    if ($alias !== null && $alias !== '') {
        $out .= " AS `{$alias}`";
    }
    return $out;
}

function selectCol(array $cols, string $col, string $alias, string $default = 'NULL', bool $texto = true): string
{
    if (in_array($col, $cols, true)) {
        return $texto ? sqlTextoAuditoria("`{$col}`", $alias) : "`{$col}` AS `{$alias}`";
    }
    if ($default === 'NULL') {
        return "NULL AS `{$alias}`";
    }
    return $texto ? sqlTextoAuditoria($default, $alias) : "{$default} AS `{$alias}`";
}

function selectAuditSource(mysqli $db, string $tabla, string $fuente): ?string
{
    if (!existeTabla($db, $tabla)) { return null; }
    $cols = columnasTabla($db, $tabla);
    if (!in_array('id', $cols, true)) { return null; }

    if ($tabla === 'acreditacion_auditoria_detallada') {
        $fechaCol = in_array('created_at', $cols, true) ? 'created_at' : (in_array('fecha', $cols, true) ? 'fecha' : null);
        $antesCol = in_array('datos_anteriores', $cols, true) ? 'datos_anteriores' : (in_array('valor_anterior', $cols, true) ? 'valor_anterior' : null);
        $nuevoCol = in_array('datos_nuevos', $cols, true) ? 'datos_nuevos' : (in_array('valor_nuevo', $cols, true) ? 'valor_nuevo' : null);
    } else {
        $fechaCol = in_array('fecha', $cols, true) ? 'fecha' : (in_array('created_at', $cols, true) ? 'created_at' : null);
        $antesCol = in_array('valor_anterior', $cols, true) ? 'valor_anterior' : (in_array('datos_anteriores', $cols, true) ? 'datos_anteriores' : null);
        $nuevoCol = in_array('valor_nuevo', $cols, true) ? 'valor_nuevo' : (in_array('datos_nuevos', $cols, true) ? 'datos_nuevos' : null);
    }

    $fecha = $fechaCol ? "`{$fechaCol}` AS fecha" : "NOW() AS fecha";
    $antes = $antesCol ? sqlTextoAuditoria("`{$antesCol}`", 'valor_anterior') : "NULL AS valor_anterior";
    $nuevo = $nuevoCol ? sqlTextoAuditoria("`{$nuevoCol}`", 'valor_nuevo') : "NULL AS valor_nuevo";

    





    return "SELECT
        " . sqlTextoAuditoria("'{$fuente}'", 'fuente') . ",
        " . sqlTextoAuditoria("'{$tabla}'", 'tabla_auditoria') . ",
        CAST(`id` AS SIGNED) AS id,
        " . selectCol($cols, 'usuario_id', 'usuario_id', 'NULL', false) . ",
        " . selectCol($cols, 'modulo', 'modulo', "'Acreditación'", true) . ",
        " . selectCol($cols, 'accion', 'accion', "'evento'", true) . ",
        " . selectCol($cols, 'tabla_afectada', 'tabla_afectada', 'NULL', true) . ",
        " . selectCol($cols, 'registro_id', 'registro_id', 'NULL', false) . ",
        " . selectCol($cols, 'detalle', 'detalle', 'NULL', true) . ",
        {$antes},
        {$nuevo},
        " . selectCol($cols, 'ip_usuario', 'ip_usuario', 'NULL', true) . ",
        " . selectCol($cols, 'user_agent', 'user_agent', 'NULL', true) . ",
        " . selectCol($cols, 'restaurado', 'restaurado', '0', false) . ",
        {$fecha}
        FROM `{$tabla}`";
}

function unionAuditoria(mysqli $db): string
{
    $parts = [];
    $det = selectAuditSource($db, 'acreditacion_auditoria_detallada', 'detallada');
    if ($det) { $parts[] = $det; }
    $old = selectAuditSource($db, 'acreditacion_auditoria', 'legacy');
    if ($old) { $parts[] = $old; }
    if (empty($parts)) {
        return "SELECT
            " . sqlTextoAuditoria("'sin_fuente'", 'fuente') . ",
            " . sqlTextoAuditoria("''", 'tabla_auditoria') . ",
            0 id,
            NULL usuario_id,
            " . sqlTextoAuditoria("''", 'modulo') . ",
            " . sqlTextoAuditoria("''", 'accion') . ",
            " . sqlTextoAuditoria("''", 'tabla_afectada') . ",
            NULL registro_id,
            " . sqlTextoAuditoria("''", 'detalle') . ",
            NULL valor_anterior,
            NULL valor_nuevo,
            NULL ip_usuario,
            NULL user_agent,
            0 restaurado,
            NOW() fecha
            WHERE 1=0";
    }
    return implode("\nUNION ALL\n", $parts);
}

function obtenerEventoAuditoria(mysqli $db, string $fuente, int $id): ?array
{
    $tabla = $fuente === 'legacy' ? 'acreditacion_auditoria' : 'acreditacion_auditoria_detallada';
    if ($id <= 0 || !existeTabla($db, $tabla)) { return null; }
    $sql = "SELECT * FROM `{$tabla}` WHERE id = ? LIMIT 1";
    $stmt = $db->prepare($sql);
    if (!$stmt) { return null; }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$r) { return null; }
    $r['_tabla_auditoria'] = $tabla;
    $r['_fuente'] = $fuente;
    return $r;
}

function obtenerTablaObjetivo(mysqli $dbAcred, mysqli $dbPrincipal, string $tabla): ?array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) { return null; }
    if (existeTabla($dbAcred, $tabla)) { return [$dbAcred, 'acreditacion']; }
    if (existeTabla($dbPrincipal, $tabla)) { return [$dbPrincipal, 'principal']; }
    return null;
}

function obtenerRegistroPorId(mysqli $db, string $tabla, int $id): ?array
{
    if ($id <= 0 || !existeTabla($db, $tabla)) { return null; }
    $cols = columnasTabla($db, $tabla);
    $idCol = in_array('id', $cols, true) ? 'id' : (in_array($tabla . '_id', $cols, true) ? $tabla . '_id' : null);
    if (!$idCol) { return null; }
    $stmt = $db->prepare("SELECT * FROM `{$tabla}` WHERE `{$idCol}` = ? LIMIT 1");
    if (!$stmt) { return null; }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

function actualizarRegistroDinamico(mysqli $db, string $tabla, array $data, int $id): bool
{
    $cols = columnasTabla($db, $tabla);
    $idCol = in_array('id', $cols, true) ? 'id' : null;
    if (!$idCol || $id <= 0) { return false; }

    $skip = ['id','created_at','fecha_creacion','creado_por'];
    $sets = [];
    $vals = [];
    foreach ($data as $col => $val) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string)$col)) { continue; }
        if (in_array($col, $skip, true)) { continue; }
        if (!in_array($col, $cols, true)) { continue; }
        $sets[] = "`{$col}` = ?";
        $vals[] = $val;
    }
    if (empty($sets)) { return false; }

    $sql = "UPDATE `{$tabla}` SET " . implode(', ', $sets) . " WHERE `{$idCol}` = ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) { throw new Exception($db->error); }

    $types = '';
    foreach ($vals as $v) { $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); }
    $types .= 'i';
    $vals[] = $id;
    bindParams($stmt, $types, $vals);
    $ok = $stmt->execute();
    if (!$ok) { $err = $stmt->error; $stmt->close(); throw new Exception($err); }
    $stmt->close();
    return true;
}

function datosAnterioresEvento(array $evento): array
{
    $raw = '';
    if (array_key_exists('datos_anteriores', $evento)) { $raw = (string)($evento['datos_anteriores'] ?? ''); }
    if ($raw === '' && array_key_exists('valor_anterior', $evento)) { $raw = (string)($evento['valor_anterior'] ?? ''); }
    $data = json_decode($raw, true);
    return json_last_error() === JSON_ERROR_NONE && is_array($data) ? $data : [];
}

function restaurarPorBanderas(mysqli $db, string $tabla, int $registroId): array
{
    $cols = columnasTabla($db, $tabla);
    $data = [];

    if (in_array('eliminado', $cols, true)) { $data['eliminado'] = 0; }
    if (in_array('deleted_at', $cols, true)) { $data['deleted_at'] = null; }
    if (in_array('deleted_by', $cols, true)) { $data['deleted_by'] = null; }
    if (in_array('deleted_reason', $cols, true)) { $data['deleted_reason'] = null; }
    if (in_array('activo', $cols, true)) { $data['activo'] = 1; }

    if (in_array('estado', $cols, true)) {
        if ($tabla === 'acreditacion_observacion_asignaciones') { $data['estado'] = 'pendiente'; }
        elseif ($tabla === 'acreditacion_observacion_aplicaciones') { $data['estado'] = 'pendiente'; }
        elseif (strpos($tabla, 'instrumentos') !== false) { $data['estado'] = 'borrador'; }
        else { $data['estado'] = 'vigente'; }
    }

    if (in_array('updated_at', $cols, true)) { $data['updated_at'] = date('Y-m-d H:i:s'); }

    if (empty($data)) { return []; }
    actualizarRegistroDinamico($db, $tabla, $data, $registroId);
    return $data;
}

function marcarEventoRestaurado(mysqli $db, string $tablaAuditoria, int $eventoId): void
{
    if ($eventoId <= 0 || !existeTabla($db, $tablaAuditoria) || !existeColumna($db, $tablaAuditoria, 'restaurado')) { return; }
    $stmt = $db->prepare("UPDATE `{$tablaAuditoria}` SET restaurado = 1 WHERE id = ?");
    if ($stmt) { $stmt->bind_param('i', $eventoId); $stmt->execute(); $stmt->close(); }
}

function restaurarEventoAuditoria(mysqli $dbAcred, mysqli $dbPrincipal, string $fuente, int $eventoId, int $usuarioId): string
{
    $evento = obtenerEventoAuditoria($dbAcred, $fuente, $eventoId);
    if (!$evento) { throw new Exception('No se encontró el evento de auditoría seleccionado.'); }

    $tabla = limpiar($evento['tabla_afectada'] ?? '');
    $registroId = (int)($evento['registro_id'] ?? 0);
    if ($tabla === '' || $registroId <= 0) { throw new Exception('Este evento no tiene tabla o registro asociado para restaurar.'); }

    $target = obtenerTablaObjetivo($dbAcred, $dbPrincipal, $tabla);
    if (!$target) { throw new Exception('No existe la tabla afectada para restaurar: ' . $tabla); }
     
    [$dbObjetivo, $baseNombre] = $target;

    $antes = obtenerRegistroPorId($dbObjetivo, $tabla, $registroId);
    $datosAnteriores = datosAnterioresEvento($evento);
    $aplicado = false;
    $modo = '';

    if (!empty($datosAnteriores)) {
        $aplicado = actualizarRegistroDinamico($dbObjetivo, $tabla, $datosAnteriores, $registroId);
        if ($aplicado) { $modo = 'valores anteriores del evento'; }
    }

    if (!$aplicado) {
        $banderas = restaurarPorBanderas($dbObjetivo, $tabla, $registroId);
        if (!empty($banderas)) {
            $aplicado = true;
            $modo = 'restauración lógica por estado/eliminado';
        }
    }

    if (!$aplicado) { throw new Exception('No fue posible restaurar. El evento no tiene datos anteriores ni columnas de eliminación lógica reconocibles.'); }

    $despues = obtenerRegistroPorId($dbObjetivo, $tabla, $registroId);
    marcarEventoRestaurado($dbAcred, $evento['_tabla_auditoria'], $eventoId);
    registrarAuditoriaSistema($dbAcred, $usuarioId, 'restaurar_desde_auditoria', $tabla, $registroId, 'Restauración aplicada desde auditoría usando ' . $modo . '. Base objetivo: ' . $baseNombre . '.', $antes, $despues);

    return 'Registro restaurado correctamente usando ' . $modo . '.';
}

function badgeModulo(string $modulo): string
{
    $icon = 'bi-shield-check';
    if (stripos($modulo, 'Evidencia') !== false) { $icon = 'bi-folder2-open'; }
    elseif (stripos($modulo, 'Planes') !== false) { $icon = 'bi-clipboard2-pulse'; }
    elseif (stripos($modulo, 'Aplicabilidad') !== false) { $icon = 'bi-building-check'; }
    elseif (stripos($modulo, 'Evaluación') !== false || stripos($modulo, 'Pauta') !== false) { $icon = 'bi-ui-checks-grid'; }
    elseif (stripos($modulo, 'Auditor') !== false) { $icon = 'bi-shield-lock'; }
    return '<span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><i class="bi ' . $icon . ' me-1"></i>' . h($modulo ?: 'Sin módulo') . '</span>';
}

function badgeAccion(string $accion): string
{
    $clase = 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle';
    $icon = 'bi-dot';
    if (stripos($accion, 'crear') !== false || stripos($accion, 'subir') !== false || stripos($accion, 'restaurar') !== false) { $clase = 'bg-success-subtle text-success-emphasis border border-success-subtle'; $icon='bi-plus-circle'; }
    elseif (stripos($accion, 'eliminar') !== false || stripos($accion, 'anular') !== false || stripos($accion, 'cancelar') !== false || stripos($accion, 'rechazar') !== false) { $clase = 'bg-danger-subtle text-danger-emphasis border border-danger-subtle'; $icon='bi-trash3'; }
    elseif (stripos($accion, 'actualizar') !== false || stripos($accion, 'cambiar') !== false || stripos($accion, 'editar') !== false || stripos($accion, 'guardar') !== false) { $clase = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'; $icon='bi-pencil-square'; }
    elseif (stripos($accion, 'aprobar') !== false || stripos($accion, 'cerrar') !== false || stripos($accion, 'finalizar') !== false) { $clase = 'bg-info-subtle text-info-emphasis border border-info-subtle'; $icon='bi-check2-circle'; }
    return '<span class="badge rounded-pill ' . $clase . '"><i class="bi ' . $icon . ' me-1"></i>' . h($accion ?: 'evento') . '</span>';
}

function puedeMostrarRestaurar(array $r): bool
{
    if (empty($r['tabla_afectada']) || empty($r['registro_id']) || !empty($r['restaurado'])) { return false; }
    $accion = strtolower((string)($r['accion'] ?? ''));
    $detalle = strtolower((string)($r['detalle'] ?? ''));
    return str_contains($accion, 'eliminar') || str_contains($accion, 'anular') || str_contains($accion, 'papelera') || str_contains($detalle, 'elimin') || str_contains($detalle, 'anulad') || str_contains($detalle, 'papelera');
}

asegurarTablaAuditoriaDetallada($dbAcreditacion);

$mensaje_error = '';
$mensaje_exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validarCsrf()) { throw new Exception('Token de seguridad inválido. Recarga la página.'); }
        $accionPost = limpiar($_POST['accion'] ?? '');
        if ($accionPost === 'restaurar_evento') {
            if (!$puedeRestaurar) { throw new Exception('No tienes permiso para restaurar registros desde auditoría.'); }
            $fuente = limpiar($_POST['fuente'] ?? 'detallada');
            if (!in_array($fuente, ['detallada','legacy'], true)) { $fuente = 'detallada'; }
            $eventoId = (int)($_POST['evento_id'] ?? 0);
            $mensaje_exito = restaurarEventoAuditoria($dbAcreditacion, $dbPrincipal, $fuente, $eventoId, usuarioActualId());
        }
    } catch (Exception $e) {
        $mensaje_error = $e->getMessage();
    }
}

if (isset($_GET['ok']) && $_GET['ok'] === 'restaurado' && $mensaje_exito === '') { $mensaje_exito = 'Registro restaurado correctamente.'; }

[$usuarios, $mapUsuarios] = usuariosSistema($dbPrincipal);

$filtro_modulo  = limpiar($_GET['modulo'] ?? '');
$filtro_accion  = limpiar($_GET['accion'] ?? '');
$filtro_tabla   = limpiar($_GET['tabla'] ?? '');
$filtro_fuente  = limpiar($_GET['fuente'] ?? '');
$filtro_usuario = is_numeric($_GET['usuario_id'] ?? null) ? (int)$_GET['usuario_id'] : 0;
$filtro_desde   = limpiar($_GET['desde'] ?? '');
$filtro_hasta   = limpiar($_GET['hasta'] ?? '');
$filtro_buscar  = limpiar($_GET['buscar'] ?? '');
$filtro_restaurables = isset($_GET['restaurables']);
$limite = (int)($_GET['limite'] ?? 500);
if (!in_array($limite, [100,300,500,1000,3000,999999], true)) { $limite = 500; }

$union = unionAuditoria($dbAcreditacion);
$where = ['1=1'];
$types = '';
$params = [];

if ($filtro_modulo !== '') { $where[] = 'aud.modulo = ?'; $types .= 's'; $params[] = $filtro_modulo; }
if ($filtro_accion !== '') { $where[] = 'aud.accion = ?'; $types .= 's'; $params[] = $filtro_accion; }
if ($filtro_tabla !== '') { $where[] = 'aud.tabla_afectada = ?'; $types .= 's'; $params[] = $filtro_tabla; }
if (in_array($filtro_fuente, ['detallada','legacy'], true)) { $where[] = 'aud.fuente = ?'; $types .= 's'; $params[] = $filtro_fuente; }
if ($filtro_usuario > 0) { $where[] = 'aud.usuario_id = ?'; $types .= 'i'; $params[] = $filtro_usuario; }
if ($filtro_desde !== '') { $where[] = 'aud.fecha >= ?'; $types .= 's'; $params[] = $filtro_desde . ' 00:00:00'; }
if ($filtro_hasta !== '') { $where[] = 'aud.fecha <= ?'; $types .= 's'; $params[] = $filtro_hasta . ' 23:59:59'; }
if ($filtro_buscar !== '') {
    $where[] = '(aud.detalle LIKE ? OR aud.tabla_afectada LIKE ? OR aud.accion LIKE ? OR aud.modulo LIKE ? OR aud.ip_usuario LIKE ? OR aud.valor_anterior LIKE ? OR aud.valor_nuevo LIKE ?)';
    $types .= 'sssssss';
    $like = '%' . $filtro_buscar . '%';
    for ($i=0; $i<7; $i++) { $params[] = $like; }
}
if ($filtro_restaurables) {
    $where[] = "aud.registro_id IS NOT NULL AND aud.registro_id > 0 AND COALESCE(aud.restaurado,0)=0 AND (LOWER(aud.accion) LIKE '%eliminar%' OR LOWER(aud.accion) LIKE '%anular%' OR LOWER(aud.detalle) LIKE '%elimin%' OR LOWER(aud.detalle) LIKE '%anulad%' OR LOWER(aud.detalle) LIKE '%papelera%')";
}

$sqlWhere = implode(' AND ', $where);
$total_registros = 0;
$registros = [];
$modulos = [];
$acciones = [];
$tablas = [];
$kpi = ['total'=>0,'eliminaciones'=>0,'ediciones'=>0,'creaciones'=>0,'restaurados'=>0];

$sqlCount = "SELECT COUNT(*) total FROM ({$union}) aud WHERE {$sqlWhere}";
if ($stmt = $dbAcreditacion->prepare($sqlCount)) {
    bindParams($stmt, $types, $params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $total_registros = (int)($row['total'] ?? 0);
}

$sqlKpi = "SELECT
    COUNT(*) total,
    SUM(CASE WHEN LOWER(accion) LIKE '%eliminar%' OR LOWER(accion) LIKE '%anular%' THEN 1 ELSE 0 END) eliminaciones,
    SUM(CASE WHEN LOWER(accion) LIKE '%editar%' OR LOWER(accion) LIKE '%actualizar%' OR LOWER(accion) LIKE '%guardar%' THEN 1 ELSE 0 END) ediciones,
    SUM(CASE WHEN LOWER(accion) LIKE '%crear%' OR LOWER(accion) LIKE '%subir%' THEN 1 ELSE 0 END) creaciones,
    SUM(CASE WHEN COALESCE(restaurado,0)=1 OR LOWER(accion) LIKE '%restaurar%' THEN 1 ELSE 0 END) restaurados
    FROM ({$union}) aud WHERE {$sqlWhere}";
if ($stmt = $dbAcreditacion->prepare($sqlKpi)) {
    bindParams($stmt, $types, $params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    foreach ($kpi as $key => $v) { $kpi[$key] = (int)($row[$key] ?? 0); }
}

$sqlList = "SELECT * FROM ({$union}) aud WHERE {$sqlWhere} ORDER BY aud.fecha DESC, aud.id DESC" . ($limite === 999999 ? '' : " LIMIT {$limite}");
if ($stmt = $dbAcreditacion->prepare($sqlList)) {
    bindParams($stmt, $types, $params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $registros[] = $row; }
    $stmt->close();
} else {
    $mensaje_error = 'Error al cargar auditoría: ' . $dbAcreditacion->error;
}

foreach (['modulo' => &$modulos, 'accion' => &$acciones, 'tabla_afectada' => &$tablas] as $campo => &$destino) {
    $sqlDistinct = "SELECT DISTINCT aud.`{$campo}` valor FROM ({$union}) aud WHERE aud.`{$campo}` IS NOT NULL AND aud.`{$campo}` <> '' ORDER BY aud.`{$campo}` ASC LIMIT 500";
    if ($res = $dbAcreditacion->query($sqlDistinct)) {
        while ($row = $res->fetch_assoc()) { $destino[] = $row['valor']; }
    }
}
unset($destino);

$queryActual = $_GET;
$queryActual['export'] = 'csv';
$urlExport = 'AcreditacionAuditoria.php?' . http_build_query($queryActual);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="auditoria_acreditacion_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['fuente','id','fecha','usuario','modulo','accion','tabla','registro_id','detalle','ip','restaurado'], ';');
    foreach ($registros as $r) {
        $uid = (int)($r['usuario_id'] ?? 0);
        fputcsv($out, [
            $r['fuente'] ?? '',
            $r['id'] ?? '',
            formatoFecha($r['fecha'] ?? null),
            $uid > 0 ? ($mapUsuarios[$uid] ?? ('Usuario #' . $uid)) : 'Sistema',
            $r['modulo'] ?? '',
            $r['accion'] ?? '',
            $r['tabla_afectada'] ?? '',
            $r['registro_id'] ?? '',
            $r['detalle'] ?? '',
            $r['ip_usuario'] ?? '',
            !empty($r['restaurado']) ? 'Sí' : 'No'
        ], ';');
    }
    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Acreditación - Auditoría completa</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
<style>
:root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--yellow:#ffc107;--shadow:0 12px 30px rgba(15,23,42,.07);--radius:18px}
body{background:var(--bg);color:var(--navy)}.page-shell{padding:1rem 1.1rem 2rem}.card-pro{border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow);background:var(--card)}.hero{border-top:4px solid var(--yellow)}.section-label{font-size:.72rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}.form-label{font-size:.78rem;font-weight:900;color:#26364f}.btn-round{border-radius:12px}.kpi-val{font-size:1.55rem;font-weight:950;line-height:1}.chip-soft{display:inline-flex;align-items:center;gap:.28rem;padding:.25rem .58rem;border-radius:999px;background:#f1f5f9;color:#475569;font-size:.78rem;font-weight:800;border:1px solid #e2e8f0}.audit-row{border:1px solid #e6ebf2;border-radius:18px;padding:1rem;background:#fff}.audit-row:hover{box-shadow:0 12px 26px rgba(15,23,42,.08)}.detail-box{background:#f8fafc;border:1px dashed #cbd5e1;border-radius:14px;padding:.75rem;font-size:.86rem;white-space:pre-wrap}.mono{font-family:Consolas,Monaco,monospace}.scroll-json{max-height:280px;overflow:auto}.actions-col{min-width:160px}.table-mini th{font-size:.68rem;text-transform:uppercase;color:#64748b}.source-dot{width:10px;height:10px;border-radius:999px;display:inline-block}.dot-det{background:#0d6efd}.dot-leg{background:#64748b}.sticky-filter{position:sticky;top:0;z-index:2}.restore-info{border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;border-radius:14px;padding:.7rem .9rem;font-size:.86rem;font-weight:700}@media(max-width:992px){.page-shell{padding:.65rem}.actions-col{min-width:auto}.audit-row{padding:.85rem}}
</style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between gap-3 align-items-xl-center">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Auditoría</div>
                    <h1 class="h4 fw-bold mb-1"><i class="bi bi-shield-lock text-warning me-2"></i>Auditoría completa y restauración</h1>
                    <p class="small text-muted mb-0">Consulta todos los eventos registrados, revisa cambios anteriores/nuevos y restaura registros eliminados o anulados.</p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= h($urlExport) ?>" class="btn btn-success btn-round"><i class="bi bi-file-earmark-excel me-1"></i>Exportar CSV</a>
                    <a href="AcreditacionDashboard.php" class="btn btn-outline-primary btn-round"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
                    <a href="AcreditacionAuditoria.php" class="btn btn-outline-secondary btn-round"><i class="bi bi-arrow-clockwise me-1"></i>Actualizar</a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito !== ''): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if ($mensaje_error !== ''): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Eventos</div><div class="kpi-val"><?= (int)$kpi['total'] ?></div><div class="small text-muted">según filtro</div></div></div></div>
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Creaciones</div><div class="kpi-val text-success"><?= (int)$kpi['creaciones'] ?></div><div class="small text-muted">crear/subir</div></div></div></div>
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Ediciones</div><div class="kpi-val text-warning"><?= (int)$kpi['ediciones'] ?></div><div class="small text-muted">editar/guardar</div></div></div></div>
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Eliminaciones</div><div class="kpi-val text-danger"><?= (int)$kpi['eliminaciones'] ?></div><div class="small text-muted">eliminar/anular</div></div></div></div>
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Restaurados</div><div class="kpi-val text-primary"><?= (int)$kpi['restaurados'] ?></div><div class="small text-muted">eventos recuperados</div></div></div></div>
        <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Mostrando</div><div class="kpi-val"><?= count($registros) ?></div><div class="small text-muted">de <?= (int)$total_registros ?></div></div></div></div>
    </div>

    <div class="card card-pro mb-3">
        <div class="card-body p-3 p-lg-4">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-lg-3"><label class="form-label">Módulo</label><select name="modulo" class="form-select rounded-3"><option value="">Todos</option><?php foreach ($modulos as $m): ?><option value="<?= h($m) ?>" <?= $filtro_modulo===$m?'selected':'' ?>><?= h($m) ?></option><?php endforeach; ?></select></div>
                <div class="col-lg-3"><label class="form-label">Acción</label><select name="accion" class="form-select rounded-3"><option value="">Todas</option><?php foreach ($acciones as $a): ?><option value="<?= h($a) ?>" <?= $filtro_accion===$a?'selected':'' ?>><?= h($a) ?></option><?php endforeach; ?></select></div>
                <div class="col-lg-3"><label class="form-label">Tabla afectada</label><select name="tabla" class="form-select rounded-3"><option value="">Todas</option><?php foreach ($tablas as $t): ?><option value="<?= h($t) ?>" <?= $filtro_tabla===$t?'selected':'' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
                <div class="col-lg-3"><label class="form-label">Usuario</label><select name="usuario_id" class="form-select rounded-3"><option value="0">Todos</option><?php foreach ($usuarios as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $filtro_usuario===(int)$u['id']?'selected':'' ?>><?= h($u['nombre_usuario']) ?></option><?php endforeach; ?></select></div>
                <div class="col-lg-3"><label class="form-label">Desde</label><input type="date" name="desde" class="form-control rounded-3" value="<?= h($filtro_desde) ?>"></div>
                <div class="col-lg-3"><label class="form-label">Hasta</label><input type="date" name="hasta" class="form-control rounded-3" value="<?= h($filtro_hasta) ?>"></div>
                <div class="col-lg-3"><label class="form-label">Fuente</label><select name="fuente" class="form-select rounded-3"><option value="">Todas</option><option value="detallada" <?= $filtro_fuente==='detallada'?'selected':'' ?>>Auditoría detallada</option><option value="legacy" <?= $filtro_fuente==='legacy'?'selected':'' ?>>Auditoría antigua</option></select></div>
                <div class="col-lg-3"><label class="form-label">Cantidad</label><select name="limite" class="form-select rounded-3"><option value="100" <?= $limite===100?'selected':'' ?>>100</option><option value="300" <?= $limite===300?'selected':'' ?>>300</option><option value="500" <?= $limite===500?'selected':'' ?>>500</option><option value="1000" <?= $limite===1000?'selected':'' ?>>1.000</option><option value="3000" <?= $limite===3000?'selected':'' ?>>3.000</option><option value="999999" <?= $limite===999999?'selected':'' ?>>Todo</option></select></div>
                <div class="col-lg-6"><label class="form-label">Buscar</label><input type="text" name="buscar" class="form-control rounded-3" value="<?= h($filtro_buscar) ?>" placeholder="Texto, IP, tabla, detalle, JSON..."></div>
                <div class="col-lg-3"><div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" name="restaurables" value="1" id="restaurables" <?= $filtro_restaurables?'checked':'' ?>><label class="form-check-label fw-bold" for="restaurables">Solo restaurables</label></div></div>
                <div class="col-lg-3 d-flex gap-2"><button class="btn btn-primary btn-round flex-fill"><i class="bi bi-funnel me-1"></i>Filtrar</button><a href="AcreditacionAuditoria.php" class="btn btn-outline-secondary btn-round">Limpiar</a></div>
            </form>
        </div>
    </div>

    <div class="card card-pro">
        <div class="card-header bg-white border-0 pt-4 px-4">
            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <div><h2 class="h5 fw-bold mb-1">Eventos registrados</h2><div class="small text-muted">Mostrando <?= count($registros) ?> de <?= (int)$total_registros ?> evento(s).</div></div>
                <div class="restore-info"><i class="bi bi-shield-check me-1"></i>Restaurar no borra auditoría: recupera el registro y marca el evento como restaurado.</div>
            </div>
        </div>
        <div class="card-body p-4">
            <?php if (empty($registros)): ?>
                <div class="text-center text-muted py-5"><i class="bi bi-journal-x fs-1 d-block mb-3"></i>No hay eventos de auditoría con los filtros seleccionados.</div>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($registros as $r): ?>
                        <?php
                            $uid = (int)($r['usuario_id'] ?? 0);
                            $usuarioNombre = $uid > 0 ? ($mapUsuarios[$uid] ?? ('Usuario #' . $uid)) : 'Sistema';
                            $collapseId = 'audit_' . h((string)$r['fuente']) . '_' . (int)$r['id'];
                            $restaurable = $puedeRestaurar && puedeMostrarRestaurar($r);
                            $fuenteLabel = ($r['fuente'] ?? '') === 'legacy' ? 'antigua' : 'detallada';
                        ?>
                        <div class="audit-row">
                            <div class="d-flex flex-column flex-xl-row justify-content-between gap-3">
                                <div class="flex-grow-1">
                                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                                        <?= badgeModulo((string)($r['modulo'] ?? '')) ?>
                                        <?= badgeAccion((string)($r['accion'] ?? '')) ?>
                                        <span class="chip-soft"><span class="source-dot <?= ($r['fuente'] ?? '')==='legacy'?'dot-leg':'dot-det' ?>"></span><?= h($fuenteLabel) ?></span>
                                        <span class="chip-soft"><i class="bi bi-person"></i><?= h($usuarioNombre) ?></span>
                                        <span class="chip-soft"><i class="bi bi-clock"></i><?= h(formatoFecha($r['fecha'] ?? null)) ?></span>
                                        <?php if (!empty($r['ip_usuario'])): ?><span class="chip-soft"><i class="bi bi-router"></i><?= h($r['ip_usuario']) ?></span><?php endif; ?>
                                        <?php if (!empty($r['restaurado'])): ?><span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurado</span><?php endif; ?>
                                    </div>
                                    <div class="fw-bold mb-1">
                                        <?= h($r['tabla_afectada'] ?: 'Sin tabla') ?>
                                        <?php if (!empty($r['registro_id'])): ?><span class="text-muted fw-normal">#<?= (int)$r['registro_id'] ?></span><?php endif; ?>
                                    </div>
                                    <?php if (!empty($r['detalle'])): ?><div class="detail-box"><?= h(truncar($r['detalle'], 480)) ?></div><?php else: ?><div class="small text-muted">Sin detalle registrado.</div><?php endif; ?>
                                </div>
                                <div class="actions-col d-flex flex-xl-column gap-2 align-items-stretch">
                                    <button class="btn btn-sm btn-outline-primary btn-round" type="button" data-bs-toggle="collapse" data-bs-target="#<?= h($collapseId) ?>"><i class="bi bi-search me-1"></i>Detalle</button>
                                    <?php if ($restaurable): ?>
                                    <form method="POST" class="form-restaurar-evento">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="accion" value="restaurar_evento">
                                        <input type="hidden" name="fuente" value="<?= h($r['fuente']) ?>">
                                        <input type="hidden" name="evento_id" value="<?= (int)$r['id'] ?>">
                                        <button class="btn btn-sm btn-success btn-round w-100"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurar</button>
                                    </form>
                                    <?php elseif (!$puedeRestaurar && puedeMostrarRestaurar($r)): ?>
                                        <span class="small text-muted">Sin permiso para restaurar</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="collapse mt-3" id="<?= h($collapseId) ?>">
                                <div class="row g-3">
                                    <div class="col-lg-6"><div class="section-label mb-1">Valor anterior / respaldo para restaurar</div><div class="detail-box mono scroll-json"><?= h(jsonBonito($r['valor_anterior'] ?? '')) ?></div></div>
                                    <div class="col-lg-6"><div class="section-label mb-1">Valor nuevo</div><div class="detail-box mono scroll-json"><?= h(jsonBonito($r['valor_nuevo'] ?? '')) ?></div></div>
                                    <div class="col-lg-4"><div class="section-label mb-1">Tabla auditoría</div><div class="detail-box small mono"><?= h($r['tabla_auditoria'] ?? '-') ?></div></div>
                                    <div class="col-lg-4"><div class="section-label mb-1">ID evento</div><div class="detail-box small mono"><?= h(($r['fuente'] ?? '-') . ' #' . ($r['id'] ?? '-')) ?></div></div>
                                    <div class="col-lg-4"><div class="section-label mb-1">Registro afectado</div><div class="detail-box small mono"><?= h(($r['tabla_afectada'] ?: '-') . ' #' . ($r['registro_id'] ?: '-')) ?></div></div>
                                    <div class="col-12"><div class="section-label mb-1">User Agent</div><div class="detail-box small"><?= h($r['user_agent'] ?? '-') ?></div></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
document.querySelectorAll('.form-restaurar-evento').forEach(form => {
    form.addEventListener('submit', e => {
        e.preventDefault();
        Swal.fire({
            title: '¿Restaurar este registro?',
            html: 'Se intentará recuperar el registro afectado usando los datos anteriores de auditoría o las banderas de eliminación lógica.<br><br><strong>La auditoría se conservará.</strong>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, restaurar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#198754'
        }).then(r => { if (r.isConfirmed) form.submit(); });
    });
});
</script>
</body>
</html>
