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

if (
    !usuarioTienePermiso('Acreditación') &&
    !usuarioTienePermiso('Acreditación', 'Evaluación')
) {
    header('Location: menu.php');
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

function existeTabla(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
        return false;
    }

    $sql = "SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = ?
            LIMIT 1";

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

    $sql = "SELECT COUNT(*) AS total
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?";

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

function columnaExisteTabla(mysqli $db, string $tabla, string $columna): bool
{
    return existeColumna($db, $tabla, $columna);
}

function obtenerColumnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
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

function badgeResultado(string $estado): string
{
    switch ($estado) {
        case 'cumple':
            return '<span class="badge rounded-pill bg-success badge-resultado-dinamico">Cumple</span>';
        case 'no_cumple':
            return '<span class="badge rounded-pill bg-danger badge-resultado-dinamico">No cumple</span>';
        case 'no_aplica':
            return '<span class="badge rounded-pill bg-secondary badge-resultado-dinamico">No aplica</span>';
        default:
            return '<span class="badge rounded-pill bg-light text-dark border badge-resultado-dinamico">Pendiente</span>';
    }
}

function tieneCeldasVisibles(array $nodo): bool
{
    if (isset($nodo['matriz'])) {
        foreach ($nodo['matriz'] as $fila) {
            foreach ($fila as $celda) {
                if (empty($celda['bloqueado_no_aplica'])) {
                    return true;
                }
            }
        }
        return false;
    }

    foreach (($nodo['componentes'] ?? []) as $componente) {
        if (tieneCeldasVisibles($componente)) {
            return true;
        }
    }

    foreach (($nodo['caracteristicas'] ?? []) as $caracteristica) {
        if (tieneCeldasVisibles($caracteristica)) {
            return true;
        }
    }

    return false;
}

function registrarAuditoriaEvaluacion(
    mysqli $db,
    int $usuario_id,
    string $accion,
    string $tabla_afectada,
    ?int $registro_id = null,
    string $detalle = ''
): void {
    if ($usuario_id <= 0 || !existeTabla($db, 'acreditacion_auditoria')) {
        return;
    }

    $modulo = 'Acreditación - Evaluación';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $sql = "INSERT INTO acreditacion_auditoria
            (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param('isssiss', $usuario_id, $modulo, $accion, $tabla_afectada, $registro_id, $detalle, $ip);
        $stmt->execute();
        $stmt->close();
    }
}

$colEstablecimiento = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colUsuario         = obtenerColumnaDisponible($dbPrincipal, 'usuarios', ['nombre_cuenta', 'nombre', 'nombres', 'usuario', 'run']);

$tieneUpdatedAtResultados = existeColumna($dbAcreditacion, 'acreditacion_resultados', 'updated_at');
$tieneTablaAplicabilidadCaracteristicas = existeTabla($dbAcreditacion, 'acreditacion_establecimiento_caracteristicas');
$tieneTablaAplicabilidadPuntos = existeTabla($dbAcreditacion, 'acreditacion_establecimiento_puntos');

$tieneEliminadoEvidencias       = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'eliminado');
$tieneEliminadoPorEvidencias    = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'eliminado_por');
$tieneEliminadoAtEvidencias     = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'eliminado_at');
$tieneMotivoEliminacionEvid     = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'motivo_eliminacion');
$tieneVersionActualEvidencias   = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'es_version_actual');
$tieneEstadoRevisionEvidencias  = existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'estado_revision');
$tieneEliminadoEvaluaciones     = existeColumna($dbAcreditacion, 'acreditacion_evaluaciones', 'eliminado');

$usuario_id_sesion = (int)($_SESSION['id_usuario'] ?? 0);









$rol_sesion = (int)(
    $_SESSION['tipos_roles']
    ?? $_SESSION['rol_id']
    ?? $_SESSION['id_rol']
    ?? $_SESSION['usuario']['tipos_roles']
    ?? $_SESSION['usuario']['rol_id']
    ?? $_SESSION['usuario']['id_rol']
    ?? 0
);

$rol_nombre_sesion = strtolower(trim((string)(
    $_SESSION['nombre_rol']
    ?? $_SESSION['rol_nombre']
    ?? $_SESSION['tipo_rol']
    ?? $_SESSION['tipo_usuario']
    ?? $_SESSION['usuario']['nombre_rol']
    ?? $_SESSION['usuario']['rol_nombre']
    ?? $_SESSION['usuario']['tipo_rol']
    ?? $_SESSION['usuario']['tipo_usuario']
    ?? ''
)));

$esAdministrador = ($rol_sesion === 1)
    || in_array($rol_nombre_sesion, ['administrador', 'admin', 'super administrador', 'superadmin'], true)
    || strpos($rol_nombre_sesion, 'administrador') !== false;

$puedeCrearEvaluacion = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Crear Evaluación')
    || usuarioTienePermiso('Acreditación', 'Evaluación');

$puedeEditarResultado = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Editar Resultado')
    || usuarioTienePermiso('Acreditación', 'Evaluación');

$puedeCambiarEstadoEvaluacion = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Cambiar Estado Evaluación')
    || usuarioTienePermiso('Acreditación', 'Evaluación');

$puedeEliminarEvaluacion = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Eliminar Evaluación');

$puedeGestionarEvidencia = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Subir Evidencia')
    || usuarioTienePermiso('Acreditación', 'Evidencias');

$puedeEliminarEvidencia = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Eliminar Evidencia');

$puedeEliminarResultado = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Eliminar Resultado');

$evaluacion_id = isset($_GET['evaluacion_id']) ? entero($_GET['evaluacion_id']) : 0;
if ($evaluacion_id <= 0 && isset($_POST['evaluacion_id_hidden'])) {
    $evaluacion_id = entero($_POST['evaluacion_id_hidden']);
}






$accesoTodosEstablecimientos = !empty($_SESSION['acceso_todos_establecimientos'])
    || $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');

$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];
$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));







if (!$accesoTodosEstablecimientos && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0) {

    $idsBackup = [];
    $nombresBackup = [];
    $establecimientoPrincipalId = 0;
    $ubicacionActual = '';

    $sqlBackup = "
        SELECT 
            e.id,
            e.nombre,
            ue.es_principal
        FROM usuario_establecimiento ue
        INNER JOIN establecimientos e 
            ON e.id = ue.establecimiento_id
        WHERE ue.usuario_id = ?
          AND e.estado = 1
        ORDER BY ue.es_principal DESC, e.nombre ASC
    ";

    if ($stmtBackup = $dbPrincipal->prepare($sqlBackup)) {
        $stmtBackup->bind_param("i", $usuario_id_sesion);
        $stmtBackup->execute();
        $resBackup = $stmtBackup->get_result();

        while ($rowBackup = $resBackup->fetch_assoc()) {
            $idEst = (int)$rowBackup['id'];
            $nomEst = trim($rowBackup['nombre']);
            $esPrincipal = (int)$rowBackup['es_principal'];

            $idsBackup[] = $idEst;
            $nombresBackup[] = $nomEst;

            if ($ubicacionActual === '' || $esPrincipal === 1) {
                $ubicacionActual = $nomEst;
                $establecimientoPrincipalId = $idEst;
            }
        }

        $stmtBackup->close();
    }

    if (!empty($idsBackup)) {
        $idsEstablecimientosSesion = array_values(array_unique($idsBackup));

        $_SESSION['ubicaciones_ids'] = $idsEstablecimientosSesion;
        $_SESSION['establecimientos_permitidos_ids'] = $idsEstablecimientosSesion;
        $_SESSION['ubicaciones_permitidas'] = $nombresBackup;
        $_SESSION['ubicacion_actual'] = $ubicacionActual;
        $_SESSION['establecimiento_id'] = $establecimientoPrincipalId;
        $_SESSION['establecimiento_principal_id'] = $establecimientoPrincipalId;
        $_SESSION['acceso_todos_establecimientos'] = false;
    }
}

if (!$accesoTodosEstablecimientos && empty($idsEstablecimientosSesion)) {
    $mensaje_error = 'No tiene establecimientos asignados para trabajar en el módulo de acreditación.';
}

function establecimientoPermitidoSesion(int $establecimiento_id, bool $accesoTodos, array $idsPermitidos): bool
{
    if ($establecimiento_id <= 0) {
        return false;
    }

    if ($accesoTodos) {
        return true;
    }

    return in_array($establecimiento_id, $idsPermitidos, true);
}

