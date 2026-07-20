<?php










if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli) {
    die('Error: no se encontró la conexión $conn_acreditacion en DB/conexion.php');
}
if (!$dbPrincipal instanceof mysqli) {
    die('Error: no se encontró la conexión $conn en DB/conexion.php');
}
if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}




function h($valor): string { return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); }
function limpiar($valor): string { return trim((string)$valor); }
function entero($valor, int $default = 0): int { return is_numeric($valor) ? (int)$valor : $default; }
function decimalValor($valor, float $default = 0): float
{
    if ($valor === null || $valor === '') { return $default; }
    $valor = str_replace(',', '.', (string)$valor);
    return is_numeric($valor) ? (float)$valor : $default;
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
function formatearPorcentaje(?float $valor): string
{
    if ($valor === null) { return '-'; }
    return number_format($valor, 1, ',', '.') . '%';
}
function mesNombre(int $mes): string
{
    $meses = [1=>'ENERO',2=>'FEBRERO',3=>'MARZO',4=>'ABRIL',5=>'MAYO',6=>'JUNIO',7=>'JULIO',8=>'AGOSTO',9=>'SEPTIEMBRE',10=>'OCTUBRE',11=>'NOVIEMBRE',12=>'DICIEMBRE'];
    return $meses[$mes] ?? (string)$mes;
}
function normalizarNombreArchivo(string $texto): string
{
    $texto = strtoupper(trim($texto));
    $texto = str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'], ['A','E','I','O','U','N','U'], $texto);
    $texto = preg_replace('/[^A-Z0-9]+/', '_', $texto);
    return trim((string)$texto, '_');
}

function fechaInputValida(string $fecha, string $default): string
{
    $fecha = trim($fecha);
    if ($fecha === '') { return $default; }
    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    return ($dt && $dt->format('Y-m-d') === $fecha) ? $fecha : $default;
}
function labelTipoContenido(string $tipo): string
{
    return [
        'pautas' => 'Pautas de observación',
        'induccion' => 'Inducciones / evaluaciones',
        'todos' => 'Todas las pautas e inducciones vigentes',
    ][$tipo] ?? 'Pautas de observación';
}
function esInstrumentoInduccionConsolidado(array $ins): bool
{
    $modalidad = strtolower(trim((string)($ins['modalidad_pauta'] ?? '')));
    $tipo = strtolower(trim((string)($ins['tipo_instrumento'] ?? '')));
    $nombre = strtolower(trim((string)(($ins['codigo'] ?? '') . ' ' . ($ins['nombre'] ?? ''))));
    if (in_array($modalidad, ['lms_induccion','induccion','curso_induccion','curso','evaluacion','evaluacion_digital','formulario'], true)) { return true; }
    if (in_array($tipo, ['lms','curso','formulario','evaluacion','evaluacion_digital'], true)) { return true; }
    return strpos($nombre, 'inducci') !== false || strpos($nombre, 'curso') !== false || strpos($nombre, 'evaluación digital') !== false || strpos($nombre, 'evaluacion digital') !== false;
}
function instrumentoCoincideTipoConsolidado(array $ins, string $tipoContenido): bool
{
    if ($tipoContenido === 'todos') { return true; }
    $esInduccion = esInstrumentoInduccionConsolidado($ins);
    return $tipoContenido === 'induccion' ? $esInduccion : !$esInduccion;
}
function condicionInstrumentoActivoSql(mysqli $db, string $alias = 'i'): string
{
    $w = [];
    if (existeColumna($db, 'acreditacion_observacion_instrumentos', 'eliminado')) {
        $w[] = "COALESCE({$alias}.`eliminado`,0)=0";
    }
    if (existeColumna($db, 'acreditacion_observacion_instrumentos', 'estado')) {
        $w[] = "LOWER(COALESCE({$alias}.`estado`,'')) NOT IN ('eliminado','eliminada','anulado','anulada','inactivo','inactiva','baja','borrado','borrada')";
    }
    return empty($w) ? '1=1' : implode(' AND ', $w);
}
function condicionTipoInstrumentoSql(mysqli $db, string $alias = 'i', string $tipoContenido = 'pautas'): string
{
    $tipoContenido = in_array($tipoContenido, ['pautas','induccion','todos'], true) ? $tipoContenido : 'pautas';
    if ($tipoContenido === 'todos') { return '1=1'; }

    $partes = [];
    if (existeColumna($db, 'acreditacion_observacion_instrumentos', 'modalidad_pauta')) {
        $partes[] = "LOWER(COALESCE({$alias}.`modalidad_pauta`,'')) IN ('lms_induccion','induccion','curso_induccion','curso','evaluacion','evaluacion_digital','formulario')";
    }
    if (existeColumna($db, 'acreditacion_observacion_instrumentos', 'tipo_instrumento')) {
        $partes[] = "LOWER(COALESCE({$alias}.`tipo_instrumento`,'')) IN ('lms','curso','formulario','evaluacion','evaluacion_digital')";
    }
    $partes[] = "LOWER(COALESCE({$alias}.`nombre`,'')) LIKE '%inducci%'";
    $partes[] = "LOWER(COALESCE({$alias}.`nombre`,'')) LIKE '%curso%'";
    $partes[] = "LOWER(COALESCE({$alias}.`nombre`,'')) LIKE '%evaluación digital%'";
    $partes[] = "LOWER(COALESCE({$alias}.`nombre`,'')) LIKE '%evaluacion digital%'";

    $condInduccion = '(' . implode(' OR ', $partes) . ')';
    return $tipoContenido === 'induccion' ? $condInduccion : "NOT {$condInduccion}";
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
    $modulos = ['Acreditación', 'Acreditacion', 'Acreditación APS', 'Acreditacion APS', 'Calidad y Acreditación'];
    foreach ($modulos as $modulo) {
        if ($componente === null && usuarioTienePermiso($modulo)) { return true; }
        if ($componente !== null && usuarioTienePermiso($modulo, $componente)) { return true; }
    }
    return false;
}

$rolSesion = (int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? ($_SESSION['usuario']['tipos_roles'] ?? 0));
$rolNombre = strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? ($_SESSION['usuario']['rol'] ?? '')));
$esAdmin = ($rolSesion === 1) || strpos($rolNombre, 'admin') !== false || strpos($rolNombre, 'super') !== false;
$puedeVer = $esAdmin || tienePermisoAcreditacion() || tienePermisoAcreditacion('Ver Consolidado Pautas') || tienePermisoAcreditacion('Pautas de Observación');
if (!$puedeVer) {
    header('Location: menu.php?error=acceso_denegado');
    exit();
}




