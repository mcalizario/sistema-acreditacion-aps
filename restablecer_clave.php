<?php
session_start();
require_once("DB/conexion.php");

$token = $_GET['token'] ?? '';
$tokenValido = false;
$resetId = null;

if ($token !== '') {
    $tokenHash = hash('sha256', $token);

    $stmt = $conn->prepare("
        SELECT pr.id, pr.usuario_id
        FROM password_resets pr
        WHERE pr.token_hash = ?
          AND pr.usado = 0
          AND pr.expira_at >= NOW()
        LIMIT 1
    ");
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $res = $stmt->get_result();
    $reset = $res->fetch_assoc();

    if ($reset) {
        $tokenValido = true;
        $resetId = $reset['id'];
        $_SESSION['reset_id'] = $reset['id'];
        $_SESSION['reset_usuario_id'] = $reset['usuario_id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nueva = $_POST['nueva_clave'] ?? '';
    $repetir = $_POST['repetir_clave'] ?? '';

    if (!isset($_SESSION['reset_id'], $_SESSION['reset_usuario_id'])) {
        $error = "Solicitud inválida o expirada.";
    } elseif (strlen($nueva) < 8) {
        $error = "La contraseña debe tener al menos 8 caracteres.";
    } elseif ($nueva !== $repetir) {
        $error = "Las contraseñas no coinciden.";
    } else {
        $hash = password_hash($nueva, PASSWORD_DEFAULT);
        $usuarioId = $_SESSION['reset_usuario_id'];
        $resetId = $_SESSION['reset_id'];

        $stmtUpdate = $conn->prepare("
            UPDATE usuarios
            SET clave_actual = ?,
                cambiar_clave = 0,
                debe_cambiar_clave = 0,
                forzar_cambio_clave = 0,
                fecha_cambio_clave = NOW(),
                clave_actualizada_en = NOW(),
                proximo_cambio_clave = DATE_ADD(CURDATE(), INTERVAL 180 DAY),
                intentos_fallidos = 0,
                bloqueado_hasta = NULL
            WHERE id = ?
        ");
        $stmtUpdate->bind_param("si", $hash, $usuarioId);
        $stmtUpdate->execute();

        $stmtUsed = $conn->prepare("
            UPDATE password_resets
            SET usado = 1
            WHERE id = ?
        ");
        $stmtUsed->bind_param("i", $resetId);
        $stmtUsed->execute();

        unset($_SESSION['reset_id'], $_SESSION['reset_usuario_id']);

        header("Location: index.php?clave_restaurada=1");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Restablecer contraseña | Intranet Salud APS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height:100vh;">

<div class="card shadow border-0 rounded-4" style="max-width:420px;width:100%;">
  <div class="card-body p-4">
    <h4 class="fw-bold mb-3" style="color:#003e7a;">Restablecer contraseña</h4>

    <?php if (!$tokenValido && !isset($_SESSION['reset_id'])): ?>
      <div class="alert alert-danger">
        El enlace no es válido o ya expiró.
      </div>
      <a href="index.php" class="btn btn-primary w-100">Volver al inicio</a>
    <?php else: ?>

      <?php if (isset($error)): ?>
        <div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST">
        <div class="mb-3">
          <label class="form-label">Nueva contraseña</label>
          <input type="password" name="nueva_clave" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Repetir contraseña</label>
          <input type="password" name="repetir_clave" class="form-control" required>
        </div>

        <button type="submit" class="btn text-white w-100" style="background:#003e7a;">
          Guardar nueva contraseña
        </button>
      </form>

    <?php endif; ?>
  </div>
</div>

</body>
</html>