function evaluacionPermitidaSesion(mysqli $dbAcreditacion, int $evaluacion_id, bool $accesoTodos, array $idsPermitidos): bool
{
    if ($evaluacion_id <= 0) {
        return false;
    }

    if ($accesoTodos) {
        return true;
    }

    if (empty($idsPermitidos)) {
        return false;
    }

    $sql = "SELECT establecimiento_id 
            FROM acreditacion_evaluaciones 
            WHERE id = ? 
            LIMIT 1";

    if (!$stmt = $dbAcreditacion->prepare($sql)) {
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









if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $accion = limpiar($_POST['accion']);

     
     
    if ($_POST['accion'] === 'listar_evidencias_modal') {
        header('Content-Type: application/json; charset=utf-8');

        if (!validarCsrf()) {
            echo json_encode(['status' => 'error', 'message' => 'Token de seguridad inválido.']);
            exit;
        }

        $evaluacion_id_post = entero($_POST['evaluacion_id'] ?? 0);
        $elemento_id = entero($_POST['elemento_id'] ?? 0);
        $punto_verificacion_id = entero($_POST['punto_verificacion_id'] ?? 0);

        if ($evaluacion_id_post <= 0 || $elemento_id <= 0 || $punto_verificacion_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos para listar evidencias.']);
            exit;
        }

            if (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                echo json_encode(['status' => 'error', 'message' => 'No tiene permiso para ver evidencias de esta evaluación.']);
                exit;
            }


        $tieneTipoEvidencia = columnaExisteTabla($dbAcreditacion, 'acreditacion_evidencias', 'tipo_evidencia');
        $campoTipo = $tieneTipoEvidencia ? 'tipo_evidencia' : "'' AS tipo_evidencia";
        $campoEstadoRevision = $tieneEstadoRevisionEvidencias ? 'estado_revision' : "'' AS estado_revision";
        $condicionEvidenciasActivas = '';
        if ($tieneEliminadoEvidencias) {
            $condicionEvidenciasActivas .= ' AND COALESCE(eliminado, 0) = 0';
        }
        if ($tieneVersionActualEvidencias) {
            $condicionEvidenciasActivas .= ' AND COALESCE(es_version_actual, 1) = 1';
        }

        $html = '';
        $sql = "SELECT id, nombre_archivo, ruta_archivo, descripcion, $campoTipo, $campoEstadoRevision, fecha_subida
                FROM acreditacion_evidencias
                WHERE evaluacion_id = ?
                  AND elemento_id = ?
                  AND punto_verificacion_id = ?
                  $condicionEvidenciasActivas
                ORDER BY id DESC";

        if ($stmt = $dbAcreditacion->prepare($sql)) {
            $stmt->bind_param("iii", $evaluacion_id_post, $elemento_id, $punto_verificacion_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $totalEvidenciasModal = $res ? (int)$res->num_rows : 0;

            if (!$res || $totalEvidenciasModal === 0) {
                $html = '<div class="alert alert-light border rounded-4 text-center text-muted mb-0">
                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                            No existen evidencias registradas para este punto y elemento medible.
                         </div>';
            } else {
                $html .= '<div class="list-group list-group-flush">';

                while ($ev = $res->fetch_assoc()) {
                    $id = (int)$ev['id'];
                    $nombre = h($ev['nombre_archivo'] ?? 'Archivo');
                    $ruta = h($ev['ruta_archivo'] ?? '#');
                    $descripcion = h($ev['descripcion'] ?? '');
                    $tipo = h($ev['tipo_evidencia'] ?? 'Sin tipo');
                    $fecha = !empty($ev['fecha_subida']) ? h(date('d-m-Y H:i', strtotime($ev['fecha_subida']))) : 'Sin fecha';
                    $estadoRev = h($ev['estado_revision'] ?? '');

                    $html .= '<div class="list-group-item px-0">
                                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="fw-bold text-truncate">
                                            <i class="bi bi-file-earmark-text me-1"></i>' . $nombre . '
                                        </div>
                                        <div class="small text-muted">Tipo: ' . ($tipo !== '' ? $tipo : 'Sin tipo') . ' · Subido: ' . $fecha . ($estadoRev !== '' ? ' · Estado: ' . $estadoRev : '') . '</div>';

                    if ($descripcion !== '') {
                        $html .= '<div class="small mt-1 text-secondary">' . $descripcion . '</div>';
                    }

                    $html .= '      </div>
                                    <div class="d-flex gap-2 flex-shrink-0">
                                        <a href="' . $ruta . '" target="_blank" class="btn btn-sm btn-outline-primary rounded-3">
                                            <i class="bi bi-eye me-1"></i>Ver
                                        </a>';

                    if ($GLOBALS['puedeEliminarEvidencia'] ?? false) {
                        $html .= '<button type="button"
                                         class="btn btn-sm btn-outline-danger rounded-3 btn-eliminar-evidencia-modal"
                                         data-id="' . $id . '">
                                            <i class="bi bi-trash me-1"></i>Eliminar
                                  </button>';
                    }

                    $html .= '      </div>
                                </div>
                              </div>';
                }

                $html .= '</div>';
            }

            $stmt->close();
            echo json_encode(['status' => 'success', 'html' => $html, 'total' => $totalEvidenciasModal]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'No fue posible listar evidencias: ' . $dbAcreditacion->error]);
        exit;
    }

     
     
     
    if ($_POST['accion'] === 'subir_evidencia_modal') {
        header('Content-Type: application/json; charset=utf-8');

        if (!validarCsrf()) {
            echo json_encode(['status' => 'error', 'message' => 'Token de seguridad inválido.']);
            exit;
        }

        if (!$puedeGestionarEvidencia) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes permisos para subir evidencias.']);
            exit;
        }

        $evaluacion_id_post = entero($_POST['evaluacion_id'] ?? 0);
        $caracteristica_id = entero($_POST['caracteristica_id'] ?? 0);
        $elemento_id = entero($_POST['elemento_id'] ?? 0);
        $punto_verificacion_id = entero($_POST['punto_verificacion_id'] ?? 0);
        $descripcion = limpiar($_POST['descripcion'] ?? '');
        $tipo_evidencia = limpiar($_POST['tipo_evidencia'] ?? '');
        $subido_por = entero($_SESSION['id_usuario'] ?? 0);

        if ($evaluacion_id_post <= 0 || $caracteristica_id <= 0 || $elemento_id <= 0 || $punto_verificacion_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos para asociar la evidencia.']);
            exit;
        }

                if (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                    echo json_encode(['status' => 'error', 'message' => 'No tiene permiso para subir evidencias en esta evaluación.']);
                    exit;
                }


        if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['status' => 'error', 'message' => 'Debes seleccionar un archivo válido.']);
            exit;
        }

        $archivo = $_FILES['archivo'];
        $nombreOriginal = basename((string)$archivo['name']);
        $tmp = (string)$archivo['tmp_name'];
        $size = (int)$archivo['size'];
        $maxSize = 20 * 1024 * 1024;

        if ($size <= 0 || $size > $maxSize) {
            echo json_encode(['status' => 'error', 'message' => 'El archivo supera el máximo permitido de 20 MB o está vacío.']);
            exit;
        }

        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        $extPermitidas = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'zip', 'rar'];

        if (!in_array($ext, $extPermitidas, true)) {
            echo json_encode(['status' => 'error', 'message' => 'La extensión del archivo no está permitida.']);
            exit;
        }

        $directorioBase = __DIR__ . '/uploads/acreditacion/evidencias/';
        $directorioEvaluacion = $directorioBase . 'evaluacion_' . $evaluacion_id_post . '/';

        if (!is_dir($directorioEvaluacion) && !mkdir($directorioEvaluacion, 0775, true)) {
            echo json_encode(['status' => 'error', 'message' => 'No fue posible crear el directorio de evidencias.']);
            exit;
        }

        $nombreSeguro = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $rutaFisica = $directorioEvaluacion . $nombreSeguro;
        $rutaRelativa = 'uploads/acreditacion/evidencias/evaluacion_' . $evaluacion_id_post . '/' . $nombreSeguro;

        if (!move_uploaded_file($tmp, $rutaFisica)) {
            echo json_encode(['status' => 'error', 'message' => 'No fue posible guardar el archivo en el servidor.']);
            exit;
        }

         
        $resultado_id = null;
        $sqlRes = "SELECT id
                   FROM acreditacion_resultados
                   WHERE evaluacion_id = ?
                     AND elemento_id = ?
                     AND punto_verificacion_id = ?
                   LIMIT 1";

        if ($stmtRes = $dbAcreditacion->prepare($sqlRes)) {
            $stmtRes->bind_param("iii", $evaluacion_id_post, $elemento_id, $punto_verificacion_id);
            $stmtRes->execute();
            $resResultado = $stmtRes->get_result();
            $rowResultado = $resResultado->fetch_assoc();

            if ($rowResultado && isset($rowResultado['id'])) {
                $resultado_id = (int)$rowResultado['id'];
            }

            $stmtRes->close();
        }

        $tieneTipoEvidencia = columnaExisteTabla($dbAcreditacion, 'acreditacion_evidencias', 'tipo_evidencia');
        $stmt = null;

        if ($resultado_id === null) {
            if ($tieneTipoEvidencia) {
                $sql = "INSERT INTO acreditacion_evidencias
                        (evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, resultado_id, nombre_archivo, ruta_archivo, descripcion, tipo_evidencia, subido_por, fecha_subida)
                        VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, NOW())";
                $stmt = $dbAcreditacion->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("iiiissssi", $evaluacion_id_post, $caracteristica_id, $elemento_id, $punto_verificacion_id, $nombreOriginal, $rutaRelativa, $descripcion, $tipo_evidencia, $subido_por);
                }
            } else {
                $sql = "INSERT INTO acreditacion_evidencias
                        (evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, resultado_id, nombre_archivo, ruta_archivo, descripcion, subido_por, fecha_subida)
                        VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, NOW())";
                $stmt = $dbAcreditacion->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("iiiisssi", $evaluacion_id_post, $caracteristica_id, $elemento_id, $punto_verificacion_id, $nombreOriginal, $rutaRelativa, $descripcion, $subido_por);
                }
            }
        } else {
            if ($tieneTipoEvidencia) {
                $sql = "INSERT INTO acreditacion_evidencias
                        (evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, resultado_id, nombre_archivo, ruta_archivo, descripcion, tipo_evidencia, subido_por, fecha_subida)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $dbAcreditacion->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("iiiiissssi", $evaluacion_id_post, $caracteristica_id, $elemento_id, $punto_verificacion_id, $resultado_id, $nombreOriginal, $rutaRelativa, $descripcion, $tipo_evidencia, $subido_por);
                }
            } else {
                $sql = "INSERT INTO acreditacion_evidencias
                        (evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, resultado_id, nombre_archivo, ruta_archivo, descripcion, subido_por, fecha_subida)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $dbAcreditacion->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("iiiiisssi", $evaluacion_id_post, $caracteristica_id, $elemento_id, $punto_verificacion_id, $resultado_id, $nombreOriginal, $rutaRelativa, $descripcion, $subido_por);
                }
            }
        }

        if (!$stmt) {
            @unlink($rutaFisica);
            echo json_encode(['status' => 'error', 'message' => 'Error al preparar registro de evidencia: ' . $dbAcreditacion->error]);
            exit;
        }

        if (!$stmt->execute()) {
            @unlink($rutaFisica);
            echo json_encode(['status' => 'error', 'message' => 'No fue posible registrar la evidencia: ' . $stmt->error]);
            $stmt->close();
            exit;
        }

        $evidencia_nueva_id = (int)$stmt->insert_id;
        $stmt->close();

        registrarAuditoriaEvaluacion(
            $dbAcreditacion,
            $usuario_id_sesion,
            'subir_evidencia_desde_evaluacion',
            'acreditacion_evidencias',
            $evidencia_nueva_id,
            'Se subió evidencia desde evaluación ID ' . $evaluacion_id_post . ', elemento ID ' . $elemento_id . ', punto ID ' . $punto_verificacion_id
        );

        echo json_encode(['status' => 'success', 'message' => 'Evidencia subida correctamente.']);
        exit;
    }

     
     
     
    if ($_POST['accion'] === 'eliminar_evidencia_modal') {
        header('Content-Type: application/json; charset=utf-8');

        if (!validarCsrf()) {
            echo json_encode(['status' => 'error', 'message' => 'Token de seguridad inválido.']);
            exit;
        }

        if (!$puedeEliminarEvidencia) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes permisos para eliminar evidencias.']);
            exit;
        }

        $evidencia_id = entero($_POST['evidencia_id'] ?? 0);

        if ($evidencia_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Evidencia inválida.']);
            exit;
        }

        $rutaArchivo = '';
            $sqlBuscar = "SELECT ruta_archivo, evaluacion_id FROM acreditacion_evidencias WHERE id = ? LIMIT 1";

        if ($stmt = $dbAcreditacion->prepare($sqlBuscar)) {
            $stmt->bind_param("i", $evidencia_id);
            $stmt->execute();
            $res = $stmt->get_result();
                    $row = $res ? $res->fetch_assoc() : null;

                    if (!$row) {
                        $stmt->close();
                        echo json_encode(['status' => 'error', 'message' => 'No se encontró la evidencia.']);
                        exit;
                    }

                    $rutaArchivo = $row['ruta_archivo'] ?? '';
                    $evaluacionEvidenciaId = (int)($row['evaluacion_id'] ?? 0);
                    $stmt->close();

            if (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacionEvidenciaId, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                echo json_encode(['status' => 'error', 'message' => 'No tiene permiso para eliminar esta evidencia.']);
                exit;
            }
        }

        if ($tieneEliminadoEvidencias) {
            $sets = ['eliminado = 1'];
            $typesDel = '';
            $paramsDel = [];

            if ($tieneEliminadoPorEvidencias) {
                $sets[] = 'eliminado_por = ?';
                $typesDel .= 'i';
                $paramsDel[] = $usuario_id_sesion;
            }
            if ($tieneEliminadoAtEvidencias) {
                $sets[] = 'eliminado_at = NOW()';
            }
            if ($tieneMotivoEliminacionEvid) {
                $sets[] = 'motivo_eliminacion = ?';
                $typesDel .= 's';
                $paramsDel[] = 'Eliminada desde modal de evaluación.';
            }

            $sqlDel = "UPDATE acreditacion_evidencias SET " . implode(', ', $sets) . " WHERE id = ?";
            $typesDel .= 'i';
            $paramsDel[] = $evidencia_id;

            if ($stmt = $dbAcreditacion->prepare($sqlDel)) {
                $stmt->bind_param($typesDel, ...$paramsDel);

                if ($stmt->execute()) {
                    registrarAuditoriaEvaluacion(
                        $dbAcreditacion,
                        $usuario_id_sesion,
                        'eliminar_evidencia_logica_desde_evaluacion',
                        'acreditacion_evidencias',
                        $evidencia_id,
                        'Se marcó como eliminada una evidencia desde la evaluación.'
                    );
                    echo json_encode(['status' => 'success', 'message' => 'Evidencia eliminada lógicamente correctamente.']);
                    $stmt->close();
                    exit;
                }

                $stmt->close();
            }
        } else {
            $sqlDel = "DELETE FROM acreditacion_evidencias WHERE id = ?";

            if ($stmt = $dbAcreditacion->prepare($sqlDel)) {
                $stmt->bind_param("i", $evidencia_id);

                if ($stmt->execute()) {
                    if ($rutaArchivo !== '') {
                        $rutaFisica = __DIR__ . '/' . $rutaArchivo;
                        if (file_exists($rutaFisica)) {
                            @unlink($rutaFisica);
                        }
                    }
                    registrarAuditoriaEvaluacion($dbAcreditacion, $usuario_id_sesion, 'eliminar_evidencia_fisica_desde_evaluacion', 'acreditacion_evidencias', $evidencia_id, 'Se eliminó físicamente evidencia por no existir eliminación lógica.');
                    echo json_encode(['status' => 'success', 'message' => 'Evidencia eliminada correctamente.']);
                    $stmt->close();
                    exit;
                }

                $stmt->close();
            }
        }

        echo json_encode(['status' => 'error', 'message' => 'No fue posible eliminar la evidencia.']);
        exit;
    }


    if ($accion === 'crear_evaluacion') {
        if (!$puedeCrearEvaluacion) {
            $mensaje_error = 'No tienes permiso para crear evaluaciones.';
        } elseif (!validarCsrf()) {
            $mensaje_error = 'Token de seguridad inválido.';
        } else {
            $pauta_id           = entero($_POST['pauta_id'] ?? 0);
            $establecimiento_id = entero($_POST['establecimiento_id'] ?? 0);
            $nombre             = limpiar($_POST['nombre'] ?? '');
            $fecha_inicio       = limpiar($_POST['fecha_inicio'] ?? date('Y-m-d'));
            $estado             = limpiar($_POST['estado'] ?? 'abierta');
            $responsable_id     = entero($_SESSION['id_usuario'] ?? 0);

                if ($pauta_id <= 0 || $establecimiento_id <= 0 || $nombre === '') {
                    $mensaje_error = 'Debes completar pauta, establecimiento y nombre de la evaluación.';
                } elseif (!establecimientoPermitidoSesion($establecimiento_id, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                    $mensaje_error = 'No tiene permiso para crear evaluaciones en el establecimiento seleccionado.';
                } elseif (!in_array($estado, ['abierta', 'en_revision', 'cerrada'], true)) {
                    $mensaje_error = 'Estado de evaluación inválido.';
                } else {
                $sql = "INSERT INTO acreditacion_evaluaciones
                        (pauta_id, establecimiento_id, nombre, responsable_id, fecha_inicio, estado)
                        VALUES (?, ?, ?, ?, ?, ?)";

                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('iisiss', $pauta_id, $establecimiento_id, $nombre, $responsable_id, $fecha_inicio, $estado);

                    if ($stmt->execute()) {
                        $nuevo_id = (int)$stmt->insert_id;
                        $stmt->close();
                        registrarAuditoriaEvaluacion(
                            $dbAcreditacion,
                            $usuario_id_sesion,
                            'crear_evaluacion',
                            'acreditacion_evaluaciones',
                            $nuevo_id,
                            'Se creó evaluación "' . $nombre . '" para establecimiento ID ' . $establecimiento_id
                        );
                        header('Location: AcreditacionEvaluacion.php?evaluacion_id=' . $nuevo_id . '&ok=1');
                        exit();
                    }

                    $mensaje_error = 'No fue posible crear la evaluación: ' . $stmt->error;
                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar la creación de evaluación: ' . $dbAcreditacion->error;
                }
            }
        }
    }

    if ($accion === 'guardar_resultado') {
        $esAjax = isset($_POST['is_ajax']) && $_POST['is_ajax'] == '1';
        $estado = '';

        if (!validarCsrf()) {
            $mensaje_error = 'Token de seguridad inválido.';
        } else {
            $evaluacion_id_post    = entero($_POST['evaluacion_id_hidden'] ?? 0);
            $elemento_id           = entero($_POST['elemento_id'] ?? 0);
            $punto_verificacion_id = entero($_POST['punto_verificacion_id'] ?? 0);
            $estado                = limpiar($_POST['estado'] ?? '');
            $observacion           = limpiar($_POST['observacion'] ?? '');
            $usuario_id            = entero($_SESSION['id_usuario'] ?? 0);


                if (!$puedeEditarResultado) {
                    $mensaje_error = 'No tienes permiso para editar resultados de evaluación.';
                } elseif ($evaluacion_id_post <= 0 || $elemento_id <= 0 || $punto_verificacion_id <= 0 || !in_array($estado, ['cumple', 'no_cumple', 'no_aplica'], true)) {
                    $mensaje_error = 'Datos inválidos para guardar el resultado.';
                } elseif (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                    $mensaje_error = 'No tiene permiso para guardar resultados en esta evaluación.';
                } else {

                $updateExtra = $tieneUpdatedAtResultados ? ', updated_at = NOW()' : '';

                $sql = "INSERT INTO acreditacion_resultados
                        (evaluacion_id, elemento_id, punto_verificacion_id, estado, observacion, usuario_id, fecha_revision)
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE
                            estado = VALUES(estado),
                            observacion = VALUES(observacion),
                            usuario_id = VALUES(usuario_id),
                            fecha_revision = NOW()
                            $updateExtra";

                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('iiissi', $evaluacion_id_post, $elemento_id, $punto_verificacion_id, $estado, $observacion, $usuario_id);

                    if ($stmt->execute()) {
                        $resultado_guardado_id = (int)$stmt->insert_id;
                        if ($resultado_guardado_id <= 0) {
                            $sqlBuscarResultado = "SELECT id FROM acreditacion_resultados WHERE evaluacion_id = ? AND elemento_id = ? AND punto_verificacion_id = ? LIMIT 1";
                            if ($stmtBR = $dbAcreditacion->prepare($sqlBuscarResultado)) {
                                $stmtBR->bind_param('iii', $evaluacion_id_post, $elemento_id, $punto_verificacion_id);
                                $stmtBR->execute();
                                $resBR = $stmtBR->get_result();
                                $rowBR = $resBR ? $resBR->fetch_assoc() : null;
                                $resultado_guardado_id = (int)($rowBR['id'] ?? 0);
                                $stmtBR->close();
                            }
                        }

                        registrarAuditoriaEvaluacion(
                            $dbAcreditacion,
                            $usuario_id_sesion,
                            'guardar_resultado_evaluacion',
                            'acreditacion_resultados',
                            $resultado_guardado_id > 0 ? $resultado_guardado_id : null,
                            'Evaluación ID ' . $evaluacion_id_post . ', elemento ID ' . $elemento_id . ', punto ID ' . $punto_verificacion_id . ', estado: ' . $estado
                        );

                        $mensaje_exito = 'Resultado guardado correctamente.';
                        $evaluacion_id = $evaluacion_id_post;
                    } else {
                        $mensaje_error = 'No fue posible guardar el resultado: ' . $stmt->error;
                    }

                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar guardado de resultado: ' . $dbAcreditacion->error;
                }
            }
        }

        if ($esAjax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($mensaje_error !== '') {
                echo json_encode(['status' => 'error', 'message' => $mensaje_error]);
            } else {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'Guardado correctamente.',
                    'badge'   => badgeResultado($estado),
                    'fecha'   => 'Actualizado: ' . date('d-m-Y H:i')
                ]);
            }
            exit();
        }
    }


    if ($accion === 'eliminar_resultado') {
        header('Content-Type: application/json; charset=utf-8');

        if (!validarCsrf()) {
            echo json_encode(['status' => 'error', 'message' => 'Token de seguridad inválido.']);
            exit;
        }

        if (!$puedeEliminarResultado) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes permiso para eliminar resultados.']);
            exit;
        }

        $evaluacion_id_post    = entero($_POST['evaluacion_id_hidden'] ?? 0);
        $elemento_id           = entero($_POST['elemento_id'] ?? 0);
        $punto_verificacion_id = entero($_POST['punto_verificacion_id'] ?? 0);

        if ($evaluacion_id_post <= 0 || $elemento_id <= 0 || $punto_verificacion_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Datos inválidos para eliminar el resultado.']);
            exit;
        }

        if (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
            echo json_encode(['status' => 'error', 'message' => 'No tiene permiso para eliminar resultados de esta evaluación.']);
            exit;
        }

        $resultado_id = 0;
        $sqlBuscarResultado = "SELECT id
                               FROM acreditacion_resultados
                               WHERE evaluacion_id = ?
                                 AND elemento_id = ?
                                 AND punto_verificacion_id = ?
                               LIMIT 1";

        if ($stmtBR = $dbAcreditacion->prepare($sqlBuscarResultado)) {
            $stmtBR->bind_param('iii', $evaluacion_id_post, $elemento_id, $punto_verificacion_id);
            $stmtBR->execute();
            $resBR = $stmtBR->get_result();
            $rowBR = $resBR ? $resBR->fetch_assoc() : null;
            $resultado_id = (int)($rowBR['id'] ?? 0);
            $stmtBR->close();
        }

        if ($resultado_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'No existe un resultado guardado para eliminar.']);
            exit;
        }

         
        if (existeTabla($dbAcreditacion, 'acreditacion_planes_mejora')) {
            $sqlPlanes = "SELECT COUNT(*) AS total
                          FROM acreditacion_planes_mejora
                          WHERE resultado_id = ?
                            AND estado <> 'cancelado'";
            if ($stmtPlanes = $dbAcreditacion->prepare($sqlPlanes)) {
                $stmtPlanes->bind_param('i', $resultado_id);
                $stmtPlanes->execute();
                $resPlanes = $stmtPlanes->get_result();
                $rowPlanes = $resPlanes ? $resPlanes->fetch_assoc() : null;
                $stmtPlanes->close();

                if ((int)($rowPlanes['total'] ?? 0) > 0) {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Este resultado tiene un plan de mejora asociado. Debe cancelar/cerrar el plan antes de eliminar el resultado.'
                    ]);
                    exit;
                }
            }
        }

        $dbAcreditacion->begin_transaction();
        try {
             
            if (existeColumna($dbAcreditacion, 'acreditacion_evidencias', 'resultado_id')) {
                $sqlUpdEv = "UPDATE acreditacion_evidencias SET resultado_id = NULL WHERE resultado_id = ?";
                if ($stmtUpdEv = $dbAcreditacion->prepare($sqlUpdEv)) {
                    $stmtUpdEv->bind_param('i', $resultado_id);
                    $stmtUpdEv->execute();
                    $stmtUpdEv->close();
                }
            }

            $sqlDelRes = "DELETE FROM acreditacion_resultados WHERE id = ? LIMIT 1";
            if (!$stmtDelRes = $dbAcreditacion->prepare($sqlDelRes)) {
                throw new Exception($dbAcreditacion->error);
            }

            $stmtDelRes->bind_param('i', $resultado_id);
            $stmtDelRes->execute();

            if ($stmtDelRes->affected_rows <= 0) {
                throw new Exception('No se pudo eliminar el resultado.');
            }

            $stmtDelRes->close();
            $dbAcreditacion->commit();

            registrarAuditoriaEvaluacion(
                $dbAcreditacion,
                $usuario_id_sesion,
                'eliminar_resultado_evaluacion',
                'acreditacion_resultados',
                $resultado_id,
                'Se eliminó resultado de evaluación ID ' . $evaluacion_id_post . ', elemento ID ' . $elemento_id . ', punto ID ' . $punto_verificacion_id
            );

            echo json_encode([
                'status' => 'success',
                'message' => 'Resultado eliminado correctamente.',
                'badge' => badgeResultado(''),
                'fecha' => 'Sin registrar'
            ]);
            exit;
        } catch (Exception $e) {
            $dbAcreditacion->rollback();
            echo json_encode(['status' => 'error', 'message' => 'No fue posible eliminar el resultado: ' . $e->getMessage()]);
            exit;
        }
    }

    if ($accion === 'eliminar_evaluacion') {
        if (!validarCsrf()) {
            $mensaje_error = 'Token de seguridad inválido.';
        } elseif (!$puedeEliminarEvaluacion) {
            $mensaje_error = 'No tienes permisos para eliminar evaluaciones.';
        } else {
            $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);

            if ($evaluacion_id_post <= 0) {
                $mensaje_error = 'Evaluación inválida para eliminar.';
            } elseif (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                $mensaje_error = 'No tiene permiso para eliminar esta evaluación.';
            } else {
                $dbAcreditacion->begin_transaction();
                try {
                    $sqlResultados = "DELETE FROM acreditacion_resultados WHERE evaluacion_id = ?";
                    if ($stmtRes = $dbAcreditacion->prepare($sqlResultados)) {
                        $stmtRes->bind_param('i', $evaluacion_id_post);
                        $stmtRes->execute();
                        $stmtRes->close();
                    }

                    $sqlEvaluacion = "DELETE FROM acreditacion_evaluaciones WHERE id = ?";
                    if (!$stmtEv = $dbAcreditacion->prepare($sqlEvaluacion)) {
                        throw new Exception($dbAcreditacion->error);
                    }

                    $stmtEv->bind_param('i', $evaluacion_id_post);
                    $stmtEv->execute();

                    if ($stmtEv->affected_rows <= 0) {
                        throw new Exception('No se encontró la evaluación o ya fue eliminada.');
                    }

                    $stmtEv->close();
                    $dbAcreditacion->commit();

                    registrarAuditoriaEvaluacion(
                        $dbAcreditacion,
                        $usuario_id_sesion,
                        'eliminar_evaluacion',
                        'acreditacion_evaluaciones',
                        $evaluacion_id_post,
                        'Se eliminó evaluación y sus resultados asociados.'
                    );

                    header('Location: AcreditacionEvaluacion.php?eliminada=1');
                    exit();
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'No fue posible eliminar la evaluación: ' . $e->getMessage();
                }
            }
        }
    }

    if ($accion === 'cambiar_estado_evaluacion') {
        if (!$puedeCambiarEstadoEvaluacion) {
            $mensaje_error = 'No tienes permiso para cambiar el estado de evaluaciones.';
        } elseif (!validarCsrf()) {
            $mensaje_error = 'Token de seguridad inválido.';
        } else {
            $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);
            $nuevo_estado       = limpiar($_POST['nuevo_estado'] ?? '');

                    if ($evaluacion_id_post <= 0 || !in_array($nuevo_estado, ['abierta', 'en_revision', 'cerrada'], true)) {
                        $mensaje_error = 'No fue posible cambiar el estado.';
                    } elseif (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id_post, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                        $mensaje_error = 'No tiene permiso para cambiar el estado de esta evaluación.';
                    } else {
                $fecha_cierre = ($nuevo_estado === 'cerrada') ? date('Y-m-d') : null;

                $sql = "UPDATE acreditacion_evaluaciones
                        SET estado = ?, fecha_cierre = ?
                        WHERE id = ?";

                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('ssi', $nuevo_estado, $fecha_cierre, $evaluacion_id_post);

                    if ($stmt->execute()) {
                        registrarAuditoriaEvaluacion(
                            $dbAcreditacion,
                            $usuario_id_sesion,
                            'cambiar_estado_evaluacion',
                            'acreditacion_evaluaciones',
                            $evaluacion_id_post,
                            'Nuevo estado: ' . $nuevo_estado
                        );
                        $mensaje_exito = 'Estado de la evaluación actualizado correctamente.';
                        $evaluacion_id = $evaluacion_id_post;
                    } else {
                        $mensaje_error = 'No fue posible actualizar el estado.';
                    }

                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar actualización de estado: ' . $dbAcreditacion->error;
                }
            }
        }
    }
}

