<?php













if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli || !$dbPrincipal instanceof mysqli) {
    die('Error: no se encontraron las conexiones $conn_acreditacion y $conn en DB/conexion.php');
}

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function entero($valor, int $default = 0): int { return is_numeric($valor) ? (int)$valor : $default; }

function cortarTexto($texto, int $largo = 95): string
{
    $texto = trim((string)$texto);
    if ($texto === '') { return ''; }
    if (function_exists('mb_strimwidth')) { return mb_strimwidth($texto, 0, $largo, '...', 'UTF-8'); }
    return strlen($texto) > $largo ? substr($texto, 0, max(0, $largo - 3)) . '...' : $texto;
}

function normalizarArchivo(string $nombre): string
{
    $nombre = trim($nombre);
    if ($nombre === '') { $nombre = 'archivo'; }
    if (function_exists('iconv')) {
        $tmp = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre);
        if ($tmp !== false && $tmp !== '') { $nombre = $tmp; }
    }
    $nombre = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $nombre);
    $nombre = trim((string)$nombre, '_-');
    return $nombre !== '' ? $nombre : 'archivo';
}

function versionPautaAplicada(array $a): string
{
    foreach (['instrumento_version','version_instrumento','version_documento','version_pauta','version'] as $k) {
        $v = trim((string)($a[$k] ?? ''));
        if ($v !== '' && strtoupper($v) !== 'NULL') {
            return preg_match('/^v/i', $v) ? $v : 'V'.$v;
        }
    }
    $codigo = trim((string)($a['instrumento_codigo'] ?? $a['codigo'] ?? ''));
    if ($codigo !== '' && preg_match('/(?:^|[-_\s])v?([0-9]+(?:\.[0-9]+){0,3})$/i', $codigo, $m)) {
        return 'V'.$m[1];
    }
    return '-';
}

function rangoVigenciaPautaAplicada(array $a): string
{
    $desde = $a['asignacion_fecha_inicio'] ?? ($a['fecha_inicio_asignacion'] ?? ($a['fecha_inicio'] ?? null));
    $hasta = $a['asignacion_fecha_limite'] ?? ($a['fecha_limite_asignacion'] ?? ($a['fecha_limite'] ?? null));
    $desdeTxt = fechaChile($desde);
    $hastaTxt = fechaChile($hasta);
    if ($desdeTxt === '-' && $hastaTxt === '-') { return 'Vigencia: sin fecha registrada'; }
    if ($desdeTxt === '-') { return 'Límite: '.$hastaTxt; }
    if ($hastaTxt === '-') { return 'Desde: '.$desdeTxt.' · Sin límite'; }
    return 'Desde: '.$desdeTxt.' · Límite: '.$hastaTxt;
}

function inicializarMatrizInstrumento(array &$map, int $instrumentoId): void
{
    if ($instrumentoId <= 0) { return; }
    if (!isset($map[$instrumentoId])) {
        $map[$instrumentoId] = [
            'caracteristicas' => [],
            'elementos' => [],
            'puntos' => [],
        ];
    }
}

function agregarMatrizCaracteristica(array &$map, int $instrumentoId, int $id, string $codigo, string $nombre): void
{
    if ($instrumentoId <= 0 || $id <= 0) { return; }
    inicializarMatrizInstrumento($map, $instrumentoId);
    $map[$instrumentoId]['caracteristicas'][$id] = [
        'id' => $id,
        'codigo' => $codigo,
        'nombre' => $nombre,
    ];
}

function agregarMatrizElemento(array &$map, int $instrumentoId, int $id, string $codigo, string $descripcion): void
{
    if ($instrumentoId <= 0 || $id <= 0) { return; }
    inicializarMatrizInstrumento($map, $instrumentoId);
    $map[$instrumentoId]['elementos'][$id] = [
        'id' => $id,
        'codigo' => $codigo,
        'descripcion' => $descripcion,
    ];
}

function agregarMatrizPunto(array &$map, int $instrumentoId, int $id, string $codigo, string $nombre): void
{
    if ($instrumentoId <= 0 || $id <= 0) { return; }
    inicializarMatrizInstrumento($map, $instrumentoId);
    $map[$instrumentoId]['puntos'][$id] = [
        'id' => $id,
        'codigo' => $codigo,
        'nombre' => $nombre,
    ];
}

function obtenerMatrizInstrumentosAplicados(mysqli $db, array $instrumentoIds): array
{
    $ids = [];
    foreach ($instrumentoIds as $id) {
        $id = (int)$id;
        if ($id > 0) { $ids[$id] = $id; }
    }
    if (empty($ids)) { return []; }

    $idSql = implode(',', array_values($ids));
    $map = [];
    foreach ($ids as $id) { inicializarMatrizInstrumento($map, $id); }

     
     
    if (existeTabla($db, 'acreditacion_observacion_instrumento_vinculos')) {
        $sql = "SELECT
                    v.instrumento_id,
                    ca.id AS caracteristica_id,
                    ca.codigo AS caracteristica_codigo,
                    ca.nombre AS caracteristica_nombre,
                    e.id AS elemento_id,
                    e.codigo AS elemento_codigo,
                    e.descripcion AS elemento_descripcion,
                    pv.id AS punto_id,
                    pv.codigo AS punto_codigo,
                    pv.nombre AS punto_nombre
                FROM acreditacion_observacion_instrumento_vinculos v
                LEFT JOIN acreditacion_caracteristicas ca ON ca.id = v.caracteristica_id
                LEFT JOIN acreditacion_elementos e ON e.id = v.elemento_id
                LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = v.punto_verificacion_id
                WHERE v.instrumento_id IN ($idSql)
                ORDER BY v.instrumento_id ASC, ca.codigo ASC, e.orden_visual ASC, e.id ASC, pv.orden_visual ASC, pv.id ASC";
        if ($res = $db->query($sql)) {
            while ($row = $res->fetch_assoc()) {
                $iid = (int)($row['instrumento_id'] ?? 0);
                agregarMatrizCaracteristica($map, $iid, (int)($row['caracteristica_id'] ?? 0), (string)($row['caracteristica_codigo'] ?? ''), (string)($row['caracteristica_nombre'] ?? ''));
                agregarMatrizElemento($map, $iid, (int)($row['elemento_id'] ?? 0), (string)($row['elemento_codigo'] ?? ''), (string)($row['elemento_descripcion'] ?? ''));
                agregarMatrizPunto($map, $iid, (int)($row['punto_id'] ?? 0), (string)($row['punto_codigo'] ?? ''), (string)($row['punto_nombre'] ?? ''));
            }
        }
    }

     
    if (existeColumna($db, 'acreditacion_observacion_instrumentos', 'elemento_id') || existeColumna($db, 'acreditacion_observacion_instrumentos', 'punto_verificacion_id')) {
        $sql = "SELECT
                    i.id AS instrumento_id,
                    ca.id AS caracteristica_id,
                    ca.codigo AS caracteristica_codigo,
                    ca.nombre AS caracteristica_nombre,
                    e.id AS elemento_id,
                    e.codigo AS elemento_codigo,
                    e.descripcion AS elemento_descripcion,
                    pv.id AS punto_id,
                    pv.codigo AS punto_codigo,
                    pv.nombre AS punto_nombre
                FROM acreditacion_observacion_instrumentos i
                LEFT JOIN acreditacion_caracteristicas ca ON ca.id = i.caracteristica_id
                LEFT JOIN acreditacion_elementos e ON e.id = i.elemento_id
                LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id = i.punto_verificacion_id
                WHERE i.id IN ($idSql)
                ORDER BY i.id ASC";
        if ($res = $db->query($sql)) {
            while ($row = $res->fetch_assoc()) {
                $iid = (int)($row['instrumento_id'] ?? 0);
                agregarMatrizCaracteristica($map, $iid, (int)($row['caracteristica_id'] ?? 0), (string)($row['caracteristica_codigo'] ?? ''), (string)($row['caracteristica_nombre'] ?? ''));
                agregarMatrizElemento($map, $iid, (int)($row['elemento_id'] ?? 0), (string)($row['elemento_codigo'] ?? ''), (string)($row['elemento_descripcion'] ?? ''));
                agregarMatrizPunto($map, $iid, (int)($row['punto_id'] ?? 0), (string)($row['punto_codigo'] ?? ''), (string)($row['punto_nombre'] ?? ''));
            }
        }
    }

     
     
    if (existeTabla($db, 'acreditacion_elemento_punto')) {
        $elementoIds = [];
        foreach ($map as $m) {
            foreach (array_keys($m['elementos'] ?? []) as $eid) { $elementoIds[(int)$eid] = (int)$eid; }
        }
        if (!empty($elementoIds)) {
            $eidSql = implode(',', array_values($elementoIds));
            $sql = "SELECT
                        ep.elemento_id,
                        pv.id AS punto_id,
                        pv.codigo AS punto_codigo,
                        pv.nombre AS punto_nombre
                    FROM acreditacion_elemento_punto ep
                    INNER JOIN acreditacion_puntos_verificacion pv ON pv.id = ep.punto_verificacion_id
                    WHERE ep.aplica = 1 AND ep.elemento_id IN ($eidSql)
                    ORDER BY pv.orden_visual ASC, pv.id ASC";
            if ($res = $db->query($sql)) {
                $puntosPorElemento = [];
                while ($row = $res->fetch_assoc()) {
                    $eid = (int)($row['elemento_id'] ?? 0);
                    if ($eid <= 0) { continue; }
                    $puntosPorElemento[$eid][] = $row;
                }
                foreach ($map as $iid => $m) {
                    foreach (array_keys($m['elementos'] ?? []) as $eid) {
                        foreach ($puntosPorElemento[(int)$eid] ?? [] as $pv) {
                            agregarMatrizPunto($map, (int)$iid, (int)($pv['punto_id'] ?? 0), (string)($pv['punto_codigo'] ?? ''), (string)($pv['punto_nombre'] ?? ''));
                        }
                    }
                }
            }
        }
    }

    return $map;
}

