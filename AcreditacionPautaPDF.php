<?php












if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;
if (!$dbAcreditacion instanceof mysqli || !$dbPrincipal instanceof mysqli) {
    die('Error: no se encontraron las conexiones $conn_acreditacion y $conn en DB/conexion.php');
}

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function limpiar($v): string { return trim((string)$v); }
function entero($v, int $d=0): int { return is_numeric($v) ? (int)$v : $d; }
function decimalValor($v, float $d=0): float { if ($v === null || $v === '') return $d; $v=str_replace(',','.',(string)$v); return is_numeric($v) ? (float)$v : $d; }
function fechaChile(?string $f): string { if(!$f) return '-'; $ts=strtotime($f); return $ts ? date('d-m-Y',$ts) : '-'; }
function fechaHoraChile(?string $f): string { if(!$f) return '-'; $ts=strtotime($f); return $ts ? date('d-m-Y H:i',$ts) : '-'; }
function fechaInput(?string $f): string { if(!$f) return ''; $ts=strtotime($f); return $ts ? date('Y-m-d',$ts) : ''; }
function mesNombre(int $m): string { $n=[1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre']; return $n[$m] ?? '-'; }
function normalizarArchivo(string $s): string { $s=strtoupper(trim($s)); $s=str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'],['A','E','I','O','U','N','U'],$s); $s=preg_replace('/[^A-Z0-9]+/','_',$s); return trim((string)$s,'_') ?: 'DOCUMENTO'; }
function contieneTexto(string $haystack, string $needle): bool {
    if($needle==='') return true;
    if(function_exists('mb_stripos')) return mb_stripos($haystack,$needle,0,'UTF-8')!==false;
    return stripos($haystack,$needle)!==false;
}
function bindParams(mysqli_stmt $stmt, string $types, array $params): bool { if($types==='') return true; $refs=[]; foreach($params as $k=>$v){ $refs[$k]=&$params[$k]; } return $stmt->bind_param($types, ...$refs); }

function existeTabla(mysqli $db, string $tabla): bool {
    if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla)) return false;
    $r=$db->query("SHOW TABLES LIKE '".$db->real_escape_string($tabla)."'");
    return $r && $r->num_rows>0;
}
function columnasTabla(mysqli $db, string $tabla): array {
    if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla) || !existeTabla($db,$tabla)) return [];
    $cols=[]; $r=$db->query("SHOW COLUMNS FROM `{$tabla}`"); if($r){ while($row=$r->fetch_assoc()) $cols[]=$row['Field']; }
    return $cols;
}
function existeColumna(mysqli $db, string $tabla, string $col): bool { return in_array($col, columnasTabla($db,$tabla), true); }
function columnaDisponible(mysqli $db, string $tabla, array $posibles): ?string { $cols=columnasTabla($db,$tabla); foreach($posibles as $p){ if(in_array($p,$cols,true)) return $p; } return null; }
function colSql(mysqli $db, string $tabla, string $alias, string $col, string $as, string $fallback='NULL'): string { return existeColumna($db,$tabla,$col) ? "{$alias}.`{$col}` AS `{$as}`" : "{$fallback} AS `{$as}`"; }
function exprCol(mysqli $db, string $tabla, string $alias, string $col, string $fallback='NULL'): string { return existeColumna($db,$tabla,$col) ? "{$alias}.`{$col}`" : $fallback; }
function exprNullIfCol(mysqli $db, string $tabla, string $alias, string $col): string { return existeColumna($db,$tabla,$col) ? "NULLIF(TRIM({$alias}.`{$col}`),'')" : "NULL"; }

function usuarioIdSesion(): int {
    foreach(['id_usuario','usuario_id','id_user','user_id','id'] as $k){ if(isset($_SESSION[$k]) && is_numeric($_SESSION[$k]) && (int)$_SESSION[$k]>0) return (int)$_SESSION[$k]; }
    if(isset($_SESSION['usuario']['id_usuario'])) return (int)$_SESSION['usuario']['id_usuario'];
    return 0;
}
if(usuarioIdSesion()<=0){ header('Location: index.php'); exit(); }

if(!function_exists('usuarioTienePermiso')){
    function usuarioTienePermiso($menu_item, $componente=null): bool {
        $menu_permissions=$_SESSION['menu_permissions'] ?? [];
        if($componente!==null) return isset($menu_permissions[$menu_item]) && in_array($componente,(array)$menu_permissions[$menu_item],true);
        return isset($menu_permissions[$menu_item]);
    }
}
function tienePermisoAcreditacion(?string $componente=null): bool {
    $mods=['Acreditación','Acreditacion','Acreditación APS','Acreditacion APS'];
    foreach($mods as $m){ if($componente===null && usuarioTienePermiso($m)) return true; if($componente!==null && usuarioTienePermiso($m,$componente)) return true; }
    return false;
}
$rolSesion=(int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? $_SESSION['id_rol'] ?? ($_SESSION['usuario']['tipos_roles'] ?? 0));
$rolNombre=strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? $_SESSION['perfil'] ?? ($_SESSION['usuario']['rol'] ?? '')));
$esAdmin=$rolSesion===1 || strpos($rolNombre,'admin')!==false || strpos($rolNombre,'super')!==false;
$puedeVer=$esAdmin || tienePermisoAcreditacion() || tienePermisoAcreditacion('Ver Pautas Aplicadas') || tienePermisoAcreditacion('Ver Aplicaciones Pautas') || tienePermisoAcreditacion('Estadísticas Pautas') || tienePermisoAcreditacion('Reportes Acreditación') || tienePermisoAcreditacion('Pautas de Observación');
if(!$puedeVer){ header('Location: menu.php?error=acceso_denegado'); exit(); }

