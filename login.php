<?php











session_start();

require_once __DIR__ . '/DB/conexion.php';
require_once __DIR__ . '/mail/enviar_codigo_2fa.php';
require_once __DIR__ . '/auth_2fa_trust.php';

header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('America/Punta_Arenas');

function responderLogin(bool $success, string $message = '', array $extra = []): void
{
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}




function enmascararCorreo(string $correo): string
{
    $correo = trim($correo);

    if ($correo === '' || strpos($correo, '@') === false) {
        return 'correo registrado';
    }

    [$usuarioCorreo, $dominio] = explode('@', $correo, 2);

    $largoUsuario = strlen($usuarioCorreo);

    if ($largoUsuario <= 1) {
        $usuarioMask = substr($usuarioCorreo, 0, 1) . '***';
    } elseif ($largoUsuario <= 3) {
        $usuarioMask = substr($usuarioCorreo, 0, 1) . str_repeat('*', $largoUsuario - 1);
    } else {
        $usuarioMask = substr($usuarioCorreo, 0, 2) . str_repeat('*', max(4, $largoUsuario - 2));
    }

    return $usuarioMask . '@' . $dominio;
}




function enviarCodigo2FACompatible(mysqli $conn, string $correo, string $nombre, string $codigo): bool
{
    if (!function_exists('enviarCodigo2FA')) {
        error_log('[LOGIN 2FA] No existe la función enviarCodigo2FA.');
        return false;
    }

    try {
        $ref = new ReflectionFunction('enviarCodigo2FA');
        $cantidadParametros = $ref->getNumberOfParameters();

        if ($cantidadParametros >= 4) {
            return enviarCodigo2FA($conn, $correo, $nombre, $codigo);
        }

        return enviarCodigo2FA($correo, $nombre, $codigo);

    } catch (Throwable $e) {
        error_log('[LOGIN 2FA] Error al enviar código: ' . $e->getMessage());
        return false;
    }
}