$instrumentos = [];
if (existeTabla($dbAcreditacion, 'acreditacion_observacion_instrumentos')) {
    $colsIns = columnasTabla($dbAcreditacion, 'acreditacion_observacion_instrumentos');
    $selectModalidad = in_array('modalidad_pauta', $colsIns, true) ? 'modalidad_pauta' : "NULL AS modalidad_pauta";
    $selectTipo = in_array('tipo_instrumento', $colsIns, true) ? 'tipo_instrumento' : "NULL AS tipo_instrumento";
    $selectUmbral = in_array('umbral_porcentaje', $colsIns, true) ? 'umbral_porcentaje' : "75 AS umbral_porcentaje";
    $selectEstado = in_array('estado', $colsIns, true) ? 'estado' : "'vigente' AS estado";
    $whereInstrumentoActivo = condicionInstrumentoActivoSql($dbAcreditacion, 'i');
    $orderEstado = in_array('estado', $colsIns, true) ? "FIELD(i.estado,'vigente','activo','borrador','inactivo')," : '';
    $sql = "SELECT i.id, i.codigo, i.nombre, {$selectTipo}, {$selectModalidad}, {$selectUmbral}, {$selectEstado}
            FROM acreditacion_observacion_instrumentos i
            WHERE {$whereInstrumentoActivo}
            ORDER BY {$orderEstado} i.codigo ASC, i.nombre ASC";
    if ($res = $dbAcreditacion->query($sql)) {
        while ($row = $res->fetch_assoc()) { $instrumentos[] = $row; }
    }
}

function obtenerEstablecimientos(mysqli $dbPrincipal, mysqli $dbAcreditacion): array
{
    $lista = [];

     
    foreach (['establecimientos', 'establecimiento'] as $tabla) {
        if (!existeTabla($dbPrincipal, $tabla)) { continue; }
        $idCol = columnaDisponible($dbPrincipal, $tabla, ['id', 'id_establecimiento', 'establecimiento_id']);
        $nomCol = columnaDisponible($dbPrincipal, $tabla, ['nombre', 'nombre_establecimiento', 'establecimiento', 'descripcion']);
        if (!$idCol || !$nomCol) { continue; }
        $sql = "SELECT `{$idCol}` AS id, `{$nomCol}` AS nombre FROM `{$tabla}` ORDER BY `{$nomCol}` ASC";
        if ($res = $dbPrincipal->query($sql)) {
            while ($row = $res->fetch_assoc()) {
                $id = (int)($row['id'] ?? 0);
                if ($id > 0) { $lista[$id] = trim((string)$row['nombre']); }
            }
        }
        if (!empty($lista)) { return $lista; }
    }

     
    if (existeTabla($dbAcreditacion, 'acreditacion_observacion_aplicaciones') && existeColumna($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'establecimiento_id')) {
        if ($res = $dbAcreditacion->query("SELECT DISTINCT establecimiento_id FROM acreditacion_observacion_aplicaciones WHERE establecimiento_id IS NOT NULL ORDER BY establecimiento_id")) {
            while ($row = $res->fetch_assoc()) {
                $id = (int)($row['establecimiento_id'] ?? 0);
                if ($id > 0) { $lista[$id] = 'Establecimiento ID ' . $id; }
            }
        }
    }
    return $lista;
}
$establecimientos = obtenerEstablecimientos($dbPrincipal, $dbAcreditacion);




