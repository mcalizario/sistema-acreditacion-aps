




$(document).ready(function () {

    
    
    
    $('#login-form').on('submit', function (e) {
        e.preventDefault();

        const $form = $(this);
        const usuario = $form.find('input[name="usuario"]').val().trim();
        const clave = $form.find('input[name="clave_actual"]').val();

        if (usuario === '' || clave === '') {
            showMessage('Debe completar todos los campos requeridos.', 'warning');
            return;
        }

        const $btn = $form.find('button[type="submit"]');
        const originalText = $btn.html();

        $btn.html('<i class="fas fa-spinner fa-spin me-2"></i> Verificando...')
            .prop('disabled', true);

        $.ajax({
            type: 'POST',
            url: 'login.php',
            data: {
                usuario: usuario,
                clave: clave
            },
            dataType: 'json',

            success: function (response) {

                



                if (response.success === true && response.requiere_2fa === true) {
                    showMessage(response.message || 'Código enviado al correo registrado.', 'warning');

                    const modalElement = document.getElementById('modal2FA');

                    if (!modalElement) {
                        showMessage('Error: no existe el modal de verificación 2FA en index.php.', 'danger');
                        return;
                    }

                    $('#respuesta_2fa').empty();

                    if ($('#form-2fa').length) {
                        $('#form-2fa')[0].reset();
                    }

                    $('#correo_destino_2fa').text(response.correo_mask || 'correo registrado');

                    const modal2FA = bootstrap.Modal.getOrCreateInstance(modalElement);
                    modal2FA.show();

                    setTimeout(function () {
                        $('#form-2fa input[name="codigo"]').focus();
                    }, 500);

                    return;
                }

                






                if (response.success === true) {
                    showMessage(response.message || 'Ingreso correcto. Redirigiendo...', 'success');

                    setTimeout(function () {
                        redirigirSegunCambioClave(response);
                    }, 450);

                    return;
                }

                



                showMessage(response.message || 'Usuario o contraseña incorrectos. Verifica tus datos.', 'danger');
            },

            error: function (xhr) {
                console.error(xhr.responseText);
                showMessage('Error de conexión con el servidor. Revise login.php.', 'danger');
            },

            complete: function () {
                $btn.html(originalText).prop('disabled', false);
            }
        });
    });


    
    
    
    $('#form-2fa').on('submit', function (e) {
        e.preventDefault();

        const $form = $(this);
        const codigo = $form.find('input[name="codigo"]').val().trim();

        if (codigo === '') {
            show2FAMessage('Debe ingresar el código de verificación.', 'warning');
            return;
        }

        if (!/^[0-9]{6}$/.test(codigo)) {
            show2FAMessage('El código debe tener 6 dígitos numéricos.', 'warning');
            return;
        }

        const $btn = $form.find('button[type="submit"]');
        const originalText = $btn.html();

        $btn.html('<i class="fas fa-spinner fa-spin me-2"></i> Validando...')
            .prop('disabled', true);

        $.ajax({
            type: 'POST',
            url: 'verificar_2fa.php',
            data: {
                codigo: codigo
            },
            dataType: 'json',

            success: function (response) {
                if (response.success === true) {
                    show2FAMessage('Verificación correcta. Redirigiendo...', 'success');

                    setTimeout(function () {
                        redirigirSegunCambioClave(response);
                    }, 650);

                    return;
                }

                show2FAMessage(response.message || 'Código incorrecto.', 'danger');
            },

            error: function (xhr) {
                console.error(xhr.responseText);
                show2FAMessage('Error de conexión con el servidor. Revise verificar_2fa.php.', 'danger');
            },

            complete: function () {
                $btn.html(originalText).prop('disabled', false);
            }
        });
    });


    
    
    
    $(document).on('input', '#form-2fa input[name="codigo"]', function () {
        this.value = this.value.replace(/[^0-9]/g, '').substring(0, 6);
    });


    
    
    
function redirigirSegunCambioClave(response) {
    const cambiarClave = parseInt(response.cambiar_clave || 0, 10);

    if (cambiarClave === 1) {
        window.location.href = 'cambiar_clave.php';
    } else {
        window.location.href = 'AcreditacionDashboard.php';
    }
}


    
    
    
    function showMessage(msg, type) {
        $('#caja_errores').empty();

        let icon = 'fa-triangle-exclamation text-warning';
        let bgIcon = '#fff3cd';
        let borderLeft = '#ffc107';
        let title = 'Atención';
        let titleColor = '#856404';

        if (type === 'danger') {
            icon = 'fa-shield-halved text-danger';
            bgIcon = '#ffe3e6';
            borderLeft = '#dc3545';
            title = 'Acceso Denegado';
            titleColor = '#dc3545';
        }

        if (type === 'success') {
            icon = 'fa-circle-check text-success';
            bgIcon = '#d1e7dd';
            borderLeft = '#198754';
            title = 'Correcto';
            titleColor = '#198754';
        }

        const alerta = `
            <div class="alert alert-modern alert-dismissible fade show shadow-sm mb-4" role="alert" style="border-left-color: ${borderLeft};">
                <div class="d-flex align-items-center">
                    <div class="alert-icon-container me-3" style="background-color: ${bgIcon};">
                        <i class="fas ${icon} fs-4"></i>
                    </div>
                    <div class="text-start">
                        <strong class="d-block mb-1" style="color: ${titleColor}; font-size: 0.9rem;">${title}</strong>
                        <span class="text-secondary" style="font-size: 0.8rem;">${msg}</span>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>`;

        $('#caja_errores').html(alerta);
    }


    
    
    
    function show2FAMessage(msg, type) {
        $('#respuesta_2fa').empty();

        let clase = 'alert-warning';
        let icon = 'fa-triangle-exclamation';

        if (type === 'danger') {
            clase = 'alert-danger';
            icon = 'fa-shield-halved';
        }

        if (type === 'success') {
            clase = 'alert-success';
            icon = 'fa-circle-check';
        }

        const alerta = `
            <div class="alert ${clase} py-2 small d-flex align-items-center">
                <i class="fas ${icon} me-2"></i>
                <span>${msg}</span>
            </div>`;

        $('#respuesta_2fa').html(alerta);
    }

});