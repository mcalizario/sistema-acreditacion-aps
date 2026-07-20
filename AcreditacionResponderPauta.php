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
    if ($res) { while ($row = $res->fetch_assoc()) { $cols[] = $row['Field']; } }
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
function fechaCorta(?string $fecha): string
{
    if (!$fecha) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y', $ts) : '-';
}
function textoRespuesta(string $tipo, string $respuesta): string
{
    if ($respuesta === 'no_aplica') { return 'No aplica'; }
    if ($tipo === 'si_no') {
        return $respuesta === 'cumple' ? 'Sí' : ($respuesta === 'no_cumple' ? 'No' : 'Pendiente');
    }
    return $respuesta === 'cumple' ? 'Cumple' : ($respuesta === 'no_cumple' ? 'No cumple' : 'Pendiente');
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
function nombreUsuarioActual(mysqli $db, int $usuarioId): string
{
    if (!existeTabla($db, 'usuarios') || $usuarioId <= 0) { return 'Usuario ID '.$usuarioId; }
    $idCol = columnaDisponible($db, 'usuarios', ['id_usuario','id','usuario_id']);
    if ($idCol === null) { return 'Usuario ID '.$usuarioId; }
    $nombreCol = columnaDisponible($db, 'usuarios', ['nombre_completo','nombre','nombres','usuario','username']);
    $apellidoCol = columnaDisponible($db, 'usuarios', ['apellido','apellidos']);
    $correoCol = columnaDisponible($db, 'usuarios', ['correo','email','correo_electronico']);

    $partes = [];
    if ($nombreCol) { $partes[] = "COALESCE(NULLIF(`{$nombreCol}`,''),'')"; }
    if ($apellidoCol) { $partes[] = "COALESCE(NULLIF(`{$apellidoCol}`,''),'')"; }
    $expr = !empty($partes) ? "TRIM(CONCAT_WS(' ', ".implode(',', $partes)."))" : "CAST(`{$idCol}` AS CHAR)";
    if ($correoCol) { $expr = "TRIM(CONCAT_WS(' · ', NULLIF({$expr},''), NULLIF(`{$correoCol}`,'')))"; }
    $sql = "SELECT {$expr} AS nombre FROM usuarios WHERE `{$idCol}` = ? LIMIT 1";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $nombre = trim((string)($row['nombre'] ?? ''));
        if ($nombre !== '') { return $nombre; }
    }
    return 'Usuario ID '.$usuarioId;
}




