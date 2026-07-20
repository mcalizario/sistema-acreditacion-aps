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

function formatearFecha(?string $fecha, string $formato = 'd-m-Y'): string
{
    if (empty($fecha)) {
        return '-';
    }

    $ts = strtotime($fecha);
    if (!$ts) {
        return '-';
    }

    return date($formato, $ts);
}

function formatearTamano(int $bytes): string
{
    if ($bytes <= 0) return '0 KB';
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 2) . ' KB';
    return round($bytes / 1048576, 2) . ' MB';
}

function slugSeguro(string $texto): string
{
    $texto = mb_strtolower($texto, 'UTF-8');
    $texto = preg_replace('/[^a-z0-9\-_]+/u', '-', $texto);
    $texto = preg_replace('/-+/', '-', (string)$texto);
    return trim((string)$texto, '-');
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
    if (!empty($fechaCompromiso) && !in_array($estado, ['cerrado', 'cancelado'], true)) {
        $vencido = strtotime($fechaCompromiso) < strtotime(date('Y-m-d'));
    }

    if ($vencido) {
        return '<span class="badge rounded-pill bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Vencido</span>';
    }

    switch ($estado) {
        case 'pendiente':
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle"><i class="bi bi-clock me-1"></i>Pendiente</span>';
        case 'en_proceso':
            return '<span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><i class="bi bi-arrow-repeat me-1"></i>En proceso</span>';
        case 'en_revision':
            return '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-hourglass-split me-1"></i>En revisión</span>';
        case 'cerrado':
            return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Cerrado</span>';
        case 'cancelado':
            return '<span class="badge rounded-pill bg-dark"><i class="bi bi-x-circle me-1"></i>Cancelado</span>';
        default:
            return '<span class="badge rounded-pill bg-light text-dark border">Sin estado</span>';
    }
}

function badgeResultado(?string $estado): string
{
    switch ($estado) {
        case 'cumple':
            return '<span class="badge rounded-pill bg-success">Cumple</span>';
        case 'no_cumple':
            return '<span class="badge rounded-pill bg-danger">No cumple</span>';
        case 'no_aplica':
            return '<span class="badge rounded-pill bg-secondary">No aplica</span>';
        default:
            return '<span class="badge rounded-pill bg-light text-dark border">Sin resultado</span>';
    }
}

function registrarAuditoriaPlan(mysqli $db, int $usuario_id, string $accion, int $registro_id, string $detalle = ''): void
{
    if ($usuario_id <= 0 || !existeTabla($db, 'acreditacion_auditoria')) {
        return;
    }

    $modulo = 'Acreditación - Planes de Mejora';
    $tabla = 'acreditacion_planes_mejora';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $sql = "INSERT INTO acreditacion_auditoria
            (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('isssiss', $usuario_id, $modulo, $accion, $tabla, $registro_id, $detalle, $ip);
        @$stmt->execute();
        $stmt->close();
    }
}

$usuario_id_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$rol_sesion        = (int)($_SESSION['tipos_roles'] ?? 0);
$esAdministrador   = ($rol_sesion === 1);

$puedeEntrarModulo = $esAdministrador || usuarioTienePermiso('Acreditación', 'Planes de Mejora');
$puedeCrearPlan    = $esAdministrador || usuarioTienePermiso('Acreditación', 'Crear Plan de Mejora') || usuarioTienePermiso('Acreditación', 'Planes de Mejora');
$puedeEditarPlan   = $esAdministrador || usuarioTienePermiso('Acreditación', 'Editar Plan de Mejora') || usuarioTienePermiso('Acreditación', 'Planes de Mejora');
$puedeCerrarPlan   = $esAdministrador || usuarioTienePermiso('Acreditación', 'Cerrar Plan de Mejora') || usuarioTienePermiso('Acreditación', 'Planes de Mejora');
$puedeEliminarPlan = $esAdministrador || usuarioTienePermiso('Acreditación', 'Eliminar Plan de Mejora');
$puedeVerTodosEst  = $esAdministrador || !empty($_SESSION['acceso_todos_establecimientos']) || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');

if (!$puedeEntrarModulo) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

$colEstablecimiento = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colUsuario         = obtenerColumnaDisponible($dbPrincipal, 'usuarios', ['nombre_cuenta', 'nombre', 'nombres', 'usuario', 'run']);

if (!existeTabla($dbAcreditacion, 'acreditacion_planes_mejora')) {
    $mensaje_error = 'No existe la tabla acreditacion_planes_mejora en la base de datos actual de acreditación.';
}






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

function establecimientoPermitidoPlan(int $establecimiento_id, bool $puedeVerTodosEst, array $idsPermitidos): bool
{
    if ($establecimiento_id <= 0) {
        return false;
    }

    return $puedeVerTodosEst || in_array($establecimiento_id, $idsPermitidos, true);
}

function evaluacionPermitidaPlan(mysqli $db, int $evaluacion_id, bool $puedeVerTodosEst, array $idsPermitidos): bool
{
    if ($evaluacion_id <= 0) {
        return false;
    }

    if ($puedeVerTodosEst) {
        return true;
    }

    if (empty($idsPermitidos)) {
        return false;
    }

    $sql = "SELECT establecimiento_id FROM acreditacion_evaluaciones WHERE id = ? LIMIT 1";
    if (!$stmt = $db->prepare($sql)) {
        return false;
    }

    $stmt->bind_param('i', $evaluacion_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return false;
    }

    return in_array((int)$row['establecimiento_id'], $idsPermitidos, true);
}

$evaluacion_id = isset($_GET['evaluacion_id']) ? entero($_GET['evaluacion_id']) : 0;
if ($evaluacion_id <= 0 && isset($_POST['evaluacion_id_hidden'])) {
    $evaluacion_id = entero($_POST['evaluacion_id_hidden']);
}

$filtro_estado = limpiar($_GET['estado'] ?? '');
if (!in_array($filtro_estado, ['pendiente', 'en_proceso', 'en_revision', 'cerrado', 'cancelado', 'vencido'], true)) {
    $filtro_estado = '';
}






