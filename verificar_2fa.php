<?php











session_start();

require_once __DIR__ . '/DB/conexion.php';
require_once __DIR__ . '/auth_finalizar_login.php';
require_once __DIR__ . '/auth_2fa_trust.php';

header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('America/Punta_Arenas');

function responder2FA(bool $success, string $message = '', array $extra = []): void
{
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder2FA(false, 'Método no permitido.');
}

$id_usuario = (int)($_SESSION['pre_2fa_user_id'] ?? 0);
$ip_sesion  = $_SESSION['pre_2fa_ip'] ?? '';
$time_2fa   = (int)($_SESSION['pre_2fa_time'] ?? 0);

$ip_actual = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$codigo = trim($_POST['codigo'] ?? '');

if ($id_usuario <= 0) {
    responder2FA(false, 'La verificación expiró. Inicie sesión nuevamente.');
}

if ($time_2fa <= 0 || (time() - $time_2fa) > 900) {
    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responder2FA(false, 'El tiempo de verificación expiró. Inicie sesión nuevamente.');
}

if ($ip_sesion !== '' && $ip_sesion !== $ip_actual) {
    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responder2FA(false, 'La verificación fue rechazada por cambio de IP.');
}

if ($codigo === '' || !preg_match('/^[0-9]{6}$/', $codigo)) {
    responder2FA(false, 'Debe ingresar un código válido de 6 dígitos.');
}




$sql = "SELECT 
            id,
            codigo_hash,
            expira_en,
            intentos,
            usado
        FROM login_2fa
        WHERE usuario_id = ?
          AND usado = 0
        ORDER BY id DESC
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    responder2FA(false, 'Error interno al validar el código.');
}

$stmt->bind_param('i', $id_usuario);
$stmt->execute();

$stmt->bind_result(
    $id_2fa,
    $codigo_hash,
    $expira_en,
    $intentos,
    $usado
);

$existe_codigo = $stmt->fetch();
$stmt->close();

if (!$existe_codigo) {
    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responder2FA(false, 'No existe un código de verificación activo. Inicie sesión nuevamente.');
}




try {
    $ahora = new DateTime();
    $fecha_expiracion = new DateTime($expira_en);

    if ($ahora > $fecha_expiracion) {
        $upd = $conn->prepare("
            UPDATE login_2fa
            SET usado = 1
            WHERE id = ?
        ");

        if ($upd) {
            $upd->bind_param('i', $id_2fa);
            $upd->execute();
            $upd->close();
        }

        unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

        responder2FA(false, 'El código expiró. Inicie sesión nuevamente.');
    }
} catch (Exception $e) {
    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responder2FA(false, 'Error al validar la fecha de expiración del código.');
}




if ((int)$intentos >= 3) {
    $upd = $conn->prepare("
        UPDATE login_2fa
        SET usado = 1
        WHERE id = ?
    ");

    if ($upd) {
        $upd->bind_param('i', $id_2fa);
        $upd->execute();
        $upd->close();
    }

    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responder2FA(false, 'El código fue bloqueado por demasiados intentos. Inicie sesión nuevamente.');
}




if (!password_verify($codigo, $codigo_hash)) {
    $nuevo_intento = (int)$intentos + 1;

    $upd = $conn->prepare("
        UPDATE login_2fa
        SET intentos = ?
        WHERE id = ?
    ");

    if ($upd) {
        $upd->bind_param('ii', $nuevo_intento, $id_2fa);
        $upd->execute();
        $upd->close();
    }

    $intentos_restantes = max(0, 3 - $nuevo_intento);

    responder2FA(false, 'Código incorrecto. Intentos restantes: ' . $intentos_restantes);
}





$usado_en = date('Y-m-d H:i:s');

$upd = $conn->prepare("
    UPDATE login_2fa
    SET usado = 1,
        usado_en = ?
    WHERE id = ?
");

if ($upd) {
    $upd->bind_param('si', $usado_en, $id_2fa);
    $upd->execute();
    $upd->close();
}









if (function_exists('crearConfianza2FA')) {
    crearConfianza2FA($conn, (int)$id_usuario);
} else {
    error_log('[2FA] No existe la función crearConfianza2FA(). Revise auth_2fa_trust.php');
}




unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);








$resultado_login = finalizarLoginSeguro($conn, $id_usuario);

if (!$resultado_login['success']) {
    responder2FA(false, $resultado_login['message'] ?? 'No se pudo finalizar el inicio de sesión.');
}




responder2FA(true, 'Verificación correcta.', [
    'cambiar_clave' => (int)($resultado_login['cambiar_clave'] ?? 0)
]);
?>