function renderMatrizResumen(array $matriz, bool $compacta = true): string
{
    $caracteristicas = $matriz['caracteristicas'] ?? [];
    $elementos = $matriz['elementos'] ?? [];
    $puntos = $matriz['puntos'] ?? [];

    if (empty($caracteristicas) && empty($elementos) && empty($puntos)) {
        return '<div class="matrix-empty"><i class="bi bi-diagram-2 me-1"></i>Sin vínculo BD</div>';
    }

    ob_start();
    ?>
    <div class="matrix-summary">
        <?php if (!empty($caracteristicas)): ?>
            <div class="matrix-line">
                <span class="matrix-label"><i class="bi bi-diagram-3"></i> Característica</span>
                <div class="matrix-tags">
                    <?php foreach ($caracteristicas as $c): ?>
                        <span class="matrix-tag matrix-tag-blue" title="<?= h(trim(($c['codigo'] ?? '').' · '.($c['nombre'] ?? ''))) ?>"><?= h($c['codigo'] ?: cortarTexto($c['nombre'] ?? '', 18)) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($elementos)): ?>
            <div class="matrix-line">
                <span class="matrix-label"><i class="bi bi-check2-square"></i> Elemento medible</span>
                <div class="matrix-text-list">
                    <?php $contador = 0; foreach ($elementos as $e): $contador++; ?>
                        <?php if ($compacta && $contador > 2): ?>
                            <span class="matrix-more">+<?= count($elementos) - 2 ?> EM más</span>
                            <?php break; ?>
                        <?php endif; ?>
                        <div class="matrix-text" title="<?= h($e['descripcion'] ?? '') ?>">
                            <?= h(($e['codigo'] ? $e['codigo'].' · ' : '') . cortarTexto($e['descripcion'] ?? '', $compacta ? 74 : 160)) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($puntos)): ?>
            <div class="matrix-line">
                <span class="matrix-label"><i class="bi bi-geo-alt"></i> Punto(s)</span>
                <div class="matrix-tags">
                    <?php $contador = 0; foreach ($puntos as $pv): $contador++; ?>
                        <?php if ($compacta && $contador > 5): ?>
                            <span class="matrix-tag matrix-tag-more">+<?= count($puntos) - 5 ?> más</span>
                            <?php break; ?>
                        <?php endif; ?>
                        <span class="matrix-tag" title="<?= h(trim(($pv['codigo'] ?? '').' · '.($pv['nombre'] ?? ''))) ?>"><?= h(cortarTexto($pv['nombre'] ?: $pv['codigo'], 26)) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}


function fechaChile(?string $fecha): string
{
    if (empty($fecha)) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y', $ts) : '-';
}

function fechaHoraChile(?string $fecha): string
{
    if (empty($fecha)) { return '-'; }
    $ts = strtotime($fecha);
    return $ts ? date('d-m-Y H:i', $ts) : '-';
}

function mesNombre(int $mes): string
{
    $m = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
    return $m[$mes] ?? '-';
}

function existeTabla(mysqli $db, string $tabla): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla)) { return false; }
    $tablaEsc = $db->real_escape_string($tabla);
    $res = $db->query("SHOW TABLES LIKE '{$tablaEsc}'");
    return $res && $res->num_rows > 0;
}

function columnasTabla(mysqli $db, string $tabla): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !existeTabla($db, $tabla)) { return []; }
    $cols = [];
    $res = $db->query("SHOW COLUMNS FROM `{$tabla}`");
    if ($res) {
        while ($row = $res->fetch_assoc()) { $cols[] = $row['Field']; }
    }
    return $cols;
}

function existeColumna(mysqli $db, string $tabla, string $col): bool
{
    return in_array($col, columnasTabla($db, $tabla), true);
}

function columnaDisponible(mysqli $db, string $tabla, array $posibles): ?string
{
    $cols = columnasTabla($db, $tabla);
    foreach ($posibles as $c) {
        if (in_array($c, $cols, true)) { return $c; }
    }
    return null;
}

function bindParams(mysqli_stmt $stmt, string $types, array $params): bool
{
    if ($types === '') { return true; }
    $refs = [];
    foreach ($params as $k => $v) { $refs[$k] = &$params[$k]; }
    return $stmt->bind_param($types, ...$refs);
}

if (!function_exists('usuarioTienePermiso')) {
    function usuarioTienePermiso($menu_item, $componente = null): bool
    {
        $menu_permissions = $_SESSION['menu_permissions'] ?? [];
        if ($componente !== null) {
            return isset($menu_permissions[$menu_item]) && in_array($componente, (array)$menu_permissions[$menu_item], true);
        }
        return isset($menu_permissions[$menu_item]);
    }
}

function tienePermisoAcreditacion(?string $componente = null): bool
{
    $modulos = ['Acreditación', 'Acreditacion', 'Acreditación APS', 'Acreditacion APS'];
    foreach ($modulos as $modulo) {
        if ($componente === null && usuarioTienePermiso($modulo)) { return true; }
        if ($componente !== null && usuarioTienePermiso($modulo, $componente)) { return true; }
    }
    return false;
}

function obtenerEstablecimientosSistema(mysqli $db): array
{
    $tabla = existeTabla($db, 'establecimientos') ? 'establecimientos' : (existeTabla($db, 'establecimiento') ? 'establecimiento' : '');
    if ($tabla === '') { return []; }

    $idCol = columnaDisponible($db, $tabla, ['id','id_establecimiento','establecimiento_id']);
    $nombreCol = columnaDisponible($db, $tabla, ['nombre','establecimiento','nombre_establecimiento','descripcion','titulo']);
    $estadoCol = columnaDisponible($db, $tabla, ['estado','activo']);
    if (!$idCol || !$nombreCol) { return []; }

    $where = '';
    if ($estadoCol) {
        $where = "WHERE (`$estadoCol` = 1 OR `$estadoCol` = '1' OR LOWER(`$estadoCol`) IN ('activo','activa','habilitado','habilitada'))";
    }

    $out = [];
    $sql = "SELECT `$idCol` AS id, `$nombreCol` AS nombre FROM `$tabla` $where ORDER BY `$nombreCol` ASC";
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) { $out[(int)$row['id']] = $row['nombre']; }
    }
    return $out;
}

function obtenerUsuariosSistema(mysqli $db): array
{
    if (!existeTabla($db, 'usuarios')) { return []; }
    $idCol = columnaDisponible($db, 'usuarios', ['id','id_usuario','usuario_id']);
    if (!$idCol) { return []; }

    $nombreCuentaCol = columnaDisponible($db, 'usuarios', ['nombre_cuenta','nombre','usuario']);
    $nombresCol = columnaDisponible($db, 'usuarios', ['nombres']);
    $apellidosCol = columnaDisponible($db, 'usuarios', ['apellidos']);
    $estadoCol = columnaDisponible($db, 'usuarios', ['estado','activo']);

    $nombreExpr = $nombreCuentaCol ? "`$nombreCuentaCol`" : "CAST(`$idCol` AS CHAR)";
    if ($nombresCol && $apellidosCol) {
        $nombreExpr = "TRIM(CONCAT(COALESCE(`$nombresCol`,''),' ',COALESCE(`$apellidosCol`,'')))";
    }

    $where = '';
    if ($estadoCol) {
        $where = "WHERE (`$estadoCol` = 1 OR `$estadoCol` = '1' OR LOWER(`$estadoCol`) IN ('activo','activa','habilitado','habilitada'))";
    }

    $out = [];
    $sql = "SELECT `$idCol` AS id, $nombreExpr AS nombre FROM usuarios $where ORDER BY nombre ASC LIMIT 5000";
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) { $out[(int)$row['id']] = $row['nombre']; }
    }
    return $out;
}


function obtenerUsuariosDetalleSistema(mysqli $db): array
{
    if (!existeTabla($db, 'usuarios')) { return []; }
    $idCol = columnaDisponible($db, 'usuarios', ['id_usuario','id','usuario_id','user_id']);
    if (!$idCol) { return []; }

    $nombreCompletoCol = columnaDisponible($db, 'usuarios', ['nombre_completo','nombrecompleto','full_name']);
    $nombresCol = columnaDisponible($db, 'usuarios', ['nombres','nombre']);
    $apellidoPaternoCol = columnaDisponible($db, 'usuarios', ['apellido_paterno','apellidopaterno','paterno']);
    $apellidoMaternoCol = columnaDisponible($db, 'usuarios', ['apellido_materno','apellidomaterno','materno']);
    $apellidosCol = columnaDisponible($db, 'usuarios', ['apellidos','apellido']);
    $cuentaCol = columnaDisponible($db, 'usuarios', ['login','usuario','nombre_usuario','username','email','correo']);
     
     
     
    $rutCol = columnaDisponible($db, 'usuarios', ['usuario','run','RUN','rut','RUT','rut_usuario','run_usuario','login']);
    $cargoCol = columnaDisponible($db, 'usuarios', ['cargo','profesion','perfil','rol','funcion']);
    $estadoCol = columnaDisponible($db, 'usuarios', ['estado','activo']);

    if ($nombreCompletoCol) {
        $nombreExpr = "COALESCE(`$nombreCompletoCol`,'')";
    } else {
        $partes = [];
        if ($nombresCol) { $partes[] = "COALESCE(`$nombresCol`,'')"; }
        if ($apellidoPaternoCol) { $partes[] = "COALESCE(`$apellidoPaternoCol`,'')"; }
        if ($apellidoMaternoCol) { $partes[] = "COALESCE(`$apellidoMaternoCol`,'')"; }
        if (!$apellidoPaternoCol && !$apellidoMaternoCol && $apellidosCol) { $partes[] = "COALESCE(`$apellidosCol`,'')"; }
        if ($partes) {
            $nombreExpr = 'TRIM(CONCAT_WS(\' \','.implode(',', $partes).'))';
        } elseif ($cuentaCol) {
            $nombreExpr = "COALESCE(`$cuentaCol`,'')";
        } else {
            $nombreExpr = "CAST(`$idCol` AS CHAR)";
        }
    }

    $rutExpr = $rutCol ? "COALESCE(`$rutCol`,'')" : "''";
    $cargoExpr = $cargoCol ? "COALESCE(`$cargoCol`,'')" : "''";

    $where = '';
    if ($estadoCol) {
        $where = "WHERE (`$estadoCol` = 1 OR `$estadoCol` = '1' OR LOWER(`$estadoCol`) IN ('activo','activa','habilitado','habilitada'))";
    }

    $out = [];
    $sql = "SELECT `$idCol` AS id, $nombreExpr AS nombre, $rutExpr AS rut, $cargoExpr AS cargo FROM usuarios $where ORDER BY nombre ASC LIMIT 10000";
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) { continue; }
            $nombre = trim((string)($row['nombre'] ?? ''));
            $rut = trim((string)($row['rut'] ?? ''));
            $cargo = trim((string)($row['cargo'] ?? ''));
            $out[$id] = [
                'id' => $id,
                'nombre' => $nombre !== '' ? $nombre : ('Usuario '.$id),
                'rut' => $rut,
                'cargo' => $cargo,
            ];
        }
    }
    return $out;
}

