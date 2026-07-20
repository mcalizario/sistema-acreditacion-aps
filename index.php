<?php




session_start();
require_once("DB/conexion.php");

 
if (isset($_SESSION['id_usuario'])) {
    if (isset($_SESSION['forzar_cambio_clave']) && (int)$_SESSION['forzar_cambio_clave'] === 1) {
        header("Location: cambiar_clave.php");
    } else {
        header("Location: AcreditacionDashboard.php");
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Acceso Corporativo | Intranet Salud APS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  
  <style>
    :root {
      --corp-blue: #003e7a; 
      --aps-yellow: #ffcc00;
      --bg-body: #f4f7fa;
    }

    body {
      font-family: 'Inter', sans-serif;
      background-color: var(--bg-body);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0;
      padding: 20px;
    }

    .login-card {
      background: white;
      width: 100%;
      max-width: 950px;
      border-radius: 20px;
      box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
      display: flex;
      overflow: hidden;
    }

    .brand-side {
      background-color: var(--corp-blue);
      width: 42%;
      padding: 50px;
      color: white;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      text-align: center;
      border-bottom: 8px solid var(--aps-yellow);
    }

    .logo-frame {
      background: white;
      padding: 15px;
      border-radius: 15px;
      margin-bottom: 25px;
      box-shadow: 0 10px 20px rgba(0,0,0,0.2);
    }

    .logo-frame img { 
      width: 100%; 
      max-width: 160px; 
      height: auto; 
    }

    .form-side {
      width: 58%;
      padding: 60px;
      background: white;
    }

    .form-header h2 { 
      color: var(--corp-blue); 
      font-weight: 700; 
    }

    .form-control {
      height: 48px;
      border: 2px solid #e9ecef;
      border-radius: 10px;
      transition: all 0.3s;
    }

    .form-control:focus {
      border-color: var(--corp-blue);
      box-shadow: 0 0 0 4px rgba(0, 62, 122, 0.1);
    }

    .btn-login {
      height: 50px;
      background-color: var(--corp-blue);
      border: none;
      border-radius: 10px;
      font-weight: 700;
      color: white;
      transition: 0.3s;
      width: 100%;
    }

    .btn-login:hover { 
      background-color: #002d58; 
      transform: translateY(-2px);
    }

    .footer-credits {
      margin-top: 50px;
      font-size: 0.72rem;
      color: #adb5bd;
      text-align: center;
    }

    .alert-modern {
      background-color: #fffafb;
      border: 1px solid #ffe3e6;
      border-left: 5px solid #dc3545;
      border-radius: 12px;
      animation: slideInUp 0.4s cubic-bezier(0.16, 1, 0.3, 1);
    }
    
    .alert-modern .btn-close {
      font-size: 0.75rem;
      padding: 1.25rem;
    }

    .alert-icon-container {
      background: #ffe3e6;
      width: 40px;
      height: 40px;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 50%;
    }

    .code-2fa-input {
      height: 58px;
      font-size: 1.45rem;
      letter-spacing: 8px;
      font-weight: 700;
      text-align: center;
      color: var(--corp-blue);
    }

    .security-box {
      background: #f8fbff;
      border: 1px solid #dbeafe;
      border-left: 5px solid var(--corp-blue);
      border-radius: 12px;
      padding: 14px;
    }

    @keyframes slideInUp {
      from { opacity: 0; transform: translateY(15px); }
      to { opacity: 1; transform: translateY(0); }
    }

    @media (max-width: 850px) {
      body {
        padding: 12px;
      }

      .brand-side { 
        display: none; 
      }

      .form-side { 
        width: 100%; 
        padding: 35px 25px; 
      }

      .login-card {
        border-radius: 16px;
      }
    }
  </style>
</head>

<body>

<div class="login-card">
  <div class="brand-side">
    <div class="logo-frame">
      <img src="img/LogoCorp.png" alt="APS Punta Arenas">
    </div>
    <h3 class="fw-bold mb-1">Intranet Salud</h3>
    <p class="small opacity-75">APS CORMUPA 2026</p>

    <div class="mt-4 small opacity-75">
      <i class="fas fa-shield-halved me-2"></i>
      Acceso protegido con verificación segura
    </div>
  </div>

  <div class="form-side">
    <div class="mb-5">
      <h2 class="mb-1">Bienvenido</h2>
      <p class="text-muted small">Por favor, ingresa tus datos institucionales.</p>
    </div>

    <div id="caja_errores"></div>

    <?php if (isset($_GET['sesion_expirada'])): ?>
      <div class="alert alert-modern alert-dismissible fade show mt-4 shadow-sm" role="alert">
        <div class="d-flex align-items-center">
          <div class="alert-icon-container me-3">
            <i class="fas fa-clock text-danger fs-4"></i>
          </div>
          <div class="text-start">
            <strong class="d-block text-danger mb-1" style="font-size: 0.9rem;">Sesión expirada</strong>
            <span class="text-secondary" style="font-size: 0.8rem;">
              Su sesión fue cerrada por inactividad. Ingrese nuevamente.
            </span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
      </div>
    <?php endif; ?>

    <?php if (isset($_GET['seguridad'])): ?>
      <div class="alert alert-modern alert-dismissible fade show mt-4 shadow-sm" role="alert">
        <div class="d-flex align-items-center">
          <div class="alert-icon-container me-3">
            <i class="fas fa-shield-halved text-danger fs-4"></i>
          </div>
          <div class="text-start">
            <strong class="d-block text-danger mb-1" style="font-size: 0.9rem;">Sesión cerrada por seguridad</strong>
            <span class="text-secondary" style="font-size: 0.8rem;">
              Se detectó un cambio de IP o una condición de seguridad. Ingrese nuevamente.
            </span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
      </div>
    <?php endif; ?>

    <form id="login-form" autocomplete="off">
      <div class="mb-3">
        <label class="form-label fw-bold small text-secondary">RUN SIN PUNTOS NI GUION</label>
        <input type="text" 
               name="usuario" 
               class="form-control" 
               placeholder="Ej: 12345678K" 
               maxlength="9" 
               oninput="this.value = this.value.replace(/[^0-9kK]/g, '')" 
               required>
      </div>

      <div class="mb-4">
        <label class="form-label fw-bold small text-secondary">CONTRASEÑA</label>
        <input type="password" 
               name="clave_actual" 
               class="form-control" 
               placeholder="••••••••" 
               required>
      </div>

      <div class="text-center mb-4">
        <button type="button" 
                class="btn btn-link btn-sm text-decoration-none text-muted" 
                data-bs-toggle="modal" 
                data-bs-target="#modalRecuperarClave">
          ¿Olvidaste tu contraseña?
        </button>
      </div>

      <button type="submit" class="btn-login">
        Ingresar al Sistema <i class="fas fa-sign-in-alt ms-2"></i>
      </button>
    </form>

    <?php if (isset($_GET['error'])): ?>
      <div class="alert alert-modern alert-dismissible fade show mt-4 shadow-sm" role="alert">
        <div class="d-flex align-items-center">
          <div class="alert-icon-container me-3">
            <i class="fas fa-shield-halved text-danger fs-4"></i>
          </div>
          <div class="text-start">
            <strong class="d-block text-danger mb-1" style="font-size: 0.9rem;">Acceso Denegado</strong>
            <span class="text-secondary" style="font-size: 0.8rem;">
              Usuario o contraseña incorrectos. Por favor, verifica tus datos institucionales.
            </span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
      </div>
    <?php endif; ?>

    <div class="footer-credits">
      © 2026 Corporación Municipal de Punta Arenas<br>
      TIC Michael Calizario Dinamarca
    </div>
  </div>
</div>


 
<div class="modal fade" id="modalRecuperarClave" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow">
      <div class="modal-header" style="background:#003e7a; color:white;">
        <h5 class="modal-title fw-bold">
          <i class="fas fa-key me-2"></i> Recuperar contraseña
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <form id="form-recuperar-clave">
        <div class="modal-body">
          <p class="text-muted small">
            Ingresa tu RUN institucional. Si tu cuenta tiene correo registrado,
            enviaremos un enlace para restablecer tu contraseña.
          </p>

          <div id="respuesta_recuperar"></div>

          <label class="form-label fw-bold small text-secondary">RUN</label>
          <input type="text"
                 name="usuario"
                 class="form-control"
                 placeholder="Ej: 12345678K"
                 maxlength="9"
                 oninput="this.value = this.value.replace(/[^0-9kK]/g, '')"
                 required>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn text-white" style="background:#003e7a;">
            Enviar enlace
          </button>
        </div>
      </form>
    </div>
  </div>
</div>


 
<div class="modal fade" 
     id="modal2FA" 
     tabindex="-1" 
     aria-hidden="true" 
     data-bs-backdrop="static" 
     data-bs-keyboard="false">

  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow">

      <div class="modal-header" style="background:#003e7a; color:white;">
        <h5 class="modal-title fw-bold">
          <i class="fas fa-shield-halved me-2"></i> Verificación en 2 pasos
        </h5>
      </div>

      <form id="form-2fa" autocomplete="off">
        <div class="modal-body">

<div class="alert alert-warning small">
    <i class="fas fa-envelope-circle-check me-2"></i>
    Se envió un código de seguridad al correo:
    <strong id="correo_destino_2fa">correo registrado</strong>.
    Ingrésalo para continuar.
</div>
          <div id="respuesta_2fa"></div>

          <label class="form-label fw-bold small text-secondary">
            CÓDIGO DE VERIFICACIÓN
          </label>

          <input type="text"
                 name="codigo"
                 class="form-control text-center fw-bold"
                 maxlength="6"
                 placeholder="000000"
                 inputmode="numeric"
                 autocomplete="one-time-code"
                 style="font-size:1.5rem; letter-spacing:8px;"
                 oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                 required>

          <div class="text-muted small mt-3">
            <i class="fas fa-clock me-1"></i>
            El código vence en 10 minutos.
          </div>

        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light" onclick="location.reload();">
            Cancelar
          </button>

          <button type="submit" class="btn text-white" style="background:#003e7a;">
            Verificar ingreso
          </button>
        </div>
      </form>

    </div>
  </div>
</div>


<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/index.js?v=2fa_vigente_2026"></script>
</body>
</html>