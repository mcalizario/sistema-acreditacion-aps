<?php



























if (!defined('ACREDITACION_NOTIFICACIONES_HELPER')) {
    define('ACREDITACION_NOTIFICACIONES_HELPER', true);
}





if (!function_exists('acredNotifExisteTabla')) {
    function acredNotifExisteTabla(mysqli $db, string $tabla): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) {
            return false;
        }

        $sql = "
            SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = ?
            LIMIT 1
        ";

        if (!$stmt = $db->prepare($sql)) {
            return false;
        }

        $stmt->bind_param('s', $tabla);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        return ((int)($row['total'] ?? 0)) > 0;
    }
}

if (!function_exists('acredNotifExisteColumna')) {
    function acredNotifExisteColumna(mysqli $db, string $tabla, string $columna): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !preg_match('/^[a-zA-Z0-9_]+$/', $columna)) {
            return false;
        }

        $sql = "SHOW COLUMNS FROM `$tabla` LIKE ?";
        if (!$stmt = $db->prepare($sql)) {
            return false;
        }

        $stmt->bind_param('s', $columna);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = $res && $res->num_rows > 0;
        $stmt->close();

        return $ok;
    }
}

if (!function_exists('acredNotifLimpiarTexto')) {
    function acredNotifLimpiarTexto(?string $texto, int $max = 255): string
    {
        $texto = trim((string)$texto);
        $texto = preg_replace('/\s+/', ' ', $texto);

        if (function_exists('mb_substr')) {
            return mb_substr($texto, 0, $max, 'UTF-8');
        }

        return substr($texto, 0, $max);
    }
}

if (!function_exists('acredNotifPrioridadValida')) {
    function acredNotifPrioridadValida(string $prioridad): string
    {
        $prioridad = strtolower(trim($prioridad));
        $validas = ['baja', 'media', 'alta', 'critica'];

        return in_array($prioridad, $validas, true) ? $prioridad : 'media';
    }
}

if (!function_exists('acredNotifEstadoValido')) {
    function acredNotifEstadoValido(string $estado): string
    {
        $estado = strtolower(trim($estado));
        $validos = ['pendiente', 'leida', 'archivada'];

        return in_array($estado, $validos, true) ? $estado : 'pendiente';
    }
}

if (!function_exists('acredNotifFechaSQL')) {
    function acredNotifFechaSQL($fecha): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }

        if ($fecha instanceof DateTimeInterface) {
            return $fecha->format('Y-m-d H:i:s');
        }

        $timestamp = strtotime((string)$fecha);
        if ($timestamp === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}

if (!function_exists('acredNotifUrlSegura')) {
    function acredNotifUrlSegura(?string $url): ?string
    {
        $url = trim((string)$url);
        if ($url === '') {
            return null;
        }

         
        if (preg_match('/^(https?:\/\/|[a-zA-Z0-9_\-\/\.]+\.php|[a-zA-Z0-9_\-\/\.]+\.php\?)/', $url)) {
            return substr($url, 0, 500);
        }

        return substr($url, 0, 500);
    }
}





if (!function_exists('acredNotifAuditar')) {
    function acredNotifAuditar(
        mysqli $db,
        ?int $usuario_id,
        string $accion,
        string $tabla_afectada,
        ?int $registro_id,
        string $detalle = ''
    ): void {
        if (!acredNotifExisteTabla($db, 'acreditacion_auditoria')) {
            return;
        }

        $usuario_id = $usuario_id ?: 0;
        $modulo = 'Acreditación - Notificaciones';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $detalle = trim($detalle);

        $sql = "INSERT INTO acreditacion_auditoria
                (usuario_id, modulo, accion, tabla_afectada, registro_id, detalle, ip_usuario, fecha)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

        if ($stmt = $db->prepare($sql)) {
            $stmt->bind_param('isssiss', $usuario_id, $modulo, $accion, $tabla_afectada, $registro_id, $detalle, $ip);
            $stmt->execute();
            $stmt->close();
        }
    }
}





if (!function_exists('obtenerConfigAlertaAcreditacion')) {
    function obtenerConfigAlertaAcreditacion(mysqli $db, string $codigo): array
    {
        $default = [
            'codigo' => $codigo,
            'activo' => 1,
            'dias_antes_vencimiento' => 5,
            'enviar_correo' => 0,
            'notificacion_interna' => 1,
            'prioridad' => 'media',
        ];

        if (!acredNotifExisteTabla($db, 'acreditacion_config_alertas')) {
            return $default;
        }

        $sql = "SELECT * FROM acreditacion_config_alertas WHERE codigo = ? LIMIT 1";
        if (!$stmt = $db->prepare($sql)) {
            return $default;
        }

        $stmt->bind_param('s', $codigo);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            return $default;
        }

        return array_merge($default, $row);
    }
}