if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $mensaje_error === '') {
    $accion = limpiar($_POST['accion']);

    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        if ($accion === 'crear_plan') {
            if (!$puedeCrearPlan) {
                $mensaje_error = 'No tienes permiso para crear planes de mejora.';
            } else {
                $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);
                $resultado_id       = entero($_POST['resultado_id'] ?? 0);
                $accion_mejora      = limpiar($_POST['accion_mejora'] ?? '');
                $responsable_id     = entero($_POST['responsable_id'] ?? 0);
                $fecha_compromiso   = limpiar($_POST['fecha_compromiso'] ?? '');
                $observacion        = limpiar($_POST['observacion'] ?? '');
                $creado_por         = $usuario_id_sesion;

                if ($evaluacion_id_post <= 0 || $resultado_id <= 0 || $accion_mejora === '' || $fecha_compromiso === '') {
                    $mensaje_error = 'Debes completar brecha, acción de mejora y fecha compromiso.';
                } elseif (!evaluacionPermitidaPlan($dbAcreditacion, $evaluacion_id_post, $puedeVerTodosEst, $idsEstablecimientosSesion)) {
                    $mensaje_error = 'No tienes permiso para crear planes en esta evaluación.';
                } else {
                    $sqlBrecha = "SELECT
                                      r.id AS resultado_id,
                                      r.evaluacion_id,
                                      ev.establecimiento_id,
                                      r.elemento_id,
                                      r.punto_verificacion_id,
                                      ca.id AS caracteristica_id
                                  FROM acreditacion_resultados r
                                  INNER JOIN acreditacion_evaluaciones ev ON ev.id = r.evaluacion_id
                                  INNER JOIN acreditacion_elementos el ON el.id = r.elemento_id
                                  INNER JOIN acreditacion_caracteristicas ca ON ca.id = el.caracteristica_id
                                  WHERE r.id = ?
                                    AND r.evaluacion_id = ?
                                    AND r.estado = 'no_cumple'
                                  LIMIT 1";

                    if ($stmtBrecha = $dbAcreditacion->prepare($sqlBrecha)) {
                        $stmtBrecha->bind_param('ii', $resultado_id, $evaluacion_id_post);
                        $stmtBrecha->execute();
                        $resBrecha = $stmtBrecha->get_result();
                        $brecha = $resBrecha ? $resBrecha->fetch_assoc() : null;
                        $stmtBrecha->close();

                        if (!$brecha) {
                            $mensaje_error = 'La brecha seleccionada no existe o no está marcada como No cumple.';
                        } else {
                            $establecimiento_id = (int)$brecha['establecimiento_id'];
                            $caracteristica_id  = (int)$brecha['caracteristica_id'];
                            $elemento_id        = (int)$brecha['elemento_id'];
                            $punto_id           = (int)$brecha['punto_verificacion_id'];
                            $estado             = 'pendiente';
                            $avance             = 0;
                            $responsableSql     = $responsable_id > 0 ? $responsable_id : null;

                            $sql = "INSERT INTO acreditacion_planes_mejora
                                    (evaluacion_id, resultado_id, establecimiento_id, caracteristica_id, elemento_id, punto_verificacion_id,
                                     accion_mejora, responsable_id, fecha_compromiso, estado, avance_porcentaje, observacion,
                                     creado_por, created_at, updated_at)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

                            if ($stmt = $dbAcreditacion->prepare($sql)) {
                                $stmt->bind_param(
                                        'iiiiiisissisi',
                                        $evaluacion_id_post,
                                        $resultado_id,
                                        $establecimiento_id,
                                        $caracteristica_id,
                                        $elemento_id,
                                        $punto_id,
                                        $accion_mejora,
                                        $responsableSql,
                                        $fecha_compromiso,
                                        $estado,
                                        $avance,
                                        $observacion,
                                        $creado_por
                                    );

                                if ($stmt->execute()) {
                                    $nuevoPlanId = (int)$stmt->insert_id;
                                    registrarAuditoriaPlan($dbAcreditacion, $creado_por, 'crear_plan_mejora', $nuevoPlanId, $accion_mejora);
                                    $mensaje_exito = 'Plan de mejora creado correctamente.';
                                    $evaluacion_id = $evaluacion_id_post;
                                } else {
                                    $mensaje_error = 'No fue posible crear el plan de mejora: ' . $stmt->error;
                                }

                                $stmt->close();
                            } else {
                                $mensaje_error = 'Error al preparar creación del plan: ' . $dbAcreditacion->error;
                            }
                        }
                    }
                }
            }
        }

        if ($accion === 'actualizar_plan') {
            if (!$puedeEditarPlan) {
                $mensaje_error = 'No tienes permiso para editar planes de mejora.';
            } else {
                $plan_id            = entero($_POST['plan_id'] ?? 0);
                $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);
                $accion_mejora      = limpiar($_POST['accion_mejora'] ?? '');
                $responsable_id     = entero($_POST['responsable_id'] ?? 0);
                $fecha_compromiso   = limpiar($_POST['fecha_compromiso'] ?? '');
                $estado             = limpiar($_POST['estado'] ?? 'pendiente');
                $avance             = entero($_POST['avance_porcentaje'] ?? 0);
                $observacion        = limpiar($_POST['observacion'] ?? '');
                $usuario_actual     = $usuario_id_sesion;

                if (!in_array($estado, ['pendiente', 'en_proceso', 'en_revision', 'cerrado', 'cancelado'], true)) {
                    $estado = 'pendiente';
                }

                $avance = max(0, min(100, $avance));

                if ($plan_id <= 0 || $evaluacion_id_post <= 0 || $accion_mejora === '' || $fecha_compromiso === '') {
                    $mensaje_error = 'Datos incompletos para actualizar el plan.';
                } elseif (!evaluacionPermitidaPlan($dbAcreditacion, $evaluacion_id_post, $puedeVerTodosEst, $idsEstablecimientosSesion)) {
                    $mensaje_error = 'No tienes permiso para modificar este plan.';
                } else {
                    $responsableSql = $responsable_id > 0 ? $responsable_id : null;
                    $cerrado_por = ($estado === 'cerrado') ? $usuario_actual : null;
                    $fecha_cierre = ($estado === 'cerrado') ? date('Y-m-d H:i:s') : null;

                    $sql = "UPDATE acreditacion_planes_mejora
                            SET accion_mejora = ?,
                                responsable_id = ?,
                                fecha_compromiso = ?,
                                estado = ?,
                                avance_porcentaje = ?,
                                observacion = ?,
                                cerrado_por = ?,
                                fecha_cierre = ?,
                                updated_at = NOW()
                            WHERE id = ?
                              AND evaluacion_id = ?
                            LIMIT 1";

                    if ($stmt = $dbAcreditacion->prepare($sql)) {
                                $stmt->bind_param(
                                    'sissisisii',
                                    $accion_mejora,
                                    $responsableSql,
                                    $fecha_compromiso,
                                    $estado,
                                    $avance,
                                    $observacion,
                                    $cerrado_por,
                                    $fecha_cierre,
                                    $plan_id,
                                    $evaluacion_id_post
                                );

                        if ($stmt->execute()) {
                            registrarAuditoriaPlan($dbAcreditacion, $usuario_actual, 'actualizar_plan_mejora_' . $estado, $plan_id, $accion_mejora);
                            $mensaje_exito = 'Plan de mejora actualizado correctamente.';
                            $evaluacion_id = $evaluacion_id_post;
                        } else {
                            $mensaje_error = 'No fue posible actualizar el plan: ' . $stmt->error;
                        }

                        $stmt->close();
                    } else {
                        $mensaje_error = 'Error al preparar actualización del plan: ' . $dbAcreditacion->error;
                    }

                    if ($mensaje_error === '' && isset($_FILES['evidencia_cierre']) && is_array($_FILES['evidencia_cierre']) && ($_FILES['evidencia_cierre']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                        $archivo = $_FILES['evidencia_cierre'];
                        $nombreOriginal = $archivo['name'] ?? '';
                        $tmp = $archivo['tmp_name'] ?? '';
                        $tamano = (int)($archivo['size'] ?? 0);
                        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
                        $permitidos = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'zip', 'rar'];

                        if ($nombreOriginal !== '' && $tmp !== '' && is_uploaded_file($tmp) && $tamano <= 20 * 1024 * 1024 && in_array($ext, $permitidos, true)) {
                            $baseDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'acreditacion' . DIRECTORY_SEPARATOR . 'planes';
                            $targetDir = $baseDir . DIRECTORY_SEPARATOR . 'plan_' . $plan_id;
                            if (!is_dir($targetDir)) {
                                @mkdir($targetDir, 0775, true);
                            }

                            $nombreSeguro = slugSeguro(pathinfo($nombreOriginal, PATHINFO_FILENAME));
                            if ($nombreSeguro === '') $nombreSeguro = 'evidencia-cierre';
                            $nombreFinal = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $nombreSeguro . '.' . $ext;
                            $rutaFisica = $targetDir . DIRECTORY_SEPARATOR . $nombreFinal;
                            $rutaRelativa = 'uploads/acreditacion/planes/plan_' . $plan_id . '/' . $nombreFinal;

                            if (move_uploaded_file($tmp, $rutaFisica)) {
                                $sqlEv = "UPDATE acreditacion_planes_mejora
                                          SET evidencia_cierre = ?, updated_at = NOW()
                                          WHERE id = ? LIMIT 1";
                                if ($stmtEv = $dbAcreditacion->prepare($sqlEv)) {
                                    $stmtEv->bind_param('si', $rutaRelativa, $plan_id);
                                    $stmtEv->execute();
                                    $stmtEv->close();
                                    registrarAuditoriaPlan($dbAcreditacion, $usuario_actual, 'subir_evidencia_cierre_plan', $plan_id, $nombreOriginal);
                                }
                            }
                        } else {
                            $mensaje_error = 'El archivo de evidencia de cierre no es válido o supera 20 MB.';
                        }
                    }
                }
            }
        }

        if ($accion === 'cancelar_plan') {
            if (!$puedeEliminarPlan) {
                $mensaje_error = 'No tienes permiso para cancelar planes de mejora.';
            } else {
                $plan_id = entero($_POST['plan_id'] ?? 0);
                $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);

                if ($plan_id <= 0 || $evaluacion_id_post <= 0) {
                    $mensaje_error = 'Plan inválido.';
                } elseif (!evaluacionPermitidaPlan($dbAcreditacion, $evaluacion_id_post, $puedeVerTodosEst, $idsEstablecimientosSesion)) {
                    $mensaje_error = 'No tienes permiso para cancelar este plan.';
                } else {
                    $sql = "UPDATE acreditacion_planes_mejora
                            SET estado = 'cancelado', updated_at = NOW()
                            WHERE id = ? AND evaluacion_id = ? LIMIT 1";
                    if ($stmt = $dbAcreditacion->prepare($sql)) {
                        $stmt->bind_param('ii', $plan_id, $evaluacion_id_post);
                        if ($stmt->execute()) {
                            registrarAuditoriaPlan($dbAcreditacion, $usuario_id_sesion, 'cancelar_plan_mejora', $plan_id, 'Plan cancelado desde el módulo.');
                            $mensaje_exito = 'Plan de mejora cancelado correctamente.';
                            $evaluacion_id = $evaluacion_id_post;
                        } else {
                            $mensaje_error = 'No fue posible cancelar el plan.';
                        }
                        $stmt->close();
                    }
                }
            }
        }
    }
}