$tipoContenido = limpiar($_GET['tipo_contenido'] ?? 'pautas');
if (!in_array($tipoContenido, ['pautas','induccion','todos'], true)) { $tipoContenido = 'pautas'; }
$instrumentoId = entero($_GET['instrumento_id'] ?? 0);
$establecimientoId = entero($_GET['establecimiento_id'] ?? 0);
 
 
$puntoId = 0;
$anioActual = (int)date('Y');
$fechaDesde = fechaInputValida((string)($_GET['fecha_desde'] ?? ''), sprintf('%04d-01-01', $anioActual));
$fechaHasta = fechaInputValida((string)($_GET['fecha_hasta'] ?? ''), sprintf('%04d-12-31', $anioActual));
if (strtotime($fechaDesde) > strtotime($fechaHasta)) {
    [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
}
$muestraProgramada = entero($_GET['muestra_programada'] ?? 11, 11);
if ($muestraProgramada < 0) { $muestraProgramada = 0; }
$instrumentoActual = null;
foreach ($instrumentos as $ins) {
    if ((int)$ins['id'] === $instrumentoId && instrumentoCoincideTipoConsolidado($ins, $tipoContenido)) { $instrumentoActual = $ins; break; }
}
if ($instrumentoId > 0 && !$instrumentoActual) { $instrumentoId = 0; }
$umbralInstrumento = decimalValor($instrumentoActual['umbral_porcentaje'] ?? 75, 75);
$umbral = $umbralInstrumento;
if ($umbral < 0 || $umbral > 100) { $umbral = 75; }

$nombreInstrumento = $instrumentoActual ? (string)$instrumentoActual['nombre'] : labelTipoContenido($tipoContenido);
$codigoInstrumento = $instrumentoActual ? (string)$instrumentoActual['codigo'] : strtoupper($tipoContenido);
$nombreTipoContenido = labelTipoContenido($tipoContenido);
$nombreEstablecimiento = $establecimientoId > 0 ? ($establecimientos[$establecimientoId] ?? ('Establecimiento ID ' . $establecimientoId)) : 'Todos los establecimientos';
$periodoReporte = date('d-m-Y', strtotime($fechaDesde)) . ' al ' . date('d-m-Y', strtotime($fechaHasta));




function calcularPorcentajeDesdeRespuestas(array $agg): ?float
{
    $cumple = (int)($agg['cumple'] ?? 0);
    $noCumple = (int)($agg['no_cumple'] ?? 0);
    $totalValido = $cumple + $noCumple;
    if ($totalValido <= 0) { return null; }
    return round(($cumple / $totalValido) * 100, 2);
}

function normalizarEstadoCierre(string $estado): bool
{
    $estado = strtolower(trim($estado));
    return in_array($estado, ['finalizada','finalizado','cerrada','cerrado','firmada','firmado','completada','completado'], true);
}

function consolidarPautasMensuales(mysqli $db, int $instrumentoId, string $tipoContenido, int $establecimientoId, int $puntoId, string $fechaDesde, string $fechaHasta, int $muestraProgramada, float $umbral): array
{
    $meses = [];
    for ($m = 1; $m <= 12; $m++) {
        $meses[$m] = [
            'mes' => $m,
            'muestra_programada' => $muestraProgramada,
            'aplicadas' => 0,
            'cumplidas' => 0,
            'no_cumplidas' => 0,
            'pendientes' => $muestraProgramada,
            'porcentaje_cumplimiento' => null,
            'porcentaje_cobertura' => $muestraProgramada > 0 ? 0.0 : null,
            'resultado' => 'Sin registro',
            'ids' => [],
        ];
    }

    if (!existeTabla($db, 'acreditacion_observacion_aplicaciones') || !existeTabla($db, 'acreditacion_observacion_instrumentos')) {
        return $meses;
    }

    $tabla = 'acreditacion_observacion_aplicaciones';
    $cols = columnasTabla($db, $tabla);
    $fechaCol = columnaDisponible($db, $tabla, ['fecha_cierre','fecha_observacion','fecha_aplicacion','fecha_pauta','fecha','created_at']);
    $estadoCol = columnaDisponible($db, $tabla, ['estado','estado_aplicacion','situacion']);
    $estCol = columnaDisponible($db, $tabla, ['establecimiento_id','id_establecimiento']);
    $puntoCol = columnaDisponible($db, $tabla, ['punto_verificacion_id','punto_id','pv_id']);
    $pctCol = columnaDisponible($db, $tabla, ['porcentaje_cumplimiento','cumplimiento_porcentaje','porcentaje','resultado_porcentaje']);
    $cumpleCol = columnaDisponible($db, $tabla, ['cumple_umbral','cumple','resultado_cumple']);

    if (!$fechaCol || !in_array('instrumento_id', $cols, true)) {
        return $meses;
    }

    $selectExtra = [];
    if ($estadoCol) { $selectExtra[] = "app.`{$estadoCol}` AS app_estado"; }
    if ($pctCol) { $selectExtra[] = "app.`{$pctCol}` AS app_pct"; }
    if ($cumpleCol) { $selectExtra[] = "app.`{$cumpleCol}` AS app_cumple"; }
    $selectExtraSql = !empty($selectExtra) ? ', ' . implode(', ', $selectExtra) : '';

    $where = [
        "app.`{$fechaCol}` IS NOT NULL",
        "DATE(app.`{$fechaCol}`) BETWEEN ? AND ?",
        condicionInstrumentoActivoSql($db, 'i'),
    ];
    $types = 'ss';
    $params = [$fechaDesde, $fechaHasta];

    if ($instrumentoId > 0) {
        $where[] = 'app.instrumento_id = ?';
        $types .= 'i';
        $params[] = $instrumentoId;
    } else {
        $where[] = condicionTipoInstrumentoSql($db, 'i', $tipoContenido);
    }

    if ($estCol && $establecimientoId > 0) {
        $where[] = "app.`{$estCol}` = ?";
        $types .= 'i';
        $params[] = $establecimientoId;
    }
    if ($puntoCol && $puntoId > 0) {
        $where[] = "app.`{$puntoCol}` = ?";
        $types .= 'i';
        $params[] = $puntoId;
    }
    if ($estadoCol) {
        $where[] = "LOWER(COALESCE(app.`{$estadoCol}`,'')) NOT IN ('anulada','anulado','eliminada','eliminado','borrada','borrado')";
    }

    $sql = "SELECT app.id, MONTH(app.`{$fechaCol}`) AS mes {$selectExtraSql}
            FROM `{$tabla}` app
            INNER JOIN acreditacion_observacion_instrumentos i ON i.id = app.instrumento_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY app.`{$fechaCol}` ASC, app.id ASC";

    $apps = [];
    if ($stmt = $db->prepare($sql)) {
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
             
            if ($estadoCol && !normalizarEstadoCierre((string)($row['app_estado'] ?? ''))) { continue; }
            $id = (int)($row['id'] ?? 0);
            $mes = (int)($row['mes'] ?? 0);
            if ($id > 0 && $mes >= 1 && $mes <= 12) {
                $apps[$id] = $row;
                $meses[$mes]['ids'][] = $id;
            }
        }
        $stmt->close();
    }

    $aggRespuestas = [];
    if (!empty($apps) && existeTabla($db, 'acreditacion_observacion_respuestas')) {
        $ids = implode(',', array_map('intval', array_keys($apps)));
        $sqlAgg = "SELECT aplicacion_id,
                          SUM(CASE WHEN LOWER(respuesta) IN ('cumple','si','sí','s','1') THEN 1 ELSE 0 END) AS cumple,
                          SUM(CASE WHEN LOWER(respuesta) IN ('no_cumple','no cumple','no','n','0') THEN 1 ELSE 0 END) AS no_cumple,
                          SUM(CASE WHEN LOWER(respuesta) IN ('no_aplica','na','n/a','no aplica') THEN 1 ELSE 0 END) AS no_aplica,
                          COUNT(*) AS total
                   FROM acreditacion_observacion_respuestas
                   WHERE aplicacion_id IN ({$ids})
                   GROUP BY aplicacion_id";
        if ($resAgg = $db->query($sqlAgg)) {
            while ($row = $resAgg->fetch_assoc()) {
                $aggRespuestas[(int)$row['aplicacion_id']] = $row;
            }
        }
    }

    foreach ($meses as $mes => &$data) {
        $aplicadas = count($data['ids']);
        $cumplidas = 0;
        $noCumplidas = 0;

        foreach ($data['ids'] as $appId) {
            $app = $apps[$appId] ?? [];
            $porcentaje = null;

            if (isset($app['app_pct']) && $app['app_pct'] !== null && $app['app_pct'] !== '') {
                $porcentaje = decimalValor($app['app_pct'], 0);
            } elseif (isset($aggRespuestas[$appId])) {
                $porcentaje = calcularPorcentajeDesdeRespuestas($aggRespuestas[$appId]);
            }

            $cumple = false;
            if (isset($app['app_cumple']) && $app['app_cumple'] !== null && $app['app_cumple'] !== '') {
                $raw = strtolower(trim((string)$app['app_cumple']));
                $cumple = in_array($raw, ['1','si','sí','cumple','true','aprobado'], true);
            } elseif ($porcentaje !== null) {
                $cumple = $porcentaje >= $umbral;
            }

            if ($cumple) { $cumplidas++; } else { $noCumplidas++; }
        }

        $pendientes = max(0, $muestraProgramada - $aplicadas);
        $pctCumplimiento = $aplicadas > 0 ? round(($cumplidas / $aplicadas) * 100, 2) : null;
        $pctCobertura = $muestraProgramada > 0 ? round(($aplicadas / $muestraProgramada) * 100, 2) : null;

        $resultado = 'Sin registro';
        if ($aplicadas > 0) {
            if ($pctCumplimiento >= $umbral && $pendientes === 0) {
                $resultado = 'Cumple';
            } elseif ($pctCumplimiento >= $umbral && $pendientes > 0) {
                $resultado = 'Cumple, muestra incompleta';
            } else {
                $resultado = 'No cumple';
            }
        }

        $data['aplicadas'] = $aplicadas;
        $data['cumplidas'] = $cumplidas;
        $data['no_cumplidas'] = $noCumplidas;
        $data['pendientes'] = $pendientes;
        $data['porcentaje_cumplimiento'] = $pctCumplimiento;
        $data['porcentaje_cobertura'] = $pctCobertura;
        $data['resultado'] = $resultado;
    }
    unset($data);

    return $meses;
}

