<?php








if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbPrincipal    = $conn ?? null;
$dbAcreditacion = $conn_acreditacion ?? null;

if (!$dbPrincipal instanceof mysqli || !$dbAcreditacion instanceof mysqli) {
    die('Error: no se encontraron las conexiones requeridas en DB/conexion.php');
}

if (empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function entero($valor, int $default = 0): int { return is_numeric($valor) ? (int)$valor : $default; }

function usuarioTienePermiso($menu_item, $componente = null): bool
{
    $menu_permissions = $_SESSION['menu_permissions'] ?? [];
    if ($componente !== null) {
        return isset($menu_permissions[$menu_item]) && in_array($componente, $menu_permissions[$menu_item], true);
    }
    return isset($menu_permissions[$menu_item]);
}

function bindParams(mysqli_stmt $stmt, string $types, array $params): bool
{
    if ($types === '') return true;
    $refs = [];
    foreach ($params as $k => $v) $refs[$k] = &$params[$k];
    return $stmt->bind_param($types, ...$refs);
}

function existeTabla(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) return false;
    $tablaEsc = $db->real_escape_string($tabla);
    $res = $db->query("SHOW TABLES LIKE '{$tablaEsc}'");
    return $res && $res->num_rows > 0;
}

function columnasTabla(mysqli $db, string $tabla): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !existeTabla($db, $tabla)) return [];
    $cols = [];
    $res = $db->query("SHOW COLUMNS FROM `{$tabla}`");
    if ($res) {
        while ($row = $res->fetch_assoc()) $cols[] = $row['Field'];
    }
    return $cols;
}

function obtenerColumnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
    $cols = columnasTabla($db, $tabla);
    foreach ($posibles as $col) {
        if (in_array($col, $cols, true)) return $col;
    }
    return null;
}

function formatearFecha(?string $fecha, string $formato = 'd-m-Y'): string
{
    if (empty($fecha)) return '-';
    $ts = strtotime($fecha);
    return $ts ? date($formato, $ts) : '-';
}

function numero($valor): string
{
    return number_format((float)$valor, 0, ',', '.');
}

function porcentajeCumplimiento(int $cumple, int $noCumple): float
{
    $total = $cumple + $noCumple;
    return $total > 0 ? round(($cumple / $total) * 100, 2) : 0.0;
}

function badgeEstadoEvaluacion(string $estado): string
{
    switch ($estado) {
        case 'abierta':
            return '<span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle">Abierta</span>';
        case 'en_revision':
            return '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">En revisión</span>';
        case 'cerrada':
            return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Cerrada</span>';
        default:
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">' . h($estado ?: '-') . '</span>';
    }
}




$usuario_id_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$rol_sesion        = (int)($_SESSION['tipos_roles'] ?? 0);
$esAdministrador   = ($rol_sesion === 1);

$puedeEntrarModulo =
    $esAdministrador ||
    usuarioTienePermiso('Acreditación', 'Reportes') ||
    usuarioTienePermiso('Acreditación', 'Dashboard') ||
    usuarioTienePermiso('Acreditación', 'Consolidado Pautas') ||
    usuarioTienePermiso('Acreditación', 'Ver Consolidado Pautas') ||
    usuarioTienePermiso('Acreditación', 'Pautas Aplicadas') ||
    usuarioTienePermiso('Acreditación', 'Ver Pautas Aplicadas');

if (!$puedeEntrarModulo) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

$puedeVerTodosEst =
    $esAdministrador ||
    !empty($_SESSION['acceso_todos_establecimientos']) ||
    usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');




$mensaje_error = '';

if (!existeTabla($dbAcreditacion, 'acreditacion_evaluaciones')) {
    $mensaje_error = 'No existe la tabla acreditacion_evaluaciones en la base de datos de acreditación.';
}
if (!existeTabla($dbAcreditacion, 'acreditacion_pautas')) {
    $mensaje_error = 'No existe la tabla acreditacion_pautas en la base de datos de acreditación.';
}

$tieneResultados = existeTabla($dbAcreditacion, 'acreditacion_resultados');
$tienePlanes     = existeTabla($dbAcreditacion, 'acreditacion_planes_mejora');