if (!function_exists('alertaAcreditacionActiva')) {
    function alertaAcreditacionActiva(mysqli $db, string $codigo): bool
    {
        $cfg = obtenerConfigAlertaAcreditacion($db, $codigo);
        return (int)($cfg['activo'] ?? 1) === 1 && (int)($cfg['notificacion_interna'] ?? 1) === 1;
    }
}





if (!function_exists('existeNotificacionAcreditacionReciente')) {
    function existeNotificacionAcreditacionReciente(
        mysqli $db,
        ?int $usuario_id,
        ?int $establecimiento_id,
        string $tipo,
        ?string $tabla_referencia,
        ?int $registro_referencia_id,
        int $horas = 24
    ): bool {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones')) {
            return false;
        }

        $usuario_id = $usuario_id ?: null;
        $establecimiento_id = $establecimiento_id ?: null;
        $tabla_referencia = $tabla_referencia ?: null;
        $registro_referencia_id = $registro_referencia_id ?: null;
        $horas = max(1, min($horas, 720));

        $sql = "
            SELECT id
            FROM acreditacion_notificaciones
            WHERE tipo = ?
              AND estado = 'pendiente'
              AND created_at >= DATE_SUB(NOW(), INTERVAL $horas HOUR)
              AND (usuario_id <=> ?)
              AND (establecimiento_id <=> ?)
              AND (tabla_referencia <=> ?)
              AND (registro_referencia_id <=> ?)
            LIMIT 1
        ";

        if (!$stmt = $db->prepare($sql)) {
            return false;
        }

        $stmt->bind_param('siisi', $tipo, $usuario_id, $establecimiento_id, $tabla_referencia, $registro_referencia_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = $res && $res->num_rows > 0;
        $stmt->close();

        return $ok;
    }
}

if (!function_exists('crearNotificacionAcreditacion')) {
    function crearNotificacionAcreditacion(
        mysqli $db,
        ?int $usuario_id,
        ?int $establecimiento_id,
        string $modulo,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $prioridad = 'media',
        ?string $tabla_referencia = null,
        ?int $registro_referencia_id = null,
        ?string $url_destino = null,
        $fecha_programada = null,
        ?int $creado_por = null,
        bool $evitarDuplicados = true
    ): int {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones')) {
            return 0;
        }

        $usuario_id = ($usuario_id !== null && $usuario_id > 0) ? $usuario_id : null;
        $establecimiento_id = ($establecimiento_id !== null && $establecimiento_id > 0) ? $establecimiento_id : null;
        $registro_referencia_id = ($registro_referencia_id !== null && $registro_referencia_id > 0) ? $registro_referencia_id : null;
        $creado_por = ($creado_por !== null && $creado_por > 0) ? $creado_por : null;

        $modulo = acredNotifLimpiarTexto($modulo, 100);
        $tipo = acredNotifLimpiarTexto(strtoupper($tipo), 100);
        $titulo = acredNotifLimpiarTexto($titulo, 255);
        $mensaje = trim($mensaje);
        $prioridad = acredNotifPrioridadValida($prioridad);
        $estado = 'pendiente';
        $tabla_referencia = $tabla_referencia ? acredNotifLimpiarTexto($tabla_referencia, 100) : null;
        $url_destino = acredNotifUrlSegura($url_destino);
        $fecha_programada_sql = acredNotifFechaSQL($fecha_programada);

        if ($modulo === '' || $tipo === '' || $titulo === '' || $mensaje === '') {
            return 0;
        }

        if ($evitarDuplicados && existeNotificacionAcreditacionReciente($db, $usuario_id, $establecimiento_id, $tipo, $tabla_referencia, $registro_referencia_id, 24)) {
            return 0;
        }

        $sql = "INSERT INTO acreditacion_notificaciones
                (usuario_id, establecimiento_id, modulo, tipo, titulo, mensaje, prioridad, estado,
                 tabla_referencia, registro_referencia_id, url_destino, fecha_programada, creado_por, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

        if (!$stmt = $db->prepare($sql)) {
            return 0;
        }

        $stmt->bind_param(
            'iisssssssissi',
            $usuario_id,
            $establecimiento_id,
            $modulo,
            $tipo,
            $titulo,
            $mensaje,
            $prioridad,
            $estado,
            $tabla_referencia,
            $registro_referencia_id,
            $url_destino,
            $fecha_programada_sql,
            $creado_por
        );

        if (!$stmt->execute()) {
            $stmt->close();
            return 0;
        }

        $id = (int)$stmt->insert_id;
        $stmt->close();

        acredNotifAuditar($db, $creado_por ?: $usuario_id, 'crear_notificacion', 'acreditacion_notificaciones', $id, 'Tipo: ' . $tipo . ' | Título: ' . $titulo);

        return $id;
    }
}

