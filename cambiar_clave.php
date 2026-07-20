<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

require_once 'seguridad_sesion.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cambiar Clave | Corporación Municipal de Punta Arenas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css" rel="stylesheet">

    <style>
        :root {
            --aps-primary: #2563eb;
            --aps-dark: #0f172a;
            --aps-secondary: #64748b;
            --bg: #f8fafc;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%);
            font-family: 'Plus Jakarta Sans', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            color: #334155;
        }

        .card-pass {
            width: 100%;
            max-width: 520px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .card-head {
            padding: 1.5rem 1.75rem 1rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .brand-badge {
            width: 62px;
            height: 62px;
            border-radius: 18px;
            background: #eff6ff;
            color: var(--aps-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 1rem;
        }

        .card-head h3 {
            margin: 0 0 .35rem 0;
            font-weight: 800;
            color: var(--aps-dark);
        }

        .card-head p {
            margin: 0;
            color: var(--aps-secondary);
            font-size: .95rem;
            line-height: 1.5;
        }

        .card-body-custom {
            padding: 1.5rem 1.75rem 1.75rem;
        }

        .alert-soft {
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #fed7aa;
            border-radius: 14px;
            padding: .9rem 1rem;
            font-size: .9rem;
            margin-bottom: 1.2rem;
        }

        .form-label {
            font-weight: 700;
            color: var(--aps-dark);
            font-size: .85rem;
            margin-bottom: .45rem;
        }

        .form-control {
            border-radius: 12px;
            padding: .85rem .95rem;
            border: 1px solid #dbe2ea;
            font-size: .95rem;
        }

        .form-control:focus {
            border-color: var(--aps-primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
        }

        .input-wrap {
            position: relative;
        }

        .toggle-pass {
            position: absolute;
            right: .8rem;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #64748b;
            font-size: 1rem;
            cursor: pointer;
        }

        .rules-box {
            margin-top: 1rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: .9rem 1rem;
            font-size: .88rem;
            color: #475569;
        }

        .rule {
            display: flex;
            gap: .55rem;
            align-items: center;
            margin-bottom: .45rem;
        }

        .rule:last-child {
            margin-bottom: 0;
        }

        .rule i {
            font-size: .9rem;
        }

        .ok {
            color: #16a34a;
        }

        .bad {
            color: #dc2626;
        }

        .btn-main {
            width: 100%;
            border: none;
            border-radius: 14px;
            background: var(--aps-primary);
            color: white;
            font-weight: 800;
            padding: .95rem 1rem;
            margin-top: 1.2rem;
            font-size: .95rem;
        }

        .btn-main:hover {
            background: #1d4ed8;
        }

        .footer-note {
            margin-top: 1rem;
            text-align: center;
            color: #64748b;
            font-size: .82rem;
        }
    </style>
</head>
<body>

<div class="card-pass">
    <div class="card-head">
        <div class="brand-badge">
            <i class="bi bi-shield-lock"></i>
        </div>
        <h3>Actualizar contraseña</h3>
        <p>Por seguridad, debes cambiar tu clave para continuar usando el sistema de la Corporación Municipal de Punta Arenas.</p>
    </div>

    <div class="card-body-custom">
        <div class="alert-soft">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            Tu contraseña puede estar vencida o fue marcada para cambio obligatorio.
        </div>

        <form id="formCambiarClave">
            <div class="mb-3">
                <label class="form-label">Clave actual</label>
                <div class="input-wrap">
                    <input type="password" class="form-control" id="clave_actual" name="clave_actual" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('clave_actual', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Nueva clave</label>
                <div class="input-wrap">
                    <input type="password" class="form-control" id="nueva_clave" name="nueva_clave" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('nueva_clave', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-2">
                <label class="form-label">Confirmar nueva clave</label>
                <div class="input-wrap">
                    <input type="password" class="form-control" id="confirmar_clave" name="confirmar_clave" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('confirmar_clave', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="rules-box">
                <div class="rule" id="r1"><i class="bi bi-circle-fill bad"></i><span>Mínimo 8 caracteres</span></div>
                <div class="rule" id="r2"><i class="bi bi-circle-fill bad"></i><span>Al menos una letra mayúscula</span></div>
                <div class="rule" id="r3"><i class="bi bi-circle-fill bad"></i><span>Al menos un número</span></div>
                <div class="rule" id="r4"><i class="bi bi-circle-fill bad"></i><span>La confirmación debe coincidir</span></div>
            </div>

            <button type="submit" class="btn-main">
                <i class="bi bi-check2-circle me-2"></i>Guardar nueva contraseña
            </button>
        </form>

        <div class="footer-note">
            Después de cambiar la contraseña podrás seguir usando el sistema normalmente.
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
<script>
    function togglePassword(id, btn) {
        const input = document.getElementById(id);
        const icon = btn.querySelector('i');

        if (input.type === 'password') {
            input.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            input.type = 'password';
            icon.className = 'bi bi-eye';
        }
    }

    function setRuleState(elementId, valid) {
        const row = document.getElementById(elementId);
        const icon = row.querySelector('i');

        if (valid) {
            icon.className = 'bi bi-check-circle-fill ok';
        } else {
            icon.className = 'bi bi-circle-fill bad';
        }
    }

    function validarClaveUI() {
        const nueva = document.getElementById('nueva_clave').value;
        const confirmar = document.getElementById('confirmar_clave').value;

        const min8 = nueva.length >= 8;
        const upper = /[A-ZÁÉÍÓÚÑ]/.test(nueva);
        const number = /\d/.test(nueva);
        const same = nueva !== '' && nueva === confirmar;

        setRuleState('r1', min8);
        setRuleState('r2', upper);
        setRuleState('r3', number);
        setRuleState('r4', same);

        return min8 && upper && number && same;
    }

    document.getElementById('nueva_clave').addEventListener('input', validarClaveUI);
    document.getElementById('confirmar_clave').addEventListener('input', validarClaveUI);

    document.getElementById('formCambiarClave').addEventListener('submit', function(e) {
        e.preventDefault();

        if (!validarClaveUI()) {
            Swal.fire('Validación', 'Revisa los requisitos de la nueva contraseña.', 'warning');
            return;
        }

        const formData = new FormData(this);

        fetch('cambiar_clave_api.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Contraseña actualizada',
                    text: res.message || 'La contraseña fue actualizada correctamente.',
                    confirmButtonText: 'Continuar'
                }).then(() => {
                    window.location = 'AcreditacionDashboard.php';
                });
            } else {
                Swal.fire('Error', res.message || 'No se pudo cambiar la contraseña.', 'error');
            }
        })
        .catch(() => {
            Swal.fire('Error', 'Ocurrió un problema al procesar la solicitud.', 'error');
        });
    });
</script>

</body>
</html>
