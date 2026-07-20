<?php






if (!function_exists('obtenerParametroSeguridad')) {
    function obtenerParametroSeguridad(mysqli $conn, string $clave, string $default = ''): string
    {
        $stmt = $conn->prepare("\n            SELECT valor\n            FROM sistema_parametros_seguridad\n            WHERE clave = ?\n            LIMIT 1\n        ");

        if (!$stmt) {
            return $default;
        }

        $stmt->bind_param('s', $clave);
        $stmt->execute();
        $stmt->bind_result($valor);

        if ($stmt->fetch()) {
            $stmt->close();
            return (string)$valor;
        }

        $stmt->close();
        return $default;
    }
}

if (!function_exists('obtenerParametroSeguridadInt')) {
    function obtenerParametroSeguridadInt(mysqli $conn, string $clave, int $default = 0): int
    {
        $valor = obtenerParametroSeguridad($conn, $clave, (string)$default);
        return is_numeric($valor) ? (int)$valor : $default;
    }
}

if (!function_exists('obtenerParametroSeguridadBool')) {
    function obtenerParametroSeguridadBool(mysqli $conn, string $clave, bool $default = false): bool
    {
        $valor = obtenerParametroSeguridad($conn, $clave, $default ? '1' : '0');
        return (int)$valor === 1;
    }
}

if (!function_exists('actualizarParametroSeguridad')) {
    function actualizarParametroSeguridad(mysqli $conn, string $clave, string $valor, int $actualizadoPor = 0): bool
    {
        $stmt = $conn->prepare("\n            INSERT INTO sistema_parametros_seguridad (clave, valor, actualizado_por)\n            VALUES (?, ?, ?)\n            ON DUPLICATE KEY UPDATE\n                valor = VALUES(valor),\n                actualizado_por = VALUES(actualizado_por),\n                actualizado_en = NOW()\n        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('ssi', $clave, $valor, $actualizadoPor);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }
}
?>