$consolidado = consolidarPautasMensuales($dbAcreditacion, $instrumentoId, $tipoContenido, $establecimientoId, $puntoId, $fechaDesde, $fechaHasta, $muestraProgramada, $umbral);

$totalProgramadas = array_sum(array_column($consolidado, 'muestra_programada'));
$totalAplicadas = array_sum(array_column($consolidado, 'aplicadas'));
$totalCumplidas = array_sum(array_column($consolidado, 'cumplidas'));
$totalNoCumplidas = array_sum(array_column($consolidado, 'no_cumplidas'));
$totalPendientes = array_sum(array_column($consolidado, 'pendientes'));
$pctAnualCumplimiento = $totalAplicadas > 0 ? round(($totalCumplidas / $totalAplicadas) * 100, 2) : null;
$pctAnualCobertura = $totalProgramadas > 0 ? round(($totalAplicadas / $totalProgramadas) * 100, 2) : null;
$resultadoAnual = $totalAplicadas > 0 && $pctAnualCumplimiento !== null && $pctAnualCumplimiento >= $umbral && $totalPendientes === 0 ? 'Cumple' : ($totalAplicadas > 0 ? 'Revisar' : 'Sin registro');





$datosGraficoMensual = [];
foreach ($consolidado as $m) {
    $datosGraficoMensual[] = [
        'mes_numero' => (int)$m['mes'],
        'mes' => substr(mesNombre((int)$m['mes']), 0, 3),
        'mes_nombre' => mesNombre((int)$m['mes']),
        'programadas' => (int)$m['muestra_programada'],
        'aplicadas' => (int)$m['aplicadas'],
        'cumplidas' => (int)$m['cumplidas'],
        'no_cumplidas' => (int)$m['no_cumplidas'],
        'pendientes' => (int)$m['pendientes'],
        'cobertura' => $m['porcentaje_cobertura'] !== null ? (float)$m['porcentaje_cobertura'] : null,
        'cumplimiento' => $m['porcentaje_cumplimiento'] !== null ? (float)$m['porcentaje_cumplimiento'] : null,
        'resultado' => (string)$m['resultado'],
    ];
}

$totalesGrafico = [
    'programadas' => (int)$totalProgramadas,
    'aplicadas' => (int)$totalAplicadas,
    'cumplidas' => (int)$totalCumplidas,
    'no_cumplidas' => (int)$totalNoCumplidas,
    'pendientes' => (int)$totalPendientes,
    'cobertura' => $pctAnualCobertura !== null ? (float)$pctAnualCobertura : null,
    'cumplimiento' => $pctAnualCumplimiento !== null ? (float)$pctAnualCumplimiento : null,
    'umbral' => (float)$umbral,
];




