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
    function usuarioTienePermiso($menu_item, $componente = null) {
        $menu_permissions = $_SESSION['menu_permissions'] ?? [];

        if ($componente !== null) {
            return isset($menu_permissions[$menu_item]) && in_array($componente, $menu_permissions[$menu_item], true);
        }

        return isset($menu_permissions[$menu_item]);
    }
}

if (!usuarioTienePermiso('Acreditación') && !usuarioTienePermiso('Acreditación', 'Evidencias')) {
    header('Location: menu.php');
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje_exito = '';
$mensaje_error = '';

function h(?string $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function limpiar(?string $valor): string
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

function formatearTamano(int $bytes): string
{
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 2) . ' KB';
    if ($bytes < 1073741824) return round($bytes / 1048576, 2) . ' MB';
    return round($bytes / 1073741824, 2) . ' GB';
}

function iconoArchivo(string $nombre): string
{
    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

    $map = [
        'pdf'  => 'bi bi-file-earmark-pdf-fill text-danger',
        'doc'  => 'bi bi-file-earmark-word-fill text-primary',
        'docx' => 'bi bi-file-earmark-word-fill text-primary',
        'xls'  => 'bi bi-file-earmark-excel-fill text-success',
        'xlsx' => 'bi bi-file-earmark-excel-fill text-success',
        'ppt'  => 'bi bi-file-earmark-slides-fill text-warning',
        'pptx' => 'bi bi-file-earmark-slides-fill text-warning',
        'jpg'  => 'bi bi-file-earmark-image-fill text-info',
        'jpeg' => 'bi bi-file-earmark-image-fill text-info',
        'png'  => 'bi bi-file-earmark-image-fill text-info',
        'webp' => 'bi bi-file-earmark-image-fill text-info',
        'gif'  => 'bi bi-file-earmark-image-fill text-info',
        'txt'  => 'bi bi-file-earmark-text-fill text-secondary',
        'zip'  => 'bi bi-file-earmark-zip-fill text-dark',
        'rar'  => 'bi bi-file-earmark-zip-fill text-dark',
    ];

    return $map[$ext] ?? 'bi bi-file-earmark-fill text-secondary';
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
            return '<span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">Abierta</span>';
        case 'en_revision':
            return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">En revisión</span>';
        case 'cerrada':
            return '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Cerrada</span>';
        default:
            return '<span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">-</span>';
    }
}

function badgeResultado(?string $estado): string
{
    switch ($estado) {
        case 'cumple':
            return '<span class="badge bg-success">Cumple</span>';
        case 'no_cumple':
            return '<span class="badge bg-danger">No cumple</span>';
        case 'no_aplica':
            return '<span class="badge bg-secondary">No aplica</span>';
        default:
            return '<span class="badge bg-light text-dark border">Sin resultado</span>';
    }
}

function badgeEstadoRevision(?string $estado): string
{
    switch ($estado) {
        case 'borrador':
            return '<span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle"><i class="bi bi-pencil-square me-1"></i>Borrador</span>';
        case 'en_revision':
            return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-hourglass-split me-1"></i>En revisión</span>';
        case 'aprobado':
            return '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Aprobado</span>';
        case 'rechazado':
            return '<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-x-circle me-1"></i>Rechazado</span>';
        default:
            return '<span class="badge bg-light text-dark border">Sin revisión</span>';
    }
}

function registrarAuditoriaAcreditacion(mysqli $db, int $usuario_id, string $accion, string $tabla, int $registro_id, string $detalle = ''): void
{
    if ($usuario_id <= 0) {
        return;
    }

    $modulo = 'Acreditación - Evidencias';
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

function obtenerColumnaNombre(mysqli $db, string $tabla, array $opciones): ?string
{
    $columnas = [];
    $res = $db->query("SHOW COLUMNS FROM `$tabla`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $columnas[] = $row['Field'];
        }
    }

    foreach ($opciones as $columna) {
        if (in_array($columna, $columnas, true)) {
            return $columna;
        }
    }

    return null;
}

$colEstablecimiento = obtenerColumnaNombre($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colUsuario         = obtenerColumnaNombre($dbPrincipal, 'usuarios', ['nombre_cuenta', 'nombre', 'nombres', 'usuario', 'run']);

$evaluacion_id = isset($_GET['evaluacion_id']) ? entero($_GET['evaluacion_id']) : 0;
if ($evaluacion_id <= 0 && isset($_POST['evaluacion_id_hidden'])) {
    $evaluacion_id = entero($_POST['evaluacion_id_hidden']);
}

$filtro_caracteristica_id = isset($_GET['caracteristica_id']) ? entero($_GET['caracteristica_id']) : 0;
$filtro_elemento_id       = isset($_GET['elemento_id']) ? entero($_GET['elemento_id']) : 0;
$filtro_punto_id          = isset($_GET['punto_id']) ? entero($_GET['punto_id']) : 0;

$filtro_estado_revision = limpiar($_GET['estado_revision'] ?? '');
if (!in_array($filtro_estado_revision, ['borrador', 'en_revision', 'aprobado', 'rechazado'], true)) {
    $filtro_estado_revision = '';
}
$mostrar_todas_versiones = isset($_GET['todas_versiones']) && $_GET['todas_versiones'] === '1';

$usuario_id_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$rol_sesion = (int)($_SESSION['tipos_roles'] ?? 0);
$accesoTodosEstablecimientos = !empty($_SESSION['acceso_todos_establecimientos'])
    || $rol_sesion === 1
    || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');

$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];
$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));

