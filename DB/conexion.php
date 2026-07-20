<?php







$dbHost = getenv('CORMUPA_DB_HOST') ?: '127.0.0.1';
$dbPort = (int)(getenv('CORMUPA_DB_PORT') ?: 3306);
$dbUser = getenv('CORMUPA_DB_USER') ?: 'root';
$dbPassword = getenv('CORMUPA_DB_PASSWORD');
$dbPassword = $dbPassword === false ? '' : $dbPassword;

$dbname_principal = getenv('CORMUPA_DB_PRINCIPAL') ?: 'cormupa_db';
$dbname_acreditacion = getenv('CORMUPA_DB_ACREDITACION') ?: 'cormupa_acreditacion_db';

date_default_timezone_set('America/Punta_Arenas');




function crearConexionAcreditacion(
    string $host,
    string $usuario,
    string $clave,
    string $baseDatos,
    int $puerto
): mysqli {
    $conexion = @new mysqli($host, $usuario, $clave, $baseDatos, $puerto);

    if ($conexion->connect_errno) {
        error_log('[BD] Error de conexión a ' . $baseDatos . ': ' . $conexion->connect_error);
        throw new RuntimeException('No fue posible conectar con la base de datos requerida.');
    }

    $conexion->set_charset('utf8mb4');
    $conexion->query("SET time_zone = '-03:00'");

    return $conexion;
}

try {
     
    $conn = crearConexionAcreditacion(
        $dbHost,
        $dbUser,
        $dbPassword,
        $dbname_principal,
        $dbPort
    );

     
    $conn_acreditacion = crearConexionAcreditacion(
        $dbHost,
        $dbUser,
        $dbPassword,
        $dbname_acreditacion,
        $dbPort
    );
} catch (Throwable $e) {
    http_response_code(500);
    die('Error de configuración: revise las conexiones indicadas en DB/conexion.php.');
}