if (!function_exists('crearNotificacionAcreditacionMasivaUsuarios')) {
    function crearNotificacionAcreditacionMasivaUsuarios(
        mysqli $db,
        array $usuarios_ids,
        ?int $establecimiento_id,
        string $modulo,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $prioridad = 'media',
        ?string $tabla_referencia = null,
        ?int $registro_referencia_id = null,
        ?string $url_destino = null,
        $fecha_programada = null,
        ?int $creado_por = null,
        bool $evitarDuplicados = true
    ): int {
        $creadas = 0;
        $usuarios_ids = array_values(array_unique(array_filter(array_map('intval', $usuarios_ids))));

        foreach ($usuarios_ids as $uid) {
            $id = crearNotificacionAcreditacion(
                $db,
                $uid,
                $establecimiento_id,
                $modulo,
                $tipo,
                $titulo,
                $mensaje,
                $prioridad,
                $tabla_referencia,
                $registro_referencia_id,
                $url_destino,
                $fecha_programada,
                $creado_por,
                $evitarDuplicados
            );

            if ($id > 0) {
                $creadas++;
            }
        }

        return $creadas;
    }
}

if (!function_exists('obtenerUsuariosPorEstablecimientoAcreditacion')) {
    function obtenerUsuariosPorEstablecimientoAcreditacion(mysqli $dbPrincipal, int $establecimiento_id): array
    {
        if ($establecimiento_id <= 0) {
            return [];
        }

        if (!acredNotifExisteTabla($dbPrincipal, 'usuario_establecimiento')) {
            return [];
        }

        $usuarios = [];
        $sql = "SELECT DISTINCT usuario_id FROM usuario_establecimiento WHERE establecimiento_id = ?";

        if ($stmt = $dbPrincipal->prepare($sql)) {
            $stmt->bind_param('i', $establecimiento_id);
            $stmt->execute();
            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $uid = (int)($row['usuario_id'] ?? 0);
                if ($uid > 0) {
                    $usuarios[] = $uid;
                }
            }

            $stmt->close();
        }

        return array_values(array_unique($usuarios));
    }
}

if (!function_exists('crearNotificacionAcreditacionEstablecimiento')) {
    function crearNotificacionAcreditacionEstablecimiento(
        mysqli $dbAcreditacion,
        mysqli $dbPrincipal,
        int $establecimiento_id,
        string $modulo,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $prioridad = 'media',
        ?string $tabla_referencia = null,
        ?int $registro_referencia_id = null,
        ?string $url_destino = null,
        $fecha_programada = null,
        ?int $creado_por = null,
        bool $evitarDuplicados = true
    ): int {
        $usuarios = obtenerUsuariosPorEstablecimientoAcreditacion($dbPrincipal, $establecimiento_id);

        if (empty($usuarios)) {
             
            return crearNotificacionAcreditacion(
                $dbAcreditacion,
                null,
                $establecimiento_id,
                $modulo,
                $tipo,
                $titulo,
                $mensaje,
                $prioridad,
                $tabla_referencia,
                $registro_referencia_id,
                $url_destino,
                $fecha_programada,
                $creado_por,
                $evitarDuplicados
            ) > 0 ? 1 : 0;
        }

        return crearNotificacionAcreditacionMasivaUsuarios(
            $dbAcreditacion,
            $usuarios,
            $establecimiento_id,
            $modulo,
            $tipo,
            $titulo,
            $mensaje,
            $prioridad,
            $tabla_referencia,
            $registro_referencia_id,
            $url_destino,
            $fecha_programada,
            $creado_por,
            $evitarDuplicados
        );
    }
}





if (!function_exists('contarNotificacionesAcreditacionPendientes')) {
    function contarNotificacionesAcreditacionPendientes(
        mysqli $db,
        int $usuario_id,
        bool $verTodas = false,
        array $establecimientosPermitidos = []
    ): int {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones')) {
            return 0;
        }

        $usuario_id = max(0, $usuario_id);
        $establecimientosPermitidos = array_values(array_unique(array_filter(array_map('intval', $establecimientosPermitidos))));

        if ($verTodas) {
            $sql = "SELECT COUNT(*) AS total FROM acreditacion_notificaciones WHERE estado = 'pendiente'";
            $res = $db->query($sql);
            $row = $res ? $res->fetch_assoc() : null;
            return (int)($row['total'] ?? 0);
        }

        if (!empty($establecimientosPermitidos)) {
            $placeholders = implode(',', array_fill(0, count($establecimientosPermitidos), '?'));
            $types = 'i' . str_repeat('i', count($establecimientosPermitidos));
            $sql = "SELECT COUNT(*) AS total
                    FROM acreditacion_notificaciones
                    WHERE estado = 'pendiente'
                      AND (
                            usuario_id = ?
                            OR usuario_id IS NULL
                            OR establecimiento_id IN ($placeholders)
                          )";

            if ($stmt = $db->prepare($sql)) {
                $params = array_merge([$usuario_id], $establecimientosPermitidos);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
                return (int)($row['total'] ?? 0);
            }
        }

        $sql = "SELECT COUNT(*) AS total
                FROM acreditacion_notificaciones
                WHERE estado = 'pendiente'
                  AND (usuario_id = ? OR usuario_id IS NULL)";

        if (!$stmt = $db->prepare($sql)) {
            return 0;
        }

        $stmt->bind_param('i', $usuario_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        return (int)($row['total'] ?? 0);
    }
}

