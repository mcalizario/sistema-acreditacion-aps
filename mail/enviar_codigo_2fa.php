<?php




















use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';





if (file_exists(__DIR__ . '/../crypto_helper.php')) {
    require_once __DIR__ . '/../crypto_helper.php';
}










define('SMTP_2FA_EMAIL_ORIGEN', 'no-responder@cormupa.cl');








define('SMTP_2FA_ESTABLECIMIENTO_NOMBRE', 'Informática Cormupa');








define('SMTP_2FA_HOST', 'smtp.gmail.com');
define('SMTP_2FA_PORT', 587);
define('SMTP_2FA_SECURE', 'tls');






if (!defined('LLAVE_MAESTRA')) {
    define('LLAVE_MAESTRA', (string)(getenv('CORMUPA_LEGACY_CRYPTO_KEY') ?: ''));
}





if (!function_exists('escape2FA')) {
    function escape2FA($valor): string
    {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('obtenerIP2FA')) {
    function obtenerIP2FA(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'No disponible';
    }
}

if (!function_exists('desencriptarClaveLegacy2FA')) {
    function desencriptarClaveLegacy2FA(?string $password_encriptada): string
    {
        if ($password_encriptada === null || trim($password_encriptada) === '') {
            return '';
        }

        $password_encriptada = trim($password_encriptada);

        $metodo = 'aes-256-cbc';
        $iv = substr(hash('sha256', LLAVE_MAESTRA), 0, 16);

        $texto = openssl_decrypt(
            base64_decode($password_encriptada),
            $metodo,
            LLAVE_MAESTRA,
            0,
            $iv
        );

        return $texto === false ? '' : $texto;
    }
}

if (!function_exists('desencriptarPasswordEstablecimiento2FA')) {
    function desencriptarPasswordEstablecimiento2FA(?string $password_encriptada): string
    {
        if ($password_encriptada === null || trim($password_encriptada) === '') {
            return '';
        }

        $password_encriptada = trim($password_encriptada);

        



        if (strpos($password_encriptada, 'v1:') === 0 && function_exists('desencriptarDato')) {
            try {
                return desencriptarDato($password_encriptada);
            } catch (Throwable $e) {
                error_log('[2FA SMTP] Error desencriptando con crypto_helper: ' . $e->getMessage());
                return '';
            }
        }

        



        return desencriptarClaveLegacy2FA($password_encriptada);
    }
}

if (!function_exists('obtenerConexion2FA')) {
    function obtenerConexion2FA(): ?mysqli
    {
        global $conn;

        if (isset($conn) && $conn instanceof mysqli) {
            return $conn;
        }

        $conexionPath = __DIR__ . '/../DB/conexion.php';

        if (!file_exists($conexionPath)) {
            error_log('[2FA SMTP] No se encontró DB/conexion.php');
            return null;
        }

        require_once $conexionPath;

        if (isset($conn) && $conn instanceof mysqli) {
            return $conn;
        }

        error_log('[2FA SMTP] No existe conexión mysqli disponible.');
        return null;
    }
}

if (!function_exists('obtenerSMTP2FADesdeEstablecimientos')) {
    function obtenerSMTP2FADesdeEstablecimientos(mysqli $conn): ?array
    {
        $smtp = null;

        


        if (SMTP_2FA_EMAIL_ORIGEN !== '') {
            $sql = "
                SELECT id, nombre, email_origen, email_password, email_remitente
                FROM establecimientos
                WHERE email_origen = ?
                  AND email_origen IS NOT NULL
                  AND email_origen <> ''
                  AND email_password IS NOT NULL
                  AND email_password <> ''
                LIMIT 1
            ";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $email = SMTP_2FA_EMAIL_ORIGEN;
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $res = $stmt->get_result();

                if ($res && $res->num_rows > 0) {
                    $smtp = $res->fetch_assoc();
                }

                $stmt->close();
            }
        }

        


        if (!$smtp && SMTP_2FA_ESTABLECIMIENTO_NOMBRE !== '') {
            $sql = "
                SELECT id, nombre, email_origen, email_password, email_remitente
                FROM establecimientos
                WHERE nombre = ?
                  AND email_origen IS NOT NULL
                  AND email_origen <> ''
                  AND email_password IS NOT NULL
                  AND email_password <> ''
                LIMIT 1
            ";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $nombre = SMTP_2FA_ESTABLECIMIENTO_NOMBRE;
                $stmt->bind_param('s', $nombre);
                $stmt->execute();
                $res = $stmt->get_result();

                if ($res && $res->num_rows > 0) {
                    $smtp = $res->fetch_assoc();
                }

                $stmt->close();
            }
        }

        


        if (!$smtp) {
            $sql = "
                SELECT id, nombre, email_origen, email_password, email_remitente
                FROM establecimientos
                WHERE email_origen IS NOT NULL
                  AND email_origen <> ''
                  AND email_password IS NOT NULL
                  AND email_password <> ''
                ORDER BY id ASC
                LIMIT 1
            ";

            $res = $conn->query($sql);

            if ($res && $res->num_rows > 0) {
                $smtp = $res->fetch_assoc();
            }
        }

        if (!$smtp) {
            error_log('[2FA SMTP] No se encontró cuenta SMTP en tabla establecimientos.');
            return null;
        }

        $username = trim((string)$smtp['email_origen']);
        $password = desencriptarPasswordEstablecimiento2FA($smtp['email_password'] ?? '');
        $fromName = trim((string)($smtp['email_remitente'] ?? ''));

        if ($fromName === '') {
            $fromName = trim((string)($smtp['nombre'] ?? 'Sistema APS CORMUPA'));
        }

        if ($username === '' || $password === '') {
            error_log('[2FA SMTP] Credenciales SMTP incompletas o no se pudo desencriptar la clave. Establecimiento ID: ' . ($smtp['id'] ?? 'N/D'));
            return null;
        }

        return [
            'id'       => (int)$smtp['id'],
            'username' => $username,
            'password' => $password,
            'name'     => $fromName
        ];
    }
}