if (!$accesoTodosEstablecimientos && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0) {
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

function establecimientoPermitidoDocumento(int $establecimiento_id, bool $accesoTodos, array $idsPermitidos): bool
{
    if ($establecimiento_id <= 0) {
        return false;
    }
    return $accesoTodos || in_array($establecimiento_id, $idsPermitidos, true);
}






if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'subir_evidencia') {
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido.';
    } else {
        $evaluacion_id_post     = entero($_POST['evaluacion_id_hidden'] ?? 0);
        $caracteristica_id      = entero($_POST['caracteristica_id'] ?? 0);
        $elemento_id            = entero($_POST['elemento_id'] ?? 0);
        $punto_verificacion_id  = entero($_POST['punto_verificacion_id'] ?? 0);
        $resultado_id           = entero($_POST['resultado_id'] ?? 0);
        $descripcion            = limpiar($_POST['descripcion'] ?? '');
        $tipo_evidencia         = limpiar($_POST['tipo_evidencia'] ?? '');
        $version_de_id          = entero($_POST['version_de_id'] ?? 0);
        $subido_por             = entero($_SESSION['id_usuario'] ?? 0);
        $usar_versionamiento = isset($_POST['usar_versionamiento']) && $_POST['usar_versionamiento'] === '1';
        $version_de_id = $usar_versionamiento ? entero($_POST['version_de_id'] ?? 0) : 0;

        if ($evaluacion_id_post <= 0) {
            $mensaje_error = 'Debes seleccionar una evaluación.';
        } elseif ($caracteristica_id <= 0 || $elemento_id <= 0 || $punto_verificacion_id <= 0) {
            $mensaje_error = 'Debes seleccionar característica, elemento medible y punto de verificación.';
        } elseif (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
            $mensaje_error = 'Debes seleccionar un archivo.';
        } else {
            $archivo = $_FILES['archivo'];

            if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $mensaje_error = 'No fue posible cargar el archivo.';
            } else {
                $nombreOriginal = $archivo['name'] ?? '';
                $tamanoArchivo  = (int)($archivo['size'] ?? 0);
                $tmp            = $archivo['tmp_name'] ?? '';
                $ext            = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));

                $permitidos = [
                    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
                    'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt', 'zip', 'rar'
                ];

                $mimesPermitidos = [
                    'pdf'  => ['application/pdf'],
                    'doc'  => ['application/msword', 'application/octet-stream'],
                    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
                    'xls'  => ['application/vnd.ms-excel', 'application/octet-stream'],
                    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
                    'ppt'  => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
                    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
                    'jpg'  => ['image/jpeg'],
                    'jpeg' => ['image/jpeg'],
                    'png'  => ['image/png'],
                    'webp' => ['image/webp'],
                    'gif'  => ['image/gif'],
                    'txt'  => ['text/plain'],
                    'zip'  => ['application/zip', 'application/x-zip-compressed'],
                    'rar'  => ['application/vnd.rar', 'application/x-rar-compressed', 'application/octet-stream'],
                ];

                if ($nombreOriginal === '' || $tmp === '' || !is_uploaded_file($tmp)) {
                    $mensaje_error = 'Archivo inválido.';
                } elseif (!in_array($ext, $permitidos, true)) {
                    $mensaje_error = 'Tipo de archivo no permitido.';
                } elseif ($tamanoArchivo > 20 * 1024 * 1024) {
                    $mensaje_error = 'El archivo supera el máximo permitido de 20 MB.';
                } else {
                    $mimeReal = '';
                    if (class_exists('finfo')) {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mimeReal = (string)$finfo->file($tmp);
                    }

                    if ($mimeReal !== '' && isset($mimesPermitidos[$ext]) && !in_array($mimeReal, $mimesPermitidos[$ext], true)) {
                        $mensaje_error = 'El tipo real del archivo no coincide con la extensión permitida.';
                    } else {
                        $baseDir   = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'acreditacion' . DIRECTORY_SEPARATOR . 'evidencias';
                        $subDir    = 'evaluacion_' . $evaluacion_id_post;
                        $targetDir = $baseDir . DIRECTORY_SEPARATOR . $subDir;

                        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true)) {
                            $mensaje_error = 'No fue posible crear el directorio de almacenamiento.';
                        } else {
                            $nombreSeguro = slugSeguro(pathinfo($nombreOriginal, PATHINFO_FILENAME));
                            if ($nombreSeguro === '') {
                                $nombreSeguro = 'archivo';
                            }

                            $nombreFinal  = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $nombreSeguro . '.' . $ext;
                            $rutaFisica   = $targetDir . DIRECTORY_SEPARATOR . $nombreFinal;
                            $rutaRelativa = 'uploads/acreditacion/evidencias/' . $subDir . '/' . $nombreFinal;

                            if (!move_uploaded_file($tmp, $rutaFisica)) {
                                $mensaje_error = 'No fue posible mover el archivo al destino final.';
                            } else {
                                 
                                if ($resultado_id <= 0) {
                                    $resultado_id = null;
                                }

                                 
                                if ($resultado_id === null && $evaluacion_id_post > 0 && $elemento_id > 0 && $punto_verificacion_id > 0) {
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
                                }
                                 
                                $documento_padre_id = null;
                                $version_numero = 1;

                                if ($version_de_id > 0) {
                                    $sqlDocBase = "SELECT id, documento_padre_id
                                                   FROM acreditacion_evidencias
                                                   WHERE id = ?
                                                     AND evaluacion_id = ?
                                                     AND eliminado = 0
                                                   LIMIT 1";
                                    if ($stmtDocBase = $dbAcreditacion->prepare($sqlDocBase)) {
                                        $stmtDocBase->bind_param('ii', $version_de_id, $evaluacion_id_post);
                                        $stmtDocBase->execute();
                                        $resDocBase = $stmtDocBase->get_result();
                                        $docBase = $resDocBase ? $resDocBase->fetch_assoc() : null;
                                        $stmtDocBase->close();

                                        if ($docBase) {
                                            $documento_padre_id = !empty($docBase['documento_padre_id']) ? (int)$docBase['documento_padre_id'] : (int)$docBase['id'];

                                            $sqlVersion = "SELECT COALESCE(MAX(version_numero), 1) + 1 AS siguiente
                                                           FROM acreditacion_evidencias
                                                           WHERE id = ? OR documento_padre_id = ?";
                                            if ($stmtVersion = $dbAcreditacion->prepare($sqlVersion)) {
                                                $stmtVersion->bind_param('ii', $documento_padre_id, $documento_padre_id);
                                                $stmtVersion->execute();
                                                $resVersion = $stmtVersion->get_result();
                                                $rowVersion = $resVersion ? $resVersion->fetch_assoc() : null;
                                                $version_numero = (int)($rowVersion['siguiente'] ?? 2);
                                                $stmtVersion->close();
                                            }

                                            $sqlDesactivar = "UPDATE acreditacion_evidencias
                                                              SET es_version_actual = 0
                                                              WHERE id = ? OR documento_padre_id = ?";
                                            if ($stmtDesactivar = $dbAcreditacion->prepare($sqlDesactivar)) {
                                                $stmtDesactivar->bind_param('ii', $documento_padre_id, $documento_padre_id);
                                                $stmtDesactivar->execute();
                                                $stmtDesactivar->close();
                                            }
                                        }
                                    }
                                }

                                $sql = "INSERT INTO acreditacion_evidencias
                                        (evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, resultado_id,
                                         tipo_evidencia, nombre_archivo, ruta_archivo, descripcion, subido_por, fecha_subida,
                                         estado_revision, documento_padre_id, version_numero, es_version_actual, eliminado)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'borrador', ?, ?, 1, 0)";

                                $stmt = $dbAcreditacion->prepare($sql);

                                if ($stmt) {
                                    $stmt->bind_param(
                                        "iiiiissssiii",
                                        $evaluacion_id_post,
                                        $caracteristica_id,
                                        $elemento_id,
                                        $punto_verificacion_id,
                                        $resultado_id,
                                        $tipo_evidencia,
                                        $nombreOriginal,
                                        $rutaRelativa,
                                        $descripcion,
                                        $subido_por,
                                        $documento_padre_id,
                                        $version_numero
                                    );

                                    if ($stmt->execute()) {
                                        $evidenciaNuevaId = (int)$stmt->insert_id;
                                        registrarAuditoriaAcreditacion($dbAcreditacion, $subido_por, $version_de_id > 0 ? 'nueva_version_evidencia' : 'subir_evidencia', 'acreditacion_evidencias', $evidenciaNuevaId, $nombreOriginal);
                                        $mensaje_exito = $version_de_id > 0 ? 'Nueva versión registrada correctamente.' : 'Evidencia subida correctamente.';
                                        $evaluacion_id = $evaluacion_id_post;
                                        $filtro_caracteristica_id = $caracteristica_id;
                                        $filtro_elemento_id = $elemento_id;
                                        $filtro_punto_id = $punto_verificacion_id;
                                    } else {
                                        if (file_exists($rutaFisica)) {
                                            @unlink($rutaFisica);
                                        }
                                        $mensaje_error = 'No fue posible registrar la evidencia: ' . $stmt->error;
                                    }

                                    $stmt->close();
                                } else {
                                    if (file_exists($rutaFisica)) {
                                        @unlink($rutaFisica);
                                    }
                                    $mensaje_error = 'Error al preparar registro de evidencia: ' . $dbAcreditacion->error;
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}






if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_evidencia') {
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido.';
    } else {
        $evidencia_id       = entero($_POST['evidencia_id'] ?? 0);
        $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);
        $motivo_eliminacion = limpiar($_POST['motivo_eliminacion'] ?? 'Eliminación lógica desde módulo de evidencias.');
        $eliminado_por      = entero($_SESSION['id_usuario'] ?? 0);

        if ($evidencia_id <= 0 || $evaluacion_id_post <= 0) {
            $mensaje_error = 'Datos inválidos para eliminar evidencia.';
        } else {
            $sqlFind = "SELECT id, ruta_archivo FROM acreditacion_evidencias WHERE id = ? AND evaluacion_id = ? AND eliminado = 0 LIMIT 1";
            if ($stmt = $dbAcreditacion->prepare($sqlFind)) {
                $stmt->bind_param("ii", $evidencia_id, $evaluacion_id_post);
                $stmt->execute();
                $res = $stmt->get_result();
                $evidencia = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if (!$evidencia) {
                    $mensaje_error = 'La evidencia no fue encontrada o ya estaba eliminada.';
                } else {
                    $sqlDel = "UPDATE acreditacion_evidencias
                               SET eliminado = 1,
                                   eliminado_por = ?,
                                   eliminado_at = NOW(),
                                   motivo_eliminacion = ?,
                                   es_version_actual = 0
                               WHERE id = ?
                               LIMIT 1";
                    if ($stmt = $dbAcreditacion->prepare($sqlDel)) {
                        $stmt->bind_param("isi", $eliminado_por, $motivo_eliminacion, $evidencia_id);
                        if ($stmt->execute()) {
                            registrarAuditoriaAcreditacion($dbAcreditacion, $eliminado_por, 'eliminar_evidencia_logica', 'acreditacion_evidencias', $evidencia_id, $motivo_eliminacion);
                            $mensaje_exito = 'Evidencia marcada como eliminada correctamente. El archivo físico se conserva para trazabilidad.';
                            $evaluacion_id = $evaluacion_id_post;
                        } else {
                            $mensaje_error = 'No fue posible eliminar la evidencia.';
                        }
                        $stmt->close();
                    } else {
                        $mensaje_error = 'Error al preparar eliminación lógica de evidencia: ' . $dbAcreditacion->error;
                    }
                }
            } else {
                $mensaje_error = 'Error al buscar evidencia: ' . $dbAcreditacion->error;
            }
        }
    }
}