$tablaEvidencias = null;
$colEvaluacionEvidencia = null;
foreach (['acreditacion_evidencias', 'acreditacion_documentos', 'acreditacion_evidencia_celda', 'acreditacion_evidencias_celda'] as $tablaPosible) {
    if (existeTabla($dbAcreditacion, $tablaPosible)) {
        $col = obtenerColumnaDisponible($dbAcreditacion, $tablaPosible, ['evaluacion_id', 'id_evaluacion']);
        if ($col !== null) {
            $tablaEvidencias = $tablaPosible;
            $colEvaluacionEvidencia = $col;
            break;
        }
    }
}




$colEstablecimiento = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);

$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];

$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));

if (!$puedeVerTodosEst && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0 && existeTabla($dbPrincipal, 'usuario_establecimiento')) {
    $sqlBackup = "SELECT establecimiento_id FROM usuario_establecimiento WHERE usuario_id = ?";
    if ($stmtBackup = $dbPrincipal->prepare($sqlBackup)) {
        $stmtBackup->bind_param('i', $usuario_id_sesion);
        $stmtBackup->execute();
        $resBackup = $stmtBackup->get_result();
        while ($rowBackup = $resBackup->fetch_assoc()) {
            $idsEstablecimientosSesion[] = (int)$rowBackup['establecimiento_id'];
        }
        $stmtBackup->close();

        $idsEstablecimientosSesion = array_values(array_unique(array_filter($idsEstablecimientosSesion)));
        $_SESSION['establecimientos_permitidos_ids'] = $idsEstablecimientosSesion;
        $_SESSION['ubicaciones_ids'] = $idsEstablecimientosSesion;
    }
}

$establecimientos = [];
$mapEst = [];

if ($colEstablecimiento !== null && existeTabla($dbPrincipal, 'establecimientos')) {
    if ($puedeVerTodosEst) {
        $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est FROM establecimientos WHERE estado = 1 ORDER BY `$colEstablecimiento` ASC";
        $resEst = $dbPrincipal->query($sqlEst);
        if ($resEst) {
            while ($row = $resEst->fetch_assoc()) $establecimientos[] = $row;
        }
    } elseif (!empty($idsEstablecimientosSesion)) {
        $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $types = str_repeat('i', count($idsEstablecimientosSesion));
        $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est
                   FROM establecimientos
                   WHERE estado = 1 AND id IN ($placeholders)
                   ORDER BY `$colEstablecimiento` ASC";
        if ($stmtEst = $dbPrincipal->prepare($sqlEst)) {
            $stmtEst->bind_param($types, ...$idsEstablecimientosSesion);
            $stmtEst->execute();
            $resEst = $stmtEst->get_result();
            while ($row = $resEst->fetch_assoc()) $establecimientos[] = $row;
            $stmtEst->close();
        }
    }
}

foreach ($establecimientos as $est) {
    $mapEst[(int)$est['id']] = $est['nombre_est'];
}




$pautas = [];
if ($mensaje_error === '') {
    $resPautas = $dbAcreditacion->query("SELECT id, nombre, version FROM acreditacion_pautas ORDER BY nombre ASC");
    if ($resPautas) {
        while ($row = $resPautas->fetch_assoc()) $pautas[] = $row;
    }
}




$f_establecimiento = entero($_GET['establecimiento_id'] ?? 0);
$f_pauta           = entero($_GET['pauta_id'] ?? 0);
$f_estado          = limpiar($_GET['estado'] ?? '');
$f_desde           = limpiar($_GET['desde'] ?? '');
$f_hasta           = limpiar($_GET['hasta'] ?? '');
$f_buscar          = limpiar($_GET['buscar'] ?? '');

$estadosPermitidos = ['abierta', 'en_revision', 'cerrada'];
if ($f_estado !== '' && !in_array($f_estado, $estadosPermitidos, true)) $f_estado = '';
if ($f_desde !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_desde)) $f_desde = '';
if ($f_hasta !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_hasta)) $f_hasta = '';




$selectResultados = "0 AS total_resultados, 0 AS cumple, 0 AS no_cumple, 0 AS no_aplica";
$joinResultados = "";