function asegurarTablasResponderPauta(mysqli $db): array
{
    $errores = [];

    $queries = [];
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
        ['acreditacion_observacion_aplicaciones', 'asignacion_id', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN asignacion_id INT NULL AFTER id"],
        ['acreditacion_observacion_aplicaciones', 'rut_paciente', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN rut_paciente VARCHAR(15) NULL AFTER fecha_observacion"],
        ['acreditacion_observacion_aplicaciones', 'nombre_paciente', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN nombre_paciente VARCHAR(180) NULL AFTER rut_paciente"],
        ['acreditacion_observacion_aplicaciones', 'rut_funcionario_observado', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN rut_funcionario_observado VARCHAR(15) NULL AFTER nombre_paciente"],
        ['acreditacion_observacion_aplicaciones', 'funcionario_observado', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN funcionario_observado VARCHAR(180) NULL AFTER rut_funcionario_observado"],
        ['acreditacion_observacion_aplicaciones', 'aplicado_por', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN aplicado_por INT NULL AFTER funcionario_observado"],
        ['acreditacion_observacion_aplicaciones', 'fecha_inicio', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN fecha_inicio DATETIME NULL AFTER aplicado_por"],
        ['acreditacion_observacion_aplicaciones', 'fecha_cierre', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN fecha_cierre DATETIME NULL AFTER fecha_inicio"],
        ['acreditacion_observacion_aplicaciones', 'porcentaje_cumplimiento', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN porcentaje_cumplimiento DECIMAL(7,2) NULL AFTER fecha_cierre"],
        ['acreditacion_observacion_aplicaciones', 'puntaje_obtenido', "ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN puntaje_obtenido DECIMAL(7,2) NULL AFTER porcentaje_cumplimiento"],
        ['acreditacion_observacion_respuestas', 'valor_numerico', "ALTER TABLE acreditacion_observacion_respuestas ADD COLUMN valor_numerico DECIMAL(10,2) NULL AFTER respuesta"],
        ['acreditacion_observacion_respuestas', 'updated_at', "ALTER TABLE acreditacion_observacion_respuestas ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at"],
        ['acreditacion_observacion_asignaciones', 'observacion_resultado', "ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN observacion_resultado TEXT NULL AFTER requiere_respuesta_personal"],
    ];
    foreach ($alters as [$tabla, $col, $sql]) {
        if (existeTabla($db, $tabla) && !existeColumna($db, $tabla, $col)) {
            if (!$db->query($sql)) { $errores[] = $db->error; }
        }
    }
    return $errores;
}

function obtenerAsignacion(mysqli $db, int $asignacionId, int $usuarioId): ?array
{
    if ($asignacionId <= 0) { return null; }
    $sql = "SELECT a.*,
                   i.codigo, i.nombre, i.descripcion, i.tipo_instrumento, i.modalidad_pauta,
                   i.tiempo_estimado_minutos, i.puntaje_aprobacion, i.requiere_firma
            FROM acreditacion_observacion_asignaciones a
            INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
            WHERE a.id = ?
              AND a.asignado_a_usuario_id = ?
              AND a.estado <> 'anulada'
            LIMIT 1";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('ii', $asignacionId, $usuarioId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
    return null;
}

function obtenerItems(mysqli $db, int $instrumentoId): array
{
    $items = [];
    $sql = "SELECT *
            FROM acreditacion_observacion_items
            WHERE instrumento_id = ? AND activo = 1
            ORDER BY orden ASC, id ASC";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $instrumentoId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $items[] = $r; }
        $stmt->close();
    }
    return $items;
}

function obtenerAplicacion(mysqli $db, int $asignacionId): ?array
{
    $sql = "SELECT * FROM acreditacion_observacion_aplicaciones WHERE asignacion_id = ? ORDER BY id DESC LIMIT 1";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $asignacionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
    return null;
}

function obtenerRespuestas(mysqli $db, int $aplicacionId): array
{
    $map = [];
    if ($aplicacionId <= 0) { return $map; }
    $sql = "SELECT * FROM acreditacion_observacion_respuestas WHERE aplicacion_id = ?";
    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('i', $aplicacionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $map[(int)$r['item_id']] = $r; }
        $stmt->close();
    }
    return $map;
}

function crearOActualizarAplicacion(mysqli $db, array $asignacion, int $usuarioId, string $nombreUsuario): int
{
    $app = obtenerAplicacion($db, (int)$asignacion['id']);
    if ($app) {
        $appId = (int)$app['id'];
        if ($stmt = $db->prepare("UPDATE acreditacion_observacion_aplicaciones SET estado = IF(estado='finalizada','finalizada','en_proceso'), fecha_inicio = COALESCE(fecha_inicio, NOW()) WHERE id = ?")) {
            $stmt->bind_param('i', $appId);
            $stmt->execute();
            $stmt->close();
        }
        return $appId;
    }

    $asignacionId = (int)$asignacion['id'];
    $instrumentoId = (int)$asignacion['instrumento_id'];
    $establecimientoId = (int)($asignacion['establecimiento_id'] ?? 0);
    $unidad = (string)($asignacion['unidad_evaluada'] ?? '');
    $fecha = date('Y-m-d');
    $estado = 'en_proceso';

    $sql = "INSERT INTO acreditacion_observacion_aplicaciones
            (asignacion_id, instrumento_id, establecimiento_id, unidad_evaluada, fecha_observacion,
             funcionario_observado, aplicado_por, fecha_inicio, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
    $stmt = $db->prepare($sql);
    if (!$stmt) { throw new Exception($db->error); }
    bindParams($stmt, 'iiisssis', [$asignacionId, $instrumentoId, $establecimientoId, $unidad, $fecha, $nombreUsuario, $usuarioId, $estado]);
    if (!$stmt->execute()) {
        $msg = $stmt->error;
        $stmt->close();
        throw new Exception($msg);
    }
    $appId = (int)$stmt->insert_id;
    $stmt->close();

    if ($stmtA = $db->prepare("UPDATE acreditacion_observacion_asignaciones SET estado = 'en_proceso', updated_at = NOW() WHERE id = ? AND estado = 'pendiente'")) {
        $stmtA->bind_param('i', $asignacionId);
        $stmtA->execute();
        $stmtA->close();
    }

    return $appId;
}

function guardarRespuestas(mysqli $db, array $asignacion, array $items, int $usuarioId, string $nombreUsuario): array
{
    $cerrar = isset($_POST['cerrar_pauta']) ? 1 : 0;
    $declaracion = limpiar($_POST['declaracion_respuesta'] ?? '');

    $appId = crearOActualizarAplicacion($db, $asignacion, $usuarioId, $nombreUsuario);

    $cumple = 0;
    $noCumple = 0;
    $noAplica = 0;
    $pendiente = 0;

    $respuestasPost = $_POST['respuesta'] ?? [];
    $observacionesPost = $_POST['observacion_item'] ?? [];
    $valoresPost = $_POST['valor_numerico'] ?? [];

    $db->begin_transaction();
    try {
        foreach ($items as $item) {
            $itemId = (int)$item['id'];
            $tipo = (string)($item['tipo_respuesta'] ?? 'cumple_no_cumple');

            $respuesta = limpiar($respuestasPost[$itemId] ?? 'pendiente');
            if (!in_array($respuesta, ['pendiente','cumple','no_cumple','no_aplica'], true)) { $respuesta = 'pendiente'; }

            $valorNumerico = decimalValor($valoresPost[$itemId] ?? null, null);
            $observacion = limpiar($observacionesPost[$itemId] ?? '');

            if ($tipo === 'valor_numerico' && $valorNumerico !== null && $respuesta === 'pendiente') {
                $respuesta = 'cumple';
            }

            if ($respuesta === 'cumple') { $cumple++; }
            elseif ($respuesta === 'no_cumple') { $noCumple++; }
            elseif ($respuesta === 'no_aplica') { $noAplica++; }
            else { $pendiente++; }

            $existenteId = 0;
            if ($stmtE = $db->prepare("SELECT id FROM acreditacion_observacion_respuestas WHERE aplicacion_id = ? AND item_id = ? LIMIT 1")) {
                $stmtE->bind_param('ii', $appId, $itemId);
                $stmtE->execute();
                $rowE = $stmtE->get_result()->fetch_assoc();
                $existenteId = (int)($rowE['id'] ?? 0);
                $stmtE->close();
            }

            if ($existenteId > 0) {
                $sql = "UPDATE acreditacion_observacion_respuestas
                        SET respuesta = ?, valor_numerico = ?, observacion = ?, updated_at = NOW()
                        WHERE id = ?";
                $stmt = $db->prepare($sql);
                if (!$stmt) { throw new Exception($db->error); }
                bindParams($stmt, 'sdsi', [$respuesta, $valorNumerico, $observacion, $existenteId]);
                if (!$stmt->execute()) { throw new Exception($stmt->error); }
                $stmt->close();
            } else {
                $sql = "INSERT INTO acreditacion_observacion_respuestas
                        (aplicacion_id, item_id, respuesta, valor_numerico, observacion, created_at)
                        VALUES (?, ?, ?, ?, ?, NOW())";
                $stmt = $db->prepare($sql);
                if (!$stmt) { throw new Exception($db->error); }
                bindParams($stmt, 'iisds', [$appId, $itemId, $respuesta, $valorNumerico, $observacion]);
                if (!$stmt->execute()) { throw new Exception($stmt->error); }
                $stmt->close();
            }
        }

        $evaluables = $cumple + $noCumple;
        $porcentaje = $evaluables > 0 ? round(($cumple / $evaluables) * 100, 2) : 0.0;
        $estadoApp = $cerrar ? 'finalizada' : 'en_proceso';
        $estadoAsig = $cerrar ? 'finalizada' : 'en_proceso';
        $fechaCierreSql = $cerrar ? 'NOW()' : 'fecha_cierre';

        $sqlApp = "UPDATE acreditacion_observacion_aplicaciones
                   SET porcentaje_cumplimiento = ?, puntaje_obtenido = ?,
                       estado = ?, fecha_cierre = {$fechaCierreSql}
                   WHERE id = ?";
        $stmtApp = $db->prepare($sqlApp);
        if (!$stmtApp) { throw new Exception($db->error); }
        bindParams($stmtApp, 'ddsi', [$porcentaje, $porcentaje, $estadoApp, $appId]);
        if (!$stmtApp->execute()) { throw new Exception($stmtApp->error); }
        $stmtApp->close();

        $obsResultado = "Resultado: {$porcentaje}% | Cumple: {$cumple} | No cumple: {$noCumple} | No aplica: {$noAplica} | Pendiente: {$pendiente}";
        if ($declaracion !== '') {
            $obsResultado .= "\nDeclaración: " . $declaracion;
        }

        $asignacionId = (int)$asignacion['id'];
        $sqlAsig = "UPDATE acreditacion_observacion_asignaciones
                    SET estado = ?, observacion_resultado = ?, updated_at = NOW()
                    WHERE id = ?";
        $stmtAsig = $db->prepare($sqlAsig);
        if (!$stmtAsig) { throw new Exception($db->error); }
        bindParams($stmtAsig, 'ssi', [$estadoAsig, $obsResultado, $asignacionId]);
        if (!$stmtAsig->execute()) { throw new Exception($stmtAsig->error); }
        $stmtAsig->close();

        $db->commit();

        return [
            'ok' => true,
            'mensaje' => $cerrar ? 'Pauta enviada y finalizada correctamente.' : 'Avance guardado correctamente.',
            'porcentaje' => $porcentaje,
            'aplicacion_id' => $appId
        ];
    } catch (Exception $e) {
        $db->rollback();
        return ['ok'=>false, 'mensaje'=>'No fue posible guardar respuestas: '.$e->getMessage()];
    }
}




$usuarioId = (int)($_SESSION['id_usuario'] ?? 0);
$nombreUsuario = nombreUsuarioActual($dbPrincipal, $usuarioId);
$asignacionId = entero($_GET['asignacion_id'] ?? $_POST['asignacion_id'] ?? 0);

$mensaje_exito = '';
$mensaje_error = '';
$mensaje_advertencia = '';

$erroresMig = asegurarTablasResponderPauta($dbAcreditacion);
if (!empty($erroresMig)) {
    $mensaje_advertencia = 'Advertencia de base de datos: ' . implode(' | ', $erroresMig);
}

$asignacion = obtenerAsignacion($dbAcreditacion, $asignacionId, $usuarioId);
if (!$asignacion) {
    http_response_code(403);
    echo '<div style="font-family:Arial;padding:30px"><h3>Acceso no permitido</h3><p>La pauta no existe, fue anulada o no está asignada a tu usuario.</p><a href="AcreditacionMisPautas.php">Volver a Mis Pautas</a></div>';
    exit();
}

$modalidad = (string)($asignacion['modalidad_asignacion'] ?? 'responsable_aplica');
if (!in_array($modalidad, ['autoaplicada','curso_induccion'], true)) {
    header('Location: AcreditacionAplicarPautas.php?instrumento_id='.(int)$asignacion['instrumento_id'].'&asignacion_id='.(int)$asignacion['id']);
    exit();
}

$items = obtenerItems($dbAcreditacion, (int)$asignacion['instrumento_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $res = guardarRespuestas($dbAcreditacion, $asignacion, $items, $usuarioId, $nombreUsuario);
        if (!empty($res['ok'])) {
            header('Location: AcreditacionResponderPauta.php?asignacion_id='.(int)$asignacionId.'&ok=1');
            exit();
        }
        $mensaje_error = $res['mensaje'] ?? 'No fue posible guardar.';
    }
}

if (isset($_GET['ok'])) {
    $mensaje_exito = 'Respuestas guardadas correctamente.';
}

$aplicacion = obtenerAplicacion($dbAcreditacion, (int)$asignacion['id']);
$respuestas = $aplicacion ? obtenerRespuestas($dbAcreditacion, (int)$aplicacion['id']) : [];

$totalRespondidas = 0;
foreach ($items as $it) {
    $r = $respuestas[(int)$it['id']]['respuesta'] ?? 'pendiente';
    if ($r !== 'pendiente') { $totalRespondidas++; }
}
$totalItems = count($items);
$avance = $totalItems > 0 ? round(($totalRespondidas / $totalItems) * 100, 1) : 0;
$estadoActual = $aplicacion['estado'] ?? $asignacion['estado'] ?? 'pendiente';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Responder pauta - Acreditación APS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        :root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--yellow:#ffc107;--shadow:0 10px 24px rgba(15,23,42,.065)}
        body{background:var(--bg);color:var(--navy)}
        .page-shell{padding:.9rem 1.1rem 2rem}
        .card-pro{background:var(--card);border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow)}
        .hero{border-top:4px solid var(--yellow)}
        .section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}
        .btn-round{border-radius:12px}
        .pauta-code{display:inline-flex;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:999px;padding:.18rem .5rem;font-size:.72rem;font-weight:900}
        .meta-pill{display:inline-flex;align-items:center;gap:.25rem;padding:.25rem .55rem;border-radius:999px;background:#f1f5f9;color:#334155;font-size:.73rem;font-weight:800;white-space:nowrap}
        .question-card{border:1px solid var(--border);border-radius:18px;background:#fff;padding:1rem}
        .q-num{width:32px;height:32px;border-radius:12px;background:#eef2ff;color:#1d4ed8;font-weight:950;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto}
        .answer-row{display:flex;flex-wrap:wrap;gap:.5rem}
        .answer-row .btn{border-radius:12px;font-weight:800}
        .sticky-submit{position:sticky;bottom:0;background:linear-gradient(180deg,rgba(244,247,251,.55),#f4f7fb);padding-top:.75rem;z-index:5}
        @media(max-width:768px){.page-shell{padding:.65rem}.sticky-submit .btn{width:100%}}
    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>

<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Responder pauta</div>
                    <span class="pauta-code"><?= h($asignacion['codigo'] ?? 'S/C') ?></span>
                    <h1 class="h4 fw-bold mt-2 mb-1"><?= h($asignacion['nombre'] ?? '') ?></h1>
                    <p class="text-muted mb-2 small"><?= h($asignacion['descripcion'] ?? '') ?></p>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="meta-pill"><i class="bi bi-person"></i><?= h($nombreUsuario) ?></span>
                        <span class="meta-pill"><i class="bi bi-clock"></i><?= (int)($asignacion['tiempo_estimado_minutos'] ?? 15) ?> min</span>
                        <span class="meta-pill"><i class="bi bi-calendar-check"></i>Límite <?= h(fechaCorta($asignacion['fecha_limite'] ?? '')) ?></span>
                        <span class="meta-pill"><i class="bi bi-graph-up"></i>Avance <?= h(number_format($avance, 1, ',', '.')) ?>%</span>
                        <?= badgeEstado($estadoActual) ?>
                    </div>
                </div>
                <div class="d-grid gap-2" style="min-width:190px">
                    <a href="AcreditacionMisPautas.php" class="btn btn-outline-secondary btn-round"><i class="bi bi-arrow-left me-1"></i>Mis pautas</a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if ($mensaje_error): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
    <?php if ($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 border-0 shadow-sm"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>

    <?php if (!empty($asignacion['instrucciones'])): ?>
        <div class="alert alert-info rounded-4 border-0 shadow-sm">
            <strong><i class="bi bi-info-circle me-1"></i>Instrucciones:</strong>
            <div><?= nl2br(h($asignacion['instrucciones'])) ?></div>
        </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="card card-pro">
            <div class="card-body p-5 text-center text-muted">
                <i class="bi bi-ui-checks-grid fs-1 d-block mb-2"></i>
                Esta pauta aún no tiene preguntas configuradas.
            </div>
        </div>
    <?php else: ?>
        <form method="POST" id="formResponderPauta">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="asignacion_id" value="<?= (int)$asignacion['id'] ?>">

            <div class="d-grid gap-3">
                <?php foreach($items as $idx => $item): ?>
                    <?php
                        $itemId = (int)$item['id'];
                        $tipo = (string)($item['tipo_respuesta'] ?? 'cumple_no_cumple');
                        $respActual = (string)($respuestas[$itemId]['respuesta'] ?? 'pendiente');
                        $obsActual = (string)($respuestas[$itemId]['observacion'] ?? '');
                        $valorActual = (string)($respuestas[$itemId]['valor_numerico'] ?? '');
                        $esSiNo = $tipo === 'si_no';
                        $esNumero = $tipo === 'valor_numerico';
                    ?>
                    <div class="question-card">
                        <div class="d-flex gap-3 align-items-start">
                            <span class="q-num"><?= (int)($idx + 1) ?></span>
                            <div class="flex-grow-1">
                                <div class="fw-bold mb-1"><?= h($item['criterio'] ?? '') ?></div>
                                <?php if (!empty($item['ayuda'])): ?><div class="small text-muted mb-3"><?= nl2br(h($item['ayuda'])) ?></div><?php endif; ?>

                                <?php if ($esNumero): ?>
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Valor numérico</label>
                                            <input type="number" step="0.01" name="valor_numerico[<?= $itemId ?>]" class="form-control rounded-3" value="<?= h($valorActual) ?>">
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small fw-bold">Resultado</label>
                                            <select name="respuesta[<?= $itemId ?>]" class="form-select rounded-3">
                                                <option value="pendiente" <?= $respActual==='pendiente'?'selected':'' ?>>Pendiente</option>
                                                <option value="cumple" <?= $respActual==='cumple'?'selected':'' ?>>Cumple</option>
                                                <option value="no_cumple" <?= $respActual==='no_cumple'?'selected':'' ?>>No cumple</option>
                                                <option value="no_aplica" <?= $respActual==='no_aplica'?'selected':'' ?>>No aplica</option>
                                            </select>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="answer-row mb-2" role="group" aria-label="Respuesta">
                                        <input type="radio" class="btn-check" name="respuesta[<?= $itemId ?>]" id="resp_<?= $itemId ?>_cumple" value="cumple" <?= $respActual==='cumple'?'checked':'' ?>>
                                        <label class="btn btn-outline-success" for="resp_<?= $itemId ?>_cumple"><i class="bi bi-check-circle me-1"></i><?= $esSiNo ? 'Sí' : 'Cumple' ?></label>

                                        <input type="radio" class="btn-check" name="respuesta[<?= $itemId ?>]" id="resp_<?= $itemId ?>_nocumple" value="no_cumple" <?= $respActual==='no_cumple'?'checked':'' ?>>
                                        <label class="btn btn-outline-danger" for="resp_<?= $itemId ?>_nocumple"><i class="bi bi-x-circle me-1"></i><?= $esSiNo ? 'No' : 'No cumple' ?></label>

                                        <input type="radio" class="btn-check" name="respuesta[<?= $itemId ?>]" id="resp_<?= $itemId ?>_na" value="no_aplica" <?= $respActual==='no_aplica'?'checked':'' ?>>
                                        <label class="btn btn-outline-secondary" for="resp_<?= $itemId ?>_na"><i class="bi bi-dash-circle me-1"></i>No aplica</label>

                                        <input type="radio" class="btn-check" name="respuesta[<?= $itemId ?>]" id="resp_<?= $itemId ?>_pendiente" value="pendiente" <?= $respActual==='pendiente'?'checked':'' ?>>
                                        <label class="btn btn-outline-warning" for="resp_<?= $itemId ?>_pendiente"><i class="bi bi-hourglass me-1"></i>Pendiente</label>
                                    </div>
                                <?php endif; ?>

                                <label class="form-label small fw-bold mt-2">Observación opcional</label>
                                <textarea name="observacion_item[<?= $itemId ?>]" class="form-control rounded-3" rows="2" placeholder="Observación, respaldo o comentario si corresponde."><?= h($obsActual) ?></textarea>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card card-pro mt-3">
                <div class="card-body">
                    <label class="form-label fw-bold">Declaración / toma de conocimiento</label>
                    <textarea name="declaracion_respuesta" class="form-control rounded-3" rows="3" placeholder="Ej: Declaro haber respondido esta pauta de acuerdo a la información entregada."><?= h($asignacion['observacion_resultado'] ?? '') ?></textarea>
                    <div class="form-check mt-3">
                        <input type="checkbox" class="form-check-input" id="declaroVeracidad" required>
                        <label for="declaroVeracidad" class="form-check-label fw-bold">Declaro que las respuestas registradas corresponden a mi evaluación/toma de conocimiento.</label>
                    </div>
                </div>
            </div>

            <div class="sticky-submit">
                <div class="card card-pro">
                    <div class="card-body p-3">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                            <div class="small text-muted">
                                Puedes guardar avance o enviar/finalizar la pauta. Al finalizar quedará marcada como respondida.
                            </div>
                            <div class="d-flex flex-column flex-sm-row gap-2">
                                <button class="btn btn-outline-primary btn-round" name="guardar_avance" value="1"><i class="bi bi-save2 me-1"></i>Guardar avance</button>
                                <button class="btn btn-success btn-round" name="cerrar_pauta" value="1" id="btnCerrarPauta"><i class="bi bi-send-check me-1"></i>Enviar y finalizar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('btnCerrarPauta')?.addEventListener('click', (e) => {
        const pendientes = Array.from(document.querySelectorAll('input[type="radio"][value="pendiente"]:checked')).length;
        if (pendientes > 0) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Hay preguntas pendientes',
                text: 'Aún existen preguntas marcadas como pendiente. Puedes guardar avance o finalizar de todas formas.',
                showCancelButton: true,
                confirmButtonText: 'Finalizar igual',
                cancelButtonText: 'Revisar'
            }).then(r => {
                if (r.isConfirmed) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'cerrar_pauta';
                    input.value = '1';
                    document.getElementById('formResponderPauta').appendChild(input);
                    document.getElementById('formResponderPauta').submit();
                }
            });
        }
    });
});
</script>
</body>
</html>