if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cambiar_estado_revision') {
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido.';
    } else {
        $evidencia_id = entero($_POST['evidencia_id'] ?? 0);
        $evaluacion_id_post = entero($_POST['evaluacion_id_hidden'] ?? 0);
        $nuevo_estado = limpiar($_POST['nuevo_estado'] ?? '');
        $observacion_revision = limpiar($_POST['observacion_revision'] ?? '');
        $revisado_por = entero($_SESSION['id_usuario'] ?? 0);

        if ($evidencia_id <= 0 || $evaluacion_id_post <= 0 || !in_array($nuevo_estado, ['en_revision', 'aprobado', 'rechazado'], true)) {
            $mensaje_error = 'Datos inválidos para cambiar estado de revisión.';
        } else {
            if ($nuevo_estado === 'en_revision') {
                $sqlEstado = "UPDATE acreditacion_evidencias
                              SET estado_revision = 'en_revision',
                                  revisado_por = NULL,
                                  fecha_revision = NULL,
                                  observacion_revision = NULL
                              WHERE id = ? AND evaluacion_id = ? AND eliminado = 0
                              LIMIT 1";
                if ($stmt = $dbAcreditacion->prepare($sqlEstado)) {
                    $stmt->bind_param('ii', $evidencia_id, $evaluacion_id_post);
                }
            } else {
                $sqlEstado = "UPDATE acreditacion_evidencias
                              SET estado_revision = ?,
                                  revisado_por = ?,
                                  fecha_revision = NOW(),
                                  observacion_revision = ?
                              WHERE id = ? AND evaluacion_id = ? AND eliminado = 0
                              LIMIT 1";
                if ($stmt = $dbAcreditacion->prepare($sqlEstado)) {
                    $stmt->bind_param('sisii', $nuevo_estado, $revisado_por, $observacion_revision, $evidencia_id, $evaluacion_id_post);
                }
            }

            if (isset($stmt) && $stmt) {
                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    registrarAuditoriaAcreditacion($dbAcreditacion, $revisado_por, 'cambiar_estado_revision_' . $nuevo_estado, 'acreditacion_evidencias', $evidencia_id, $observacion_revision);
                    $mensaje_exito = 'Estado documental actualizado correctamente.';
                    $evaluacion_id = $evaluacion_id_post;
                } else {
                    $mensaje_error = 'No fue posible actualizar el estado documental.';
                }
                $stmt->close();
            } else {
                $mensaje_error = 'Error al preparar cambio de estado documental: ' . $dbAcreditacion->error;
            }
        }
    }
}






$establecimientos = [];
$usuarios = [];
$evaluaciones = [];
$caracteristicas = [];
$elementos = [];
$puntos = [];
$resultados = [];
$evidencias = [];
$resumen = [
    'total' => 0,
    'pdf' => 0,
    'imagenes' => 0,
    'otros' => 0,
    'borrador' => 0,
    'en_revision' => 0,
    'aprobado' => 0,
    'rechazado' => 0
];

if ($colEstablecimiento !== null) {
    if ($accesoTodosEstablecimientos) {
        $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est FROM establecimientos ORDER BY `$colEstablecimiento` ASC";
        $resEst = $dbPrincipal->query($sqlEst);
        if ($resEst) {
            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }
        }
    } elseif (!empty($idsEstablecimientosSesion)) {
        $placeholdersEst = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $typesEst = str_repeat('i', count($idsEstablecimientosSesion));
        $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est
                   FROM establecimientos
                   WHERE id IN ($placeholdersEst)
                   ORDER BY `$colEstablecimiento` ASC";
        if ($stmtEst = $dbPrincipal->prepare($sqlEst)) {
            $stmtEst->bind_param($typesEst, ...$idsEstablecimientosSesion);
            $stmtEst->execute();
            $resEst = $stmtEst->get_result();
            while ($row = $resEst->fetch_assoc()) {
                $establecimientos[] = $row;
            }
            $stmtEst->close();
        }
    }
}