if (!function_exists('crearPlantillaHTML2FA')) {
    function crearPlantillaHTML2FA(string $nombreUsuario, string $codigo, string $fecha, string $ip, string $correoEmisor): string
    {
        $nombreSeguro = escape2FA($nombreUsuario);
        $codigoSeguro = escape2FA($codigo);
        $fechaSeguro  = escape2FA($fecha);
        $ipSeguro     = escape2FA($ip);
        $emisorSeguro = escape2FA($correoEmisor);

        return '
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Código de verificación</title>
</head>

<body style="margin:0; padding:0; background:#eef2f7; font-family:Arial, Helvetica, sans-serif;">

<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7; padding:32px 0;">
    <tr>
        <td align="center">

            <table width="640" cellpadding="0" cellspacing="0" style="background:#ffffff; border-radius:18px; overflow:hidden; box-shadow:0 12px 34px rgba(15,23,42,0.14); border:1px solid #d9e2ef;">

                <tr>
                    <td style="background:#003e7a; padding:26px 34px; color:#ffffff; border-bottom:5px solid #ffcc00;">
                        <table width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td>
                                    <h2 style="margin:0; font-size:23px; font-weight:700; letter-spacing:-0.3px;">
                                        Sistema APS CORMUPA
                                    </h2>
                                    <p style="margin:7px 0 0 0; font-size:13px; color:#dbeafe;">
                                        Verificación de acceso en dos pasos
                                    </p>
                                </td>
                                <td align="right" style="font-size:12px; color:#dbeafe;">
                                    Seguridad Institucional
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <tr>
                    <td style="padding:34px 38px 26px 38px;">

                        <p style="font-size:15px; color:#1f2937; margin:0 0 18px 0;">
                            Estimado/a <strong>' . $nombreSeguro . '</strong>,
                        </p>

                        <p style="font-size:15px; color:#374151; line-height:1.65; margin:0 0 20px 0;">
                            Se ha solicitado iniciar sesión en el sistema institucional. Para completar el ingreso, utilice el siguiente código de verificación:
                        </p>

                        <div style="text-align:center; margin:32px 0;">
                            <div style="display:inline-block; background:#f0f6ff; border:1px solid #bfd7ff; border-radius:16px; padding:22px 38px; box-shadow:0 6px 18px rgba(0,62,122,0.08);">
                                <div style="font-size:12px; color:#64748b; text-transform:uppercase; letter-spacing:1.2px; margin-bottom:8px;">
                                    Código de acceso
                                </div>
                                <span style="font-size:36px; font-weight:800; color:#003e7a; letter-spacing:9px;">
                                    ' . $codigoSeguro . '
                                </span>
                            </div>
                        </div>

                        <table width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0;">
                            <tr>
                                <td style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:15px 18px;">
                                    <p style="margin:0; font-size:14px; color:#334155; line-height:1.6;">
                                        Este código tiene una validez de <strong>10 minutos</strong>. Por seguridad, no lo comparta con nadie.
                                    </p>
                                </td>
                            </tr>
                        </table>

                        <div style="background:#fff8e1; border-left:5px solid #ffcc00; padding:14px 16px; margin:22px 0; border-radius:10px;">
                            <p style="margin:0; font-size:13px; color:#7a5a00; line-height:1.55;">
                                Si usted no solicitó este acceso, ignore este mensaje e informe inmediatamente a Soporte TIC.
                            </p>
                        </div>

                        <div style="background:#f1f5f9; border:1px solid #dbe3ee; padding:14px 16px; margin:22px 0; border-radius:10px;">
                            <p style="margin:0; font-size:13px; color:#475569; line-height:1.55;">
                                <strong>Importante:</strong> Este correo fue generado automáticamente por el sistema.
                                <strong>No responda a este mensaje.</strong>
                            </p>
                        </div>

                        <table width="100%" cellpadding="0" cellspacing="0" style="margin-top:24px;">
                            <tr>
                                <td style="font-size:12px; color:#64748b; line-height:1.6; border-top:1px solid #e5e7eb; padding-top:14px;">
                                    <strong>Fecha de solicitud:</strong> ' . $fechaSeguro . '<br>
                                    <strong>IP de solicitud:</strong> ' . $ipSeguro . '
                                </td>
                            </tr>
                        </table>

                    </td>
                </tr>

                <tr>
                    <td style="background:#003e7a; padding:18px 30px; text-align:center;">
                        <p style="margin:0; font-size:12px; color:#dbeafe;">
                            Corporación Municipal de Punta Arenas - Área Salud
                        </p>
                        <p style="margin:6px 0 0 0; font-size:11px; color:#a9c7ee;">
                            Mensaje automático enviado desde ' . $emisorSeguro . '
                        </p>
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>';
    }
}

