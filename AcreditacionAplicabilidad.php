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
$rol_sesion        = (int)($_SESSION['tipos_roles'] ?? 0);
$esAdministrador   = ($rol_sesion === 1);

$puedeEntrarModulo = $esAdministrador
    || usuarioTienePermiso('Acreditación')
    || usuarioTienePermiso('Acreditación', 'Ver Aplicabilidad')
    || usuarioTienePermiso('Acreditación', 'Editar Aplicabilidad');

 
$puedeEditarAplicabilidad = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Editar Aplicabilidad');

$puedeAplicarPlantilla = $esAdministrador
    || usuarioTienePermiso('Acreditación', 'Aplicar Plantilla Aplicabilidad');

$puedeVerTodosEstablecimientos = $esAdministrador
    || !empty($_SESSION['acceso_todos_establecimientos'])
    || usuarioTienePermiso('Acreditación', 'Ver Todos los Establecimientos');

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

function obtenerColumnas(mysqli $db, string $tabla): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
        return [];
    }

    $columnas = [];
    $res = $db->query("SHOW COLUMNS FROM `$tabla`");

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $columnas[] = $row['Field'];
        }
    }

    return $columnas;
}

function obtenerColumnaDisponible(mysqli $db, string $tabla, array $opciones): ?string
{
    $columnas = obtenerColumnas($db, $tabla);

    foreach ($opciones as $columna) {
        if (in_array($columna, $columnas, true)) {
            return $columna;
        }
    }

    return null;
}

function badgeAplica(int $aplica): string
{
    if ($aplica === 1) {
        return '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Aplica</span>';
    }

    return '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle"><i class="bi bi-dash-circle me-1"></i>No aplica</span>';
}

function porcentaje(int $parte, int $total): int
{
    if ($total <= 0) {
        return 0;
    }

    return (int)round(($parte / $total) * 100);
}

function registrarAuditoriaAplicabilidad(
    mysqli $db,
    int $usuario_id,
    string $accion,
    string $tabla_afectada,
    int $registro_id,
    string $detalle = ''
): void {
    if ($usuario_id <= 0 || !existeTabla($db, 'acreditacion_auditoria')) {
        return;
    }

    $modulo = 'Acreditación - Aplicabilidad';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $sql = "INSERT INTO acreditacion_auditoria
            (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

    if ($stmt = $db->prepare($sql)) {
        $stmt->bind_param(
            'isssiss',
            $usuario_id,
            $modulo,
            $accion,
            $tabla_afectada,
            $registro_id,
            $detalle,
            $ip
        );
        $stmt->execute();
        $stmt->close();
    }
}

$colEstablecimiento = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['nombre', 'establecimiento', 'descripcion', 'titulo']);
$colEstadoEst       = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['estado', 'activo']);
$colTipoEst         = obtenerColumnaDisponible($dbPrincipal, 'establecimientos', ['tipo', 'categoria', 'tipo_establecimiento']);

$idsEstablecimientosSesion = $_SESSION['establecimientos_permitidos_ids']
    ?? $_SESSION['ubicaciones_ids']
    ?? [];

$idsEstablecimientosSesion = array_values(array_unique(array_filter(array_map('intval', (array)$idsEstablecimientosSesion))));

if (!$puedeVerTodosEstablecimientos && empty($idsEstablecimientosSesion) && $usuario_id_sesion > 0) {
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

function establecimientoPermitido(int $establecimiento_id, bool $puedeVerTodos, array $idsPermitidos): bool
{
    if ($establecimiento_id <= 0) {
        return false;
    }

    return $puedeVerTodos || in_array($establecimiento_id, $idsPermitidos, true);
}

$establecimiento_id = isset($_GET['establecimiento_id']) ? entero($_GET['establecimiento_id']) : 0;
if ($establecimiento_id <= 0 && isset($_POST['establecimiento_id_hidden'])) {
    $establecimiento_id = entero($_POST['establecimiento_id_hidden']);
}

$vista = limpiar($_GET['vista'] ?? 'perfil');
if (!in_array($vista, ['perfil', 'puntos', 'caracteristicas'], true)) {
    $vista = 'perfil';
}

if ($establecimiento_id > 0 && !establecimientoPermitido($establecimiento_id, $puedeVerTodosEstablecimientos, $idsEstablecimientosSesion)) {
    $mensaje_error = 'No tienes permiso para configurar la aplicabilidad de este establecimiento.';
    $establecimiento_id = 0;
}




function inicializarConfiguracion(mysqli $dbAcreditacion, int $establecimiento_id): void
{
    if ($establecimiento_id <= 0) {
        return;
    }

    $sqlPuntos = "
        INSERT INTO acreditacion_establecimiento_puntos
        (establecimiento_id, punto_nombre, aplica, motivo_no_aplica)
        SELECT
            ? AS establecimiento_id,
            pv.nombre AS punto_nombre,
            1 AS aplica,
            NULL AS motivo_no_aplica
        FROM (
            SELECT DISTINCT nombre
            FROM acreditacion_puntos_verificacion
            WHERE nombre IS NOT NULL AND nombre <> ''
        ) pv
        WHERE NOT EXISTS (
            SELECT 1
            FROM acreditacion_establecimiento_puntos aep
            WHERE aep.establecimiento_id = ?
              AND aep.punto_nombre = pv.nombre
        )
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlPuntos)) {
        $stmt->bind_param('ii', $establecimiento_id, $establecimiento_id);
        $stmt->execute();
        $stmt->close();
    }

    $sqlCar = "
        INSERT INTO acreditacion_establecimiento_caracteristicas
        (establecimiento_id, caracteristica_id, aplica, motivo_no_aplica)
        SELECT
            ? AS establecimiento_id,
            ca.id AS caracteristica_id,
            1 AS aplica,
            NULL AS motivo_no_aplica
        FROM acreditacion_caracteristicas ca
        WHERE NOT EXISTS (
            SELECT 1
            FROM acreditacion_establecimiento_caracteristicas aec
            WHERE aec.establecimiento_id = ?
              AND aec.caracteristica_id = ca.id
        )
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlCar)) {
        $stmt->bind_param('ii', $establecimiento_id, $establecimiento_id);
        $stmt->execute();
        $stmt->close();
    }
}




