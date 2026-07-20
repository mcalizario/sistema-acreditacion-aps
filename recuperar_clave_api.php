<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/DB/conexion.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/mail/enviar_codigo_2fa.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function responder($ok, $msg) {
    echo json_encode([
        'ok' => $ok,
        'msg' => $msg
    ]);
    exit;
}

$usuario = strtoupper(trim($_POST['usuario'] ?? ''));

if ($usuario === '') {
    responder(false, 'Debe ingresar su RUN.');
}

if (!preg_match('/^[0-9]{7,8}[0-9K]$/', $usuario)) {
    responder(false, 'El RUN ingresado no tiene un formato válido.');
}

try {
    $stmt = $conn->prepare("
        SELECT id,
               usuario,
               TRIM(CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, ''))) AS nombre,
               correo_electronico AS correo
        FROM usuarios
        WHERE usuario = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $usuario);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    



    $mensajeGenerico = 'Si el RUN tiene un correo registrado, se enviará un enlace de recuperación.';

    if (!$user) {
        responder(true, $mensajeGenerico);
    }

    if (empty($user['correo'])) {
        responder(true, $mensajeGenerico);
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expira = date('Y-m-d H:i:s', strtotime('+30 minutes'));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $stmtInsert = $conn->prepare("
        INSERT INTO password_resets 
        (usuario_id, token_hash, expira_at, ip_solicitud)
        VALUES (?, ?, ?, ?)
    ");
    $stmtInsert->bind_param(
        "isss",
        $user['id'],
        $tokenHash,
        $expira,
        $ip
    );
    $stmtInsert->execute();

    $usaHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $esquema = $usaHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $directorio = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $link = $esquema . '://' . $host . $directorio . '/restablecer_clave.php?token=' . urlencode($token);

    $mail = new PHPMailer(true);
    $smtp = function_exists('obtenerSMTP2FADesdeEstablecimientos')
        ? obtenerSMTP2FADesdeEstablecimientos($conn)
        : null;

    if (!$smtp) {
        throw new Exception('No existe una cuenta SMTP configurada.');
    }

    



    $mail->isSMTP();
    $mail->Host       = defined('SMTP_2FA_HOST') ? SMTP_2FA_HOST : 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $smtp['username'];
    $mail->Password   = $smtp['password'];
    $mail->SMTPSecure = (defined('SMTP_2FA_SECURE') && SMTP_2FA_SECURE === 'ssl')
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = defined('SMTP_2FA_PORT') ? SMTP_2FA_PORT : 587;

    $mail->CharSet = 'UTF-8';
    $mail->setFrom($smtp['username'], $smtp['name']);
    $mail->addAddress($user['correo']);

    $mail->isHTML(true);
    $mail->Subject = 'Recuperación de contraseña - Intranet Salud APS';

    $mail->Body = "
        <div style='font-family:Arial,sans-serif; color:#333;'>
            <h2 style='color:#003e7a;'>Recuperación de contraseña</h2>

            <p>Estimado/a {$user['nombre']},</p>

            <p>Se solicitó el restablecimiento de contraseña para su cuenta en la Intranet Salud APS.</p>

            <p>
                <a href='{$link}' 
                   style='background:#003e7a;color:#fff;padding:12px 18px;
                          text-decoration:none;border-radius:8px;display:inline-block;'>
                    Restablecer contraseña
                </a>
            </p>

            <p>Este enlace estará disponible por 30 minutos.</p>

            <p>Si usted no solicitó este cambio, puede ignorar este mensaje.</p>

            <hr>
            <small>APS CORMUPA 2026 - Departamento de Informática</small>
        </div>
    ";

    $mail->AltBody = "Para restablecer su contraseña ingrese al siguiente enlace: {$link}";

    $mail->send();

    responder(true, $mensajeGenerico);

} catch (Exception $e) {
    responder(false, 'No fue posible enviar el correo de recuperación.');
}