if ($tieneResultados) {
    $selectResultados = "
        COALESCE(res.total_resultados, 0) AS total_resultados,
        COALESCE(res.cumple, 0) AS cumple,
        COALESCE(res.no_cumple, 0) AS no_cumple,
        COALESCE(res.no_aplica, 0) AS no_aplica
    ";
    $joinResultados = "
        LEFT JOIN (
            SELECT
                evaluacion_id,
                COUNT(*) AS total_resultados,
                SUM(CASE WHEN estado = 'cumple' THEN 1 ELSE 0 END) AS cumple,
                SUM(CASE WHEN estado = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
                SUM(CASE WHEN estado = 'no_aplica' THEN 1 ELSE 0 END) AS no_aplica
            FROM acreditacion_resultados
            GROUP BY evaluacion_id
        ) res ON res.evaluacion_id = ev.id
    ";
}

$selectPlanes = "0 AS total_planes, 0 AS planes_cerrados, 0 AS planes_vencidos";
$joinPlanes = "";

if ($tienePlanes) {
    $selectPlanes = "
        COALESCE(pm.total_planes, 0) AS total_planes,
        COALESCE(pm.planes_cerrados, 0) AS planes_cerrados,
        COALESCE(pm.planes_vencidos, 0) AS planes_vencidos
    ";
    $joinPlanes = "
        LEFT JOIN (
            SELECT
                evaluacion_id,
                COUNT(*) AS total_planes,
                SUM(CASE WHEN estado = 'cerrado' THEN 1 ELSE 0 END) AS planes_cerrados,
                SUM(CASE WHEN estado NOT IN ('cerrado', 'cancelado') AND fecha_compromiso < CURDATE() THEN 1 ELSE 0 END) AS planes_vencidos
            FROM acreditacion_planes_mejora
            GROUP BY evaluacion_id
        ) pm ON pm.evaluacion_id = ev.id
    ";
}

$selectEvidencias = "0 AS evidencias";
$joinEvidencias = "";

if ($tablaEvidencias !== null && $colEvaluacionEvidencia !== null) {
    $selectEvidencias = "COALESCE(evd.evidencias, 0) AS evidencias";
    $joinEvidencias = "
        LEFT JOIN (
            SELECT `$colEvaluacionEvidencia` AS evaluacion_id, COUNT(*) AS evidencias
            FROM `$tablaEvidencias`
            GROUP BY `$colEvaluacionEvidencia`
        ) evd ON evd.evaluacion_id = ev.id
    ";
}




$reporte = [];
$resumen = [
    'evaluaciones' => 0,
    'abiertas' => 0,
    'revision' => 0,
    'cerradas' => 0,
    'cumple' => 0,
    'no_cumple' => 0,
    'no_aplica' => 0,
    'evidencias' => 0,
    'planes' => 0,
    'planes_cerrados' => 0,
    'planes_vencidos' => 0,
];

if ($mensaje_error === '') {
    $where = [];
    $types = '';
    $params = [];

    if (!$puedeVerTodosEst) {
        if (!empty($idsEstablecimientosSesion)) {
            $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
            $where[] = "ev.establecimiento_id IN ($placeholders)";
            $types .= str_repeat('i', count($idsEstablecimientosSesion));
            foreach ($idsEstablecimientosSesion as $idEst) $params[] = $idEst;
        } else {
            $where[] = "1 = 0";
        }
    }

    if ($f_establecimiento > 0 && ($puedeVerTodosEst || in_array($f_establecimiento, $idsEstablecimientosSesion, true))) {
        $where[] = "ev.establecimiento_id = ?";
        $types .= 'i';
        $params[] = $f_establecimiento;
    }

    if ($f_pauta > 0) {
        $where[] = "ev.pauta_id = ?";
        $types .= 'i';
        $params[] = $f_pauta;
    }

    if ($f_estado !== '') {
        $where[] = "ev.estado = ?";
        $types .= 's';
        $params[] = $f_estado;
    }

    if ($f_desde !== '') {
        $where[] = "ev.fecha_inicio >= ?";
        $types .= 's';
        $params[] = $f_desde;
    }

    if ($f_hasta !== '') {
        $where[] = "ev.fecha_inicio <= ?";
        $types .= 's';
        $params[] = $f_hasta;
    }

    if ($f_buscar !== '') {
        $where[] = "(ev.nombre LIKE ? OR p.nombre LIKE ?)";
        $types .= 'ss';
        $like = '%' . $f_buscar . '%';
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "
        SELECT
            ev.id,
            ev.nombre,
            ev.fecha_inicio,
            ev.fecha_cierre,
            ev.estado,
            ev.establecimiento_id,
            ev.pauta_id,
            p.nombre AS pauta_nombre,
            p.version AS pauta_version,
            $selectResultados,
            $selectPlanes,
            $selectEvidencias
        FROM acreditacion_evaluaciones ev
        INNER JOIN acreditacion_pautas p ON p.id = ev.pauta_id
        $joinResultados
        $joinPlanes
        $joinEvidencias
        $whereSql
        ORDER BY ev.id DESC
        LIMIT 500
    ";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $row['establecimiento_nombre'] = $mapEst[(int)$row['establecimiento_id']] ?? ('Establecimiento ID ' . (int)$row['establecimiento_id']);
            $row['cumplimiento'] = porcentajeCumplimiento((int)$row['cumple'], (int)$row['no_cumple']);
            $reporte[] = $row;

            $resumen['evaluaciones']++;
            if ($row['estado'] === 'abierta') $resumen['abiertas']++;
            elseif ($row['estado'] === 'en_revision') $resumen['revision']++;
            elseif ($row['estado'] === 'cerrada') $resumen['cerradas']++;

            $resumen['cumple'] += (int)$row['cumple'];
            $resumen['no_cumple'] += (int)$row['no_cumple'];
            $resumen['no_aplica'] += (int)$row['no_aplica'];
            $resumen['evidencias'] += (int)$row['evidencias'];
            $resumen['planes'] += (int)$row['total_planes'];
            $resumen['planes_cerrados'] += (int)$row['planes_cerrados'];
            $resumen['planes_vencidos'] += (int)$row['planes_vencidos'];
        }

        $stmt->close();
    } else {
        $mensaje_error = 'No fue posible preparar el reporte: ' . $dbAcreditacion->error;
    }
}