if (isset($_GET['ok']) && $_GET['ok'] === '1' && $mensaje_exito === '') {
    $mensaje_exito = 'Operación realizada correctamente.';
}






$establecimientos = [];
$usuarios = [];
$evaluaciones = [];
$brechas = [];
$planes = [];
$resumen = [
    'total' => 0,
    'pendiente' => 0,
    'en_proceso' => 0,
    'en_revision' => 0,
    'cerrado' => 0,
    'cancelado' => 0,
    'vencido' => 0,
    'sin_plan' => 0,
];

if ($colEstablecimiento !== null) {
    if ($puedeVerTodosEst) {
        $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est FROM establecimientos WHERE estado = 1 ORDER BY `$colEstablecimiento` ASC";
        $resEst = $dbPrincipal->query($sqlEst);
        if ($resEst) {
            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }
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
            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }
            $stmtEst->close();
        }
    }
}

$mapEst = [];
foreach ($establecimientos as $est) {
    $mapEst[(int)$est['id']] = $est['nombre_est'];
}

if ($colUsuario !== null) {
    $sqlUsuarios = "SELECT id, `$colUsuario` AS nombre_usuario FROM usuarios ORDER BY `$colUsuario` ASC";
    $resUsuarios = $dbPrincipal->query($sqlUsuarios);
    if ($resUsuarios) {
        while ($row = $resUsuarios->fetch_assoc()) {
            $usuarios[] = $row;
        }
    }
}

$mapUsr = [];
foreach ($usuarios as $u) {
    $mapUsr[(int)$u['id']] = $u['nombre_usuario'];
}