function aplicarPlantilla(mysqli $dbAcreditacion, int $establecimiento_id, string $plantilla): void
{
    if ($establecimiento_id <= 0) {
        return;
    }

    inicializarConfiguracion($dbAcreditacion, $establecimiento_id);

    if ($plantilla === 'todo_aplica') {
        $sql = "UPDATE acreditacion_establecimiento_puntos
                SET aplica = 1, motivo_no_aplica = NULL
                WHERE establecimiento_id = ?";
        if ($stmt = $dbAcreditacion->prepare($sql)) {
            $stmt->bind_param('i', $establecimiento_id);
            $stmt->execute();
            $stmt->close();
        }

        $sql = "UPDATE acreditacion_establecimiento_caracteristicas
                SET aplica = 1, motivo_no_aplica = NULL
                WHERE establecimiento_id = ?";
        if ($stmt = $dbAcreditacion->prepare($sql)) {
            $stmt->bind_param('i', $establecimiento_id);
            $stmt->execute();
            $stmt->close();
        }
        return;
    }

    if ($plantilla === 'cesfam_basico') {
        $sqlReset = "UPDATE acreditacion_establecimiento_puntos
                     SET aplica = 1, motivo_no_aplica = NULL
                     WHERE establecimiento_id = ?";
        if ($stmt = $dbAcreditacion->prepare($sqlReset)) {
            $stmt->bind_param('i', $establecimiento_id);
            $stmt->execute();
            $stmt->close();
        }

        $puntosNoAplica = [
            'Pabellón de CMA', 'Pabellón CMA', 'Pabellones de CMA', 'Pabellón de Cirugía Menor',
            'PRO Endoscópicos', 'PRO Endoscóp.', 'PRO Endoscopicos', 'Endoscopía', 'Endoscopia',
            'URG', 'Urgencia', 'SAR', 'Posta Rural',
            'APD', 'APE', 'APQ', 'APR', 'API', 'APA', 'APT', 'APTr', 'APDs',
            'Unidad de Diálisis', 'Diálisis', 'Unidad de Quimioterapia', 'Quimioterapia',
            'Servicio de Radioterapia', 'Radioterapia', 'Servicio de Esterilización',
            'Servicio de Anatomía Patológica', 'Unidad de Medicina Transfusional',
            'Unidad de Atención de Donantes', 'Unidad de Transporte de Pacientes'
        ];

        $sqlNo = "UPDATE acreditacion_establecimiento_puntos
                  SET aplica = 0,
                      motivo_no_aplica = 'No aplica según configuración inicial CESFAM básico.'
                  WHERE establecimiento_id = ?
                    AND punto_nombre = ?";
        if ($stmtNo = $dbAcreditacion->prepare($sqlNo)) {
            foreach ($puntosNoAplica as $punto) {
                $stmtNo->bind_param('is', $establecimiento_id, $punto);
                $stmtNo->execute();
            }
            $stmtNo->close();
        }
        return;
    }

    if ($plantilla === 'sar') {
        $puntosAplica = ['URG', 'Urgencia', 'SAR'];
        $sql = "UPDATE acreditacion_establecimiento_puntos
                SET aplica = 1, motivo_no_aplica = NULL
                WHERE establecimiento_id = ?
                  AND punto_nombre = ?";
        if ($stmt = $dbAcreditacion->prepare($sql)) {
            foreach ($puntosAplica as $punto) {
                $stmt->bind_param('is', $establecimiento_id, $punto);
                $stmt->execute();
            }
            $stmt->close();
        }
        return;
    }

    if ($plantilla === 'posta') {
        $sql = "UPDATE acreditacion_establecimiento_puntos
                SET aplica = 1, motivo_no_aplica = NULL
                WHERE establecimiento_id = ?
                  AND punto_nombre = 'Posta Rural'";
        if ($stmt = $dbAcreditacion->prepare($sql)) {
            $stmt->bind_param('i', $establecimiento_id);
            $stmt->execute();
            $stmt->close();
        }
        return;
    }
}

if ($establecimiento_id > 0) {
    inicializarConfiguracion($dbAcreditacion, $establecimiento_id);
}






if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $accion = limpiar($_POST['accion']);

    if (!$puedeEditarAplicabilidad) {
        $mensaje_error = 'No tienes permiso para modificar aplicabilidad.';
    } elseif (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página e intenta nuevamente.';
    } else {
        $establecimiento_id_post = entero($_POST['establecimiento_id_hidden'] ?? 0);

        if ($establecimiento_id_post <= 0 || !establecimientoPermitido($establecimiento_id_post, $puedeVerTodosEstablecimientos, $idsEstablecimientosSesion)) {
            $mensaje_error = 'No tienes permiso para modificar este establecimiento.';
        } else {
            if ($accion === 'guardar_puntos') {
                $puntos = $_POST['puntos'] ?? [];

                inicializarConfiguracion($dbAcreditacion, $establecimiento_id_post);
                $dbAcreditacion->begin_transaction();

                try {
                    $sql = "UPDATE acreditacion_establecimiento_puntos
                            SET aplica = ?, motivo_no_aplica = ?
                            WHERE id = ?
                              AND establecimiento_id = ?";

                    if (!$stmt = $dbAcreditacion->prepare($sql)) {
                        throw new Exception($dbAcreditacion->error);
                    }

                    foreach ($puntos as $id => $data) {
                        $id = entero($id);
                        $aplica = isset($data['aplica']) && $data['aplica'] === '1' ? 1 : 0;
                        $motivo = limpiar($data['motivo_no_aplica'] ?? '');

                        if ($aplica === 1) {
                            $motivo = '';
                        } elseif ($motivo === '') {
                            $motivo = 'No aplica según configuración del establecimiento.';
                        }

                        $stmt->bind_param('isii', $aplica, $motivo, $id, $establecimiento_id_post);
                        $stmt->execute();
                    }

                    $stmt->close();
                    $dbAcreditacion->commit();
                    registrarAuditoriaAplicabilidad(
                        $dbAcreditacion,
                        $usuario_id_sesion,
                        'guardar_puntos_aplicabilidad',
                        'acreditacion_establecimiento_puntos',
                        $establecimiento_id_post,
                        'Se actualizó aplicabilidad de puntos de verificación del establecimiento ID ' . $establecimiento_id_post
                    );

                    header('Location: AcreditacionAplicabilidad.php?establecimiento_id=' . $establecimiento_id_post . '&vista=puntos&ok=puntos');
                    exit();
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'Error al guardar puntos de verificación: ' . $e->getMessage();
                }
            }

            if ($accion === 'guardar_caracteristicas') {
                $caracteristicas = $_POST['caracteristicas'] ?? [];

                inicializarConfiguracion($dbAcreditacion, $establecimiento_id_post);
                $dbAcreditacion->begin_transaction();

                try {
                    $sql = "UPDATE acreditacion_establecimiento_caracteristicas
                            SET aplica = ?, motivo_no_aplica = ?
                            WHERE id = ?
                              AND establecimiento_id = ?";

                    if (!$stmt = $dbAcreditacion->prepare($sql)) {
                        throw new Exception($dbAcreditacion->error);
                    }

                    foreach ($caracteristicas as $id => $data) {
                        $id = entero($id);
                        $aplica = isset($data['aplica']) && $data['aplica'] === '1' ? 1 : 0;
                        $motivo = limpiar($data['motivo_no_aplica'] ?? '');

                        if ($aplica === 1) {
                            $motivo = '';
                        } elseif ($motivo === '') {
                            $motivo = 'No aplica según configuración del establecimiento.';
                        }

                        $stmt->bind_param('isii', $aplica, $motivo, $id, $establecimiento_id_post);
                        $stmt->execute();
                    }

                    $stmt->close();
                    $dbAcreditacion->commit();
                    registrarAuditoriaAplicabilidad(
                        $dbAcreditacion,
                        $usuario_id_sesion,
                        'guardar_caracteristicas_aplicabilidad',
                        'acreditacion_establecimiento_caracteristicas',
                        $establecimiento_id_post,
                        'Se actualizó aplicabilidad de características del establecimiento ID ' . $establecimiento_id_post
                    );

                    header('Location: AcreditacionAplicabilidad.php?establecimiento_id=' . $establecimiento_id_post . '&vista=caracteristicas&ok=caracteristicas');
                    exit();
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'Error al guardar características: ' . $e->getMessage();
                }
            }

            if ($accion === 'aplicar_plantilla') {
                if (!$puedeAplicarPlantilla) {
                    $mensaje_error = 'No tienes permiso para aplicar plantillas.';
                } else {
                    $plantilla = limpiar($_POST['plantilla'] ?? '');

                    if (!in_array($plantilla, ['cesfam_basico', 'sar', 'posta', 'todo_aplica'], true)) {
                        $mensaje_error = 'Plantilla inválida.';
                    } else {
                        $dbAcreditacion->begin_transaction();
                        try {
                            aplicarPlantilla($dbAcreditacion, $establecimiento_id_post, $plantilla);
                            $dbAcreditacion->commit();
                            registrarAuditoriaAplicabilidad(
                                $dbAcreditacion,
                                $usuario_id_sesion,
                                'aplicar_plantilla_' . $plantilla,
                                'acreditacion_establecimiento_puntos',
                                $establecimiento_id_post,
                                'Se aplicó plantilla "' . $plantilla . '" al establecimiento ID ' . $establecimiento_id_post
                            );
                            header('Location: AcreditacionAplicabilidad.php?establecimiento_id=' . $establecimiento_id_post . '&vista=perfil&ok=plantilla');
                            exit();
                        } catch (Exception $e) {
                            $dbAcreditacion->rollback();
                            $mensaje_error = 'Error al aplicar plantilla: ' . $e->getMessage();
                        }
                    }
                }
            }
        }
    }
}

