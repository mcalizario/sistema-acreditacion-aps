<?php









require_once __DIR__ . '/config_crypto.php';

function obtenerKeyCrypto(): string
{
    if (!defined('APP_CRYPTO_KEY_HEX')) {
        throw new Exception('No existe APP_CRYPTO_KEY_HEX en config_crypto.php.');
    }

    $keyHex = APP_CRYPTO_KEY_HEX;

    if (strlen($keyHex) !== 64 || !ctype_xdigit($keyHex)) {
        throw new Exception('La llave de encriptación debe tener 64 caracteres hexadecimales.');
    }

    $key = hex2bin($keyHex);

    if ($key === false) {
        throw new Exception('No se pudo convertir la llave de encriptación.');
    }

    return $key;
}

function encriptarDato(string $textoPlano): string
{
    if ($textoPlano === '') {
        return '';
    }

    $key = obtenerKeyCrypto();

    


    $iv = random_bytes(16);

    $cipherText = openssl_encrypt(
        $textoPlano,
        'AES-256-CBC',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($cipherText === false) {
        throw new Exception('No se pudo encriptar el dato.');
    }

    


    $mac = hash_hmac('sha256', $iv . $cipherText, $key, true);

    



    return 'v1:' . base64_encode($iv . $mac . $cipherText);
}

function desencriptarDato(?string $valorEncriptado): string
{
    if ($valorEncriptado === null || trim($valorEncriptado) === '') {
        return '';
    }

    $valorEncriptado = trim($valorEncriptado);

    




    if (strpos($valorEncriptado, 'v1:') !== 0) {
        return $valorEncriptado;
    }

    $key = obtenerKeyCrypto();

    $data = base64_decode(substr($valorEncriptado, 3), true);

    if ($data === false || strlen($data) < 49) {
        throw new Exception('El dato encriptado no tiene un formato válido.');
    }

    $iv = substr($data, 0, 16);
    $macGuardado = substr($data, 16, 32);
    $cipherText = substr($data, 48);

    $macCalculado = hash_hmac('sha256', $iv . $cipherText, $key, true);

    if (!hash_equals($macGuardado, $macCalculado)) {
        throw new Exception('La integridad del dato encriptado no es válida.');
    }

    $textoPlano = openssl_decrypt(
        $cipherText,
        'AES-256-CBC',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($textoPlano === false) {
        throw new Exception('No se pudo desencriptar el dato.');
    }

    return $textoPlano;
}