$sqlEvaluaciones = "
    SELECT
        ev.id,
        ev.nombre,
        ev.fecha_inicio,
        ev.fecha_cierre,
        ev.estado,
        ev.establecimiento_id,
        p.nombre AS pauta_nombre,
        p.version AS pauta_version
    FROM acreditacion_evaluaciones ev
    INNER JOIN acreditacion_pautas p ON p.id = ev.pauta_id
";

$typesEv = '';
$paramsEv = [];
if (!$puedeVerTodosEst) {
    if (!empty($idsEstablecimientosSesion)) {
        $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $typesEv = str_repeat('i', count($idsEstablecimientosSesion));
        $paramsEv = $idsEstablecimientosSesion;
        $sqlEvaluaciones .= " WHERE ev.establecimiento_id IN ($placeholders)";
    } else {
        $sqlEvaluaciones .= " WHERE 1 = 0";
    }
}
$sqlEvaluaciones .= " ORDER BY ev.id DESC";

if ($stmtEv = $dbAcreditacion->prepare($sqlEvaluaciones)) {
    if ($typesEv !== '') {
        $stmtEv->bind_param($typesEv, ...$paramsEv);
    }
    $stmtEv->execute();
    $resEv = $stmtEv->get_result();
    while ($row = $resEv->fetch_assoc()) {
        $row['establecimiento_nombre'] = $mapEst[(int)$row['establecimiento_id']] ?? 'Sin establecimiento';
        $evaluaciones[] = $row;
    }
    $stmtEv->close();
}

$evaluacionActual = null;
if ($evaluacion_id > 0) {
    $sql = "
        SELECT
            ev.*,
            p.nombre AS pauta_nombre,
            p.version AS pauta_version
        FROM acreditacion_evaluaciones ev
        INNER JOIN acreditacion_pautas p ON p.id = ev.pauta_id
        WHERE ev.id = ?
        LIMIT 1
    ";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $evaluacion_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $evaluacionActual = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($evaluacionActual) {
            if (!establecimientoPermitidoPlan((int)$evaluacionActual['establecimiento_id'], $puedeVerTodosEst, $idsEstablecimientosSesion)) {
                $mensaje_error = 'No tienes permiso para acceder a los planes de esta evaluación.';
                $evaluacionActual = null;
                $evaluacion_id = 0;
            } else {
                $evaluacionActual['establecimiento_nombre'] = $mapEst[(int)$evaluacionActual['establecimiento_id']] ?? 'Sin establecimiento';
            }
        }
    }
}






if ($evaluacionActual && $mensaje_error === '') {
    $sqlBrechas = "
        SELECT
            r.id AS resultado_id,
            r.estado AS resultado_estado,
            r.observacion AS resultado_observacion,
            r.fecha_revision,

            ca.id AS caracteristica_id,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            ca.umbral_texto,

            el.id AS elemento_id,
            el.codigo AS elemento_codigo,
            el.descripcion AS elemento_descripcion,

            pv.id AS punto_verificacion_id,
            pv.codigo AS punto_codigo,
            pv.nombre AS punto_nombre
        FROM acreditacion_resultados r
        INNER JOIN acreditacion_elementos el ON el.id = r.elemento_id
        INNER JOIN acreditacion_caracteristicas ca ON ca.id = el.caracteristica_id
        INNER JOIN acreditacion_puntos_verificacion pv ON pv.id = r.punto_verificacion_id
        WHERE r.evaluacion_id = ?
          AND r.estado = 'no_cumple'
          AND NOT EXISTS (
              SELECT 1
              FROM acreditacion_planes_mejora pm
              WHERE pm.resultado_id = r.id
                AND pm.estado <> 'cancelado'
          )
        ORDER BY ca.codigo ASC, pv.nombre ASC, el.orden_visual ASC, el.id ASC
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlBrechas)) {
        $stmt->bind_param('i', $evaluacionActual['id']);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $brechas[] = $row;
        }
        $stmt->close();
    }

    $resumen['sin_plan'] = count($brechas);

    $wherePlanes = ["pm.evaluacion_id = ?"];
    $typesPlanes = 'i';
    $paramsPlanes = [(int)$evaluacionActual['id']];

    if ($filtro_estado !== '') {
        if ($filtro_estado === 'vencido') {
            $wherePlanes[] = "pm.estado NOT IN ('cerrado', 'cancelado') AND pm.fecha_compromiso < CURDATE()";
        } else {
            $wherePlanes[] = "pm.estado = ?";
            $typesPlanes .= 's';
            $paramsPlanes[] = $filtro_estado;
        }
    }

    $sqlPlanes = "
        SELECT
            pm.*,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            el.codigo AS elemento_codigo,
            el.descripcion AS elemento_descripcion,
            pv.codigo AS punto_codigo,
            pv.nombre AS punto_nombre,
            r.estado AS resultado_estado,
            r.observacion AS resultado_observacion
        FROM acreditacion_planes_mejora pm
        LEFT JOIN acreditacion_caracteristicas ca ON ca.id = pm.caracteristica_id
        LEFT JOIN acreditacion_elementos el ON el.id = pm.elemento_id
        LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = pm.punto_verificacion_id
        LEFT JOIN acreditacion_resultados r ON r.id = pm.resultado_id
        WHERE " . implode(' AND ', $wherePlanes) . "
        ORDER BY
            CASE
                WHEN pm.estado NOT IN ('cerrado', 'cancelado') AND pm.fecha_compromiso < CURDATE() THEN 0
                WHEN pm.estado = 'pendiente' THEN 1
                WHEN pm.estado = 'en_proceso' THEN 2
                WHEN pm.estado = 'en_revision' THEN 3
                WHEN pm.estado = 'cerrado' THEN 4
                ELSE 5
            END,
            pm.fecha_compromiso ASC,
            pm.id DESC
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlPlanes)) {
        $stmt->bind_param($typesPlanes, ...$paramsPlanes);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $row['responsable_nombre'] = !empty($row['responsable_id']) ? ($mapUsr[(int)$row['responsable_id']] ?? null) : null;
            $row['creado_por_nombre'] = !empty($row['creado_por']) ? ($mapUsr[(int)$row['creado_por']] ?? null) : null;
            $row['cerrado_por_nombre'] = !empty($row['cerrado_por']) ? ($mapUsr[(int)$row['cerrado_por']] ?? null) : null;
            $planes[] = $row;
        }
        $stmt->close();
    }

    foreach ($planes as $plan) {
        $resumen['total']++;
        $estadoPlan = (string)$plan['estado'];
        if (isset($resumen[$estadoPlan])) {
            $resumen[$estadoPlan]++;
        }
        if (!in_array($estadoPlan, ['cerrado', 'cancelado'], true) && !empty($plan['fecha_compromiso']) && strtotime($plan['fecha_compromiso']) < strtotime(date('Y-m-d'))) {
            $resumen['vencido']++;
        }
    }
}