function usuariosNombresDesdeDetalle(array $usuariosDetalle): array
{
    $out = [];
    foreach ($usuariosDetalle as $id => $u) {
        $out[(int)$id] = (string)($u['nombre'] ?? ('Usuario '.$id));
    }
    return $out;
}

function primerEnteroAplicacion(array $a, array $campos): int
{
    foreach ($campos as $campo) {
        if (isset($a[$campo]) && is_numeric($a[$campo]) && (int)$a[$campo] > 0) {
            return (int)$a[$campo];
        }
    }
    return 0;
}

function completarFuncionarioDesdeUsuario(array $a, array $usuariosDetalle): array
{
    $nombre = trim((string)($a['funcionario_observado_nombre'] ?? ''));
    $rut = trim((string)($a['funcionario_observado_rut'] ?? ''));
    $cargo = trim((string)($a['funcionario_observado_cargo'] ?? ''));

     
     
    $idUsuario = primerEnteroAplicacion($a, [
        'funcionario_observado_usuario_id',
        'usuario_destinatario_id',
        'usuario_destinatario_id_asig',
        'asignado_a_usuario_id_asig',
        'aplicado_por',
        'usuario_id',
        'id_usuario',
        'evaluado_id',
        'funcionario_id',
        'responsable_calidad_id',
        'evaluador_id'
    ]);

    if ($idUsuario > 0 && isset($usuariosDetalle[$idUsuario])) {
        $u = $usuariosDetalle[$idUsuario];
        if ($nombre === '' || $nombre === '-' || strtolower($nombre) === 'sin nombre') {
            $nombre = trim((string)($u['nombre'] ?? ''));
        }
        if ($rut === '' || $rut === '-' || strtolower($rut) === 'sin rut') {
            $rut = trim((string)($u['rut'] ?? ''));
        }
        if ($cargo === '' || $cargo === '-') {
            $cargo = trim((string)($u['cargo'] ?? ''));
        }
    }

    $a['funcionario_usuario_id_resuelto'] = $idUsuario;
    $a['funcionario_observado_nombre'] = $nombre !== '' ? $nombre : 'Usuario no identificado';
    $a['funcionario_observado_rut'] = $rut !== '' ? $rut : 'Sin RUT';
    $a['funcionario_observado_cargo'] = $cargo;
    return $a;
}

function completarFuncionariosAplicaciones(array $aplicaciones, array $usuariosDetalle): array
{
    foreach ($aplicaciones as $k => $a) {
        $aplicaciones[$k] = completarFuncionarioDesdeUsuario($a, $usuariosDetalle);
    }
    return $aplicaciones;
}

function filtrarAplicacionesPorTexto(array $aplicaciones, string $q): array
{
    $q = mb_strtolower(trim($q), 'UTF-8');
    if ($q === '') { return $aplicaciones; }
    $out = [];
    foreach ($aplicaciones as $a) {
        $texto = mb_strtolower(implode(' ', [
            (string)($a['funcionario_observado_nombre'] ?? ''),
            (string)($a['funcionario_observado_rut'] ?? ''),
            (string)($a['funcionario_observado_cargo'] ?? ''),
            (string)($a['unidad_evaluada'] ?? ''),
            (string)($a['instrumento_nombre'] ?? ''),
            (string)($a['instrumento_codigo'] ?? ''),
            (string)($a['modalidad_pauta'] ?? ''),
            (string)($a['tipo_instrumento'] ?? ''),
        ]), 'UTF-8');
        if (strpos($texto, $q) !== false) { $out[] = $a; }
    }
    return $out;
}

function badgeResultado($cumple, $porcentaje): string
{
    if ($cumple === null || $porcentaje === null) {
        return '<span class="chip chip-gray">Sin resultado</span>';
    }
    $porc = number_format((float)$porcentaje, 1, ',', '.');
    if ((int)$cumple === 1) {
        return '<span class="chip chip-green"><i class="bi bi-check-circle me-1"></i>Cumple '.$porc.'%</span>';
    }
    return '<span class="chip chip-red"><i class="bi bi-x-circle me-1"></i>No cumple '.$porc.'%</span>';
}

function chipFirma(bool $firmada): string
{
    return $firmada
        ? '<span class="chip chip-green"><i class="bi bi-pen me-1"></i>Firmada</span>'
        : '<span class="chip chip-yellow"><i class="bi bi-pen me-1"></i>Sin firma</span>';
}

function esInstrumentoCertificableAplicado(array $a): bool
{
    $texto = strtolower(trim(implode(' ', [
        (string)($a['tipo_instrumento'] ?? ''),
        (string)($a['modalidad_pauta'] ?? ''),
        (string)($a['modalidad'] ?? ''),
        (string)($a['tipo_asignacion'] ?? ''),
        (string)($a['instrumento_nombre'] ?? ''),
        (string)($a['instrumento_codigo'] ?? ''),
    ])));
    foreach (['induccion','inducción','lms','curso','evaluacion','evaluación','formulario'] as $needle) {
        if ($needle !== '' && strpos($texto, $needle) !== false) { return true; }
    }
    return false;
}

function materialUrlVisible(array $m): string
{
    foreach (['archivo_path','url','ruta','archivo','link'] as $c) {
        if (isset($m[$c]) && trim((string)$m[$c]) !== '') { return trim((string)$m[$c]); }
    }
    return '';
}

function obtenerMaterialesInstrumentosAplicados(mysqli $db, array $instrumentoIds): array
{
    $ids = [];
    foreach ($instrumentoIds as $id) {
        $id = (int)$id;
        if ($id > 0) { $ids[$id] = $id; }
    }
    if (empty($ids) || !existeTabla($db, 'acreditacion_lms_materiales')) { return []; }

    $idSql = implode(',', array_values($ids));
    $whereActivo = existeColumna($db, 'acreditacion_lms_materiales', 'activo') ? " AND COALESCE(activo,1)=1" : '';
    $orden = existeColumna($db, 'acreditacion_lms_materiales', 'orden') ? 'orden ASC,' : '';
    $sql = "SELECT * FROM acreditacion_lms_materiales WHERE instrumento_id IN ({$idSql}) {$whereActivo} ORDER BY instrumento_id ASC, {$orden} id ASC";
    $out = [];
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $iid = (int)($row['instrumento_id'] ?? 0);
            if ($iid > 0) { $out[$iid][] = $row; }
        }
    }
    return $out;
}

function resumenMaterialesTexto(array $materiales): string
{
    if (empty($materiales)) { return 'Sin material de apoyo'; }
    $partes = [];
    foreach ($materiales as $m) {
        $titulo = trim((string)($m['titulo'] ?? $m['nombre'] ?? 'Material de apoyo'));
        $tipo = trim((string)($m['tipo_material'] ?? $m['tipo'] ?? ''));
        $url = materialUrlVisible($m);
        $txt = $titulo;
        if ($tipo !== '') { $txt .= ' ['.$tipo.']'; }
        if ($url !== '') { $txt .= ' - '.$url; }
        $partes[] = $txt;
    }
    return implode(' | ', $partes);
}
function materialTituloVisible(array $m, int $idx=0): string
{
    $titulo = trim((string)($m['titulo'] ?? $m['nombre'] ?? $m['descripcion_corta'] ?? ''));
    return $titulo !== '' ? $titulo : 'Material de apoyo '.($idx + 1);
}

function materialTipoVisible(array $m): string
{
    $tipo = trim((string)($m['tipo_material'] ?? $m['tipo'] ?? ''));
    if ($tipo !== '') { return $tipo; }
    $url = materialUrlVisible($m);
    $ext = strtolower(pathinfo((string)(parse_url($url, PHP_URL_PATH) ?: $url), PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg','jpeg','png','webp','gif'], true)) { return 'imagen'; }
    if (in_array($ext, ['mp4','webm','mov','m4v'], true)) { return 'video'; }
    if ($ext === 'pdf') { return 'pdf'; }
    return $ext !== '' ? $ext : 'archivo';
}

function materialEsImagen(array $m): bool
{
    $url = materialUrlVisible($m);
    $ext = strtolower(pathinfo((string)(parse_url($url, PHP_URL_PATH) ?: $url), PATHINFO_EXTENSION));
    $tipo = strtolower(materialTipoVisible($m));
    return $url !== '' && ($tipo === 'imagen' || in_array($ext, ['jpg','jpeg','png','webp','gif'], true));
}

function materialEsVideo(array $m): bool
{
    $url = materialUrlVisible($m);
    $ext = strtolower(pathinfo((string)(parse_url($url, PHP_URL_PATH) ?: $url), PATHINFO_EXTENSION));
    $tipo = strtolower(materialTipoVisible($m));
    return $url !== '' && ($tipo === 'video' || in_array($ext, ['mp4','webm','mov','m4v'], true));
}


function obtenerItemsInstrumentosExcel(mysqli $db, array $instrumentoIds): array
{
    $ids = [];
    foreach ($instrumentoIds as $id) {
        $id = (int)$id;
        if ($id > 0) { $ids[$id] = $id; }
    }
    if (empty($ids) || !existeTabla($db, 'acreditacion_observacion_items')) { return []; }
    $idSql = implode(',', array_values($ids));
    $whereActivo = existeColumna($db, 'acreditacion_observacion_items', 'activo') ? " AND COALESCE(activo,1)=1" : '';
    $sql = "SELECT * FROM acreditacion_observacion_items WHERE instrumento_id IN ({$idSql}) {$whereActivo} ORDER BY instrumento_id ASC, COALESCE(orden,9999) ASC, id ASC";
    $out = [];
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $iid = (int)($row['instrumento_id'] ?? 0);
            if ($iid > 0) { $out[$iid][] = $row; }
        }
    }
    return $out;
}

function obtenerOpcionesItemsExcel(mysqli $db, array $itemIds): array
{
    $ids = [];
    foreach ($itemIds as $id) {
        $id = (int)$id;
        if ($id > 0) { $ids[$id] = $id; }
    }
    if (empty($ids) || !existeTabla($db, 'acreditacion_observacion_item_opciones')) { return []; }
    $idSql = implode(',', array_values($ids));
    $whereActivo = existeColumna($db, 'acreditacion_observacion_item_opciones', 'activo') ? " AND COALESCE(activo,1)=1" : '';
    $sql = "SELECT * FROM acreditacion_observacion_item_opciones WHERE item_id IN ({$idSql}) {$whereActivo} ORDER BY item_id ASC, COALESCE(orden,9999) ASC, id ASC";
    $out = [];
    if ($res = $db->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $iid = (int)($row['item_id'] ?? 0);
            if ($iid > 0) { $out[$iid][] = $row; }
        }
    }
    return $out;
}