function logoBase64APS(): string {
    $posibles=[__DIR__.'/img/LogoCorp.png', __DIR__.'/img/logoAPS.png', __DIR__.'/img/LogoAPS.png', __DIR__.'/assets/img/logo.png'];
    foreach($posibles as $p){
        if(is_file($p)){
            $mime=function_exists('mime_content_type') ? mime_content_type($p) : 'image/png';
            return 'data:'.$mime.';base64,'.base64_encode((string)file_get_contents($p));
        }
    }
    return '';
}
function firmaSrc(?string $firma): string {
    $firma=trim((string)$firma); if($firma==='') return '';
    if(strpos($firma,'data:image')===0) return $firma;
    if(preg_match('/^[A-Za-z0-9+\/\r\n=]+$/',$firma)) return 'data:image/png;base64,'.preg_replace('/\s+/','',$firma);
    return $firma;
}
function usuarioExpr(mysqli $db, string $alias): string {
    if(!existeTabla($db,'usuarios')) return "NULL";
    $cols=columnasTabla($db,'usuarios');
    if(in_array('nombre_completo',$cols,true)) return "NULLIF(TRIM({$alias}.`nombre_completo`),'')";
    if(in_array('nombres',$cols,true) && in_array('apellidos',$cols,true)) return "NULLIF(TRIM(CONCAT_WS(' ',{$alias}.`nombres`,{$alias}.`apellidos`)),'')";
    if(in_array('nombre',$cols,true) && in_array('apellido',$cols,true)) return "NULLIF(TRIM(CONCAT_WS(' ',{$alias}.`nombre`,{$alias}.`apellido`)),'')";
    if(in_array('nombre',$cols,true)) return "NULLIF(TRIM({$alias}.`nombre`),'')";
    if(in_array('usuario',$cols,true)) return "NULLIF(TRIM({$alias}.`usuario`),'')";
    return "NULL";
}
function usuarioIdCol(mysqli $db): ?string { return columnaDisponible($db,'usuarios',['id_usuario','id','usuario_id','id_user']); }
function obtenerUsuarioNombre(mysqli $db, int $id): string {
    static $cache=[]; if($id<=0) return '-'; if(isset($cache[$id])) return $cache[$id];
    $idCol=usuarioIdCol($db); if(!$idCol) return $cache[$id]='Usuario '.$id;
    $expr=usuarioExpr($db,'u');
    $sql="SELECT COALESCE({$expr}, CONCAT('Usuario ',`{$idCol}`)) AS nombre FROM usuarios u WHERE u.`{$idCol}`=? LIMIT 1";
    $stmt=$db->prepare($sql); if(!$stmt) return $cache[$id]='Usuario '.$id;
    $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $cache[$id]=($row['nombre'] ?? ('Usuario '.$id));
}
function tablaEstablecimientos(mysqli $db): string { if(existeTabla($db,'establecimientos')) return 'establecimientos'; if(existeTabla($db,'establecimiento')) return 'establecimiento'; return ''; }
function obtenerEstablecimientoNombre(mysqli $db, int $id): string {
    static $cache=[]; if($id<=0) return '-'; if(isset($cache[$id])) return $cache[$id];
    $t=tablaEstablecimientos($db); if($t==='') return $cache[$id]='-';
    $idCol=columnaDisponible($db,$t,['id','id_establecimiento','establecimiento_id']);
    $nomCol=columnaDisponible($db,$t,['nombre','establecimiento','nombre_establecimiento','descripcion','titulo']);
    if(!$idCol || !$nomCol) return $cache[$id]='-';
    $stmt=$db->prepare("SELECT `{$nomCol}` nombre FROM `{$t}` WHERE `{$idCol}`=? LIMIT 1"); if(!$stmt) return $cache[$id]='-';
    $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $cache[$id]=($row['nombre'] ?? '-');
}
function listarEstablecimientos(mysqli $db): array {
    $t=tablaEstablecimientos($db); if($t==='') return [];
    $idCol=columnaDisponible($db,$t,['id','id_establecimiento','establecimiento_id']);
    $nomCol=columnaDisponible($db,$t,['nombre','establecimiento','nombre_establecimiento','descripcion','titulo']);
    if(!$idCol || !$nomCol) return [];
    $where=''; if(existeColumna($db,$t,'activo')) $where=' WHERE COALESCE(`activo`,1)=1';
    $out=[]; $r=$db->query("SELECT `{$idCol}` id, `{$nomCol}` nombre FROM `{$t}` {$where} ORDER BY `{$nomCol}` ASC");
    if($r){ while($row=$r->fetch_assoc()) $out[]=$row; }
    return $out;
}
function esModalidadEvaluacion(array $row): bool {
    $m=strtolower((string)($row['modalidad_pauta'] ?? ''));
    $t=strtolower((string)($row['tipo_instrumento'] ?? ''));
    $lista=['lms_induccion','induccion','curso_induccion','curso','evaluacion','evaluacion_digital','formulario','lms','lms_individual','lms_masivo'];
    return in_array($m,$lista,true) || in_array($t,['lms','curso','evaluacion','formulario'],true);
}
function textoTipoRegistro(array $row): string { return esModalidadEvaluacion($row) ? 'Inducción / evaluación' : 'Pauta de observación'; }
function resultadoDesdeAplicacion(array $app): array {
    $cumple=null;
    if(array_key_exists('cumple',$app) && $app['cumple'] !== null && $app['cumple'] !== '') $cumple=(int)$app['cumple'];
    elseif(array_key_exists('cumple_umbral',$app) && $app['cumple_umbral'] !== null && $app['cumple_umbral'] !== '') $cumple=(int)$app['cumple_umbral'];
    $pct=decimalValor($app['porcentaje_cumplimiento'] ?? 0,0);
    if($cumple===null){ return ['Sin resultado','secondary','question-circle',$pct]; }
    return $cumple===1 ? ['Cumple / aprobado','success','check-circle',$pct] : ['No cumple / no aprobado','danger','x-circle',$pct];
}
function respuestaCanonica(string $r): string {
    $v=strtolower(trim($r));
    if(in_array($v,['si','sí','cumple','1','ok','correcta','verdadero'],true)) return 'si';
    if(in_array($v,['no','no_cumple','0','incorrecta','falso'],true)) return 'no';
    if(in_array($v,['na','n/a','no_aplica','no aplica'],true)) return 'na';
    return 'pendiente';
}
function respuestaEtiquetaChecklist(string $r): string { $c=respuestaCanonica($r); return $c==='si'?'Sí / Cumple':($c==='no'?'No / No cumple':($c==='na'?'N/A':'Pendiente')); }
function respuestaClaseChecklist(string $r): string { $c=respuestaCanonica($r); return $c==='si'?'ok':($c==='no'?'bad':($c==='na'?'na':'warn')); }
function notaDesdePorcentaje(float $pct): float { $pct=max(0,min(100,$pct)); return round(1.0 + (($pct/100)*6.0),1); }

function condicionInstrumentoVigente(mysqli $db): string {
    $w=[];
    if(existeColumna($db,'acreditacion_observacion_instrumentos','eliminado')) $w[]='COALESCE(i.eliminado,0)=0';
    if(existeColumna($db,'acreditacion_observacion_instrumentos','estado')) $w[]="COALESCE(i.estado,'activo') NOT IN ('eliminado','anulado','inactivo','borrado')";
    return $w ? implode(' AND ',$w) : '1=1';
}
function exprFechaCierre(mysqli $db, string $alias='app'): string {
    $p=[];
    foreach(['fecha_cierre','fecha_finalizacion','bloqueada_fecha','finalizada_at','updated_at','created_at','fecha_observacion'] as $c){ if(existeColumna($db,'acreditacion_observacion_aplicaciones',$c)) $p[]="{$alias}.`{$c}`"; }
    return $p ? 'COALESCE('.implode(',',$p).')' : 'NULL';
}
function condicionAplicacionFinalizada(mysqli $db, string $alias='app'): string {
    $or=[];
    if(existeColumna($db,'acreditacion_observacion_aplicaciones','estado')) $or[]="{$alias}.estado IN ('finalizada','cerrada','completada','terminada')";
    if(existeColumna($db,'acreditacion_observacion_aplicaciones','bloqueada')) $or[]="COALESCE({$alias}.bloqueada,0)=1";
    foreach(['fecha_cierre','fecha_finalizacion','finalizada_at'] as $c){ if(existeColumna($db,'acreditacion_observacion_aplicaciones',$c)) $or[]="{$alias}.`{$c}` IS NOT NULL"; }
    return $or ? '('.implode(' OR ',$or).')' : '1=1';
}
function condicionTipo(string $tipo): string {
    $eval="(COALESCE(i.modalidad_pauta,'') IN ('lms_induccion','induccion','curso_induccion','curso','evaluacion','evaluacion_digital','formulario','lms','lms_individual','lms_masivo') OR COALESCE(i.tipo_instrumento,'') IN ('lms','curso','evaluacion','formulario'))";
    if($tipo==='induccion') return $eval;
    if($tipo==='pauta') return "NOT {$eval}";
    return '1=1';
}
function selectApp(mysqli $db, string $col, string $as, string $fallback='NULL'): string { return colSql($db,'acreditacion_observacion_aplicaciones','app',$col,$as,$fallback); }
function selectInst(mysqli $db, string $col, string $as, string $fallback='NULL'): string { return colSql($db,'acreditacion_observacion_instrumentos','i',$col,$as,$fallback); }

function listarInstrumentosDisponibles(mysqli $db): array {
    if(!existeTabla($db,'acreditacion_observacion_aplicaciones') || !existeTabla($db,'acreditacion_observacion_instrumentos')) return [];
    $where=condicionAplicacionFinalizada($db,'app').' AND '.condicionInstrumentoVigente($db);
    $sql="SELECT DISTINCT i.id, COALESCE(i.codigo,'') codigo, COALESCE(i.nombre,'Sin nombre') nombre, COALESCE(i.version,'1.0') version, COALESCE(i.tipo_instrumento,'') tipo_instrumento, COALESCE(i.modalidad_pauta,'') modalidad_pauta
          FROM acreditacion_observacion_aplicaciones app
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id=app.instrumento_id
          WHERE {$where}
          ORDER BY i.nombre ASC, i.codigo ASC, i.version ASC";
    $out=[]; $r=$db->query($sql); if($r){ while($row=$r->fetch_assoc()) $out[]=$row; }
    return $out;
}

