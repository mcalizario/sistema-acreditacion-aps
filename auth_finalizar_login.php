<?php






function finalizarLoginSeguro(mysqli $conn, int $id_usuario): array
{
    require_once __DIR__ . '/funciones_permisos.php';

    date_default_timezone_set('America/Punta_Arenas');

    $sql = "SELECT 
                id,
                nombre_cuenta,
                tipos_roles,
                cambiar_clave,
                debe_cambiar_clave,
                forzar_cambio_clave,
                fecha_cambio_clave,
                proximo_cambio_clave,
                estado
            FROM usuarios
            WHERE id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [
            'success' => false,
            'message' => 'Error interno al cargar datos del usuario.'
        ];
    }

    $stmt->bind_param('i', $id_usuario);
    $stmt->execute();

    $stmt->bind_result(
        $id,
        $nombre_usuario,
        $tipos_roles,
        $cambiar_clave,
        $debe_cambiar_clave,
        $forzar_cambio_clave,
        $fecha_cambio_clave,
        $proximo_cambio_clave,
        $estado
    );

    $existe = $stmt->fetch();
    $stmt->close();

    if (!$existe) {
        return [
            'success' => false,
            'message' => 'Usuario no encontrado.'
        ];
    }

    if ((int)$estado === 0) {
        return [
            'success' => false,
            'message' => 'La cuenta se encuentra bloqueada o deshabilitada.'
        ];
    }

    session_regenerate_id(true);

    $_SESSION['id_usuario'] = (int)$id_usuario;
    $_SESSION['nombre_cuenta'] = $nombre_usuario;
    $_SESSION['roles'] = [(int)$tipos_roles];
    $_SESSION['tipos_roles'] = (int)$tipos_roles;
    $_SESSION['rol_id'] = (int)$tipos_roles;
    $_SESSION['acceso_todos_establecimientos'] = ((int)$tipos_roles === 1);

    $_SESSION['ubicaciones_permitidas'] = [];
    $_SESSION['establecimientos_permitidos_ids'] = [];
    $_SESSION['ubicaciones_ids'] = [];

    $sql_establecimientos = "
        SELECT e.id, e.nombre
        FROM usuario_establecimiento ue
        INNER JOIN establecimientos e ON ue.establecimiento_id = e.id
        WHERE ue.usuario_id = ?
          AND e.estado = 1
        ORDER BY ue.es_principal DESC, e.nombre ASC
    ";

    $stmt_est = $conn->prepare($sql_establecimientos);

    if ($stmt_est) {
        $stmt_est->bind_param('i', $id_usuario);
        $stmt_est->execute();

        $result_est = $stmt_est->get_result();

        while ($row = $result_est->fetch_assoc()) {
            $_SESSION['ubicaciones_permitidas'][] = $row['nombre'];
            $_SESSION['establecimientos_permitidos_ids'][] = (int)$row['id'];
            $_SESSION['ubicaciones_ids'][] = (int)$row['id'];
        }

        $stmt_est->close();
    }

    if (empty($_SESSION['ubicaciones_permitidas'])) {
        session_unset();
        session_destroy();

        return [
            'success' => false,
            'message' => 'Acceso denegado: el usuario no tiene establecimientos asignados.'
        ];
    }

    $_SESSION['ubicacion_actual'] = $_SESSION['ubicaciones_permitidas'][0];
    $_SESSION['establecimiento_id'] = $_SESSION['establecimientos_permitidos_ids'][0];
    $_SESSION['establecimiento_principal_id'] = $_SESSION['establecimientos_permitidos_ids'][0];

    $_SESSION['user_ip'] = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $_SESSION['ip_usuario'] = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $_SESSION['ultima_actividad'] = time();

    if (function_exists('cargarPermisos')) {
        cargarPermisos($tipos_roles, $conn);
    }

    $debe_cambiar = false;

    if (
        (int)$cambiar_clave === 1 ||
        (int)$debe_cambiar_clave === 1 ||
        (int)$forzar_cambio_clave === 1
    ) {
        $debe_cambiar = true;
    }

    if (!$debe_cambiar && !empty($proximo_cambio_clave)) {
        try {
            $hoy = new DateTime();
            $fecha_proxima = new DateTime($proximo_cambio_clave);

            if ($hoy >= $fecha_proxima) {
                $debe_cambiar = true;
            }
        } catch (Exception $e) {
            $debe_cambiar = true;
        }
    }

    if (!$debe_cambiar && empty($proximo_cambio_clave)) {
        $debe_cambiar = true;
    }

    $_SESSION['forzar_cambio_clave'] = $debe_cambiar ? 1 : 0;

    $fecha_actual = date('Y-m-d H:i:s');
    $ip_actual = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    $update = $conn->prepare("
        UPDATE usuarios
        SET ultima_sesion = ?,
            ultima_ip = ?
        WHERE id = ?
    ");

    if ($update) {
        $update->bind_param('ssi', $fecha_actual, $ip_actual, $id_usuario);
        $update->execute();
        $update->close();
    }

    return [
        'success' => true,
        'cambiar_clave' => $debe_cambiar ? 1 : 0
    ];
}