if (isset($_GET['ok']) && $_GET['ok'] === '1' && $mensaje_exito === '') {
    $mensaje_exito = 'La evaluación fue creada correctamente.';
}

if (isset($_GET['eliminada']) && $_GET['eliminada'] === '1' && $mensaje_exito === '') {
    $mensaje_exito = 'La evaluación fue eliminada correctamente.';
}




$pautas = [];
$resPautas = $dbAcreditacion->query("SELECT id, nombre, version, estado FROM acreditacion_pautas ORDER BY id DESC");
if ($resPautas) {
    while ($row = $resPautas->fetch_assoc()) {
        $pautas[] = $row;
    }
} else {
    $mensaje_error = 'Error al cargar pautas: ' . $dbAcreditacion->error;
}

$establecimientos = [];

if ($colEstablecimiento !== null) {

    if ($accesoTodosEstablecimientos) {

        $sql = "SELECT id, `$colEstablecimiento` AS nombre_est
                FROM establecimientos
                WHERE estado = 1
                ORDER BY `$colEstablecimiento` ASC";

        $resEst = $dbPrincipal->query($sql);

        if ($resEst) {
            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }
        } else {
            $mensaje_error = 'Error al cargar establecimientos: ' . $dbPrincipal->error;
        }

    } elseif (!empty($idsEstablecimientosSesion)) {

        $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $types = str_repeat('i', count($idsEstablecimientosSesion));

        $sql = "SELECT id, `$colEstablecimiento` AS nombre_est
                FROM establecimientos
                WHERE estado = 1
                  AND id IN ($placeholders)
                ORDER BY `$colEstablecimiento` ASC";

        if ($stmtEst = $dbPrincipal->prepare($sql)) {
            $stmtEst->bind_param($types, ...$idsEstablecimientosSesion);
            $stmtEst->execute();
            $resEst = $stmtEst->get_result();

            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }

            $stmtEst->close();
        } else {
            $mensaje_error = 'Error al preparar carga de establecimientos: ' . $dbPrincipal->error;
        }
    }
}




$evaluaciones = [];

if ($colEstablecimiento !== null) {

    $mapEst = [];
    foreach ($establecimientos as $est) {
        $mapEst[(int)$est['id']] = $est['nombre_est'];
    }

    $mapUsr = [];
    if ($colUsuario !== null) {
        $sqlUsr = "SELECT id, `$colUsuario` AS nombre_usuario FROM usuarios";
        $resUsr = $dbPrincipal->query($sqlUsr);

        if ($resUsr) {
            while ($u = $resUsr->fetch_assoc()) {
                $mapUsr[(int)$u['id']] = $u['nombre_usuario'];
            }
        }
    }

    if ($accesoTodosEstablecimientos) {

        $condicionEvaluacionesActivas = $tieneEliminadoEvaluaciones ? 'WHERE COALESCE(e.eliminado, 0) = 0' : '';
        $sqlEvaluaciones = "
            SELECT
                e.id,
                e.nombre,
                e.fecha_inicio,
                e.fecha_cierre,
                e.estado,
                e.establecimiento_id,
                e.responsable_id,
                p.nombre AS pauta_nombre,
                p.version AS pauta_version
            FROM acreditacion_evaluaciones e
            INNER JOIN acreditacion_pautas p ON p.id = e.pauta_id
            $condicionEvaluacionesActivas
            ORDER BY e.id DESC
        ";

        $resEv = $dbAcreditacion->query($sqlEvaluaciones);

    } elseif (!empty($idsEstablecimientosSesion)) {

        $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $types = str_repeat('i', count($idsEstablecimientosSesion));

        $sqlEvaluaciones = "
            SELECT
                e.id,
                e.nombre,
                e.fecha_inicio,
                e.fecha_cierre,
                e.estado,
                e.establecimiento_id,
                e.responsable_id,
                p.nombre AS pauta_nombre,
                p.version AS pauta_version
            FROM acreditacion_evaluaciones e
            INNER JOIN acreditacion_pautas p ON p.id = e.pauta_id
            WHERE e.establecimiento_id IN ($placeholders)
              " . ($tieneEliminadoEvaluaciones ? "AND COALESCE(e.eliminado, 0) = 0" : "") . "
            ORDER BY e.id DESC
        ";

     $stmtEv = $dbAcreditacion->prepare($sqlEvaluaciones);

if ($stmtEv) {
    $stmtEv->bind_param($types, ...$idsEstablecimientosSesion);
    $stmtEv->execute();
    $resEv = $stmtEv->get_result();
} else {
    $resEv = false;
    $mensaje_error = 'Error al preparar listado de evaluaciones: ' . $dbAcreditacion->error;
}

    } else {
        $resEv = false;
    }

    if ($resEv) {
        while ($row = $resEv->fetch_assoc()) {
            $row['establecimiento_nombre'] = $mapEst[(int)$row['establecimiento_id']] ?? 'Sin establecimiento';
            $row['responsable_nombre'] = $mapUsr[(int)$row['responsable_id']] ?? null;
            $evaluaciones[] = $row;
        }

        if (isset($stmtEv) && $stmtEv instanceof mysqli_stmt) {
            $stmtEv->close();
        }
    } elseif (!$accesoTodosEstablecimientos && empty($idsEstablecimientosSesion)) {
         
    } else {
        $mensaje_error = 'Error al cargar evaluaciones: ' . $dbAcreditacion->error;
    }
}




