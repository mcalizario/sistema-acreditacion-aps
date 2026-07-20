<?php















use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$autoloadAcc = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoloadAcc)) {
    require_once $autoloadAcc;
} else {
    $autoloadAccRoot = __DIR__ . '/vendor/autoload.php';
    if (file_exists($autoloadAccRoot)) {
        require_once $autoloadAccRoot;
    }
}

$cryptoAcc = __DIR__ . '/../crypto_helper.php';
if (file_exists($cryptoAcc)) {
    require_once $cryptoAcc;
} elseif (file_exists(__DIR__ . '/crypto_helper.php')) {
    require_once __DIR__ . '/crypto_helper.php';
}








if (!defined('SMTP_ACREDITACION_EMAIL_ORIGEN')) {
    define('SMTP_ACREDITACION_EMAIL_ORIGEN', 'informacion.acreditacion@cormupa.cl');
}





if (!defined('SMTP_ACREDITACION_NOMBRE_BUSQUEDA')) {
    define('SMTP_ACREDITACION_NOMBRE_BUSQUEDA', 'Información de Acreditación');
}

if (!defined('SMTP_ACREDITACION_HOST')) {
    define('SMTP_ACREDITACION_HOST', 'smtp.gmail.com');
}
if (!defined('SMTP_ACREDITACION_PORT')) {
    define('SMTP_ACREDITACION_PORT', 587);
}
if (!defined('SMTP_ACREDITACION_SECURE')) {
    define('SMTP_ACREDITACION_SECURE', 'tls');
}

if (!defined('SMTP_ACREDITACION_FROM_NAME')) {
    define('SMTP_ACREDITACION_FROM_NAME', 'Información de Acreditación APS');
}
$acreditacionBaseUrl = rtrim((string)(getenv('ACREDITACION_BASE_URL') ?: 'http://localhost'), '/');
if (!defined('ACREDITACION_CORREO_LOGO_URL')) {
    define('ACREDITACION_CORREO_LOGO_URL', $acreditacionBaseUrl . '/img/LogoCorp.png');
}
if (!defined('ACREDITACION_CORREO_PORTAL_URL')) {
    define('ACREDITACION_CORREO_PORTAL_URL', $acreditacionBaseUrl . '/AcreditacionMisPautas.php');
}





if (!defined('LLAVE_MAESTRA')) {
    define('LLAVE_MAESTRA', (string)(getenv('CORMUPA_LEGACY_CRYPTO_KEY') ?: ''));
}

if (!function_exists('accsmtp_h')) {
    function accsmtp_h($valor): string
    {
        return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('accsmtp_existe_columna')) {
    function accsmtp_existe_columna(mysqli $db, string $tabla, string $columna): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !preg_match('/^[a-zA-Z0-9_]+$/', $columna)) {
            return false;
        }

        $res = $db->query("SHOW COLUMNS FROM `{$tabla}` LIKE '" . $db->real_escape_string($columna) . "'");
        return $res && $res->num_rows > 0;
    }
}

if (!function_exists('accsmtp_desencriptar_legacy')) {
    function accsmtp_desencriptar_legacy(?string $passwordEncriptada): string
    {
        if ($passwordEncriptada === null || trim($passwordEncriptada) === '') {
            return '';
        }

        $passwordEncriptada = trim($passwordEncriptada);
        $metodo = 'aes-256-cbc';
        $iv = substr(hash('sha256', LLAVE_MAESTRA), 0, 16);

        $texto = openssl_decrypt(
            base64_decode($passwordEncriptada),
            $metodo,
            LLAVE_MAESTRA,
            0,
            $iv
        );

        return $texto === false ? '' : $texto;
    }
}

if (!function_exists('accsmtp_desencriptar_password')) {
    function accsmtp_desencriptar_password(?string $passwordEncriptada): string
    {
        if ($passwordEncriptada === null || trim($passwordEncriptada) === '') {
            return '';
        }

        $passwordEncriptada = trim($passwordEncriptada);

        if (strpos($passwordEncriptada, 'v1:') === 0 && function_exists('desencriptarDato')) {
            try {
                return desencriptarDato($passwordEncriptada);
            } catch (Throwable $e) {
                error_log('[ACREDITACION SMTP] Error desencriptando con crypto_helper: ' . $e->getMessage());
                return '';
            }
        }

        return accsmtp_desencriptar_legacy($passwordEncriptada);
    }
}

