<?php














if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbPrincipal    = $conn;
$dbAcreditacion = $conn_acreditacion;

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

if (!function_exists('usuarioTienePermiso')) {
    function usuarioTienePermiso($menu_item, $componente = null): bool
    {
        $menu_permissions = $_SESSION['menu_permissions'] ?? [];

        if ($componente !== null) {
            return isset($menu_permissions[$menu_item]) && in_array($componente, $menu_permissions[$menu_item], true);
        }

        return isset($menu_permissions[$menu_item]);
    }
}

$usuario_id_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$rol_sesion        = (int)(
    $_SESSION['tipos_roles']
    ?? $_SESSION['rol_id']
    ?? ($_SESSION['roles'][0] ?? 0)
);
$esAdministrador   = ($rol_sesion === 1);

require_once __DIR__ . '/funciones_permisos.php';
if ($rol_sesion > 0 && function_exists('cargarPermisos')) {
    cargarPermisos($rol_sesion, $dbPrincipal);
}

$permisosAcreditacion = [];
foreach (['Acreditación', 'Acreditacion', 'Acreditación APS', 'Acreditacion APS', 'Calidad y Acreditación'] as $nombreModulo) {
    $accionesModulo = $_SESSION['menu_permissions'][$nombreModulo] ?? [];
    if (is_array($accionesModulo)) {
        $permisosAcreditacion = array_merge($permisosAcreditacion, $accionesModulo);
    }
}
$permisosAcreditacion = array_values(array_unique($permisosAcreditacion));

$puedeEntrarModulo = $esAdministrador || !empty($permisosAcreditacion);
$puedeVerTodosEst  = $esAdministrador
    || !empty($_SESSION['acceso_todos_establecimientos'])
    || in_array('Ver Todos los Establecimientos', $permisosAcreditacion, true);

if (!$puedeEntrarModulo) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

$mensaje_error = '';

function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function entero($valor, int $default = 0): int
{
    return is_numeric($valor) ? (int)$valor : $default;
}

function limpiar($valor): string
{
    return trim((string)$valor);
}

function porcentaje(int $num, int $den): float
{
    if ($den <= 0) {
        return 0.0;
    }
    return round(($num / $den) * 100, 1);
}

function numero(int $valor): string
{
    return number_format($valor, 0, ',', '.');
}

function existeTabla(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
        return false;
    }

    $sql = "
        SELECT COUNT(*) AS total
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
        LIMIT 1
    ";

    if (!$stmt = $db->prepare($sql)) {
        return false;
    }

    $stmt->bind_param('s', $tabla);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return ((int)($row['total'] ?? 0)) > 0;
}

function existeColumna(mysqli $db, string $tabla, string $columna): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !preg_match('/^[a-zA-Z0-9_]+$/', $columna)) {
        return false;
    }

    $sql = "
        SELECT COUNT(*) AS total
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
          AND column_name = ?
        LIMIT 1
    ";

    if (!$stmt = $db->prepare($sql)) {
        return false;
    }

    $stmt->bind_param('ss', $tabla, $columna);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return ((int)($row['total'] ?? 0)) > 0;
}

function obtenerColumnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
        return null;
    }

    $columnas = [];
    $res = $db->query("SHOW COLUMNS FROM `$tabla`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $columnas[] = $row['Field'];
        }
    }

    foreach ($posibles as $columna) {
        if (in_array($columna, $columnas, true)) {
            return $columna;
        }
    }

    return null;
}

function fetchOne(mysqli $db, string $sql, string $types = '', array $params = []): array
{
    if (!$stmt = $db->prepare($sql)) {
        return [];
    }

    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : [];
    $stmt->close();

    return $row ?: [];
}

function fetchAllRows(mysqli $db, string $sql, string $types = '', array $params = []): array
{
    $rows = [];

    if (!$stmt = $db->prepare($sql)) {
        return $rows;
    }

    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    $stmt->close();

    return $rows;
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
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">-</span>';
    }
}

function badgeEstadoPlan(string $estado, ?string $fechaCompromiso = null): string
{
    $vencido = false;
    if (!empty($fechaCompromiso) && !in_array($estado, ['cerrado', 'cumplido', 'cancelado'], true)) {
        $vencido = strtotime($fechaCompromiso) < strtotime(date('Y-m-d'));
    }

    if ($vencido) {
        return '<span class="badge rounded-pill bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Vencido</span>';
    }

    switch ($estado) {
        case 'pendiente':
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Pendiente</span>';
        case 'en_proceso':
            return '<span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle">En proceso</span>';
        case 'en_revision':
            return '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">En revisión</span>';
        case 'cerrado':
        case 'cumplido':
            return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Cerrado</span>';
        case 'cancelado':
            return '<span class="badge rounded-pill bg-dark">Cancelado</span>';
        default:
            return '<span class="badge rounded-pill bg-light text-dark border">Sin estado</span>';
    }
}

function badgeEstadoRevision(?string $estado): string
{
    switch ($estado) {
        case 'borrador':
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Borrador</span>';
        case 'en_revision':
            return '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">En revisión</span>';
        case 'aprobado':
            return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Aprobado</span>';
        case 'rechazado':
            return '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Rechazado</span>';
        default:
            return '<span class="badge rounded-pill bg-light text-dark border">Sin revisión</span>';
    }
}

function fechaCorta($fecha): string
{
    if (empty($fecha)) {
        return '-';
    }
    $ts = strtotime((string)$fecha);
    return $ts ? date('d-m-Y', $ts) : '-';
}

function fechaHoraCorta($fecha): string
{
    if (empty($fecha)) {
        return '-';
    }
    $ts = strtotime((string)$fecha);
    return $ts ? date('d-m-Y H:i', $ts) : '-';
}

function nombreCorto($texto, int $max = 80): string
{
    $texto = trim((string)$texto);
    if (mb_strlen($texto, 'UTF-8') <= $max) {
        return $texto;
    }
    return mb_substr($texto, 0, $max, 'UTF-8') . '...';
}