function obtenerRespuestasAplicacionesExcel(mysqli $db, array $appIds): array
{
    $ids = [];
    foreach ($appIds as $id) {
        $id = (int)$id;
        if ($id > 0) { $ids[$id] = $id; }
    }
    if (empty($ids)) { return []; }
    $idSql = implode(',', array_values($ids));
    $out = [];

    if (existeTabla($db, 'acreditacion_lms_respuestas_detalle')) {
        $sql = "SELECT r.aplicacion_id, r.item_id, r.opcion_id, r.respuesta_texto, r.es_correcta, r.puntaje_obtenido,
                       op.texto_opcion
                FROM acreditacion_lms_respuestas_detalle r
                LEFT JOIN acreditacion_observacion_item_opciones op ON op.id = r.opcion_id
                WHERE r.aplicacion_id IN ({$idSql})
                ORDER BY r.aplicacion_id ASC, r.item_id ASC, r.id ASC";
        if ($res = $db->query($sql)) {
            while ($row = $res->fetch_assoc()) {
                $appId = (int)($row['aplicacion_id'] ?? 0);
                $itemId = (int)($row['item_id'] ?? 0);
                if ($appId <= 0 || $itemId <= 0) { continue; }
                $out[$appId][$itemId][] = $row;
            }
        }
    }

    if (existeTabla($db, 'acreditacion_observacion_respuestas')) {
        $cols = columnasTabla($db, 'acreditacion_observacion_respuestas');
        $respuestaCol = in_array('respuesta', $cols, true) ? 'respuesta' : (in_array('respuesta_texto', $cols, true) ? 'respuesta_texto' : '');
        $observacionCol = in_array('observacion', $cols, true) ? 'observacion' : (in_array('observacion_item', $cols, true) ? 'observacion_item' : '');
        $puntajeCol = in_array('puntaje_obtenido', $cols, true) ? 'puntaje_obtenido' : '';
        $selectRespuesta = $respuestaCol ? "`{$respuestaCol}` AS respuesta" : "'' AS respuesta";
        $selectObservacion = $observacionCol ? "`{$observacionCol}` AS observacion" : "'' AS observacion";
        $selectPuntaje = $puntajeCol ? "`{$puntajeCol}` AS puntaje_obtenido" : "0 AS puntaje_obtenido";
        if (in_array('aplicacion_id', $cols, true) && in_array('item_id', $cols, true)) {
            $sql = "SELECT aplicacion_id, item_id, {$selectRespuesta}, {$selectObservacion}, {$selectPuntaje}
                    FROM acreditacion_observacion_respuestas
                    WHERE aplicacion_id IN ({$idSql})
                    ORDER BY aplicacion_id ASC, item_id ASC";
            if ($res = $db->query($sql)) {
                while ($row = $res->fetch_assoc()) {
                    $appId = (int)($row['aplicacion_id'] ?? 0);
                    $itemId = (int)($row['item_id'] ?? 0);
                    if ($appId <= 0 || $itemId <= 0) { continue; }
                     
                    if (empty($out[$appId][$itemId])) { $out[$appId][$itemId][] = $row; }
                }
            }
        }
    }
    return $out;
}

function textoRespuestaExcel(array $respuestasItem): string
{
    if (empty($respuestasItem)) { return ''; }
    $partes = [];
    foreach ($respuestasItem as $r) {
        $opcion = trim((string)($r['texto_opcion'] ?? ''));
        $texto = trim((string)($r['respuesta_texto'] ?? $r['respuesta'] ?? ''));
        $obs = trim((string)($r['observacion'] ?? ''));
        if ($opcion !== '') { $partes[] = $opcion; }
        elseif ($texto !== '') { $partes[] = $texto; }
        if ($obs !== '') { $partes[] = 'Obs: '.$obs; }
    }
    $partes = array_values(array_unique(array_filter($partes, fn($v) => trim((string)$v) !== '')));
    return implode(' | ', $partes);
}

function textoRespuestaCorrectaExcel(array $opciones): string
{
    $correctas = [];
    foreach ($opciones as $op) {
        if (!empty($op['es_correcta'])) { $correctas[] = (string)($op['texto_opcion'] ?? ''); }
    }
    return implode(' | ', array_filter($correctas));
}

function salidaExcelHtml(string $nombreArchivo, string $html): void
{
    if (ob_get_length()) { @ob_end_clean(); }
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$nombreArchivo.'"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo "\xEF\xBB\xBF";
    echo $html;
    exit();
}

function exportarAplicacionesExcel(mysqli $db, array $aplicaciones, array $establecimientos, array $usuarios, array $materialesPorInstrumento, string $nombreBase='pautas_aplicadas'): void
{
    $instrumentoIds = [];
    $appIds = [];
    foreach ($aplicaciones as $a) {
        $iid = (int)($a['instrumento_id'] ?? 0);
        $aid = (int)($a['id'] ?? 0);
        if ($iid > 0) { $instrumentoIds[$iid] = $iid; }
        if ($aid > 0) { $appIds[$aid] = $aid; }
    }
    $itemsPorInstrumento = obtenerItemsInstrumentosExcel($db, $instrumentoIds);
    $itemIds = [];
    foreach ($itemsPorInstrumento as $items) {
        foreach ($items as $it) { $itemIds[(int)$it['id']] = (int)$it['id']; }
    }
    $opcionesPorItem = obtenerOpcionesItemsExcel($db, $itemIds);
    $respuestas = obtenerRespuestasAplicacionesExcel($db, $appIds);

     
    $columnasItems = [];
    foreach ($itemsPorInstrumento as $iid => $items) {
        $codigo = '';
        foreach ($aplicaciones as $a) {
            if ((int)($a['instrumento_id'] ?? 0) === (int)$iid) { $codigo = (string)($a['instrumento_codigo'] ?? ''); break; }
        }
        foreach ($items as $idx => $it) {
            $itemId = (int)($it['id'] ?? 0);
            if ($itemId <= 0) { continue; }
            $label = trim(($codigo !== '' ? $codigo.' - ' : '').($it['criterio'] ?? ('Pregunta '.($idx+1))));
            $columnasItems[$itemId] = cortarTexto($label, 120);
        }
    }

    ob_start();
    ?>
    <html><head><meta charset="utf-8"><style>
        table{border-collapse:collapse;font-family:Arial,sans-serif;font-size:11px}
        th{background:#003e7a;color:#fff;font-weight:bold;border:1px solid #8aa8c8;padding:6px;text-align:left;vertical-align:top}
        td{border:1px solid #cbd5e1;padding:5px;vertical-align:top;mso-number-format:'\@'}
        .ok{background:#e8f5e9}.bad{background:#ffebee}.head{background:#ffcc00;color:#0f172a;font-weight:bold}
    </style></head><body>
    <table>
        <tr><th colspan="<?= 21 + count($columnasItems) ?>" class="head">PAUTAS / INDUCCIONES APLICADAS - RESPUESTAS POR FUNCIONARIO</th></tr>
        <tr>
            <th>Marca temporal cierre</th>
            <th>Fecha aplicación</th>
            <th>Mes</th>
            <th>Año</th>
            <th>Establecimiento</th>
            <th>Código pauta/inducción</th>
            <th>Nombre pauta/inducción</th>
            <th>Tipo</th>
            <th>Versión</th>
            <th>Fecha inicio pauta/asignación</th>
            <th>Fecha límite pauta/asignación</th>
            <th>Funcionario observado/evaluado</th>
            <th>RUT funcionario</th>
            <th>Cargo</th>
            <th>Unidad</th>
            <th>Evaluador</th>
            <th>Responsable calidad</th>
            <th>Tuvo material de apoyo</th>
            <th>Material de apoyo utilizado/cargado</th>
            <th>Porcentaje cumplimiento</th>
            <th>Resultado</th>
            <?php foreach ($columnasItems as $label): ?><th><?= h($label) ?></th><?php endforeach; ?>
        </tr>
        <?php foreach ($aplicaciones as $a): ?>
            <?php
                $aid = (int)($a['id'] ?? 0);
                $iid = (int)($a['instrumento_id'] ?? 0);
                $estNombre = $establecimientos[(int)($a['establecimiento_id'] ?? 0)] ?? 'Establecimiento no disponible';
                $evalNombre = $usuarios[(int)($a['evaluador_id'] ?? 0)] ?? '-';
                $respNombre = $usuarios[(int)($a['responsable_calidad_id'] ?? 0)] ?? '-';
                $cerradaFecha = $a['bloqueada_fecha'] ?? ($a['fecha_finalizacion'] ?? ($a['updated_at'] ?? ($a['created_at'] ?? null)));
                $materiales = $materialesPorInstrumento[$iid] ?? [];
                $materialTxt = resumenMaterialesTexto($materiales);
                $resultado = ($a['cumple_umbral'] === null) ? 'Sin resultado' : (((int)$a['cumple_umbral'] === 1) ? 'Cumple' : 'No cumple');
            ?>
            <tr>
                <td><?= h(fechaHoraChile($cerradaFecha)) ?></td>
                <td><?= h(fechaChile($a['fecha_observacion'] ?? null)) ?></td>
                <td><?= h(mesNombre((int)($a['mes_evaluacion'] ?? 0))) ?></td>
                <td><?= h((string)($a['anio_evaluacion'] ?? '')) ?></td>
                <td><?= h($estNombre) ?></td>
                <td><?= h($a['instrumento_codigo'] ?? '') ?></td>
                <td><?= h($a['instrumento_nombre'] ?? '') ?></td>
                <td><?= h($a['tipo_instrumento'] ?? '') ?></td>
                <td><?= h(versionPautaAplicada($a)) ?></td>
                <td><?= h(fechaChile($a['asignacion_fecha_inicio'] ?? null)) ?></td>
                <td><?= h(fechaChile($a['asignacion_fecha_limite'] ?? null)) ?></td>
                <td><?= h($a['funcionario_observado_nombre'] ?? '') ?></td>
                <td><?= h($a['funcionario_observado_rut'] ?? '') ?></td>
                <td><?= h($a['funcionario_observado_cargo'] ?? '') ?></td>
                <td><?= h($a['unidad_evaluada'] ?? '') ?></td>
                <td><?= h($evalNombre) ?></td>
                <td><?= h($respNombre) ?></td>
                <td><?= empty($materiales) ? 'No' : 'Sí' ?></td>
                <td><?= h($materialTxt) ?></td>
                <td><?= h($a['porcentaje_cumplimiento'] !== null ? number_format((float)$a['porcentaje_cumplimiento'], 1, ',', '.') . '%' : '') ?></td>
                <td><?= h($resultado) ?></td>
                <?php foreach ($columnasItems as $itemId => $label): ?>
                    <?php
                        $valor = '';
                         
                        foreach ($itemsPorInstrumento[$iid] ?? [] as $itLocal) {
                            if ((int)($itLocal['id'] ?? 0) === (int)$itemId) { $valor = textoRespuestaExcel($respuestas[$aid][$itemId] ?? []); break; }
                        }
                    ?>
                    <td><?= h($valor) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>
    </body></html>
    <?php
    $html = ob_get_clean();
    salidaExcelHtml(normalizarArchivo($nombreBase).'_'.date('Ymd_His').'.xls', $html);
}

function paginaActual(): string
{
    return basename($_SERVER['PHP_SELF'] ?? 'AcreditacionPautasAplicadas.php');
}

$usuarioId = (int)($_SESSION['id_usuario'] ?? 0);
$rolSesion = (int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? ($_SESSION['usuario']['tipos_roles'] ?? 0));
$rolNombre = strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? ($_SESSION['usuario']['rol'] ?? '')));
$esAdmin = ($rolSesion === 1) || strpos($rolNombre, 'admin') !== false || strpos($rolNombre, 'super') !== false;

$puedeVer = $esAdmin
    || tienePermisoAcreditacion()
    || tienePermisoAcreditacion('Seguimiento Pautas')
    || tienePermisoAcreditacion('Pautas Aplicadas')
    || tienePermisoAcreditacion('Ver Pautas Aplicadas')
    || tienePermisoAcreditacion('Ver Aplicaciones Pautas')
    || tienePermisoAcreditacion('Aplicar Pautas')
    || tienePermisoAcreditacion('Pautas de Observación');

 
 
$puedePDF = $puedeVer
    || tienePermisoAcreditacion('Generar PDF Pautas')
    || tienePermisoAcreditacion('Descargar PDF Pautas');

if (!$puedeVer) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}