if (isset($_GET['ok'])) {
    if ($_GET['ok'] === 'puntos') {
        $mensaje_exito = 'Puntos de verificación actualizados correctamente.';
    } elseif ($_GET['ok'] === 'caracteristicas') {
        $mensaje_exito = 'Características actualizadas correctamente.';
    } elseif ($_GET['ok'] === 'plantilla') {
        $mensaje_exito = 'Plantilla aplicada correctamente. Revisa manualmente la configuración antes de evaluar.';
    }
}






$establecimientos = [];

if ($colEstablecimiento === null) {
    $mensaje_error = 'No se encontró una columna de nombre válida en la tabla establecimientos.';
} else {
    $selectTipo = $colTipoEst !== null ? ", `$colTipoEst` AS tipo" : ", NULL AS tipo";
    $whereEst = [];
    $typesEst = '';
    $paramsEst = [];

    if ($colEstadoEst !== null) {
        $whereEst[] = "(`$colEstadoEst` = 1 OR `$colEstadoEst` = '1' OR `$colEstadoEst` = 'activo')";
    }

    if (!$puedeVerTodosEstablecimientos) {
        if (!empty($idsEstablecimientosSesion)) {
            $placeholders = implode(',', array_fill(0, count($idsEstablecimientosSesion), '?'));
            $whereEst[] = "id IN ($placeholders)";
            $typesEst .= str_repeat('i', count($idsEstablecimientosSesion));
            $paramsEst = array_merge($paramsEst, $idsEstablecimientosSesion);
        } else {
            $whereEst[] = "1 = 0";
        }
    }

    $sqlEst = "SELECT id, `$colEstablecimiento` AS nombre_est $selectTipo
               FROM establecimientos";
    if (!empty($whereEst)) {
        $sqlEst .= " WHERE " . implode(' AND ', $whereEst);
    }
    $sqlEst .= " ORDER BY `$colEstablecimiento` ASC";

    if ($stmtEst = $dbPrincipal->prepare($sqlEst)) {
        if ($typesEst !== '') {
            $stmtEst->bind_param($typesEst, ...$paramsEst);
        }
        $stmtEst->execute();
        $resEst = $stmtEst->get_result();
        while ($row = $resEst->fetch_assoc()) {
            $establecimientos[] = $row;
        }
        $stmtEst->close();
    } else {
        $mensaje_error = 'Error al cargar establecimientos: ' . $dbPrincipal->error;
    }
}

$establecimientoActual = null;

if ($establecimiento_id > 0 && $colEstablecimiento !== null) {
    $selectTipo = $colTipoEst !== null ? ", `$colTipoEst` AS tipo" : ", NULL AS tipo";
    $sql = "SELECT id, `$colEstablecimiento` AS nombre_est $selectTipo
            FROM establecimientos
            WHERE id = ?
            LIMIT 1";

    if ($stmt = $dbPrincipal->prepare($sql)) {
        $stmt->bind_param('i', $establecimiento_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $establecimientoActual = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}

$puntosConfigurados = [];
$caracteristicasConfiguradas = [];
$resumenAmbitos = [];

if ($establecimiento_id > 0 && $establecimientoActual) {
    $sql = "SELECT
                aep.id,
                aep.establecimiento_id,
                aep.punto_nombre,
                aep.aplica,
                aep.motivo_no_aplica,
                COUNT(DISTINCT pv.id) AS total_referencias,
                GROUP_CONCAT(DISTINCT ca.codigo ORDER BY ca.codigo SEPARATOR ', ') AS caracteristicas_ref
            FROM acreditacion_establecimiento_puntos aep
            LEFT JOIN acreditacion_puntos_verificacion pv ON pv.nombre = aep.punto_nombre
            LEFT JOIN acreditacion_caracteristicas ca ON ca.id = pv.caracteristica_id
            WHERE aep.establecimiento_id = ?
            GROUP BY aep.id, aep.establecimiento_id, aep.punto_nombre, aep.aplica, aep.motivo_no_aplica
            ORDER BY aep.punto_nombre ASC";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $establecimiento_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $puntosConfigurados[] = $row;
        }
        $stmt->close();
    }

    $sql = "SELECT
                aec.id AS config_id,
                aec.establecimiento_id,
                aec.caracteristica_id,
                aec.aplica,
                aec.motivo_no_aplica,

                ca.codigo AS caracteristica_codigo,
                ca.nombre AS caracteristica_nombre,
                ca.descripcion AS caracteristica_descripcion,
                ca.umbral_texto,
                ca.orden_visual AS caracteristica_orden,

                c.codigo AS componente_codigo,
                c.nombre AS componente_nombre,
                c.orden_visual AS componente_orden,

                a.codigo AS ambito_codigo,
                a.nombre AS ambito_nombre,
                a.orden_visual AS ambito_orden
            FROM acreditacion_establecimiento_caracteristicas aec
            INNER JOIN acreditacion_caracteristicas ca ON ca.id = aec.caracteristica_id
            INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            WHERE aec.establecimiento_id = ?
            ORDER BY a.orden_visual ASC, c.orden_visual ASC, ca.orden_visual ASC, ca.id ASC";

    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $establecimiento_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $caracteristicasConfiguradas[] = $row;

            $amb = (string)$row['ambito_codigo'];
            if (!isset($resumenAmbitos[$amb])) {
                $resumenAmbitos[$amb] = [
                    'codigo' => $row['ambito_codigo'],
                    'nombre' => $row['ambito_nombre'],
                    'total' => 0,
                    'aplica' => 0,
                    'no_aplica' => 0,
                ];
            }
            $resumenAmbitos[$amb]['total']++;
            if ((int)$row['aplica'] === 1) {
                $resumenAmbitos[$amb]['aplica']++;
            } else {
                $resumenAmbitos[$amb]['no_aplica']++;
            }
        }
        $stmt->close();
    }
}

$totalPuntos = count($puntosConfigurados);
$totalPuntosAplica = 0;
$totalPuntosNoAplica = 0;
foreach ($puntosConfigurados as $p) {
    if ((int)$p['aplica'] === 1) {
        $totalPuntosAplica++;
    } else {
        $totalPuntosNoAplica++;
    }
}