$cumplimientoGlobal = porcentajeCumplimiento((int)$resumen['cumple'], (int)$resumen['no_cumple']);




if (isset($_GET['export']) && $_GET['export'] === 'csv' && $mensaje_error === '') {
    $filename = 'reporte_acreditacion_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($out, [
        'ID', 'Evaluación', 'Pauta', 'Versión', 'Establecimiento', 'Estado',
        'Fecha inicio', 'Cumple', 'No cumple', 'No aplica', 'Cumplimiento %',
        'Evidencias', 'Planes', 'Planes cerrados', 'Planes vencidos'
    ], ';');

    foreach ($reporte as $r) {
        fputcsv($out, [
            $r['id'], $r['nombre'], $r['pauta_nombre'], $r['pauta_version'],
            $r['establecimiento_nombre'], $r['estado'], $r['fecha_inicio'],
            $r['cumple'], $r['no_cumple'], $r['no_aplica'], $r['cumplimiento'],
            $r['evidencias'], $r['total_planes'], $r['planes_cerrados'], $r['planes_vencidos']
        ], ';');
    }

    fclose($out);
    exit();
}

$queryActual = $_GET;
$queryActual['export'] = 'csv';
$urlCsv = 'AcreditacionReportes.php?' . http_build_query($queryActual);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Reportes</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --aps-bg: #f4f7fb;
            --aps-card: #ffffff;
            --aps-border: #e6ebf2;
            --aps-text: #111827;
            --aps-muted: #64748b;
            --radius-lg: 18px;
            --shadow-soft: 0 10px 24px rgba(15, 23, 42, 0.06);
        }
        body { background: var(--aps-bg); color: var(--aps-text); }
        .page-card, .panel-card, .kpi-card {
            border: 1px solid rgba(226, 232, 240, 0.9);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-soft);
            background: var(--aps-card);
        }
        .section-label {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .045rem;
            color: var(--aps-muted);
            font-weight: 900;
        }
        .kpi-value { font-size: 1.75rem; font-weight: 950; line-height: 1; }
        .kpi-icon {
            width: 42px; height: 42px; display: inline-flex; align-items: center; justify-content: center;
            border-radius: 14px; background: #f1f5f9; font-size: 1.25rem;
        }
        .form-label { font-size: .82rem; font-weight: 800; }
        .table thead th {
            font-size: .75rem; text-transform: uppercase; letter-spacing: .04rem; color: #475569; white-space: nowrap;
        }
        .table td { vertical-align: middle; }
        .progress { height: .65rem; border-radius: 999px; }
        .chip-soft {
            display: inline-flex; align-items: center; gap: .25rem; padding: .25rem .55rem;
            border-radius: 999px; background: #f1f5f9; color: #475569; font-size: .75rem; font-weight: 700;
        }
        .empty-state {
            border: 1px dashed #cbd5e1; border-radius: 16px; padding: 2.8rem;
            text-align: center; color: #64748b; background: #f8fafc;
        }
        @media print {
            .no-print, .sidebar, .top-navbar { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            body { background: #fff !important; }
            .page-card, .panel-card, .kpi-card { box-shadow: none !important; }
        }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="container-fluid px-0">
    <div class="card page-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Reportes</div>
                    <h1 class="h3 fw-bold mb-1">Reportes de Acreditación</h1>
                    <p class="text-muted mb-0">
                        Consulta evaluaciones, cumplimiento, brechas, evidencias y planes de mejora asociados al proceso de acreditación.
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end no-print">
                    <a href="<?= h($urlCsv) ?>" class="btn btn-success rounded-3">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Exportar CSV
                    </a>
                    <button type="button" class="btn btn-outline-primary rounded-3" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i> Imprimir / PDF
                    </button>
                    <a href="AcreditacionDashboard.php" class="btn btn-outline-secondary rounded-3">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-bold">Evaluaciones</div>
                        <div class="kpi-value"><?= numero($resumen['evaluaciones']) ?></div>
                    </div>
                    <span class="kpi-icon text-primary"><i class="bi bi-clipboard2-data"></i></span>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-bold">Cumplimiento global</div>
                        <div class="kpi-value text-success"><?= h(number_format($cumplimientoGlobal, 1, ',', '.')) ?>%</div>
                    </div>
                    <span class="kpi-icon text-success"><i class="bi bi-check2-circle"></i></span>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-bold">Brechas No Cumple</div>
                        <div class="kpi-value text-danger"><?= numero($resumen['no_cumple']) ?></div>
                    </div>
                    <span class="kpi-icon text-danger"><i class="bi bi-exclamation-triangle"></i></span>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-bold">Planes de mejora</div>
                        <div class="kpi-value text-primary"><?= numero($resumen['planes']) ?></div>
                    </div>
                    <span class="kpi-icon text-primary"><i class="bi bi-clipboard2-pulse"></i></span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="small text-muted fw-bold">Estados</div>
                    <div class="d-flex gap-2 flex-wrap mt-2">
                        <span class="chip-soft"><i class="bi bi-circle-fill text-primary"></i>Abiertas: <?= numero($resumen['abiertas']) ?></span>
                        <span class="chip-soft"><i class="bi bi-circle-fill text-warning"></i>Revisión: <?= numero($resumen['revision']) ?></span>
                        <span class="chip-soft"><i class="bi bi-circle-fill text-success"></i>Cerradas: <?= numero($resumen['cerradas']) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="small text-muted fw-bold">Resultados</div>
                    <div class="d-flex gap-2 flex-wrap mt-2">
                        <span class="chip-soft"><i class="bi bi-check-circle text-success"></i>Cumple: <?= numero($resumen['cumple']) ?></span>
                        <span class="chip-soft"><i class="bi bi-x-circle text-danger"></i>No cumple: <?= numero($resumen['no_cumple']) ?></span>
                        <span class="chip-soft"><i class="bi bi-dash-circle text-secondary"></i>No aplica: <?= numero($resumen['no_aplica']) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="small text-muted fw-bold">Evidencias</div>
                    <div class="kpi-value text-info mt-2"><?= numero($resumen['evidencias']) ?></div>
                    <div class="small text-muted">Archivos o respaldos detectados</div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="small text-muted fw-bold">Planes vencidos / cerrados</div>
                    <div class="d-flex gap-2 flex-wrap mt-2">
                        <span class="chip-soft"><i class="bi bi-exclamation-circle text-danger"></i>Vencidos: <?= numero($resumen['planes_vencidos']) ?></span>
                        <span class="chip-soft"><i class="bi bi-check-circle text-success"></i>Cerrados: <?= numero($resumen['planes_cerrados']) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel-card mb-4 no-print">
        <div class="card-body p-4">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-3">
                    <label class="form-label">Establecimiento</label>
                    <select name="establecimiento_id" class="form-select rounded-3">
                        <option value="0">Todos los permitidos</option>
                        <?php foreach ($establecimientos as $est): ?>
                            <option value="<?= (int)$est['id'] ?>" <?= $f_establecimiento === (int)$est['id'] ? 'selected' : '' ?>>
                                <?= h($est['nombre_est']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6 col-xl-3">
                    <label class="form-label">Pauta</label>
                    <select name="pauta_id" class="form-select rounded-3">
                        <option value="0">Todas las pautas</option>
                        <?php foreach ($pautas as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= $f_pauta === (int)$p['id'] ? 'selected' : '' ?>>
                                <?= h($p['nombre']) ?><?= !empty($p['version']) ? ' · ' . h($p['version']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6 col-xl-2">
                    <label class="form-label">Estado</label>
                    <select name="estado" class="form-select rounded-3">
                        <option value="">Todos</option>
                        <option value="abierta" <?= $f_estado === 'abierta' ? 'selected' : '' ?>>Abierta</option>
                        <option value="en_revision" <?= $f_estado === 'en_revision' ? 'selected' : '' ?>>En revisión</option>
                        <option value="cerrada" <?= $f_estado === 'cerrada' ? 'selected' : '' ?>>Cerrada</option>
                    </select>
                </div>

                <div class="col-md-6 col-xl-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="desde" class="form-control rounded-3" value="<?= h($f_desde) ?>">
                </div>

                <div class="col-md-6 col-xl-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="hasta" class="form-control rounded-3" value="<?= h($f_hasta) ?>">
                </div>

                <div class="col-md-8">
                    <label class="form-label">Buscar</label>
                    <input type="text" name="buscar" class="form-control rounded-3" placeholder="Nombre de evaluación o pauta..." value="<?= h($f_buscar) ?>">
                </div>

                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary rounded-3 flex-fill">
                        <i class="bi bi-funnel me-1"></i>Filtrar
                    </button>
                    <a href="AcreditacionReportes.php" class="btn btn-outline-secondary rounded-3">
                        Limpiar
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card panel-card">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-1">Detalle de evaluaciones</h2>
                    <p class="text-muted small mb-0">Mostrando <?= numero(count($reporte)) ?> registro(s) según los filtros aplicados.</p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="chip-soft"><i class="bi bi-file-earmark-text"></i>Fuente: evaluaciones</span>
                    <span class="chip-soft"><i class="bi bi-graph-up"></i>Máximo 500 registros</span>
                </div>
            </div>

            <?php if (empty($reporte)): ?>
                <div class="empty-state">
                    <i class="bi bi-inboxes fs-1 d-block mb-2"></i>
                    No existen evaluaciones para los filtros seleccionados.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Evaluación</th>
                                <th>Establecimiento</th>
                                <th>Pauta</th>
                                <th>Estado</th>
                                <th>Inicio</th>
                                <th class="text-center">Cumple</th>
                                <th class="text-center">No cumple</th>
                                <th class="text-center">No aplica</th>
                                <th>Cumplimiento</th>
                                <th class="text-center">Evidencias</th>
                                <th class="text-center">Planes</th>
                                <th class="text-end no-print">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reporte as $r): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?= h($r['nombre']) ?></div>
                                        <div class="small text-muted">ID <?= (int)$r['id'] ?></div>
                                    </td>
                                    <td><?= h($r['establecimiento_nombre']) ?></td>
                                    <td>
                                        <div><?= h($r['pauta_nombre']) ?></div>
                                        <?php if (!empty($r['pauta_version'])): ?>
                                            <div class="small text-muted">Versión <?= h($r['pauta_version']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= badgeEstadoEvaluacion((string)$r['estado']) ?></td>
                                    <td><?= h(formatearFecha($r['fecha_inicio'])) ?></td>
                                    <td class="text-center fw-bold text-success"><?= numero($r['cumple']) ?></td>
                                    <td class="text-center fw-bold text-danger"><?= numero($r['no_cumple']) ?></td>
                                    <td class="text-center fw-bold text-secondary"><?= numero($r['no_aplica']) ?></td>
                                    <td style="min-width: 150px;">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span><?= h(number_format((float)$r['cumplimiento'], 1, ',', '.')) ?>%</span>
                                        </div>
                                        <div class="progress">
                                            <div class="progress-bar bg-success" style="width: <?= max(0, min(100, (float)$r['cumplimiento'])) ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="text-center fw-bold text-info"><?= numero($r['evidencias']) ?></td>
                                    <td class="text-center">
                                        <div class="fw-bold"><?= numero($r['total_planes']) ?></div>
                                        <?php if ((int)$r['planes_vencidos'] > 0): ?>
                                            <div class="small text-danger"><?= numero($r['planes_vencidos']) ?> vencido(s)</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end no-print">
                                        <div class="btn-group btn-group-sm">
                                            <a href="AcreditacionEvaluacion.php?evaluacion_id=<?= (int)$r['id'] ?>" class="btn btn-outline-primary rounded-start-3">
                                                Evaluación
                                            </a>
                                            <a href="AcreditacionPlanes.php?evaluacion_id=<?= (int)$r['id'] ?>" class="btn btn-outline-secondary rounded-end-3">
                                                Planes
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