$evaluacionActual = null;

if ($evaluacion_id > 0) {
    if (!evaluacionPermitidaSesion($dbAcreditacion, $evaluacion_id, $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
        $mensaje_error = 'No tiene permiso para acceder a esta evaluación.';
        $evaluacion_id = 0;
    }
}

if ($evaluacion_id > 0) {
    $sql = "
        SELECT
            e.*,
            p.nombre AS pauta_nombre,
            p.version AS pauta_version,
            p.descripcion AS pauta_descripcion
        FROM acreditacion_evaluaciones e
        INNER JOIN acreditacion_pautas p ON p.id = e.pauta_id
        WHERE e.id = ?
          " . ($tieneEliminadoEvaluaciones ? "AND COALESCE(e.eliminado, 0) = 0" : "") . "
        LIMIT 1
    ";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $evaluacion_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $evaluacionActual = $res->fetch_assoc();
        $stmt->close();

        if ($evaluacionActual) {
            $evaluacionActual['establecimiento_nombre'] = 'Sin establecimiento';

            foreach ($establecimientos as $est) {
                if ((int)$est['id'] === (int)$evaluacionActual['establecimiento_id']) {
                    $evaluacionActual['establecimiento_nombre'] = $est['nombre_est'];
                    break;
                }
            }

            $evaluacionActual['responsable_nombre'] = null;

            if ($colUsuario !== null) {
                $sqlU = "SELECT `$colUsuario` AS nombre_usuario FROM usuarios WHERE id = ? LIMIT 1";

                if ($stmtU = $dbPrincipal->prepare($sqlU)) {
                    $stmtU->bind_param('i', $evaluacionActual['responsable_id']);
                    $stmtU->execute();
                    $resU = $stmtU->get_result();
                    $u = $resU->fetch_assoc();
                    $evaluacionActual['responsable_nombre'] = $u['nombre_usuario'] ?? null;
                    $stmtU->close();
                }
            }
        }
    } else {
        $mensaje_error = 'Error al cargar evaluación actual: ' . $dbAcreditacion->error;
    }
}




$estructura = [];
$resumen = [
    'total_celdas' => 0,
    'evaluadas' => 0,
    'cumple' => 0,
    'no_cumple' => 0,
    'no_aplica' => 0,
    'ocultas_no_aplica' => 0,
    'porcentaje_global' => 0
];

if ($evaluacionActual) {
    $establecimientoEvalId = (int)$evaluacionActual['establecimiento_id'];
    $evaluacionEvalId = (int)$evaluacionActual['id'];
    $pautaEvalId = (int)$evaluacionActual['pauta_id'];

    $selectAplicabilidadCaracteristica = $tieneTablaAplicabilidadCaracteristicas
        ? 'COALESCE(aec.aplica, 1) AS caracteristica_aplica, aec.motivo_no_aplica AS caracteristica_motivo_no_aplica,'
        : '1 AS caracteristica_aplica, NULL AS caracteristica_motivo_no_aplica,';

    $joinAplicabilidadCaracteristica = $tieneTablaAplicabilidadCaracteristicas
        ? 'LEFT JOIN acreditacion_establecimiento_caracteristicas aec ON aec.caracteristica_id = ca.id AND aec.establecimiento_id = ?'
        : '';

    $selectAplicabilidadPunto = $tieneTablaAplicabilidadPuntos
        ? 'COALESCE(aep.aplica, 1) AS punto_aplica, aep.motivo_no_aplica AS punto_motivo_no_aplica,'
        : '1 AS punto_aplica, NULL AS punto_motivo_no_aplica,';

    $joinAplicabilidadPunto = $tieneTablaAplicabilidadPuntos
        ? 'LEFT JOIN acreditacion_establecimiento_puntos aep ON aep.punto_nombre = pv.nombre AND aep.establecimiento_id = ?'
        : '';

    $condicionEvidenciasSubquery = '';
    if ($tieneEliminadoEvidencias) {
        $condicionEvidenciasSubquery .= ' AND COALESCE(ev.eliminado, 0) = 0';
    }
    if ($tieneVersionActualEvidencias) {
        $condicionEvidenciasSubquery .= ' AND COALESCE(ev.es_version_actual, 1) = 1';
    }

    $sql = "
        SELECT
            a.id AS ambito_id,
            a.codigo AS ambito_codigo,
            a.nombre AS ambito_nombre,
            a.descripcion AS ambito_descripcion,
            a.orden_visual AS ambito_orden,

            c.id AS componente_id,
            c.codigo AS componente_codigo,
            c.nombre AS componente_nombre,
            c.descripcion AS componente_descripcion,
            c.orden_visual AS componente_orden,

            ca.id AS caracteristica_id,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            ca.descripcion AS caracteristica_descripcion,
            ca.umbral_texto,
            ca.umbral_porcentaje,
            ca.observaciones AS caracteristica_observaciones,
            ca.obligatoria,
            ca.orden_visual AS caracteristica_orden,

            $selectAplicabilidadCaracteristica

            pv.id AS punto_id,
            pv.codigo AS punto_codigo,
            pv.nombre AS punto_nombre,
            pv.observacion AS punto_observacion,
            pv.orden_visual AS punto_orden,

            $selectAplicabilidadPunto

            e.id AS elemento_id,
            e.codigo AS elemento_codigo,
            e.descripcion AS elemento_descripcion,
            e.orden_visual AS elemento_orden,

            ep.id AS relacion_id,

            r.id AS resultado_id,
            r.estado AS resultado_estado,
            r.observacion AS resultado_observacion,
            r.fecha_revision AS resultado_fecha,

            (
                SELECT COUNT(*)
                FROM acreditacion_evidencias ev
                WHERE ev.evaluacion_id = ?
                  AND ev.elemento_id = e.id
                  AND ev.punto_verificacion_id = pv.id
                  $condicionEvidenciasSubquery
            ) AS evidencias_total,

            (
                SELECT GROUP_CONCAT(ev.nombre_archivo SEPARATOR '||')
                FROM acreditacion_evidencias ev
                WHERE ev.evaluacion_id = ?
                  AND ev.elemento_id = e.id
                  AND ev.punto_verificacion_id = pv.id
                  $condicionEvidenciasSubquery
            ) AS evidencias_nombres

        FROM acreditacion_ambitos a
        INNER JOIN acreditacion_componentes c ON c.ambito_id = a.id
        INNER JOIN acreditacion_caracteristicas ca ON ca.componente_id = c.id
        $joinAplicabilidadCaracteristica
        INNER JOIN acreditacion_puntos_verificacion pv ON pv.caracteristica_id = ca.id
        $joinAplicabilidadPunto
        INNER JOIN acreditacion_elemento_punto ep ON ep.punto_verificacion_id = pv.id
        INNER JOIN acreditacion_elementos e ON e.id = ep.elemento_id AND e.caracteristica_id = ca.id
        LEFT JOIN acreditacion_resultados r
               ON r.evaluacion_id = ?
              AND r.elemento_id = e.id
              AND r.punto_verificacion_id = pv.id
        WHERE a.pauta_id = ?
        ORDER BY
            a.orden_visual ASC, a.id ASC,
            c.orden_visual ASC, c.id ASC,
            ca.orden_visual ASC, ca.id ASC,
            pv.orden_visual ASC, pv.id ASC,
            e.orden_visual ASC, e.id ASC
    ";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        if ($tieneTablaAplicabilidadCaracteristicas && $tieneTablaAplicabilidadPuntos) {
            $stmt->bind_param('iiiiii', $evaluacionEvalId, $evaluacionEvalId, $establecimientoEvalId, $establecimientoEvalId, $evaluacionEvalId, $pautaEvalId);
        } elseif ($tieneTablaAplicabilidadCaracteristicas) {
            $stmt->bind_param('iiiii', $evaluacionEvalId, $evaluacionEvalId, $establecimientoEvalId, $evaluacionEvalId, $pautaEvalId);
        } elseif ($tieneTablaAplicabilidadPuntos) {
            $stmt->bind_param('iiiii', $evaluacionEvalId, $evaluacionEvalId, $establecimientoEvalId, $evaluacionEvalId, $pautaEvalId);
        } else {
            $stmt->bind_param('iiii', $evaluacionEvalId, $evaluacionEvalId, $evaluacionEvalId, $pautaEvalId);
        }

        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $ambito_id = (int)$row['ambito_id'];
            $componente_id = (int)$row['componente_id'];
            $caracteristica_id = (int)$row['caracteristica_id'];
            $punto_id = (int)$row['punto_id'];
            $elemento_id = (int)$row['elemento_id'];

            $caracteristicaAplica = (int)($row['caracteristica_aplica'] ?? 1);
            $puntoAplica = (int)($row['punto_aplica'] ?? 1);

            if (!isset($estructura[$ambito_id])) {
                $estructura[$ambito_id] = [
                    'id' => $ambito_id,
                    'codigo' => $row['ambito_codigo'],
                    'nombre' => $row['ambito_nombre'],
                    'descripcion' => $row['ambito_descripcion'],
                    'componentes' => []
                ];
            }

            if (!isset($estructura[$ambito_id]['componentes'][$componente_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id] = [
                    'id' => $componente_id,
                    'codigo' => $row['componente_codigo'],
                    'nombre' => $row['componente_nombre'],
                    'descripcion' => $row['componente_descripcion'],
                    'caracteristicas' => []
                ];
            }

            if (!isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id] = [
                    'id' => $caracteristica_id,
                    'codigo' => $row['caracteristica_codigo'],
                    'nombre' => $row['caracteristica_nombre'],
                    'descripcion' => $row['caracteristica_descripcion'],
                    'umbral_texto' => $row['umbral_texto'],
                    'umbral_porcentaje' => (float)$row['umbral_porcentaje'],
                    'observaciones' => $row['caracteristica_observaciones'],
                    'obligatoria' => (int)$row['obligatoria'],
                    'puntos' => [],
                    'elementos' => [],
                    'matriz' => [],
                    'resumen' => [
                        'aplicables' => 0,
                        'cumple' => 0,
                        'no_cumple' => 0,
                        'no_aplica' => 0,
                        'ocultas_no_aplica' => 0,
                        'porcentaje' => 0,
                        'cumple_umbral' => false
                    ]
                ];
            }

            if (!isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['puntos'][$punto_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['puntos'][$punto_id] = [
                    'id' => $punto_id,
                    'codigo' => $row['punto_codigo'],
                    'nombre' => $row['punto_nombre'],
                    'observacion' => $row['punto_observacion'],
                    'aplica' => $puntoAplica,
                    'motivo_no_aplica' => $row['punto_motivo_no_aplica'] ?? ''
                ];
            }

            if (!isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['elementos'][$elemento_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['elementos'][$elemento_id] = [
                    'id' => $elemento_id,
                    'codigo' => $row['elemento_codigo'],
                    'descripcion' => $row['elemento_descripcion']
                ];
            }

            $estadoResultado = $row['resultado_estado'] ?? '';
            $observacionResultado = $row['resultado_observacion'] ?? '';
            $bloqueadoNoAplica = false;
            $motivoNoAplica = '';

            if ($caracteristicaAplica === 0) {
                $bloqueadoNoAplica = true;
                $estadoResultado = 'no_aplica';
                $motivoNoAplica = $row['caracteristica_motivo_no_aplica'] ?: 'Característica configurada como No aplica para este establecimiento.';
            }

            if ($puntoAplica === 0) {
                $bloqueadoNoAplica = true;
                $estadoResultado = 'no_aplica';
                $motivoNoAplica = $row['punto_motivo_no_aplica'] ?: 'Punto de verificación configurado como No aplica para este establecimiento.';
            }

            if ($bloqueadoNoAplica && $observacionResultado === '') {
                $observacionResultado = $motivoNoAplica;
            }

            $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['matriz'][$punto_id][$elemento_id] = [
                'resultado_id' => $row['resultado_id'] ?? null,
                'estado' => $estadoResultado,
                'observacion' => $observacionResultado,
                'fecha_revision' => $row['resultado_fecha'] ?? null,
                'bloqueado_no_aplica' => $bloqueadoNoAplica,
                'motivo_no_aplica' => $motivoNoAplica,
                'evidencias_total' => (int)($row['evidencias_total'] ?? 0),
                'evidencias_nombres' => $row['evidencias_nombres'] ?? ''
            ];

            if ($bloqueadoNoAplica) {
                $resumen['ocultas_no_aplica']++;
                continue;
            }

            $resumen['total_celdas']++;
            if ($estadoResultado !== '') {
                $resumen['evaluadas']++;

                if ($estadoResultado === 'cumple') {
                    $resumen['cumple']++;
                } elseif ($estadoResultado === 'no_cumple') {
                    $resumen['no_cumple']++;
                } elseif ($estadoResultado === 'no_aplica') {
                    $resumen['no_aplica']++;
                }
            }
        }

        $stmt->close();
    } else {
        $mensaje_error = 'Error al cargar matriz de evaluación: ' . $dbAcreditacion->error;
    }

    foreach ($estructura as &$ambito) {
        foreach ($ambito['componentes'] as &$componente) {
            foreach ($componente['caracteristicas'] as &$caracteristica) {
                $aplicables = 0;
                $cumpleCount = 0;
                $noCumpleCount = 0;
                $noAplicaCount = 0;
                $ocultasNoAplica = 0;

                foreach ($caracteristica['matriz'] as $filaPunto) {
                    foreach ($filaPunto as $celda) {
                        if (!empty($celda['bloqueado_no_aplica'])) {
                            $ocultasNoAplica++;
                            continue;
                        }

                        $estado = $celda['estado'] ?? '';

                        if ($estado === 'no_aplica') {
                            $noAplicaCount++;
                            continue;
                        }

                        if ($estado === 'cumple') {
                            $cumpleCount++;
                            $aplicables++;
                        } elseif ($estado === 'no_cumple') {
                            $noCumpleCount++;
                            $aplicables++;
                        }
                    }
                }

                $porcentaje = 0;
                if ($aplicables > 0) {
                    $porcentaje = round(($cumpleCount / $aplicables) * 100, 2);
                }

                $caracteristica['resumen'] = [
                    'aplicables' => $aplicables,
                    'cumple' => $cumpleCount,
                    'no_cumple' => $noCumpleCount,
                    'no_aplica' => $noAplicaCount,
                    'ocultas_no_aplica' => $ocultasNoAplica,
                    'porcentaje' => $porcentaje,
                    'cumple_umbral' => ($aplicables > 0 && $porcentaje >= (float)$caracteristica['umbral_porcentaje'])
                ];
            }
            unset($caracteristica);
        }
        unset($componente);
    }
    unset($ambito);

    $globalAplicables = $resumen['cumple'] + $resumen['no_cumple'];
    if ($globalAplicables > 0) {
        $resumen['porcentaje_global'] = round(($resumen['cumple'] / $globalAplicables) * 100, 2);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Evaluación</title>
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
            --app-cyan: #19b6d2;
            --app-purple: #6f42c1;
            --app-green: #198754;
            --app-yellow: #ffc107;
            --radius-lg: 18px;
            --radius-md: 14px;
            --shadow-soft: 0 10px 24px rgba(15, 23, 42, 0.06);
            --shadow-hover: 0 12px 28px rgba(15, 23, 42, 0.10);
        }

        body {
            background: var(--app-bg);
            color: var(--app-text);
        }

        .page-card,
        .panel-card,
        .mini-card,
        .tree-card {
            border: 1px solid rgba(226, 232, 240, 0.9);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-soft);
            background: var(--app-card);
        }

        .section-label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.055rem;
            color: var(--app-muted);
            font-weight: 900;
        }

        .form-label {
            font-size: 0.78rem;
            font-weight: 800;
            margin-bottom: 0.35rem;
        }

        .sticky-panel {
            position: sticky;
            top: 0.85rem;
        }

        .compact-layout .sticky-panel,
        .compact-layout .panel-card,
        .compact-layout .tree-card,
        .compact-layout .mini-card,
        .compact-layout .page-card {
            border-radius: 14px;
        }

        .compact-layout .card-body {
            padding: 0.9rem !important;
        }

        .compact-layout .result-box {
            padding: 0.65rem;
        }

        .code-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.14rem 0.45rem;
            border-radius: 999px;
            background: #eef2f7;
            color: #475569;
            font-size: 0.7rem;
            font-weight: 900;
            white-space: nowrap;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(120px, 1fr));
            gap: 0.75rem;
        }

        .kpi-card {
            min-height: 78px;
        }

        .kpi-value {
            font-size: 1.55rem;
            font-weight: 900;
            line-height: 1;
        }

        .evaluation-card {
            border: 1px solid var(--app-border);
            border-radius: var(--radius-md);
            background: #fff;
            padding: 0.85rem;
            transition: 0.2s ease;
        }

        .evaluation-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.05);
        }

        .evaluation-card.active {
            border-color: var(--app-blue);
            background: #f8fbff;
            box-shadow: 0 0 0 0.16rem rgba(13, 110, 253, .08);
        }

        .evaluation-list {
            max-height: 420px;
            overflow-y: auto;
            padding-right: 0.15rem;
        }

        .custom-accordion .accordion-item {
            background: transparent;
        }

        .custom-accordion .accordion-button {
            border: 0;
            transition: 0.2s ease;
        }

        .custom-accordion .accordion-button:focus {
            box-shadow: none;
        }

        
        .custom-accordion .accordion-button { cursor: pointer; position: relative; z-index: 2; }
        .custom-accordion .accordion-button > * { pointer-events: none; }

        




        #accordionEval .accordion-item,
        #accordionEval .accordion-body {
            overflow: visible !important;
        }

        #accordionEval .eval-collapse {
            display: none !important;
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

        #accordionEval .eval-collapse.is-open {
            display: block !important;
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

        #accordionEval .eval-collapse > .accordion-body {
            display: block !important;
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
            visibility: visible !important;
        }

        #accordionEval .accordion-body .accordion,
        #accordionEval .accordion-body .accordion-item,
        #accordionEval .accordion-body .accordion-header {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