if (!existeTabla($dbAcreditacion, 'acreditacion_observacion_aplicaciones') || !existeTabla($dbAcreditacion, 'acreditacion_observacion_instrumentos')) {
    die('Faltan tablas de acreditación.');
}

$establecimientos = obtenerEstablecimientosSistema($dbPrincipal);
$usuariosDetalle = obtenerUsuariosDetalleSistema($dbPrincipal);
$usuarios = usuariosNombresDesdeDetalle($usuariosDetalle);
if (empty($usuarios)) { $usuarios = obtenerUsuariosSistema($dbPrincipal); }

$instrumentos = [];
$resInst = $dbAcreditacion->query("SELECT id, codigo, nombre, estado, tipo_instrumento, umbral_porcentaje FROM acreditacion_observacion_instrumentos ORDER BY codigo ASC, nombre ASC");
if ($resInst) {
    while ($r = $resInst->fetch_assoc()) { $instrumentos[(int)$r['id']] = $r; }
}

$fInstrumento = entero($_GET['instrumento_id'] ?? 0);
$fEst = entero($_GET['establecimiento_id'] ?? 0);
$fMes = entero($_GET['mes'] ?? 0);
$fAnio = entero($_GET['anio'] ?? date('Y'));
$fResultado = limpiar($_GET['resultado'] ?? '');
$fQ = limpiar($_GET['q'] ?? '');

$tieneFirmaCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'firma_funcionario_data');
$tieneBloqueadaCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'bloqueada');
$tieneBloqueadaFechaCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'bloqueada_fecha');
$tieneFechaFinalizacionCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'fecha_finalizacion');
$tieneUpdatedCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'updated_at');
$tieneCreatedCol = existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'created_at');

$selectFirma = $tieneFirmaCol ? ", CASE WHEN a.firma_funcionario_data IS NOT NULL AND a.firma_funcionario_data <> '' THEN 1 ELSE 0 END AS tiene_firma" : ", 0 AS tiene_firma";
$selectBloqueada = $tieneBloqueadaCol ? ", a.bloqueada" : ", 0 AS bloqueada";
$selectBloqueada .= $tieneBloqueadaFechaCol ? ", a.bloqueada_fecha" : ", NULL AS bloqueada_fecha";
$selectBloqueada .= existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'bloqueada_por') ? ", a.bloqueada_por" : ", NULL AS bloqueada_por";

$orderParts = [];
if ($tieneBloqueadaFechaCol) { $orderParts[] = 'a.bloqueada_fecha'; }
if ($tieneFechaFinalizacionCol) { $orderParts[] = 'a.fecha_finalizacion'; }
if ($tieneUpdatedCol) { $orderParts[] = 'a.updated_at'; }
if ($tieneCreatedCol) { $orderParts[] = 'a.created_at'; }
$orderExpr = $orderParts ? 'COALESCE('.implode(',', $orderParts).')' : 'a.id';

$where = [];
$types = '';
$params = [];

 
if ($tieneBloqueadaCol) {
    $where[] = "(a.estado = 'finalizada' OR a.bloqueada = 1)";
} else {
    $where[] = "a.estado = 'finalizada'";
}

if ($fInstrumento > 0) { $where[] = 'a.instrumento_id = ?'; $types .= 'i'; $params[] = $fInstrumento; }
if ($fEst > 0) { $where[] = 'a.establecimiento_id = ?'; $types .= 'i'; $params[] = $fEst; }
if ($fMes > 0) { $where[] = 'a.mes_evaluacion = ?'; $types .= 'i'; $params[] = $fMes; }
if ($fAnio > 0) { $where[] = 'a.anio_evaluacion = ?'; $types .= 'i'; $params[] = $fAnio; }
if ($fResultado === 'cumple') { $where[] = 'a.cumple_umbral = 1'; }
if ($fResultado === 'no_cumple') { $where[] = 'a.cumple_umbral = 0'; }
if ($fResultado === 'sin_resultado') { $where[] = 'a.cumple_umbral IS NULL'; }
 
 
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$joinEv = existeTabla($dbAcreditacion, 'acreditacion_observacion_evidencias')
    ? "LEFT JOIN (
            SELECT aplicacion_id, COUNT(*) AS total_evidencias
            FROM acreditacion_observacion_evidencias
            GROUP BY aplicacion_id
        ) ev ON ev.aplicacion_id = a.id"
    : "LEFT JOIN (SELECT 0 AS aplicacion_id, 0 AS total_evidencias) ev ON ev.aplicacion_id = a.id";

$selectModalidadPauta = existeColumna($dbAcreditacion, 'acreditacion_observacion_instrumentos', 'modalidad_pauta')
    ? ", i.modalidad_pauta AS modalidad_pauta"
    : ", '' AS modalidad_pauta";

$colVersionInstrumento = columnaDisponible($dbAcreditacion, 'acreditacion_observacion_instrumentos', ['version','version_documento','version_pauta','version_instrumento','nro_version']);
$selectVersionInstrumento = $colVersionInstrumento
    ? ", i.`{$colVersionInstrumento}` AS instrumento_version"
    : ", NULL AS instrumento_version";

$joinAsignacion = '';
$selectAsignacion = ", NULL AS asignado_a_usuario_id_asig, NULL AS usuario_destinatario_id_asig, NULL AS asignacion_fecha_inicio, NULL AS asignacion_fecha_limite";
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_asignaciones') && existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'asignacion_id')) {
    $joinAsignacion = "LEFT JOIN acreditacion_observacion_asignaciones asig ON asig.id = a.asignacion_id";
    $selectAsignacion = '';
    $selectAsignacion .= existeColumna($dbAcreditacion, 'acreditacion_observacion_asignaciones', 'asignado_a_usuario_id')
        ? ", asig.asignado_a_usuario_id AS asignado_a_usuario_id_asig"
        : ", NULL AS asignado_a_usuario_id_asig";
    $selectAsignacion .= existeColumna($dbAcreditacion, 'acreditacion_observacion_asignaciones', 'usuario_destinatario_id')
        ? ", asig.usuario_destinatario_id AS usuario_destinatario_id_asig"
        : ", NULL AS usuario_destinatario_id_asig";
    $selectAsignacion .= existeColumna($dbAcreditacion, 'acreditacion_observacion_asignaciones', 'fecha_inicio')
        ? ", asig.fecha_inicio AS asignacion_fecha_inicio"
        : ", NULL AS asignacion_fecha_inicio";
    $selectAsignacion .= existeColumna($dbAcreditacion, 'acreditacion_observacion_asignaciones', 'fecha_limite')
        ? ", asig.fecha_limite AS asignacion_fecha_limite"
        : ", NULL AS asignacion_fecha_limite";
}


$sql = "SELECT a.*, i.codigo AS instrumento_codigo, i.nombre AS instrumento_nombre, i.umbral_porcentaje, i.tipo_instrumento
               $selectModalidadPauta
               $selectVersionInstrumento
               , COALESCE(ev.total_evidencias, 0) AS total_evidencias
               $selectFirma
               $selectBloqueada
               $selectAsignacion
        FROM acreditacion_observacion_aplicaciones a
        INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
        $joinAsignacion
        $joinEv
        $whereSql
        ORDER BY $orderExpr DESC, a.id DESC
        LIMIT 1000";

$aplicaciones = [];
$stmt = $dbAcreditacion->prepare($sql);
if ($stmt) {
    if ($types !== '') { bindParams($stmt, $types, $params); }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) { $aplicaciones[] = $r; }
    $stmt->close();
}

$aplicaciones = completarFuncionariosAplicaciones($aplicaciones, $usuariosDetalle);
$aplicaciones = filtrarAplicacionesPorTexto($aplicaciones, $fQ);

$instrumentoIdsAplicados = [];
foreach ($aplicaciones as $tmpApp) {
    $instrumentoIdsAplicados[(int)($tmpApp['instrumento_id'] ?? 0)] = (int)($tmpApp['instrumento_id'] ?? 0);
}
$matrizPorInstrumento = obtenerMatrizInstrumentosAplicados($dbAcreditacion, $instrumentoIdsAplicados);

$instrumentoIdsAplicados = [];
foreach ($aplicaciones as $appTmp) {
    $iidTmp = (int)($appTmp['instrumento_id'] ?? 0);
    if ($iidTmp > 0) { $instrumentoIdsAplicados[$iidTmp] = $iidTmp; }
}
$matrizInstrumentos = obtenerMatrizInstrumentosAplicados($dbAcreditacion, $instrumentoIdsAplicados);
$materialesPorInstrumento = obtenerMaterialesInstrumentosAplicados($dbAcreditacion, $instrumentoIdsAplicados);