if (!function_exists('obtenerNotificacionesAcreditacion')) {
    function obtenerNotificacionesAcreditacion(
        mysqli $db,
        int $usuario_id,
        bool $verTodas = false,
        array $establecimientosPermitidos = [],
        string $estado = 'pendiente',
        int $limit = 20
    ): array {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones')) {
            return [];
        }

        $usuario_id = max(0, $usuario_id);
        $estado = acredNotifEstadoValido($estado);
        $limit = max(1, min($limit, 100));
        $establecimientosPermitidos = array_values(array_unique(array_filter(array_map('intval', $establecimientosPermitidos))));

        if ($verTodas) {
            $sql = "SELECT * FROM acreditacion_notificaciones WHERE estado = ? ORDER BY FIELD(prioridad,'critica','alta','media','baja'), created_at DESC LIMIT $limit";
            if ($stmt = $db->prepare($sql)) {
                $stmt->bind_param('s', $estado);
                $stmt->execute();
                $res = $stmt->get_result();
                $data = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
                $stmt->close();
                return $data;
            }
            return [];
        }

        if (!empty($establecimientosPermitidos)) {
            $placeholders = implode(',', array_fill(0, count($establecimientosPermitidos), '?'));
            $types = 'si' . str_repeat('i', count($establecimientosPermitidos));
            $sql = "SELECT *
                    FROM acreditacion_notificaciones
                    WHERE estado = ?
                      AND (
                            usuario_id = ?
                            OR usuario_id IS NULL
                            OR establecimiento_id IN ($placeholders)
                          )
                    ORDER BY FIELD(prioridad,'critica','alta','media','baja'), created_at DESC
                    LIMIT $limit";

            if ($stmt = $db->prepare($sql)) {
                $params = array_merge([$estado, $usuario_id], $establecimientosPermitidos);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                $data = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
                $stmt->close();
                return $data;
            }

            return [];
        }

        $sql = "SELECT *
                FROM acreditacion_notificaciones
                WHERE estado = ?
                  AND (usuario_id = ? OR usuario_id IS NULL)
                ORDER BY FIELD(prioridad,'critica','alta','media','baja'), created_at DESC
                LIMIT $limit";

        if (!$stmt = $db->prepare($sql)) {
            return [];
        }

        $stmt->bind_param('si', $estado, $usuario_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $data = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        return $data;
    }
}

if (!function_exists('marcarNotificacionAcreditacionLeida')) {
    function marcarNotificacionAcreditacionLeida(mysqli $db, int $notificacion_id, ?int $usuario_id = null, bool $forzar = false): bool
    {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones') || $notificacion_id <= 0) {
            return false;
        }

        if ($forzar || $usuario_id === null || $usuario_id <= 0) {
            $sql = "UPDATE acreditacion_notificaciones
                    SET estado = 'leida', fecha_leida = NOW(), updated_at = NOW()
                    WHERE id = ?";
            if (!$stmt = $db->prepare($sql)) {
                return false;
            }
            $stmt->bind_param('i', $notificacion_id);
        } else {
            $sql = "UPDATE acreditacion_notificaciones
                    SET estado = 'leida', fecha_leida = NOW(), updated_at = NOW()
                    WHERE id = ?
                      AND (usuario_id = ? OR usuario_id IS NULL)";
            if (!$stmt = $db->prepare($sql)) {
                return false;
            }
            $stmt->bind_param('ii', $notificacion_id, $usuario_id);
        }

        $ok = $stmt->execute();
        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($ok && $afectadas > 0) {
            acredNotifAuditar($db, $usuario_id, 'marcar_notificacion_leida', 'acreditacion_notificaciones', $notificacion_id, 'Notificación marcada como leída.');
        }

        return $ok && $afectadas > 0;
    }
}