.custom-accordion .accordion-button:not(.collapsed) {
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
        }

        .tree-ambito.accordion-button {
            border-left: 5px solid var(--app-blue);
            background: #f8fbff;
            color: #172033;
        }

        .tree-ambito.accordion-button:not(.collapsed) {
            background: #e9f2ff;
        }

        .tree-componente.accordion-button {
            border-left: 5px solid var(--app-green);
            background: #f8fffb;
            color: #172033;
        }

        .tree-componente.accordion-button:not(.collapsed) {
            background: #e5fbee;
        }

        .tree-caracteristica.accordion-button {
            border-left: 5px solid var(--app-yellow);
            background: #fffdf6;
            color: #172033;
        }

        .tree-caracteristica.accordion-button:not(.collapsed) {
            background: #fff8e1;
        }

        .header-content {
            display: flex;
            flex-direction: column;
            width: 100%;
            padding-right: 0.8rem;
        }

        .result-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(270px, 1fr));
            gap: 0.85rem;
        }

        .result-box {
            border-radius: var(--radius-lg);
            border: 1px solid var(--app-border);
            background: #fff;
            padding: 0.85rem;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.04);
            transition: 0.18s ease;
        }

        .result-box:hover {
            border-color: #d4dce8;
            box-shadow: var(--shadow-hover);
        }

        .result-box.hidden-by-filter {
            display: none !important;
        }

        .bloque-punto-evaluacion {
            background: #eef9fc;
            border-left: 5px solid var(--app-cyan);
            border-radius: 14px;
            padding: 0.62rem 0.7rem;
            margin-bottom: 0.65rem;
            min-width: 0;
        }

        .bloque-elemento-evaluacion {
            background: #f5f1ff;
            border-left: 5px solid var(--app-purple);
            border-radius: 14px;
            padding: 0.62rem 0.7rem;
            margin-bottom: 0.65rem;
        }

        .titulo-pauta-punto,
        .titulo-pauta-elemento {
            font-size: 0.68rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.04rem;
            margin-bottom: 0.25rem;
        }

        .titulo-pauta-punto {
            color: #0b7285;
        }

        .titulo-pauta-elemento {
            color: var(--app-purple);
        }

        .nombre-punto-pauta {
            font-size: 0.92rem;
            font-weight: 900;
            color: #111827;
            line-height: 1.25;
        }

        .descripcion-elemento-pauta {
            font-size: 0.84rem;
            color: #334155;
            line-height: 1.35;
        }

        .codigo-chip-punto,
        .codigo-chip-elemento {
            display: inline-flex;
            align-items: center;
            padding: 0.09rem 0.42rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 900;
            white-space: nowrap;
        }

        .codigo-chip-punto {
            background: #d8f3f8;
            color: #0b7285;
            margin-left: 0.25rem;
        }

        .codigo-chip-elemento {
            background: #ebe3ff;
            color: var(--app-purple);
            margin-right: 0.25rem;
        }

        .obs-box {
            min-height: 62px;
            resize: vertical;
            font-size: 0.84rem;
        }

        .form-select-sm,
        .form-control-sm {
            font-size: 0.84rem;
        }

        .badge-container .badge {
            font-size: 0.68rem;
            padding: 0.34rem 0.5rem;
        }

        .fecha-container {
            color: #64748b;
            min-height: 16px;
        }


        .evidencias-cell {
            width: 100%;
            border: 1px dashed #d5dce7;
            background: #fbfcff;
            border-radius: 12px;
            padding: 0.45rem 0.6rem;
            font-size: 0.78rem;
        }

        .evidencias-cell ul {
            max-height: 72px;
            overflow: auto;
        }


        .result-box.resultado-guardado-ok {
            border-color: rgba(25, 135, 84, .55) !important;
            box-shadow: 0 0 0 .18rem rgba(25, 135, 84, .10), var(--shadow-soft);
        }

        .btn-guardar-ajax.guardado-ok {
            background: #198754 !important;
            border-color: #198754 !important;
            color: #fff !important;
        }

        .modal-evidencias-contexto {
            line-height: 1.35;
        }

        .no-aplica-ocultos-alert {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            color: #64748b;
            border-radius: 14px;
            padding: 0.7rem 0.85rem;
        }

        .toolbar-sticky {
            position: sticky;
            top: 0;
            z-index: 5;
            background: rgba(244, 247, 251, 0.88);
            backdrop-filter: blur(8px);
            padding-top: 0.35rem;
            padding-bottom: 0.35rem;
        }

        .main-layout.expanded .side-column {
            display: none;
        }

        .main-layout.expanded .main-column {
            flex: 0 0 100%;
            max-width: 100%;
            width: 100%;
        }

        @media (min-width: 1600px) {
            .result-grid {
                grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            }
        }

        @media (max-width: 1199.98px) {
            .sticky-panel {
                position: relative;
                top: 0;
            }

            .kpi-grid {
                grid-template-columns: repeat(3, minmax(120px, 1fr));
            }
        }

        @media (max-width: 767.98px) {
            .container-fluid {
                padding-left: 0.65rem !important;
                padding-right: 0.65rem !important;
            }

            .page-card .card-body {
                padding: 1rem !important;
            }

            .kpi-grid {
                grid-template-columns: repeat(2, minmax(120px, 1fr));
                gap: 0.55rem;
            }

            .result-grid {
                grid-template-columns: 1fr;
            }

            .accordion-body {
                padding-left: 0.25rem !important;
                padding-right: 0.25rem !important;
            }

            .tree-card .card-body {
                padding-left: 0.75rem !important;
                padding-right: 0.75rem !important;
            }
        }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="ajaxToast" class="toast align-items-center text-bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body" id="ajaxToastMessage">Guardado correctamente.</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
        </div>
    </div>
</div>

