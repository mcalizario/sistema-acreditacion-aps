<?php
 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pagina_actual = basename($_SERVER['PHP_SELF']);
$tiempo_maximo_inactividad = 900;  

if (isset($_SESSION['ultima_actividad'])) {
    if ((time() - $_SESSION['ultima_actividad']) > $tiempo_maximo_inactividad) {
        session_unset();
        session_destroy();
        header('Location: index.php?sesion_expirada=1');
        exit();
    }
}
$_SESSION['ultima_actividad'] = time();

if (isset($_SESSION['ip_usuario'])) {
    $ip_actual = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($_SESSION['ip_usuario'] !== $ip_actual) {
        session_unset();
        session_destroy();
        header('Location: index.php?seguridad=1');
        exit();
    }
}

if (
    isset($_SESSION['forzar_cambio_clave']) &&
    $_SESSION['forzar_cambio_clave'] == 1 &&
    $pagina_actual !== 'cambiar_clave.php' &&
    $pagina_actual !== 'cambiar_clave_api.php' &&
    $pagina_actual !== 'logout.php'
) {
    header('Location: cambiar_clave.php');
    exit();
}