if (limpiar($_GET['export'] ?? '') === 'excel') {
    exportarAplicacionesExcel($dbAcreditacion, $aplicaciones, $establecimientos, $usuarios, $materialesPorInstrumento, 'pautas_aplicadas_respuestas_funcionarios');
}

$kpi = [
    'total' => 0,
    'cumplen' => 0,
    'no_cumplen' => 0,
    'firmadas' => 0,
    'con_evidencia' => 0,
    'promedio' => 0,
];
$sumPorc = 0;
$conPorc = 0;
foreach ($aplicaciones as $a) {
    $kpi['total']++;
    if ($a['cumple_umbral'] !== null && (int)$a['cumple_umbral'] === 1) { $kpi['cumplen']++; }
    if ($a['cumple_umbral'] !== null && (int)$a['cumple_umbral'] === 0) { $kpi['no_cumplen']++; }
    if ((int)($a['tiene_firma'] ?? 0) === 1) { $kpi['firmadas']++; }
    if ((int)($a['total_evidencias'] ?? 0) > 0) { $kpi['con_evidencia']++; }
    if ($a['porcentaje_cumplimiento'] !== null) {
        $sumPorc += (float)$a['porcentaje_cumplimiento'];
        $conPorc++;
    }
}
$kpi['promedio'] = $conPorc > 0 ? round($sumPorc / $conPorc, 2) : 0;

$anios = [];
$anioRes = $dbAcreditacion->query("SELECT DISTINCT anio_evaluacion FROM acreditacion_observacion_aplicaciones ORDER BY anio_evaluacion DESC");
if ($anioRes) {
    while ($r = $anioRes->fetch_assoc()) { $anios[] = (int)$r['anio_evaluacion']; }
}
if (empty($anios)) { $anios[] = (int)date('Y'); }

