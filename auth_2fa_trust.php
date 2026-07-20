<?php











if (file_exists(__DIR__ . '/seguridad_parametros_helper.php')) {
    require_once __DIR__ . '/seguridad_parametros_helper.php';
}

if (!defined('COOKIE_2FA_TRUST')) {
    define('COOKIE_2FA_TRUST', 'cormupa_2fa_trust');
}

function rutaCookie2FA(): string
{
    return '/';
}

function obtenerMinutosConfianza2FA(mysqli $conn): int
{
    $minutos = 120;  

    if (function_exists('obtenerParametroSeguridadInt')) {
        $minutos = obtenerParametroSeguridadInt($conn, 'minutos_confianza_2fa', 120);
    }

    $minutos = (int)$minutos;

     
    if ($minutos < 15) {
        $minutos = 15;
    }

    if ($minutos > 1440) {
        $minutos = 1440;
    }

    return $minutos;
}

function crearConfianza2FA(mysqli $conn, int $usuario_id): void
{
    if ($usuario_id <= 0) {
        return;
    }

    try {
        $token = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        error_log('[2FA TRUST] No fue posible generar token: ' . $e->getMessage());
        return;
    }

    $minutos = obtenerMinutosConfianza2FA($conn);
    $segundos = $minutos * 60;

    $token_hash = hash('sha256', $token);
    $expira_en = date('Y-m-d H:i:s', time() + $segundos);

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $user_agent_hash = hash('sha256', $user_agent);

     
    $revocar = $conn->prepare("
        UPDATE login_2fa_trust
        SET revocado = 1
        WHERE usuario_id = ?
          AND user_agent_hash = ?
          AND revocado = 0
    ");

    if ($revocar) {
        $revocar->bind_param('is', $usuario_id, $user_agent_hash);
        $revocar->execute();
        $revocar->close();
    }

    $stmt = $conn->prepare("
        INSERT INTO login_2fa_trust
            (usuario_id, token_hash, expira_en, ip, user_agent_hash)
        VALUES
            (?, ?, ?, ?, ?)
    ");

    if (!$stmt) {
        error_log('[2FA TRUST] Error prepare INSERT: ' . $conn->error);
        return;
    }

    $stmt->bind_param(
        'issss',
        $usuario_id,
        $token_hash,
        $expira_en,
        $ip,
        $user_agent_hash
    );

    if (!$stmt->execute()) {
        error_log('[2FA TRUST] Error insertando token: ' . $stmt->error);
        $stmt->close();
        return;
    }

    $stmt->close();

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    setcookie(COOKIE_2FA_TRUST, $token, [
        'expires'  => time() + $segundos,
        'path'     => rutaCookie2FA(),
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function existeConfianza2FAValida(mysqli $conn, int $usuario_id): bool
{
    if ($usuario_id <= 0) {
        return false;
    }

    if (empty($_COOKIE[COOKIE_2FA_TRUST])) {
        return false;
    }

    $token = (string)$_COOKIE[COOKIE_2FA_TRUST];

    if ($token === '' || strlen($token) < 40) {
        return false;
    }

    $token_hash = hash('sha256', $token);
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $user_agent_hash = hash('sha256', $user_agent);

    $stmt = $conn->prepare("
        SELECT id
        FROM login_2fa_trust
        WHERE usuario_id = ?
          AND token_hash = ?
          AND user_agent_hash = ?
          AND expira_en > NOW()
          AND revocado = 0
        ORDER BY id DESC
        LIMIT 1
    ");

    if (!$stmt) {
        error_log('[2FA TRUST] Error prepare SELECT: ' . $conn->error);
        return false;
    }

    $stmt->bind_param('iss', $usuario_id, $token_hash, $user_agent_hash);
    $stmt->execute();

    $res = $stmt->get_result();
    $row = $res->fetch_assoc();

    $stmt->close();

    if (!$row) {
        return false;
    }

    $id = (int)$row['id'];

    $upd = $conn->prepare("
        UPDATE login_2fa_trust
        SET ultimo_uso = NOW()
        WHERE id = ?
    ");

    if ($upd) {
        $upd->bind_param('i', $id);
        $upd->execute();
        $upd->close();
    }

    return true;
}

function eliminarCookieConfianza2FA(): void
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    setcookie(COOKIE_2FA_TRUST, '', [
        'expires'  => time() - 3600,
        'path'     => rutaCookie2FA(),
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}
?>