if ($colUsuario !== null) {
    $sqlUsr = "SELECT id, `$colUsuario` AS nombre_usuario FROM usuarios";
    $resUsr = $dbPrincipal->query($sqlUsr);
    if ($resUsr) {
        while ($row = $resUsr->fetch_assoc()) {
            $usuarios[] = $row;
        }
    }
}

$mapEst = [];
foreach ($establecimientos as $est) {
    $mapEst[(int)$est['id']] = $est['nombre_est'];
}

$mapUsr = [];
foreach ($usuarios as $u) {
    $mapUsr[(int)$u['id']] = $u['nombre_usuario'];
}

$sqlEvaluaciones = "
    SELECT
        e.id,
        e.nombre,
        e.fecha_inicio,
        e.estado,
        e.establecimiento_id,
        p.nombre AS pauta_nombre,
        p.version AS pauta_version
    FROM acreditacion_evaluaciones e
    INNER JOIN acreditacion_pautas p ON p.id = e.pauta_id
";

$typesEvFiltro = '';
$paramsEvFiltro = [];
if (!$accesoTodosEstablecimientos) {
    if (!empty($idsEstablecimientosSesion)) {
        $placeholdersEv = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
        $sqlEvaluaciones .= " WHERE e.establecimiento_id IN ($placeholdersEv)";
        $typesEvFiltro = str_repeat('i', count($idsEstablecimientosSesion));
        $paramsEvFiltro = $idsEstablecimientosSesion;
    } else {
        $sqlEvaluaciones .= " WHERE 1 = 0";
    }
}
$sqlEvaluaciones .= " ORDER BY e.id DESC";

if ($stmtEv = $dbAcreditacion->prepare($sqlEvaluaciones)) {
    if ($typesEvFiltro !== '') {
        $stmtEv->bind_param($typesEvFiltro, ...$paramsEvFiltro);
    }
    $stmtEv->execute();
    $resEv = $stmtEv->get_result();
    while ($row = $resEv->fetch_assoc()) {
        $row['establecimiento_nombre'] = $mapEst[(int)$row['establecimiento_id']] ?? 'Sin establecimiento';
        $evaluaciones[] = $row;
    }
    $stmtEv->close();
} else {
    $mensaje_error = 'Error al cargar evaluaciones: ' . $dbAcreditacion->error;
}






$evaluacionActual = null;
if ($evaluacion_id > 0) {
    $sql = "
        SELECT
            e.*,
            p.nombre AS pauta_nombre,
            p.version AS pauta_version
        FROM acreditacion_evaluaciones e
        INNER JOIN acreditacion_pautas p ON p.id = e.pauta_id
        WHERE e.id = ?
        LIMIT 1
    ";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param("i", $evaluacion_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $evaluacionActual = $res->fetch_assoc();
        $stmt->close();

        if ($evaluacionActual) {
            if (!establecimientoPermitidoDocumento((int)$evaluacionActual['establecimiento_id'], $accesoTodosEstablecimientos, $idsEstablecimientosSesion)) {
                $mensaje_error = 'No tiene permiso para acceder a los documentos de esta evaluación.';
                $evaluacionActual = null;
                $evaluacion_id = 0;
            } else {
                $evaluacionActual['establecimiento_nombre'] = $mapEst[(int)$evaluacionActual['establecimiento_id']] ?? 'Sin establecimiento';
            }
        }
    } else {
        $mensaje_error = 'Error al cargar evaluación actual: ' . $dbAcreditacion->error;
    }
}






if ($evaluacionActual) {
    $pautaActualId = (int)$evaluacionActual['pauta_id'];

    $sqlCaracteristicas = "
        SELECT ca.id, ca.codigo, ca.nombre
        FROM acreditacion_caracteristicas ca
        INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
        INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
        WHERE a.pauta_id = ?
        ORDER BY ca.orden_visual ASC, ca.id ASC
    ";
    if ($stmt = $dbAcreditacion->prepare($sqlCaracteristicas)) {
        $stmt->bind_param("i", $pautaActualId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $caracteristicas[] = $row;
        }
        $stmt->close();
    }

    $sqlElementos = "
        SELECT e.id, e.codigo, e.descripcion, e.caracteristica_id, ca.codigo AS caracteristica_codigo
        FROM acreditacion_elementos e
        INNER JOIN acreditacion_caracteristicas ca ON ca.id = e.caracteristica_id
        INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
        INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
        WHERE a.pauta_id = ?
        ORDER BY ca.orden_visual ASC, ca.id ASC, e.orden_visual ASC, e.id ASC
    ";
    if ($stmt = $dbAcreditacion->prepare($sqlElementos)) {
        $stmt->bind_param("i", $pautaActualId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $elementos[] = $row;
        }
        $stmt->close();
    }

    $sqlPuntos = "
        SELECT pv.id, pv.nombre, pv.codigo, pv.caracteristica_id, ca.codigo AS caracteristica_codigo
        FROM acreditacion_puntos_verificacion pv
        INNER JOIN acreditacion_caracteristicas ca ON ca.id = pv.caracteristica_id
        INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
        INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
        WHERE a.pauta_id = ?
        ORDER BY ca.orden_visual ASC, ca.id ASC, pv.orden_visual ASC, pv.id ASC
    ";
    if ($stmt = $dbAcreditacion->prepare($sqlPuntos)) {
        $stmt->bind_param("i", $pautaActualId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $puntos[] = $row;
        }
        $stmt->close();
    }

    $sqlResultados = "
        SELECT
            r.id,
            r.estado,
            r.elemento_id,
            r.punto_verificacion_id,
            e.descripcion AS elemento_descripcion,
            pv.nombre AS punto_nombre
        FROM acreditacion_resultados r
        INNER JOIN acreditacion_elementos e ON e.id = r.elemento_id
        INNER JOIN acreditacion_puntos_verificacion pv ON pv.id = r.punto_verificacion_id
        WHERE r.evaluacion_id = ?
        ORDER BY r.fecha_revision DESC, r.id DESC
    ";
    if ($stmt = $dbAcreditacion->prepare($sqlResultados)) {
        $stmt->bind_param("i", $evaluacion_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $resultados[] = $row;
        }
        $stmt->close();
    }

    




    $where = ["ev.evaluacion_id = ?", "ev.eliminado = 0"];
    $types = "i";
    $params = [$evaluacionActual['id']];

    if ($filtro_caracteristica_id > 0) {
        $where[] = "ev.caracteristica_id = ?";
        $types .= "i";
        $params[] = $filtro_caracteristica_id;
    }

    if ($filtro_elemento_id > 0) {
        $where[] = "ev.elemento_id = ?";
        $types .= "i";
        $params[] = $filtro_elemento_id;
    }

    if ($filtro_punto_id > 0) {
        $where[] = "ev.punto_verificacion_id = ?";
        $types .= "i";
        $params[] = $filtro_punto_id;
    }

    if ($filtro_estado_revision !== '') {
        $where[] = "ev.estado_revision = ?";
        $types .= "s";
        $params[] = $filtro_estado_revision;
    }

    if (!$mostrar_todas_versiones) {
        $where[] = "ev.es_version_actual = 1";
    }

    $sqlEvidencias = "
        SELECT
            ev.*,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            el.codigo AS elemento_codigo,
            el.descripcion AS elemento_descripcion,
            pv.nombre AS punto_nombre,
            r.estado AS resultado_estado
        FROM acreditacion_evidencias ev
        LEFT JOIN acreditacion_caracteristicas ca ON ca.id = ev.caracteristica_id
        LEFT JOIN acreditacion_elementos el ON el.id = ev.elemento_id
        LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = ev.punto_verificacion_id
        LEFT JOIN acreditacion_resultados r ON r.id = ev.resultado_id
        WHERE " . implode(" AND ", $where) . "
        ORDER BY ev.fecha_subida DESC, ev.id DESC
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlEvidencias)) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $row['subido_por_nombre'] = $mapUsr[(int)$row['subido_por']] ?? null;
            $row['revisado_por_nombre'] = !empty($row['revisado_por']) ? ($mapUsr[(int)$row['revisado_por']] ?? null) : null;
            $evidencias[] = $row;

            $ext = strtolower(pathinfo($row['nombre_archivo'], PATHINFO_EXTENSION));
            $resumen['total']++;

            if ($ext === 'pdf') {
                $resumen['pdf']++;
            } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                $resumen['imagenes']++;
            } else {
                $resumen['otros']++;
            }

            $estadoRevision = (string)($row['estado_revision'] ?? 'borrador');
            if (isset($resumen[$estadoRevision])) {
                $resumen[$estadoRevision]++;
            }
        }

        $stmt->close();
    } else {
        $mensaje_error = 'Error al cargar evidencias: ' . $dbAcreditacion->error;
    }
}

