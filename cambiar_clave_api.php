<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

require_once("DB/conexion.php");

date_default_timezone_set('America/Punta_Arenas');

if (!isset($_SESSION['id_usuario'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Sesión expirada. Inicie sesión nuevamente.'
    ]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Método no permitido.'
    ]);
    exit();
}

$id = (int)$_SESSION['id_usuario'];

$actual = $_POST['clave_actual'] ?? '';
$nueva = $_POST['nueva_clave'] ?? '';
$confirmar = $_POST['confirmar_clave'] ?? '';

if ($actual === '' || $nueva === '' || $confirmar === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Debe completar todos los campos.'
    ]);
    exit();
}

if ($nueva !== $confirmar) {
    echo json_encode([
        'success' => false,
        'message' => 'La nueva contraseña y la confirmación no coinciden.'
    ]);
    exit();
}

if (strlen($nueva) < 8) {
    echo json_encode([
        'success' => false,
        'message' => 'La nueva contraseña debe tener mínimo 8 caracteres.'
    ]);
    exit();
}

if (!preg_match('/[A-ZÁÉÍÓÚÑ]/', $nueva)) {
    echo json_encode([
        'success' => false,
        'message' => 'La nueva contraseña debe tener al menos una letra mayúscula.'
    ]);
    exit();
}

if (!preg_match('/[0-9]/', $nueva)) {
    echo json_encode([
        'success' => false,
        'message' => 'La nueva contraseña debe tener al menos un número.'
    ]);
    exit();
}




$stmt = $conn->prepare("
    SELECT clave_actual 
    FROM usuarios 
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Error interno al preparar la validación.'
    ]);
    exit();
}

$stmt->bind_param("i", $id);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user || !password_verify($actual, $user['clave_actual'])) {
    echo json_encode([
        'success' => false,
        'message' => 'La contraseña actual es incorrecta.'
    ]);
    exit();
}

if (password_verify($nueva, $user['clave_actual'])) {
    echo json_encode([
        'success' => false,
        'message' => 'La nueva contraseña no puede ser igual a la contraseña actual.'
    ]);
    exit();
}




$nueva_hash = password_hash($nueva, PASSWORD_DEFAULT);

if (!$nueva_hash) {
    echo json_encode([
        'success' => false,
        'message' => 'No se pudo generar la nueva contraseña segura.'
    ]);
    exit();
}







$update = $conn->prepare("
    UPDATE usuarios 
    SET clave_actual = ?,
        cambiar_clave = 0,
        debe_cambiar_clave = 0,
        forzar_cambio_clave = 0,
        clave_actualizada_en = NOW(),
        fecha_cambio_clave = NOW(),
        proximo_cambio_clave = DATE_ADD(CURDATE(), INTERVAL 90 DAY)
    WHERE id = ?
");

if (!$update) {
    echo json_encode([
        'success' => false,
        'message' => 'Error interno al preparar la actualización.'
    ]);
    exit();
}

$update->bind_param("si", $nueva_hash, $id);

if ($update->execute()) {

    


    $_SESSION['forzar_cambio_clave'] = 0;
    $_SESSION['debe_cambiar_clave'] = 0;
    $_SESSION['cambiar_clave'] = 0;

    echo json_encode([
        'success' => true,
        'message' => 'Contraseña actualizada correctamente.'
    ]);
    exit();

} else {
    echo json_encode([
        'success' => false,
        'message' => 'Error al actualizar la base de datos.'
    ]);
    exit();
}