function construirQueryListado(mysqli $db, array $filtros, array &$params, string &$types): string {
    $params=[]; $types='';
    $fechaExpr=exprFechaCierre($db,'app');

     
     
    $funcExpr="COALESCE(".implode(',',[
        exprNullIfCol($db,'acreditacion_observacion_aplicaciones','app','funcionario_observado'),
        exprNullIfCol($db,'acreditacion_observacion_aplicaciones','app','funcionario_observado_nombre'),
        exprNullIfCol($db,'acreditacion_observacion_aplicaciones','app','nombre_paciente'),
        "'Sin funcionario'"
    ]).")";

    $respJoin=''; $respSelect='0 AS respuestas_total';
    $parts=[];
    if(existeTabla($db,'acreditacion_lms_respuestas_detalle')) $parts[]="SELECT aplicacion_id, COUNT(DISTINCT item_id) total FROM acreditacion_lms_respuestas_detalle GROUP BY aplicacion_id";
    if(existeTabla($db,'acreditacion_observacion_respuestas')) $parts[]="SELECT aplicacion_id, COUNT(DISTINCT item_id) total FROM acreditacion_observacion_respuestas GROUP BY aplicacion_id";
    if($parts){ $respJoin=" LEFT JOIN (SELECT aplicacion_id, SUM(total) total FROM (".implode(' UNION ALL ',$parts).") rr GROUP BY aplicacion_id) rtot ON rtot.aplicacion_id=app.id "; $respSelect='COALESCE(rtot.total,0) AS respuestas_total'; }

    $where=[condicionAplicacionFinalizada($db,'app'), condicionInstrumentoVigente($db), condicionTipo($filtros['tipo'] ?? '')];
    if(($filtros['instrumento_id'] ?? 0)>0){ $where[]='i.id=?'; $types.='i'; $params[]=(int)$filtros['instrumento_id']; }
    if(($filtros['establecimiento_id'] ?? 0)>0 && existeColumna($db,'acreditacion_observacion_aplicaciones','establecimiento_id')){ $where[]='app.establecimiento_id=?'; $types.='i'; $params[]=(int)$filtros['establecimiento_id']; }
    if(($filtros['fecha_desde'] ?? '')!==''){ $where[]="DATE({$fechaExpr})>=?"; $types.='s'; $params[]=$filtros['fecha_desde']; }
    if(($filtros['fecha_hasta'] ?? '')!==''){ $where[]="DATE({$fechaExpr})<=?"; $types.='s'; $params[]=$filtros['fecha_hasta']; }
    if(($filtros['version'] ?? '')!==''){ $where[]="COALESCE(i.version,'1.0')=?"; $types.='s'; $params[]=$filtros['version']; }
    if(($filtros['resultado'] ?? '')==='cumple'){
        if(existeColumna($db,'acreditacion_observacion_aplicaciones','cumple')) $where[]='COALESCE(app.cumple, app.cumple_umbral, 0)=1';
        elseif(existeColumna($db,'acreditacion_observacion_aplicaciones','cumple_umbral')) $where[]='COALESCE(app.cumple_umbral,0)=1';
    } elseif(($filtros['resultado'] ?? '')==='no_cumple'){
        if(existeColumna($db,'acreditacion_observacion_aplicaciones','cumple')) $where[]='COALESCE(app.cumple, app.cumple_umbral, 0)=0';
        elseif(existeColumna($db,'acreditacion_observacion_aplicaciones','cumple_umbral')) $where[]='COALESCE(app.cumple_umbral,0)=0';
    }

    $sql="SELECT app.id AS aplicacion_id,
                 app.instrumento_id,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','asignacion_id','NULL')." AS asignacion_id,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','establecimiento_id','NULL')." AS establecimiento_id,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','aplicado_por','NULL')." AS aplicado_por,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','evaluador_id','NULL')." AS evaluador_id,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','responsable_calidad_id','NULL')." AS responsable_calidad_id,
                 {$fechaExpr} AS fecha_cierre_real,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','fecha_observacion','NULL')." AS fecha_observacion,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','estado',"'finalizada'")." AS estado_aplicacion,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','porcentaje_cumplimiento','0')." AS porcentaje_cumplimiento,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','puntaje_obtenido','NULL')." AS puntaje_obtenido,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','cumple','NULL')." AS cumple,
                 ".exprCol($db,'acreditacion_observacion_aplicaciones','app','cumple_umbral','NULL')." AS cumple_umbral,
                 {$funcExpr} AS funcionario_nombre,
                 COALESCE(app.rut_funcionario_observado, app.funcionario_observado_rut, app.rut_paciente, '') AS funcionario_rut,
                 i.id AS instrumento_id,
                 COALESCE(i.codigo,'S/C') AS codigo,
                 COALESCE(i.nombre,'Sin nombre') AS nombre,
                 COALESCE(i.descripcion,'') AS descripcion,
                 COALESCE(i.tipo_instrumento,'') AS tipo_instrumento,
                 COALESCE(i.modalidad_pauta,'') AS modalidad_pauta,
                 COALESCE(i.version,'1.0') AS version,
                 COALESCE(i.umbral_porcentaje, i.puntaje_aprobacion, 70) AS umbral_porcentaje,
                 COALESCE(it.total_items,0) AS total_items,
                 {$respSelect}
          FROM acreditacion_observacion_aplicaciones app
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id=app.instrumento_id
          LEFT JOIN (SELECT instrumento_id, COUNT(*) total_items FROM acreditacion_observacion_items GROUP BY instrumento_id) it ON it.instrumento_id=i.id
          {$respJoin}
          WHERE ".implode(' AND ',$where)."
          ORDER BY {$fechaExpr} DESC, app.id DESC";
    return $sql;
}

function completarFuncionarioListado(array $row): array {
    $nombre=trim((string)($row['funcionario_nombre'] ?? ''));
    if($nombre==='' || $nombre==='Sin funcionario'){
        foreach(['aplicado_por','evaluador_id','responsable_calidad_id'] as $c){
            $id=(int)($row[$c] ?? 0);
            if($id>0){ $nombre=obtenerUsuarioNombre($GLOBALS['dbPrincipal'],$id); if($nombre!=='' && $nombre!=='-') break; }
        }
    }
    $row['funcionario_nombre']=$nombre ?: 'Sin funcionario';
    return $row;
}
function rowCoincideBusqueda(array $row, string $q): bool {
    $q=trim($q); if($q==='') return true;
    $campos=[
        $row['codigo'] ?? '', $row['nombre'] ?? '', $row['descripcion'] ?? '', $row['version'] ?? '',
        $row['funcionario_nombre'] ?? '', $row['funcionario_rut'] ?? '', $row['modalidad_pauta'] ?? '', $row['tipo_instrumento'] ?? ''
    ];
    foreach($campos as $c){ if(contieneTexto((string)$c,$q)) return true; }
    return false;
}
function obtenerListado(mysqli $db, array $filtros): array {
    $params=[]; $types=''; $sql=construirQueryListado($db,$filtros,$params,$types);
    $out=[]; $stmt=$db->prepare($sql); if(!$stmt) throw new Exception('Error SQL listado: '.$db->error);
    bindParams($stmt,$types,$params); $stmt->execute(); $res=$stmt->get_result();
    while($row=$res->fetch_assoc()){
        $row=completarFuncionarioListado($row);
        if(rowCoincideBusqueda($row, (string)($filtros['q'] ?? ''))) $out[]=$row;
    }
    $stmt->close(); return $out;
}

