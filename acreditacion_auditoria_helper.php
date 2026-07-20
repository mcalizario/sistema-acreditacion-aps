<?php


















if (!function_exists('acreditacionAuditoriaTablaExiste')) {
    function acreditacionAuditoriaTablaExiste(mysqli $db): bool
    {
        $sql = "
            SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = 'acreditacion_auditoria'
            LIMIT 1
        ";

        if (!$stmt = $db->prepare($sql)) {
            return false;
        }

        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        return ((int)($row['total'] ?? 0)) > 0;
    }
}

if (!function_exists('auditoriaNormalizarValor')) {
    function auditoriaNormalizarValor($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_array($valor) || is_object($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string)$valor;
    }
}

if (!function_exists('registrarAuditoriaAcreditacion')) {
    








    function registrarAuditoriaAcreditacion(
        mysqli $db,
        int $usuario_id,
        string $accion,
        string $tabla_afectada = '',
        int $registro_id = 0,
        string $detalle = '',
        string $modulo = 'Acreditación',
        $valor_anterior = null,
        $valor_nuevo = null
    ): void {
        if ($usuario_id <= 0) {
            return;
        }

        if (!acreditacionAuditoriaTablaExiste($db)) {
            return;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        $valorAnterior = auditoriaNormalizarValor($valor_anterior);
        $valorNuevo    = auditoriaNormalizarValor($valor_nuevo);

        $sql = "INSERT INTO acreditacion_auditoria
                (
                    usuario_id,
                    modulo,
                    accion,
                    tabla_afectada,
                    registro_id,
                    detalle,
                    valor_anterior,
                    valor_nuevo,
                    ip_usuario,
                    user_agent,
                    fecha
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        if ($stmt = $db->prepare($sql)) {
            $tabla = $tabla_afectada !== '' ? $tabla_afectada : null;
            $rid   = $registro_id > 0 ? $registro_id : null;

            $stmt->bind_param(
                'isssisssss',
                $usuario_id,
                $modulo,
                $accion,
                $tabla,
                $rid,
                $detalle,
                $valorAnterior,
                $valorNuevo,
                $ip,
                $userAgent
            );

            @$stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('registrarAuditoriaPlan')) {
    function registrarAuditoriaPlan(mysqli $db, int $usuario_id, string $accion, int $registro_id, string $detalle = ''): void
    {
        registrarAuditoriaAcreditacion(
            $db,
            $usuario_id,
            $accion,
            'acreditacion_planes_mejora',
            $registro_id,
            $detalle,
            'Acreditación - Planes de Mejora'
        );
    }
}

if (!function_exists('registrarAuditoriaAplicabilidad')) {
    function registrarAuditoriaAplicabilidad(mysqli $db, int $usuario_id, string $accion, int $establecimiento_id, string $detalle = ''): void
    {
        registrarAuditoriaAcreditacion(
            $db,
            $usuario_id,
            $accion,
            'aplicabilidad_establecimiento',
            $establecimiento_id,
            $detalle,
            'Acreditación - Aplicabilidad'
        );
    }
}
?>