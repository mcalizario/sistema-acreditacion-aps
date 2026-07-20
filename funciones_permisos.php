<?php
 
function cargarPermisos($rol_id, $conn) {
    $_SESSION['menu_permissions'] = [];
    $_SESSION['permisos'] = [];

    $sql = "
        SELECT pd.modulo, pd.accion
        FROM permisos_definidos pd
        JOIN roles_permisos rp ON pd.id = rp.permiso_id
        WHERE rp.rol_id = ?
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Error en prepare(): " . $conn->error);
    }

    $stmt->bind_param("i", $rol_id);  
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $modulo = $row['modulo'];
        $accion = $row['accion'];

        if (!isset($_SESSION['menu_permissions'][$modulo])) {
            $_SESSION['menu_permissions'][$modulo] = [];
        }
        $_SESSION['menu_permissions'][$modulo][] = $accion;
        $_SESSION['permisos'][] = $accion;
    }

    $stmt->close();
}

?>








