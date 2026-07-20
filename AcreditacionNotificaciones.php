<?php













if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';
require_once 'acreditacion_notificaciones_helper.php';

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
$rol_sesion        = (int)($_SESSION['tipos_roles'] ?? 0);
$esAdministrador   = ($rol_sesion === 1);

$puedeEntrarModulo = $esAdministrador
    || usuarioTienePermiso('Acreditación')
    || usuarioTienePermiso('Acreditación', 'Notificaciones')
    || usuarioTienePermiso('Acreditación', 'Ver Alertas');

$puedeVerTodas = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Ver Todas las Notificaciones')
    || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');

$puedeMarcarLeida = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Marcar Notificación Leída')
    || usuarioTienePermiso('Acreditación', 'Notificaciones');

$puedeConfigurarAlertas = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Configurar Alertas');

$puedeEjecutarAlertas = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Configurar Alertas');

if (!$puedeEntrarModulo) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje_exito = '';
$mensaje_error = '';

function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function limpiar($valor): string
{
    return trim((string)$valor);
}

function entero($valor, int $default = 0): int
{
    return is_numeric($valor) ? (int)$valor : $default;
}

function validarCsrf(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function existeTablaLocal(mysqli $db, string $tabla): bool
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

function existeColumnaLocal(mysqli $db, string $tabla, string $columna): bool
{
    if (
        !preg_match('/^[a-zA-Z0-9_]+$/', $tabla) ||
        !preg_match('/^[a-zA-Z0-9_]+$/', $columna)
    ) {
        return false;
    }

    $sql = "
        SELECT COUNT(*) AS total
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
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

function obtenerColumnaDisponibleLocal(mysqli $db, string $tabla, array $posibles): ?string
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

function fechaHumana(?string $fecha): string
{
    if (empty($fecha)) {
        return 'Sin fecha';
    }

    $ts = strtotime($fecha);
    if ($ts === false) {
        return 'Sin fecha';
    }

    return date('d-m-Y H:i', $ts);
}

function badgePrioridad(string $prioridad): string
{
    $prioridad = strtolower($prioridad);
    $map = [
        'critica' => ['bg-danger', 'Crítica', 'bi-exclamation-octagon-fill'],
        'alta'    => ['bg-warning text-dark', 'Alta', 'bi-exclamation-triangle-fill'],
        'media'   => ['bg-primary', 'Media', 'bi-info-circle-fill'],
        'baja'    => ['bg-secondary', 'Baja', 'bi-dot'],
    ];

    [$class, $texto, $icono] = $map[$prioridad] ?? $map['media'];
    return '<span class="badge rounded-pill ' . $class . '"><i class="bi ' . $icono . ' me-1"></i>' . $texto . '</span>';
}

function badgeEstadoNotif(string $estado): string
{
    $estado = strtolower($estado);
    return match ($estado) {
        'pendiente' => '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Pendiente</span>',
        'leida'     => '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Leída</span>',
        'archivada' => '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Archivada</span>',
        default     => '<span class="badge rounded-pill bg-light text-dark border">Sin estado</span>',
    };
}

function iconoTipoNotif(string $tipo): string
{
    $tipo = strtoupper($tipo);

    if (str_contains($tipo, 'PLAN_VENCIDO')) return 'bi-calendar-x text-danger';
    if (str_contains($tipo, 'PLAN_PROXIMO')) return 'bi-calendar-event text-warning';
    if (str_contains($tipo, 'EVIDENCIA_RECHAZADA')) return 'bi-file-earmark-x text-danger';
    if (str_contains($tipo, 'EVIDENCIA')) return 'bi-file-earmark-check text-primary';
    if (str_contains($tipo, 'BRECHA')) return 'bi-exclamation-diamond text-danger';
    if (str_contains($tipo, 'UMBRAL')) return 'bi-graph-down-arrow text-warning';
    if (str_contains($tipo, 'EVALUACION')) return 'bi-ui-checks-grid text-primary';

    return 'bi-bell text-primary';
}

function sqlWhereAccesoNotificaciones(
    bool $verTodas,
    int $usuario_id,
    array $establecimientosPermitidos,
    array &$where,
    string &$types,
    array &$params
): void {
    if ($verTodas) {
        return;
    }

    $usuario_id = max(0, $usuario_id);
    $establecimientosPermitidos = array_values(array_unique(array_filter(array_map('intval', $establecimientosPermitidos))));

    if (!empty($establecimientosPermitidos)) {
        $placeholders = implode(',', array_fill(0, count($establecimientosPermitidos), '?'));
        $where[] = "(n.usuario_id = ? OR n.usuario_id IS NULL OR n.establecimiento_id IN ($placeholders))";
        $types .= 'i' . str_repeat('i', count($establecimientosPermitidos));
        $params[] = $usuario_id;
        foreach ($establecimientosPermitidos as $id) {
            $params[] = $id;
        }
    } else {
        $where[] = "(n.usuario_id = ? OR n.usuario_id IS NULL)";
        $types .= 'i';
        $params[] = $usuario_id;
    }
}

function queryScalarNotificaciones(mysqli $db, string $sql, string $types = '', array $params = []): int
{
    if ($types !== '') {
        if (!$stmt = $db->prepare($sql)) {
            return 0;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return (int)($row['total'] ?? 0);
    }

    $res = $db->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return (int)($row['total'] ?? 0);
}




$tieneTablaNotificaciones = existeTablaLocal($dbAcreditacion, 'acreditacion_notificaciones');
$tieneTablaConfigAlertas  = existeTablaLocal($dbAcreditacion, 'acreditacion_config_alertas');




$accesoTodosEstablecimientos = !empty($_SESSION['acceso_todos_establecimientos'])
    || $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos')
    || usuarioTienePermiso('Acreditación', 'Ver Todas las Notificaciones');

$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];
$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));