function obtenerAplicacionDetalle(mysqli $db, int $id): ?array {
    if($id<=0 || !existeTabla($db,'acreditacion_observacion_aplicaciones') || !existeTabla($db,'acreditacion_observacion_instrumentos')) return null;
    $fechaExpr=exprFechaCierre($db,'app');
    $sql="SELECT app.*, {$fechaExpr} AS fecha_cierre_real,
                 i.codigo AS instrumento_codigo, i.nombre AS instrumento_nombre, i.descripcion AS instrumento_descripcion,
                 i.tipo_instrumento, i.modalidad_pauta, i.version, COALESCE(i.umbral_porcentaje, i.puntaje_aprobacion, 70) AS umbral_porcentaje,
                 ".exprCol($db,'acreditacion_observacion_instrumentos','i','puntaje_aprobacion','NULL')." AS puntaje_aprobacion
          FROM acreditacion_observacion_aplicaciones app
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id=app.instrumento_id
          WHERE app.id=? AND ".condicionAplicacionFinalizada($db,'app')." AND ".condicionInstrumentoVigente($db)."
          LIMIT 1";
    $stmt=$db->prepare($sql); if(!$stmt) return null; $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close(); return $row ?: null;
}
function obtenerOpcionesItem(mysqli $db, int $itemId): array {
    if($itemId<=0 || !existeTabla($db,'acreditacion_observacion_item_opciones')) return [];
    $textoCol=columnaDisponible($db,'acreditacion_observacion_item_opciones',['texto_opcion','opcion','texto','respuesta','nombre']);
    $correctaCol=columnaDisponible($db,'acreditacion_observacion_item_opciones',['es_correcta','correcta','es_correcto']);
    $feedbackCol=columnaDisponible($db,'acreditacion_observacion_item_opciones',['retroalimentacion','feedback','explicacion','comentario']);
    $ordenCol=columnaDisponible($db,'acreditacion_observacion_item_opciones',['orden','id']);
    $sql="SELECT *, ".($textoCol?"`{$textoCol}`":"''")." AS texto_visible, ".($correctaCol?"`{$correctaCol}`":"0")." AS correcta_visible, ".($feedbackCol?"`{$feedbackCol}`":"''")." AS feedback_visible FROM acreditacion_observacion_item_opciones WHERE item_id=?";
    if(existeColumna($db,'acreditacion_observacion_item_opciones','activo')) $sql.=" AND activo=1";
    $sql.=" ORDER BY ".($ordenCol?"`{$ordenCol}`":"id")." ASC";
    $out=[]; $stmt=$db->prepare($sql); if($stmt){ $stmt->bind_param('i',$itemId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()) $out[(int)$r['id']]=$r; $stmt->close(); }
    return $out;
}
function obtenerRespuestasDetalle(mysqli $db, array $app): array {
    $appId=(int)$app['id']; $instId=(int)$app['instrumento_id']; $rows=[];
    $usaLms=false;
    if(existeTabla($db,'acreditacion_lms_respuestas_detalle')){
        $stmt=$db->prepare("SELECT COUNT(*) c FROM acreditacion_lms_respuestas_detalle WHERE aplicacion_id=?");
        if($stmt){ $stmt->bind_param('i',$appId); $stmt->execute(); $c=(int)($stmt->get_result()->fetch_assoc()['c'] ?? 0); $stmt->close(); $usaLms=$c>0; }
    }
    if($usaLms){
        $sql="SELECT it.*, d.id detalle_id, d.opcion_id, d.respuesta_texto, d.es_correcta, d.puntaje_obtenido
              FROM acreditacion_observacion_items it
              LEFT JOIN acreditacion_lms_respuestas_detalle d ON d.item_id=it.id AND d.aplicacion_id=?
              WHERE it.instrumento_id=?
              ORDER BY COALESCE(it.orden,9999), it.id, d.id";
        $stmt=$db->prepare($sql); if($stmt){ $stmt->bind_param('ii',$appId,$instId); $stmt->execute(); $res=$stmt->get_result(); $tmp=[]; while($r=$res->fetch_assoc()){ $iid=(int)$r['id']; if(!isset($tmp[$iid])){ $tmp[$iid]=$r; $tmp[$iid]['detalles']=[]; } if(!empty($r['detalle_id'])) $tmp[$iid]['detalles'][]=$r; } $stmt->close();
            foreach($tmp as $iid=>$it){
                $opts=obtenerOpcionesItem($db,$iid); $selIds=[]; $selText=[]; $correctIds=[]; $correctText=[]; $feedback=[]; $puntaje=0; $esCorrecta=null; $textoLibre='';
                foreach($opts as $oid=>$op){ if((int)($op['correcta_visible'] ?? 0)===1){ $correctIds[]=$oid; $correctText[]=trim((string)$op['texto_visible']); if(trim((string)$op['feedback_visible'])!=='') $feedback[]=trim((string)$op['feedback_visible']); } }
                foreach($it['detalles'] as $d){ $puntaje += (float)($d['puntaje_obtenido'] ?? 0); if($d['es_correcta']!==null && $d['es_correcta']!=='') $esCorrecta=(int)$d['es_correcta']; $opId=(int)($d['opcion_id'] ?? 0); if($opId>0){ $selIds[]=$opId; $selText[]=$opts[$opId]['texto_visible'] ?? ('Opción '.$opId); } $rt=trim((string)($d['respuesta_texto'] ?? '')); if($rt!=='') $textoLibre=$rt; }
                if($esCorrecta===null && !empty($correctIds) && !empty($selIds)){ $a=$correctIds; $b=$selIds; sort($a); sort($b); $esCorrecta=($a===$b)?1:0; }
                $fbItem=''; foreach(['retroalimentacion','feedback','explicacion','respuesta_correcta_texto'] as $c){ if(isset($it[$c]) && trim((string)$it[$c])!==''){ $fbItem=trim((string)$it[$c]); break; } }
                if($fbItem!=='') $feedback[]=$fbItem;
                $rows[]=[
                    'item_id'=>$iid,'orden'=>(int)($it['orden'] ?? 0),'criterio'=>(string)($it['criterio'] ?? ''),'ayuda'=>(string)($it['ayuda'] ?? ''),
                    'tipo_lms'=>(string)($it['tipo_pregunta_lms'] ?? ''),'tipo_respuesta'=>(string)($it['tipo_respuesta'] ?? ''),'puntaje_max'=>decimalValor($it['puntaje'] ?? 1,1),
                    'respuesta_usuario'=>!empty($selText)?implode(', ',array_filter($selText)):$textoLibre,
                    'respuesta_correcta'=>!empty($correctText)?implode(', ',array_filter($correctText)):'-',
                    'es_correcta'=>$esCorrecta,'puntaje_obtenido'=>$puntaje,'feedback'=>implode(' ',array_unique(array_filter($feedback))),
                    'modo'=>'lms'
                ];
            }
        }
    } elseif(existeTabla($db,'acreditacion_observacion_respuestas')){
        $sql="SELECT r.*, it.orden, it.criterio, it.ayuda, it.obligatorio, it.requiere_fecha, it.tipo_respuesta, it.puntaje
              FROM acreditacion_observacion_respuestas r
              INNER JOIN acreditacion_observacion_items it ON it.id=r.item_id
              WHERE r.aplicacion_id=?
              ORDER BY COALESCE(it.orden,9999), it.id";
        $stmt=$db->prepare($sql); if($stmt){ $stmt->bind_param('i',$appId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()){ $rows[]=[
            'item_id'=>(int)($r['item_id'] ?? 0),'orden'=>(int)($r['orden'] ?? 0),'criterio'=>(string)($r['criterio'] ?? ''),'ayuda'=>(string)($r['ayuda'] ?? ''),
            'respuesta_usuario'=>(string)($r['respuesta'] ?? ''),'respuesta_correcta'=>'-','es_correcta'=>null,'puntaje_obtenido'=>decimalValor($r['puntaje_obtenido'] ?? 0,0),
            'observacion'=>(string)($r['observacion'] ?? ''),'fecha_item'=>(string)($r['fecha_item'] ?? ''),'modo'=>'checklist'
        ]; } $stmt->close(); }
    }
    return $rows;
}
function obtenerEvidencias(mysqli $db, int $appId): array {
    if($appId<=0 || !existeTabla($db,'acreditacion_observacion_evidencias')) return [];
    $out=[]; $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_evidencias WHERE aplicacion_id=? ORDER BY created_at ASC");
    if($stmt){ $stmt->bind_param('i',$appId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()) $out[]=$r; $stmt->close(); }
    return $out;
}