function finalizarLoginPor2FAVigente(mysqli $conn, int $id_usuario): void
{
    $archivoFinalizar = __DIR__ . '/auth_finalizar_login.php';

    if (!file_exists($archivoFinalizar)) {
        responderLogin(false, 'No se encontró auth_finalizar_login.php para finalizar el ingreso.');
    }

    require_once $archivoFinalizar;

    if (!function_exists('finalizarLoginSeguro')) {
        responderLogin(false, 'No existe la función finalizarLoginSeguro().');
    }

    $resultado = finalizarLoginSeguro($conn, $id_usuario);

    if (!$resultado['success']) {
        responderLogin(false, $resultado['message'] ?? 'No fue posible iniciar sesión.');
    }

    responderLogin(true, 'Ingreso correcto. Verificación en 2 pasos vigente.', [
        'requiere_2fa' => false,
        'cambiar_clave' => (int)($resultado['cambiar_clave'] ?? 0)
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderLogin(false, 'Método no permitido.');
}

$usuario = trim($_POST['usuario'] ?? '');
$clave_digitada = $_POST['clave'] ?? '';

$usuario = preg_replace('/[^0-9kK]/', '', $usuario);
$usuario = strtoupper($usuario);

if ($usuario === '' || $clave_digitada === '') {
    responderLogin(false, 'Debe completar usuario y contraseña.');
}




$sql = "SELECT 
            id,
            nombre_cuenta,
            nombres,
            apellidos,
            correo_electronico,
            usuario,
            clave_actual,
            tipos_roles,
            cambiar_clave,
            debe_cambiar_clave,
            forzar_cambio_clave,
            fecha_cambio_clave,
            proximo_cambio_clave,
            intentos_fallidos,
            bloqueado_hasta,
            estado
        FROM usuarios
        WHERE usuario = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    responderLogin(false, 'Error interno al preparar la validación.');
}

$stmt->bind_param('s', $usuario);
$stmt->execute();

$stmt->bind_result(
    $id_usuario,
    $nombre_cuenta,
    $nombres,
    $apellidos,
    $correo_electronico,
    $usuario_db,
    $clave_hash_db,
    $tipos_roles,
    $cambiar_clave,
    $debe_cambiar_clave,
    $forzar_cambio_clave,
    $fecha_cambio_clave,
    $proximo_cambio_clave,
    $intentos_fallidos,
    $bloqueado_hasta,
    $estado
);

$existe_usuario = $stmt->fetch();
$stmt->close();

if (!$existe_usuario) {
    responderLogin(false, 'Usuario o contraseña incorrectos.');
}

if ((int)$estado === 0) {
    responderLogin(false, 'La cuenta se encuentra bloqueada o deshabilitada.');
}




if (!empty($bloqueado_hasta)) {
    try {
        $ahora = new DateTime();
        $fecha_bloqueo = new DateTime($bloqueado_hasta);

        if ($ahora < $fecha_bloqueo) {
            responderLogin(false, 'La cuenta está bloqueada temporalmente por seguridad. Intente nuevamente más tarde.');
        }

    } catch (Exception $e) {
        error_log('[LOGIN] Fecha bloqueado_hasta inválida para usuario ID ' . $id_usuario);
    }
}




if (empty($clave_hash_db) || !password_verify($clave_digitada, $clave_hash_db)) {

    $intentos_actuales = (int)$intentos_fallidos + 1;

    if ($intentos_actuales >= 5) {
        $bloqueado_hasta_nuevo = date('Y-m-d H:i:s', strtotime('+15 minutes'));

        $upd = $conn->prepare("
            UPDATE usuarios
            SET intentos_fallidos = 0,
                bloqueado_hasta = ?
            WHERE id = ?
        ");

        if ($upd) {
            $upd->bind_param('si', $bloqueado_hasta_nuevo, $id_usuario);
            $upd->execute();
            $upd->close();
        }

        responderLogin(false, 'Cuenta bloqueada por 15 minutos debido a múltiples intentos fallidos.');
    }

    $upd = $conn->prepare("
        UPDATE usuarios
        SET intentos_fallidos = ?
        WHERE id = ?
    ");

    if ($upd) {
        $upd->bind_param('ii', $intentos_actuales, $id_usuario);
        $upd->execute();
        $upd->close();
    }

    responderLogin(false, 'Usuario o contraseña incorrectos.');
}





$reset = $conn->prepare("
    UPDATE usuarios
    SET intentos_fallidos = 0,
        bloqueado_hasta = NULL
    WHERE id = ?
");

if ($reset) {
    $reset->bind_param('i', $id_usuario);
    $reset->execute();
    $reset->close();
}






if (existeConfianza2FAValida($conn, (int)$id_usuario)) {
    finalizarLoginPor2FAVigente($conn, (int)$id_usuario);
}





$correo_electronico = trim((string)$correo_electronico);

if ($correo_electronico === '' || !filter_var($correo_electronico, FILTER_VALIDATE_EMAIL)) {
    responderLogin(false, 'El usuario no tiene un correo electrónico válido registrado para la verificación en 2 pasos.');
}




$invalidar = $conn->prepare("
    UPDATE login_2fa
    SET usado = 1
    WHERE usuario_id = ?
      AND usado = 0
");

if ($invalidar) {
    $invalidar->bind_param('i', $id_usuario);
    $invalidar->execute();
    $invalidar->close();
}




try {
    $codigo_2fa = (string) random_int(100000, 999999);
} catch (Exception $e) {
    responderLogin(false, 'No se pudo generar el código de seguridad.');
}

$codigo_hash = password_hash($codigo_2fa, PASSWORD_DEFAULT);
$expira_en = date('Y-m-d H:i:s', strtotime('+10 minutes'));

$ip_actual = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);




$insert = $conn->prepare("
    INSERT INTO login_2fa
        (usuario_id, codigo_hash, expira_en, intentos, usado, ip, user_agent)
    VALUES
        (?, ?, ?, 0, 0, ?, ?)
");

if (!$insert) {
    responderLogin(false, 'No se pudo preparar el código de verificación.');
}

$insert->bind_param(
    'issss',
    $id_usuario,
    $codigo_hash,
    $expira_en,
    $ip_actual,
    $user_agent
);

if (!$insert->execute()) {
    $insert->close();
    responderLogin(false, 'No se pudo guardar el código de verificación.');
}

$insert->close();






$_SESSION['pre_2fa_user_id'] = (int)$id_usuario;
$_SESSION['pre_2fa_ip'] = $ip_actual;
$_SESSION['pre_2fa_time'] = time();




$nombre_completo = trim((string)$nombres . ' ' . (string)$apellidos);

if ($nombre_completo === '') {
    $nombre_completo = (string)$nombre_cuenta;
}

if ($nombre_completo === '') {
    $nombre_completo = 'Usuario';
}




$enviado = enviarCodigo2FACompatible(
    $conn,
    $correo_electronico,
    $nombre_completo,
    $codigo_2fa
);

if (!$enviado) {

    $invalidar_fallo = $conn->prepare("
        UPDATE login_2fa
        SET usado = 1
        WHERE usuario_id = ?
          AND usado = 0
    ");

    if ($invalidar_fallo) {
        $invalidar_fallo->bind_param('i', $id_usuario);
        $invalidar_fallo->execute();
        $invalidar_fallo->close();
    }

    unset($_SESSION['pre_2fa_user_id'], $_SESSION['pre_2fa_ip'], $_SESSION['pre_2fa_time']);

    responderLogin(false, 'La contraseña es correcta, pero no se pudo enviar el código de verificación al correo registrado.');
}




responderLogin(true, 'Se envió un código de verificación al correo electrónico registrado.', [
    'requiere_2fa' => true,
    'correo_mask' => enmascararCorreo($correo_electronico)
]);