if (!$accesoTodosEstablecimientos && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0 && existeTablaLocal($dbPrincipal, 'usuario_establecimiento')) {
    $idsBackup = [];
    $sqlBackup = "SELECT establecimiento_id FROM usuario_establecimiento WHERE usuario_id = ?";
    if ($stmt = $dbPrincipal->prepare($sqlBackup)) {
        $stmt->bind_param('i', $usuario_id_sesion);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $idEst = (int)($row['establecimiento_id'] ?? 0);
            if ($idEst > 0) {
                $idsBackup[] = $idEst;
            }
        }
        $stmt->close();
    }

    if (!empty($idsBackup)) {
        $idsEstablecimientosSesion = array_values(array_unique($idsBackup));
        $_SESSION['establecimientos_permitidos_ids'] = $idsEstablecimientosSesion;
        $_SESSION['ubicaciones_ids'] = $idsEstablecimientosSesion;
    }
}

$verTodasNotificaciones = $puedeVerTodas || $accesoTodosEstablecimientos;




$colEstablecimiento = obtenerColumnaDisponibleLocal($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colUsuario = obtenerColumnaDisponibleLocal($dbPrincipal, 'usuarios', ['nombre_cuenta', 'nombre', 'nombres', 'usuario', 'run', 'email']);

$mapEstablecimientos = [];
$establecimientosFiltro = [];

if ($colEstablecimiento !== null) {
    $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est FROM establecimientos";
    if (existeColumnaLocal($dbPrincipal, 'establecimientos', 'estado')) {
        $sqlEst .= " WHERE estado = 1";
    }
    $sqlEst .= " ORDER BY `$colEstablecimiento` ASC";

    $resEst = $dbPrincipal->query($sqlEst);
    if ($resEst) {
        while ($row = $resEst->fetch_assoc()) {
            $id = (int)$row['id'];
            $nombre = (string)$row['nombre_est'];
            $mapEstablecimientos[$id] = $nombre;

            if ($verTodasNotificaciones || in_array($id, $idsEstablecimientosSesion, true)) {
                $establecimientosFiltro[] = ['id' => $id, 'nombre' => $nombre];
            }
        }
    }
}

$mapUsuarios = [];
if ($colUsuario !== null) {
    $resUsr = $dbPrincipal->query("SELECT id, `$colUsuario` AS nombre_usuario FROM usuarios ORDER BY `$colUsuario` ASC");
    if ($resUsr) {
        while ($row = $resUsr->fetch_assoc()) {
            $mapUsuarios[(int)$row['id']] = (string)$row['nombre_usuario'];
        }
    }
}




if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $accion = limpiar($_POST['accion']);

    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido.';
    } elseif (!$tieneTablaNotificaciones) {
        $mensaje_error = 'No existe la tabla acreditacion_notificaciones.';
    } elseif ($accion === 'marcar_leida') {
        if (!$puedeMarcarLeida) {
            $mensaje_error = 'No tienes permiso para marcar notificaciones como leídas.';
        } else {
            $id = entero($_POST['notificacion_id'] ?? 0);
            if (marcarNotificacionAcreditacionLeida($dbAcreditacion, $id, $usuario_id_sesion, $verTodasNotificaciones)) {
                $mensaje_exito = 'Notificación marcada como leída.';
            } else {
                $mensaje_error = 'No fue posible marcar la notificación como leída.';
            }
        }
    } elseif ($accion === 'archivar') {
        if (!$puedeMarcarLeida) {
            $mensaje_error = 'No tienes permiso para archivar notificaciones.';
        } else {
            $id = entero($_POST['notificacion_id'] ?? 0);
            if (archivarNotificacionAcreditacion($dbAcreditacion, $id, $usuario_id_sesion, $verTodasNotificaciones)) {
                $mensaje_exito = 'Notificación archivada correctamente.';
            } else {
                $mensaje_error = 'No fue posible archivar la notificación.';
            }
        }
    } elseif ($accion === 'marcar_todas_leidas') {
        if (!$puedeMarcarLeida) {
            $mensaje_error = 'No tienes permiso para marcar notificaciones como leídas.';
        } else {
            $afectadas = marcarTodasNotificacionesAcreditacionLeidas($dbAcreditacion, $usuario_id_sesion, $verTodasNotificaciones, $idsEstablecimientosSesion);
            $mensaje_exito = 'Notificaciones marcadas como leídas: ' . $afectadas . '.';
        }
    } elseif ($accion === 'ejecutar_alertas') {
        if (!$puedeEjecutarAlertas) {
            $mensaje_error = 'No tienes permiso para ejecutar alertas automáticas.';
        } else {
            $resultadoAlertas = ejecutarAlertasAutomaticasAcreditacion($dbAcreditacion, $usuario_id_sesion);
            $mensaje_exito = 'Alertas automáticas ejecutadas. Total generadas: ' . (int)$resultadoAlertas['total'] . '.';
        }
    } elseif ($accion === 'guardar_config_alertas') {
        if (!$puedeConfigurarAlertas || !$tieneTablaConfigAlertas) {
            $mensaje_error = 'No tienes permiso para configurar alertas o la tabla no existe.';
        } else {
            $ids = $_POST['config_id'] ?? [];
            $prioridades = $_POST['prioridad'] ?? [];
            $dias = $_POST['dias_antes_vencimiento'] ?? [];
            $activos = $_POST['activo'] ?? [];
            $internas = $_POST['notificacion_interna'] ?? [];
            $correos = $_POST['enviar_correo'] ?? [];

            $actualizadas = 0;
            foreach ($ids as $idRaw) {
                $id = entero($idRaw);
                if ($id <= 0) continue;

                $activo = isset($activos[$id]) ? 1 : 0;
                $notificacionInterna = isset($internas[$id]) ? 1 : 0;
                $enviarCorreo = isset($correos[$id]) ? 1 : 0;
                $prioridad = acredNotifPrioridadValida($prioridades[$id] ?? 'media');
                $diasAntes = isset($dias[$id]) && $dias[$id] !== '' ? max(0, min(120, entero($dias[$id]))) : null;

                $sql = "UPDATE acreditacion_config_alertas
                        SET activo = ?, dias_antes_vencimiento = ?, enviar_correo = ?, notificacion_interna = ?, prioridad = ?, updated_at = NOW()
                        WHERE id = ?";

                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('iiiisi', $activo, $diasAntes, $enviarCorreo, $notificacionInterna, $prioridad, $id);
                    if ($stmt->execute()) {
                        $actualizadas++;
                    }
                    $stmt->close();
                }
            }

            acredNotifAuditar($dbAcreditacion, $usuario_id_sesion, 'guardar_config_alertas', 'acreditacion_config_alertas', null, 'Configuraciones actualizadas: ' . $actualizadas);
            $mensaje_exito = 'Configuración de alertas actualizada. Registros modificados: ' . $actualizadas . '.';
        }
    }
}