if (!function_exists('archivarNotificacionAcreditacion')) {
    function archivarNotificacionAcreditacion(mysqli $db, int $notificacion_id, ?int $usuario_id = null, bool $forzar = false): bool
    {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones') || $notificacion_id <= 0) {
            return false;
        }

        if ($forzar || $usuario_id === null || $usuario_id <= 0) {
            $sql = "UPDATE acreditacion_notificaciones SET estado = 'archivada', updated_at = NOW() WHERE id = ?";
            if (!$stmt = $db->prepare($sql)) return false;
            $stmt->bind_param('i', $notificacion_id);
        } else {
            $sql = "UPDATE acreditacion_notificaciones SET estado = 'archivada', updated_at = NOW() WHERE id = ? AND (usuario_id = ? OR usuario_id IS NULL)";
            if (!$stmt = $db->prepare($sql)) return false;
            $stmt->bind_param('ii', $notificacion_id, $usuario_id);
        }

        $ok = $stmt->execute();
        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($ok && $afectadas > 0) {
            acredNotifAuditar($db, $usuario_id, 'archivar_notificacion', 'acreditacion_notificaciones', $notificacion_id, 'Notificación archivada.');
        }

        return $ok && $afectadas > 0;
    }
}

if (!function_exists('marcarTodasNotificacionesAcreditacionLeidas')) {
    function marcarTodasNotificacionesAcreditacionLeidas(mysqli $db, int $usuario_id, bool $verTodas = false, array $establecimientosPermitidos = []): int
    {
        if (!acredNotifExisteTabla($db, 'acreditacion_notificaciones')) {
            return 0;
        }

        $usuario_id = max(0, $usuario_id);
        $establecimientosPermitidos = array_values(array_unique(array_filter(array_map('intval', $establecimientosPermitidos))));

        if ($verTodas) {
            $sql = "UPDATE acreditacion_notificaciones SET estado = 'leida', fecha_leida = NOW(), updated_at = NOW() WHERE estado = 'pendiente'";
            $db->query($sql);
            return (int)$db->affected_rows;
        }

        if (!empty($establecimientosPermitidos)) {
            $placeholders = implode(',', array_fill(0, count($establecimientosPermitidos), '?'));
            $types = 'i' . str_repeat('i', count($establecimientosPermitidos));
            $sql = "UPDATE acreditacion_notificaciones
                    SET estado = 'leida', fecha_leida = NOW(), updated_at = NOW()
                    WHERE estado = 'pendiente'
                      AND (usuario_id = ? OR usuario_id IS NULL OR establecimiento_id IN ($placeholders))";
            if (!$stmt = $db->prepare($sql)) return 0;
            $params = array_merge([$usuario_id], $establecimientosPermitidos);
            $stmt->bind_param($types, ...$params);
        } else {
            $sql = "UPDATE acreditacion_notificaciones
                    SET estado = 'leida', fecha_leida = NOW(), updated_at = NOW()
                    WHERE estado = 'pendiente'
                      AND (usuario_id = ? OR usuario_id IS NULL)";
            if (!$stmt = $db->prepare($sql)) return 0;
            $stmt->bind_param('i', $usuario_id);
        }

        $stmt->execute();
        $afectadas = (int)$stmt->affected_rows;
        $stmt->close();

        if ($afectadas > 0) {
            acredNotifAuditar($db, $usuario_id, 'marcar_todas_notificaciones_leidas', 'acreditacion_notificaciones', null, 'Notificaciones marcadas como leídas: ' . $afectadas);
        }

        return $afectadas;
    }
}





if (!function_exists('acredNotifCampoPlanAccion')) {
    function acredNotifCampoPlanAccion(mysqli $db): string
    {
        if (acredNotifExisteColumna($db, 'acreditacion_planes_mejora', 'accion_mejora')) {
            return 'accion_mejora';
        }
        if (acredNotifExisteColumna($db, 'acreditacion_planes_mejora', 'descripcion')) {
            return 'descripcion';
        }
        return 'titulo';
    }
}