function progressBar(float $valor, string $class = 'bg-primary'): string
{
    $valor = max(0, min(100, $valor));
    return '<div class="progress progress-soft"><div class="progress-bar ' . h($class) . '" role="progressbar" style="width: ' . h((string)$valor) . '%"></div></div>';
}




$tablasRequeridas = [
    'acreditacion_pautas',
    'acreditacion_evaluaciones',
    'acreditacion_resultados',
    'acreditacion_caracteristicas',
    'acreditacion_componentes',
    'acreditacion_ambitos'
];

foreach ($tablasRequeridas as $tablaReq) {
    if (!existeTabla($dbAcreditacion, $tablaReq)) {
        $mensaje_error .= ' Falta la tabla ' . $tablaReq . '.';
    }
}

$tienePlanes     = existeTabla($dbAcreditacion, 'acreditacion_planes_mejora');
$tieneEvidencias = existeTabla($dbAcreditacion, 'acreditacion_evidencias');

$tieneEvidenciaEliminado     = $tieneEvidencias && existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'eliminado');
$tieneEvidenciaVersionActual = $tieneEvidencias && existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'es_version_actual');
$tieneEvidenciaEstadoRev     = $tieneEvidencias && existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'estado_revision');

$colEstablecimiento = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colUsuario         = obtenerColumnaDisponible($dbPrincipal, 'usuarios', ['nombre_cuenta', 'nombre', 'nombres', 'usuario', 'run']);
$tieneEstadoEst     = existeColumna($dbPrincipal, 'establecimientos', 'estado');




$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];
$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));