$f_estado = limpiar($_GET['estado'] ?? 'pendiente');
if (!in_array($f_estado, ['pendiente', 'leida', 'archivada', 'todas'], true)) {
    $f_estado = 'pendiente';
}

$f_prioridad = limpiar($_GET['prioridad'] ?? '');
if (!in_array($f_prioridad, ['', 'critica', 'alta', 'media', 'baja'], true)) {
    $f_prioridad = '';
}

$f_tipo = limpiar($_GET['tipo'] ?? '');
$f_modulo = limpiar($_GET['modulo'] ?? '');
$f_establecimiento = entero($_GET['establecimiento_id'] ?? 0);
$f_desde = limpiar($_GET['desde'] ?? '');
$f_hasta = limpiar($_GET['hasta'] ?? '');
$f_q = limpiar($_GET['q'] ?? '');
$page = max(1, entero($_GET['page'] ?? 1, 1));
$limit = 15;
$offset = ($page - 1) * $limit;




$notificaciones = [];
$totalFiltrado = 0;
$totalPendientes = 0;
$totalCriticas = 0;
$totalAltas = 0;
$totalLeidas = 0;
$totalArchivadas = 0;
$tiposDisponibles = [];
$modulosDisponibles = [];

if ($tieneTablaNotificaciones) {
     
    $baseWhereAcceso = [];
    $baseTypes = '';
    $baseParams = [];
    sqlWhereAccesoNotificaciones($verTodasNotificaciones, $usuario_id_sesion, $idsEstablecimientosSesion, $baseWhereAcceso, $baseTypes, $baseParams);
    $whereAccesoSql = !empty($baseWhereAcceso) ? 'WHERE ' . implode(' AND ', $baseWhereAcceso) : '';

    $totalPendientes = queryScalarNotificaciones($dbAcreditacion, "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereAccesoSql " . ($whereAccesoSql ? "AND" : "WHERE") . " n.estado = 'pendiente'", $baseTypes, $baseParams);
    $totalCriticas = queryScalarNotificaciones($dbAcreditacion, "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereAccesoSql " . ($whereAccesoSql ? "AND" : "WHERE") . " n.estado = 'pendiente' AND n.prioridad = 'critica'", $baseTypes, $baseParams);
    $totalAltas = queryScalarNotificaciones($dbAcreditacion, "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereAccesoSql " . ($whereAccesoSql ? "AND" : "WHERE") . " n.estado = 'pendiente' AND n.prioridad = 'alta'", $baseTypes, $baseParams);
    $totalLeidas = queryScalarNotificaciones($dbAcreditacion, "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereAccesoSql " . ($whereAccesoSql ? "AND" : "WHERE") . " n.estado = 'leida'", $baseTypes, $baseParams);
    $totalArchivadas = queryScalarNotificaciones($dbAcreditacion, "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereAccesoSql " . ($whereAccesoSql ? "AND" : "WHERE") . " n.estado = 'archivada'", $baseTypes, $baseParams);

     
    $resTipos = $dbAcreditacion->query("SELECT DISTINCT tipo FROM acreditacion_notificaciones WHERE tipo IS NOT NULL AND tipo <> '' ORDER BY tipo ASC");
    if ($resTipos) {
        while ($row = $resTipos->fetch_assoc()) {
            $tiposDisponibles[] = $row['tipo'];
        }
    }

    $resMod = $dbAcreditacion->query("SELECT DISTINCT modulo FROM acreditacion_notificaciones WHERE modulo IS NOT NULL AND modulo <> '' ORDER BY modulo ASC");
    if ($resMod) {
        while ($row = $resMod->fetch_assoc()) {
            $modulosDisponibles[] = $row['modulo'];
        }
    }

    $where = [];
    $types = '';
    $params = [];

    sqlWhereAccesoNotificaciones($verTodasNotificaciones, $usuario_id_sesion, $idsEstablecimientosSesion, $where, $types, $params);

    if ($f_estado !== 'todas') {
        $where[] = 'n.estado = ?';
        $types .= 's';
        $params[] = $f_estado;
    }

    if ($f_prioridad !== '') {
        $where[] = 'n.prioridad = ?';
        $types .= 's';
        $params[] = $f_prioridad;
    }

    if ($f_tipo !== '') {
        $where[] = 'n.tipo = ?';
        $types .= 's';
        $params[] = $f_tipo;
    }

    if ($f_modulo !== '') {
        $where[] = 'n.modulo = ?';
        $types .= 's';
        $params[] = $f_modulo;
    }

    if ($f_establecimiento > 0) {
        if ($verTodasNotificaciones || in_array($f_establecimiento, $idsEstablecimientosSesion, true)) {
            $where[] = 'n.establecimiento_id = ?';
            $types .= 'i';
            $params[] = $f_establecimiento;
        }
    }

    if ($f_desde !== '') {
        $tsDesde = strtotime($f_desde . ' 00:00:00');
        if ($tsDesde !== false) {
            $where[] = 'n.created_at >= ?';
            $types .= 's';
            $params[] = date('Y-m-d 00:00:00', $tsDesde);
        }
    }

    if ($f_hasta !== '') {
        $tsHasta = strtotime($f_hasta . ' 23:59:59');
        if ($tsHasta !== false) {
            $where[] = 'n.created_at <= ?';
            $types .= 's';
            $params[] = date('Y-m-d 23:59:59', $tsHasta);
        }
    }

    if ($f_q !== '') {
        $where[] = '(n.titulo LIKE ? OR n.mensaje LIKE ? OR n.tipo LIKE ? OR n.modulo LIKE ?)';
        $types .= 'ssss';
        $like = '%' . $f_q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $sqlCount = "SELECT COUNT(*) AS total FROM acreditacion_notificaciones n $whereSql";
    $totalFiltrado = queryScalarNotificaciones($dbAcreditacion, $sqlCount, $types, $params);

    $sql = "SELECT n.*
            FROM acreditacion_notificaciones n
            $whereSql
            ORDER BY FIELD(n.prioridad,'critica','alta','media','baja'), n.created_at DESC
            LIMIT $limit OFFSET $offset";

    if ($types !== '') {
        if ($stmt = $dbAcreditacion->prepare($sql)) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            $notificaciones = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
        } else {
            $mensaje_error = 'No fue posible preparar la consulta de notificaciones: ' . $dbAcreditacion->error;
        }
    } else {
        $res = $dbAcreditacion->query($sql);
        $notificaciones = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }
}