if (($_GET['export'] ?? '') === 'excel') {
    $fileName = 'CONSOLIDADO_' . normalizarNombreArchivo($codigoInstrumento ?: $nombreInstrumento) . '_' . normalizarNombreArchivo($periodoReporte) . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo "\xEF\xBB\xBF";
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <style>
            table{border-collapse:collapse;font-family:Arial, sans-serif;font-size:11pt}
            th,td{border:1px solid #000;padding:6px;text-align:center;vertical-align:middle}
            .dark{background:#404040;color:#fff;font-weight:bold}
            .gray{background:#d9d9d9;font-weight:bold}
            .left{text-align:left}.bold{font-weight:bold}.ok{color:#008000;font-weight:bold}.bad{color:#c00000;font-weight:bold}.warn{color:#9c6500;font-weight:bold}
        </style>
    </head>
    <body>
        <table>
            <tr><td class="dark bold">TÍTULO</td><td colspan="7" class="gray bold">REPORTE CONSOLIDADO <?= h($nombreInstrumento) ?></td></tr>
            <tr><td class="dark bold">TIPO</td><td colspan="7" class="gray bold"><?= h($nombreTipoContenido) ?></td></tr>
            <tr><td class="dark bold">PERÍODO</td><td colspan="7" class="gray bold"><?= h($periodoReporte) ?></td></tr>
            <tr><td class="dark bold">ESTABLECIMIENTO</td><td colspan="7" class="gray bold"><?= h($nombreEstablecimiento) ?></td></tr>
            <tr><td colspan="8"></td></tr>
            <tr><td colspan="8" class="dark bold">PORCENTAJE DE CUMPLIMIENTO</td></tr>
            <tr>
                <th>MES</th>
                <th>MUESTRA PROGRAMADA</th>
                <th>APLICADAS</th>
                <th>CUMPLIDAS</th>
                <th>NO CUMPLIDAS</th>
                <th>PENDIENTES</th>
                <th>% CUMPLIMIENTO</th>
                <th>RESULTADO</th>
            </tr>
            <?php foreach ($consolidado as $m): ?>
                <?php $clase = $m['resultado'] === 'Cumple' ? 'ok' : ($m['resultado'] === 'No cumple' ? 'bad' : 'warn'); ?>
                <tr>
                    <td><?= h(mesNombre((int)$m['mes'])) ?></td>
                    <td class="bold"><?= (int)$m['muestra_programada'] ?></td>
                    <td><?= (int)$m['aplicadas'] ?></td>
                    <td><?= (int)$m['cumplidas'] ?></td>
                    <td><?= (int)$m['no_cumplidas'] ?></td>
                    <td><?= (int)$m['pendientes'] ?></td>
                    <td><?= h(formatearPorcentaje($m['porcentaje_cumplimiento'])) ?></td>
                    <td class="<?= h($clase) ?>"><?= h($m['resultado']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="gray bold">
                <td>TOTAL ANUAL</td>
                <td><?= (int)$totalProgramadas ?></td>
                <td><?= (int)$totalAplicadas ?></td>
                <td><?= (int)$totalCumplidas ?></td>
                <td><?= (int)$totalNoCumplidas ?></td>
                <td><?= (int)$totalPendientes ?></td>
                <td><?= h(formatearPorcentaje($pctAnualCumplimiento)) ?></td>
                <td><?= h($resultadoAnual) ?></td>
            </tr>
        </table>
    </body>
    </html>
    <?php
    exit();
}

$queryExport = $_GET;
unset($queryExport['umbral_manual'], $queryExport['punto_verificacion_id'], $queryExport['anio']);
$queryExport['export'] = 'excel';
$urlExport = basename($_SERVER['PHP_SELF']) . '?' . http_build_query($queryExport);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Consolidado mensual</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--green:#198754;--yellow:#ffc107;--red:#dc3545;--radius:16px;--shadow:0 10px 24px rgba(15,23,42,.065)}
        body{background:var(--bg);color:var(--navy)}
        .page-shell{padding:.9rem 1.1rem 2rem}.card-pro{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}
        .hero{border-top:4px solid var(--yellow)}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}
        .btn-round{border-radius:12px}.form-label{font-size:.75rem;font-weight:900;color:#26364f}.text-muted-2{color:#475569}
        .kpi-card{border:1px solid var(--border);border-radius:16px;background:#fff;padding:.9rem;min-height:88px}.kpi-card .val{font-size:1.45rem;font-weight:950;line-height:1}
        .table-consolidado th{font-size:.72rem;text-transform:uppercase;letter-spacing:.04rem;color:#334155;background:#f8fafc;white-space:nowrap}.table-consolidado td{vertical-align:middle}
        .report-head{border:1px solid #cbd5e1;border-radius:18px;overflow:hidden;background:#fff}.report-row{display:grid;grid-template-columns:190px 1fr;border-bottom:1px solid #e2e8f0}.report-row:last-child{border-bottom:0}.report-label{background:#3f3f46;color:#fff;font-weight:950;text-align:center;padding:.55rem}.report-value{background:#e5e7eb;text-align:center;font-weight:800;padding:.55rem}
        .status-pill{display:inline-flex;align-items:center;gap:.28rem;border-radius:999px;padding:.25rem .55rem;font-size:.76rem;font-weight:800;border:1px solid transparent}.status-ok{background:#dcfce7;color:#166534;border-color:#86efac}.status-bad{background:#fee2e2;color:#991b1b;border-color:#fecaca}.status-warn{background:#fef3c7;color:#92400e;border-color:#fde68a}.status-empty{background:#f1f5f9;color:#475569;border-color:#cbd5e1}
        .progress-mini{height:9px;border-radius:999px;background:#e2e8f0;overflow:hidden}.progress-mini span{display:block;height:100%;background:#198754;border-radius:999px}.progress-mini.bad span{background:#dc3545}.progress-mini.warn span{background:#ffc107}
        .table-responsive{border-radius:16px;border:1px solid #e2e8f0}.sticky-actions{position:sticky;top:0;z-index:2;background:rgba(244,247,251,.92);backdrop-filter:blur(6px);padding:.5rem 0}
        .kpi-card.resumen-click{cursor:pointer;position:relative;overflow:hidden;transition:all .22s ease}.kpi-card.resumen-click:hover{transform:translateY(-3px);box-shadow:0 14px 32px rgba(15,23,42,.12);border-color:#bfdbfe}.kpi-card.resumen-click::after{content:'Ver gráfico';position:absolute;right:.7rem;bottom:.45rem;font-size:.65rem;font-weight:800;color:#94a3b8;text-transform:uppercase;letter-spacing:.04rem}.kpi-icon{width:34px;height:34px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:#f1f5f9;color:#334155}.chart-card{border:1px solid #e2e8f0;border-radius:18px;background:#fff;padding:1rem;height:100%;box-shadow:0 8px 20px rgba(15,23,42,.045)}.chart-title{font-size:.78rem;font-weight:900;text-transform:uppercase;letter-spacing:.05rem;color:#475569}.chart-canvas-wrap{position:relative;min-height:295px}.modal-chart .modal-content{border-radius:22px}.metric-badge{display:inline-flex;gap:.35rem;align-items:center;border:1px solid #e2e8f0;border-radius:999px;padding:.28rem .65rem;background:#f8fafc;font-size:.78rem;font-weight:800;color:#334155}.tabla-grafico th{font-size:.72rem;text-transform:uppercase;color:#475569;background:#f8fafc}.tabla-grafico td{font-size:.86rem}.mini-help{font-size:.78rem;color:#64748b}
        @media(max-width:768px){.page-shell{padding:.65rem}.hero .btn{width:100%}.report-row{grid-template-columns:1fr}.report-label{text-align:left}.report-value{text-align:left}.table-consolidado{min-width:980px}}
    </style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación APS / Consolidado mensual</div>
                    <h1 class="h4 fw-bold mb-1">Consolidado de pautas aplicadas por mes</h1>
                    <p class="text-muted mb-0 small">Calcula muestra programada, aplicadas, cumplidas, pendientes, cobertura y cumplimiento mensual.</p>
                </div>
                <div class="d-flex flex-wrap gap-2 justify-content-xl-end">
                    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round btn-sm"><i class="bi bi-ui-checks-grid me-1"></i>Diseño de pautas</a>
                    <a href="AcreditacionAplicarPautas.php<?= $instrumentoId > 0 ? '?instrumento_id='.(int)$instrumentoId : '' ?>" class="btn btn-outline-success btn-round btn-sm"><i class="bi bi-clipboard-check me-1"></i>Ir a aplicar</a>
                    <a href="<?= h($urlExport) ?>" class="btn btn-primary btn-round btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Exportar Excel</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-3">
            <div class="card card-pro sticky-actions">
                <div class="card-body p-3">
                    <h2 class="h6 fw-bold mb-3"><i class="bi bi-funnel me-1"></i>Filtros del consolidado</h2>
                    <form method="GET" class="d-grid gap-2">
                        <div>
                            <label class="form-label">Buscar por</label>
                            <select name="tipo_contenido" class="form-select rounded-3" onchange="this.form.instrumento_id.value='0'; this.form.submit();">
                                <option value="pautas" <?= $tipoContenido === 'pautas' ? 'selected' : '' ?>>Pautas de observación</option>
                                <option value="induccion" <?= $tipoContenido === 'induccion' ? 'selected' : '' ?>>Inducciones / evaluaciones</option>
                                <option value="todos" <?= $tipoContenido === 'todos' ? 'selected' : '' ?>>Todas vigentes</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Pauta / inducción</label>
                            <select name="instrumento_id" class="form-select rounded-3">
                                <option value="0">Todas las opciones vigentes del tipo seleccionado</option>
                                <?php foreach ($instrumentos as $ins): ?>
                                    <?php if (!instrumentoCoincideTipoConsolidado($ins, $tipoContenido)) { continue; } ?>
                                    <option value="<?= (int)$ins['id'] ?>" <?= $instrumentoId === (int)$ins['id'] ? 'selected' : '' ?>><?= h(($ins['codigo'] ?: 'S/C') . ' · ' . $ins['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Solo se muestran instrumentos vigentes/no eliminados.</div>
                        </div>
                        <div>
                            <label class="form-label">Establecimiento</label>
                            <select name="establecimiento_id" class="form-select rounded-3">
                                <option value="0">Todos</option>
                                <?php foreach ($establecimientos as $id => $nombre): ?>
                                    <option value="<?= (int)$id ?>" <?= $establecimientoId === (int)$id ? 'selected' : '' ?>><?= h($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">Fecha desde</label>
                                <input type="date" name="fecha_desde" class="form-control rounded-3" value="<?= h($fechaDesde) ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label">Fecha hasta</label>
                                <input type="date" name="fecha_hasta" class="form-control rounded-3" value="<?= h($fechaHasta) ?>">
                            </div>
                        </div>
                        <div>
                            <label class="form-label">Muestra mensual</label>
                            <input type="number" min="0" name="muestra_programada" class="form-control rounded-3" value="<?= (int)$muestraProgramada ?>">
                        </div>
                        <button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Generar consolidado</button>
                        <a class="btn btn-outline-secondary btn-round" href="AcreditacionConsolidadoPautas.php">Limpiar</a>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-9">
            <div class="report-head mb-3">
                <div class="report-row"><div class="report-label">TÍTULO</div><div class="report-value">REPORTE CONSOLIDADO <?= h($nombreInstrumento) ?></div></div>
                <div class="report-row"><div class="report-label">TIPO</div><div class="report-value"><?= h($nombreTipoContenido) ?></div></div>
                <div class="report-row"><div class="report-label">PERÍODO</div><div class="report-value"><?= h($periodoReporte) ?></div></div>
                <div class="report-row"><div class="report-label">ESTABLECIMIENTO</div><div class="report-value"><?= h($nombreEstablecimiento) ?></div></div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="programadas" data-titulo="Programadas" data-icono="calendar-check">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">Programadas</div><div class="val"><?= (int)$totalProgramadas ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-calendar-check"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="aplicadas" data-titulo="Aplicadas" data-icono="clipboard-check">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">Aplicadas</div><div class="val text-primary"><?= (int)$totalAplicadas ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-clipboard-check"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="cumplidas" data-titulo="Cumplidas" data-icono="check-circle">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">Cumplidas</div><div class="val text-success"><?= (int)$totalCumplidas ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-check-circle"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="no_cumplidas" data-titulo="No cumplidas" data-icono="x-circle">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">No cumplidas</div><div class="val text-danger"><?= (int)$totalNoCumplidas ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-x-circle"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="cobertura" data-titulo="Cobertura" data-icono="pie-chart">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">Cobertura</div><div class="val text-info"><?= h(formatearPorcentaje($pctAnualCobertura)) ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-pie-chart"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-2">
                    <div class="kpi-card resumen-click" data-campo="cumplimiento" data-titulo="Cumplimiento" data-icono="activity">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><div class="small text-muted">Cumplimiento</div><div class="val <?= ($pctAnualCumplimiento !== null && $pctAnualCumplimiento >= $umbral) ? 'text-success' : 'text-danger' ?>"><?= h(formatearPorcentaje($pctAnualCumplimiento)) ?></div></div>
                            <div class="kpi-icon"><i class="bi bi-activity"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-pro">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-3">
                        <div>
                            <div class="section-label mb-1">Porcentaje de cumplimiento</div>
                            <h2 class="h5 fw-bold mb-0">Resumen mensual</h2>
                            <div class="small text-muted">La muestra mensual se interpreta como mínimo programado. Si aplicas menos, queda pendiente o muestra incompleta.</div>
                        </div>
                        <span class="status-pill <?= $resultadoAnual === 'Cumple' ? 'status-ok' : ($resultadoAnual === 'Revisar' ? 'status-warn' : 'status-empty') ?>"><i class="bi bi-clipboard-data"></i>Resultado anual: <?= h($resultadoAnual) ?></span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-consolidado align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Mes</th>
                                    <th class="text-center">Muestra programada</th>
                                    <th class="text-center">Aplicadas</th>
                                    <th class="text-center">Cumplidas</th>
                                    <th class="text-center">No cumplidas</th>
                                    <th class="text-center">Pendientes</th>
                                    <th style="min-width:170px">% Cumplimiento</th>
                                    <th style="min-width:150px">% Cobertura</th>
                                    <th>Resultado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($consolidado as $m): ?>
                                    <?php
                                        $pct = $m['porcentaje_cumplimiento'];
                                        $cov = $m['porcentaje_cobertura'];
                                        $res = (string)$m['resultado'];
                                        $statusClass = $res === 'Cumple' ? 'status-ok' : ($res === 'No cumple' ? 'status-bad' : ($res === 'Sin registro' ? 'status-empty' : 'status-warn'));
                                        $barClass = ($pct !== null && $pct >= $umbral) ? '' : 'bad';
                                        if ($res === 'Cumple, muestra incompleta') { $barClass = 'warn'; }
                                    ?>
                                    <tr>
                                        <td class="fw-bold"><?= h(mesNombre((int)$m['mes'])) ?></td>
                                        <td class="text-center fw-bold"><?= (int)$m['muestra_programada'] ?></td>
                                        <td class="text-center"><?= (int)$m['aplicadas'] ?></td>
                                        <td class="text-center text-success fw-bold"><?= (int)$m['cumplidas'] ?></td>
                                        <td class="text-center text-danger fw-bold"><?= (int)$m['no_cumplidas'] ?></td>
                                        <td class="text-center <?= (int)$m['pendientes'] > 0 ? 'text-warning fw-bold' : 'text-muted' ?>"><?= (int)$m['pendientes'] ?></td>
                                        <td>
                                            <div class="d-flex justify-content-between small mb-1"><span><?= h(formatearPorcentaje($pct)) ?></span><span>Umbral <?= h(formatearPorcentaje($umbral)) ?></span></div>
                                            <div class="progress-mini <?= h($barClass) ?>"><span style="width:<?= $pct !== null ? max(0, min(100, $pct)) : 0 ?>%"></span></div>
                                        </td>
                                        <td>
                                            <div class="d-flex justify-content-between small mb-1"><span><?= h(formatearPorcentaje($cov)) ?></span><span><?= (int)$m['aplicadas'] ?>/<?= (int)$m['muestra_programada'] ?></span></div>
                                            <div class="progress-mini"><span style="width:<?= $cov !== null ? max(0, min(100, $cov)) : 0 ?>%"></span></div>
                                        </td>
                                        <td><span class="status-pill <?= h($statusClass) ?>"><?= h($res) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold table-light">
                                    <td>Total anual</td>
                                    <td class="text-center"><?= (int)$totalProgramadas ?></td>
                                    <td class="text-center"><?= (int)$totalAplicadas ?></td>
                                    <td class="text-center text-success"><?= (int)$totalCumplidas ?></td>
                                    <td class="text-center text-danger"><?= (int)$totalNoCumplidas ?></td>
                                    <td class="text-center text-warning"><?= (int)$totalPendientes ?></td>
                                    <td><?= h(formatearPorcentaje($pctAnualCumplimiento)) ?></td>
                                    <td><?= h(formatearPorcentaje($pctAnualCobertura)) ?></td>
                                    <td><?= h($resultadoAnual) ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="alert alert-info rounded-4 mt-3 mb-0 small">
                        <strong>Lectura:</strong> “Muestra programada” es la cantidad mínima mensual definida para evaluar. “% cumplimiento” se calcula sobre pautas aplicadas/finalizadas. “% cobertura” mide si se aplicó la muestra mensual completa. Este consolidado excluye instrumentos eliminados, anulados o inactivos.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

 
<div class="modal fade modal-chart" id="modalGraficoResumen" tabindex="-1" aria-labelledby="modalGraficoResumenLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <div class="section-label mb-1">Detalle gráfico del consolidado</div>
                    <h5 class="modal-title fw-bold" id="modalGraficoResumenLabel">Detalle del indicador</h5>
                    <div class="mini-help" id="modalGraficoSubtitulo">Seleccione una tarjeta para revisar su comportamiento mensual.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3 p-lg-4">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-lg-4">
                        <div class="chart-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="chart-title">Gráfico redondo</div>
                                <span class="metric-badge" id="badgeValorActual">-</span>
                            </div>
                            <div class="chart-canvas-wrap">
                                <canvas id="graficoCircularResumen"></canvas>
                            </div>
                            <div class="mini-help mt-2" id="textoCircularResumen"></div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-8">
                        <div class="chart-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="chart-title">Línea mensual</div>
                                <span class="metric-badge" id="badgeTipoGrafico">Por mes</span>
                            </div>
                            <div class="chart-canvas-wrap">
                                <canvas id="graficoLineaResumen"></canvas>
                            </div>
                            <div class="mini-help mt-2">El gráfico lineal muestra solamente el campo seleccionado por mes.</div>
                        </div>
                    </div>
                </div>

                <div class="chart-card">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-2">
                        <div>
                            <div class="chart-title">Detalle mensual</div>
                            <div class="mini-help" id="tablaDetalleTexto">Tabla del campo seleccionado.</div>
                        </div>
                        <span class="metric-badge">Umbral: <?= h(formatearPorcentaje($umbral)) ?></span>
                    </div>
                    <div class="table-responsive border rounded-4">
                        <table class="table table-sm table-hover align-middle tabla-grafico mb-0">
                            <thead>
                                <tr>
                                    <th>Mes</th>
                                    <th class="text-center" id="thCampoSeleccionado">Valor</th>
                                    <th class="text-center">Programadas</th>
                                    <th class="text-center">Aplicadas</th>
                                    <th class="text-center">Cumplidas</th>
                                    <th class="text-center">No cumplidas</th>
                                    <th class="text-center">Resultado</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDetalleGrafico"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const datosMensualesConsolidado = <?= json_encode($datosGraficoMensual, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const totalesConsolidado = <?= json_encode($totalesGrafico, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    let chartCircularResumen = null;
    let chartLineaResumen = null;

    const camposConfig = {
        programadas: {
            titulo: 'Programadas',
            tipo: 'numero',
            color: '#0f172a',
            colorSuave: '#cbd5e1',
            descripcion: 'Muestra programada por mes.',
            circular: () => ({
                labels: ['Programadas', 'Sin programar'],
                data: [Number(totalesConsolidado.programadas || 0), 0],
                texto: 'Total de pautas programadas para el período filtrado.'
            })
        },
        aplicadas: {
            titulo: 'Aplicadas',
            tipo: 'numero',
            color: '#0d6efd',
            colorSuave: '#dbeafe',
            descripcion: 'Pautas aplicadas por mes.',
            circular: () => {
                const aplicadas = Number(totalesConsolidado.aplicadas || 0);
                const programadas = Number(totalesConsolidado.programadas || 0);
                return {
                    labels: ['Aplicadas', 'No aplicadas'],
                    data: [aplicadas, Math.max(0, programadas - aplicadas)],
                    texto: 'Comparación entre pautas aplicadas y pautas programadas.'
                };
            }
        },
        cumplidas: {
            titulo: 'Cumplidas',
            tipo: 'numero',
            color: '#198754',
            colorSuave: '#dcfce7',
            descripcion: 'Pautas cumplidas por mes.',
            circular: () => {
                const cumplidas = Number(totalesConsolidado.cumplidas || 0);
                const aplicadas = Number(totalesConsolidado.aplicadas || 0);
                return {
                    labels: ['Cumplidas', 'Resto aplicadas'],
                    data: [cumplidas, Math.max(0, aplicadas - cumplidas)],
                    texto: 'Comparación entre pautas cumplidas y el total de pautas aplicadas.'
                };
            }
        },
        no_cumplidas: {
            titulo: 'No cumplidas',
            tipo: 'numero',
            color: '#dc3545',
            colorSuave: '#fee2e2',
            descripcion: 'Pautas no cumplidas por mes.',
            circular: () => {
                const noCumplidas = Number(totalesConsolidado.no_cumplidas || 0);
                const aplicadas = Number(totalesConsolidado.aplicadas || 0);
                return {
                    labels: ['No cumplidas', 'Resto aplicadas'],
                    data: [noCumplidas, Math.max(0, aplicadas - noCumplidas)],
                    texto: 'Comparación entre pautas no cumplidas y el total de pautas aplicadas.'
                };
            }
        },
        cobertura: {
            titulo: 'Cobertura',
            tipo: 'porcentaje',
            color: '#0dcaf0',
            colorSuave: '#cffafe',
            descripcion: 'Porcentaje de cobertura por mes: aplicadas sobre programadas.',
            circular: () => {
                const cobertura = Number(totalesConsolidado.cobertura || 0);
                return {
                    labels: ['Cobertura', 'Restante a 100%'],
                    data: [Math.max(0, Math.min(100, cobertura)), Math.max(0, 100 - cobertura)],
                    texto: 'Mide si se aplicó la muestra programada para el período filtrado.'
                };
            }
        },
        cumplimiento: {
            titulo: 'Cumplimiento',
            tipo: 'porcentaje',
            color: '#198754',
            colorSuave: '#dcfce7',
            descripcion: 'Porcentaje de cumplimiento por mes: cumplidas sobre aplicadas.',
            circular: () => {
                const cumplimiento = Number(totalesConsolidado.cumplimiento || 0);
                return {
                    labels: ['Cumplimiento', 'Restante a 100%'],
                    data: [Math.max(0, Math.min(100, cumplimiento)), Math.max(0, 100 - cumplimiento)],
                    texto: 'Mide la proporción de pautas cumplidas respecto de las pautas aplicadas.'
                };
            }
        }
    };

    function valorCampo(item, campo) {
        const valor = item[campo];
        if (valor === null || valor === undefined || valor === '') {
            return null;
        }
        return Number(valor);
    }

    function formatearValorGrafico(campo, valor) {
        const cfg = camposConfig[campo] || { tipo: 'numero' };
        if (valor === null || valor === undefined || Number.isNaN(Number(valor))) {
            return '-';
        }
        if (cfg.tipo === 'porcentaje') {
            return Number(valor).toLocaleString('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
        }
        return Number(valor).toLocaleString('es-CL');
    }

    function claseResultado(resultado) {
        if (resultado === 'Cumple') return 'status-pill status-ok';
        if (resultado === 'No cumple') return 'status-pill status-bad';
        if (resultado === 'Sin registro') return 'status-pill status-empty';
        return 'status-pill status-warn';
    }

    function destruirGraficos() {
        if (chartCircularResumen) {
            chartCircularResumen.destroy();
            chartCircularResumen = null;
        }
        if (chartLineaResumen) {
            chartLineaResumen.destroy();
            chartLineaResumen = null;
        }
    }

    function renderTablaDetalle(campo) {
        const cfg = camposConfig[campo];
        const tbody = document.getElementById('tbodyDetalleGrafico');
        const thCampo = document.getElementById('thCampoSeleccionado');
        const tablaTexto = document.getElementById('tablaDetalleTexto');

        thCampo.textContent = cfg.titulo;
        tablaTexto.textContent = cfg.descripcion;
        tbody.innerHTML = '';

        datosMensualesConsolidado.forEach(item => {
            const valor = valorCampo(item, campo);
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="fw-bold">${item.mes_nombre}</td>
                <td class="text-center fw-bold">${formatearValorGrafico(campo, valor)}</td>
                <td class="text-center">${Number(item.programadas || 0).toLocaleString('es-CL')}</td>
                <td class="text-center text-primary fw-bold">${Number(item.aplicadas || 0).toLocaleString('es-CL')}</td>
                <td class="text-center text-success fw-bold">${Number(item.cumplidas || 0).toLocaleString('es-CL')}</td>
                <td class="text-center text-danger fw-bold">${Number(item.no_cumplidas || 0).toLocaleString('es-CL')}</td>
                <td class="text-center"><span class="${claseResultado(item.resultado)}">${item.resultado}</span></td>
            `;
            tbody.appendChild(tr);
        });
    }

    function abrirGraficoResumen(campo) {
        const cfg = camposConfig[campo];
        if (!cfg) return;

        destruirGraficos();

        const labels = datosMensualesConsolidado.map(item => item.mes);
        const valoresLinea = datosMensualesConsolidado.map(item => valorCampo(item, campo));
        const datosCircular = cfg.circular();
        const valorActual = totalesConsolidado[campo];

        document.getElementById('modalGraficoResumenLabel').textContent = `${cfg.titulo} - detalle por mes`;
        document.getElementById('modalGraficoSubtitulo').textContent = cfg.descripcion;
        document.getElementById('badgeValorActual').textContent = `${cfg.titulo}: ${formatearValorGrafico(campo, valorActual)}`;
        document.getElementById('badgeTipoGrafico').textContent = cfg.tipo === 'porcentaje' ? 'Porcentaje mensual' : 'Cantidad mensual';
        document.getElementById('textoCircularResumen').textContent = datosCircular.texto;

        const ctxCircular = document.getElementById('graficoCircularResumen').getContext('2d');
        chartCircularResumen = new Chart(ctxCircular, {
            type: 'doughnut',
            data: {
                labels: datosCircular.labels,
                datasets: [{
                    data: datosCircular.data,
                    backgroundColor: [cfg.color, cfg.colorSuave],
                    borderColor: ['#ffffff', '#ffffff'],
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.label}: ${formatearValorGrafico(campo, context.raw)}`;
                            }
                        }
                    }
                }
            }
        });

        const ctxLinea = document.getElementById('graficoLineaResumen').getContext('2d');
        chartLineaResumen = new Chart(ctxLinea, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: cfg.titulo,
                    data: valoresLinea,
                    borderColor: cfg.color,
                    backgroundColor: cfg.colorSuave,
                    pointBackgroundColor: cfg.color,
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.35,
                    fill: true,
                    spanGaps: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        suggestedMax: cfg.tipo === 'porcentaje' ? 100 : undefined,
                        ticks: {
                            callback: function(value) {
                                return cfg.tipo === 'porcentaje' ? value + '%' : value;
                            }
                        }
                    }
                },
                plugins: {
                    legend: { display: true },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${cfg.titulo}: ${formatearValorGrafico(campo, context.raw)}`;
                            }
                        }
                    }
                }
            }
        });

        renderTablaDetalle(campo);

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGraficoResumen'));
        modal.show();
    }

    document.querySelectorAll('.resumen-click').forEach(card => {
        card.addEventListener('click', function() {
            abrirGraficoResumen(this.dataset.campo);
        });
    });
</script>
</body>
</html>