function cssDocumento(): string { return <<<CSS
@page{margin:16px 18px 20px 18px}*{box-sizing:border-box}body{font-family:DejaVu Sans,Arial,sans-serif;margin:0;background:#eef3f8;color:#102033;font-size:11px}.toolbar{display:flex;gap:8px;flex-wrap:wrap;background:#0b3567;padding:12px 16px}.toolbar a,.toolbar button{border:0;border-radius:10px;background:#fff;color:#0b3567;text-decoration:none;padding:9px 12px;font-weight:800;font-size:12px}.sheet{background:#fff;max-width:1120px;margin:18px auto;border:1px solid #d7e3f0;border-radius:20px;overflow:hidden;box-shadow:0 14px 34px rgba(15,23,42,.10)}.head{background:#003e7a;color:#fff;border-bottom:6px solid #ffcc00;padding:18px 22px}.head-table{width:100%;border-collapse:collapse}.logo{width:110px;vertical-align:middle}.logo img{max-width:96px;max-height:70px;background:#fff;border-radius:14px;padding:6px}.logo-fallback{background:#fff;color:#003e7a;border-radius:14px;padding:14px 8px;text-align:center;font-weight:900}.title{font-size:22px;font-weight:900;margin:0}.subtitle{font-size:12px;color:#dbeafe;margin-top:3px}.body{padding:18px 22px}.pill{display:inline-block;border-radius:999px;padding:5px 10px;font-weight:900;font-size:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#334155}.pill.success{background:#dcfce7;color:#166534;border-color:#86efac}.pill.danger{background:#fee2e2;color:#991b1b;border-color:#fecaca}.pill.secondary{background:#f1f5f9;color:#475569}.summary{width:100%;border-collapse:separate;border-spacing:8px;margin:10px -8px 12px}.summary td{border:1px solid #dbe4ef;border-radius:14px;background:#f8fbff;padding:10px 12px}.k{font-size:9px;color:#64748b;text-transform:uppercase;font-weight:900;letter-spacing:.06em}.v{font-size:15px;color:#0f172a;font-weight:900;margin-top:2px}.section{font-size:14px;font-weight:900;color:#003e7a;border-bottom:2px solid #ffcc00;margin:17px 0 9px;padding-bottom:5px}.meta{width:100%;border-collapse:separate;border-spacing:0 7px}.meta td{vertical-align:top}.meta .label{width:160px;color:#64748b;font-weight:900}.items{width:100%;border-collapse:collapse}.items th{background:#0b3567;color:#fff;border:1px solid #c6d7eb;padding:7px 6px;text-transform:uppercase;font-size:9px}.items td{border:1px solid #dbe4ef;padding:7px 6px;vertical-align:top}.center{text-align:center}.ok{background:#dcfce7;color:#166534;font-weight:900}.bad{background:#fee2e2;color:#991b1b;font-weight:900}.na{background:#f1f5f9;color:#475569;font-weight:900}.warn{background:#fef3c7;color:#92400e;font-weight:900}.help{font-size:9px;color:#64748b;margin-top:3px}.feedback{font-size:10px;color:#334155;background:#f8fafc;border-radius:10px;padding:6px;margin-top:4px}.box{border:1px solid #dbe4ef;border-radius:15px;background:#fff;padding:12px;margin-top:12px}.signature{width:100%;border-collapse:separate;border-spacing:14px 0}.signature td{width:50%;vertical-align:bottom;text-align:center}.sig-img{max-width:230px;max-height:92px}.line{border-top:1px solid #111827;margin-top:10px;padding-top:6px;font-weight:800}.foot{text-align:right;color:#64748b;font-size:9px;margin-top:12px}@media print{body{background:#fff}.toolbar{display:none}.sheet{max-width:none;margin:0;border:0;border-radius:0;box-shadow:none}.body{padding:14px 0}.head{border-radius:0}}
CSS; }

function renderDetalleHTML(array $app, array $respuestas, array $evidencias, string $generadoPor, bool $paraPdf=false): string {
    $logo=logoBase64APS();
    [$resTxt,$resColor,$resIcon,$pct]=resultadoDesdeAplicacion($app);
    $esEval=esModalidadEvaluacion(['modalidad_pauta'=>$app['modalidad_pauta'] ?? '', 'tipo_instrumento'=>$app['tipo_instrumento'] ?? '']);
    $establecimiento=obtenerEstablecimientoNombre($GLOBALS['dbPrincipal'], (int)($app['establecimiento_id'] ?? 0));
    $funcionario=trim((string)($app['funcionario_observado'] ?? $app['funcionario_observado_nombre'] ?? $app['nombre_paciente'] ?? ''));
    if($funcionario==='') $funcionario=obtenerUsuarioNombre($GLOBALS['dbPrincipal'], (int)($app['aplicado_por'] ?? $app['evaluador_id'] ?? 0));
    $rut=trim((string)($app['rut_funcionario_observado'] ?? $app['funcionario_observado_rut'] ?? $app['rut_paciente'] ?? ''));
    $evaluador=obtenerUsuarioNombre($GLOBALS['dbPrincipal'], (int)($app['evaluador_id'] ?? $app['aplicado_por'] ?? 0));
    $firma=firmaSrc((string)($app['firma_base64'] ?? $app['firma_funcionario_data'] ?? ''));
    $fechaCierre=$app['fecha_cierre_real'] ?? $app['fecha_cierre'] ?? $app['fecha_finalizacion'] ?? $app['bloqueada_fecha'] ?? null;
    $css=cssDocumento();
    ob_start();
    ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><title><?= h($app['instrumento_codigo'] ?? 'PAUTA') ?> - Aplicación <?= (int)$app['id'] ?></title><style><?= $css ?></style></head><body>
<?php if(!$paraPdf): ?><div class="toolbar"><button onclick="window.print()"><i></i>Imprimir</button><a href="?aplicacion_id=<?= (int)$app['id'] ?>&pdf=1">Descargar PDF</a><?php if($esEval): ?><a href="?aplicacion_id=<?= (int)$app['id'] ?>&certificado=1">Ver certificado</a><a href="?aplicacion_id=<?= (int)$app['id'] ?>&certificado=1&pdf=1">PDF certificado</a><?php endif; ?><a href="<?= h($_SERVER['PHP_SELF']) ?>">Volver al listado</a></div><?php endif; ?>
<div class="sheet">
  <div class="head"><table class="head-table"><tr><td class="logo"><?php if($logo): ?><img src="<?= h($logo) ?>" alt="APS"><?php else: ?><div class="logo-fallback">APS</div><?php endif; ?></td><td><div class="k" style="color:#dbeafe">Acreditación APS / documento finalizado</div><div class="title"><?= h($app['instrumento_nombre'] ?? '') ?></div><div class="subtitle">Código <?= h($app['instrumento_codigo'] ?? '-') ?> · Versión <?= h($app['version'] ?? '1.0') ?> · <?= h(textoTipoRegistro(['modalidad_pauta'=>$app['modalidad_pauta'] ?? '', 'tipo_instrumento'=>$app['tipo_instrumento'] ?? ''])) ?></div></td></tr></table></div>
  <div class="body">
    <span class="pill <?= h($resColor) ?>"><?= h($resTxt) ?></span> <span class="pill secondary">Finalizada / cerrada</span>
    <table class="summary"><tr><td><div class="k">Cumplimiento</div><div class="v"><?= h(number_format($pct,1,',','.')) ?>%</div></td><td><div class="k">Mínimo aprobación</div><div class="v"><?= h(number_format(decimalValor($app['umbral_porcentaje'] ?? 70,70),1,',','.')) ?>%</div></td><td><div class="k">Fecha cierre</div><div class="v"><?= h(fechaHoraChile($fechaCierre)) ?></div></td><td><div class="k">Aplicación ID</div><div class="v"><?= (int)$app['id'] ?></div></td></tr></table>
    <div class="box"><div class="section" style="margin-top:0">Datos generales</div><table class="meta">
      <tr><td class="label">Establecimiento</td><td><?= h($establecimiento) ?></td><td class="label">Funcionario / usuario</td><td><?= h($funcionario ?: '-') ?></td></tr>
      <tr><td class="label">RUT</td><td><?= h($rut ?: '-') ?></td><td class="label">Evaluador / aplicado por</td><td><?= h($evaluador) ?></td></tr>
      <tr><td class="label">Fecha observación</td><td><?= h(fechaChile($app['fecha_observacion'] ?? null)) ?></td><td class="label">Modalidad</td><td><?= h($app['modalidad_pauta'] ?? $app['tipo_instrumento'] ?? '-') ?></td></tr>
    </table></div>

    <div class="section"><?= $esEval ? 'Respuestas correctas y realimentación' : 'Checklist / criterios respondidos' ?></div>
    <table class="items">
    <?php if($esEval): ?>
      <thead><tr><th style="width:42px">N°</th><th>Pregunta</th><th>Respuesta funcionario</th><th>Respuesta correcta</th><th style="width:80px">Resultado</th><th style="width:70px">Puntaje</th><th>Realimentación</th></tr></thead><tbody>
      <?php foreach($respuestas as $idx=>$r): $cls=$r['es_correcta']===null?'warn':((int)$r['es_correcta']===1?'ok':'bad'); $txt=$r['es_correcta']===null?'Revisar':((int)$r['es_correcta']===1?'Correcta':'Incorrecta'); ?>
        <tr><td class="center"><?= (int)($r['orden'] ?: ($idx+1)) ?></td><td><?= nl2br(h($r['criterio'])) ?><?php if($r['ayuda']): ?><div class="help"><?= nl2br(h($r['ayuda'])) ?></div><?php endif; ?></td><td><?= nl2br(h($r['respuesta_usuario'] ?: '-')) ?></td><td><?= nl2br(h($r['respuesta_correcta'] ?: '-')) ?></td><td class="center <?= h($cls) ?>"><?= h($txt) ?></td><td class="center"><?= h(number_format((float)$r['puntaje_obtenido'],1,',','.')) ?></td><td><?= $r['feedback'] ? nl2br(h($r['feedback'])) : '<span class="help">Sin realimentación configurada.</span>' ?></td></tr>
      <?php endforeach; if(empty($respuestas)): ?><tr><td colspan="7" class="center">Sin respuestas guardadas.</td></tr><?php endif; ?>
      </tbody>
    <?php else: ?>
      <thead><tr><th style="width:42px">N°</th><th>Criterio / pregunta</th><th style="width:100px">Fecha</th><th style="width:80px">Resultado</th><th>Observación</th></tr></thead><tbody>
      <?php foreach($respuestas as $idx=>$r): $cls=respuestaClaseChecklist((string)$r['respuesta_usuario']); ?>
        <tr><td class="center"><?= (int)($r['orden'] ?: ($idx+1)) ?></td><td><?= nl2br(h($r['criterio'])) ?><?php if($r['ayuda']): ?><div class="help"><?= nl2br(h($r['ayuda'])) ?></div><?php endif; ?></td><td class="center"><?= h(fechaChile($r['fecha_item'] ?: ($app['fecha_observacion'] ?? null))) ?></td><td class="center <?= h($cls) ?>"><?= h(respuestaEtiquetaChecklist((string)$r['respuesta_usuario'])) ?></td><td><?= nl2br(h($r['observacion'] ?? '-')) ?></td></tr>
      <?php endforeach; if(empty($respuestas)): ?><tr><td colspan="5" class="center">Sin respuestas guardadas.</td></tr><?php endif; ?>
      </tbody>
    <?php endif; ?>
    </table>

    <div class="box"><div class="section" style="margin-top:0">Observación general</div><?= nl2br(h($app['observacion_general'] ?? '-')) ?></div>
    <div class="box"><div class="section" style="margin-top:0">Evidencias adjuntas</div><?php if(empty($evidencias)): ?><span class="help">Sin evidencias adjuntas.</span><?php else: ?><ul><?php foreach($evidencias as $ev): ?><li><strong><?= h($ev['nombre_original'] ?? 'Archivo') ?></strong><?php if(!empty($ev['descripcion'])): ?> - <?= h($ev['descripcion']) ?><?php endif; ?> <span class="help">· <?= h(fechaHoraChile($ev['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ul><?php endif; ?></div>
    <div class="box"><div class="section" style="margin-top:0">Firma y validación</div><table class="signature"><tr><td><?php if($firma): ?><img src="<?= h($firma) ?>" class="sig-img" alt="Firma"><?php else: ?><div class="help" style="padding:24px">Sin firma registrada</div><?php endif; ?><div class="line"><?= h($app['firma_nombre'] ?? $app['firma_funcionario_nombre'] ?? $funcionario ?: 'Funcionario') ?><br><span class="help">Firma / toma de conocimiento</span></div></td><td><div class="line">Registro automático del sistema<br><span class="help">Generado por <?= h($generadoPor) ?> el <?= h(date('d-m-Y H:i')) ?></span></div></td></tr></table></div>
    <div class="foot">Sistema APS · Calidad y Acreditación · CORMUPA</div>
  </div>
</div>
</body></html>
    <?php
    return ob_get_clean();
}

function renderCertificadoHTML(array $app, string $generadoPor, bool $paraPdf=false): string {
    $logo=logoBase64APS(); [$resTxt,$resColor,$resIcon,$pct]=resultadoDesdeAplicacion($app); $aprobado=$resColor==='success';
    $funcionario=trim((string)($app['funcionario_observado'] ?? $app['funcionario_observado_nombre'] ?? $app['nombre_paciente'] ?? ''));
    if($funcionario==='') $funcionario=obtenerUsuarioNombre($GLOBALS['dbPrincipal'], (int)($app['aplicado_por'] ?? $app['evaluador_id'] ?? 0));
    $fechaCierre=$app['fecha_cierre_real'] ?? $app['fecha_cierre'] ?? $app['fecha_finalizacion'] ?? $app['bloqueada_fecha'] ?? null;
    $css="@page{size:A4 landscape;margin:10mm}body{font-family:DejaVu Sans,Arial,sans-serif;margin:0;color:#0f172a;background:#fff}.toolbar{background:#0b3567;padding:12px;display:flex;gap:8px}.toolbar a,.toolbar button{background:#fff;color:#0b3567;border:0;border-radius:8px;padding:8px 12px;text-decoration:none;font-weight:800}.cert{border:1px solid #dbe4ef;border-radius:18px;overflow:hidden}.head{background:#003e7a;color:#fff;border-bottom:6px solid #ffcc00;padding:20px 26px}.logo{width:80px}.logo img{max-width:70px;max-height:58px;background:#fff;border-radius:12px;padding:6px}.title{font-size:26px;font-weight:900}.sub{color:#dbeafe}.body{padding:22px 26px}.grid{width:100%;border-collapse:separate;border-spacing:12px}.box{border:1px solid #dbe4ef;border-radius:16px;padding:13px;background:#f8fbff}.k{font-size:10px;color:#64748b;text-transform:uppercase;font-weight:900}.v{font-size:18px;font-weight:900;margin-top:3px}.person{border-left:7px solid #0d6efd;background:#eff6ff}.result{background:".($aprobado?'#f0fdf4':'#fff1f2').";border-color:".($aprobado?'#86efac':'#fecaca').";color:".($aprobado?'#166534':'#991b1b')."}.big{font-size:34px;font-weight:900}.foot{background:#0f172a;color:#dbeafe;text-align:center;padding:12px;font-size:12px}@media print{.toolbar{display:none}}";
    ob_start(); ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><style><?= $css ?></style></head><body>
<?php if(!$paraPdf): ?><div class="toolbar"><button onclick="window.print()">Imprimir</button><a href="?aplicacion_id=<?= (int)$app['id'] ?>&certificado=1&pdf=1">Descargar PDF</a><a href="?aplicacion_id=<?= (int)$app['id'] ?>">Volver a detalle</a></div><?php endif; ?>
<div class="cert"><div class="head"><table><tr><td class="logo"><?php if($logo): ?><img src="<?= h($logo) ?>"><?php else: ?><strong>APS</strong><?php endif; ?></td><td><div style="font-size:11px;font-weight:900;letter-spacing:.12em">CERTIFICADO INSTITUCIONAL</div><div class="title">Certificado de Evaluación</div><div class="sub"><?= h($app['modalidad_pauta'] ?? 'Evaluación') ?> · Corporación Municipal de Punta Arenas</div></td></tr></table></div><div class="body">
<table class="grid"><tr><td class="box person" style="width:62%"><div class="k">Se certifica que</div><div class="v" style="font-size:22px"><?= h($funcionario) ?></div><p>ha completado el material de estudio y la prueba asociada a <strong><?= h($app['instrumento_nombre'] ?? '') ?></strong>, registrada en el sistema de acreditación APS.</p></td><td class="box result"><div class="k">Resultado de aprobación</div><div class="big"><?= h($aprobado?'APROBADO':'NO APROBADO') ?></div><div style="font-size:42px;font-weight:900;text-align:right"><?= h(number_format($pct,1,',','.')) ?>%</div><div style="text-align:right;font-weight:900">Porcentaje obtenido</div></td></tr></table>
<table class="grid"><tr><td class="box"><div class="k">Porcentaje</div><div class="v"><?= h(number_format($pct,1,',','.')) ?>%</div></td><td class="box"><div class="k">Mínimo aprobación</div><div class="v"><?= h(number_format(decimalValor($app['umbral_porcentaje'] ?? 70,70),1,',','.')) ?>%</div></td><td class="box"><div class="k">Fecha cierre</div><div class="v"><?= h(fechaHoraChile($fechaCierre)) ?></div></td><td class="box"><div class="k">Código / versión</div><div class="v"><?= h(($app['instrumento_codigo'] ?? '-').' / '.($app['version'] ?? '1.0')) ?></div></td></tr></table>
<table style="width:100%;margin-top:22px"><tr><td style="width:50%;text-align:center;border-top:1px solid #0f172a;padding-top:8px"><strong>Calidad y Acreditación APS</strong><br>CORMUPA Salud</td><td style="width:50%;text-align:center;border-top:1px solid #0f172a;padding-top:8px"><strong>Registro automático del sistema</strong><br><?= h(date('d-m-Y H:i')) ?></td></tr></table>
</div><div class="foot">CORMUPA · APS Salud · Calidad y Acreditación · Punta Arenas</div></div></body></html>
<?php return ob_get_clean(); }

function enviarPdf(string $html, string $filename, string $orientation='portrait'): void {
    $autoloads=[__DIR__.'/vendor/autoload.php', __DIR__.'/dompdf/autoload.inc.php', __DIR__.'/../vendor/autoload.php'];
    foreach($autoloads as $a){ if(file_exists($a)){ require_once $a; break; } }
    if(class_exists('Dompdf\\Dompdf')){
        $optClass='Dompdf\\Options'; $domClass='Dompdf\\Dompdf'; $options=new $optClass(); $options->set('isRemoteEnabled',true); $options->set('isHtml5ParserEnabled',true); $options->set('defaultFont','DejaVu Sans');
        $dompdf=new $domClass($options); $dompdf->loadHtml($html,'UTF-8'); $dompdf->setPaper('A4',$orientation); $dompdf->render(); $dompdf->stream($filename,['Attachment'=>true]); exit();
    }
    echo str_replace('</body>','<script>window.addEventListener("load",function(){window.print();});</script></body>',$html); exit();
}

$aplicacionId=entero($_GET['aplicacion_id'] ?? 0);
if($aplicacionId>0){
    $app=obtenerAplicacionDetalle($dbAcreditacion,$aplicacionId);
    if(!$app) die('No se encontró la aplicación finalizada o la pauta fue eliminada/anulada.');
    $generadoPor=obtenerUsuarioNombre($dbPrincipal, usuarioIdSesion());
    $certificado=!empty($_GET['certificado']);
    if($certificado){
        $html=renderCertificadoHTML($app,$generadoPor,!empty($_GET['pdf']));
        if(!empty($_GET['pdf'])) enviarPdf($html,'CERTIFICADO_'.normalizarArchivo((string)$app['instrumento_codigo']).'_APP_'.$aplicacionId.'.pdf','landscape');
        echo $html; exit();
    }
    $respuestas=obtenerRespuestasDetalle($dbAcreditacion,$app);
    $evidencias=obtenerEvidencias($dbAcreditacion,$aplicacionId);
    $html=renderDetalleHTML($app,$respuestas,$evidencias,$generadoPor,!empty($_GET['pdf']));
    if(!empty($_GET['pdf'])) enviarPdf($html,'PAUTA_APLICADA_'.normalizarArchivo((string)$app['instrumento_codigo']).'_APP_'.$aplicacionId.'.pdf','portrait');
    echo $html; exit();
}

$filtros=[
    'q'=>limpiar($_GET['q'] ?? ''),
    'tipo'=>limpiar($_GET['tipo'] ?? 'todos'),
    'instrumento_id'=>entero($_GET['instrumento_id'] ?? 0),
    'establecimiento_id'=>entero($_GET['establecimiento_id'] ?? 0),
    'fecha_desde'=>fechaInput($_GET['fecha_desde'] ?? ''),
    'fecha_hasta'=>fechaInput($_GET['fecha_hasta'] ?? ''),
    'resultado'=>limpiar($_GET['resultado'] ?? ''),
    'version'=>limpiar($_GET['version'] ?? ''),
];
if(!in_array($filtros['tipo'],['todos','pauta','induccion'],true)) $filtros['tipo']='todos';
if(!in_array($filtros['resultado'],['','cumple','no_cumple'],true)) $filtros['resultado']='';
$mensajeError=''; $registros=[];
try{ $registros=obtenerListado($dbAcreditacion,$filtros); }catch(Exception $e){ $mensajeError=$e->getMessage(); }
$instrumentos=listarInstrumentosDisponibles($dbAcreditacion);
$establecimientos=listarEstablecimientos($dbPrincipal);
$versiones=[]; foreach($instrumentos as $i){ $v=(string)($i['version'] ?? '1.0'); if($v!=='') $versiones[$v]=$v; } ksort($versiones);

$kpi=['total'=>count($registros),'pautas'=>0,'inducciones'=>0,'cumple'=>0,'no_cumple'=>0,'promedio'=>0,'funcionarios'=>[]];
$sum=0; $mensual=[];
foreach($registros as $r){
    if(esModalidadEvaluacion($r)) $kpi['inducciones']++; else $kpi['pautas']++;
    [$txt,$color,,$pct]=resultadoDesdeAplicacion($r); $sum+=$pct; if($color==='success') $kpi['cumple']++; elseif($color==='danger') $kpi['no_cumple']++;
    $fn=trim((string)$r['funcionario_nombre']); if($fn!=='') $kpi['funcionarios'][$fn]=1;
    $ts=strtotime((string)($r['fecha_cierre_real'] ?? $r['fecha_observacion'] ?? '')) ?: time(); $ym=date('Y-m',$ts); if(!isset($mensual[$ym])) $mensual[$ym]=['total'=>0,'cumple'=>0,'no'=>0,'sum'=>0];
    $mensual[$ym]['total']++; $mensual[$ym]['sum']+=$pct; if($color==='success') $mensual[$ym]['cumple']++; elseif($color==='danger') $mensual[$ym]['no']++;
}
$kpi['promedio']=$kpi['total']>0 ? $sum/$kpi['total'] : 0; krsort($mensual);
$self=$_SERVER['PHP_SELF'];
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acreditación APS - Pautas e inducciones finalizadas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--bg:#f4f7fb;--border:#dbe4ef;--navy:#0f172a;--blue:#0d6efd;--yellow:#ffc107;--shadow:0 12px 30px rgba(15,23,42,.08);--radius:20px}body{background:var(--bg);color:var(--navy)}.page-shell{padding:1rem 1.1rem 2rem}.card-pro{background:#fff;border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}.hero{background:linear-gradient(135deg,#003e7a,#0d6efd);color:#fff;border-radius:24px;border-bottom:6px solid var(--yellow)}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.09rem;font-weight:900;color:#64748b}.hero .section-label{color:#dbeafe}.btn-round{border-radius:13px}.kpi-val{font-size:1.55rem;font-weight:950}.pill{display:inline-flex;align-items:center;gap:.3rem;border:1px solid #e2e8f0;background:#f8fafc;border-radius:999px;padding:.28rem .58rem;font-size:.75rem;font-weight:850;color:#334155}.pauta-card{border:1px solid var(--border);border-radius:20px;background:#fff;padding:1rem;box-shadow:0 8px 18px rgba(15,23,42,.045)}.pauta-code{border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:999px;padding:.22rem .58rem;font-size:.74rem;font-weight:900}.progress-mini{height:8px;border-radius:999px;background:#e2e8f0;overflow:hidden}.progress-mini span{height:100%;display:block;background:linear-gradient(90deg,#0d6efd,#16a34a)}.table-month th{font-size:.72rem;text-transform:uppercase;color:#64748b}.result-badge{border-radius:999px;font-weight:900;padding:.32rem .65rem}.result-success{background:#dcfce7;color:#166534;border:1px solid #86efac}.result-danger{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}.result-secondary{background:#f1f5f9;color:#475569;border:1px solid #cbd5e1}@media(max-width:768px){.page-shell{padding:.65rem}.pauta-actions{display:grid!important;grid-template-columns:1fr;gap:.5rem}.pauta-actions .btn{width:100%}}
</style>
</head>
<body>
<?php if(is_file(__DIR__.'/navegacion.php')) include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
  <div class="hero p-3 p-lg-4 mb-3"><div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center"><div><div class="section-label mb-1">Acreditación APS / Estadísticas</div><h1 class="h4 fw-bold mb-1"><i class="bi bi-clipboard-data me-2 text-warning"></i>Pautas e inducciones finalizadas</h1><div class="small text-white-50">Busca, revisa e imprime todo lo realizado: resultados, versiones, funcionarios, respuestas correctas y certificados.</div></div><a href="<?= h($self) ?>" class="btn btn-light btn-round"><i class="bi bi-arrow-clockwise me-1"></i>Limpiar vista</a></div></div>
  <?php if($mensajeError): ?><div class="alert alert-danger rounded-4"><i class="bi bi-exclamation-triangle me-1"></i><?= h($mensajeError) ?></div><?php endif; ?>

  <form method="GET" class="card card-pro mb-3"><div class="card-body p-3"><div class="row g-2 align-items-end">
    <div class="col-lg-3"><label class="form-label fw-bold small">Buscar pauta, inducción o funcionario</label><input name="q" class="form-control rounded-3" value="<?= h($filtros['q']) ?>" placeholder="Código, nombre, RUN o funcionario"></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Tipo</label><select name="tipo" class="form-select rounded-3"><option value="todos" <?= $filtros['tipo']==='todos'?'selected':'' ?>>Todas</option><option value="pauta" <?= $filtros['tipo']==='pauta'?'selected':'' ?>>Pautas</option><option value="induccion" <?= $filtros['tipo']==='induccion'?'selected':'' ?>>Inducciones / evaluaciones</option></select></div>
    <div class="col-lg-3"><label class="form-label fw-bold small">Pauta o inducción</label><select name="instrumento_id" class="form-select rounded-3"><option value="0">Todas vigentes</option><?php foreach($instrumentos as $i): ?><option value="<?= (int)$i['id'] ?>" <?= $filtros['instrumento_id']==(int)$i['id']?'selected':'' ?>><?= h(($i['codigo']?'['.$i['codigo'].'] ':'').$i['nombre'].' · V'.$i['version']) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Establecimiento</label><select name="establecimiento_id" class="form-select rounded-3"><option value="0">Todos</option><?php foreach($establecimientos as $e): ?><option value="<?= (int)$e['id'] ?>" <?= $filtros['establecimiento_id']==(int)$e['id']?'selected':'' ?>><?= h($e['nombre']) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Resultado</label><select name="resultado" class="form-select rounded-3"><option value="">Todos</option><option value="cumple" <?= $filtros['resultado']==='cumple'?'selected':'' ?>>Cumple / aprobado</option><option value="no_cumple" <?= $filtros['resultado']==='no_cumple'?'selected':'' ?>>No cumple / no aprobado</option></select></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Fecha desde</label><input type="date" name="fecha_desde" class="form-control rounded-3" value="<?= h($filtros['fecha_desde']) ?>"></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Fecha hasta</label><input type="date" name="fecha_hasta" class="form-control rounded-3" value="<?= h($filtros['fecha_hasta']) ?>"></div>
    <div class="col-lg-2"><label class="form-label fw-bold small">Versión</label><select name="version" class="form-select rounded-3"><option value="">Todas</option><?php foreach($versiones as $v): ?><option value="<?= h($v) ?>" <?= $filtros['version']===$v?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2 d-grid"><button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Buscar</button></div>
    <div class="col-lg-2 d-grid"><a href="<?= h($self) ?>" class="btn btn-outline-secondary btn-round">Limpiar</a></div>
  </div></div></form>

  <div class="row g-3 mb-3">
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Total</div><div class="kpi-val text-primary"><?= (int)$kpi['total'] ?></div></div></div></div>
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Pautas</div><div class="kpi-val"><?= (int)$kpi['pautas'] ?></div></div></div></div>
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Inducciones</div><div class="kpi-val text-info"><?= (int)$kpi['inducciones'] ?></div></div></div></div>
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Cumplen</div><div class="kpi-val text-success"><?= (int)$kpi['cumple'] ?></div></div></div></div>
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">No cumplen</div><div class="kpi-val text-danger"><?= (int)$kpi['no_cumple'] ?></div></div></div></div>
    <div class="col-md-2"><div class="card card-pro"><div class="card-body"><div class="section-label">Promedio</div><div class="kpi-val text-warning"><?= h(number_format($kpi['promedio'],1,',','.')) ?>%</div></div></div></div>
  </div>

  <div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar3 me-1 text-primary"></i>Muestra mensual según filtros</h2><span class="pill"><i class="bi bi-people"></i><?= count($kpi['funcionarios']) ?> funcionario(s)</span></div><div class="table-responsive"><table class="table table-sm align-middle table-month mb-0"><thead><tr><th>Mes</th><th>Total</th><th>Cumple</th><th>No cumple</th><th>Promedio</th></tr></thead><tbody><?php if(empty($mensual)): ?><tr><td colspan="5" class="text-center text-muted py-3">Sin datos para los filtros seleccionados.</td></tr><?php else: foreach($mensual as $ym=>$m): [$yy,$mm]=explode('-',$ym); ?><tr><td><?= h(mesNombre((int)$mm).' '.$yy) ?></td><td><strong><?= (int)$m['total'] ?></strong></td><td class="text-success fw-bold"><?= (int)$m['cumple'] ?></td><td class="text-danger fw-bold"><?= (int)$m['no'] ?></td><td><?= h(number_format($m['total']?($m['sum']/$m['total']):0,1,',','.')) ?>%</td></tr><?php endforeach; endif; ?></tbody></table></div></div></div>

  <?php if(empty($registros)): ?>
    <div class="card card-pro"><div class="card-body p-5 text-center text-muted"><i class="bi bi-inbox fs-1 d-block mb-2"></i><h5 class="fw-bold text-dark">No hay pautas o inducciones finalizadas con esos filtros.</h5><p class="mb-0">Se excluyen instrumentos eliminados, anulados o inactivos.</p></div></div>
  <?php else: ?>
    <div class="d-grid gap-3">
    <?php foreach($registros as $r): [$resTxt,$resColor,$resIcon,$pct]=resultadoDesdeAplicacion($r); $est=obtenerEstablecimientoNombre($dbPrincipal,(int)($r['establecimiento_id'] ?? 0)); $esEval=esModalidadEvaluacion($r); $pctInt=max(0,min(100,$pct)); ?>
      <div class="pauta-card"><div class="d-flex flex-column flex-lg-row justify-content-between gap-3"><div class="flex-grow-1">
        <div class="d-flex flex-wrap gap-2 mb-2"><span class="pauta-code"><i class="bi bi-hash"></i><?= h($r['codigo']) ?></span><span class="pill"><i class="bi bi-layers"></i>Versión <?= h($r['version']) ?></span><span class="pill"><i class="bi bi-mortarboard"></i><?= h(textoTipoRegistro($r)) ?></span><span class="result-badge result-<?= h($resColor) ?>"><i class="bi bi-<?= h($resIcon) ?> me-1"></i><?= h($resTxt) ?></span></div>
        <h2 class="h6 fw-bold mb-1"><?= h($r['nombre']) ?></h2><div class="small text-muted mb-2"><?= h($r['descripcion']) ?></div>
        <div class="d-flex flex-wrap gap-2 mb-2"><span class="pill"><i class="bi bi-building"></i><?= h($est) ?></span><span class="pill"><i class="bi bi-person-badge"></i><?= h($r['funcionario_nombre'] ?: 'Sin funcionario') ?></span><?php if($r['funcionario_rut']): ?><span class="pill"><i class="bi bi-card-text"></i><?= h($r['funcionario_rut']) ?></span><?php endif; ?><span class="pill"><i class="bi bi-calendar-check"></i><?= h(fechaHoraChile($r['fecha_cierre_real'])) ?></span><span class="pill"><i class="bi bi-question-square"></i><?= (int)$r['respuestas_total'] ?> / <?= (int)$r['total_items'] ?> respuestas</span></div>
        <div class="progress-mini"><span style="width:<?= h((string)$pctInt) ?>%"></span></div><div class="small text-muted mt-1">Resultado: <strong><?= h(number_format($pct,1,',','.')) ?>%</strong> · Umbral <?= h(number_format(decimalValor($r['umbral_porcentaje'],70),1,',','.')) ?>%</div>
      </div><div class="pauta-actions d-flex flex-column gap-2" style="min-width:220px"><a class="btn btn-primary btn-round" href="<?= h($self) ?>?aplicacion_id=<?= (int)$r['aplicacion_id'] ?>"><i class="bi bi-eye me-1"></i>Ver detalle</a><a class="btn btn-outline-danger btn-round" href="<?= h($self) ?>?aplicacion_id=<?= (int)$r['aplicacion_id'] ?>&pdf=1"><i class="bi bi-file-earmark-pdf me-1"></i>PDF pauta</a><?php if($esEval): ?><a class="btn btn-warning btn-round" href="<?= h($self) ?>?aplicacion_id=<?= (int)$r['aplicacion_id'] ?>&certificado=1&pdf=1"><i class="bi bi-award me-1"></i>Certificado</a><?php endif; ?></div></div></div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