<div class="container-fluid px-3 px-xl-4" id="contenedorPrincipalEvaluacion">
    <div class="card page-card mb-3">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Evaluación</div>
                    <h1 class="h3 fw-bold mb-1">Evaluación de Cumplimiento</h1>
                    <p class="text-muted mb-0 small">
                        Registra cumplimiento por punto de verificación y elemento medible en una vista compacta y adaptable.
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                    <button type="button" class="btn btn-outline-secondary rounded-3" id="btnVistaCompacta">
                        <i class="bi bi-arrows-collapse me-1"></i>Vista compacta
                    </button>
                    <button type="button" class="btn btn-outline-primary rounded-3" id="btnExpandirVista">
                        <i class="bi bi-layout-sidebar-inset-reverse me-1"></i>Agrandar vista
                    </button>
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

    <div class="row g-3 main-layout" id="mainLayoutEvaluacion">
        <div class="col-12 col-xl-4 col-xxl-3 side-column">
            <div class="sticky-panel d-grid gap-3">
                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-3 px-3 pb-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <h2 class="h6 fw-bold mb-0">Nueva Evaluación</h2>
                            <button class="btn btn-sm btn-outline-secondary rounded-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseNuevaEvaluacion">
                                <i class="bi bi-chevron-down"></i>
                            </button>
                        </div>
                    </div>
                    <div class="collapse show" id="collapseNuevaEvaluacion">
                        <div class="card-body px-3 pb-3 pt-2">
                            <?php if (!$puedeCrearEvaluacion): ?>
                                <div class="alert alert-info mb-0 small">Tienes permiso para revisar evaluaciones, pero no para crear una nueva.</div>
                            <?php elseif (empty($pautas)): ?>
                                <div class="alert alert-warning mb-0 small">No hay pautas registradas.</div>
                            <?php elseif (empty($establecimientos)): ?>
                                <div class="alert alert-warning mb-0 small">No se pudieron cargar establecimientos.</div>
                            <?php else: ?>
                                <form method="POST" class="small">
                                    <input type="hidden" name="accion" value="crear_evaluacion">
                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">

                                    <div class="mb-2">
                                        <label class="form-label">Pauta</label>
                                        <select name="pauta_id" class="form-select form-select-sm rounded-3" required>
                                            <option value="">Seleccionar...</option>
                                            <?php foreach ($pautas as $p): ?>
                                                <option value="<?= (int)$p['id'] ?>">
                                                    <?= h($p['nombre']) ?><?= !empty($p['version']) ? ' - ' . h($p['version']) : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="mb-2">
                                        <label class="form-label">Establecimiento</label>
                                        <select name="establecimiento_id" class="form-select form-select-sm rounded-3" required>
                                            <option value="">Seleccionar...</option>
                                            <?php foreach ($establecimientos as $est): ?>
                                                <option value="<?= (int)$est['id'] ?>"><?= h($est['nombre_est']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="mb-2">
                                        <label class="form-label">Nombre evaluación</label>
                                        <input type="text" name="nombre" class="form-control form-control-sm rounded-3" placeholder="Ej: Evaluación Interna CESFAM" required>
                                    </div>

                                    <div class="row g-2 mb-2">
                                        <div class="col-7">
                                            <label class="form-label">Fecha inicio</label>
                                            <input type="date" name="fecha_inicio" class="form-control form-control-sm rounded-3" value="<?= h(date('Y-m-d')) ?>" required>
                                        </div>
                                        <div class="col-5">
                                            <label class="form-label">Estado</label>
                                            <select name="estado" class="form-select form-select-sm rounded-3">
                                                <option value="abierta">Abierta</option>
                                                <option value="en_revision">En revisión</option>
                                                <option value="cerrada">Cerrada</option>
                                            </select>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-sm rounded-3 w-100 fw-bold">
                                        <i class="bi bi-plus-circle me-1"></i>Crear Evaluación
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-3 px-3 pb-2">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <h2 class="h6 fw-bold mb-0">Evaluaciones</h2>
                            <span class="badge rounded-pill bg-light text-dark border"><?= count($evaluaciones) ?></span>
                        </div>
                    </div>
                    <div class="card-body px-3 pb-3 pt-0 evaluation-list">
                        <?php if (empty($evaluaciones)): ?>
                            <div class="text-muted small">No hay evaluaciones registradas todavía.</div>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                                <?php foreach ($evaluaciones as $ev): ?>
                                    <div class="evaluation-card <?= ($evaluacion_id === (int)$ev['id']) ? 'active' : '' ?>">
                                        <a href="AcreditacionEvaluacion.php?evaluacion_id=<?= (int)$ev['id'] ?>" class="text-decoration-none text-reset d-block">
                                            <div class="fw-bold text-truncate"><?= h($ev['nombre']) ?></div>
                                            <div class="small text-muted text-truncate"><?= h($ev['establecimiento_nombre']) ?></div>
                                            <div class="small text-muted text-truncate">
                                                <?= h($ev['pauta_nombre']) ?><?= !empty($ev['pauta_version']) ? ' · ' . h($ev['pauta_version']) : '' ?>
                                            </div>
                                            <div class="mt-2 d-flex justify-content-between align-items-center gap-2">
                                                <?= badgeEstadoEvaluacion($ev['estado']) ?>
                                                <span class="small text-muted"><?= h(date('d-m-Y', strtotime($ev['fecha_inicio']))) ?></span>
                                            </div>
                                        </a>

                                        <div class="mt-2 d-flex justify-content-end gap-2">
                                            <a href="AcreditacionEvaluacion.php?evaluacion_id=<?= (int)$ev['id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">
                                                <i class="bi bi-eye me-1"></i>Ver
                                            </a>
                                            <?php if ($puedeEliminarEvaluacion): ?>
                                                <form method="POST" class="form-eliminar-evaluacion" data-nombre="<?= h($ev['nombre']) ?>">
                                                    <input type="hidden" name="accion" value="eliminar_evaluacion">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$ev['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-3">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-8 col-xxl-9 main-column">
            <?php if (!$evaluacionActual): ?>
                <div class="card panel-card">
                    <div class="card-body p-5 text-center text-muted">
                        <i class="bi bi-ui-checks-grid fs-1 d-block mb-3"></i>
                        Selecciona una evaluación para comenzar.
                    </div>
                </div>
            <?php else: ?>
                <div class="card panel-card mb-3">
                    <div class="card-body p-3">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
                            <div>
                                <div class="section-label mb-1">Evaluación activa</div>
                                <h2 class="h5 fw-bold mb-1"><?= h($evaluacionActual['nombre']) ?></h2>
                                <div class="text-muted small">
                                    <?= h($evaluacionActual['establecimiento_nombre']) ?> · <?= h($evaluacionActual['pauta_nombre']) ?>
                                </div>
                                <div class="small text-muted mt-1">
                                    Inicio: <?= h(date('d-m-Y', strtotime($evaluacionActual['fecha_inicio']))) ?>
                                    <?php if (!empty($evaluacionActual['responsable_nombre'])): ?>
                                        · Responsable: <?= h($evaluacionActual['responsable_nombre']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-lg-end">
                                <?= badgeEstadoEvaluacion($evaluacionActual['estado']) ?>
                                <?php if ($puedeCambiarEstadoEvaluacion): ?>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-dark rounded-3 dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        Cambiar estado
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                                        <?php foreach (['abierta' => 'Marcar abierta', 'en_revision' => 'Marcar en revisión', 'cerrada' => 'Cerrar evaluación'] as $estadoKey => $estadoLabel): ?>
                                            <li>
                                                <form method="POST" class="px-2">
                                                    <input type="hidden" name="accion" value="cambiar_estado_evaluacion">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                    <input type="hidden" name="nuevo_estado" value="<?= h($estadoKey) ?>">
                                                    <button type="submit" class="dropdown-item <?= $estadoKey === 'cerrada' ? 'text-success' : '' ?>"><?= h($estadoLabel) ?></button>
                                                </form>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="kpi-grid mb-3">
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">Visibles</div><div class="kpi-value"><?= (int)$resumen['total_celdas'] ?></div></div></div>
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">Evaluadas</div><div class="kpi-value"><?= (int)$resumen['evaluadas'] ?></div></div></div>
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">Cumple</div><div class="kpi-value text-success"><?= (int)$resumen['cumple'] ?></div></div></div>
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">No cumple</div><div class="kpi-value text-danger"><?= (int)$resumen['no_cumple'] ?></div></div></div>
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">No aplica</div><div class="kpi-value text-secondary"><?= (int)$resumen['no_aplica'] ?></div></div></div>
                    <div class="card mini-card kpi-card"><div class="card-body p-3 text-center"><div class="small text-muted">Global</div><div class="kpi-value text-primary"><?= h((string)$resumen['porcentaje_global']) ?>%</div></div></div>
                </div>

                <?php if ((int)$resumen['ocultas_no_aplica'] > 0): ?>
                    <div class="no-aplica-ocultos-alert mb-3 small">
                        <i class="bi bi-eye-slash me-1"></i>
                        Se ocultaron <?= (int)$resumen['ocultas_no_aplica'] ?> celdas configuradas como <strong>No aplica</strong> para este establecimiento.
                    </div>
                <?php endif; ?>

                <div class="toolbar-sticky mb-2">
                    <div class="d-flex gap-2 flex-wrap align-items-center justify-content-between">
                        <div class="input-group input-group-sm" style="max-width: 420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" id="filtroCeldas" class="form-control" placeholder="Filtrar por punto, elemento o código...">
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" id="btnExpandirTodo">
                                <i class="bi bi-arrows-expand me-1"></i>Expandir
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" id="btnContraerTodo">
                                <i class="bi bi-arrows-collapse me-1"></i>Contraer
                            </button>
                        </div>
                    </div>
                </div>

                <div class="card tree-card">
                    <div class="card-header bg-white border-0 pt-3 px-3 pb-2">
                        <h2 class="h6 fw-bold mb-1">Registro por Puntos de Verificación y Elementos Medibles</h2>
                        <p class="text-muted small mb-0">Cada tarjeta representa un cruce evaluable. Los No Aplica configurados se ocultan automáticamente.</p>
                    </div>
                    <div class="card-body px-3 pb-3">
                        <?php if (empty($estructura)): ?>
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-inboxes fs-1 d-block mb-3"></i>
                                La pauta asociada no tiene estructura cargada.
                            </div>
                        <?php else: ?>
                            <div class="accordion custom-accordion" id="accordionEval">
                                <?php foreach ($estructura as $ambito): ?>
                                    <?php if (!tieneCeldasVisibles($ambito)) { continue; } ?>
                                    <div class="accordion-item border-0 mb-2">
                                        <h2 class="accordion-header" id="headingAmbEval<?= (int)$ambito['id'] ?>">
                                            <button class="accordion-button collapsed tree-ambito rounded-4 shadow-sm" type="button" data-collapse-target="#collapseAmbEval<?= (int)$ambito['id'] ?>" aria-expanded="false">
                                                <div class="header-content">
                                                    <span class="section-label mb-1">Ámbito</span>
                                                    <div><span class="code-chip me-2"><?= h($ambito['codigo']) ?></span><span class="fw-bold fs-6"><?= h($ambito['nombre']) ?></span></div>
                                                </div>
                                            </button>
                                        </h2>
                                        <div id="collapseAmbEval<?= (int)$ambito['id'] ?>" class="eval-collapse">
                                            <div class="accordion-body pt-2 pb-1 px-2 px-md-3">
                                                <?php foreach ($ambito['componentes'] as $componente): ?>
                                                    <?php if (!tieneCeldasVisibles($componente)) { continue; } ?>
                                                    <div class="accordion custom-accordion" id="accordionCompEval<?= (int)$ambito['id'] ?>">
                                                        <div class="accordion-item border-0 mb-2">
                                                            <h2 class="accordion-header" id="headingCompEval<?= (int)$componente['id'] ?>">
                                                                <button class="accordion-button collapsed tree-componente rounded-4 shadow-sm" type="button" data-collapse-target="#collapseCompEval<?= (int)$componente['id'] ?>" aria-expanded="false">
                                                                    <div class="header-content">
                                                                        <span class="section-label mb-1">Componente</span>
                                                                        <div><span class="code-chip me-2"><?= h($componente['codigo']) ?></span><span class="fw-bold"><?= h($componente['nombre']) ?></span></div>
                                                                    </div>
                                                                </button>
                                                            </h2>
                                                            <div id="collapseCompEval<?= (int)$componente['id'] ?>" class="eval-collapse">
                                                                <div class="accordion-body pt-2 pb-1 px-2 px-md-3">
                                                                    <?php foreach ($componente['caracteristicas'] as $caracteristica): ?>
                                                                        <?php if (!tieneCeldasVisibles($caracteristica)) { continue; } ?>
                                                                        <div class="accordion custom-accordion" id="accordionCarEval<?= (int)$componente['id'] ?>">
                                                                            <div class="accordion-item border-0 mb-2">
                                                                                <h2 class="accordion-header" id="headingCarEval<?= (int)$caracteristica['id'] ?>">
                                                                                    <button class="accordion-button collapsed tree-caracteristica rounded-4 shadow-sm" type="button" data-collapse-target="#collapseCarEval<?= (int)$caracteristica['id'] ?>" aria-expanded="false">
                                                                                        <div class="header-content">
                                                                                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                                                                <div>
                                                                                                    <span class="section-label d-block mb-1">Característica</span>
                                                                                                    <span class="code-chip me-2"><?= h($caracteristica['codigo']) ?></span>
                                                                                                    <span class="fw-bold"><?= h($caracteristica['nombre']) ?></span>
                                                                                                </div>
                                                                                                <div class="d-flex gap-2 align-items-center mt-2 mt-md-0">
                                                                                                    <?php if ($caracteristica['resumen']['cumple_umbral']): ?>
                                                                                                        <span class="badge rounded-pill bg-success">Cumple umbral</span>
                                                                                                    <?php else: ?>
                                                                                                        <span class="badge rounded-pill bg-danger">No cumple umbral</span>
                                                                                                    <?php endif; ?>
                                                                                                    <span class="badge rounded-pill bg-primary"><?= h((string)$caracteristica['resumen']['porcentaje']) ?>%</span>
                                                                                                </div>
                                                                                            </div>
                                                                                        </div>
                                                                                    </button>
                                                                                </h2>
                                                                                <div id="collapseCarEval<?= (int)$caracteristica['id'] ?>" class="eval-collapse">
                                                                                    <div class="accordion-body px-1 px-md-3 pt-3 pb-3">
                                                                                        <div class="row g-2 mb-3">
                                                                                            <div class="col-6 col-lg-3"><div class="result-box text-center py-2"><div class="small text-muted">Aplicables</div><div class="fs-5 fw-bold"><?= (int)$caracteristica['resumen']['aplicables'] ?></div></div></div>
                                                                                            <div class="col-6 col-lg-3"><div class="result-box text-center py-2"><div class="small text-muted">Cumple</div><div class="fs-5 fw-bold text-success"><?= (int)$caracteristica['resumen']['cumple'] ?></div></div></div>
                                                                                            <div class="col-6 col-lg-3"><div class="result-box text-center py-2"><div class="small text-muted">No cumple</div><div class="fs-5 fw-bold text-danger"><?= (int)$caracteristica['resumen']['no_cumple'] ?></div></div></div>
                                                                                            <div class="col-6 col-lg-3"><div class="result-box text-center py-2"><div class="small text-muted">Umbral Req.</div><div class="fs-6 fw-bold mt-1"><?= h($caracteristica['umbral_texto']) ?></div></div></div>
                                                                                        </div>

                                                                                        <?php if (!empty($caracteristica['descripcion'])): ?>
                                                                                            <div class="small text-muted mb-3"><?= nl2br(h($caracteristica['descripcion'])) ?></div>
                                                                                        <?php endif; ?>

                                                                                        <?php if (!empty($caracteristica['observaciones'])): ?>
                                                                                            <div class="alert alert-warning border-0 rounded-4 py-2 px-3 small mb-3">
                                                                                                <strong>Observaciones:</strong> <?= nl2br(h($caracteristica['observaciones'])) ?>
                                                                                            </div>
                                                                                        <?php endif; ?>

                                                                                        <div class="result-grid">
                                                                                            <?php foreach ($caracteristica['puntos'] as $punto): ?>
                                                                                                <?php foreach ($caracteristica['elementos'] as $elemento): ?>
                                                                                                    <?php
                                                                                                    $celda = $caracteristica['matriz'][$punto['id']][$elemento['id']] ?? [
                                                                                                        'resultado_id' => null,
                                                                                                        'estado' => '',
                                                                                                        'observacion' => '',
                                                                                                        'fecha_revision' => null,
                                                                                                        'bloqueado_no_aplica' => false,
                                                                                                        'motivo_no_aplica' => '',
                                                                                                        'evidencias_total' => 0,
                                                                                                        'evidencias_nombres' => ''
                                                                                                    ];

                                                                                                    if (!empty($celda['bloqueado_no_aplica'])) {
                                                                                                        continue;
                                                                                                    }

                                                                                                    $soloLectura = ($evaluacionActual['estado'] === 'cerrada') || !$puedeEditarResultado;
                                                                                                    $evidenciasTotal = (int)($celda['evidencias_total'] ?? 0);
                                                                                                    $evidenciasNombres = trim((string)($celda['evidencias_nombres'] ?? ''));
                                                                                                    $listaEvidencias = $evidenciasNombres !== '' ? explode('||', $evidenciasNombres) : [];
                                                                                                    ?>
                                                                                                    <div class="result-box position-relative celda-evaluable"
                                                                                                         data-estado-actual="<?= h($celda['estado']) ?>"
                                                                                                         data-evidencias-total="<?= (int)$evidenciasTotal ?>"
                                                                                                         data-elemento-id="<?= (int)$elemento['id'] ?>"
                                                                                                         data-punto-id="<?= (int)$punto['id'] ?>">
                                                                                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                                                                            <div class="bloque-punto-evaluacion flex-grow-1">
                                                                                                                <div class="titulo-pauta-punto">Puntos de Verificación</div>
                                                                                                                <div class="nombre-punto-pauta">
                                                                                                                    <?= h($punto['nombre']) ?>
                                                                                                                    <?php if (!empty($punto['codigo'])): ?>
                                                                                                                        <span class="codigo-chip-punto"><?= h($punto['codigo']) ?></span>
                                                                                                                    <?php endif; ?>
                                                                                                                </div>
                                                                                                                <?php if (!empty($punto['observacion'])): ?>
                                                                                                                    <div class="small text-muted mt-1"><?= h($punto['observacion']) ?></div>
                                                                                                                <?php endif; ?>
                                                                                                            </div>
                                                                                                            <div class="badge-container"><?= badgeResultado($celda['estado']) ?></div>
                                                                                                        </div>

                                                                                                        <div class="bloque-elemento-evaluacion">
                                                                                                            <div class="titulo-pauta-elemento">Elementos Medibles</div>
                                                                                                            <div class="descripcion-elemento-pauta">
                                                                                                                <?php if (!empty($elemento['codigo'])): ?>
                                                                                                                    <span class="codigo-chip-elemento"><?= h($elemento['codigo']) ?></span>
                                                                                                                <?php endif; ?>
                                                                                                                <?= h($elemento['descripcion']) ?>
                                                                                                            </div>
                                                                                                        </div>

                                                                                                        <form method="POST" class="form-resultado">
                                                                                                            <input type="hidden" name="is_ajax" value="1">
                                                                                                            <input type="hidden" name="accion" value="guardar_resultado">
                                                                                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                                                                            <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                                                                            <input type="hidden" name="elemento_id" value="<?= (int)$elemento['id'] ?>">
                                                                                                            <input type="hidden" name="punto_verificacion_id" value="<?= (int)$punto['id'] ?>">

                                                                                                            <div class="mb-2">
                                                                                                                <select name="estado" class="form-select form-select-sm rounded-3" <?= $soloLectura ? 'disabled' : '' ?> required>
                                                                                                                    <option value="">Seleccionar estado...</option>
                                                                                                                    <option value="cumple" <?= $celda['estado'] === 'cumple' ? 'selected' : '' ?>>Cumple</option>
                                                                                                                    <option value="no_cumple" <?= $celda['estado'] === 'no_cumple' ? 'selected' : '' ?>>No cumple</option>
                                                                                                                    <option value="no_aplica" <?= $celda['estado'] === 'no_aplica' ? 'selected' : '' ?>>No aplica</option>
                                                                                                                </select>
                                                                                                            </div>

                                                                                                            <div class="mb-2">
                                                                                                                <textarea name="observacion" class="form-control form-control-sm rounded-3 obs-box" placeholder="Observaciones..." <?= $soloLectura ? 'disabled' : '' ?>><?= h($celda['observacion']) ?></textarea>
                                                                                                            </div>

                                                                                                            <div class="small fecha-container mb-2" style="font-size: 0.7rem;">
                                                                                                                <?php if (!empty($celda['fecha_revision'])): ?>
                                                                                                                    Actualizado: <?= h(date('d-m-Y H:i', strtotime($celda['fecha_revision']))) ?>
                                                                                                                <?php else: ?>
                                                                                                                    Sin registrar
                                                                                                                <?php endif; ?>
                                                                                                            </div>

                                                                                                            <div class="evidencias-cell mb-2">
                                                                                                                <?php if ($evidenciasTotal > 0): ?>
                                                                                                                    <div class="small fw-bold text-success mb-1">
                                                                                                                        <i class="bi bi-paperclip me-1"></i>Evidencia registrada: <?= (int)$evidenciasTotal ?>
                                                                                                                    </div>
                                                                                                                    <ul class="list-unstyled small mb-0">
                                                                                                                        <?php foreach ($listaEvidencias as $nombreArchivo): ?>
                                                                                                                            <li class="text-muted text-truncate">
                                                                                                                                <i class="bi bi-file-earmark-text me-1"></i><?= h($nombreArchivo) ?>
                                                                                                                            </li>
                                                                                                                        <?php endforeach; ?>
                                                                                                                    </ul>
                                                                                                                <?php else: ?>
                                                                                                                    <div class="small text-muted">
                                                                                                                        <i class="bi bi-paperclip me-1"></i>Sin evidencia adjunta
                                                                                                                    </div>
                                                                                                                <?php endif; ?>
                                                                                                            </div>

                                                                                                            <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap">
                                                                                                                <?php if ($puedeGestionarEvidencia): ?>
                                                                                                                    <button type="button"
                                                                                                                            class="btn btn-sm btn-outline-secondary rounded-3 btn-evidencia-modal"
                                                                                                                            data-evaluacion-id="<?= (int)$evaluacionActual['id'] ?>"
                                                                                                                            data-caracteristica-id="<?= (int)$caracteristica['id'] ?>"
                                                                                                                            data-elemento-id="<?= (int)$elemento['id'] ?>"
                                                                                                                            data-punto-id="<?= (int)$punto['id'] ?>"
                                                                                                                            data-titulo-punto="<?= h($punto['nombre']) ?>"
                                                                                                                            data-titulo-elemento="<?= h(trim(($elemento['codigo'] ?? '') . ' - ' . ($elemento['descripcion'] ?? ''))) ?>">
                                                                                                                        <i class="bi bi-paperclip me-1"></i>Evidencia
                                                                                                                    </button>
                                                                                                                <?php endif; ?>

                                                                                                                <?php if ($evaluacionActual['estado'] === 'cerrada'): ?>
                                                                                                                    <span class="badge bg-dark align-self-center px-3 py-2"><i class="bi bi-lock me-1"></i>Cerrada</span>
                                                                                                                <?php else: ?>
                                                                                                                    <?php if ($puedeEliminarResultado && !empty($celda['estado'])): ?>
                                                                                                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-3 btn-eliminar-resultado">
                                                                                                                            <i class="bi bi-trash me-1"></i>Eliminar
                                                                                                                        </button>
                                                                                                                    <?php endif; ?>

                                                                                                                    <?php if ($puedeEditarResultado): ?>
                                                                                                                        <button type="submit" class="btn btn-sm btn-primary rounded-3 btn-guardar-ajax">
                                                                                                                            <i class="bi bi-save2 me-1"></i>Guardar
                                                                                                                        </button>
                                                                                                                    <?php else: ?>
                                                                                                                        <span class="badge bg-secondary align-self-center px-3 py-2"><i class="bi bi-eye me-1"></i>Solo lectura</span>
                                                                                                                    <?php endif; ?>
                                                                                                                <?php endif; ?>
                                                                                                            </div>
                                                                                                        </form>
                                                                                                    </div>
                                                                                                <?php endforeach; ?>
                                                                                            <?php endforeach; ?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

 
<div class="modal fade" id="modalEvidencias" tabindex="-1" aria-labelledby="modalEvidenciasLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header bg-light border-0 rounded-top-4">
                <div>
                    <h5 class="modal-title fw-bold" id="modalEvidenciasLabel">
                        <i class="bi bi-paperclip me-2"></i>Gestión de Evidencias
                    </h5>
                    <div class="small text-muted" id="modalEvidenciaContexto">
                        Cargando contexto...
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <form id="formSubirEvidenciaModal" enctype="multipart/form-data">
                    <input type="hidden" name="accion" value="subir_evidencia_modal">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="evaluacion_id" id="modal_evaluacion_id">
                    <input type="hidden" name="caracteristica_id" id="modal_caracteristica_id">
                    <input type="hidden" name="elemento_id" id="modal_elemento_id">
                    <input type="hidden" name="punto_verificacion_id" id="modal_punto_id">

                    <div class="row g-3">
                        <div class="col-lg-8">
                            <label class="form-label">Archivo de evidencia</label>
                            <input type="file"
                                   name="archivo"
                                   class="form-control rounded-3"
                                   accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt,.zip,.rar"
                                   required>
                            <div class="form-text">
                                Permitidos: PDF, Word, Excel, imágenes, TXT, ZIP o RAR. Máximo 20 MB.
                            </div>
                        </div>

                        <div class="col-lg-4">
                            <label class="form-label">Tipo de evidencia</label>
                            <select name="tipo_evidencia" class="form-select rounded-3">
                                <option value="">Seleccionar...</option>
                                <option value="Documento institucional">Documento institucional</option>
                                <option value="Indicador y umbral">Indicador y umbral</option>
                                <option value="Evaluación periódica">Evaluación periódica</option>
                                <option value="Pauta aplicada">Pauta aplicada</option>
                                <option value="Consolidado">Consolidado</option>
                                <option value="Acta">Acta</option>
                                <option value="Fotografía">Fotografía</option>
                                <option value="Otro">Otro</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Descripción / Observación</label>
                            <textarea name="descripcion"
                                      class="form-control rounded-3"
                                      rows="3"
                                      placeholder="Ej: Documento que respalda el cumplimiento del elemento medible."></textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" class="btn btn-primary rounded-3" id="btnSubirEvidenciaModal">
                            <i class="bi bi-cloud-arrow-up me-1"></i>Subir evidencia
                        </button>
                    </div>
                </form>

                <hr class="my-4">

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">
                        <i class="bi bi-folder2-open me-1"></i>Evidencias registradas
                    </h6>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" id="btnRefrescarEvidencias">
                        <i class="bi bi-arrow-clockwise me-1"></i>Actualizar
                    </button>
                </div>

                <div id="contenedorListadoEvidencias">
                    <div class="text-center text-muted py-4">
                        <div class="spinner-border spinner-border-sm me-2"></div>
                        Cargando evidencias...
                    </div>
                </div>
            </div>

            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">
                    Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toastElement = document.getElementById('ajaxToast');
    const ajaxToast = toastElement ? new bootstrap.Toast(toastElement, { delay: 2600 }) : null;
    const toastMessage = document.getElementById('ajaxToastMessage');
    const root = document.getElementById('contenedorPrincipalEvaluacion');
    const layout = document.getElementById('mainLayoutEvaluacion');

    function mostrarToast(tipo, mensaje) {
        if (!toastElement || !toastMessage || !ajaxToast) return;
        toastElement.classList.remove('text-bg-success', 'text-bg-danger');
        toastElement.classList.add(tipo === 'success' ? 'text-bg-success' : 'text-bg-danger');
        toastMessage.innerText = mensaje;
        ajaxToast.show();
    }

    function obtenerIdsAbiertosEvaluacion() {
        return Array.from(document.querySelectorAll('#accordionEval .eval-collapse.is-open'))
            .map(el => el.id)
            .filter(Boolean);
    }

    function guardarEstadoVisualEvaluacion() {
        sessionStorage.setItem('evalScrollY', String(window.scrollY || window.pageYOffset || 0));
        sessionStorage.setItem('evalOpenIds', JSON.stringify(obtenerIdsAbiertosEvaluacion()));
    }

    function restaurarEstadoVisualEvaluacion() {
        const idsRaw = sessionStorage.getItem('evalOpenIds');
        if (idsRaw) {
            try {
                const ids = JSON.parse(idsRaw) || [];
                ids.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) setCollapseState(el, true);
                });
            } catch (e) {
                console.warn('No fue posible restaurar acordeones:', e);
            }
        }

        const evalScrollY = sessionStorage.getItem('evalScrollY');
        if (evalScrollY !== null) {
            setTimeout(() => {
                window.scrollTo({ top: parseInt(evalScrollY, 10) || 0, behavior: 'auto' });
                sessionStorage.removeItem('evalScrollY');
            }, 180);
        }
    }


    





    function setCollapseState(collapseEl, abierto) {
        if (!collapseEl) return;

        
        collapseEl.classList.remove('collapse', 'collapsing', 'show');
        collapseEl.classList.add('eval-collapse');

        if (abierto) {
            collapseEl.classList.add('is-open');
            collapseEl.style.setProperty('display', 'block', 'important');
            collapseEl.style.setProperty('height', 'auto', 'important');
            collapseEl.style.setProperty('max-height', 'none', 'important');
            collapseEl.style.setProperty('overflow', 'visible', 'important');
            collapseEl.style.setProperty('visibility', 'visible', 'important');
            collapseEl.style.setProperty('opacity', '1', 'important');
        } else {
            collapseEl.classList.remove('is-open');
            collapseEl.style.setProperty('display', 'none', 'important');
            collapseEl.style.setProperty('height', 'auto', 'important');
            collapseEl.style.setProperty('max-height', 'none', 'important');
            collapseEl.style.setProperty('overflow', 'visible', 'important');
            collapseEl.style.setProperty('visibility', 'visible', 'important');
            collapseEl.style.setProperty('opacity', '1', 'important');
        }

        const btn = document.querySelector('[data-collapse-target="#' + collapseEl.id + '"]');
        if (btn) {
            btn.classList.toggle('collapsed', !abierto);
            btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        }

        window.dispatchEvent(new Event('resize'));
    }

    function inicializarAcordeonesEvaluacion() {
        document.querySelectorAll('#accordionEval .eval-collapse, #accordionEval .accordion-collapse').forEach(el => {
            el.classList.remove('collapse', 'collapsing', 'show');
            el.classList.add('eval-collapse');

            if (!el.classList.contains('is-open')) {
                el.style.setProperty('display', 'none', 'important');
                el.style.setProperty('height', 'auto', 'important');
                el.style.setProperty('max-height', 'none', 'important');
                el.style.setProperty('overflow', 'visible', 'important');
                el.style.setProperty('visibility', 'visible', 'important');
                el.style.setProperty('opacity', '1', 'important');
            }
        });
    }

    inicializarAcordeonesEvaluacion();
    restaurarEstadoVisualEvaluacion();

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.accordion-button[data-collapse-target]');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        const targetSelector = btn.getAttribute('data-collapse-target');
        if (!targetSelector) return;

        const collapseEl = document.querySelector(targetSelector);
        if (!collapseEl) return;

        setCollapseState(collapseEl, !collapseEl.classList.contains('is-open'));
    }, true);

    


    const modalEvidenciasEl = document.getElementById('modalEvidencias');
    const modalEvidencias = modalEvidenciasEl ? new bootstrap.Modal(modalEvidenciasEl) : null;
    const formSubirEvidencia = document.getElementById('formSubirEvidenciaModal');
    const contenedorListadoEvidencias = document.getElementById('contenedorListadoEvidencias');
    const modalContexto = document.getElementById('modalEvidenciaContexto');
    const btnRefrescarEvidencias = document.getElementById('btnRefrescarEvidencias');
    const btnSubirEvidenciaModal = document.getElementById('btnSubirEvidenciaModal');

    let evidenciaContextoActual = {
        evaluacion_id: '',
        caracteristica_id: '',
        elemento_id: '',
        punto_id: ''
    };
    let evidenciaCeldaActual = null;

    function setValorInputModal(id, valor) {
        const input = document.getElementById(id);
        if (input) input.value = valor || '';
    }

    function restaurarContextoFormularioEvidencia() {
        setValorInputModal('modal_evaluacion_id', evidenciaContextoActual.evaluacion_id);
        setValorInputModal('modal_caracteristica_id', evidenciaContextoActual.caracteristica_id);
        setValorInputModal('modal_elemento_id', evidenciaContextoActual.elemento_id);
        setValorInputModal('modal_punto_id', evidenciaContextoActual.punto_id);
    }

    function actualizarCeldaEvidenciaVisual(total) {
        if (!evidenciaCeldaActual) return;
        const totalNum = Number(total || 0);
        evidenciaCeldaActual.dataset.evidenciasTotal = String(totalNum);
        const cont = evidenciaCeldaActual.querySelector('.evidencias-cell');
        if (!cont) return;

        if (totalNum > 0) {
            cont.innerHTML = `
                <div class="small fw-bold text-success mb-1">
                    <i class="bi bi-paperclip me-1"></i>Evidencia registrada: ${totalNum}
                </div>
                <div class="small text-muted">Actualizado sin recargar la evaluación.</div>`;
        } else {
            cont.innerHTML = `
                <div class="small text-muted">
                    <i class="bi bi-paperclip me-1"></i>Sin evidencia adjunta
                </div>`;
        }
    }

    async function cargarEvidenciasModal() {
        if (!contenedorListadoEvidencias) return null;

        contenedorListadoEvidencias.innerHTML = `
            <div class="text-center text-muted py-4">
                <div class="spinner-border spinner-border-sm me-2"></div>
                Cargando evidencias...
            </div>`;

        const formData = new FormData();
        formData.append('accion', 'listar_evidencias_modal');
        formData.append('csrf_token', '<?= h($_SESSION['csrf_token']) ?>');
        formData.append('evaluacion_id', evidenciaContextoActual.evaluacion_id);
        formData.append('elemento_id', evidenciaContextoActual.elemento_id);
        formData.append('punto_verificacion_id', evidenciaContextoActual.punto_id);

        try {
            const response = await fetch(window.location.href, { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status === 'success') {
                contenedorListadoEvidencias.innerHTML = result.html || '';
                actualizarCeldaEvidenciaVisual(result.total || 0);
                return result;
            } else {
                contenedorListadoEvidencias.innerHTML = `<div class="alert alert-danger rounded-4 mb-0">${result.message || 'No fue posible cargar las evidencias.'}</div>`;
                return result;
            }
        } catch (error) {
            console.error('Error al cargar evidencias:', error);
            contenedorListadoEvidencias.innerHTML = `<div class="alert alert-danger rounded-4 mb-0">Error de conexión al cargar evidencias.</div>`;
            return { status: 'error', message: 'Error de conexión al cargar evidencias.' };
        }
    }

    document.querySelectorAll('.btn-evidencia-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            evidenciaCeldaActual = btn.closest('.result-box');
            evidenciaContextoActual = {
                evaluacion_id: btn.dataset.evaluacionId || '',
                caracteristica_id: btn.dataset.caracteristicaId || '',
                elemento_id: btn.dataset.elementoId || '',
                punto_id: btn.dataset.puntoId || ''
            };

            if (formSubirEvidencia) formSubirEvidencia.reset();
            restaurarContextoFormularioEvidencia();

            if (modalContexto) {
                modalContexto.innerHTML = `
                    <strong>Punto:</strong> ${btn.dataset.tituloPunto || 'Sin punto'}<br>
                    <strong>Elemento:</strong> ${btn.dataset.tituloElemento || 'Sin elemento'}`;
            }

            cargarEvidenciasModal();

            if (modalEvidencias) {
                modalEvidencias.show();
            } else {
                console.error('No se encontró #modalEvidencias o Bootstrap no está cargado.');
            }
        });
    });

    if (btnRefrescarEvidencias) {
        btnRefrescarEvidencias.addEventListener('click', cargarEvidenciasModal);
    }

    if (formSubirEvidencia) {
        formSubirEvidencia.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!btnSubirEvidenciaModal) return;

            const originalText = btnSubirEvidenciaModal.innerHTML;
            btnSubirEvidenciaModal.disabled = true;
            btnSubirEvidenciaModal.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Subiendo...';

            restaurarContextoFormularioEvidencia();
            const formData = new FormData(formSubirEvidencia);

            try {
                const response = await fetch(window.location.href, { method: 'POST', body: formData });
                const result = await response.json();

                if (result.status === 'success') {
                    mostrarToast('success', result.message || 'Evidencia subida correctamente.');
                    formSubirEvidencia.reset();
                    restaurarContextoFormularioEvidencia();
                    await cargarEvidenciasModal();
                    guardarEstadoVisualEvaluacion();
                } else {
                    mostrarToast('danger', result.message || 'No fue posible subir la evidencia.');
                }
            } catch (error) {
                console.error('Error al subir evidencia:', error);
                mostrarToast('danger', 'Error de conexión al subir evidencia.');
            }

            btnSubirEvidenciaModal.disabled = false;
            btnSubirEvidenciaModal.innerHTML = originalText;
        });
    }

    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-eliminar-evidencia-modal');
        if (!btn) return;

        const evidenciaId = btn.dataset.id || '';
        if (!evidenciaId) return;

        const confirmar = await Swal.fire({
            title: '¿Eliminar evidencia?',
            text: 'Se marcará como eliminada para mantener trazabilidad. No se borrará físicamente si existe eliminación lógica.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Eliminar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d'
        });

        if (!confirmar.isConfirmed) return;

        const formData = new FormData();
        formData.append('accion', 'eliminar_evidencia_modal');
        formData.append('csrf_token', '<?= h($_SESSION['csrf_token']) ?>');
        formData.append('evidencia_id', evidenciaId);

        try {
            const response = await fetch(window.location.href, { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status === 'success') {
                mostrarToast('success', result.message || 'Evidencia eliminada correctamente.');
                await cargarEvidenciasModal();
                guardarEstadoVisualEvaluacion();
            } else {
                mostrarToast('danger', result.message || 'No fue posible eliminar la evidencia.');
            }
        } catch (error) {
            console.error('Error al eliminar evidencia:', error);
            mostrarToast('danger', 'Error de conexión al eliminar evidencia.');
        }
    });


    const compactSaved = localStorage.getItem('evaluacionCompacta') === '1';
    if (compactSaved && root) {
        root.classList.add('compact-layout');
    }

    const expandedSaved = localStorage.getItem('evaluacionVistaExpandida') === '1';
    if (expandedSaved && layout) {
        layout.classList.add('expanded');
        const btn = document.getElementById('btnExpandirVista');
        if (btn) btn.innerHTML = '<i class="bi bi-layout-sidebar me-1"></i>Mostrar panel';
    }

    const btnVistaCompacta = document.getElementById('btnVistaCompacta');
    if (btnVistaCompacta) {
        btnVistaCompacta.addEventListener('click', function () {
            root.classList.toggle('compact-layout');
            localStorage.setItem('evaluacionCompacta', root.classList.contains('compact-layout') ? '1' : '0');
        });
    }

    const btnExpandirVista = document.getElementById('btnExpandirVista');
    if (btnExpandirVista && layout) {
        btnExpandirVista.addEventListener('click', function () {
            layout.classList.toggle('expanded');
            const expanded = layout.classList.contains('expanded');
            localStorage.setItem('evaluacionVistaExpandida', expanded ? '1' : '0');
            btnExpandirVista.innerHTML = expanded
                ? '<i class="bi bi-layout-sidebar me-1"></i>Mostrar panel'
                : '<i class="bi bi-layout-sidebar-inset-reverse me-1"></i>Agrandar vista';
        
            setTimeout(() => { window.dispatchEvent(new Event("resize")); }, 120);
});
    }

    function marcarFormularioComoSinCambios(form) {
        const btn = form.querySelector('.btn-guardar-ajax');
        if (!btn) return;

        const estadoSelect = form.querySelector('select[name="estado"]');
        const estadoActual = estadoSelect ? String(estadoSelect.value || '') : '';

        btn.dataset.saved = '1';
        btn.disabled = true;
        btn.classList.remove('btn-primary');

        if (estadoActual !== '') {
            btn.classList.add('btn-success', 'guardado-ok');
            btn.classList.remove('btn-outline-secondary');
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Guardado';
        } else {
            btn.classList.remove('btn-success', 'guardado-ok');
            btn.classList.add('btn-outline-secondary');
            btn.innerHTML = '<i class="bi bi-dash-circle me-1"></i>Sin cambios';
        }
    }

    function marcarFormularioComoModificado(form) {
        const btn = form.querySelector('.btn-guardar-ajax');
        if (!btn) return;
        btn.dataset.saved = '0';
        btn.classList.remove('guardado-ok', 'btn-success', 'btn-outline-secondary');
        btn.classList.add('btn-primary');
        btn.innerHTML = '<i class="bi bi-save2 me-1"></i>Guardar';
        btn.disabled = false;
    }

    document.querySelectorAll('.form-resultado').forEach(form => {
        const estadoSelect = form.querySelector('select[name="estado"]');
        const observacionTextarea = form.querySelector('textarea[name="observacion"]');

        [estadoSelect, observacionTextarea].forEach(control => {
            if (!control) return;
            control.addEventListener('change', () => marcarFormularioComoModificado(form));
            control.addEventListener('input', () => marcarFormularioComoModificado(form));
        });

        
        
        marcarFormularioComoSinCambios(form);

        form.addEventListener('submit', async function (e) {
            e.preventDefault();

            const btn = form.querySelector('.btn-guardar-ajax');
            if (!btn) return;

            const originalText = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
            btn.disabled = true;

            const formData = new FormData(form);
            const estadoNuevo = String(formData.get('estado') || '');

            try {
                const response = await fetch(window.location.href, { method: 'POST', body: formData });
                const result = await response.json();

                if (result.status === 'success') {
                    const box = form.closest('.result-box');
                    if (box) {
                        const badge = box.querySelector('.badge-container');
                        const fecha = box.querySelector('.fecha-container');
                        if (badge && result.badge) badge.innerHTML = result.badge;
                        if (fecha && result.fecha) fecha.innerText = result.fecha;
                        box.dataset.estadoActual = estadoNuevo;
                        box.classList.add('resultado-guardado-ok');
                        setTimeout(() => box.classList.remove('resultado-guardado-ok'), 1600);
                    }

                    mostrarToast('success', result.message || 'Guardado correctamente.');
                    guardarEstadoVisualEvaluacion();
                    marcarFormularioComoSinCambios(form);
                } else {
                    mostrarToast('danger', result.message || 'Error al guardar.');
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            } catch (error) {
                console.error('Error AJAX:', error);
                mostrarToast('danger', 'Error de conexión con el servidor.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        });
    });


    document.addEventListener('click', async function (e) {
        const btnEliminarResultado = e.target.closest('.btn-eliminar-resultado');
        if (!btnEliminarResultado) return;

        const form = btnEliminarResultado.closest('.form-resultado');
        if (!form) return;

        const confirmar = await Swal.fire({
            title: '¿Eliminar resultado?',
            html: '<div class="text-muted">El cruce volverá a estado <strong>Pendiente</strong>. Las evidencias se conservarán para trazabilidad.</div>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Eliminar resultado',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d'
        });

        if (!confirmar.isConfirmed) return;

        const originalText = btnEliminarResultado.innerHTML;
        btnEliminarResultado.disabled = true;
        btnEliminarResultado.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Eliminando...';

        const formData = new FormData(form);
        formData.set('accion', 'eliminar_resultado');
        formData.set('is_ajax', '1');

        try {
            const response = await fetch(window.location.href, { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status === 'success') {
                const box = form.closest('.result-box');
                const estadoSelect = form.querySelector('select[name="estado"]');
                const observacionTextarea = form.querySelector('textarea[name="observacion"]');

                if (estadoSelect) estadoSelect.value = '';
                if (observacionTextarea) observacionTextarea.value = '';

                if (box) {
                    const badge = box.querySelector('.badge-container');
                    const fecha = box.querySelector('.fecha-container');
                    if (badge && result.badge) badge.innerHTML = result.badge;
                    if (fecha && result.fecha) fecha.innerText = result.fecha;
                    box.dataset.estadoActual = '';
                    box.classList.add('resultado-guardado-ok');
                    setTimeout(() => box.classList.remove('resultado-guardado-ok'), 1600);
                }

                mostrarToast('success', result.message || 'Resultado eliminado correctamente.');
                marcarFormularioComoSinCambios(form);
                btnEliminarResultado.remove();
                guardarEstadoVisualEvaluacion();
            } else {
                mostrarToast('danger', result.message || 'No fue posible eliminar el resultado.');
                btnEliminarResultado.innerHTML = originalText;
                btnEliminarResultado.disabled = false;
            }
        } catch (error) {
            console.error('Error al eliminar resultado:', error);
            mostrarToast('danger', 'Error de conexión al eliminar resultado.');
            btnEliminarResultado.innerHTML = originalText;
            btnEliminarResultado.disabled = false;
        }
    });

    document.querySelectorAll('.form-eliminar-evaluacion').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const nombre = form.getAttribute('data-nombre') || 'esta evaluación';

            Swal.fire({
                title: '¿Eliminar evaluación?',
                html: `<div class="text-muted">Vas a eliminar <strong>${nombre}</strong> y todos sus resultados asociados.<br><br>Esta acción no se puede deshacer.</div>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d'
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });
    });

    const btnExpandirTodo = document.getElementById('btnExpandirTodo');
    const btnContraerTodo = document.getElementById('btnContraerTodo');

    if (btnExpandirTodo) {
        btnExpandirTodo.addEventListener('click', function () {
            const collapses = Array.from(document.querySelectorAll('#accordionEval .eval-collapse'));
            collapses.forEach(el => setCollapseState(el, true));
        });
    }

    if (btnContraerTodo) {
        btnContraerTodo.addEventListener('click', function () {
            const collapses = Array.from(document.querySelectorAll('#accordionEval .eval-collapse.is-open'));
            collapses.reverse().forEach(el => setCollapseState(el, false));
        });
    }

    const filtroCeldas = document.getElementById('filtroCeldas');
    if (filtroCeldas) {
        filtroCeldas.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.celda-evaluable').forEach(box => {
                const texto = box.innerText.toLowerCase();
                box.classList.toggle('hidden-by-filter', q !== '' && !texto.includes(q));
            });
        });
    }
});
</script>
</body>
</html>