if (!function_exists('crearAlertasPlanesProximosVencerAcreditacion')) {
    function crearAlertasPlanesProximosVencerAcreditacion(mysqli $dbAcreditacion, ?int $creado_por = null, ?int $dias = null): int
    {
        if (!acredNotifExisteTabla($dbAcreditacion, 'acreditacion_planes_mejora') || !alertaAcreditacionActiva($dbAcreditacion, 'PLAN_PROXIMO_VENCER')) {
            return 0;
        }

        $cfg = obtenerConfigAlertaAcreditacion($dbAcreditacion, 'PLAN_PROXIMO_VENCER');
        $dias = $dias ?? (int)($cfg['dias_antes_vencimiento'] ?? 5);
        $dias = max(1, min($dias, 60));
        $prioridad = acredNotifPrioridadValida($cfg['prioridad'] ?? 'alta');
        $campoAccion = acredNotifCampoPlanAccion($dbAcreditacion);

        $tieneResponsable = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_planes_mejora', 'responsable_id');
        $tieneCreadoPor = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_planes_mejora', 'creado_por');
        $campoResponsable = $tieneResponsable ? 'responsable_id' : 'NULL AS responsable_id';
        $campoCreadoPor = $tieneCreadoPor ? 'creado_por' : 'NULL AS creado_por';

        $sql = "SELECT id, evaluacion_id, establecimiento_id, `$campoAccion` AS accion, fecha_compromiso, estado, $campoResponsable, $campoCreadoPor
                FROM acreditacion_planes_mejora
                WHERE fecha_compromiso IS NOT NULL
                  AND fecha_compromiso >= CURDATE()
                  AND fecha_compromiso <= DATE_ADD(CURDATE(), INTERVAL $dias DAY)
                  AND estado NOT IN ('cerrado','cancelado')";

        $res = $dbAcreditacion->query($sql);
        if (!$res) {
            return 0;
        }

        $creadas = 0;
        while ($plan = $res->fetch_assoc()) {
            $planId = (int)$plan['id'];
            $evaluacionId = (int)$plan['evaluacion_id'];
            $establecimientoId = (int)($plan['establecimiento_id'] ?? 0);
            $usuarioDestino = (int)($plan['responsable_id'] ?? 0);
            if ($usuarioDestino <= 0) {
                $usuarioDestino = (int)($plan['creado_por'] ?? 0);
            }

            $accion = acredNotifLimpiarTexto($plan['accion'] ?? 'Plan de mejora', 160);
            $fecha = !empty($plan['fecha_compromiso']) ? date('d-m-Y', strtotime($plan['fecha_compromiso'])) : 'Sin fecha';
            $url = 'AcreditacionPlanes.php?evaluacion_id=' . $evaluacionId;

            $id = crearNotificacionAcreditacion(
                $dbAcreditacion,
                $usuarioDestino > 0 ? $usuarioDestino : null,
                $establecimientoId > 0 ? $establecimientoId : null,
                'Planes de Mejora',
                'PLAN_PROXIMO_VENCER',
                'Plan de mejora próximo a vencer',
                'El plan "' . $accion . '" vence el ' . $fecha . '. Se recomienda actualizar avance o cerrar con evidencia si corresponde.',
                $prioridad,
                'acreditacion_planes_mejora',
                $planId,
                $url,
                null,
                $creado_por,
                true
            );

            if ($id > 0) $creadas++;
        }

        return $creadas;
    }
}

if (!function_exists('crearAlertasPlanesVencidosAcreditacion')) {
    function crearAlertasPlanesVencidosAcreditacion(mysqli $dbAcreditacion, ?int $creado_por = null): int
    {
        if (!acredNotifExisteTabla($dbAcreditacion, 'acreditacion_planes_mejora') || !alertaAcreditacionActiva($dbAcreditacion, 'PLAN_VENCIDO')) {
            return 0;
        }

        $cfg = obtenerConfigAlertaAcreditacion($dbAcreditacion, 'PLAN_VENCIDO');
        $prioridad = acredNotifPrioridadValida($cfg['prioridad'] ?? 'critica');
        $campoAccion = acredNotifCampoPlanAccion($dbAcreditacion);

        $tieneResponsable = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_planes_mejora', 'responsable_id');
        $tieneCreadoPor = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_planes_mejora', 'creado_por');
        $campoResponsable = $tieneResponsable ? 'responsable_id' : 'NULL AS responsable_id';
        $campoCreadoPor = $tieneCreadoPor ? 'creado_por' : 'NULL AS creado_por';

        $sql = "SELECT id, evaluacion_id, establecimiento_id, `$campoAccion` AS accion, fecha_compromiso, estado, $campoResponsable, $campoCreadoPor
                FROM acreditacion_planes_mejora
                WHERE fecha_compromiso IS NOT NULL
                  AND fecha_compromiso < CURDATE()
                  AND estado NOT IN ('cerrado','cancelado')";

        $res = $dbAcreditacion->query($sql);
        if (!$res) {
            return 0;
        }

        $creadas = 0;
        while ($plan = $res->fetch_assoc()) {
            $planId = (int)$plan['id'];
            $evaluacionId = (int)$plan['evaluacion_id'];
            $establecimientoId = (int)($plan['establecimiento_id'] ?? 0);
            $usuarioDestino = (int)($plan['responsable_id'] ?? 0);
            if ($usuarioDestino <= 0) {
                $usuarioDestino = (int)($plan['creado_por'] ?? 0);
            }

            $accion = acredNotifLimpiarTexto($plan['accion'] ?? 'Plan de mejora', 160);
            $fecha = !empty($plan['fecha_compromiso']) ? date('d-m-Y', strtotime($plan['fecha_compromiso'])) : 'Sin fecha';
            $url = 'AcreditacionPlanes.php?evaluacion_id=' . $evaluacionId;

            $id = crearNotificacionAcreditacion(
                $dbAcreditacion,
                $usuarioDestino > 0 ? $usuarioDestino : null,
                $establecimientoId > 0 ? $establecimientoId : null,
                'Planes de Mejora',
                'PLAN_VENCIDO',
                'Plan de mejora vencido',
                'El plan "' . $accion . '" venció el ' . $fecha . '. Requiere revisión y actualización inmediata.',
                $prioridad,
                'acreditacion_planes_mejora',
                $planId,
                $url,
                null,
                $creado_por,
                true
            );

            if ($id > 0) $creadas++;
        }

        return $creadas;
    }
}