$totalPaginas = max(1, (int)ceil($totalFiltrado / $limit));




$configAlertas = [];
if ($tieneTablaConfigAlertas) {
    $resCfg = $dbAcreditacion->query("SELECT * FROM acreditacion_config_alertas ORDER BY activo DESC, prioridad DESC, nombre ASC");
    if ($resCfg) {
        while ($row = $resCfg->fetch_assoc()) {
            $configAlertas[] = $row;
        }
    }
}

$queryBase = $_GET;
unset($queryBase['page']);
function urlPagina(array $base, int $page): string
{
    $base['page'] = $page;
    return 'AcreditacionNotificaciones.php?' . http_build_query($base);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Notificaciones</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --app-bg: #f4f7fb;
            --app-card: #ffffff;
            --app-border: #e5eaf2;
            --app-text: #111827;
            --app-muted: #64748b;
            --app-blue: #0d6efd;
            --app-yellow: #ffcc00;
            --radius-lg: 18px;
            --shadow-soft: 0 10px 24px rgba(15, 23, 42, 0.06);
        }

        body {
            background: var(--app-bg);
            color: var(--app-text);
        }

        .page-card, .panel-card, .notif-card, .kpi-card {
            border: 1px solid rgba(226, 232, 240, .95);
            border-radius: var(--radius-lg);
            background: var(--app-card);
            box-shadow: var(--shadow-soft);
        }

        .section-label {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .055rem;
            color: var(--app-muted);
            font-weight: 900;
        }

        .kpi-value {
            font-size: 1.75rem;
            line-height: 1;
            font-weight: 900;
        }

        .notif-card {
            transition: .18s ease;
        }

        .notif-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 30px rgba(15, 23, 42, .10);
        }

        .notif-card.prio-critica {
            border-left: 6px solid #dc3545;
        }

        .notif-card.prio-alta {
            border-left: 6px solid #ffc107;
        }

        .notif-card.prio-media {
            border-left: 6px solid #0d6efd;
        }

        .notif-card.prio-baja {
            border-left: 6px solid #6c757d;
        }

        .notif-icon {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            font-size: 1.25rem;
        }

        .filter-box label, .config-table label {
            font-size: .76rem;
            font-weight: 800;
        }

        .empty-state {
            border: 1px dashed #cbd5e1;
            border-radius: var(--radius-lg);
            background: #fbfdff;
        }

        .sticky-side {
            position: sticky;
            top: .85rem;
        }

        .table-config td, .table-config th {
            vertical-align: middle;
            font-size: .86rem;
        }

        @media (max-width: 1199.98px) {
            .sticky-side { position: relative; top: 0; }
        }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="container-fluid px-3 px-xl-4">
    <div class="card page-card mb-3">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Notificaciones y Alertas</div>
                    <h1 class="h3 fw-bold mb-1">Centro de Notificaciones</h1>
                    <p class="text-muted mb-0">Gestiona alertas de planes, evidencias, brechas y seguimiento del proceso de acreditación.</p>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                    <?php if ($puedeEjecutarAlertas && $tieneTablaNotificaciones): ?>
                        <form method="POST" class="form-ejecutar-alertas">
                            <input type="hidden" name="accion" value="ejecutar_alertas">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <button type="submit" class="btn btn-warning rounded-3 fw-bold">
                                <i class="bi bi-lightning-charge me-1"></i>Ejecutar alertas
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php if ($puedeMarcarLeida && $tieneTablaNotificaciones): ?>
                        <form method="POST" class="form-marcar-todas">
                            <input type="hidden" name="accion" value="marcar_todas_leidas">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <button type="submit" class="btn btn-outline-success rounded-3">
                                <i class="bi bi-check2-all me-1"></i>Marcar todas leídas
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($mensaje_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!$tieneTablaNotificaciones): ?>
        <div class="card panel-card">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold text-danger"><i class="bi bi-database-exclamation me-2"></i>Falta crear la tabla de notificaciones</h2>
                <p class="text-muted mb-3">Ejecuta el SQL de creación de <strong>acreditacion_notificaciones</strong> y <strong>acreditacion_config_alertas</strong> en la base <strong>cormupa_acreditacion_db</strong>.</p>
                <pre class="bg-dark text-white rounded-4 p-3 small mb-0" style="white-space: pre-wrap;">CREATE TABLE IF NOT EXISTS acreditacion_notificaciones (
    id INT(11) NOT NULL AUTO_INCREMENT,
    usuario_id INT(11) NULL,
    establecimiento_id INT(11) NULL,
    modulo VARCHAR(100) NOT NULL,
    tipo VARCHAR(100) NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    mensaje TEXT NOT NULL,
    prioridad ENUM('baja','media','alta','critica') NOT NULL DEFAULT 'media',
    estado ENUM('pendiente','leida','archivada') NOT NULL DEFAULT 'pendiente',
    tabla_referencia VARCHAR(100) NULL,
    registro_referencia_id INT(11) NULL,
    url_destino VARCHAR(500) NULL,
    fecha_programada DATETIME NULL,
    fecha_leida DATETIME NULL,
    creado_por INT(11) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_notif_usuario (usuario_id),
    INDEX idx_notif_establecimiento (establecimiento_id),
    INDEX idx_notif_estado (estado),
    INDEX idx_notif_prioridad (prioridad),
    INDEX idx_notif_tipo (tipo),
    INDEX idx_notif_fecha (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</pre>
            </div>
        </div>
    <?php else: ?>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Pendientes</div><div class="kpi-value text-danger"><?= (int)$totalPendientes ?></div></div></div>
        </div>
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Críticas</div><div class="kpi-value text-danger"><?= (int)$totalCriticas ?></div></div></div>
        </div>
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Altas</div><div class="kpi-value text-warning"><?= (int)$totalAltas ?></div></div></div>
        </div>
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Leídas</div><div class="kpi-value text-success"><?= (int)$totalLeidas ?></div></div></div>
        </div>
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Archivadas</div><div class="kpi-value text-secondary"><?= (int)$totalArchivadas ?></div></div></div>
        </div>
        <div class="col-6 col-xl-2">
            <div class="card kpi-card h-100"><div class="card-body text-center p-3"><div class="small text-muted">Filtro actual</div><div class="kpi-value text-primary"><?= (int)$totalFiltrado ?></div></div></div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-3">
            <div class="sticky-side d-grid gap-3">
                <div class="card panel-card filter-box">
                    <div class="card-header bg-white border-0 pt-3 px-3 pb-0">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-funnel me-1"></i>Filtros</h2>
                    </div>
                    <div class="card-body p-3">
                        <form method="GET" class="d-grid gap-3">
                            <div>
                                <label class="form-label">Estado</label>
                                <select name="estado" class="form-select rounded-3">
                                    <?php foreach (['pendiente'=>'Pendientes','leida'=>'Leídas','archivada'=>'Archivadas','todas'=>'Todas'] as $key => $txt): ?>
                                        <option value="<?= h($key) ?>" <?= $f_estado === $key ? 'selected' : '' ?>><?= h($txt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">Prioridad</label>
                                <select name="prioridad" class="form-select rounded-3">
                                    <option value="">Todas</option>
                                    <?php foreach (['critica'=>'Crítica','alta'=>'Alta','media'=>'Media','baja'=>'Baja'] as $key => $txt): ?>
                                        <option value="<?= h($key) ?>" <?= $f_prioridad === $key ? 'selected' : '' ?>><?= h($txt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">Tipo</label>
                                <select name="tipo" class="form-select rounded-3">
                                    <option value="">Todos</option>
                                    <?php foreach ($tiposDisponibles as $tipo): ?>
                                        <option value="<?= h($tipo) ?>" <?= $f_tipo === $tipo ? 'selected' : '' ?>><?= h($tipo) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">Módulo</label>
                                <select name="modulo" class="form-select rounded-3">
                                    <option value="">Todos</option>
                                    <?php foreach ($modulosDisponibles as $modulo): ?>
                                        <option value="<?= h($modulo) ?>" <?= $f_modulo === $modulo ? 'selected' : '' ?>><?= h($modulo) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">Establecimiento</label>
                                <select name="establecimiento_id" class="form-select rounded-3">
                                    <option value="0">Todos</option>
                                    <?php foreach ($establecimientosFiltro as $est): ?>
                                        <option value="<?= (int)$est['id'] ?>" <?= $f_establecimiento === (int)$est['id'] ? 'selected' : '' ?>><?= h($est['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Desde</label>
                                    <input type="date" name="desde" value="<?= h($f_desde) ?>" class="form-control rounded-3">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Hasta</label>
                                    <input type="date" name="hasta" value="<?= h($f_hasta) ?>" class="form-control rounded-3">
                                </div>
                            </div>

                            <div>
                                <label class="form-label">Buscar</label>
                                <input type="search" name="q" value="<?= h($f_q) ?>" class="form-control rounded-3" placeholder="Título, mensaje o tipo...">
                            </div>

                            <div class="d-flex gap-2">
                                <button class="btn btn-primary rounded-3 w-100" type="submit"><i class="bi bi-search me-1"></i>Filtrar</button>
                                <a class="btn btn-outline-secondary rounded-3" href="AcreditacionNotificaciones.php"><i class="bi bi-x-lg"></i></a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card panel-card">
                    <div class="card-body p-3 small text-muted">
                        <div class="fw-bold text-dark mb-2"><i class="bi bi-info-circle me-1"></i>Cómo funciona</div>
                        Las alertas se generan por planes vencidos, próximos a vencer, evidencias en revisión y brechas No Cumple sin plan. Cada alerta puede vincularse directamente al módulo relacionado.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-9">
            <div class="card panel-card mb-3">
                <div class="card-body p-3">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                        <div>
                            <h2 class="h5 fw-bold mb-1">Bandeja de notificaciones</h2>
                            <div class="text-muted small">Mostrando <?= count($notificaciones) ?> de <?= (int)$totalFiltrado ?> registro(s).</div>
                        </div>
                        <div class="text-muted small">
                            Vista: <?= $verTodasNotificaciones ? 'todas las notificaciones autorizadas' : 'mis notificaciones y mis establecimientos' ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (empty($notificaciones)): ?>
                <div class="empty-state p-5 text-center text-muted">
                    <i class="bi bi-bell-slash fs-1 d-block mb-3"></i>
                    No hay notificaciones para los filtros seleccionados.
                </div>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($notificaciones as $n): ?>
                        <?php
                        $id = (int)$n['id'];
                        $prioridad = strtolower((string)($n['prioridad'] ?? 'media'));
                        $estado = strtolower((string)($n['estado'] ?? 'pendiente'));
                        $tipo = (string)($n['tipo'] ?? '');
                        $usuarioDestino = (int)($n['usuario_id'] ?? 0);
                        $establecimientoId = (int)($n['establecimiento_id'] ?? 0);
                        $urlDestino = trim((string)($n['url_destino'] ?? ''));
                        $usuarioNombre = $usuarioDestino > 0 ? ($mapUsuarios[$usuarioDestino] ?? ('Usuario ID ' . $usuarioDestino)) : 'General';
                        $establecimientoNombre = $establecimientoId > 0 ? ($mapEstablecimientos[$establecimientoId] ?? ('Establecimiento ID ' . $establecimientoId)) : 'Sin establecimiento específico';
                        ?>
                        <div class="notif-card prio-<?= h($prioridad) ?> p-3">
                            <div class="d-flex flex-column flex-lg-row gap-3">
                                <div class="notif-icon flex-shrink-0">
                                    <i class="bi <?= h(iconoTipoNotif($tipo)) ?>"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-2">
                                        <div>
                                            <div class="d-flex gap-2 align-items-center flex-wrap mb-1">
                                                <?= badgePrioridad($prioridad) ?>
                                                <?= badgeEstadoNotif($estado) ?>
                                                <span class="badge rounded-pill bg-light text-dark border"><?= h($tipo) ?></span>
                                            </div>
                                            <h3 class="h6 fw-bold mb-1"><?= h($n['titulo'] ?? 'Notificación') ?></h3>
                                            <div class="text-muted small">
                                                <i class="bi bi-clock me-1"></i><?= h(fechaHumana($n['created_at'] ?? null)) ?>
                                                · <i class="bi bi-grid me-1"></i><?= h($n['modulo'] ?? '-') ?>
                                            </div>
                                        </div>
                                        <div class="text-lg-end small text-muted">
                                            <div><i class="bi bi-person me-1"></i><?= h($usuarioNombre) ?></div>
                                            <div><i class="bi bi-building me-1"></i><?= h($establecimientoNombre) ?></div>
                                        </div>
                                    </div>

                                    <p class="mb-3 text-secondary"><?= nl2br(h($n['mensaje'] ?? '')) ?></p>

                                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                                        <div class="small text-muted">
                                            <?php if (!empty($n['tabla_referencia'])): ?>
                                                Ref.: <?= h($n['tabla_referencia']) ?><?= !empty($n['registro_referencia_id']) ? ' #' . (int)$n['registro_referencia_id'] : '' ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 justify-content-end">
                                            <?php if ($urlDestino !== ''): ?>
                                                <a href="<?= h($urlDestino) ?>" class="btn btn-sm btn-outline-primary rounded-3">
                                                    <i class="bi bi-box-arrow-up-right me-1"></i>Ir al módulo
                                                </a>
                                            <?php endif; ?>

                                            <?php if ($estado === 'pendiente' && $puedeMarcarLeida): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="accion" value="marcar_leida">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="notificacion_id" value="<?= $id ?>">
                                                    <button type="submit" class="btn btn-sm btn-success rounded-3">
                                                        <i class="bi bi-check2 me-1"></i>Leída
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($estado !== 'archivada' && $puedeMarcarLeida): ?>
                                                <form method="POST" class="form-archivar-notif">
                                                    <input type="hidden" name="accion" value="archivar">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="notificacion_id" value="<?= $id ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3">
                                                        <i class="bi bi-archive me-1"></i>Archivar
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPaginas > 1): ?>
                    <nav class="mt-4" aria-label="Paginación de notificaciones">
                        <ul class="pagination justify-content-center flex-wrap">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= h(urlPagina($queryBase, max(1, $page - 1))) ?>">Anterior</a>
                            </li>
                            <?php for ($p = max(1, $page - 2); $p <= min($totalPaginas, $page + 2); $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= h(urlPagina($queryBase, $p)) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPaginas ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= h(urlPagina($queryBase, min($totalPaginas, $page + 1))) ?>">Siguiente</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($puedeConfigurarAlertas): ?>
                <div class="card panel-card mt-4">
                    <div class="card-header bg-white border-0 pt-3 px-3 pb-2">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                            <div>
                                <h2 class="h5 fw-bold mb-1"><i class="bi bi-sliders me-1"></i>Configuración de Alertas</h2>
                                <div class="text-muted small">Activa, desactiva y ajusta prioridades de alertas automáticas.</div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <?php if (!$tieneTablaConfigAlertas): ?>
                            <div class="alert alert-warning rounded-4 mb-0">
                                No existe la tabla <strong>acreditacion_config_alertas</strong>. Crea la tabla para configurar reglas de alertas.
                            </div>
                        <?php elseif (empty($configAlertas)): ?>
                            <div class="alert alert-info rounded-4 mb-0">
                                La tabla existe, pero no tiene reglas cargadas. Carga las alertas base para comenzar.
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="accion" value="guardar_config_alertas">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">

                                <div class="table-responsive">
                                    <table class="table table-hover align-middle table-config">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Alerta</th>
                                                <th>Activa</th>
                                                <th>Interna</th>
                                                <th>Correo</th>
                                                <th>Días aviso</th>
                                                <th>Prioridad</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($configAlertas as $cfg): ?>
                                                <?php $cfgId = (int)$cfg['id']; ?>
                                                <tr>
                                                    <td style="min-width: 260px;">
                                                        <input type="hidden" name="config_id[]" value="<?= $cfgId ?>">
                                                        <div class="fw-bold"><?= h($cfg['nombre'] ?? $cfg['codigo']) ?></div>
                                                        <div class="small text-muted"><?= h($cfg['codigo'] ?? '') ?></div>
                                                        <?php if (!empty($cfg['descripcion'])): ?>
                                                            <div class="small text-muted mt-1"><?= h($cfg['descripcion']) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="form-check form-switch">
                                                            <input class="form-check-input" type="checkbox" name="activo[<?= $cfgId ?>]" value="1" <?= (int)($cfg['activo'] ?? 1) === 1 ? 'checked' : '' ?>>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-check form-switch">
                                                            <input class="form-check-input" type="checkbox" name="notificacion_interna[<?= $cfgId ?>]" value="1" <?= (int)($cfg['notificacion_interna'] ?? 1) === 1 ? 'checked' : '' ?>>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-check form-switch">
                                                            <input class="form-check-input" type="checkbox" name="enviar_correo[<?= $cfgId ?>]" value="1" <?= (int)($cfg['enviar_correo'] ?? 0) === 1 ? 'checked' : '' ?>>
                                                        </div>
                                                    </td>
                                                    <td style="max-width: 110px;">
                                                        <input type="number" min="0" max="120" name="dias_antes_vencimiento[<?= $cfgId ?>]" value="<?= h((string)($cfg['dias_antes_vencimiento'] ?? '')) ?>" class="form-control form-control-sm rounded-3">
                                                    </td>
                                                    <td style="min-width: 140px;">
                                                        <select name="prioridad[<?= $cfgId ?>]" class="form-select form-select-sm rounded-3">
                                                            <?php foreach (['baja'=>'Baja','media'=>'Media','alta'=>'Alta','critica'=>'Crítica'] as $key => $txt): ?>
                                                                <option value="<?= h($key) ?>" <?= ($cfg['prioridad'] ?? 'media') === $key ? 'selected' : '' ?>><?= h($txt) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary rounded-3 fw-bold">
                                        <i class="bi bi-save2 me-1"></i>Guardar configuración
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.form-ejecutar-alertas').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Ejecutar alertas automáticas?',
                text: 'El sistema revisará planes, evidencias y brechas para generar notificaciones pendientes.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Ejecutar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d'
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });
    });

    document.querySelectorAll('.form-marcar-todas').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Marcar todas como leídas?',
                text: 'Las notificaciones pendientes visibles para tu usuario quedarán como leídas.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Marcar leídas',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#198754',
                cancelButtonColor: '#6c757d'
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });
    });

    document.querySelectorAll('.form-archivar-notif').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Archivar notificación?',
                text: 'La notificación saldrá de la bandeja principal.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Archivar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#6c757d',
                cancelButtonColor: '#0d6efd'
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });
    });
});
</script>
</body>
</html>
