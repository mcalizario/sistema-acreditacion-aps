<?php













ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/DB/conexion.php';

$helper1 = __DIR__ . '/mail/enviar_notificacion_acreditacion.php';
$helper2 = __DIR__ . '/enviar_notificacion_acreditacion.php';

if (file_exists($helper1)) {
    require_once $helper1;
} elseif (file_exists($helper2)) {
    require_once $helper2;
} else {
    echo "ERROR: No se encontró enviar_notificacion_acreditacion.php\n";
    exit(1);
}

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli) {
    echo "ERROR: No existe conexión \$conn_acreditacion\n";
    exit(1);
}

if (!$dbPrincipal instanceof mysqli) {
    echo "ERROR: No existe conexión principal \$conn\n";
    exit(1);
}

function accsmtp_tabla_existe(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
        return false;
    }

    $res = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($tabla) . "'");
    return $res && $res->num_rows > 0;
}

function accsmtp_columna_existe(mysqli $db, string $tabla, string $columna): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !preg_match('/^[a-zA-Z0-9_]+$/', $columna)) {
        return false;
    }

    $res = $db->query("SHOW COLUMNS FROM `{$tabla}` LIKE '" . $db->real_escape_string($columna) . "'");
    return $res && $res->num_rows > 0;
}

if (!accsmtp_tabla_existe($dbAcreditacion, 'acreditacion_correos_cola')) {
    $sql = "CREATE TABLE IF NOT EXISTS acreditacion_correos_cola (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tipo VARCHAR(80) NOT NULL DEFAULT 'general',
        destinatario_email VARCHAR(180) NOT NULL,
        destinatario_nombre VARCHAR(220) NULL,
        asunto VARCHAR(255) NOT NULL,
        cuerpo_html MEDIUMTEXT NOT NULL,
        cuerpo_texto MEDIUMTEXT NULL,
        usuario_id INT NULL,
        instrumento_id INT NULL,
        asignacion_id INT NULL,
        estado ENUM('pendiente','enviado','error','cancelado') NOT NULL DEFAULT 'pendiente',
        intentos INT NOT NULL DEFAULT 0,
        ultimo_error TEXT NULL,
        enviado_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_estado (estado),
        INDEX idx_tipo (tipo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$dbAcreditacion->query($sql)) {
        echo "ERROR creando acreditacion_correos_cola: " . $dbAcreditacion->error . "\n";
        exit(1);
    }
}

$limite = isset($argv[1]) && is_numeric($argv[1]) ? max(1, min(500, (int)$argv[1])) : 100;

$sql = "SELECT *
        FROM acreditacion_correos_cola
        WHERE estado = 'pendiente'
          AND intentos < 5
        ORDER BY id ASC
        LIMIT {$limite}";

$res = $dbAcreditacion->query($sql);

$procesados = 0;
$enviados = 0;
$errores = 0;

if ($res) {
    while ($m = $res->fetch_assoc()) {
        $procesados++;

        $id      = (int)($m['id'] ?? 0);
        $to      = trim((string)($m['destinatario_email'] ?? ''));
        $nombre  = trim((string)($m['destinatario_nombre'] ?? ''));
        $asunto  = trim((string)($m['asunto'] ?? 'Notificación de Acreditación APS'));
        $html    = (string)($m['cuerpo_html'] ?? '');
        $texto   = (string)($m['cuerpo_texto'] ?? '');

        if ($html === '') {
            $html = '<p>Se ha generado una notificación del Sistema de Acreditación APS.</p>';
        }

        




        $esPlantillaCompleta = stripos($html, '<html') !== false || stripos($html, '<body') !== false || stripos($html, '<table') !== false;

        if (!$esPlantillaCompleta) {
            $smtp = obtenerSMTPAcreditacionDesdeEstablecimientos($dbPrincipal);
            $correoEmisor = $smtp['username'] ?? '';
            $html = crearPlantillaHTMLAcreditacion($asunto, $html, 'Ingresar a plataforma', 'AcreditacionMisPautasLMS.php', $correoEmisor);
            $texto = $texto !== '' ? $texto : crearAltBodyAcreditacion($asunto, $html);
        }

        $ok = enviarCorreoAcreditacionSMTP(
            $dbPrincipal,
            $to,
            $nombre,
            $asunto,
            $html,
            $texto,
            true
        );

        if ($ok) {
            $stmt = $dbAcreditacion->prepare("UPDATE acreditacion_correos_cola
                SET estado = 'enviado',
                    enviado_at = NOW(),
                    intentos = intentos + 1,
                    ultimo_error = NULL
                WHERE id = ?");
            $enviados++;
        } else {
            $stmt = $dbAcreditacion->prepare("UPDATE acreditacion_correos_cola
                SET estado = CASE WHEN intentos + 1 >= 5 THEN 'error' ELSE 'pendiente' END,
                    intentos = intentos + 1,
                    ultimo_error = 'No fue posible enviar usando PHPMailer/SMTP de establecimientos'
                WHERE id = ?");
            $errores++;
        }

        if ($stmt) {
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }
    }
}

echo "Cola Acreditación SMTP procesada\n";
echo "Procesados: {$procesados}\n";
echo "Enviados: {$enviados}\n";
echo "Errores: {$errores}\n";
?>