if (!function_exists('crearAlertaEvidenciaRechazadaAcreditacion')) {
    function crearAlertaEvidenciaRechazadaAcreditacion(mysqli $dbAcreditacion, int $evidencia_id, ?int $creado_por = null): int
    {
        if ($evidencia_id <= 0 || !acredNotifExisteTabla($dbAcreditacion, 'acreditacion_evidencias') || !alertaAcreditacionActiva($dbAcreditacion, 'EVIDENCIA_RECHAZADA')) {
            return 0;
        }

        $cfg = obtenerConfigAlertaAcreditacion($dbAcreditacion, 'EVIDENCIA_RECHAZADA');
        $prioridad = acredNotifPrioridadValida($cfg['prioridad'] ?? 'alta');

        $sql = "SELECT id, evaluacion_id, caracteristica_id, elemento_id, punto_verificacion_id, nombre_archivo, subido_por, observacion_revision
                FROM acreditacion_evidencias
                WHERE id = ?
                LIMIT 1";

        if (!$stmt = $dbAcreditacion->prepare($sql)) {
            return 0;
        }

        $stmt->bind_param('i', $evidencia_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $ev = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$ev) {
            return 0;
        }

        $usuarioDestino = (int)($ev['subido_por'] ?? 0);
        $evaluacionId = (int)($ev['evaluacion_id'] ?? 0);
        $nombre = acredNotifLimpiarTexto($ev['nombre_archivo'] ?? 'Evidencia', 180);
        $obs = trim((string)($ev['observacion_revision'] ?? ''));
        $mensaje = 'La evidencia "' . $nombre . '" fue rechazada.' . ($obs !== '' ? ' Observación: ' . $obs : ' Debe revisar y cargar una nueva versión o corrección.');

        return crearNotificacionAcreditacion(
            $dbAcreditacion,
            $usuarioDestino > 0 ? $usuarioDestino : null,
            null,
            'Evidencias',
            'EVIDENCIA_RECHAZADA',
            'Evidencia rechazada',
            $mensaje,
            $prioridad,
            'acreditacion_evidencias',
            $evidencia_id,
            'AcreditacionDocumentos.php?evaluacion_id=' . $evaluacionId,
            null,
            $creado_por,
            true
        );
    }
}

if (!function_exists('crearAlertasEvidenciasEnRevisionAcreditacion')) {
    function crearAlertasEvidenciasEnRevisionAcreditacion(mysqli $dbAcreditacion, ?int $creado_por = null, int $diasPendiente = 3): int
    {
        if (!acredNotifExisteTabla($dbAcreditacion, 'acreditacion_evidencias') || !acredNotifExisteColumna($dbAcreditacion, 'acreditacion_evidencias', 'estado_revision') || !alertaAcreditacionActiva($dbAcreditacion, 'EVIDENCIA_EN_REVISION')) {
            return 0;
        }

        $cfg = obtenerConfigAlertaAcreditacion($dbAcreditacion, 'EVIDENCIA_EN_REVISION');
        $prioridad = acredNotifPrioridadValida($cfg['prioridad'] ?? 'media');
        $diasPendiente = max(1, min($diasPendiente, 60));

        $condicionEliminado = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_evidencias', 'eliminado') ? 'AND COALESCE(eliminado,0)=0' : '';
        $condicionVersion = acredNotifExisteColumna($dbAcreditacion, 'acreditacion_evidencias', 'es_version_actual') ? 'AND COALESCE(es_version_actual,1)=1' : '';

        $sql = "SELECT id, evaluacion_id, nombre_archivo, subido_por, fecha_subida
                FROM acreditacion_evidencias
                WHERE estado_revision = 'en_revision'
                  AND fecha_subida <= DATE_SUB(NOW(), INTERVAL $diasPendiente DAY)
                  $condicionEliminado
                  $condicionVersion";

        $res = $dbAcreditacion->query($sql);
        if (!$res) return 0;

        $creadas = 0;
        while ($ev = $res->fetch_assoc()) {
            $idEv = (int)$ev['id'];
            $evaluacionId = (int)($ev['evaluacion_id'] ?? 0);
            $nombre = acredNotifLimpiarTexto($ev['nombre_archivo'] ?? 'Evidencia', 180);

            $id = crearNotificacionAcreditacion(
                $dbAcreditacion,
                null,
                null,
                'Evidencias',
                'EVIDENCIA_EN_REVISION',
                'Evidencia pendiente de revisión',
                'La evidencia "' . $nombre . '" continúa en revisión hace más de ' . $diasPendiente . ' día(s).',
                $prioridad,
                'acreditacion_evidencias',
                $idEv,
                'AcreditacionDocumentos.php?evaluacion_id=' . $evaluacionId,
                null,
                $creado_por,
                true
            );

            if ($id > 0) $creadas++;
        }

        return $creadas;
    }
}