if (!function_exists('obtenerSMTPAcreditacionDesdeEstablecimientos')) {
    function obtenerSMTPAcreditacionDesdeEstablecimientos(mysqli $conn): ?array
    {
        $smtp = null;

        if (!accsmtp_existe_columna($conn, 'establecimientos', 'email_origen') ||
            !accsmtp_existe_columna($conn, 'establecimientos', 'email_password')) {
            error_log('[ACREDITACION SMTP] La tabla establecimientos no tiene email_origen/email_password.');
            return null;
        }

        $select = "SELECT id, nombre, email_origen, email_password, email_remitente FROM establecimientos";
        $whereBase = " email_origen IS NOT NULL AND email_origen <> ''
                       AND email_password IS NOT NULL AND email_password <> '' ";

        


        if (SMTP_ACREDITACION_EMAIL_ORIGEN !== '') {
            $sql = "{$select}
                    WHERE email_origen = ?
                      AND {$whereBase}
                    LIMIT 1";
            if ($stmt = $conn->prepare($sql)) {
                $email = SMTP_ACREDITACION_EMAIL_ORIGEN;
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $smtp = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }

        


        if (!$smtp && accsmtp_existe_columna($conn, 'establecimientos', 'email_remitente')) {
            $sql = "{$select}
                    WHERE email_remitente LIKE ?
                      AND {$whereBase}
                    ORDER BY id ASC
                    LIMIT 1";
            if ($stmt = $conn->prepare($sql)) {
                $like = '%' . SMTP_ACREDITACION_NOMBRE_BUSQUEDA . '%';
                $stmt->bind_param('s', $like);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $smtp = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }

        


        if (!$smtp && accsmtp_existe_columna($conn, 'establecimientos', 'nombre')) {
            $sql = "{$select}
                    WHERE nombre LIKE ?
                      AND {$whereBase}
                    ORDER BY id ASC
                    LIMIT 1";
            if ($stmt = $conn->prepare($sql)) {
                $like = '%' . SMTP_ACREDITACION_NOMBRE_BUSQUEDA . '%';
                $stmt->bind_param('s', $like);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $smtp = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }

        


        if (!$smtp) {
            $sql = "{$select}
                    WHERE {$whereBase}
                    ORDER BY id ASC
                    LIMIT 1";
            $res = $conn->query($sql);
            if ($res && $res->num_rows > 0) {
                $smtp = $res->fetch_assoc();
            }
        }

        if (!$smtp) {
            error_log('[ACREDITACION SMTP] No se encontró cuenta SMTP en establecimientos.');
            return null;
        }

        $username = trim((string)($smtp['email_origen'] ?? ''));
        $password = accsmtp_desencriptar_password($smtp['email_password'] ?? '');
        $fromName = trim((string)($smtp['email_remitente'] ?? ''));

        if ($fromName === '') {
            $fromName = SMTP_ACREDITACION_FROM_NAME;
        }

        if ($username === '' || $password === '') {
            error_log('[ACREDITACION SMTP] Credenciales incompletas o clave no desencriptada. Establecimiento ID: ' . ($smtp['id'] ?? 'N/D'));
            return null;
        }

        return [
            'id'       => (int)($smtp['id'] ?? 0),
            'username' => $username,
            'password' => $password,
            'name'     => $fromName,
        ];
    }
}

if (!function_exists('crearPlantillaHTMLAcreditacion')) {
    function crearPlantillaHTMLAcreditacion(
        string $titulo,
        string $contenidoHtml,
        string $botonTexto = '',
        string $botonUrl = '',
        string $correoEmisor = ''
    ): string {
        $tituloSeguro = accsmtp_h($titulo);
        $emisorSeguro = accsmtp_h($correoEmisor !== '' ? $correoEmisor : SMTP_ACREDITACION_EMAIL_ORIGEN);
        $fechaSeguro = date('d-m-Y H:i:s');
        $logoUrl = accsmtp_h(ACREDITACION_CORREO_LOGO_URL);
        $portalUrl = $botonUrl !== '' ? accsmtp_h($botonUrl) : accsmtp_h(ACREDITACION_CORREO_PORTAL_URL);

        $boton = '';
        if ($botonTexto !== '') {
            $boton = '
                <div style="text-align:center; padding:8px 0 0 0;">
                    <a href="' . $portalUrl . '"
                       style="display:inline-block; background:linear-gradient(135deg,#0b5ed7 0%,#003e7a 100%); color:#ffffff; text-decoration:none; padding:14px 24px; border-radius:14px; font-weight:800; font-size:14px; letter-spacing:.2px; box-shadow:0 8px 18px rgba(0,62,122,.24);">
                        ' . accsmtp_h($botonTexto) . '
                    </a>
                </div>';
        }

        return '<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . $tituloSeguro . '</title>
</head>
<body style="margin:0; padding:0; background:#eef3f8; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8; margin:0; padding:24px 0;">
<tr>
<td align="center">
<table role="presentation" width="700" cellpadding="0" cellspacing="0" style="width:700px; max-width:700px; background:#ffffff; border:1px solid #d9e4f1; border-radius:24px; overflow:hidden; box-shadow:0 14px 36px rgba(15,23,42,.10);">
<tr>
<td style="background:linear-gradient(135deg,#003e7a 0%,#0b5ed7 100%); padding:26px 30px; border-bottom:5px solid #ffcc00;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
<tr>
<td style="vertical-align:middle;">
<table role="presentation" cellpadding="0" cellspacing="0">
<tr>
<td style="padding-right:14px; vertical-align:middle;"><img src="' . $logoUrl . '" alt="Logo APS CORMUPA" style="display:block; width:74px; max-width:74px; height:auto; background:#ffffff; border-radius:14px; padding:8px;"></td>
<td style="vertical-align:middle;">
<div style="font-size:22px; font-weight:800; color:#ffffff; line-height:1.2;">Información de Acreditación APS</div>
<div style="font-size:13px; color:#dbeafe; margin-top:4px;">Corporación Municipal de Punta Arenas · Área Salud</div>
<div style="font-size:12px; color:#bfdbfe; margin-top:6px;">Sistema de pautas, asignaciones, cursos e inducciones</div>
</td>
</tr>
</table>
</td>
<td align="right" style="vertical-align:top;">
<span style="display:inline-block; background:rgba(255,255,255,.14); color:#ffffff; border:1px solid rgba(255,255,255,.24); padding:8px 12px; border-radius:999px; font-size:12px; font-weight:700;">Calidad y Acreditación</span>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:32px 34px 18px 34px;">
<div style="background:linear-gradient(135deg,#eff6ff 0%,#ffffff 100%); border:1px solid #dbeafe; border-radius:18px; padding:18px 20px 16px 20px;">
<div style="font-size:21px; font-weight:800; color:#0f172a; line-height:1.3; margin:0 0 6px 0;">' . $tituloSeguro . '</div>
<div style="font-size:13px; color:#475569;">Notificación automática del sistema institucional CORMUPA.</div>
</div>
<div style="padding:24px 2px 12px 2px; font-size:15px; color:#334155; line-height:1.7;">
' . $contenidoHtml . '
</div>
' . $boton . '
<div style="margin-top:24px; background:#f8fafc; border:1px solid #dbe4ef; border-left:5px solid #ffcc00; border-radius:16px; padding:16px 18px;">
<div style="font-size:14px; font-weight:800; color:#003e7a; margin-bottom:6px;">Importante</div>
<div style="font-size:13px; color:#475569; line-height:1.65;">
Este mensaje fue generado automáticamente por la plataforma de acreditación de CORMUPA.<br>
<strong>No conteste este correo.</strong> Si necesita apoyo o más información, contacte al área responsable por los canales internos.
</div>
</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px; border-top:1px solid #e5e7eb;">
<tr>
<td style="font-size:12px; color:#64748b; line-height:1.7; padding-top:14px;">
<strong>Acceso directo a la plataforma:</strong> <a href="' . accsmtp_h(ACREDITACION_CORREO_PORTAL_URL) . '" style="color:#0b5ed7; text-decoration:none;">' . accsmtp_h(ACREDITACION_CORREO_PORTAL_URL) . '</a><br>
<strong>Fecha de envío:</strong> ' . $fechaSeguro . '<br>
<strong>Cuenta emisora:</strong> ' . $emisorSeguro . '
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="background:#0f172a; padding:18px 28px; text-align:center;">
<p style="margin:0; font-size:12px; color:#dbeafe; font-weight:700;">CORMUPA · APS Salud · Calidad y Acreditación</p>
<p style="margin:6px 0 0 0; font-size:11px; color:#93c5fd;">Mensaje institucional automático · Punta Arenas</p>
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

if (!function_exists('crearAltBodyAcreditacion')) {
    function crearAltBodyAcreditacion(string $titulo, string $html): string
    {
        $texto = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", $html));
        $texto = html_entity_decode($texto, ENT_QUOTES, 'UTF-8');
        $texto = preg_replace("/\n{3,}/", "\n\n", (string)$texto);

        return "Información de Acreditación APS\n\n" .
               $titulo . "\n\n" .
               trim((string)$texto) . "\n\n" .
               "Correo automático. No responda a este mensaje.\n" .
               "Corporación Municipal de Punta Arenas - Área Salud";
    }
}

if (!function_exists('enviarCorreoAcreditacionSMTP')) {
    function enviarCorreoAcreditacionSMTP(
        mysqli $connPrincipal,
        string $correoDestino,
        string $nombreDestino,
        string $asunto,
        string $cuerpoHtml,
        string $cuerpoTexto = '',
        bool $cuerpoYaEsPlantilla = true
    ): bool {
        $correoDestino = trim($correoDestino);
        $nombreDestino = trim($nombreDestino) !== '' ? trim($nombreDestino) : 'Usuario';

        if ($correoDestino === '' || !filter_var($correoDestino, FILTER_VALIDATE_EMAIL)) {
            error_log('[ACREDITACION SMTP] Correo destino inválido: ' . $correoDestino);
            return false;
        }

        if (!class_exists(PHPMailer::class)) {
            error_log('[ACREDITACION SMTP] No se encontró PHPMailer. Revisa vendor/autoload.php.');
            return false;
        }

        $smtp = obtenerSMTPAcreditacionDesdeEstablecimientos($connPrincipal);
        if (!$smtp) {
            return false;
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_ACREDITACION_HOST;
            $mail->Port       = SMTP_ACREDITACION_PORT;
            $mail->SMTPAuth   = true;
            $mail->Username   = $smtp['username'];
            $mail->Password   = $smtp['password'];

            if (SMTP_ACREDITACION_SECURE === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->CharSet  = 'UTF-8';
            $mail->Encoding = 'base64';

            $mail->setFrom($smtp['username'], $smtp['name']);
            $mail->addAddress($correoDestino, $nombreDestino);

            $mail->isHTML(true);
            $mail->Subject = $asunto;

            if ($cuerpoYaEsPlantilla) {
                $mail->Body = $cuerpoHtml;
            } else {
                $mail->Body = crearPlantillaHTMLAcreditacion($asunto, $cuerpoHtml, '', '', $smtp['username']);
            }

            $mail->AltBody = $cuerpoTexto !== ''
                ? $cuerpoTexto
                : crearAltBodyAcreditacion($asunto, $mail->Body);

            return $mail->send();

        } catch (Exception $e) {
            error_log('[ACREDITACION SMTP] Error PHPMailer: ' . $mail->ErrorInfo);
            return false;
        } catch (Throwable $e) {
            error_log('[ACREDITACION SMTP] Error inesperado: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('enviarNotificacionAcreditacionDirecta')) {
    function enviarNotificacionAcreditacionDirecta(
        mysqli $connPrincipal,
        string $correoDestino,
        string $nombreDestino,
        string $asunto,
        string $titulo,
        string $contenidoHtml,
        string $botonTexto = '',
        string $botonUrl = ''
    ): bool {
        $smtp = obtenerSMTPAcreditacionDesdeEstablecimientos($connPrincipal);
        $correoEmisor = $smtp['username'] ?? SMTP_ACREDITACION_EMAIL_ORIGEN;

        $html = crearPlantillaHTMLAcreditacion($titulo, $contenidoHtml, $botonTexto, $botonUrl, $correoEmisor);

        return enviarCorreoAcreditacionSMTP(
            $connPrincipal,
            $correoDestino,
            $nombreDestino,
            $asunto,
            $html,
            crearAltBodyAcreditacion($titulo, $html),
            true
        );
    }
}
?>
