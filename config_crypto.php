<?php






$appCryptoKey = getenv('APP_CRYPTO_KEY_HEX');

if (is_string($appCryptoKey) && preg_match('/^[a-f0-9]{64}$/i', $appCryptoKey)) {
    define('APP_CRYPTO_KEY_HEX', strtolower($appCryptoKey));
}