if (!function_exists('crearAlertasBrechasSinPlanAcreditacion')) {
    function crearAlertasBrechasSinPlanAcreditacion(mysqli $dbAcreditacion, ?int $creado_por = null): int
    {
        if (!acredNotifExisteTabla($dbAcreditacion, 'acreditacion_resultados') || !acredNotifExisteTabla($dbAcreditacion, 'acreditacion_evaluaciones') || !alertaAcreditacionActiva($dbAcreditacion, 'BRECHA_SIN_PLAN')) {
            return 0;
        }

        $cfg = obtenerConfigAlertaAcreditacion($dbAcreditacion, 'BRECHA_SIN_PLAN');
        $prioridad = acredNotifPrioridadValida($cfg['prioridad'] ?? 'alta');
        $tienePlanes = acredNotifExisteTabla($dbAcreditacion, 'acreditacion_planes_mejora');

        $antiJoinPlan = $tienePlanes ? "
            AND NOT EXISTS (
                SELECT 1
                FROM acreditacion_planes_mejora pm
                WHERE pm.evaluacion_id = r.evaluacion_id
                  AND (pm.resultado_id = r.id OR (pm.elemento_id = r.elemento_id AND pm.punto_verificacion_id = r.punto_verificacion_id))
                  AND pm.estado NOT IN ('cancelado')
            )
        " : '';

        $sql = "SELECT r.id, r.evaluacion_id, r.elemento_id, r.punto_verificacion_id, e.establecimiento_id, e.responsable_id
                FROM acreditacion_resultados r
                INNER JOIN acreditacion_evaluaciones e ON e.id = r.evaluacion_id
                WHERE r.estado = 'no_cumple'
                  $antiJoinPlan";

        $res = $dbAcreditacion->query($sql);
        if (!$res) return 0;

        $creadas = 0;
        while ($row = $res->fetch_assoc()) {
            $resultadoId = (int)$row['id'];
            $evaluacionId = (int)$row['evaluacion_id'];
            $establecimientoId = (int)($row['establecimiento_id'] ?? 0);
            $usuarioDestino = (int)($row['responsable_id'] ?? 0);

            $id = crearNotificacionAcreditacion(
                $dbAcreditacion,
                $usuarioDestino > 0 ? $usuarioDestino : null,
                $establecimientoId > 0 ? $establecimientoId : null,
                'Evaluación',
                'BRECHA_SIN_PLAN',
                'Brecha No Cumple sin plan de mejora',
                'Existe un resultado No Cumple sin plan de mejora asociado. Debe revisar y crear una acción correctiva.',
                $prioridad,
                'acreditacion_resultados',
                $resultadoId,
                'AcreditacionPlanes.php?evaluacion_id=' . $evaluacionId,
                null,
                $creado_por,
                true
            );

            if ($id > 0) $creadas++;
        }

        return $creadas;
    }
}





if (!function_exists('ejecutarAlertasAutomaticasAcreditacion')) {
    function ejecutarAlertasAutomaticasAcreditacion(mysqli $dbAcreditacion, ?int $creado_por = null): array
    {
        $resultado = [
            'planes_proximos_vencer' => 0,
            'planes_vencidos' => 0,
            'evidencias_en_revision' => 0,
            'brechas_sin_plan' => 0,
            'total' => 0,
        ];

        $resultado['planes_proximos_vencer'] = crearAlertasPlanesProximosVencerAcreditacion($dbAcreditacion, $creado_por);
        $resultado['planes_vencidos'] = crearAlertasPlanesVencidosAcreditacion($dbAcreditacion, $creado_por);
        $resultado['evidencias_en_revision'] = crearAlertasEvidenciasEnRevisionAcreditacion($dbAcreditacion, $creado_por);
        $resultado['brechas_sin_plan'] = crearAlertasBrechasSinPlanAcreditacion($dbAcreditacion, $creado_por);

        $resultado['total'] = array_sum($resultado);

        acredNotifAuditar(
            $dbAcreditacion,
            $creado_por,
            'ejecutar_alertas_automaticas',
            'acreditacion_notificaciones',
            null,
            'Alertas generadas: ' . json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return $resultado;
    }
}





if (!function_exists('renderBadgeCampanaAcreditacion')) {
    function renderBadgeCampanaAcreditacion(mysqli $db, int $usuario_id, bool $verTodas = false, array $establecimientosPermitidos = []): string
    {
        $total = contarNotificacionesAcreditacionPendientes($db, $usuario_id, $verTodas, $establecimientosPermitidos);

        if ($total <= 0) {
            return '';
        }

        $texto = $total > 99 ? '99+' : (string)$total;

        return '<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}

?>