if (!function_exists('crearAltBody2FA')) {
    function crearAltBody2FA(string $nombreUsuario, string $codigo, string $fecha, string $ip, string $correoEmisor): string
    {
        return
            "Sistema APS CORMUPA\n\n" .
            "Estimado/a {$nombreUsuario},\n\n" .
            "Se ha solicitado iniciar sesión en el sistema institucional.\n" .
            "Su código de verificación es: {$codigo}\n\n" .
            "Este código vence en 10 minutos.\n" .
            "No lo comparta con nadie.\n\n" .
            "Fecha de solicitud: {$fecha}\n" .
            "IP de solicitud: {$ip}\n\n" .
            "Importante: Este correo fue generado automáticamente desde {$correoEmisor}. No responda a este mensaje.\n\n" .
            "Corporación Municipal de Punta Arenas - Área Salud";
    }
}





function enviarCodigo2FA(...$args): bool
{
    




    if (isset($args[0]) && $args[0] instanceof mysqli) {
        $conn          = $args[0];
        $correoDestino = (string)($args[1] ?? '');
        $nombreUsuario = (string)($args[2] ?? '');
        $codigo        = (string)($args[3] ?? '');
    } else {
        $conn          = obtenerConexion2FA();
        $correoDestino = (string)($args[0] ?? '');
        $nombreUsuario = (string)($args[1] ?? '');
        $codigo        = (string)($args[2] ?? '');
    }

    if (!$conn instanceof mysqli) {
        error_log('[2FA SMTP] No hay conexión mysqli disponible.');
        return false;
    }

    $correoDestino = trim($correoDestino);
    $nombreUsuario = trim($nombreUsuario);

    if ($nombreUsuario === '') {
        $nombreUsuario = 'Usuario';
    }

    if ($correoDestino === '' || !filter_var($correoDestino, FILTER_VALIDATE_EMAIL)) {
        error_log('[2FA SMTP] Correo destino inválido: ' . $correoDestino);
        return false;
    }

    if ($codigo === '' || !preg_match('/^[0-9]{6}$/', $codigo)) {
        error_log('[2FA SMTP] Código inválido.');
        return false;
    }

    $smtp = obtenerSMTP2FADesdeEstablecimientos($conn);

    if (!$smtp) {
        error_log('[2FA SMTP] No se pudo obtener SMTP desde establecimientos.');
        return false;
    }

    $mail = new PHPMailer(true);

    try {
        $ip = obtenerIP2FA();
        $fecha = date('d-m-Y H:i:s');

        $mail->isSMTP();
        $mail->Host       = SMTP_2FA_HOST;
        $mail->Port       = SMTP_2FA_PORT;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp['username'];
        $mail->Password   = $smtp['password'];

        if (SMTP_2FA_SECURE === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->CharSet  = 'UTF-8';
        $mail->Encoding = 'base64';

        



        $mail->setFrom($smtp['username'], $smtp['name']);
        $mail->addAddress($correoDestino, $nombreUsuario);

        $mail->isHTML(true);
        $mail->Subject = 'Código de verificación - Sistema APS CORMUPA';
        $mail->Body    = crearPlantillaHTML2FA($nombreUsuario, $codigo, $fecha, $ip, $smtp['username']);
        $mail->AltBody = crearAltBody2FA($nombreUsuario, $codigo, $fecha, $ip, $smtp['username']);

        return $mail->send();

    } catch (Exception $e) {
        error_log('[2FA SMTP] Error PHPMailer: ' . $mail->ErrorInfo);
        return false;
    } catch (Throwable $e) {
        error_log('[2FA SMTP] Error inesperado: ' . $e->getMessage());
        return false;
    }
}
?>