if (!$puedeVerTodosEst && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0) {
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

if (!$puedeVerTodosEst && empty($idsEstablecimientosSesion)) {
    $mensaje_error .= ' No tienes establecimientos asignados para visualizar el dashboard.';
}




$pauta_id = isset($_GET['pauta_id']) ? entero($_GET['pauta_id']) : 0;
$establecimiento_id = isset($_GET['establecimiento_id']) ? entero($_GET['establecimiento_id']) : 0;
$periodo = limpiar($_GET['periodo'] ?? '0');
if (!in_array($periodo, ['0', '30', '90', '180', '365'], true)) {
    $periodo = '0';
}
$fechaDesde = null;
if ((int)$periodo > 0) {
    $fechaDesde = date('Y-m-d', strtotime('-' . (int)$periodo . ' days'));
}

if (!$puedeVerTodosEst && $establecimiento_id > 0 && !in_array($establecimiento_id, $idsEstablecimientosSesion, true)) {
    $establecimiento_id = 0;
    $mensaje_error .= ' El establecimiento seleccionado no está dentro de tus establecimientos permitidos.';
}

function filtroEvaluaciones(string $alias, int $pauta_id, int $establecimiento_id, bool $puedeVerTodosEst, array $idsPermitidos, ?string $fechaDesde): array
{
    $where = [];
    $types = '';
    $params = [];

    if ($pauta_id > 0) {
        $where[] = "$alias.pauta_id = ?";
        $types .= 'i';
        $params[] = $pauta_id;
    }

    if ($establecimiento_id > 0) {
        $where[] = "$alias.establecimiento_id = ?";
        $types .= 'i';
        $params[] = $establecimiento_id;
    } elseif (!$puedeVerTodosEst) {
        if (!empty($idsPermitidos)) {
            $placeholders = implode(',', array_fill(0, count($idsPermitidos), '?'));
            $where[] = "$alias.establecimiento_id IN ($placeholders)";
            $types .= str_repeat('i', count($idsPermitidos));
            foreach ($idsPermitidos as $id) {
                $params[] = (int)$id;
            }
        } else {
            $where[] = '1 = 0';
        }
    }

    if ($fechaDesde !== null) {
        $where[] = "DATE($alias.fecha_inicio) >= ?";
        $types .= 's';
        $params[] = $fechaDesde;
    }

    return [empty($where) ? '1 = 1' : implode(' AND ', $where), $types, $params];
}

[$whereEv, $typesEv, $paramsEv] = filtroEvaluaciones('ev', $pauta_id, $establecimiento_id, $puedeVerTodosEst, $idsEstablecimientosSesion, $fechaDesde);




$pautas = fetchAllRows($dbAcreditacion, "
    SELECT id, nombre, version, estado
    FROM acreditacion_pautas
    ORDER BY id DESC
");

$establecimientos = [];
$mapEst = [];

if ($colEstablecimiento !== null) {
    $whereEst = [];
    $typesEst = '';
    $paramsEst = [];

    if ($tieneEstadoEst) {
        $whereEst[] = 'estado = 1';
    }

    if (!$puedeVerTodosEst) {
        if (!empty($idsEstablecimientosSesion)) {
            $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
            $whereEst[] = "id IN ($placeholders)";
            $typesEst .= str_repeat('i', count($idsEstablecimientosSesion));
            foreach ($idsEstablecimientosSesion as $idEstPermitido) {
                $paramsEst[] = (int)$idEstPermitido;
            }
        } else {
            $whereEst[] = '1 = 0';
        }
    }

    $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est FROM establecimientos";
    if (!empty($whereEst)) {
        $sqlEst .= ' WHERE ' . implode(' AND ', $whereEst);
    }
    $sqlEst .= " ORDER BY `$colEstablecimiento` ASC";

    $establecimientos = fetchAllRows($dbPrincipal, $sqlEst, $typesEst, $paramsEst);

    foreach ($establecimientos as $est) {
        $mapEst[(int)$est['id']] = $est['nombre_est'];
    }
}

$mapUsuarios = [];
if ($colUsuario !== null) {
    $usuarios = fetchAllRows($dbPrincipal, "SELECT id, `$colUsuario` AS nombre_usuario FROM usuarios ORDER BY `$colUsuario` ASC");
    foreach ($usuarios as $u) {
        $mapUsuarios[(int)$u['id']] = $u['nombre_usuario'];
    }
}




$kpis = [
    'evaluaciones' => 0,
    'eval_abiertas' => 0,
    'eval_revision' => 0,
    'eval_cerradas' => 0,
    'resultados_total' => 0,
    'cumple' => 0,
    'no_cumple' => 0,
    'no_aplica' => 0,
    'pendiente' => 0,
    'cumplimiento' => 0,
    'brechas_sin_plan' => 0,
    'planes_total' => 0,
    'planes_pendientes' => 0,
    'planes_proceso' => 0,
    'planes_revision' => 0,
    'planes_cerrados' => 0,
    'planes_cancelados' => 0,
    'planes_vencidos' => 0,
    'evidencias_total' => 0,
    'evidencias_revision' => 0,
    'evidencias_aprobadas' => 0,
    'evidencias_rechazadas' => 0,
    'evidencias_borrador' => 0,
];

$rowEval = fetchOne($dbAcreditacion, "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN ev.estado = 'abierta' THEN 1 ELSE 0 END) AS abiertas,
        SUM(CASE WHEN ev.estado = 'en_revision' THEN 1 ELSE 0 END) AS revision,
        SUM(CASE WHEN ev.estado = 'cerrada' THEN 1 ELSE 0 END) AS cerradas
    FROM acreditacion_evaluaciones ev
    WHERE $whereEv
", $typesEv, $paramsEv);

$kpis['evaluaciones']  = (int)($rowEval['total'] ?? 0);
$kpis['eval_abiertas'] = (int)($rowEval['abiertas'] ?? 0);
$kpis['eval_revision'] = (int)($rowEval['revision'] ?? 0);
$kpis['eval_cerradas'] = (int)($rowEval['cerradas'] ?? 0);

$rowRes = fetchOne($dbAcreditacion, "
    SELECT
        COUNT(r.id) AS total,
        SUM(CASE WHEN r.estado = 'cumple' THEN 1 ELSE 0 END) AS cumple,
        SUM(CASE WHEN r.estado = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
        SUM(CASE WHEN r.estado = 'no_aplica' THEN 1 ELSE 0 END) AS no_aplica,
        SUM(CASE WHEN r.estado IS NULL OR r.estado = '' THEN 1 ELSE 0 END) AS pendiente
    FROM acreditacion_resultados r
    INNER JOIN acreditacion_evaluaciones ev ON ev.id = r.evaluacion_id
    WHERE $whereEv
", $typesEv, $paramsEv);

$kpis['resultados_total'] = (int)($rowRes['total'] ?? 0);
$kpis['cumple']           = (int)($rowRes['cumple'] ?? 0);
$kpis['no_cumple']        = (int)($rowRes['no_cumple'] ?? 0);
$kpis['no_aplica']        = (int)($rowRes['no_aplica'] ?? 0);
$kpis['pendiente']        = (int)($rowRes['pendiente'] ?? 0);
$kpis['cumplimiento']     = porcentaje($kpis['cumple'], $kpis['cumple'] + $kpis['no_cumple']);

if ($tienePlanes) {
    $rowBrechas = fetchOne($dbAcreditacion, "
        SELECT COUNT(r.id) AS total
        FROM acreditacion_resultados r
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = r.evaluacion_id
        WHERE $whereEv
          AND r.estado = 'no_cumple'
          AND NOT EXISTS (
              SELECT 1
              FROM acreditacion_planes_mejora pm
              WHERE pm.resultado_id = r.id
                AND pm.estado NOT IN ('cancelado')
          )
    ", $typesEv, $paramsEv);
    $kpis['brechas_sin_plan'] = (int)($rowBrechas['total'] ?? 0);

    $rowPlanes = fetchOne($dbAcreditacion, "
        SELECT
            COUNT(pm.id) AS total,
            SUM(CASE WHEN pm.estado = 'pendiente' THEN 1 ELSE 0 END) AS pendientes,
            SUM(CASE WHEN pm.estado = 'en_proceso' THEN 1 ELSE 0 END) AS proceso,
            SUM(CASE WHEN pm.estado = 'en_revision' THEN 1 ELSE 0 END) AS revision,
            SUM(CASE WHEN pm.estado IN ('cerrado','cumplido') THEN 1 ELSE 0 END) AS cerrados,
            SUM(CASE WHEN pm.estado = 'cancelado' THEN 1 ELSE 0 END) AS cancelados,
            SUM(CASE WHEN pm.estado NOT IN ('cerrado','cumplido','cancelado') AND pm.fecha_compromiso < CURDATE() THEN 1 ELSE 0 END) AS vencidos
        FROM acreditacion_planes_mejora pm
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = pm.evaluacion_id
        WHERE $whereEv
    ", $typesEv, $paramsEv);

    $kpis['planes_total']      = (int)($rowPlanes['total'] ?? 0);
    $kpis['planes_pendientes'] = (int)($rowPlanes['pendientes'] ?? 0);
    $kpis['planes_proceso']    = (int)($rowPlanes['proceso'] ?? 0);
    $kpis['planes_revision']   = (int)($rowPlanes['revision'] ?? 0);
    $kpis['planes_cerrados']   = (int)($rowPlanes['cerrados'] ?? 0);
    $kpis['planes_cancelados'] = (int)($rowPlanes['cancelados'] ?? 0);
    $kpis['planes_vencidos']   = (int)($rowPlanes['vencidos'] ?? 0);
}

if ($tieneEvidencias) {
    $whereEvidencia = [$whereEv];
    $typesEvidencia = $typesEv;
    $paramsEvidencia = $paramsEv;

    if ($tieneEvidenciaEliminado) {
        $whereEvidencia[] = 'evd.eliminado = 0';
    }
    if ($tieneEvidenciaVersionActual) {
        $whereEvidencia[] = 'evd.es_version_actual = 1';
    }

    $camposRevision = $tieneEvidenciaEstadoRev
        ? "SUM(CASE WHEN evd.estado_revision = 'borrador' THEN 1 ELSE 0 END) AS borrador,
           SUM(CASE WHEN evd.estado_revision = 'en_revision' THEN 1 ELSE 0 END) AS revision,
           SUM(CASE WHEN evd.estado_revision = 'aprobado' THEN 1 ELSE 0 END) AS aprobadas,
           SUM(CASE WHEN evd.estado_revision = 'rechazado' THEN 1 ELSE 0 END) AS rechazadas"
        : "0 AS borrador, 0 AS revision, 0 AS aprobadas, 0 AS rechazadas";

    $rowEvidencias = fetchOne($dbAcreditacion, "
        SELECT
            COUNT(evd.id) AS total,
            $camposRevision
        FROM acreditacion_evidencias evd
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = evd.evaluacion_id
        WHERE " . implode(' AND ', $whereEvidencia) . "
    ", $typesEvidencia, $paramsEvidencia);

    $kpis['evidencias_total']      = (int)($rowEvidencias['total'] ?? 0);
    $kpis['evidencias_borrador']   = (int)($rowEvidencias['borrador'] ?? 0);
    $kpis['evidencias_revision']   = (int)($rowEvidencias['revision'] ?? 0);
    $kpis['evidencias_aprobadas']  = (int)($rowEvidencias['aprobadas'] ?? 0);
    $kpis['evidencias_rechazadas'] = (int)($rowEvidencias['rechazadas'] ?? 0);
}




$porEstablecimiento = fetchAllRows($dbAcreditacion, "
    SELECT
        ev.establecimiento_id,
        COUNT(DISTINCT ev.id) AS evaluaciones,
        COUNT(r.id) AS resultados,
        SUM(CASE WHEN r.estado = 'cumple' THEN 1 ELSE 0 END) AS cumple,
        SUM(CASE WHEN r.estado = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
        SUM(CASE WHEN r.estado = 'no_aplica' THEN 1 ELSE 0 END) AS no_aplica
    FROM acreditacion_evaluaciones ev
    LEFT JOIN acreditacion_resultados r ON r.evaluacion_id = ev.id
    WHERE $whereEv
    GROUP BY ev.establecimiento_id
    ORDER BY ev.establecimiento_id ASC
", $typesEv, $paramsEv);

$planesPorEst = [];
if ($tienePlanes) {
    $rowsPlanesEst = fetchAllRows($dbAcreditacion, "
        SELECT
            ev.establecimiento_id,
            COUNT(pm.id) AS planes,
            SUM(CASE WHEN pm.estado NOT IN ('cerrado','cumplido','cancelado') AND pm.fecha_compromiso < CURDATE() THEN 1 ELSE 0 END) AS vencidos,
            SUM(CASE WHEN pm.estado IN ('cerrado','cumplido') THEN 1 ELSE 0 END) AS cerrados
        FROM acreditacion_planes_mejora pm
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = pm.evaluacion_id
        WHERE $whereEv
        GROUP BY ev.establecimiento_id
    ", $typesEv, $paramsEv);
    foreach ($rowsPlanesEst as $row) {
        $planesPorEst[(int)$row['establecimiento_id']] = $row;
    }
}




$porAmbito = fetchAllRows($dbAcreditacion, "
    SELECT
        a.codigo AS ambito_codigo,
        a.nombre AS ambito_nombre,
        COUNT(r.id) AS resultados,
        SUM(CASE WHEN r.estado = 'cumple' THEN 1 ELSE 0 END) AS cumple,
        SUM(CASE WHEN r.estado = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
        SUM(CASE WHEN r.estado = 'no_aplica' THEN 1 ELSE 0 END) AS no_aplica
    FROM acreditacion_resultados r
    INNER JOIN acreditacion_evaluaciones ev ON ev.id = r.evaluacion_id
    INNER JOIN acreditacion_elementos el ON el.id = r.elemento_id
    INNER JOIN acreditacion_caracteristicas ca ON ca.id = el.caracteristica_id
    INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
    INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
    WHERE $whereEv
    GROUP BY a.id, a.codigo, a.nombre, a.orden_visual
    ORDER BY a.orden_visual ASC, a.codigo ASC
", $typesEv, $paramsEv);




$caracteristicasCriticas = fetchAllRows($dbAcreditacion, "
    SELECT
        ca.id,
        ca.codigo,
        ca.nombre,
        ca.umbral_texto,
        COUNT(r.id) AS resultados,
        SUM(CASE WHEN r.estado = 'cumple' THEN 1 ELSE 0 END) AS cumple,
        SUM(CASE WHEN r.estado = 'no_cumple' THEN 1 ELSE 0 END) AS no_cumple,
        COUNT(DISTINCT ev.establecimiento_id) AS establecimientos_afectados
    FROM acreditacion_resultados r
    INNER JOIN acreditacion_evaluaciones ev ON ev.id = r.evaluacion_id
    INNER JOIN acreditacion_elementos el ON el.id = r.elemento_id
    INNER JOIN acreditacion_caracteristicas ca ON ca.id = el.caracteristica_id
    WHERE $whereEv
    GROUP BY ca.id, ca.codigo, ca.nombre, ca.umbral_texto
    HAVING no_cumple > 0
    ORDER BY no_cumple DESC, resultados DESC
    LIMIT 10
", $typesEv, $paramsEv);




$planesSeguimiento = [];
if ($tienePlanes) {
    $planesSeguimiento = fetchAllRows($dbAcreditacion, "
        SELECT
            pm.*,
            ev.nombre AS evaluacion_nombre,
            ev.establecimiento_id,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            el.codigo AS elemento_codigo,
            pv.nombre AS punto_nombre
        FROM acreditacion_planes_mejora pm
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = pm.evaluacion_id
        LEFT JOIN acreditacion_caracteristicas ca ON ca.id = pm.caracteristica_id
        LEFT JOIN acreditacion_elementos el ON el.id = pm.elemento_id
        LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = pm.punto_verificacion_id
        WHERE $whereEv
          AND pm.estado NOT IN ('cerrado','cumplido','cancelado')
        ORDER BY
            CASE WHEN pm.fecha_compromiso < CURDATE() THEN 0 ELSE 1 END,
            pm.fecha_compromiso ASC,
            pm.id DESC
        LIMIT 10
    ", $typesEv, $paramsEv);
}

$documentosRevision = [];
if ($tieneEvidencias && $tieneEvidenciaEstadoRev) {
    $whereDocs = [$whereEv, "evd.estado_revision IN ('en_revision', 'rechazado')"];
    $typesDocs = $typesEv;
    $paramsDocs = $paramsEv;
    if ($tieneEvidenciaEliminado) {
        $whereDocs[] = 'evd.eliminado = 0';
    }
    if ($tieneEvidenciaVersionActual) {
        $whereDocs[] = 'evd.es_version_actual = 1';
    }

    $documentosRevision = fetchAllRows($dbAcreditacion, "
        SELECT
            evd.id,
            evd.evaluacion_id,
            evd.nombre_archivo,
            evd.ruta_archivo,
            evd.estado_revision,
            evd.fecha_subida,
            evd.observacion_revision,
            evd.subido_por,
            ev.nombre AS evaluacion_nombre,
            ev.establecimiento_id,
            ca.codigo AS caracteristica_codigo,
            el.codigo AS elemento_codigo
        FROM acreditacion_evidencias evd
        INNER JOIN acreditacion_evaluaciones ev ON ev.id = evd.evaluacion_id
        LEFT JOIN acreditacion_caracteristicas ca ON ca.id = evd.caracteristica_id
        LEFT JOIN acreditacion_elementos el ON el.id = evd.elemento_id
        WHERE " . implode(' AND ', $whereDocs) . "
        ORDER BY
            CASE WHEN evd.estado_revision = 'rechazado' THEN 0 ELSE 1 END,
            evd.fecha_subida DESC,
            evd.id DESC
        LIMIT 10
    ", $typesDocs, $paramsDocs);
}

$evaluacionesRecientes = fetchAllRows($dbAcreditacion, "
    SELECT
        ev.id,
        ev.nombre,
        ev.fecha_inicio,
        ev.estado,
        ev.establecimiento_id,
        p.nombre AS pauta_nombre,
        p.version AS pauta_version
    FROM acreditacion_evaluaciones ev
    INNER JOIN acreditacion_pautas p ON p.id = ev.pauta_id
    WHERE $whereEv
    ORDER BY ev.id DESC
    LIMIT 10
", $typesEv, $paramsEv);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --aps-bg: #f4f7fb;
            --aps-card: #ffffff;
            --aps-border: #e6ebf2;
            --aps-text: #0f172a;
            --aps-muted: #64748b;
            --aps-blue: #0d6efd;
            --aps-green: #198754;
            --aps-yellow: #f59f00;
            --aps-red: #dc3545;
            --aps-dark: #0b132b;
            --aps-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
            --aps-radius: 18px;
        }

        body {
            background: var(--aps-bg);
            color: var(--aps-text);
        }

        .page-card,
        .panel-card,
        .kpi-card,
        .table-card {
            border: 1px solid rgba(226, 232, 240, .92);
            border-radius: var(--aps-radius);
            box-shadow: var(--aps-shadow);
            background: var(--aps-card);
        }

        .hero-dashboard {
            background: radial-gradient(circle at right top, rgba(13,110,253,.35), transparent 35%), linear-gradient(135deg, #0b132b 0%, #172554 55%, #1e293b 100%);
            color: #fff;
            border-radius: 22px;
            padding: 1.35rem 1.5rem;
            position: relative;
            overflow: hidden;
            box-shadow: 0 18px 38px rgba(15,23,42,.14);
        }

        .hero-dashboard::after {
            content: '';
            position: absolute;
            right: -40px;
            bottom: -60px;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: rgba(255, 204, 0, .16);
        }

        .section-label {
            font-size: .76rem;
            text-transform: uppercase;
            letter-spacing: .055rem;
            color: var(--aps-muted);
            font-weight: 900;
        }

        .hero-dashboard .section-label {
            color: rgba(255,255,255,.74);
        }

        .form-label {
            font-size: .78rem;
            font-weight: 800;
            color: #475569;
        }

        .kpi-card {
            min-height: 118px;
            overflow: hidden;
            position: relative;
        }

        .kpi-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 5px;
            background: var(--kpi-color, var(--aps-blue));
        }

        .kpi-title {
            font-size: .79rem;
            color: var(--aps-muted);
            font-weight: 800;
        }

        .kpi-value {
            font-size: 1.85rem;
            line-height: 1;
            font-weight: 950;
        }

        .kpi-icon {
            width: 40px;
            height: 40px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: color-mix(in srgb, var(--kpi-color, #0d6efd) 12%, white);
            color: var(--kpi-color, #0d6efd);
            font-size: 1.15rem;
        }

        .chip-soft {
            display: inline-flex;
            align-items: center;
            gap: .25rem;
            padding: .25rem .55rem;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-size: .75rem;
            font-weight: 800;
        }

        .code-chip {
            display: inline-flex;
            align-items: center;
            padding: .18rem .48rem;
            border-radius: 999px;
            background: #eef2f7;
            color: #334155;
            font-size: .72rem;
            font-weight: 900;
        }

        .progress-soft {
            height: .65rem;
            border-radius: 999px;
            background: #e9eef6;
        }

        .progress-soft .progress-bar {
            border-radius: 999px;
        }

        .table-modern {
            margin-bottom: 0;
        }

        .table-modern thead th {
            color: #64748b;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .04rem;
            border-bottom: 1px solid #e2e8f0;
            font-weight: 900;
        }

        .table-modern tbody td {
            vertical-align: middle;
            border-color: #eef2f7;
            font-size: .9rem;
        }

        .list-card {
            border: 1px solid #e6ebf2;
            border-radius: 16px;
            padding: .9rem;
            background: #fff;
        }

        .list-card.vencido {
            border-left: 5px solid var(--aps-red);
            background: #fff7f7;
        }

        .list-card.revision {
            border-left: 5px solid var(--aps-yellow);
        }

        .list-card.rechazado {
            border-left: 5px solid var(--aps-red);
        }

        .empty-box {
            border: 1px dashed #cbd5e1;
            border-radius: 16px;
            padding: 1.5rem;
            color: #64748b;
            text-align: center;
            background: #fbfdff;
        }

        .filter-box {
            border-radius: 18px;
            background: #fff;
            border: 1px solid #e6ebf2;
            box-shadow: var(--aps-shadow);
        }

        @media (max-width: 991.98px) {
            .hero-dashboard {
                padding: 1.1rem;
            }
            .kpi-value {
                font-size: 1.55rem;
            }
            .table-responsive {
                border-radius: 16px;
            }
        }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="container-fluid px-0">

    <div class="hero-dashboard mb-4">
        <div class="position-relative" style="z-index:2;">
            <div class="section-label mb-1">Acreditación / Dashboard</div>
            <h1 class="h3 fw-bold mb-1">Panel Ejecutivo de Acreditación</h1>
            <p class="mb-0 opacity-75">
                Seguimiento multicentro de cumplimiento, evidencias, brechas y planes de mejora.
            </p>
        </div>
        <div class="position-relative d-none d-lg-flex gap-2" style="z-index:2;">
            <a href="AcreditacionEvaluacion.php" class="btn btn-light rounded-3 fw-semibold">
                <i class="bi bi-ui-checks-grid me-1"></i>Evaluaciones
            </a>
            <a href="AcreditacionDocumentos.php" class="btn btn-outline-light rounded-3 fw-semibold">
                <i class="bi bi-folder2-open me-1"></i>Evidencias
            </a>
            <a href="AcreditacionPlanes.php" class="btn btn-outline-light rounded-3 fw-semibold">
                <i class="bi bi-clipboard2-pulse me-1"></i>Planes
            </a>
        </div>
    </div>

    <div class="filter-box p-3 p-lg-4 mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4 col-xl-3">
                <label class="form-label">Pauta</label>
                <select name="pauta_id" class="form-select rounded-3">
                    <option value="0">Todas las pautas</option>
                    <?php foreach ($pautas as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= $pauta_id === (int)$p['id'] ? 'selected' : '' ?>>
                            <?= h($p['nombre']) ?><?= !empty($p['version']) ? ' · ' . h($p['version']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-xl-3">
                <label class="form-label">Establecimiento</label>
                <select name="establecimiento_id" class="form-select rounded-3">
                    <option value="0">Todos los permitidos</option>
                    <?php foreach ($establecimientos as $est): ?>
                        <option value="<?= (int)$est['id'] ?>" <?= $establecimiento_id === (int)$est['id'] ? 'selected' : '' ?>>
                            <?= h($est['nombre_est']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-xl-2">
                <label class="form-label">Periodo</label>
                <select name="periodo" class="form-select rounded-3">
                    <option value="0" <?= $periodo === '0' ? 'selected' : '' ?>>Todo</option>
                    <option value="30" <?= $periodo === '30' ? 'selected' : '' ?>>Últimos 30 días</option>
                    <option value="90" <?= $periodo === '90' ? 'selected' : '' ?>>Últimos 90 días</option>
                    <option value="180" <?= $periodo === '180' ? 'selected' : '' ?>>Últimos 180 días</option>
                    <option value="365" <?= $periodo === '365' ? 'selected' : '' ?>>Último año</option>
                </select>
            </div>

            <div class="col-md-12 col-xl-4 d-flex gap-2 flex-wrap justify-content-xl-end">
                <button type="submit" class="btn btn-primary rounded-3">
                    <i class="bi bi-funnel me-2"></i>Aplicar filtros
                </button>
                <a href="AcreditacionDashboard.php" class="btn btn-outline-secondary rounded-3">
                    Limpiar
                </a>
            </div>
        </form>
    </div>

    <?php if (trim($mensaje_error) !== ''): ?>
        <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-4">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= h(trim($mensaje_error)) ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card" style="--kpi-color:#0d6efd;">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-title mb-2">Cumplimiento global</div>
                            <div class="kpi-value"><?= h((string)$kpis['cumplimiento']) ?>%</div>
                        </div>
                        <span class="kpi-icon"><i class="bi bi-graph-up-arrow"></i></span>
                    </div>
                    <div class="mt-3"><?= progressBar((float)$kpis['cumplimiento'], 'bg-primary') ?></div>
                    <div class="small text-muted mt-2">Cumple / Cumple + No cumple</div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card" style="--kpi-color:#dc3545;">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-title mb-2">Brechas No Cumple</div>
                            <div class="kpi-value text-danger"><?= numero($kpis['no_cumple']) ?></div>
                        </div>
                        <span class="kpi-icon"><i class="bi bi-exclamation-octagon"></i></span>
                    </div>
                    <div class="small text-muted mt-3">Sin plan activo: <strong class="text-danger"><?= numero($kpis['brechas_sin_plan']) ?></strong></div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card" style="--kpi-color:#f59f00;">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-title mb-2">Planes activos</div>
                            <div class="kpi-value text-warning"><?= numero($kpis['planes_pendientes'] + $kpis['planes_proceso'] + $kpis['planes_revision']) ?></div>
                        </div>
                        <span class="kpi-icon"><i class="bi bi-clipboard2-pulse"></i></span>
                    </div>
                    <div class="small text-muted mt-3">Vencidos: <strong class="text-danger"><?= numero($kpis['planes_vencidos']) ?></strong> · Cerrados: <strong class="text-success"><?= numero($kpis['planes_cerrados']) ?></strong></div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card kpi-card" style="--kpi-color:#198754;">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-title mb-2">Evidencias vigentes</div>
                            <div class="kpi-value text-success"><?= numero($kpis['evidencias_total']) ?></div>
                        </div>
                        <span class="kpi-icon"><i class="bi bi-folder-check"></i></span>
                    </div>
                    <div class="small text-muted mt-3">En revisión: <strong class="text-warning"><?= numero($kpis['evidencias_revision']) ?></strong> · Rechazadas: <strong class="text-danger"><?= numero($kpis['evidencias_rechazadas']) ?></strong></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#64748b;"><div class="card-body p-3"><div class="kpi-title">Evaluaciones</div><div class="kpi-value mt-2"><?= numero($kpis['evaluaciones']) ?></div></div></div>
        </div>
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#198754;"><div class="card-body p-3"><div class="kpi-title">Cumple</div><div class="kpi-value text-success mt-2"><?= numero($kpis['cumple']) ?></div></div></div>
        </div>
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#dc3545;"><div class="card-body p-3"><div class="kpi-title">No cumple</div><div class="kpi-value text-danger mt-2"><?= numero($kpis['no_cumple']) ?></div></div></div>
        </div>
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#94a3b8;"><div class="card-body p-3"><div class="kpi-title">No aplica</div><div class="kpi-value text-secondary mt-2"><?= numero($kpis['no_aplica']) ?></div></div></div>
        </div>
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#0d6efd;"><div class="card-body p-3"><div class="kpi-title">Planes total</div><div class="kpi-value text-primary mt-2"><?= numero($kpis['planes_total']) ?></div></div></div>
        </div>
        <div class="col-md-4 col-xl-2">
            <div class="card kpi-card" style="--kpi-color:#f59f00;"><div class="card-body p-3"><div class="kpi-title">Doc. revisión</div><div class="kpi-value text-warning mt-2"><?= numero($kpis['evidencias_revision']) ?></div></div></div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <h2 class="h5 fw-bold mb-1">Cumplimiento por Establecimiento</h2>
                            <p class="small text-muted mb-0">Comparativo multicentro según resultados registrados.</p>
                        </div>
                        <span class="chip-soft"><i class="bi bi-buildings"></i><?= count($porEstablecimiento) ?> centro(s)</span>
                    </div>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($porEstablecimiento)): ?>
                        <div class="empty-box"><i class="bi bi-bar-chart fs-2 d-block mb-2"></i>No hay datos suficientes para comparar establecimientos.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-modern align-middle">
                                <thead>
                                    <tr>
                                        <th>Establecimiento</th>
                                        <th class="text-center">Evaluaciones</th>
                                        <th>Cumplimiento</th>
                                        <th class="text-center">Brechas</th>
                                        <th class="text-center">Planes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($porEstablecimiento as $row): ?>
                                    <?php
                                        $idEst = (int)$row['establecimiento_id'];
                                        $cumple = (int)($row['cumple'] ?? 0);
                                        $noCumple = (int)($row['no_cumple'] ?? 0);
                                        $pct = porcentaje($cumple, $cumple + $noCumple);
                                        $planInfo = $planesPorEst[$idEst] ?? ['planes' => 0, 'vencidos' => 0, 'cerrados' => 0];
                                    ?>
                                    <tr>
                                        <td class="fw-bold"><?= h($mapEst[$idEst] ?? ('Establecimiento #' . $idEst)) ?></td>
                                        <td class="text-center"><?= numero((int)($row['evaluaciones'] ?? 0)) ?></td>
                                        <td style="min-width: 170px;">
                                            <div class="d-flex justify-content-between small mb-1"><span><?= h((string)$pct) ?>%</span><span class="text-muted"><?= numero($cumple) ?>/<?= numero($cumple + $noCumple) ?></span></div>
                                            <?= progressBar($pct, $pct >= 80 ? 'bg-success' : ($pct >= 50 ? 'bg-warning' : 'bg-danger')) ?>
                                        </td>
                                        <td class="text-center"><span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?= numero($noCumple) ?></span></td>
                                        <td class="text-center">
                                            <span class="chip-soft"><?= numero((int)($planInfo['planes'] ?? 0)) ?></span>
                                            <?php if ((int)($planInfo['vencidos'] ?? 0) > 0): ?>
                                                <span class="badge rounded-pill bg-danger ms-1"><?= numero((int)$planInfo['vencidos']) ?> venc.</span>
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
        </div>

        <div class="col-xl-5">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Cumplimiento por Ámbito</h2>
                    <p class="small text-muted mb-0">Avance por DP, CAL, GCL, AOC, RH u otros ámbitos cargados.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($porAmbito)): ?>
                        <div class="empty-box"><i class="bi bi-diagram-3 fs-2 d-block mb-2"></i>No hay resultados por ámbito.</div>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($porAmbito as $amb): ?>
                                <?php
                                    $cumple = (int)($amb['cumple'] ?? 0);
                                    $noCumple = (int)($amb['no_cumple'] ?? 0);
                                    $pct = porcentaje($cumple, $cumple + $noCumple);
                                ?>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <div>
                                            <span class="code-chip me-1"><?= h($amb['ambito_codigo']) ?></span>
                                            <span class="fw-bold"><?= h(nombreCorto($amb['ambito_nombre'], 42)) ?></span>
                                        </div>
                                        <span class="fw-bold"><?= h((string)$pct) ?>%</span>
                                    </div>
                                    <?= progressBar($pct, $pct >= 80 ? 'bg-success' : ($pct >= 50 ? 'bg-warning' : 'bg-danger')) ?>
                                    <div class="small text-muted mt-1">Cumple <?= numero($cumple) ?> · No cumple <?= numero($noCumple) ?> · No aplica <?= numero((int)($amb['no_aplica'] ?? 0)) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Características Críticas</h2>
                    <p class="small text-muted mb-0">Características con mayor cantidad de resultados No cumple.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($caracteristicasCriticas)): ?>
                        <div class="empty-box"><i class="bi bi-check2-circle fs-2 d-block mb-2"></i>No hay características críticas registradas.</div>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($caracteristicasCriticas as $c): ?>
                                <?php
                                    $cumple = (int)($c['cumple'] ?? 0);
                                    $noCumple = (int)($c['no_cumple'] ?? 0);
                                    $pct = porcentaje($cumple, $cumple + $noCumple);
                                ?>
                                <div class="list-card">
                                    <div class="d-flex justify-content-between gap-3">
                                        <div>
                                            <div class="mb-1"><span class="code-chip"><?= h($c['codigo']) ?></span></div>
                                            <div class="fw-bold"><?= h($c['nombre']) ?></div>
                                            <div class="small text-muted mt-1">
                                                No cumple: <strong class="text-danger"><?= numero($noCumple) ?></strong>
                                                · Establecimientos afectados: <?= numero((int)($c['establecimientos_afectados'] ?? 0)) ?>
                                                <?php if (!empty($c['umbral_texto'])): ?> · Umbral: <?= h($c['umbral_texto']) ?><?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="text-end" style="min-width: 90px;">
                                            <div class="fw-bold <?= $pct >= 80 ? 'text-success' : ($pct >= 50 ? 'text-warning' : 'text-danger') ?>"><?= h((string)$pct) ?>%</div>
                                            <div class="small text-muted">avance</div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Planes Pendientes / Vencidos</h2>
                    <p class="small text-muted mb-0">Acciones correctivas que requieren seguimiento.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($planesSeguimiento)): ?>
                        <div class="empty-box"><i class="bi bi-clipboard-check fs-2 d-block mb-2"></i>No hay planes activos pendientes de seguimiento.</div>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($planesSeguimiento as $pl): ?>
                                <?php
                                    $estadoPlan = (string)($pl['estado'] ?? 'pendiente');
                                    $vencido = !in_array($estadoPlan, ['cerrado','cumplido','cancelado'], true) && !empty($pl['fecha_compromiso']) && strtotime($pl['fecha_compromiso']) < strtotime(date('Y-m-d'));
                                    $responsable = !empty($pl['responsable_id']) ? ($mapUsuarios[(int)$pl['responsable_id']] ?? 'Sin nombre') : 'Sin asignar';
                                ?>
                                <div class="list-card <?= $vencido ? 'vencido' : '' ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                        <div>
                                            <div class="d-flex gap-2 flex-wrap mb-2">
                                                <?= badgeEstadoPlan($estadoPlan, $pl['fecha_compromiso'] ?? null) ?>
                                                <?php if (!empty($pl['caracteristica_codigo'])): ?><span class="code-chip"><?= h($pl['caracteristica_codigo']) ?></span><?php endif; ?>
                                            </div>
                                            <div class="fw-bold"><?= h(nombreCorto($pl['accion_mejora'] ?? $pl['titulo'] ?? 'Plan sin título', 95)) ?></div>
                                            <div class="small text-muted mt-1">
                                                <?= h($mapEst[(int)$pl['establecimiento_id']] ?? 'Sin establecimiento') ?> · Compromiso: <?= h(fechaCorta($pl['fecha_compromiso'] ?? null)) ?> · Responsable: <?= h($responsable) ?>
                                            </div>
                                            <?php if (!empty($pl['punto_nombre'])): ?><div class="small text-muted">Punto: <?= h(nombreCorto($pl['punto_nombre'], 90)) ?></div><?php endif; ?>
                                        </div>
                                        <a href="AcreditacionPlanes.php?evaluacion_id=<?= (int)$pl['evaluacion_id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">Ver</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Documentos en Revisión / Rechazados</h2>
                    <p class="small text-muted mb-0">Evidencias vigentes que requieren aprobación o corrección.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($documentosRevision)): ?>
                        <div class="empty-box"><i class="bi bi-folder-check fs-2 d-block mb-2"></i>No hay documentos pendientes de revisión.</div>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($documentosRevision as $doc): ?>
                                <?php $estadoDoc = (string)($doc['estado_revision'] ?? ''); ?>
                                <div class="list-card <?= $estadoDoc === 'rechazado' ? 'rechazado' : 'revision' ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                        <div class="min-w-0">
                                            <div class="d-flex gap-2 flex-wrap mb-2">
                                                <?= badgeEstadoRevision($estadoDoc) ?>
                                                <?php if (!empty($doc['caracteristica_codigo'])): ?><span class="code-chip"><?= h($doc['caracteristica_codigo']) ?></span><?php endif; ?>
                                                <?php if (!empty($doc['elemento_codigo'])): ?><span class="code-chip"><?= h($doc['elemento_codigo']) ?></span><?php endif; ?>
                                            </div>
                                            <div class="fw-bold text-truncate"><?= h($doc['nombre_archivo']) ?></div>
                                            <div class="small text-muted mt-1">
                                                <?= h($mapEst[(int)$doc['establecimiento_id']] ?? 'Sin establecimiento') ?> · <?= h($doc['evaluacion_nombre']) ?> · <?= h(fechaHoraCorta($doc['fecha_subida'] ?? null)) ?>
                                            </div>
                                            <?php if (!empty($doc['observacion_revision'])): ?>
                                                <div class="small text-danger mt-1"><?= h(nombreCorto($doc['observacion_revision'], 120)) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <a href="AcreditacionDocumentos.php?evaluacion_id=<?= (int)$doc['evaluacion_id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">Gestionar</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card panel-card h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Evaluaciones Recientes</h2>
                    <p class="small text-muted mb-0">Últimas evaluaciones registradas dentro del filtro actual.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($evaluacionesRecientes)): ?>
                        <div class="empty-box"><i class="bi bi-ui-checks fs-2 d-block mb-2"></i>No hay evaluaciones para mostrar.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-modern align-middle">
                                <thead>
                                    <tr>
                                        <th>Evaluación</th>
                                        <th>Establecimiento</th>
                                        <th>Estado</th>
                                        <th>Fecha</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($evaluacionesRecientes as $evr): ?>
                                    <tr>
                                        <td class="fw-bold"><?= h(nombreCorto($evr['nombre'], 40)) ?><div class="small text-muted"><?= h(nombreCorto($evr['pauta_nombre'], 45)) ?></div></td>
                                        <td><?= h($mapEst[(int)$evr['establecimiento_id']] ?? 'Sin establecimiento') ?></td>
                                        <td><?= badgeEstadoEvaluacion((string)$evr['estado']) ?></td>
                                        <td><?= h(fechaCorta($evr['fecha_inicio'] ?? null)) ?></td>
                                        <td class="text-end"><a href="AcreditacionEvaluacion.php?evaluacion_id=<?= (int)$evr['id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">Ver</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