function selectedEstado(string $actual, string $valor): string
{
    return $actual === $valor ? 'selected' : '';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Planes de Mejora</title>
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
            --aps-blue: #0d6efd;
            --aps-green: #198754;
            --aps-yellow: #ffc107;
            --aps-red: #dc3545;
            --aps-purple: #6f42c1;
            --radius-lg: 18px;
            --shadow-soft: 0 10px 24px rgba(15, 23, 42, 0.06);
        }

        body { background: var(--aps-bg); color: var(--aps-text); }
        .page-card, .panel-card, .mini-card, .plan-card, .brecha-card {
            border: 1px solid rgba(226, 232, 240, 0.9);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-soft);
            background: var(--aps-card);
        }
        .section-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .045rem; color: var(--aps-muted); font-weight: 900; }
        .form-label { font-size: .82rem; font-weight: 800; }
        .sticky-panel { position: sticky; top: 1rem; }
        .evaluation-card { border: 1px solid var(--aps-border); border-radius: 14px; background: #fff; padding: .9rem; transition: .18s ease; }
        .evaluation-card:hover { border-color: #cbd5e1; background: #f8fafc; }
        .evaluation-card.active { border-color: var(--aps-blue); background: #f8fbff; box-shadow: 0 0 0 .16rem rgba(13,110,253,.08); }
        .evaluation-list { max-height: 440px; overflow-y: auto; padding-right: .15rem; }
        .kpi-value { font-size: 1.55rem; font-weight: 900; line-height: 1; }
        .brecha-card { border-left: 5px solid var(--aps-red); padding: 1rem; }
        .plan-card { border-left: 5px solid var(--aps-blue); padding: 1rem; transition: .18s ease; }
        .plan-card:hover { box-shadow: 0 12px 28px rgba(15, 23, 42, 0.09); }
        .plan-card.vencido { border-left-color: var(--aps-red); background: #fff7f7; }
        .plan-card.cerrado { border-left-color: var(--aps-green); }
        .plan-card.cancelado { border-left-color: #111827; opacity: .78; }
        .code-chip { display: inline-flex; align-items: center; padding: .18rem .48rem; border-radius: 999px; background: #eef2f7; color: #334155; font-size: .72rem; font-weight: 900; }
        .chip-soft { display: inline-flex; align-items: center; gap: .25rem; padding: .25rem .55rem; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: .75rem; font-weight: 700; }
        .progress { height: .7rem; border-radius: 999px; }
        .modal-content { border-radius: 20px; }
        .alert-soft { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 14px; padding: .75rem .9rem; }
        @media (max-width: 1199.98px) { .sticky-panel { position: relative; top: 0; } }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="container-fluid px-0">
    <div class="card page-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Planes de Mejora</div>
                    <h1 class="h3 fw-bold mb-1">Gestión de Planes de Mejora</h1>
                    <p class="text-muted mb-0">Gestiona brechas No Cumple, responsables, fechas compromiso, avances y evidencias de cierre.</p>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                    <a href="AcreditacionEvaluacion.php" class="btn btn-outline-primary rounded-3">
                        <i class="bi bi-ui-checks-grid me-1"></i>Evaluaciones
                    </a>
                    <a href="AcreditacionDocumentos.php" class="btn btn-outline-secondary rounded-3">
                        <i class="bi bi-folder2-open me-1"></i>Evidencias
                    </a>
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

    <div class="row g-4">
        <div class="col-xl-4 col-xxl-3">
            <div class="sticky-panel d-grid gap-4">
                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-4 px-4 pb-0">
                        <h2 class="h5 fw-bold mb-0">Evaluaciones</h2>
                    </div>
                    <div class="card-body px-4 pb-4 evaluation-list">
                        <?php if (empty($evaluaciones)): ?>
                            <div class="text-muted small">No hay evaluaciones disponibles para tus establecimientos.</div>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                                <?php foreach ($evaluaciones as $ev): ?>
                                    <a href="AcreditacionPlanes.php?evaluacion_id=<?= (int)$ev['id'] ?>" class="evaluation-card text-decoration-none text-reset <?= ($evaluacion_id === (int)$ev['id']) ? 'active' : '' ?>">
                                        <div class="fw-bold text-truncate"><?= h($ev['nombre']) ?></div>
                                        <div class="small text-muted text-truncate"><?= h($ev['establecimiento_nombre']) ?></div>
                                        <div class="small text-muted text-truncate"><?= h($ev['pauta_nombre']) ?><?= !empty($ev['pauta_version']) ? ' · ' . h($ev['pauta_version']) : '' ?></div>
                                        <div class="mt-2 d-flex justify-content-between align-items-center gap-2">
                                            <?= badgeEstadoEvaluacion($ev['estado']) ?>
                                            <span class="small text-muted"><?= h(formatearFecha($ev['fecha_inicio'])) ?></span>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($evaluacionActual): ?>
                    <div class="card panel-card">
                        <div class="card-header bg-white border-0 pt-4 px-4 pb-0">
                            <h2 class="h5 fw-bold mb-0">Resumen</h2>
                        </div>
                        <div class="card-body px-4 pb-4">
                            <div class="mb-3">
                                <div class="section-label mb-1">Evaluación actual</div>
                                <div class="fw-bold"><?= h($evaluacionActual['nombre']) ?></div>
                                <div class="small text-muted"><?= h($evaluacionActual['establecimiento_nombre']) ?></div>
                                <div class="small text-muted"><?= h($evaluacionActual['pauta_nombre']) ?><?= !empty($evaluacionActual['pauta_version']) ? ' · ' . h($evaluacionActual['pauta_version']) : '' ?></div>
                            </div>
                            <div class="row g-2 text-center">
                                <div class="col-6"><div class="mini-card p-3"><div class="small text-muted">Planes</div><div class="kpi-value"><?= (int)$resumen['total'] ?></div></div></div>
                                <div class="col-6"><div class="mini-card p-3"><div class="small text-muted">Sin plan</div><div class="kpi-value text-danger"><?= (int)$resumen['sin_plan'] ?></div></div></div>
                                <div class="col-6"><div class="mini-card p-3"><div class="small text-muted">Vencidos</div><div class="kpi-value text-danger"><?= (int)$resumen['vencido'] ?></div></div></div>
                                <div class="col-6"><div class="mini-card p-3"><div class="small text-muted">Cerrados</div><div class="kpi-value text-success"><?= (int)$resumen['cerrado'] ?></div></div></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-xl-8 col-xxl-9">
            <?php if (!$evaluacionActual): ?>
                <div class="card panel-card">
                    <div class="card-body p-5 text-center text-muted">
                        <i class="bi bi-clipboard2-pulse fs-1 d-block mb-3"></i>
                        Selecciona una evaluación para gestionar sus planes de mejora.
                    </div>
                </div>
            <?php else: ?>
                <div class="card panel-card mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                            <div>
                                <div class="section-label mb-1">Evaluación activa</div>
                                <h2 class="h4 fw-bold mb-1"><?= h($evaluacionActual['nombre']) ?></h2>
                                <div class="text-muted"><?= h($evaluacionActual['establecimiento_nombre']) ?> · <?= h($evaluacionActual['pauta_nombre']) ?></div>
                            </div>
                            <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                                <?= badgeEstadoEvaluacion($evaluacionActual['estado']) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">Pendientes</div><div class="kpi-value text-secondary"><?= (int)$resumen['pendiente'] ?></div></div></div></div>
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">En proceso</div><div class="kpi-value text-primary"><?= (int)$resumen['en_proceso'] ?></div></div></div></div>
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">En revisión</div><div class="kpi-value text-warning"><?= (int)$resumen['en_revision'] ?></div></div></div></div>
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">Vencidos</div><div class="kpi-value text-danger"><?= (int)$resumen['vencido'] ?></div></div></div></div>
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">Cerrados</div><div class="kpi-value text-success"><?= (int)$resumen['cerrado'] ?></div></div></div></div>
                    <div class="col-md-2 col-6"><div class="card mini-card"><div class="card-body text-center p-3"><div class="small text-muted">Brechas sin plan</div><div class="kpi-value text-danger"><?= (int)$resumen['sin_plan'] ?></div></div></div></div>
                </div>

                <div class="card panel-card mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                            <div>
                                <h2 class="h5 fw-bold mb-1">Brechas No Cumple sin Plan</h2>
                                <p class="text-muted small mb-0">Estas brechas vienen desde la evaluación y aún no tienen plan de mejora activo.</p>
                            </div>
                            <div class="chip-soft"><i class="bi bi-exclamation-circle"></i><?= count($brechas) ?> pendiente(s)</div>
                        </div>
                    </div>
                </div>

                <?php if (empty($brechas)): ?>
                    <div class="alert-soft mb-4 text-muted">
                        <i class="bi bi-check-circle me-1"></i>
                        No existen brechas No Cumple pendientes de plan para esta evaluación.
                    </div>
                <?php else: ?>
                    <div class="d-grid gap-3 mb-4">
                        <?php foreach ($brechas as $brecha): ?>
                            <div class="brecha-card">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                    <div>
                                        <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                                            <?= badgeResultado($brecha['resultado_estado']) ?>
                                            <span class="code-chip"><?= h($brecha['caracteristica_codigo']) ?></span>
                                            <?php if (!empty($brecha['elemento_codigo'])): ?><span class="code-chip"><?= h($brecha['elemento_codigo']) ?></span><?php endif; ?>
                                        </div>
                                        <div class="fw-bold mb-1"><?= h($brecha['caracteristica_nombre']) ?></div>
                                        <div class="small text-muted mb-2"><strong>Punto:</strong> <?= h($brecha['punto_nombre']) ?></div>
                                        <div class="small text-muted"><strong>Elemento:</strong> <?= h($brecha['elemento_descripcion']) ?></div>
                                        <?php if (!empty($brecha['resultado_observacion'])): ?>
                                            <div class="alert alert-light border rounded-4 small mt-2 mb-0"><strong>Observación evaluación:</strong> <?= nl2br(h($brecha['resultado_observacion'])) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($puedeCrearPlan): ?>
                                        <div class="d-flex align-items-start justify-content-lg-end">
                                            <button type="button"
                                                    class="btn btn-danger rounded-3 btn-crear-plan"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalCrearPlan"
                                                    data-resultado-id="<?= (int)$brecha['resultado_id'] ?>"
                                                    data-contexto="<?= h($brecha['caracteristica_codigo'] . ' · ' . $brecha['punto_nombre']) ?>"
                                                    data-elemento="<?= h($brecha['elemento_descripcion']) ?>">
                                                <i class="bi bi-plus-circle me-1"></i>Crear plan
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="card panel-card mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3">
                            <div>
                                <h2 class="h5 fw-bold mb-1">Planes Registrados</h2>
                                <p class="text-muted small mb-0">Seguimiento de acciones correctivas asociadas a brechas No Cumple.</p>
                            </div>
                            <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
                                <input type="hidden" name="evaluacion_id" value="<?= (int)$evaluacionActual['id'] ?>">
                                <div>
                                    <label class="form-label small mb-1">Estado</label>
                                    <select name="estado" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                                        <option value="">Todos</option>
                                        <option value="pendiente" <?= selectedEstado($filtro_estado, 'pendiente') ?>>Pendiente</option>
                                        <option value="en_proceso" <?= selectedEstado($filtro_estado, 'en_proceso') ?>>En proceso</option>
                                        <option value="en_revision" <?= selectedEstado($filtro_estado, 'en_revision') ?>>En revisión</option>
                                        <option value="vencido" <?= selectedEstado($filtro_estado, 'vencido') ?>>Vencido</option>
                                        <option value="cerrado" <?= selectedEstado($filtro_estado, 'cerrado') ?>>Cerrado</option>
                                        <option value="cancelado" <?= selectedEstado($filtro_estado, 'cancelado') ?>>Cancelado</option>
                                    </select>
                                </div>
                                <a href="AcreditacionPlanes.php?evaluacion_id=<?= (int)$evaluacionActual['id'] ?>" class="btn btn-sm btn-outline-secondary rounded-3">Limpiar</a>
                            </form>
                        </div>
                    </div>
                </div>

                <?php if (empty($planes)): ?>
                    <div class="card panel-card">
                        <div class="card-body p-5 text-center text-muted">
                            <i class="bi bi-inboxes fs-1 d-block mb-3"></i>
                            No hay planes registrados para los filtros seleccionados.
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-grid gap-3">
                        <?php foreach ($planes as $plan): ?>
                            <?php
                                $estadoPlan = (string)$plan['estado'];
                                $esVencido = !in_array($estadoPlan, ['cerrado', 'cancelado'], true) && !empty($plan['fecha_compromiso']) && strtotime($plan['fecha_compromiso']) < strtotime(date('Y-m-d'));
                                $clasePlan = $esVencido ? 'vencido' : ($estadoPlan === 'cerrado' ? 'cerrado' : ($estadoPlan === 'cancelado' ? 'cancelado' : ''));
                                $rutaEvidenciaCierre = (string)($plan['evidencia_cierre'] ?? '');
                                $rutaFisica = $rutaEvidenciaCierre !== '' ? __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rutaEvidenciaCierre) : '';
                                $tamanoEv = ($rutaFisica !== '' && is_file($rutaFisica)) ? filesize($rutaFisica) : 0;
                            ?>
                            <div class="plan-card <?= h($clasePlan) ?>">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                    <div class="flex-grow-1">
                                        <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                                            <?= badgeEstadoPlan($estadoPlan, $plan['fecha_compromiso'] ?? null) ?>
                                            <span class="code-chip"><?= h($plan['caracteristica_codigo'] ?? 'S/C') ?></span>
                                            <?php if (!empty($plan['elemento_codigo'])): ?><span class="code-chip"><?= h($plan['elemento_codigo']) ?></span><?php endif; ?>
                                            <span class="chip-soft"><i class="bi bi-calendar-event"></i>Compromiso: <?= h(formatearFecha($plan['fecha_compromiso'])) ?></span>
                                        </div>

                                        <h3 class="h6 fw-bold mb-2"><?= nl2br(h($plan['accion_mejora'])) ?></h3>

                                        <div class="small text-muted mb-1"><strong>Característica:</strong> <?= h($plan['caracteristica_nombre'] ?? '-') ?></div>
                                        <div class="small text-muted mb-1"><strong>Punto:</strong> <?= h($plan['punto_nombre'] ?? '-') ?></div>
                                        <div class="small text-muted mb-2"><strong>Elemento:</strong> <?= h($plan['elemento_descripcion'] ?? '-') ?></div>

                                        <div class="d-flex gap-2 flex-wrap mb-2">
                                            <span class="chip-soft"><i class="bi bi-person-check"></i>Responsable: <?= h($plan['responsable_nombre'] ?? 'Sin asignar') ?></span>
                                            <span class="chip-soft"><i class="bi bi-person"></i>Creado por: <?= h($plan['creado_por_nombre'] ?? '-') ?></span>
                                            <span class="chip-soft"><i class="bi bi-clock"></i>Actualizado: <?= h(formatearFecha($plan['updated_at'] ?? null, 'd-m-Y H:i')) ?></span>
                                        </div>

                                        <div class="mb-2">
                                            <div class="d-flex justify-content-between small mb-1">
                                                <span class="fw-bold">Avance</span>
                                                <span><?= (int)$plan['avance_porcentaje'] ?>%</span>
                                            </div>
                                            <div class="progress">
                                                <div class="progress-bar <?= $estadoPlan === 'cerrado' ? 'bg-success' : ($esVencido ? 'bg-danger' : 'bg-primary') ?>" style="width: <?= (int)$plan['avance_porcentaje'] ?>%"></div>
                                            </div>
                                        </div>

                                        <?php if (!empty($plan['observacion'])): ?>
                                            <div class="alert alert-light border rounded-4 small mb-2"><strong>Observación:</strong> <?= nl2br(h($plan['observacion'])) ?></div>
                                        <?php endif; ?>

                                        <?php if ($rutaEvidenciaCierre !== ''): ?>
                                            <div class="alert alert-success border-0 rounded-4 small mb-0">
                                                <i class="bi bi-paperclip me-1"></i>
                                                Evidencia de cierre adjunta
                                                <?php if ($tamanoEv > 0): ?> · <?= h(formatearTamano((int)$tamanoEv)) ?><?php endif; ?>
                                                <a href="<?= h($rutaEvidenciaCierre) ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-3 ms-2">
                                                    Ver evidencia
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="d-flex flex-column gap-2 align-items-stretch" style="min-width: 150px;">
                                        <?php if ($puedeEditarPlan && $estadoPlan !== 'cancelado'): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary rounded-3 btn-editar-plan"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditarPlan"
                                                    data-plan-id="<?= (int)$plan['id'] ?>"
                                                    data-accion="<?= h($plan['accion_mejora']) ?>"
                                                    data-responsable="<?= (int)($plan['responsable_id'] ?? 0) ?>"
                                                    data-fecha="<?= h($plan['fecha_compromiso'] ?? '') ?>"
                                                    data-estado="<?= h($estadoPlan) ?>"
                                                    data-avance="<?= (int)$plan['avance_porcentaje'] ?>"
                                                    data-observacion="<?= h($plan['observacion'] ?? '') ?>"
                                                    data-contexto="<?= h(($plan['caracteristica_codigo'] ?? '') . ' · ' . ($plan['punto_nombre'] ?? '')) ?>">
                                                <i class="bi bi-pencil-square me-1"></i>Editar
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($puedeEliminarPlan && $estadoPlan !== 'cancelado' && $estadoPlan !== 'cerrado'): ?>
                                            <form method="POST" class="form-cancelar-plan">
                                                <input type="hidden" name="accion" value="cancelar_plan">
                                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                <input type="hidden" name="plan_id" value="<?= (int)$plan['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 w-100">
                                                    <i class="bi bi-x-circle me-1"></i>Cancelar
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

 
<div class="modal fade" id="modalCrearPlan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2 text-danger"></i>Crear Plan de Mejora</h5>
                    <div class="small text-muted" id="crearPlanContexto">Brecha seleccionada</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" id="formCrearPlan">
                    <input type="hidden" name="accion" value="crear_plan">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)($evaluacionActual['id'] ?? 0) ?>">
                    <input type="hidden" name="resultado_id" id="crear_resultado_id" value="0">

                    <div class="alert alert-light border rounded-4 small" id="crearPlanElemento">Elemento medible asociado.</div>

                    <div class="mb-3">
                        <label class="form-label">Acción de mejora</label>
                        <textarea name="accion_mejora" class="form-control rounded-3" rows="4" placeholder="Ej: Instalar afiche institucional de derechos del paciente en acceso principal y registrar evidencia fotográfica." required></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Responsable</label>
                            <select name="responsable_id" class="form-select rounded-3">
                                <option value="0">Sin asignar</option>
                                <?php foreach ($usuarios as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>"><?= h($u['nombre_usuario']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Fecha compromiso</label>
                            <input type="date" name="fecha_compromiso" class="form-control rounded-3" value="<?= h(date('Y-m-d', strtotime('+30 days'))) ?>" required>
                        </div>
                    </div>

                    <div class="mb-3 mt-3">
                        <label class="form-label">Observación inicial</label>
                        <textarea name="observacion" class="form-control rounded-3" rows="3" placeholder="Detalle adicional, coordinación requerida o antecedentes."></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger rounded-3"><i class="bi bi-save me-1"></i>Crear plan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

 
<div class="modal fade" id="modalEditarPlan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Editar Plan de Mejora</h5>
                    <div class="small text-muted" id="editarPlanContexto">Plan seleccionado</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" enctype="multipart/form-data" id="formEditarPlan">
                    <input type="hidden" name="accion" value="actualizar_plan">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)($evaluacionActual['id'] ?? 0) ?>">
                    <input type="hidden" name="plan_id" id="edit_plan_id" value="0">

                    <div class="mb-3">
                        <label class="form-label">Acción de mejora</label>
                        <textarea name="accion_mejora" id="edit_accion_mejora" class="form-control rounded-3" rows="4" required></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Responsable</label>
                            <select name="responsable_id" id="edit_responsable_id" class="form-select rounded-3">
                                <option value="0">Sin asignar</option>
                                <?php foreach ($usuarios as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>"><?= h($u['nombre_usuario']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Fecha compromiso</label>
                            <input type="date" name="fecha_compromiso" id="edit_fecha_compromiso" class="form-control rounded-3" required>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Estado</label>
                            <select name="estado" id="edit_estado" class="form-select rounded-3">
                                <option value="pendiente">Pendiente</option>
                                <option value="en_proceso">En proceso</option>
                                <option value="en_revision">En revisión</option>
                                <option value="cerrado">Cerrado</option>
                                <option value="cancelado">Cancelado</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Avance %</label>
                            <input type="number" name="avance_porcentaje" id="edit_avance" min="0" max="100" class="form-control rounded-3" required>
                        </div>
                    </div>

                    <div class="mb-3 mt-3">
                        <label class="form-label">Observación / Seguimiento</label>
                        <textarea name="observacion" id="edit_observacion" class="form-control rounded-3" rows="3"></textarea>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Evidencia de cierre / respaldo de avance</label>
                        <input type="file" name="evidencia_cierre" class="form-control rounded-3" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt,.zip,.rar">
                        <div class="form-text">Opcional. Máximo 20 MB. Recomendado al cerrar el plan.</div>
                    </div>

                    <div class="alert alert-warning rounded-4 small">
                        <i class="bi bi-info-circle me-1"></i>
                        Si marcas el plan como <strong>Cerrado</strong>, se registrará automáticamente usuario y fecha de cierre.
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary rounded-3"><i class="bi bi-save me-1"></i>Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalCrear = document.getElementById('modalCrearPlan');
    if (modalCrear) {
        modalCrear.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('crear_resultado_id').value = btn.getAttribute('data-resultado-id') || '0';
            document.getElementById('crearPlanContexto').innerText = btn.getAttribute('data-contexto') || 'Brecha seleccionada';
            document.getElementById('crearPlanElemento').innerHTML = '<strong>Elemento:</strong> ' + (btn.getAttribute('data-elemento') || 'Sin detalle');
        });
    }

    const modalEditar = document.getElementById('modalEditarPlan');
    if (modalEditar) {
        modalEditar.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('edit_plan_id').value = btn.getAttribute('data-plan-id') || '0';
            document.getElementById('edit_accion_mejora').value = btn.getAttribute('data-accion') || '';
            document.getElementById('edit_responsable_id').value = btn.getAttribute('data-responsable') || '0';
            document.getElementById('edit_fecha_compromiso').value = btn.getAttribute('data-fecha') || '';
            document.getElementById('edit_estado').value = btn.getAttribute('data-estado') || 'pendiente';
            document.getElementById('edit_avance').value = btn.getAttribute('data-avance') || '0';
            document.getElementById('edit_observacion').value = btn.getAttribute('data-observacion') || '';
            document.getElementById('editarPlanContexto').innerText = btn.getAttribute('data-contexto') || 'Plan seleccionado';
        });
    }

    const formCrear = document.getElementById('formCrearPlan');
    if (formCrear) {
        formCrear.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Crear plan de mejora?',
                text: 'Se registrará el plan asociado a la brecha No Cumple seleccionada.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Crear plan',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                confirmButtonColor: '#dc3545'
            }).then(result => {
                if (result.isConfirmed) formCrear.submit();
            });
        });
    }

    const formEditar = document.getElementById('formEditarPlan');
    if (formEditar) {
        formEditar.addEventListener('submit', function (e) {
            e.preventDefault();
            const estado = document.getElementById('edit_estado')?.value || '';
            const avance = parseInt(document.getElementById('edit_avance')?.value || '0', 10);

            if (estado === 'cerrado' && avance < 100) {
                Swal.fire({
                    title: 'Cerrar con avance menor a 100%',
                    text: 'Se recomienda dejar el avance en 100% antes de cerrar el plan.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Cerrar igual',
                    cancelButtonText: 'Corregir',
                    reverseButtons: true
                }).then(result => {
                    if (result.isConfirmed) formEditar.submit();
                });
                return;
            }

            Swal.fire({
                title: '¿Guardar cambios?',
                text: 'Se actualizará el seguimiento del plan de mejora.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Guardar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                confirmButtonColor: '#0d6efd'
            }).then(result => {
                if (result.isConfirmed) formEditar.submit();
            });
        });
    }

    document.querySelectorAll('.form-cancelar-plan').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Cancelar plan?',
                text: 'El plan quedará marcado como cancelado y no se considerará activo.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Cancelar plan',
                cancelButtonText: 'Volver',
                reverseButtons: true,
                confirmButtonColor: '#dc3545'
            }).then(result => {
                if (result.isConfirmed) form.submit();
            });
        });
    });
});
</script>
</body>
</html>