$totalCar = count($caracteristicasConfiguradas);
$totalCarAplica = 0;
$totalCarNoAplica = 0;
foreach ($caracteristicasConfiguradas as $c) {
    if ((int)$c['aplica'] === 1) {
        $totalCarAplica++;
    } else {
        $totalCarNoAplica++;
    }
}

$porcPuntosAplica = porcentaje($totalPuntosAplica, $totalPuntos);
$porcCarAplica = porcentaje($totalCarAplica, $totalCar);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Aplicabilidad</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --aps-bg: #f4f7fb;
            --aps-card: #ffffff;
            --aps-border: #e5eaf2;
            --aps-text: #0f172a;
            --aps-muted: #64748b;
            --aps-primary: #0d6efd;
            --aps-success: #198754;
            --aps-danger: #dc3545;
            --aps-warning: #ffc107;
            --aps-info: #0dcaf0;
            --aps-radius: 18px;
            --aps-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
            --aps-shadow-soft: 0 6px 16px rgba(15, 23, 42, 0.045);
        }

        body { background: var(--aps-bg); color: var(--aps-text); }
        .page-card, .panel-card, .mini-card, .step-card, .config-row, .est-card {
            border: 1px solid rgba(226, 232, 240, .9);
            border-radius: var(--aps-radius);
            background: var(--aps-card);
            box-shadow: var(--aps-shadow);
        }
        .section-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .055rem; color: var(--aps-muted); font-weight: 900; }
        .form-label { font-size: .82rem; font-weight: 800; margin-bottom: .35rem; }
        .small-muted { font-size: .82rem; color: var(--aps-muted); }
        .sticky-panel { position: sticky; top: .85rem; }
        .app-shell, .app-sidebar, .app-main { transition: all .25s ease-in-out; }
        body.vista-amplia .app-sidebar { display: none !important; }
        body.vista-amplia .app-main { flex: 0 0 100%; max-width: 100%; width: 100%; }
        .btn-soft { border: 1px solid var(--aps-border); background: #fff; color: #475569; border-radius: 12px; font-weight: 800; padding: .45rem .7rem; }
        .btn-soft:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
        .toolbar-app { display: flex; gap: .55rem; flex-wrap: wrap; justify-content: flex-end; align-items: center; }
        .wizard-tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
        .wizard-tab { border: 1px solid var(--aps-border); border-radius: 16px; background: #fff; padding: .85rem; text-decoration: none; color: inherit; display: flex; gap: .75rem; align-items: center; transition: .18s; }
        .wizard-tab:hover { border-color: #b8c4d6; background: #f8fafc; transform: translateY(-1px); }
        .wizard-tab.active { border-color: var(--aps-primary); background: #eff6ff; box-shadow: 0 0 0 .18rem rgba(13,110,253,.08); }
        .wizard-number { width: 34px; height: 34px; border-radius: 12px; background: #eef2f7; color: #334155; display: inline-flex; align-items: center; justify-content: center; font-weight: 900; }
        .wizard-tab.active .wizard-number { background: var(--aps-primary); color: #fff; }
        .est-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
        .est-card { padding: 1rem; text-decoration: none; color: inherit; transition: .18s; }
        .est-card:hover { border-color: var(--aps-primary); background: #f8fbff; transform: translateY(-2px); }
        .est-avatar { width: 44px; height: 44px; border-radius: 14px; background: #eef2ff; color: #3730a3; display: inline-flex; align-items: center; justify-content: center; font-size: 1.2rem; }
        .summary-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; }
        .summary-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: .75rem .55rem; text-align: center; }
        .summary-box .label { font-size: .74rem; color: var(--aps-muted); font-weight: 800; }
        .summary-box .value { font-size: 1.35rem; font-weight: 950; line-height: 1.1; }
        .progress { height: .7rem; border-radius: 999px; }
        .plantilla-card { border: 1px solid #e5eaf2; border-radius: 16px; padding: 1rem; background: #fff; height: 100%; }
        .plantilla-card .icon { width: 40px; height: 40px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; background: #f1f5f9; font-size: 1.2rem; }
        .filter-toolbar { display: flex; gap: .55rem; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
        .filter-toolbar .search-box { min-width: 280px; }
        .quick-filter .btn { font-size: .78rem; font-weight: 850; border-radius: 999px !important; padding: .34rem .7rem; }
        .config-list { display: grid; grid-template-columns: 1fr; gap: .8rem; }
        .config-row { border-left: 5px solid #22c55e; padding: .9rem; box-shadow: var(--aps-shadow-soft); transition: .18s; }
        .config-row:hover { border-color: #cbd5e1; box-shadow: 0 10px 20px rgba(15, 23, 42, .07); }
        .config-row.no-aplica { background: #f8fafc; border-left-color: #94a3b8; }
        .config-row.compact-hidden { display: none !important; }
        .config-title { font-size: .98rem; font-weight: 900; line-height: 1.25; }
        .config-desc { font-size: .82rem; color: #64748b; line-height: 1.35; }
        .motivo-input { display: none; }
        .config-row.no-aplica .motivo-input { display: block; }
        .ambito-title { border-left: 5px solid var(--aps-primary); background: #f8fbff; border-radius: 16px; padding: .8rem 1rem; box-shadow: var(--aps-shadow-soft); }
        .ambito-title.is-hidden-by-filter { display: none !important; }
        .code-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .22rem .55rem; border-radius: 999px; background: #eef2f7; color: #334155; font-size: .72rem; font-weight: 950; line-height: 1.2; }
        .save-bar { position: sticky; bottom: .75rem; z-index: 5; border-radius: 18px; box-shadow: 0 16px 30px rgba(15, 23, 42, .12); }
        .help-box { border: 1px dashed #cbd5e1; background: #f8fafc; border-radius: 16px; padding: .9rem; }
        .screen-title { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
        body.vista-compacta .config-desc, body.vista-compacta .hide-compact { display: none !important; }
        body.vista-compacta .config-row { padding: .7rem .8rem; border-radius: 14px; }
        body.vista-compacta .config-title { font-size: .9rem; }
        body.vista-compacta .form-control, body.vista-compacta .form-select { min-height: 34px; padding-top: .25rem; padding-bottom: .25rem; font-size: .88rem; }
        .swal2-popup { border-radius: 20px !important; }
        @media (min-width: 1600px) { .config-list { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 1399.98px) { .sticky-panel { position: static; } .est-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 991.98px) {
            .page-card .card-body { padding: 1rem !important; }
            .toolbar-app, .filter-toolbar { justify-content: flex-start; }
            .filter-toolbar .search-box, .filter-toolbar .quick-filter { width: 100%; min-width: 100%; }
            .quick-filter { display: grid; grid-template-columns: repeat(3, 1fr); gap: .35rem; }
            .quick-filter .btn { width: 100%; }
            .wizard-tabs { grid-template-columns: 1fr; }
            .save-bar .card-body { flex-direction: column; align-items: stretch !important; }
            .save-bar .btn { width: 100%; }
        }
        @media (max-width: 575.98px) {
            .container-fluid { padding-left: .55rem !important; padding-right: .55rem !important; }
            .page-card h1 { font-size: 1.3rem; }
            .est-grid { grid-template-columns: 1fr; }
            .summary-grid { grid-template-columns: 1fr 1fr; }
            .config-row { padding: .75rem; }
        }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<div class="container-fluid px-0">
    <div class="card page-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Configuración multicentro</div>
                    <h1 class="h3 fw-bold mb-1">Aplicabilidad por Establecimiento</h1>
                    <p class="text-muted mb-0">
                        Selecciona el CESFAM y define qué prestaciones, puntos de verificación y características aplican antes de iniciar la evaluación.
                    </p>
                </div>

                <div class="toolbar-app">
                    <button type="button" id="btnVistaAmplia" class="btn btn-soft">
                        <i class="bi bi-arrows-angle-expand me-1"></i><span>Agrandar vista</span>
                    </button>
                    <button type="button" id="btnVistaCompacta" class="btn btn-soft">
                        <i class="bi bi-layout-three-columns me-1"></i><span>Vista compacta</span>
                    </button>
                    <a href="AcreditacionEvaluacion.php" class="btn btn-outline-primary rounded-3">
                        <i class="bi bi-ui-checks-grid me-1"></i>Evaluaciones
                    </a>
                    <a href="AcreditacionDashboard.php" class="btn btn-outline-secondary rounded-3">
                        <i class="bi bi-speedometer2 me-1"></i>Dashboard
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

    <?php if (!$establecimientoActual): ?>
        <div class="row g-4">
            <div class="col-12 col-xl-4">
                <div class="card panel-card">
                    <div class="card-body p-4">
                        <div class="section-label mb-1">Paso 1</div>
                        <h2 class="h5 fw-bold mb-2">Seleccionar establecimiento</h2>
                        <p class="text-muted small mb-3">
                            Esta configuración se realiza una vez por establecimiento y luego se puede ajustar cuando cambien sus prestaciones.
                        </p>
                        <form method="GET">
                            <label class="form-label">Establecimiento</label>
                            <select name="establecimiento_id" class="form-select rounded-3 mb-3" required>
                                <option value="">Seleccionar...</option>
                                <?php foreach ($establecimientos as $est): ?>
                                    <option value="<?= (int)$est['id'] ?>">
                                        <?= h($est['nombre_est']) ?><?= !empty($est['tipo']) ? ' · ' . h($est['tipo']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary rounded-3 w-100">
                                <i class="bi bi-arrow-right-circle me-2"></i>Comenzar configuración
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-12 col-xl-8">
                <div class="card panel-card mb-4">
                    <div class="card-body p-4">
                        <div class="section-label mb-1">Establecimientos disponibles</div>
                        <h2 class="h5 fw-bold mb-3">Elige un CESFAM para configurar su aplicabilidad</h2>
                        <?php if (empty($establecimientos)): ?>
                            <div class="alert alert-warning rounded-4 mb-0">No hay establecimientos disponibles para tu usuario.</div>
                        <?php else: ?>
                            <div class="est-grid">
                                <?php foreach ($establecimientos as $est): ?>
                                    <a class="est-card" href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$est['id'] ?>&vista=perfil">
                                        <div class="d-flex gap-3 align-items-start">
                                            <div class="est-avatar"><i class="bi bi-building-check"></i></div>
                                            <div class="min-w-0">
                                                <div class="fw-bold"><?= h($est['nombre_est']) ?></div>
                                                <div class="small text-muted"><?= h($est['tipo'] ?? 'Establecimiento APS') ?></div>
                                                <div class="small text-primary fw-semibold mt-2">Configurar <i class="bi bi-arrow-right"></i></div>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="help-box">
                    <strong><i class="bi bi-info-circle me-1"></i>Cómo se usa este módulo:</strong>
                    <div class="text-muted small mt-1">
                        Primero se elige el CESFAM, luego se aplica una plantilla inicial según sus prestaciones y finalmente se revisan manualmente puntos y características. Esta configuración permite que la evaluación muestre solo lo que realmente corresponde al establecimiento.
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="app-shell row g-4">
            <div class="app-sidebar col-12 col-xl-4 col-xxl-3">
                <div class="sticky-panel d-grid gap-4">
                    <div class="card panel-card">
                        <div class="card-body p-4">
                            <div class="section-label mb-1">Establecimiento seleccionado</div>
                            <h2 class="h5 fw-bold mb-1"><?= h($establecimientoActual['nombre_est']) ?></h2>
                            <div class="small text-muted mb-3"><?= h($establecimientoActual['tipo'] ?? 'Establecimiento APS') ?></div>

                            <form method="GET">
                                <label class="form-label">Cambiar establecimiento</label>
                                <select name="establecimiento_id" class="form-select rounded-3" onchange="this.form.submit()" required>
                                    <option value="">Seleccionar...</option>
                                    <?php foreach ($establecimientos as $est): ?>
                                        <option value="<?= (int)$est['id'] ?>" <?= $establecimiento_id === (int)$est['id'] ? 'selected' : '' ?>>
                                            <?= h($est['nombre_est']) ?><?= !empty($est['tipo']) ? ' · ' . h($est['tipo']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="vista" value="perfil">
                            </form>
                        </div>
                    </div>

                    <div class="card panel-card">
                        <div class="card-body p-4">
                            <div class="section-label mb-1">Resumen de aplicabilidad</div>
                            <h2 class="h5 fw-bold mb-3">Estado actual</h2>

                            <div class="summary-grid mb-3">
                                <div class="summary-box">
                                    <div class="label">Puntos</div>
                                    <div class="value"><?= (int)$totalPuntos ?></div>
                                </div>
                                <div class="summary-box">
                                    <div class="label">Características</div>
                                    <div class="value"><?= (int)$totalCar ?></div>
                                </div>
                                <div class="summary-box">
                                    <div class="label">Puntos aplica</div>
                                    <div class="value text-success"><?= (int)$totalPuntosAplica ?></div>
                                </div>
                                <div class="summary-box">
                                    <div class="label">Puntos N/A</div>
                                    <div class="value text-secondary"><?= (int)$totalPuntosNoAplica ?></div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between small fw-bold mb-1">
                                    <span>Puntos aplicables</span><span><?= (int)$porcPuntosAplica ?>%</span>
                                </div>
                                <div class="progress"><div class="progress-bar bg-success" style="width: <?= (int)$porcPuntosAplica ?>%"></div></div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between small fw-bold mb-1">
                                    <span>Características aplicables</span><span><?= (int)$porcCarAplica ?>%</span>
                                </div>
                                <div class="progress"><div class="progress-bar bg-primary" style="width: <?= (int)$porcCarAplica ?>%"></div></div>
                            </div>
                        </div>
                    </div>

                    <div class="help-box">
                        <div class="fw-bold mb-1"><i class="bi bi-lightbulb me-1"></i>Regla práctica</div>
                        <div class="small text-muted">
                            Marca <strong>No aplica</strong> solo cuando el establecimiento no cuenta con esa prestación, unidad o punto de verificación. Siempre registra el motivo para trazabilidad.
                        </div>
                    </div>
                </div>
            </div>

            <div class="app-main col-12 col-xl-8 col-xxl-9">
                <div class="wizard-tabs mb-4">
                    <a class="wizard-tab <?= $vista === 'perfil' ? 'active' : '' ?>" href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=perfil">
                        <span class="wizard-number">1</span>
                        <span><span class="fw-bold d-block">Perfil prestacional</span><span class="small text-muted">Plantilla inicial</span></span>
                    </a>
                    <a class="wizard-tab <?= $vista === 'puntos' ? 'active' : '' ?>" href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=puntos">
                        <span class="wizard-number">2</span>
                        <span><span class="fw-bold d-block">Puntos</span><span class="small text-muted">Sectores y unidades</span></span>
                    </a>
                    <a class="wizard-tab <?= $vista === 'caracteristicas' ? 'active' : '' ?>" href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=caracteristicas">
                        <span class="wizard-number">3</span>
                        <span><span class="fw-bold d-block">Características</span><span class="small text-muted">Requisitos completos</span></span>
                    </a>
                </div>

                <?php if ($vista === 'perfil'): ?>
                    <div class="card panel-card mb-4">
                        <div class="card-body p-4">
                            <div class="screen-title mb-3">
                                <div>
                                    <div class="section-label mb-1">Pantalla 1 de 3</div>
                                    <h2 class="h4 fw-bold mb-1">Perfil prestacional del establecimiento</h2>
                                    <p class="text-muted mb-0">Usa una plantilla inicial y luego revisa manualmente puntos y características.</p>
                                </div>
                                <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle px-3 py-2">
                                    <?= h($establecimientoActual['nombre_est']) ?>
                                </span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6 col-xxl-3">
                                    <div class="plantilla-card">
                                        <div class="icon mb-3"><i class="bi bi-hospital text-primary"></i></div>
                                        <h3 class="h6 fw-bold">CESFAM básico</h3>
                                        <p class="small text-muted">Para establecimientos sin SAR, sin pabellón CMA, sin posta rural u otras unidades complejas.</p>
                                        <form method="POST" class="form-plantilla">
                                            <input type="hidden" name="accion" value="aplicar_plantilla">
                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">
                                            <input type="hidden" name="plantilla" value="cesfam_basico">
                                            <button type="submit" class="btn btn-outline-primary rounded-3 w-100" <?= !$puedeAplicarPlantilla ? 'disabled' : '' ?>>Aplicar</button>
                                        </form>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xxl-3">
                                    <div class="plantilla-card">
                                        <div class="icon mb-3"><i class="bi bi-activity text-danger"></i></div>
                                        <h3 class="h6 fw-bold">Agregar SAR / Urgencia</h3>
                                        <p class="small text-muted">Activa los puntos de urgencia cuando el CESFAM cuenta con SAR o atención de urgencia.</p>
                                        <form method="POST" class="form-plantilla">
                                            <input type="hidden" name="accion" value="aplicar_plantilla">
                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">
                                            <input type="hidden" name="plantilla" value="sar">
                                            <button type="submit" class="btn btn-outline-danger rounded-3 w-100" <?= !$puedeAplicarPlantilla ? 'disabled' : '' ?>>Agregar</button>
                                        </form>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xxl-3">
                                    <div class="plantilla-card">
                                        <div class="icon mb-3"><i class="bi bi-house-heart text-success"></i></div>
                                        <h3 class="h6 fw-bold">Agregar Posta Rural</h3>
                                        <p class="small text-muted">Activa puntos asociados a posta rural cuando el establecimiento administra o evalúa una posta.</p>
                                        <form method="POST" class="form-plantilla">
                                            <input type="hidden" name="accion" value="aplicar_plantilla">
                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">
                                            <input type="hidden" name="plantilla" value="posta">
                                            <button type="submit" class="btn btn-outline-success rounded-3 w-100" <?= !$puedeAplicarPlantilla ? 'disabled' : '' ?>>Agregar</button>
                                        </form>
                                    </div>
                                </div>
                                <div class="col-md-6 col-xxl-3">
                                    <div class="plantilla-card">
                                        <div class="icon mb-3"><i class="bi bi-check2-all text-dark"></i></div>
                                        <h3 class="h6 fw-bold">Todo aplica</h3>
                                        <p class="small text-muted">Restablece todos los puntos y características como aplicables. Úsalo con precaución.</p>
                                        <form method="POST" class="form-plantilla">
                                            <input type="hidden" name="accion" value="aplicar_plantilla">
                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">
                                            <input type="hidden" name="plantilla" value="todo_aplica">
                                            <button type="submit" class="btn btn-outline-dark rounded-3 w-100" <?= !$puedeAplicarPlantilla ? 'disabled' : '' ?>>Restablecer</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <?php foreach ($resumenAmbitos as $amb): ?>
                            <?php $p = porcentaje((int)$amb['aplica'], (int)$amb['total']); ?>
                            <div class="col-md-6 col-xxl-4">
                                <div class="mini-card p-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <span class="code-chip mb-1"><?= h($amb['codigo']) ?></span>
                                            <div class="fw-bold small"><?= h($amb['nombre']) ?></div>
                                        </div>
                                        <div class="fw-bold text-primary"><?= (int)$p ?>%</div>
                                    </div>
                                    <div class="progress"><div class="progress-bar" style="width: <?= (int)$p ?>%"></div></div>
                                    <div class="small text-muted mt-2">
                                        <?= (int)$amb['aplica'] ?> aplica · <?= (int)$amb['no_aplica'] ?> no aplica
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="d-flex flex-column flex-md-row gap-2 justify-content-end">
                        <a href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=puntos" class="btn btn-primary rounded-3">
                            Continuar a puntos <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if ($vista === 'puntos'): ?>
                    <div class="card panel-card mb-4">
                        <div class="card-body p-4">
                            <div class="screen-title">
                                <div>
                                    <div class="section-label mb-1">Pantalla 2 de 3</div>
                                    <h2 class="h4 fw-bold mb-1">Puntos de verificación</h2>
                                    <p class="text-muted mb-0 small">Marca si cada sector, unidad o punto de verificación aplica al establecimiento.</p>
                                </div>
                                <div class="filter-toolbar">
                                    <input type="text" id="buscarPuntos" class="form-control search-box" placeholder="Buscar punto, sector o unidad...">
                                    <div class="btn-group quick-filter" role="group" data-target="punto-row">
                                        <button type="button" class="btn btn-outline-secondary active" data-filter="todos">Todos</button>
                                        <button type="button" class="btn btn-outline-success" data-filter="1">Aplica</button>
                                        <button type="button" class="btn btn-outline-secondary" data-filter="0">No aplica</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" id="formPuntos">
                        <input type="hidden" name="accion" value="guardar_puntos">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">

                        <div class="config-list" id="listaPuntos">
                            <?php foreach ($puntosConfigurados as $p): ?>
                                <?php
                                $aplica = (int)$p['aplica'];
                                $rowClass = $aplica === 1 ? '' : 'no-aplica';
                                $textoBusqueda = mb_strtolower(($p['punto_nombre'] ?? '') . ' ' . ($p['caracteristicas_ref'] ?? ''), 'UTF-8');
                                ?>
                                <div class="config-row punto-row <?= $rowClass ?>" data-aplica="<?= (int)$aplica ?>" data-search="<?= h($textoBusqueda) ?>">
                                    <div class="row g-3 align-items-center">
                                        <div class="col-lg-6">
                                            <div class="section-label mb-1">Punto de verificación</div>
                                            <div class="config-title"><?= h($p['punto_nombre']) ?></div>
                                            <div class="d-flex gap-2 flex-wrap mt-2">
                                                <?= badgeAplica($aplica) ?>
                                                <?php if (!empty($p['caracteristicas_ref'])): ?>
                                                    <span class="code-chip"><i class="bi bi-diagram-3"></i><?= h($p['caracteristicas_ref']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="col-lg-3">
                                            <label class="form-label">Aplicabilidad</label>
                                            <select name="puntos[<?= (int)$p['id'] ?>][aplica]" class="form-select rounded-3 select-aplica" <?= !$puedeEditarAplicabilidad ? 'disabled' : '' ?>>
                                                <option value="1" <?= $aplica === 1 ? 'selected' : '' ?>>Aplica</option>
                                                <option value="0" <?= $aplica === 0 ? 'selected' : '' ?>>No aplica</option>
                                            </select>
                                        </div>

                                        <div class="col-lg-3 motivo-input">
                                            <label class="form-label">Motivo No Aplica</label>
                                            <input type="text"
                                                   name="puntos[<?= (int)$p['id'] ?>][motivo_no_aplica]"
                                                   class="form-control rounded-3"
                                                   value="<?= h($p['motivo_no_aplica']) ?>"
                                                   placeholder="Ej: No cuenta con esta unidad o prestación"
                                                   <?= !$puedeEditarAplicabilidad ? 'disabled' : '' ?>>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="card panel-card save-bar mt-4">
                            <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                                <div class="small text-muted hide-compact"><i class="bi bi-shield-check me-1"></i>Se guardará la configuración del establecimiento seleccionado.</div>
                                <div class="d-flex gap-2 flex-wrap justify-content-end">
                                    <a href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=perfil" class="btn btn-outline-secondary rounded-3">
                                        <i class="bi bi-arrow-left me-1"></i>Perfil
                                    </a>
                                    <?php if ($puedeEditarAplicabilidad): ?>
                                        <button type="submit" class="btn btn-primary rounded-3"><i class="bi bi-save me-2"></i>Guardar puntos</button>
                                    <?php endif; ?>
                                    <a href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=caracteristicas" class="btn btn-outline-primary rounded-3">
                                        Características <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <?php if ($vista === 'caracteristicas'): ?>
                    <div class="card panel-card mb-4">
                        <div class="card-body p-4">
                            <div class="screen-title">
                                <div>
                                    <div class="section-label mb-1">Pantalla 3 de 3</div>
                                    <h2 class="h4 fw-bold mb-1">Características de la pauta</h2>
                                    <p class="text-muted mb-0 small">Usa esta sección cuando una característica completa no corresponda al establecimiento.</p>
                                </div>
                                <div class="filter-toolbar">
                                    <input type="text" id="buscarCaracteristicas" class="form-control search-box" placeholder="Buscar ámbito, componente o característica...">
                                    <div class="btn-group quick-filter" role="group" data-target="caracteristica-row">
                                        <button type="button" class="btn btn-outline-secondary active" data-filter="todos">Todos</button>
                                        <button type="button" class="btn btn-outline-success" data-filter="1">Aplica</button>
                                        <button type="button" class="btn btn-outline-secondary" data-filter="0">No aplica</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" id="formCaracteristicas">
                        <input type="hidden" name="accion" value="guardar_caracteristicas">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="establecimiento_id_hidden" value="<?= (int)$establecimiento_id ?>">

                        <div class="config-list" id="listaCaracteristicas">
                            <?php
                            $ultimoAmbito = '';
                            foreach ($caracteristicasConfiguradas as $c):
                                $aplica = (int)$c['aplica'];
                                $rowClass = $aplica === 1 ? '' : 'no-aplica';
                                $textoBusqueda = mb_strtolower(
                                    ($c['ambito_codigo'] ?? '') . ' ' .
                                    ($c['ambito_nombre'] ?? '') . ' ' .
                                    ($c['componente_codigo'] ?? '') . ' ' .
                                    ($c['componente_nombre'] ?? '') . ' ' .
                                    ($c['caracteristica_codigo'] ?? '') . ' ' .
                                    ($c['caracteristica_nombre'] ?? '') . ' ' .
                                    ($c['caracteristica_descripcion'] ?? ''),
                                    'UTF-8'
                                );

                                if ($ultimoAmbito !== $c['ambito_codigo']):
                                    $ultimoAmbito = $c['ambito_codigo'];
                            ?>
                                    <div class="ambito-title caracteristica-ambito">
                                        <span class="section-label d-block mb-1">Ámbito</span>
                                        <span class="code-chip me-2"><?= h($c['ambito_codigo']) ?></span>
                                        <span class="fw-bold"><?= h($c['ambito_nombre']) ?></span>
                                    </div>
                            <?php endif; ?>

                                <div class="config-row caracteristica-row <?= $rowClass ?>" data-aplica="<?= (int)$aplica ?>" data-search="<?= h($textoBusqueda) ?>">
                                    <div class="row g-3 align-items-center">
                                        <div class="col-lg-6">
                                            <div class="mb-2">
                                                <span class="code-chip me-1"><?= h($c['componente_codigo']) ?></span>
                                                <span class="small text-muted"><?= h($c['componente_nombre']) ?></span>
                                            </div>
                                            <div class="config-title mb-1">
                                                <span class="code-chip me-2"><?= h($c['caracteristica_codigo']) ?></span><?= h($c['caracteristica_nombre']) ?>
                                            </div>
                                            <div class="config-desc"><?= h($c['caracteristica_descripcion']) ?></div>
                                            <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                                                <?= badgeAplica($aplica) ?>
                                                <?php if (!empty($c['umbral_texto'])): ?>
                                                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h($c['umbral_texto']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="col-lg-3">
                                            <label class="form-label">Aplicabilidad</label>
                                            <select name="caracteristicas[<?= (int)$c['config_id'] ?>][aplica]" class="form-select rounded-3 select-aplica" <?= !$puedeEditarAplicabilidad ? 'disabled' : '' ?>>
                                                <option value="1" <?= $aplica === 1 ? 'selected' : '' ?>>Aplica</option>
                                                <option value="0" <?= $aplica === 0 ? 'selected' : '' ?>>No aplica</option>
                                            </select>
                                        </div>

                                        <div class="col-lg-3 motivo-input">
                                            <label class="form-label">Motivo No Aplica</label>
                                            <input type="text"
                                                   name="caracteristicas[<?= (int)$c['config_id'] ?>][motivo_no_aplica]"
                                                   class="form-control rounded-3"
                                                   value="<?= h($c['motivo_no_aplica']) ?>"
                                                   placeholder="Ej: No realiza esta prestación"
                                                   <?= !$puedeEditarAplicabilidad ? 'disabled' : '' ?>>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="card panel-card save-bar mt-4">
                            <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                                <div class="small text-muted hide-compact"><i class="bi bi-shield-check me-1"></i>Revisa características completas solo cuando no correspondan al establecimiento.</div>
                                <div class="d-flex gap-2 flex-wrap justify-content-end">
                                    <a href="AcreditacionAplicabilidad.php?establecimiento_id=<?= (int)$establecimiento_id ?>&vista=puntos" class="btn btn-outline-secondary rounded-3">
                                        <i class="bi bi-arrow-left me-1"></i>Puntos
                                    </a>
                                    <?php if ($puedeEditarAplicabilidad): ?>
                                        <button type="submit" class="btn btn-primary rounded-3"><i class="bi bi-save me-2"></i>Guardar características</button>
                                    <?php endif; ?>
                                    <a href="AcreditacionEvaluacion.php" class="btn btn-outline-success rounded-3">
                                        Ir a Evaluación <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const btnVistaAmplia = document.getElementById('btnVistaAmplia');
    const btnVistaCompacta = document.getElementById('btnVistaCompacta');

    if (sessionStorage.getItem('aplicabilidadVistaAmplia') === '1') body.classList.add('vista-amplia');
    if (sessionStorage.getItem('aplicabilidadVistaCompacta') === '1') body.classList.add('vista-compacta');

    function actualizarBotonesVista() {
        if (btnVistaAmplia) {
            const activa = body.classList.contains('vista-amplia');
            btnVistaAmplia.innerHTML = activa
                ? '<i class="bi bi-layout-sidebar-inset me-1"></i><span>Mostrar panel</span>'
                : '<i class="bi bi-arrows-angle-expand me-1"></i><span>Agrandar vista</span>';
            btnVistaAmplia.classList.toggle('btn-primary', activa);
            btnVistaAmplia.classList.toggle('text-white', activa);
        }
        if (btnVistaCompacta) {
            const activa = body.classList.contains('vista-compacta');
            btnVistaCompacta.innerHTML = activa
                ? '<i class="bi bi-layout-text-sidebar-reverse me-1"></i><span>Vista normal</span>'
                : '<i class="bi bi-layout-three-columns me-1"></i><span>Vista compacta</span>';
            btnVistaCompacta.classList.toggle('btn-primary', activa);
            btnVistaCompacta.classList.toggle('text-white', activa);
        }
    }
    actualizarBotonesVista();

    if (btnVistaAmplia) {
        btnVistaAmplia.addEventListener('click', function () {
            body.classList.toggle('vista-amplia');
            sessionStorage.setItem('aplicabilidadVistaAmplia', body.classList.contains('vista-amplia') ? '1' : '0');
            actualizarBotonesVista();
        });
    }

    if (btnVistaCompacta) {
        btnVistaCompacta.addEventListener('click', function () {
            body.classList.toggle('vista-compacta');
            sessionStorage.setItem('aplicabilidadVistaCompacta', body.classList.contains('vista-compacta') ? '1' : '0');
            actualizarBotonesVista();
        });
    }

    document.querySelectorAll('.select-aplica').forEach(select => {
        select.addEventListener('change', function () {
            const row = this.closest('.config-row');
            if (!row) return;
            row.setAttribute('data-aplica', this.value);
            if (this.value === '0') {
                row.classList.add('no-aplica');
            } else {
                row.classList.remove('no-aplica');
                const inputMotivo = row.querySelector('.motivo-input input');
                if (inputMotivo) inputMotivo.value = '';
            }
            aplicarFiltrosActivos();
        });
    });

    const filtros = {
        'punto-row': { texto: '', aplica: 'todos' },
        'caracteristica-row': { texto: '', aplica: 'todos' }
    };

    function aplicarFiltro(clase) {
        const conf = filtros[clase] || { texto: '', aplica: 'todos' };
        const texto = (conf.texto || '').toLowerCase().trim();
        const aplica = conf.aplica || 'todos';

        document.querySelectorAll(`.${clase}`).forEach(row => {
            const searchable = (row.getAttribute('data-search') || '').toLowerCase();
            const rowAplica = row.getAttribute('data-aplica') || '1';
            const mostrar = (texto === '' || searchable.includes(texto)) && (aplica === 'todos' || rowAplica === aplica);
            row.classList.toggle('compact-hidden', !mostrar);
        });

        if (clase === 'caracteristica-row') {
            const contenedor = document.getElementById('listaCaracteristicas');
            if (contenedor) {
                let tituloActual = null;
                let tituloTieneVisible = false;
                const cerrarTitulo = () => {
                    if (tituloActual) tituloActual.classList.toggle('is-hidden-by-filter', !tituloTieneVisible);
                };
                Array.from(contenedor.children).forEach(el => {
                    if (el.classList.contains('caracteristica-ambito')) {
                        cerrarTitulo();
                        tituloActual = el;
                        tituloTieneVisible = false;
                    } else if (el.classList.contains('caracteristica-row') && !el.classList.contains('compact-hidden')) {
                        tituloTieneVisible = true;
                    }
                });
                cerrarTitulo();
            }
        }
    }

    function aplicarFiltrosActivos() {
        aplicarFiltro('punto-row');
        aplicarFiltro('caracteristica-row');
    }

    const buscarPuntos = document.getElementById('buscarPuntos');
    if (buscarPuntos) {
        buscarPuntos.addEventListener('input', function () {
            filtros['punto-row'].texto = this.value;
            aplicarFiltro('punto-row');
        });
    }

    const buscarCaracteristicas = document.getElementById('buscarCaracteristicas');
    if (buscarCaracteristicas) {
        buscarCaracteristicas.addEventListener('input', function () {
            filtros['caracteristica-row'].texto = this.value;
            aplicarFiltro('caracteristica-row');
        });
    }

    document.querySelectorAll('.quick-filter').forEach(group => {
        const target = group.getAttribute('data-target');
        group.querySelectorAll('button[data-filter]').forEach(btn => {
            btn.addEventListener('click', function () {
                group.querySelectorAll('button[data-filter]').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                filtros[target].aplica = btn.getAttribute('data-filter') || 'todos';
                aplicarFiltro(target);
            });
        });
    });

    function confirmarFormulario(form, titulo, texto, color) {
        Swal.fire({
            title: titulo,
            text: texto,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            confirmButtonColor: color || '#0d6efd',
            cancelButtonColor: '#6c757d'
        }).then(result => {
            if (result.isConfirmed) form.submit();
        });
    }

    const formPuntos = document.getElementById('formPuntos');
    if (formPuntos) {
        formPuntos.addEventListener('submit', function (e) {
            e.preventDefault();
            confirmarFormulario(formPuntos, '¿Guardar puntos?', 'Se actualizará la aplicabilidad de los puntos de verificación para este establecimiento.', '#0d6efd');
        });
    }

    const formCaracteristicas = document.getElementById('formCaracteristicas');
    if (formCaracteristicas) {
        formCaracteristicas.addEventListener('submit', function (e) {
            e.preventDefault();
            confirmarFormulario(formCaracteristicas, '¿Guardar características?', 'Se actualizará la aplicabilidad de características completas para este establecimiento.', '#0d6efd');
        });
    }

    document.querySelectorAll('.form-plantilla').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const plantilla = form.querySelector('input[name="plantilla"]')?.value || '';
            const nombres = {
                cesfam_basico: 'CESFAM básico',
                sar: 'Agregar SAR / Urgencia',
                posta: 'Agregar Posta Rural',
                todo_aplica: 'Todo aplica'
            };
            Swal.fire({
                title: '¿Aplicar plantilla?',
                html: `<div style="font-size:15px;color:#6c757d;">Se aplicará:</div><div style="font-size:18px;font-weight:900;margin:10px 0;">${nombres[plantilla] || 'Plantilla'}</div><div style="font-size:14px;color:#6c757d;">Esto modificará la configuración actual. Luego debes revisar manualmente los puntos y características.</div>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Aplicar plantilla',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                confirmButtonColor: '#0d6efd',
                cancelButtonColor: '#6c757d'
            }).then(result => {
                if (result.isConfirmed) form.submit();
            });
        });
    });
});
</script>
</body>
</html>