$qsExport = $_GET;
$qsExport['export'] = 'excel';
$excelUrl = paginaActual() . '?' . http_build_query($qsExport);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Pautas aplicadas cerradas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{
            --bg:#f4f7fb;
            --card:#ffffff;
            --border:#dbe3ee;
            --navy:#163a6b;
            --blue:#2f5b8d;
            --gold:#e6c354;
            --green:#178f63;
            --red:#c94c4c;
            --muted:#64748b;
            --shadow:0 12px 28px rgba(15,23,42,.07);
            --radius:18px;
        }
        body{background:var(--bg);color:#0f172a}
        .page-shell{padding:1rem 1.25rem 2.4rem}
        .card-pro{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}
        .hero{border-top:4px solid var(--gold)}
        .section-label{font-size:.70rem;text-transform:uppercase;letter-spacing:.08rem;color:var(--muted);font-weight:900}
        .btn-round{border-radius:12px}
        .form-label{font-size:.74rem;font-weight:900;color:#26364f;margin-bottom:.25rem}
        .text-muted-2{color:#475569}
        .page-title{font-weight:950;letter-spacing:-.03em}
        .toolbar-actions .btn{min-height:38px}
        .dashboard-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:.8rem}
        .kpi-card{height:100%;overflow:hidden}
        .kpi-card .card-body{padding:.85rem .95rem}
        .kpi-label{font-size:.72rem;font-weight:900;color:#53657f}
        .kpi-val{font-size:1.35rem;font-weight:950;line-height:1;color:#0f172a}
        .kpi-icon{width:34px;height:34px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:#f1f5f9;color:var(--blue)}
        .filter-panel{position:sticky;top:1rem}
        .filter-panel .form-select,.filter-panel .form-control,.mobile-filter .form-select,.mobile-filter .form-control{min-height:42px}
        .search-hero{display:grid;grid-template-columns:1.6fr repeat(4,minmax(115px,.6fr)) auto auto;gap:.55rem;align-items:end}
        .chip{display:inline-flex;align-items:center;gap:.25rem;padding:.28rem .58rem;border-radius:999px;font-size:.72rem;font-weight:850;line-height:1.05;white-space:nowrap;border:1px solid transparent}
        .chip-blue{background:#eef6ff;color:#164b83;border-color:#cfe3ff}
        .chip-green{background:#eaf8f1;color:#0f7a50;border-color:#bcebd5}
        .chip-red{background:#fff0f0;color:#b4232f;border-color:#ffd2d2}
        .chip-yellow{background:#fff8db;color:#856404;border-color:#f2dfa0}
        .chip-info{background:#e9fbff;color:#087990;border-color:#b8effb}
        .chip-gray{background:#f1f5f9;color:#475569;border-color:#dbe3ee}
        .code-badge{display:inline-flex;align-items:center;max-width:100%;padding:.28rem .58rem;border-radius:10px;background:#eef6ff;color:#0b4a82;border:1px solid #cfe3ff;font-size:.70rem;font-weight:900;line-height:1.1;overflow:hidden;text-overflow:ellipsis}
        .doc-card{border:1px solid var(--border);border-radius:20px;background:#fff;box-shadow:0 10px 22px rgba(15,23,42,.045);overflow:hidden;transition:.15s ease}
        .doc-card:hover{border-color:#bfd4ef;box-shadow:0 14px 28px rgba(15,23,42,.075);transform:translateY(-1px)}
        .doc-card-header{display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;padding:1rem 1rem .75rem;border-bottom:1px solid #eef2f7;background:linear-gradient(90deg,#ffffff,#f8fbff)}
        .doc-title{font-weight:950;line-height:1.18;margin-top:.45rem;color:#0f172a;font-size:1rem}
        .doc-sub{font-size:.78rem;color:#64748b;margin-top:.25rem}
        .doc-card-body{padding:1rem}
        .doc-layout{display:grid;grid-template-columns:minmax(210px,1.05fr) minmax(245px,1.35fr) minmax(185px,.95fr) minmax(175px,.8fr) auto;gap:.9rem;align-items:stretch}
        .info-box{border:1px solid #edf1f7;background:#fbfdff;border-radius:16px;padding:.8rem;height:100%}
        .info-label{font-size:.67rem;text-transform:uppercase;letter-spacing:.07rem;font-weight:950;color:#64748b;margin-bottom:.3rem}
        .info-main{font-size:.92rem;font-weight:900;color:#0f172a;line-height:1.18}
        .info-sub{font-size:.78rem;color:#64748b;line-height:1.22;margin-top:.18rem}
        .matrix-box{border:1px solid #cfe3ff;background:linear-gradient(180deg,#f8fbff,#ffffff);border-radius:16px;padding:.78rem;height:100%}
        .matrix-empty{font-size:.78rem;color:#64748b;font-weight:800}
        .matrix-summary{display:grid;gap:.55rem}
        .matrix-line{display:grid;gap:.25rem}
        .matrix-label{font-size:.67rem;text-transform:uppercase;letter-spacing:.06rem;font-weight:950;color:#31567f;display:flex;align-items:center;gap:.25rem}
        .matrix-tags{display:flex;flex-wrap:wrap;gap:.28rem}
        .matrix-tag{display:inline-flex;align-items:center;padding:.22rem .48rem;border-radius:999px;background:#eef6ff;color:#164b83;border:1px solid #cfe3ff;font-size:.68rem;font-weight:850;max-width:100%;line-height:1.05}
        .matrix-tag-blue{background:#eaf2ff;color:#123e72;border-color:#c8dcff}
        .matrix-tag-more{background:#f1f5f9;color:#475569;border-color:#dbe3ee}
        .matrix-text-list{display:grid;gap:.2rem}
        .matrix-text{font-size:.74rem;color:#334155;line-height:1.2}
        .matrix-more{font-size:.68rem;font-weight:850;color:#475569;background:#f1f5f9;border:1px solid #dbe3ee;border-radius:999px;padding:.18rem .45rem;width:max-content}
        .result-box{border:1px solid #edf1f7;background:#fff;border-radius:16px;padding:.8rem;height:100%}
        .progress{height:.68rem;border-radius:999px;background:#e5e7eb}
        .progress-bar{border-radius:999px}
        .action-stack{display:flex;flex-direction:column;gap:.45rem;min-width:94px}
        .action-stack .btn{font-weight:850}
        .detail-collapse{border-top:1px solid #eef2f7;background:#f8fafc;padding:1rem}
        .empty{border:1px dashed #cbd5e1;border-radius:20px;background:#f8fafc}
        .mobile-filter-toggle{display:none}
        .pdf-preview-modal .modal-dialog{max-width:calc(100vw - 1.2rem);height:calc(100vh - 1.2rem);margin:.6rem auto}
        .pdf-preview-modal .modal-content{height:100%;border:0}
        .pdf-preview-modal .modal-body{height:100%}
        .pdf-frame{width:100%;height:100%;border:0;background:#fff}
        .filters-active{font-size:.78rem;color:#64748b}
        .list-header{display:flex;justify-content:space-between;align-items:center;gap:1rem;position:sticky;top:0;z-index:5;background:rgba(244,247,251,.88);backdrop-filter:blur(8px);padding:.25rem 0 .75rem}
        .material-view-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.85rem}
        .material-view-card{border:1px solid #dbe3ee;background:#fff;border-radius:18px;padding:.9rem;box-shadow:0 10px 20px rgba(15,23,42,.05)}
        .material-view-title{font-size:.92rem;font-weight:950;color:#0f172a;line-height:1.18}
        .material-view-meta{font-size:.72rem;font-weight:900;color:#31567f;text-transform:uppercase;letter-spacing:.05rem}
        .material-view-desc{font-size:.78rem;color:#64748b;line-height:1.25;white-space:pre-line}
        .material-preview-img{width:100%;max-height:260px;object-fit:contain;border:1px solid #edf1f7;border-radius:14px;background:#f8fafc}
        .material-preview-video{width:100%;max-height:260px;border-radius:14px;background:#0f172a}
        .material-file-box{border:1px dashed #cbd5e1;background:#f8fafc;border-radius:14px;padding:1rem;text-align:center;color:#334155}
         
        .doc-card:hover{transform:none}
        .modal-materiales-aplicacion{z-index:2060}
        .modal-backdrop{z-index:2050}
        .modal-materiales-aplicacion .modal-dialog{transform:none!important}
        .modal-materiales-aplicacion .modal-content{backface-visibility:hidden;will-change:auto}
        .material-view-card,.material-preview-img,.material-preview-video{backface-visibility:hidden;transform:translateZ(0)}
        @media(max-width:1500px){
            .dashboard-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
            .doc-layout{grid-template-columns:1fr 1.15fr 1fr .85fr auto}
        }
        @media(max-width:1199.98px){
            .page-shell{padding:.8rem}
            .filter-panel{position:relative;top:0}
            .desktop-filter-col{display:none}
            .mobile-filter-toggle{display:flex}
            .doc-layout{grid-template-columns:1fr 1fr}
            .action-stack{grid-column:1 / -1;flex-direction:row;justify-content:flex-end}
            .list-header{position:static;background:transparent;backdrop-filter:none}
        }
        @media(max-width:767.98px){
            .dashboard-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem}
            .hero .card-body{padding:1rem!important}
            .toolbar-actions{width:100%;display:grid!important;grid-template-columns:1fr;gap:.45rem!important}
            .toolbar-actions .btn{width:100%}
            .doc-card-header{flex-direction:column}
            .doc-layout{grid-template-columns:1fr}
            .action-stack{justify-content:stretch}
            .action-stack .btn{flex:1}
            .search-hero{grid-template-columns:1fr}
            .chip{white-space:normal}
            .kpi-val{font-size:1.18rem}
            .pdf-preview-modal .modal-header{align-items:flex-start;gap:.6rem;flex-direction:column}
            .pdf-preview-modal .modal-header .d-flex{width:100%;justify-content:space-between}
        }
        @media(max-width:420px){
            .dashboard-grid{grid-template-columns:1fr}
            .page-shell{padding:.55rem}
            .doc-card-body,.doc-card-header{padding:.85rem}
        }
    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>

<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Seguimiento documental</div>
                    <h1 class="h4 page-title mb-1">Pautas aplicadas cerradas</h1>
                    <p class="text-muted mb-0 small">Panel moderno para buscar, revisar resultado, validar matriz oficial y abrir el PDF firmado.</p>
                </div>
                <div class="toolbar-actions d-flex flex-wrap gap-2 justify-content-xl-end">
                    <button class="btn btn-outline-primary btn-round mobile-filter-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#mobileFilters">
                        <i class="bi bi-funnel me-1"></i>Filtros
                    </button>
                    <a href="<?= h($excelUrl) ?>" class="btn btn-success btn-round"><i class="bi bi-file-earmark-excel me-1"></i>Excel respuestas</a>
                    <a href="AcreditacionAplicarPautas.php" class="btn btn-outline-primary btn-round"><i class="bi bi-ui-checks-grid me-1"></i>Ir a aplicación</a>
                    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round"><i class="bi bi-card-checklist me-1"></i>Diseño de pautas</a>
                </div>
            </div>
        </div>
    </div>

    <div class="collapse mobile-filter mb-3" id="mobileFilters">
        <div class="card card-pro">
            <div class="card-body p-3">
                <div class="d-flex align-items-center gap-2 mb-3"><i class="bi bi-funnel"></i><h2 class="h6 fw-bold mb-0">Filtros de búsqueda</h2></div>
                <form method="get" class="search-hero">
                    <div>
                        <label class="form-label">Buscar</label>
                        <input name="q" value="<?= h($fQ) ?>" class="form-control rounded-3" placeholder="Funcionario, RUT, pauta, unidad...">
                    </div>
                    <div>
                        <label class="form-label">Pauta</label>
                        <select name="instrumento_id" class="form-select rounded-3">
                            <option value="0">Todas</option>
                            <?php foreach ($instrumentos as $inst): ?>
                                <option value="<?= (int)$inst['id'] ?>" <?= $fInstrumento===(int)$inst['id']?'selected':'' ?>><?= h($inst['codigo'].' · '.$inst['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Establecimiento</label>
                        <select name="establecimiento_id" class="form-select rounded-3">
                            <option value="0">Todos</option>
                            <?php foreach ($establecimientos as $id => $nombre): ?>
                                <option value="<?= (int)$id ?>" <?= $fEst===(int)$id?'selected':'' ?>><?= h($nombre) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Mes</label>
                        <select name="mes" class="form-select rounded-3">
                            <option value="0">Todos</option>
                            <?php for ($m=1; $m<=12; $m++): ?>
                                <option value="<?= $m ?>" <?= $fMes===$m?'selected':'' ?>><?= h(mesNombre($m)) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Año</label>
                        <select name="anio" class="form-select rounded-3">
                            <option value="0">Todos</option>
                            <?php foreach ($anios as $anio): ?>
                                <option value="<?= (int)$anio ?>" <?= $fAnio===(int)$anio?'selected':'' ?>><?= (int)$anio ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Resultado</label>
                        <select name="resultado" class="form-select rounded-3">
                            <option value="">Todos</option>
                            <option value="cumple" <?= $fResultado==='cumple'?'selected':'' ?>>Cumple</option>
                            <option value="no_cumple" <?= $fResultado==='no_cumple'?'selected':'' ?>>No cumple</option>
                            <option value="sin_resultado" <?= $fResultado==='sin_resultado'?'selected':'' ?>>Sin resultado</option>
                        </select>
                    </div>
                    <button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Filtrar</button>
                    <a href="<?= h(paginaActual()) ?>" class="btn btn-outline-secondary btn-round">Limpiar</a>
                </form>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-3 desktop-filter-col">
            <div class="card card-pro filter-panel">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center gap-2 mb-3"><i class="bi bi-funnel"></i><h2 class="h6 fw-bold mb-0">Filtros</h2></div>
                    <form method="get" class="d-grid gap-3">
                        <div>
                            <label class="form-label">Buscar</label>
                            <input name="q" value="<?= h($fQ) ?>" class="form-control rounded-3" placeholder="Funcionario, RUT, pauta...">
                        </div>
                        <div>
                            <label class="form-label">Pauta</label>
                            <select name="instrumento_id" class="form-select rounded-3">
                                <option value="0">Todas</option>
                                <?php foreach ($instrumentos as $inst): ?>
                                    <option value="<?= (int)$inst['id'] ?>" <?= $fInstrumento===(int)$inst['id']?'selected':'' ?>><?= h($inst['codigo'].' · '.$inst['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Establecimiento</label>
                            <select name="establecimiento_id" class="form-select rounded-3">
                                <option value="0">Todos</option>
                                <?php foreach ($establecimientos as $id => $nombre): ?>
                                    <option value="<?= (int)$id ?>" <?= $fEst===(int)$id?'selected':'' ?>><?= h($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">Mes</label>
                                <select name="mes" class="form-select rounded-3">
                                    <option value="0">Todos</option>
                                    <?php for ($m=1; $m<=12; $m++): ?>
                                        <option value="<?= $m ?>" <?= $fMes===$m?'selected':'' ?>><?= h(mesNombre($m)) ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Año</label>
                                <select name="anio" class="form-select rounded-3">
                                    <option value="0">Todos</option>
                                    <?php foreach ($anios as $anio): ?>
                                        <option value="<?= (int)$anio ?>" <?= $fAnio===(int)$anio?'selected':'' ?>><?= (int)$anio ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="form-label">Resultado</label>
                            <select name="resultado" class="form-select rounded-3">
                                <option value="">Todos</option>
                                <option value="cumple" <?= $fResultado==='cumple'?'selected':'' ?>>Cumple</option>
                                <option value="no_cumple" <?= $fResultado==='no_cumple'?'selected':'' ?>>No cumple</option>
                                <option value="sin_resultado" <?= $fResultado==='sin_resultado'?'selected':'' ?>>Sin resultado</option>
                            </select>
                        </div>
                        <button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Filtrar</button>
                        <a href="<?= h(paginaActual()) ?>" class="btn btn-outline-secondary btn-round">Limpiar</a>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-9">
            <div class="list-header">
                <div>
                    <div class="section-label">Documentos cerrados</div>
                    <h2 class="h5 fw-bold mb-0">Pautas disponibles para PDF</h2>
                    <div class="filters-active">
                        <?= count($aplicaciones) ?> documento(s)
                        <?= $fAnio > 0 ? ' · Año '.$fAnio : '' ?>
                        <?= $fMes > 0 ? ' · '.h(mesNombre($fMes)) : '' ?>
                    </div>
                </div>
                <span class="chip chip-blue px-3 py-2"><i class="bi bi-folder-check me-1"></i><?= count($aplicaciones) ?> resultado(s)</span>
            </div>

            <?php if (empty($aplicaciones)): ?>
                <div class="empty p-5 text-center text-muted">
                    <i class="bi bi-folder2-open fs-1 d-block mb-3"></i>
                    <h3 class="h5 fw-bold text-dark">No hay pautas cerradas con estos filtros</h3>
                    <p class="mb-0">Solo aparecerán las aplicaciones finalizadas o bloqueadas.</p>
                </div>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($aplicaciones as $a): ?>
                        <?php
                            $estNombre  = $establecimientos[(int)$a['establecimiento_id']] ?? 'Establecimiento no disponible';
                            $evalNombre = $usuarios[(int)$a['evaluador_id']] ?? '-';
                            $respNombre = $usuarios[(int)$a['responsable_calidad_id']] ?? '-';
                            $porc = $a['porcentaje_cumplimiento'] !== null ? (float)$a['porcentaje_cumplimiento'] : 0;
                            $firmada = (int)($a['tiene_firma'] ?? 0) === 1;
                            $cerradaFecha = $a['bloqueada_fecha'] ?? ($a['fecha_finalizacion'] ?? ($a['updated_at'] ?? ($a['created_at'] ?? null)));
                            $barraClass = ((int)$a['cumple_umbral'] === 1) ? 'bg-success' : (((int)$a['cumple_umbral'] === 0) ? 'bg-danger' : 'bg-secondary');
                            $pdfUrl = 'AcreditacionPautaPDF.php?aplicacion_id='.(int)$a['id'].'&firma=auto';
                            $printPautaUrl = $pdfUrl.'&auto_print=1&solo_imprimir=1';
                            $printCertificadoUrl = 'AcreditacionPautaPDF.php?aplicacion_id='.(int)$a['id'].'&certificado=1&auto_print=1&solo_imprimir=1';
                            $mostrarCertificado = esInstrumentoCertificableAplicado($a);
                            $matriz = $matrizInstrumentos[(int)$a['instrumento_id']] ?? ['caracteristicas'=>[], 'elementos'=>[], 'puntos'=>[]];
                            $materialesApp = $materialesPorInstrumento[(int)$a['instrumento_id']] ?? [];
                            $materialesTexto = resumenMaterialesTexto($materialesApp);
                        ?>
                        <article class="doc-card">
                            <div class="doc-card-header">
                                <div class="min-w-0">
                                    <span class="code-badge" title="<?= h($a['instrumento_codigo']) ?>"><?= h($a['instrumento_codigo']) ?></span>
                                    <div class="doc-title" title="<?= h($a['instrumento_nombre']) ?>"><?= h($a['instrumento_nombre']) ?></div>
                                    <div class="doc-sub">
                                        Cierre: <?= h(fechaHoraChile($cerradaFecha)) ?> · Aplicación #<?= (int)$a['id'] ?> · Versión <?= h(versionPautaAplicada($a)) ?> · <?= h(rangoVigenciaPautaAplicada($a)) ?>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <span class="chip chip-blue"><i class="bi bi-lock me-1"></i>Cerrada</span>
                                    <?= chipFirma($firmada) ?>
                                    <span class="chip <?= ((int)$a['total_evidencias'] > 0 ? 'chip-info' : 'chip-gray') ?>"><i class="bi bi-paperclip me-1"></i><?= (int)$a['total_evidencias'] ?> evid.</span>
                                    <span class="chip <?= (!empty($materialesApp) ? 'chip-info' : 'chip-gray') ?>" title="<?= h($materialesTexto) ?>"><i class="bi bi-journal-richtext me-1"></i><?= count($materialesApp) ?> material(es)</span>
                                </div>
                            </div>

                            <div class="doc-card-body">
                                <div class="doc-layout">
                                    <div class="info-box">
                                        <div class="info-label">Funcionario / usuario</div>
                                        <div class="info-main" title="<?= h($a['funcionario_observado_nombre']) ?>"><?= h(cortarTexto($a['funcionario_observado_nombre'], 54)) ?></div>
                                        <div class="info-sub"><?= h($a['funcionario_observado_rut'] ?: 'Sin RUT') ?></div>
                                        <?php if (!empty($a['funcionario_observado_cargo'])): ?>
                                            <div class="info-sub" title="<?= h($a['funcionario_observado_cargo']) ?>"><?= h(cortarTexto($a['funcionario_observado_cargo'], 60)) ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="matrix-box">
                                        <?= renderMatrizResumen($matriz, true) ?>
                                    </div>

                                    <div class="info-box">
                                        <div class="info-label">Establecimiento / periodo</div>
                                        <div class="info-main" title="<?= h($estNombre) ?>"><?= h(cortarTexto($estNombre, 52)) ?></div>
                                        <div class="info-sub"><?= h(mesNombre((int)$a['mes_evaluacion'])) ?> <?= (int)$a['anio_evaluacion'] ?></div>
                                        <div class="info-sub">Fecha pauta: <?= h(fechaChile($a['fecha_observacion'] ?? null)) ?></div>
                                    </div>

                                    <div class="result-box">
                                        <div class="d-flex justify-content-between small fw-bold mb-1">
                                            <span><?= h(number_format($porc, 1, ',', '.')) ?>%</span>
                                            <span><?= (int)$a['cumple_items'] ?>/<?= (int)$a['total_items'] ?></span>
                                        </div>
                                        <div class="progress mb-2">
                                            <div class="progress-bar <?= $barraClass ?>" style="width:<?= h((string)min(100, max(0, $porc))) ?>%"></div>
                                        </div>
                                        <?= badgeResultado($a['cumple_umbral'], $a['porcentaje_cumplimiento']) ?>
                                    </div>

                                    <div class="action-stack">
                                        <?php if (!empty($materialesApp)): ?>
                                            <button type="button" class="btn btn-outline-info btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalMateriales<?= (int)$a['id'] ?>" title="Ver material de apoyo">
                                                <i class="bi bi-journal-richtext me-1"></i>Ver material
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($puedePDF): ?>
                                            <button type="button" class="btn btn-primary btn-sm btn-round btn-imprimir-doc"
                                                data-print-url="<?= h($printPautaUrl) ?>"
                                                title="Imprimir pauta aplicada">
                                                <i class="bi bi-printer me-1"></i>Imprimir pauta
                                            </button>
                                            <?php if ($mostrarCertificado): ?>
                                                <button type="button" class="btn btn-warning btn-sm btn-round btn-imprimir-doc"
                                                    data-print-url="<?= h($printCertificadoUrl) ?>"
                                                    title="Imprimir certificado">
                                                    <i class="bi bi-award me-1"></i>Imprimir certificado
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">Sin permiso para imprimir</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="collapse detail-collapse" id="detalle<?= (int)$a['id'] ?>">
                                <div class="row g-3 small">
                                    <div class="col-12 col-lg-3"><strong>Evaluador:</strong><br><?= h($evalNombre) ?></div>
                                    <div class="col-12 col-lg-3"><strong>Responsable Calidad:</strong><br><?= h($respNombre) ?></div>
                                    <div class="col-12 col-lg-3"><strong>Unidad:</strong><br><?= h($a['unidad_evaluada'] ?: '-') ?></div>
                                    <div class="col-12 col-lg-3"><strong>Estado interno:</strong><br><?= h($a['estado'] ?? '-') ?></div>
                                    <div class="col-12"><strong>Material de apoyo cargado:</strong><br><?= nl2br(h($materialesTexto)) ?></div>
                                    <div class="col-12">
                                        <strong>Matriz oficial cargada en BD:</strong>
                                        <div class="mt-2"><?= renderMatrizResumen($matriz, false) ?></div>
                                    </div>
                                    <div class="col-12"><strong>Observación general:</strong><br><?= nl2br(h($a['observacion_general'] ?: '-')) ?></div>
                                </div>
                            </div>

                            <?php if (!empty($materialesApp)): ?>
                            <div class="modal fade modal-materiales-aplicacion" id="modalMateriales<?= (int)$a['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                                    <div class="modal-content border-0 rounded-4 overflow-hidden">
                                        <div class="modal-header" style="background:#163a6b;color:#fff;border-bottom:4px solid #e6c354">
                                            <div>
                                                <div class="small fw-bold text-uppercase opacity-75">Material de apoyo cargado</div>
                                                <h5 class="modal-title fw-bold mb-0"><?= h($a['instrumento_codigo']) ?> · <?= h(cortarTexto($a['instrumento_nombre'], 90)) ?></h5>
                                            </div>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                        </div>
                                        <div class="modal-body bg-light">
                                            <div class="alert alert-info border-0 rounded-4 small mb-3">
                                                <i class="bi bi-info-circle me-1"></i>Estos son los archivos, imágenes, videos o enlaces cargados como material de apoyo para esta pauta o inducción.
                                            </div>
                                            <div class="material-view-grid">
                                                <?php foreach ($materialesApp as $mi => $mat): ?>
                                                    <?php
                                                        $matUrl = materialUrlVisible($mat);
                                                        $matTitulo = materialTituloVisible($mat, $mi);
                                                        $matTipo = materialTipoVisible($mat);
                                                        $matDesc = trim((string)($mat['descripcion'] ?? $mat['detalle'] ?? $mat['observacion'] ?? ''));
                                                    ?>
                                                    <div class="material-view-card">
                                                        <div class="d-flex justify-content-between gap-2 align-items-start mb-2">
                                                            <div class="min-w-0">
                                                                <div class="material-view-meta"><i class="bi bi-file-earmark me-1"></i><?= h($matTipo) ?></div>
                                                                <div class="material-view-title" title="<?= h($matTitulo) ?>"><?= h(cortarTexto($matTitulo, 80)) ?></div>
                                                            </div>
                                                            <span class="chip chip-blue">#<?= $mi + 1 ?></span>
                                                        </div>

                                                        <?php if ($matDesc !== ''): ?>
                                                            <div class="material-view-desc mb-2"><?= h($matDesc) ?></div>
                                                        <?php endif; ?>

                                                        <?php if ($matUrl !== ''): ?>
                                                            <?php if (materialEsImagen($mat)): ?>
                                                                <img src="<?= h($matUrl) ?>" class="material-preview-img mb-2" alt="<?= h($matTitulo) ?>">
                                                            <?php elseif (materialEsVideo($mat)): ?>
                                                                <video class="material-preview-video mb-2" controls preload="metadata"><source src="<?= h($matUrl) ?>"></video>
                                                            <?php else: ?>
                                                                <div class="material-file-box mb-2">
                                                                    <i class="bi bi-file-earmark-richtext fs-2 d-block mb-2 text-primary"></i>
                                                                    <div class="fw-bold">Archivo o enlace disponible</div>
                                                                    <div class="small text-muted text-break"><?= h($matUrl) ?></div>
                                                                </div>
                                                            <?php endif; ?>
                                                            <a href="<?= h($matUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm btn-round w-100">
                                                                <i class="bi bi-box-arrow-up-right me-1"></i>Abrir archivo
                                                            </a>
                                                        <?php else: ?>
                                                            <div class="material-file-box">
                                                                <i class="bi bi-folder-x fs-2 d-block mb-2 text-secondary"></i>
                                                                <div class="fw-bold">Material sin archivo enlazado</div>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <div class="modal-footer bg-white">
                                            <button type="button" class="btn btn-secondary btn-round" data-bs-dismiss="modal">Cerrar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    
    
    
    document.querySelectorAll('.modal-materiales-aplicacion').forEach(function(modal){
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
    });

    document.addEventListener('show.bs.modal', function(ev){
        if (ev.target && ev.target.classList.contains('modal-materiales-aplicacion')) {
            document.querySelectorAll('.doc-card').forEach(function(card){ card.classList.add('modal-material-activo'); });
        }
    });
    document.addEventListener('hidden.bs.modal', function(ev){
        if (ev.target && ev.target.classList.contains('modal-materiales-aplicacion')) {
            document.querySelectorAll('.doc-card').forEach(function(card){ card.classList.remove('modal-material-activo'); });
        }
    });

    let printFrame = null;

    function imprimirDocumento(url) {
        if (!url) return;
        if (!printFrame) {
            printFrame = document.createElement('iframe');
            printFrame.id = 'iframe_imprimir_documento_aplicado';
            printFrame.style.position = 'fixed';
            printFrame.style.right = '0';
            printFrame.style.bottom = '0';
            printFrame.style.width = '1px';
            printFrame.style.height = '1px';
            printFrame.style.opacity = '0';
            printFrame.style.pointerEvents = 'none';
            printFrame.style.border = '0';
            document.body.appendChild(printFrame);
        }

        const finalUrl = url + (url.includes('?') ? '&' : '?') + '_print_t=' + Date.now();
        printFrame.onload = function () {
            setTimeout(function () {
                try {
                    printFrame.contentWindow.focus();
                    printFrame.contentWindow.print();
                } catch (e) {
                    window.open(finalUrl, '_blank', 'noopener');
                }
            }, 700);
        };
        printFrame.src = finalUrl;
    }

    document.querySelectorAll('.btn-imprimir-doc').forEach(btn => {
        btn.addEventListener('click', function () {
            imprimirDocumento(this.dataset.printUrl || '');
        });
    });
});
</script>
</body>
</html>