function nombreCorto(?string $texto, int $max = 80): string
{
    $texto = trim((string)$texto);
    if (mb_strlen($texto, 'UTF-8') <= $max) {
        return $texto;
    }
    return mb_substr($texto, 0, $max, 'UTF-8') . '...';
}

function optionSelected(int $actual, int $valor): string
{
    return $actual === $valor ? 'selected' : '';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Evidencias</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f4f7fb; color: #111827; }
        .page-card, .panel-card, .mini-card { border: 0; border-radius: 18px; box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06); }
        .section-label { font-size: .78rem; text-transform: uppercase; letter-spacing: .5px; color: #6c757d; font-weight: 800; }
        .form-label { font-size: .82rem; font-weight: 700; }
        .sticky-panel { position: sticky; top: 1rem; }
        .evaluation-card { border: 1px solid #e9ecef; border-radius: 14px; background: #fff; padding: .9rem; transition: all .2s; }
        .evaluation-card:hover { border-color: #dee2e6; background: #f8f9fa; }
        .evaluation-card.active { border-color: #0d6efd; box-shadow: 0 0 0 .15rem rgba(13,110,253,.08); background: #f8fbff; }
        .mini-card .card-body { min-height: 88px; display: flex; flex-direction: column; justify-content: center; }
        .evidence-card { border: 1px solid #e6ebf2; border-radius: 16px; background: #fff; padding: 1rem; transition: all .18s ease-in-out; }
        .evidence-card:hover { box-shadow: 0 10px 22px rgba(15, 23, 42, 0.07); }
        .file-icon { width: 42px; height: 42px; border-radius: 12px; background: #f4f7fb; display: inline-flex; align-items: center; justify-content: center; font-size: 1.35rem; }
        .chip-soft { display: inline-flex; align-items: center; gap: .25rem; padding: .25rem .55rem; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: .75rem; font-weight: 700; }
        .filter-card { border-left: 4px solid #0d6efd; }
        .context-card { border-left: 4px solid #22b8cf; }
        .description-box { min-height: 90px; resize: vertical; }
        .btn-delete-ev { white-space: nowrap; }
        .revision-toolbar { background: #f8fafc; border: 1px dashed #dbe3ef; border-radius: 14px; padding: .65rem; }
        .version-chip { background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; }
        .old-version { opacity: .78; border-style: dashed; }
        @media (max-width: 991.98px) { .sticky-panel { position: relative; top: 0; } }
    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>

<div class="container-fluid px-0">
    <div class="card page-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Evidencias</div>
                    <h1 class="h3 fw-bold mb-1">Gestión de Evidencias</h1>
                    <p class="text-muted mb-0">Adjunta y organiza documentos, imágenes y respaldos por evaluación, característica, elemento medible y punto de verificación.</p>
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
        <div class="col-xl-4">
            <div class="sticky-panel d-grid gap-4">
                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h2 class="h5 fw-bold mb-0">Evaluaciones</h2>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <?php if (empty($evaluaciones)): ?>
                            <div class="text-muted">No hay evaluaciones registradas.</div>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                                <?php foreach ($evaluaciones as $ev): ?>
                                    <a href="AcreditacionDocumentos.php?evaluacion_id=<?= (int)$ev['id'] ?>" class="evaluation-card text-decoration-none text-reset <?= ($evaluacion_id === (int)$ev['id']) ? 'active' : '' ?>">
                                        <div class="fw-bold"><?= h($ev['nombre']) ?></div>
                                        <div class="small text-muted"><?= h($ev['establecimiento_nombre']) ?></div>
                                        <div class="small text-muted"><?= h($ev['pauta_nombre']) ?><?= !empty($ev['pauta_version']) ? ' · ' . h($ev['pauta_version']) : '' ?></div>
                                        <div class="mt-2 d-flex justify-content-between align-items-center">
                                            <?= badgeEstadoEvaluacion($ev['estado']) ?>
                                            <span class="small text-muted"><?= h(date('d-m-Y', strtotime($ev['fecha_inicio']))) ?></span>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h2 class="h5 fw-bold mb-0">Subir Evidencia</h2>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <?php if (!$evaluacionActual): ?>
                            <div class="alert alert-warning mb-0">Selecciona una evaluación para subir evidencias.</div>
                        <?php else: ?>
                            <form method="POST" enctype="multipart/form-data" id="formSubirEvidencia">
                                <input type="hidden" name="accion" value="subir_evidencia">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                <input type="hidden" name="resultado_id" id="resultado_id" value="0">

                                <div class="mb-3">
                                    <label class="form-label">Archivo</label>
                                    <input type="file" name="archivo" class="form-control rounded-3" required>
                                    <div class="form-text">Permitidos: PDF, Word, Excel, PowerPoint, imágenes, TXT, ZIP, RAR. Máximo 20 MB.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Tipo de evidencia</label>
                                    <select name="tipo_evidencia" class="form-select rounded-3">
                                        <option value="">Sin clasificar</option>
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

                                        <?php if (!empty($evidencias)): ?>
                                            <div class="mb-3">
                                                <div class="form-check form-switch mb-2">
                                                    <input class="form-check-input"
                                                        type="checkbox"
                                                        name="usar_versionamiento"
                                                        value="1"
                                                        id="usar_versionamiento">

                                                    <label class="form-check-label fw-semibold" for="usar_versionamiento">
                                                        Registrar como nueva versión de una evidencia existente
                                                    </label>
                                                </div>

                                                <label class="form-label">Versionamiento</label>

                                                <select name="version_de_id"
                                                        id="version_de_id"
                                                        class="form-select rounded-3"
                                                        disabled>
                                                    <option value="0">Nuevo documento / evidencia independiente</option>

                                                    <?php foreach ($evidencias as $docVersionable): ?>
                                                        <?php if ((int)($docVersionable['es_version_actual'] ?? 1) === 1): ?>
                                                            <option value="<?= (int)$docVersionable['id'] ?>">
                                                                Nueva versión de: <?= h(nombreCorto($docVersionable['nombre_archivo'], 80)) ?> · v<?= (int)($docVersionable['version_numero'] ?? 1) ?>
                                                            </option>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </select>

                                                <div class="form-text">
                                                    Si no activas esta opción, el archivo se guardará como evidencia nueva independiente.
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                <div class="mb-3">
                                    <label class="form-label">Característica</label>
                                    <select name="caracteristica_id" id="caracteristica_id" class="form-select rounded-3" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach ($caracteristicas as $c): ?>
                                            <option value="<?= (int)$c['id'] ?>" <?= optionSelected($filtro_caracteristica_id, (int)$c['id']) ?>>
                                                <?= h($c['codigo']) ?> - <?= h(nombreCorto($c['nombre'], 70)) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Elemento Medible</label>
                                    <select name="elemento_id" id="elemento_id" class="form-select rounded-3" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach ($elementos as $e): ?>
                                            <option value="<?= (int)$e['id'] ?>" data-caracteristica="<?= (int)$e['caracteristica_id'] ?>" <?= optionSelected($filtro_elemento_id, (int)$e['id']) ?>>
                                                <?= h($e['codigo']) ?> - <?= h(nombreCorto($e['descripcion'], 80)) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Punto de Verificación</label>
                                    <select name="punto_verificacion_id" id="punto_verificacion_id" class="form-select rounded-3" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach ($puntos as $p): ?>
                                            <option value="<?= (int)$p['id'] ?>" data-caracteristica="<?= (int)$p['caracteristica_id'] ?>" <?= optionSelected($filtro_punto_id, (int)$p['id']) ?>>
                                                <?= h($p['nombre']) ?><?= !empty($p['codigo']) ? ' - ' . h($p['codigo']) : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Resultado asociado</label>
                                    <select name="resultado_id_select" id="resultado_id_select" class="form-select rounded-3">
                                        <option value="0">Buscar automáticamente / Sin resultado asociado</option>
                                        <?php foreach ($resultados as $r): ?>
                                            <option value="<?= (int)$r['id'] ?>" data-elemento="<?= (int)$r['elemento_id'] ?>" data-punto="<?= (int)$r['punto_verificacion_id'] ?>">
                                                <?= h($r['punto_nombre']) ?> · <?= h(nombreCorto($r['elemento_descripcion'], 60)) ?> · <?= h($r['estado']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Si no seleccionas resultado, el sistema lo buscará automáticamente. Si no existe, guardará la evidencia sin resultado_id.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Descripción / Observación</label>
                                    <textarea name="descripcion" class="form-control rounded-3 description-box" placeholder="Ej: Documento protocolo, indicador, pauta aplicada, consolidado, etc."></textarea>
                                </div>

                                <button type="submit" class="btn btn-primary rounded-3 w-100">
                                    <i class="bi bi-cloud-arrow-up me-2"></i>Subir Evidencia
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <?php if (!$evaluacionActual): ?>
                <div class="card panel-card">
                    <div class="card-body p-5 text-center text-muted">
                        <i class="bi bi-folder2-open fs-1 d-block mb-3"></i>
                        Selecciona una evaluación para gestionar sus evidencias.
                    </div>
                </div>
            <?php else: ?>
                <div class="card panel-card context-card mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                            <div>
                                <div class="section-label mb-1">Evaluación activa</div>
                                <h2 class="h4 fw-bold mb-1"><?= h($evaluacionActual['nombre']) ?></h2>
                                <div class="text-muted"><?= h($evaluacionActual['establecimiento_nombre']) ?> · <?= h($evaluacionActual['pauta_nombre']) ?></div>
                                <div class="small text-muted mt-1">Fecha inicio: <?= h(date('d-m-Y', strtotime($evaluacionActual['fecha_inicio']))) ?></div>
                            </div>
                            <div class="text-lg-end">
                                <?= badgeEstadoEvaluacion($evaluacionActual['estado']) ?>
                                <div class="mt-2 chip-soft"><i class="bi bi-folder2-open"></i>Evidencias: <?= (int)$resumen['total'] ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card mini-card"><div class="card-body text-center"><div class="small text-muted">Total archivos</div><div class="fs-4 fw-bold"><?= (int)$resumen['total'] ?></div></div></div>
                    </div>
                    <div class="col-md-4">
                        <div class="card mini-card"><div class="card-body text-center"><div class="small text-muted">PDF</div><div class="fs-4 fw-bold text-danger"><?= (int)$resumen['pdf'] ?></div></div></div>
                    </div>
                    <div class="col-md-4">
                        <div class="card mini-card"><div class="card-body text-center"><div class="small text-muted">Imágenes</div><div class="fs-4 fw-bold text-info"><?= (int)$resumen['imagenes'] ?></div></div></div>
                    </div>
                </div>

                <div class="card panel-card filter-card mb-4">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Filtros</h2>
                        <form method="GET" class="row g-3 align-items-end">
                            <input type="hidden" name="evaluacion_id" value="<?= (int)$evaluacionActual['id'] ?>">

                            <div class="col-md-4">
                                <label class="form-label">Característica</label>
                                <select name="caracteristica_id" id="filtro_caracteristica" class="form-select rounded-3">
                                    <option value="0">Todas</option>
                                    <?php foreach ($caracteristicas as $c): ?>
                                        <option value="<?= (int)$c['id'] ?>" <?= optionSelected($filtro_caracteristica_id, (int)$c['id']) ?>><?= h($c['codigo']) ?> - <?= h(nombreCorto($c['nombre'], 45)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Elemento</label>
                                <select name="elemento_id" id="filtro_elemento" class="form-select rounded-3">
                                    <option value="0">Todos</option>
                                    <?php foreach ($elementos as $e): ?>
                                        <option value="<?= (int)$e['id'] ?>" data-caracteristica="<?= (int)$e['caracteristica_id'] ?>" <?= optionSelected($filtro_elemento_id, (int)$e['id']) ?>><?= h($e['codigo']) ?> - <?= h(nombreCorto($e['descripcion'], 45)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Punto</label>
                                <select name="punto_id" id="filtro_punto" class="form-select rounded-3">
                                    <option value="0">Todos</option>
                                    <?php foreach ($puntos as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" data-caracteristica="<?= (int)$p['caracteristica_id'] ?>" <?= optionSelected($filtro_punto_id, (int)$p['id']) ?>><?= h($p['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Estado revisión</label>
                                <select name="estado_revision" class="form-select rounded-3">
                                    <option value="">Todos</option>
                                    <option value="borrador" <?= $filtro_estado_revision === 'borrador' ? 'selected' : '' ?>>Borrador</option>
                                    <option value="en_revision" <?= $filtro_estado_revision === 'en_revision' ? 'selected' : '' ?>>En revisión</option>
                                    <option value="aprobado" <?= $filtro_estado_revision === 'aprobado' ? 'selected' : '' ?>>Aprobado</option>
                                    <option value="rechazado" <?= $filtro_estado_revision === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
                                </select>
                            </div>

                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="todas_versiones" value="1" id="todas_versiones" <?= $mostrar_todas_versiones ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" for="todas_versiones">Ver historial / todas las versiones</label>
                                </div>
                            </div>

                            <div class="col-12 d-flex gap-2">
                                <button type="submit" class="btn btn-primary rounded-3"><i class="bi bi-funnel me-2"></i>Aplicar filtros</button>
                                <a href="AcreditacionDocumentos.php?evaluacion_id=<?= (int)$evaluacionActual['id'] ?>" class="btn btn-outline-secondary rounded-3">Limpiar</a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card panel-card">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h2 class="h5 fw-bold mb-0">Evidencias Registradas</h2>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <?php if (empty($evidencias)): ?>
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-folder-x fs-1 d-block mb-3"></i>
                                No hay evidencias registradas para los filtros seleccionados.
                            </div>
                        <?php else: ?>
                            <div class="d-grid gap-3">
                                <?php foreach ($evidencias as $ev): ?>
                                    <?php
                                    $rutaArchivo = (string)($ev['ruta_archivo'] ?? '');
                                    $rutaFisica = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rutaArchivo);
                                    $tamano = is_file($rutaFisica) ? filesize($rutaFisica) : 0;
                                    ?>
                                    <div class="evidence-card <?= (int)($ev['es_version_actual'] ?? 1) === 1 ? '' : 'old-version' ?>">
                                        <div class="d-flex flex-column flex-md-row gap-3 justify-content-between">
                                            <div class="d-flex gap-3">
                                                <div class="file-icon"><i class="<?= h(iconoArchivo($ev['nombre_archivo'])) ?>"></i></div>
                                                <div>
                                                    <div class="fw-bold"><?= h($ev['nombre_archivo']) ?></div>
                                                    <div class="small text-muted">
                                                        <?= h($ev['caracteristica_codigo'] ?? '') ?>
                                                        <?= !empty($ev['elemento_codigo']) ? ' · ' . h($ev['elemento_codigo']) : '' ?>
                                                        <?= !empty($ev['punto_nombre']) ? ' · ' . h($ev['punto_nombre']) : '' ?>
                                                    </div>

                                                    <?php if (!empty($ev['descripcion'])): ?>
                                                        <div class="small mt-2"><?= nl2br(h($ev['descripcion'])) ?></div>
                                                    <?php endif; ?>

                                                    <div class="d-flex gap-2 flex-wrap mt-2">
                                                        <?= badgeResultado($ev['resultado_estado'] ?? null) ?>
                                                        <?= badgeEstadoRevision($ev['estado_revision'] ?? 'borrador') ?>
                                                        <span class="chip-soft version-chip"><i class="bi bi-layers"></i>v<?= (int)($ev['version_numero'] ?? 1) ?><?= (int)($ev['es_version_actual'] ?? 1) === 1 ? ' · actual' : ' · histórica' ?></span>
                                                        <?php if (!empty($ev['tipo_evidencia'])): ?>
                                                            <span class="chip-soft"><i class="bi bi-tag"></i><?= h($ev['tipo_evidencia']) ?></span>
                                                        <?php endif; ?>
                                                        <span class="chip-soft"><i class="bi bi-hdd"></i><?= h(formatearTamano((int)$tamano)) ?></span>
                                                        <span class="chip-soft"><i class="bi bi-clock"></i><?= h(date('d-m-Y H:i', strtotime($ev['fecha_subida']))) ?></span>
                                                        <?php if (!empty($ev['subido_por_nombre'])): ?>
                                                            <span class="chip-soft"><i class="bi bi-person"></i><?= h($ev['subido_por_nombre']) ?></span>
                                                        <?php endif; ?>
                                                    </div>

                                                    <?php if (!empty($ev['observacion_revision']) || !empty($ev['revisado_por_nombre']) || !empty($ev['fecha_revision'])): ?>
                                                        <div class="small text-muted mt-2">
                                                            <i class="bi bi-clipboard-check me-1"></i>
                                                            <?php if (!empty($ev['revisado_por_nombre'])): ?>Revisado por <?= h($ev['revisado_por_nombre']) ?><?php endif; ?>
                                                            <?php if (!empty($ev['fecha_revision'])): ?> · <?= h(date('d-m-Y H:i', strtotime($ev['fecha_revision']))) ?><?php endif; ?>
                                                            <?php if (!empty($ev['observacion_revision'])): ?><br><?= nl2br(h($ev['observacion_revision'])) ?><?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>

                                            <div class="d-flex flex-column gap-2 align-items-stretch justify-content-start">
                                                <?php if ($rutaArchivo !== ''): ?>
                                                    <a href="<?= h($rutaArchivo) ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-3">
                                                        <i class="bi bi-eye me-1"></i>Ver
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (($ev['estado_revision'] ?? 'borrador') === 'borrador'): ?>
                                                    <form method="POST" class="form-cambiar-estado-revision">
                                                        <input type="hidden" name="accion" value="cambiar_estado_revision">
                                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                        <input type="hidden" name="evidencia_id" value="<?= (int)$ev['id'] ?>">
                                                        <input type="hidden" name="nuevo_estado" value="en_revision">
                                                        <input type="hidden" name="observacion_revision" value="">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning rounded-3 w-100">
                                                            <i class="bi bi-send me-1"></i>Enviar revisión
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if (($ev['estado_revision'] ?? '') === 'en_revision'): ?>
                                                    <form method="POST" class="form-cambiar-estado-revision">
                                                        <input type="hidden" name="accion" value="cambiar_estado_revision">
                                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                        <input type="hidden" name="evidencia_id" value="<?= (int)$ev['id'] ?>">
                                                        <input type="hidden" name="nuevo_estado" value="aprobado">
                                                        <input type="hidden" name="observacion_revision" value="">
                                                        <button type="submit" class="btn btn-sm btn-outline-success rounded-3 w-100">
                                                            <i class="bi bi-check-circle me-1"></i>Aprobar
                                                        </button>
                                                    </form>

                                                    <form method="POST" class="form-cambiar-estado-revision form-rechazar-evidencia">
                                                        <input type="hidden" name="accion" value="cambiar_estado_revision">
                                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                        <input type="hidden" name="evidencia_id" value="<?= (int)$ev['id'] ?>">
                                                        <input type="hidden" name="nuevo_estado" value="rechazado">
                                                        <input type="hidden" name="observacion_revision" value="">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 w-100">
                                                            <i class="bi bi-x-circle me-1"></i>Rechazar
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ((int)($ev['es_version_actual'] ?? 1) === 1): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-dark rounded-3 btn-usar-version"
                                                            data-evidencia-id="<?= (int)$ev['id'] ?>"
                                                            data-nombre="<?= h($ev['nombre_archivo']) ?>">
                                                        <i class="bi bi-layers me-1"></i>Nueva versión
                                                    </button>
                                                <?php endif; ?>

                                                <form method="POST" class="form-eliminar-evidencia">
                                                    <input type="hidden" name="accion" value="eliminar_evidencia">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="evaluacion_id_hidden" value="<?= (int)$evaluacionActual['id'] ?>">
                                                    <input type="hidden" name="evidencia_id" value="<?= (int)$ev['id'] ?>">
                                                    <input type="hidden" name="motivo_eliminacion" value="Eliminación solicitada desde módulo documental.">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 btn-delete-ev w-100">
                                                        <i class="bi bi-trash me-1"></i>Eliminar
                                                    </button>
                                                </form>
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

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const caracteristica = document.getElementById('caracteristica_id');
    const elemento = document.getElementById('elemento_id');
    const punto = document.getElementById('punto_verificacion_id');
    const resultadoSelect = document.getElementById('resultado_id_select');
    const resultadoHidden = document.getElementById('resultado_id');

    function filtrarDependientes(baseSelect, targets) {
        if (!baseSelect) return;
        const carId = baseSelect.value;

        targets.forEach(target => {
            if (!target) return;
            Array.from(target.options).forEach(opt => {
                if (!opt.value || opt.value === '0') {
                    opt.hidden = false;
                    return;
                }
                const optCar = opt.getAttribute('data-caracteristica');
                opt.hidden = carId && optCar !== carId;
            });

            if (target.selectedOptions.length && target.selectedOptions[0].hidden) {
                target.value = target.querySelector('option:not([hidden])')?.value || '';
            }
        });
    }

    function sincronizarResultado() {
        if (!resultadoHidden) return;
        resultadoHidden.value = resultadoSelect ? (resultadoSelect.value || '0') : '0';

        if (!resultadoSelect || !elemento || !punto) return;
        const elementoId = elemento.value;
        const puntoId = punto.value;

        let encontrado = '0';
        Array.from(resultadoSelect.options).forEach(opt => {
            if (opt.value === '0') return;
            if (opt.getAttribute('data-elemento') === elementoId && opt.getAttribute('data-punto') === puntoId) {
                encontrado = opt.value;
            }
        });

        resultadoSelect.value = encontrado;
        resultadoHidden.value = encontrado;
    }

    if (caracteristica) {
        caracteristica.addEventListener('change', function () {
            filtrarDependientes(caracteristica, [elemento, punto]);
            sincronizarResultado();
        });
        filtrarDependientes(caracteristica, [elemento, punto]);
    }

    if (elemento) elemento.addEventListener('change', sincronizarResultado);
    if (punto) punto.addEventListener('change', sincronizarResultado);
    if (resultadoSelect) resultadoSelect.addEventListener('change', () => {
        if (resultadoHidden) resultadoHidden.value = resultadoSelect.value || '0';
    });

    sincronizarResultado();

    const filtroCaracteristica = document.getElementById('filtro_caracteristica');
    const filtroElemento = document.getElementById('filtro_elemento');
    const filtroPunto = document.getElementById('filtro_punto');

    if (filtroCaracteristica) {
        filtroCaracteristica.addEventListener('change', function () {
            filtrarDependientes(filtroCaracteristica, [filtroElemento, filtroPunto]);
        });
        filtrarDependientes(filtroCaracteristica, [filtroElemento, filtroPunto]);
    }


    document.querySelectorAll('.form-cambiar-estado-revision').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const estado = form.querySelector('input[name="nuevo_estado"]')?.value || '';
            const inputObs = form.querySelector('input[name="observacion_revision"]');

            const textos = {
                en_revision: ['¿Enviar a revisión?', 'La evidencia quedará pendiente de revisión.'],
                aprobado: ['¿Aprobar evidencia?', 'La evidencia quedará aprobada documentalmente.'],
                rechazado: ['¿Rechazar evidencia?', 'Debes indicar el motivo del rechazo.']
            };

            if (estado === 'rechazado') {
                Swal.fire({
                    title: textos[estado][0],
                    input: 'textarea',
                    inputLabel: 'Motivo de rechazo',
                    inputPlaceholder: 'Indica el motivo o corrección requerida...',
                    inputValidator: value => !value ? 'Debes ingresar un motivo.' : undefined,
                    showCancelButton: true,
                    confirmButtonText: 'Rechazar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#dc3545'
                }).then(result => {
                    if (result.isConfirmed) {
                        if (inputObs) inputObs.value = result.value || '';
                        form.submit();
                    }
                });
                return;
            }

            Swal.fire({
                title: textos[estado]?.[0] || '¿Confirmar cambio?',
                text: textos[estado]?.[1] || 'Se actualizará el estado documental.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Confirmar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true
            }).then(result => {
                if (result.isConfirmed) form.submit();
            });
        });
    });

    document.querySelectorAll('.btn-usar-version').forEach(btn => {
        btn.addEventListener('click', function () {
            const select = document.querySelector('select[name="version_de_id"]');
            if (select) {
                select.value = btn.dataset.evidenciaId || '0';
                const form = document.getElementById('formSubirEvidencia');
                if (form) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                Swal.fire({
                    title: 'Nueva versión seleccionada',
                    text: 'Ahora selecciona el nuevo archivo y súbelo para registrar una nueva versión.',
                    icon: 'info',
                    timer: 2600,
                    showConfirmButton: false
                });
            }
        });
    });

    document.querySelectorAll('.form-eliminar-evidencia').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            Swal.fire({
                title: '¿Eliminar evidencia?',
                text: 'La evidencia quedará marcada como eliminada. El archivo físico se conservará para trazabilidad histórica.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d'
            }).then(result => {
                if (result.isConfirmed) form.submit();
            });
        });
    });



const usarVersionamiento = document.getElementById('usar_versionamiento');
const selectVersion = document.getElementById('version_de_id');

if (usarVersionamiento && selectVersion) {
    usarVersionamiento.addEventListener('change', function () {
        selectVersion.disabled = !this.checked;

        if (!this.checked) {
            selectVersion.value = '0';
        }
    });
}

document.querySelectorAll('.btn-usar-version').forEach(btn => {
    btn.addEventListener('click', function () {
        const select = document.getElementById('version_de_id');
        const usarVersionamiento = document.getElementById('usar_versionamiento');

        if (usarVersionamiento) {
            usarVersionamiento.checked = true;
        }

        if (select) {
            select.disabled = false;
            select.value = btn.dataset.evidenciaId || '0';
        }

        const form = document.getElementById('formSubirEvidencia');
        if (form) {
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        Swal.fire({
            title: 'Nueva versión seleccionada',
            text: 'Ahora selecciona el nuevo archivo y súbelo para registrar una nueva versión.',
            icon: 'info',
            timer: 2600,
            showConfirmButton: false
        });
    });
});




});
</script>
</body>
</html>
