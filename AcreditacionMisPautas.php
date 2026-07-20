<?php












if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;
if (!$dbAcreditacion instanceof mysqli) { die('Error: no se encontró $conn_acreditacion en DB/conexion.php'); }
if (!$dbPrincipal instanceof mysqli) { die('Error: no se encontró $conn en DB/conexion.php'); }

function obtenerIdUsuarioSesionMisPautas(): int {
    foreach (['id_usuario','usuario_id','id_user','user_id','id'] as $k) {
        if (isset($_SESSION[$k]) && is_numeric($_SESSION[$k]) && (int)$_SESSION[$k] > 0) {
            return (int)$_SESSION[$k];
        }
    }
    return 0;
}
function esAdminSesionMisPautas(): bool {
    $rol=(int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? $_SESSION['id_rol'] ?? 0);
    $rn=strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? $_SESSION['perfil'] ?? ''));
    return $rol===1 || strpos($rn,'admin')!==false || strpos($rn,'super')!==false;
}
$__usuarioSesionId = obtenerIdUsuarioSesionMisPautas();
if ($__usuarioSesionId <= 0) { header('Location: index.php'); exit(); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }




function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function limpiar($v): string { return trim((string)$v); }
function entero($v, int $d = 0): int { return is_numeric($v) ? (int)$v : $d; }
function decimalValor($v, float $d = 0): float { if ($v === null || $v === '') return $d; $v = str_replace(',', '.', (string)$v); return is_numeric($v) ? (float)$v : $d; }
function normalizarFecha(?string $f): ?string { $f = trim((string)$f); if ($f === '') return null; $ts = strtotime($f); return $ts ? date('Y-m-d', $ts) : null; }
function fechaChile(?string $f): string { if (!$f) return '-'; $ts = strtotime($f); return $ts ? date('d-m-Y', $ts) : '-'; }
function fechaHoraChile(?string $f): string { if (!$f) return '-'; $ts = strtotime($f); return $ts ? date('d-m-Y H:i', $ts) : '-'; }
function validarCsrf(): bool { return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']); }
function bindParams(mysqli_stmt $stmt, string $types, array $params): bool { if ($types === '') return true; $refs=[]; foreach($params as $k=>$v){ $refs[$k]=&$params[$k]; } return $stmt->bind_param($types, ...$refs); }
function dbTypes(array $vals): string { $t=''; foreach($vals as $v){ $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); } return $t; }
function existeTabla(mysqli $db, string $tabla): bool { if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla)) return false; $r=$db->query("SHOW TABLES LIKE '".$db->real_escape_string($tabla)."'"); return $r && $r->num_rows>0; }
function columnasTabla(mysqli $db, string $tabla): array { if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla) || !existeTabla($db,$tabla)) return []; $cols=[]; $r=$db->query("SHOW COLUMNS FROM `{$tabla}`"); if($r){ while($row=$r->fetch_assoc()) $cols[]=$row['Field']; } return $cols; }
function existeColumna(mysqli $db, string $tabla, string $col): bool { return in_array($col, columnasTabla($db,$tabla), true); }
function selectColumnaSql(mysqli $db, string $tabla, string $alias, string $columna, string $fallback, string $as): string {
    if (existeTabla($db, $tabla) && existeColumna($db, $tabla, $columna)) {
        return "{$alias}.`{$columna}` AS `{$as}`";
    }
    return "{$fallback} AS `{$as}`";
}
function validarEstadoAsignacion(string $e): string { return in_array($e, ['pendiente','en_proceso','finalizada','vencida','anulada'], true) ? $e : 'pendiente'; }
function validarUrlMaterial(string $url): string { $url=trim($url); if($url==='') return ''; if(preg_match('/^https?:\/\//i',$url) || preg_match('/^\//',$url)) return $url; return $url; }

function insertarFlexible(mysqli $db, string $tabla, array $data): int {
    if(!existeTabla($db,$tabla)) throw new Exception('No existe la tabla '.$tabla);
    $colsTabla = columnasTabla($db,$tabla);
    $data = array_intersect_key($data, array_flip($colsTabla));
    if(empty($data)) throw new Exception('No hay columnas válidas para insertar en '.$tabla);
    $cols=array_keys($data);
    $sql="INSERT INTO `{$tabla}` (`".implode('`,`',$cols)."`) VALUES (".implode(',',array_fill(0,count($cols),'?')).")";
    $stmt=$db->prepare($sql); if(!$stmt) throw new Exception($db->error);
    $vals=array_values($data); bindParams($stmt, dbTypes($vals), $vals);
    if(!$stmt->execute()){ $err=$stmt->error; $stmt->close(); throw new Exception($err); }
    $id=(int)$stmt->insert_id; if($id<=0) $id=(int)$db->insert_id; $stmt->close(); return $id;
}
function actualizarFlexible(mysqli $db, string $tabla, array $data, string $where, array $whereParams): bool {
    if(!existeTabla($db,$tabla)) return false;
    $colsTabla = columnasTabla($db,$tabla);
    $data = array_intersect_key($data, array_flip($colsTabla));
    if(empty($data)) return true;
    $sets=[]; foreach(array_keys($data) as $c){ $sets[]="`{$c}`=?"; }
    $sql="UPDATE `{$tabla}` SET ".implode(', ',$sets)." WHERE {$where}";
    $stmt=$db->prepare($sql); if(!$stmt) throw new Exception($db->error);
    $vals=array_merge(array_values($data), $whereParams); bindParams($stmt, dbTypes($vals), $vals);
    if(!$stmt->execute()){ $err=$stmt->error; $stmt->close(); throw new Exception($err); }
    $stmt->close(); return true;
}

function usuarioNombre(mysqli $db, int $id): string {
    if($id<=0 || !existeTabla($db,'usuarios')) return 'Usuario '.$id;
    $cols=columnasTabla($db,'usuarios');
    $idCol=in_array('id_usuario',$cols,true)?'id_usuario':(in_array('id',$cols,true)?'id':'');
    if($idCol==='') return 'Usuario '.$id;
    $nom=in_array('nombre_completo',$cols,true)?'nombre_completo':(in_array('nombre',$cols,true)?'nombre':(in_array('nombres',$cols,true)?'nombres':(in_array('usuario',$cols,true)?'usuario':'')));
    $ape=in_array('apellido',$cols,true)?'apellido':(in_array('apellidos',$cols,true)?'apellidos':'');
    $expr=$nom?"COALESCE(`{$nom}`,'')":"CAST(`{$idCol}` AS CHAR)";
    if($ape) $expr="TRIM(CONCAT_WS(' ',{$expr},COALESCE(`{$ape}`,'')))";
    $stmt=$db->prepare("SELECT {$expr} nombre FROM usuarios WHERE `{$idCol}`=? LIMIT 1");
    if(!$stmt) return 'Usuario '.$id;
    $stmt->bind_param('i',$id); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return trim((string)($r['nombre']??'')) ?: 'Usuario '.$id;
}
function textoTipoAsignacion(string $t): string {
    return [
        'responsable_aplica'=>'Responsable',
        'funcionario_responde'=>'Funcionario responde',
        'lms_individual'=>'Individual',
        'lms_masivo'=>'Masivo',
        'autoaplicada'=>'Autoaplicada',
        'curso_induccion'=>'Inducción / evaluación'
    ][$t] ?? 'Asignación';
}
function textoModalidad(string $m): string {
    return [
        'observacion_responsable'=>'Observación',
        'responsable_aplica'=>'Responsable aplica',
        'autoaplicada'=>'Autoaplicada',
        'formulario'=>'Formulario digital',
        'lms_induccion'=>'Inducción institucional',
        'curso'=>'Evaluación digital',
        'curso_induccion'=>'Inducción / evaluación'
    ][$m] ?? 'Pauta digital';
}
function esFormularioDigital(array $asignacion): bool {
    $modalidad = (string)($asignacion['modalidad_pauta'] ?? '');
    $tipo      = (string)($asignacion['tipo_instrumento'] ?? '');
    return $modalidad === 'formulario' || $tipo === 'formulario';
}
function esInduccionInstitucional(array $asignacion): bool {
    $modalidad = (string)($asignacion['modalidad_pauta'] ?? '');
    return in_array($modalidad, ['lms_induccion','induccion','curso_induccion'], true);
}
function esEvaluacionDigital(array $asignacion): bool {
    $modalidad = (string)($asignacion['modalidad_pauta'] ?? '');
    return in_array($modalidad, ['curso','evaluacion','evaluacion_digital'], true);
}
function esPautaConMaterialYPrueba(array $asignacion): bool {
     
    return esInduccionInstitucional($asignacion) || esFormularioDigital($asignacion) || esEvaluacionDigital($asignacion);
}
function textoModalidadCertificado(array $asignacion): string {
    return textoModalidad((string)($asignacion['modalidad_pauta'] ?? ''));
}
function labelContenidoInstrumento(array $asignacion): string {
    if(esFormularioDigital($asignacion)) return 'Formulario digital';
    if(esInduccionInstitucional($asignacion)) return 'Inducción institucional';
    $modalidad=(string)($asignacion['modalidad_pauta'] ?? '');
    if(in_array($modalidad,['curso','curso_induccion'],true)) return 'Evaluación digital';
    return 'Pauta digital';
}
function iconoContenidoInstrumento(array $asignacion): string {
    return esFormularioDigital($asignacion) ? 'window-sidebar' : 'ui-checks-grid';
}
function badgeEstado(string $estado): string {
    $d=[
        'pendiente'=>['Pendiente','warning','hourglass-split'],
        'en_proceso'=>['En proceso','primary','play-circle'],
        'finalizada'=>['Finalizada','success','check-circle'],
        'vencida'=>['Vencida','danger','exclamation-triangle'],
        'anulada'=>['Anulada','secondary','x-circle']
    ][$estado] ?? ['Sin estado','secondary','question-circle'];
    return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle"><i class="bi bi-'.$d[2].' me-1"></i>'.h($d[0]).'</span>';
}
function materialUrlWeb(?string $ruta): string {
    $ruta = trim((string)$ruta);
    if($ruta==='') return '';
    if(preg_match('/^https?:\/\//i',$ruta)) return $ruta;
    if(strpos($ruta,'/')===0) return $ruta;
    return $ruta;
}
function extensionArchivo(string $ruta): string { return strtolower(pathinfo(parse_url($ruta, PHP_URL_PATH) ?: $ruta, PATHINFO_EXTENSION)); }




function asegurarTablasMisPautas(mysqli $db): array {
    $errores=[];
    if(!existeTabla($db,'acreditacion_observacion_aplicaciones')){
        $sql="CREATE TABLE IF NOT EXISTS acreditacion_observacion_aplicaciones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            asignacion_id INT NULL,
            instrumento_id INT NOT NULL,
            establecimiento_id INT NULL,
            unidad_evaluada VARCHAR(180) NULL,
            fecha_observacion DATE NULL,
            rut_paciente VARCHAR(15) NULL,
            nombre_paciente VARCHAR(180) NULL,
            rut_funcionario_observado VARCHAR(15) NULL,
            funcionario_observado VARCHAR(180) NULL,
            aplicado_por INT NULL,
            fecha_inicio DATETIME NULL,
            fecha_cierre DATETIME NULL,
            porcentaje_cumplimiento DECIMAL(7,2) NULL,
            puntaje_obtenido DECIMAL(7,2) NULL,
            cumple TINYINT(1) NULL,
            observacion_general TEXT NULL,
            estado ENUM('pendiente','en_proceso','finalizada','anulada') NOT NULL DEFAULT 'pendiente',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_asignacion (asignacion_id), INDEX idx_instrumento (instrumento_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if(!$db->query($sql)) $errores[]=$db->error;
    }
    if(!existeTabla($db,'acreditacion_lms_respuestas_detalle')){
        $sql="CREATE TABLE IF NOT EXISTS acreditacion_lms_respuestas_detalle (
            id INT AUTO_INCREMENT PRIMARY KEY,
            aplicacion_id INT NOT NULL,
            item_id INT NOT NULL,
            opcion_id INT NULL,
            respuesta_texto TEXT NULL,
            es_correcta TINYINT(1) NULL,
            puntaje_obtenido DECIMAL(7,2) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_aplicacion (aplicacion_id), INDEX idx_item (item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if(!$db->query($sql)) $errores[]=$db->error;
    }
    if(!existeTabla($db,'acreditacion_formulario_slides_intro')){
        $sql="CREATE TABLE IF NOT EXISTS acreditacion_formulario_slides_intro (
            id INT AUTO_INCREMENT PRIMARY KEY,
            instrumento_id INT NOT NULL,
            titulo VARCHAR(220) NOT NULL,
            subtitulo VARCHAR(220) NULL,
            descripcion TEXT NULL,
            icono VARCHAR(80) NULL,
            tema VARCHAR(40) NOT NULL DEFAULT 'primary',
            orden INT NOT NULL DEFAULT 0,
            activo TINYINT(1) NOT NULL DEFAULT 1,
            creado_por INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_instrumento (instrumento_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if(!$db->query($sql)) $errores[]=$db->error;
    }
    $alters=[
        ['acreditacion_observacion_asignaciones','usuario_destinatario_id',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN usuario_destinatario_id INT NULL AFTER asignado_a_usuario_id"],
        ['acreditacion_observacion_asignaciones','tipo_asignacion',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN tipo_asignacion ENUM('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica' AFTER punto_verificacion_id"],
        ['acreditacion_observacion_asignaciones','requiere_respuesta_personal',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0 AFTER usuario_destinatario_id"],
        ['acreditacion_observacion_asignaciones','finalizada_at',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN finalizada_at DATETIME NULL AFTER recordatorio_vencimiento_at"],
        ['acreditacion_observacion_aplicaciones','porcentaje_cumplimiento',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN porcentaje_cumplimiento DECIMAL(7,2) NULL AFTER fecha_cierre"],
        ['acreditacion_observacion_aplicaciones','puntaje_obtenido',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN puntaje_obtenido DECIMAL(7,2) NULL AFTER porcentaje_cumplimiento"],
        ['acreditacion_observacion_aplicaciones','nota_final',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN nota_final DECIMAL(4,1) NULL AFTER puntaje_obtenido"],
        ['acreditacion_observacion_aplicaciones','material_estudio_visto',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_visto TINYINT(1) NOT NULL DEFAULT 0 AFTER estado"],
        ['acreditacion_observacion_aplicaciones','material_estudio_visto_at',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_visto_at DATETIME NULL AFTER material_estudio_visto"],
        ['acreditacion_observacion_aplicaciones','material_estudio_progreso_json',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_progreso_json TEXT NULL AFTER material_estudio_visto_at"],
        ['acreditacion_observacion_aplicaciones','material_estudio_ultima_diapositiva',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_ultima_diapositiva INT NOT NULL DEFAULT 0 AFTER material_estudio_progreso_json"],
        ['acreditacion_observacion_aplicaciones','material_estudio_total_diapositivas',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_total_diapositivas INT NOT NULL DEFAULT 0 AFTER material_estudio_ultima_diapositiva"],
        ['acreditacion_observacion_aplicaciones','material_estudio_porcentaje',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN material_estudio_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER material_estudio_total_diapositivas"],
        ['acreditacion_observacion_aplicaciones','cumple',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN cumple TINYINT(1) NULL AFTER nota_final"],
        ['acreditacion_observacion_aplicaciones','observacion_general',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN observacion_general TEXT NULL AFTER cumple"],
        ['acreditacion_observacion_aplicaciones','firma_base64',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_base64 LONGTEXT NULL AFTER observacion_general"],
        ['acreditacion_observacion_aplicaciones','firma_nombre',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_nombre VARCHAR(220) NULL AFTER firma_base64"],
        ['acreditacion_observacion_aplicaciones','firma_fecha',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_fecha DATETIME NULL AFTER firma_nombre"],
        ['acreditacion_observacion_aplicaciones','firma_ip',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN firma_ip VARCHAR(80) NULL AFTER firma_fecha"],
        ['acreditacion_lms_respuestas_detalle','puntaje_obtenido',"ALTER TABLE acreditacion_lms_respuestas_detalle ADD COLUMN puntaje_obtenido DECIMAL(7,2) NOT NULL DEFAULT 0 AFTER es_correcta"],
    ];
    foreach($alters as [$t,$c,$sql]){ if(existeTabla($db,$t) && !existeColumna($db,$t,$c)){ if(!$db->query($sql)) $errores[]=$db->error; } }
    return $errores;
}




function verTodasMisPautasActiva(): bool {
    return !empty($_GET['ver_todas']) && esAdminSesionMisPautas();
}
function whereUsuarioAsignacion(mysqli $db, string $alias='a'): string {
    if (verTodasMisPautasActiva()) {
        return '1=1';
    }
    $partes=["{$alias}.asignado_a_usuario_id = ?"];
    if(existeColumna($db,'acreditacion_observacion_asignaciones','usuario_destinatario_id')) $partes[]="{$alias}.usuario_destinatario_id = ?";
    return '('.implode(' OR ',$partes).')';
}
function paramsUsuarioAsignacion(mysqli $db, int $usuarioId): array {
    if (verTodasMisPautasActiva()) {
        return [];
    }
    $params=[$usuarioId];
    if(existeColumna($db,'acreditacion_observacion_asignaciones','usuario_destinatario_id')) $params[]=$usuarioId;
    return $params;
}
function typesUsuarioAsignacion(mysqli $db): string { return str_repeat('i', count(paramsUsuarioAsignacion($db, 1))); }

function obtenerAsignacionUsuario(mysqli $db, int $asignacionId, int $usuarioId): ?array {
    if($asignacionId<=0 || !existeTabla($db,'acreditacion_observacion_asignaciones') || !existeTabla($db,'acreditacion_observacion_instrumentos')) return null;
    $whereUser = whereUsuarioAsignacion($db,'a');
    $whereElim = existeColumna($db,'acreditacion_observacion_instrumentos','eliminado') ? ' AND COALESCE(i.eliminado,0)=0 ' : '';
    $sql="SELECT a.*, i.codigo, i.nombre, i.descripcion, i.tipo_instrumento, i.modalidad_pauta, i.tiempo_estimado_minutos,
                 i.puntaje_aprobacion, i.umbral_porcentaje, i.requiere_rut_paciente, i.requiere_firma, i.bloqueada_por_version
          FROM acreditacion_observacion_asignaciones a
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id = a.instrumento_id
          WHERE a.id = ? AND a.estado <> 'anulada' AND {$whereUser} {$whereElim}
          LIMIT 1";
    $params=array_merge([$asignacionId], paramsUsuarioAsignacion($db,$usuarioId));
    $types='i'.typesUsuarioAsignacion($db);
    $stmt=$db->prepare($sql); if(!$stmt) return null;
    bindParams($stmt,$types,$params); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $r ?: null;
}
function obtenerAplicacionAsignacion(mysqli $db, int $asignacionId): ?array {
    if($asignacionId<=0 || !existeTabla($db,'acreditacion_observacion_aplicaciones')) return null;
    $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_aplicaciones WHERE asignacion_id=? ORDER BY id DESC LIMIT 1");
    if(!$stmt) return null;
    $stmt->bind_param('i',$asignacionId); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $r ?: null;
}
function obtenerItemsPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_items')) return [];
    $items=[];
    $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_items WHERE instrumento_id=? AND activo=1 ORDER BY orden ASC, id ASC");
    if($stmt){
        $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result();
        while($it=$res->fetch_assoc()){
            $it['opciones']=[];
            if(existeTabla($db,'acreditacion_observacion_item_opciones')){
                $stmtO=$db->prepare("SELECT * FROM acreditacion_observacion_item_opciones WHERE item_id=? AND activo=1 ORDER BY orden ASC, id ASC");
                if($stmtO){ $iid=(int)$it['id']; $stmtO->bind_param('i',$iid); $stmtO->execute(); $resO=$stmtO->get_result(); while($op=$resO->fetch_assoc()) $it['opciones'][]=$op; $stmtO->close(); }
            }
            $items[]=$it;
        }
        $stmt->close();
    }
    return $items;
}
function obtenerMaterialesPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_lms_materiales')) return [];
    $out=[]; $stmt=$db->prepare("SELECT * FROM acreditacion_lms_materiales WHERE instrumento_id=? AND activo=1 ORDER BY orden ASC, id ASC");
    if($stmt){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()) $out[]=$r; $stmt->close(); }
    return $out;
}

function obtenerSlidesIntroPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_formulario_slides_intro')) return [];
    $out=[];
    $stmt=$db->prepare("SELECT * FROM acreditacion_formulario_slides_intro WHERE instrumento_id=? AND activo=1 ORDER BY orden ASC, id ASC");
    if($stmt){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()) $out[]=$r; $stmt->close(); }
    return $out;
}
function materialesImagen(array $materiales): array {
    $out=[];
    foreach($materiales as $m){
        $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? ''));
        $ext=extensionArchivo($url);
        $tipo=(string)($m['tipo_material'] ?? 'archivo');
        if($url && ($tipo==='imagen' || in_array($ext,['jpg','jpeg','png','webp','gif'],true))) $out[]=$m;
    }
    return $out;
}
function materialesNoImagen(array $materiales): array {
    $out=[];
    foreach($materiales as $m){
        $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? ''));
        $ext=extensionArchivo($url);
        $tipo=(string)($m['tipo_material'] ?? 'archivo');
        if(!($url && ($tipo==='imagen' || in_array($ext,['jpg','jpeg','png','webp','gif'],true)))) $out[]=$m;
    }
    return $out;
}
function temaSlideClase(string $tema): string {
    return [
        'primary'=>'intro-primary','success'=>'intro-success','warning'=>'intro-warning','danger'=>'intro-danger','info'=>'intro-info','purple'=>'intro-purple','dark'=>'intro-dark'
    ][$tema] ?? 'intro-primary';
}
function labelTipoCampoFormulario(string $tipo): string {
    return [
        'criterio'=>'Criterio',
        'texto_corto'=>'Texto corto',
        'texto_largo'=>'Texto largo',
        'fecha'=>'Fecha',
        'fecha_hora'=>'Fecha y hora',
        'numero'=>'Número',
        'selector'=>'Selector',
        'rut'=>'RUT',
        'firma'=>'Firma digital'
    ][$tipo] ?? 'Campo';
}
function agruparItemsPorSeccion(array $items): array {
    $grupos=[];
    foreach($items as $it){
        $sec=trim((string)($it['seccion_formulario'] ?? ''));
        if($sec==='') $sec='Formulario';
        if(!isset($grupos[$sec])) $grupos[$sec]=[];
        $grupos[$sec][]=$it;
    }
    return $grupos;
}

function pautaRequiereFirmaCierre(?array $asignacion, array $items=[]): bool {
    if(!$asignacion) return false;

     
     
    if(array_key_exists('requiere_firma', $asignacion)){
        $valor = $asignacion['requiere_firma'];
        if($valor !== null && $valor !== ''){
            return (int)$valor === 1;
        }
    }

     
     
    foreach($items as $it){
        if(trim((string)($it['tipo_campo_formulario'] ?? '')) === 'firma') return true;
    }
    return false;
}
function valorInputFechaHora(string $v): string {
    $v=trim($v);
    if($v==='') return '';
    $v=str_replace(' ', 'T', $v);
    return substr($v,0,16);
}
function valorInputFecha(string $v): string {
    $v=trim($v);
    if($v==='') return '';
    $ts=strtotime($v);
    return $ts ? date('Y-m-d',$ts) : substr($v,0,10);
}
function obtenerRespuestasAplicacion(mysqli $db, int $aplicacionId): array {
    if($aplicacionId<=0 || !existeTabla($db,'acreditacion_lms_respuestas_detalle')) return [];
    $out=[]; $stmt=$db->prepare("SELECT * FROM acreditacion_lms_respuestas_detalle WHERE aplicacion_id=? ORDER BY id ASC");
    if($stmt){
        $stmt->bind_param('i',$aplicacionId); $stmt->execute(); $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){
            $iid=(int)($r['item_id']??0); if($iid<=0) continue;
            $out[$iid][]=$r;
        }
        $stmt->close();
    }
    return $out;
}
function valorRespuestaAnterior(array $respuestas, int $itemId) {
    if(empty($respuestas[$itemId])) return null;
    if(count($respuestas[$itemId])===1){
        $r=$respuestas[$itemId][0];
        if(!empty($r['opcion_id'])) return (int)$r['opcion_id'];
        return (string)($r['respuesta_texto'] ?? '');
    }
    $ids=[]; foreach($respuestas[$itemId] as $r){ if(!empty($r['opcion_id'])) $ids[]=(int)$r['opcion_id']; }
    return $ids;
}





function progresoMaterialDesdeAplicacion(?array $aplicacion, int $totalSlides): array {
    $totalSlides=max(0,$totalSlides);
    $vistos=[];
    if($totalSlides>0 && !empty($aplicacion) && (int)($aplicacion['material_estudio_visto'] ?? 0) === 1){
        $vistos=range(0,$totalSlides-1);
    } elseif(!empty($aplicacion['material_estudio_progreso_json'])) {
        $raw=json_decode((string)$aplicacion['material_estudio_progreso_json'], true);
        if(is_array($raw)){
            foreach($raw as $v){
                $i=(int)$v;
                if($i>=0 && $i<$totalSlides) $vistos[$i]=$i;
            }
        }
    }
    ksort($vistos);
    $vistos=array_values($vistos);
    $ultima=(int)($aplicacion['material_estudio_ultima_diapositiva'] ?? 0);
    if($ultima<0 || ($totalSlides>0 && $ultima>=$totalSlides)) $ultima=0;
    $porcentaje=$totalSlides>0 ? round((count($vistos)/$totalSlides)*100,2) : 100.0;
    return [
        'vistos'=>$vistos,
        'total'=>$totalSlides,
        'ultima'=>$ultima,
        'porcentaje'=>$porcentaje,
        'completo'=>$totalSlides===0 || count($vistos)>=$totalSlides
    ];
}
function porcentajeSeguroListado($valor): float {
    $p=decimalValor($valor,0);
    if($p<0) $p=0;
    if($p>100) $p=100;
    return round($p,2);
}
function progresoListadoMaterial(array $a): array {
    $total=(int)($a['material_estudio_total_diapositivas'] ?? 0);
    if($total<=0) $total=(int)($a['total_materiales'] ?? 0);
    $visto=(int)($a['material_estudio_visto'] ?? 0) === 1;
    $porcentaje=$visto ? 100.0 : porcentajeSeguroListado($a['material_estudio_porcentaje'] ?? 0);
    if($total<=0){
        return ['total'=>0,'vistos'=>0,'porcentaje'=>0.0,'ultima'=>0,'detalle'=>'Sin material cargado','completo'=>false];
    }
    $vistos=(int)floor(($porcentaje/100)*$total);
    if($porcentaje>0 && $vistos<1) $vistos=1;
    if($visto || $porcentaje>=100){ $vistos=$total; $porcentaje=100.0; }
    if($vistos>$total) $vistos=$total;
    $ultima=(int)($a['material_estudio_ultima_diapositiva'] ?? 0);
    if($ultima<0) $ultima=0;
    if($ultima>=$total) $ultima=$total-1;
    $diapositivaActual=$porcentaje>0 ? ($ultima+1) : 0;
    $detalle=$porcentaje>=100
        ? 'Material completado: '.$total.' de '.$total.' diapositiva(s)'
        : ($porcentaje>0
            ? 'Va en diapositiva '.$diapositivaActual.' de '.$total.' · '.$vistos.' revisada(s)'
            : 'Material pendiente · 0 de '.$total.' diapositiva(s)');
    return ['total'=>$total,'vistos'=>$vistos,'porcentaje'=>$porcentaje,'ultima'=>$diapositivaActual,'detalle'=>$detalle,'completo'=>$porcentaje>=100];
}
function progresoListadoPrueba(array $a): array {
    $total=max(0,(int)($a['total_items'] ?? 0));
    $respondidas=max(0,(int)($a['total_respuestas_guardadas'] ?? 0));
    if($respondidas>$total && $total>0) $respondidas=$total;
    $finalizada=((string)($a['estado'] ?? '')==='finalizada') || ((string)($a['estado_aplicacion'] ?? '')==='finalizada');
    $porcentaje=$total>0 ? round(($respondidas/$total)*100,2) : 0.0;
    if($finalizada && $total>0 && $respondidas===$total) $porcentaje=100.0;
    $detalle=$total>0 ? ($respondidas.' de '.$total.' pregunta(s) respondida(s)') : 'Sin preguntas configuradas';
    return ['total'=>$total,'respondidas'=>$respondidas,'porcentaje'=>$porcentaje,'detalle'=>$detalle,'completo'=>$total>0 && $respondidas>=$total];
}
function faseListadoPauta(array $a, array $mat, array $prueba): array {
    $finalizada=((string)($a['estado'] ?? '')==='finalizada') || ((string)($a['estado_aplicacion'] ?? '')==='finalizada');
    if($finalizada) return ['Finalizada','done','bi-check-circle-fill'];
    if(esPautaConMaterialYPrueba($a) && $mat['total']>0 && !$mat['completo']) return ['Fase 1: leyendo material','study','bi-collection-play'];
    if(esPautaConMaterialYPrueba($a) && $mat['completo'] && $prueba['respondidas']<=0) return ['Fase 2: prueba disponible','ready','bi-unlock-fill'];
    if($prueba['respondidas']>0 && !$prueba['completo']) return ['Fase 2: prueba en proceso','test','bi-pencil-square'];
    if($prueba['completo']) return ['Lista para finalizar','ready','bi-flag-fill'];
    return ['Pendiente de respuesta','study','bi-hourglass-split'];
}

function guardarProgresoMaterialEstudio(mysqli $db, int $usuarioId, array $asignacion, array $materiales, int $indiceActual, array $vistosEntrada): array {
    $asignacionId=(int)($asignacion['id'] ?? 0);
    $instrumentoId=(int)($asignacion['instrumento_id'] ?? 0);
    if($asignacionId<=0 || $instrumentoId<=0) throw new Exception('Asignación inválida.');
    if(($asignacion['estado'] ?? '') === 'finalizada') throw new Exception('Esta pauta ya está finalizada.');
    if(!esPautaConMaterialYPrueba($asignacion)) throw new Exception('Esta pauta no usa material de estudio obligatorio.');

    $total=count($materiales);
    if($total<=0) throw new Exception('Esta pauta no tiene material de estudio cargado.');
    if($indiceActual<0) $indiceActual=0;
    if($indiceActual>=$total) $indiceActual=$total-1;

    $vistos=[];
    foreach($vistosEntrada as $v){
        $i=(int)$v;
        if($i>=0 && $i<$total) $vistos[$i]=$i;
    }
    $vistos[$indiceActual]=$indiceActual;
    ksort($vistos);
    $vistos=array_values($vistos);

    $porcentaje=round((count($vistos)/$total)*100,2);
    $completo=count($vistos)>=$total;
    $fechaAhora=date('Y-m-d H:i:s');
    $aplicacion=obtenerAplicacionAsignacion($db,$asignacionId);

    $dataApp=[
        'asignacion_id'=>$asignacionId,
        'instrumento_id'=>$instrumentoId,
        'establecimiento_id'=>isset($asignacion['establecimiento_id']) ? (int)$asignacion['establecimiento_id'] : null,
        'unidad_evaluada'=>$asignacion['unidad_evaluada'] ?? '',
        'fecha_observacion'=>date('Y-m-d'),
        'aplicado_por'=>$usuarioId,
        'estado'=>'en_proceso',
        'material_estudio_visto'=>$completo ? 1 : 0,
        'material_estudio_progreso_json'=>json_encode($vistos, JSON_UNESCAPED_UNICODE),
        'material_estudio_ultima_diapositiva'=>$indiceActual,
        'material_estudio_total_diapositivas'=>$total,
        'material_estudio_porcentaje'=>$porcentaje,
    ];
    if($completo && empty($aplicacion['material_estudio_visto_at'])){
        $dataApp['material_estudio_visto_at']=$fechaAhora;
    }

    if($aplicacion){
        $aplicacionId=(int)$aplicacion['id'];
        actualizarFlexible($db,'acreditacion_observacion_aplicaciones',$dataApp,'id=?',[$aplicacionId]);
    } else {
        $dataApp['fecha_inicio']=$fechaAhora;
        $aplicacionId=insertarFlexible($db,'acreditacion_observacion_aplicaciones',$dataApp);
    }

    actualizarFlexible($db,'acreditacion_observacion_asignaciones',[
        'estado'=>'en_proceso',
        'updated_at'=>$fechaAhora
    ],'id=?',[$asignacionId]);

    return [
        'aplicacion_id'=>$aplicacionId,
        'vistos'=>$vistos,
        'total'=>$total,
        'porcentaje'=>$porcentaje,
        'completo'=>$completo,
        'ultima'=>$indiceActual,
        'material_estudio_visto'=>$completo ? 1 : 0
    ];
}




function guardarRespuestaPauta(mysqli $db, int $usuarioId, array $asignacion, array $items, bool $finalizar): int {
    $asignacionId=(int)$asignacion['id'];
    $instrumentoId=(int)$asignacion['instrumento_id'];
    if($asignacionId<=0 || $instrumentoId<=0) throw new Exception('Asignación inválida.');
    if(($asignacion['estado'] ?? '') === 'finalizada') throw new Exception('Esta pauta ya está finalizada y no puede modificarse.');
    if(!empty($asignacion['bloqueada_por_version'])) throw new Exception('Esta pauta corresponde a una versión bloqueada. Solicita una nueva asignación de la versión vigente.');

    $aplicacion=obtenerAplicacionAsignacion($db,$asignacionId);
    $materialesEstudio = esPautaConMaterialYPrueba($asignacion) ? obtenerMaterialesPauta($db, $instrumentoId) : [];
    $materialMarcadoPost = limpiar($_POST['material_estudiado'] ?? '') === '1';
    $materialMarcadoAntes = !empty($aplicacion) && (int)($aplicacion['material_estudio_visto'] ?? 0) === 1;
    if(esPautaConMaterialYPrueba($asignacion) && !empty($materialesEstudio) && !$materialMarcadoPost && !$materialMarcadoAntes){
        throw new Exception('Primero debes revisar y marcar el material de estudio antes de responder la prueba.');
    }

    $estadoApp=$finalizar?'finalizada':'en_proceso';
    $fechaAhora=date('Y-m-d H:i:s');
    $firmaBase64=limpiar($_POST['firma_base64'] ?? '');
    $firmaNombre=limpiar($_POST['firma_nombre'] ?? ('Usuario '.$usuarioId));
    $requiereFirmaCierre = pautaRequiereFirmaCierre($asignacion, $items);
    if($finalizar && $requiereFirmaCierre){
        $firmaAnterior=trim((string)($aplicacion['firma_base64'] ?? ''));
        if($firmaBase64==='' && $firmaAnterior===''){
            throw new Exception('Antes de finalizar debes firmar digitalmente la pauta, porque el Diseñador la dejó como obligatoria.');
        }
        if($firmaBase64!=='' && !preg_match('/^data:image\/(png|jpeg);base64,/i',$firmaBase64)){
            throw new Exception('La firma digital no tiene un formato válido. Limpia la firma e inténtalo nuevamente.');
        }
        if($firmaBase64==='') $firmaBase64=$firmaAnterior;
    } elseif($firmaBase64!=='' && !preg_match('/^data:image\/(png|jpeg);base64,/i',$firmaBase64)){
        $firmaBase64='';
    }

    $dataApp=[
        'asignacion_id'=>$asignacionId,
        'instrumento_id'=>$instrumentoId,
        'establecimiento_id'=>isset($asignacion['establecimiento_id']) ? (int)$asignacion['establecimiento_id'] : null,
        'unidad_evaluada'=>$asignacion['unidad_evaluada'] ?? '',
        'fecha_observacion'=>date('Y-m-d'),
        'rut_paciente'=>limpiar($_POST['rut_paciente'] ?? ''),
        'nombre_paciente'=>limpiar($_POST['nombre_paciente'] ?? ''),
        'rut_funcionario_observado'=>limpiar($_POST['rut_funcionario_observado'] ?? ''),
        'funcionario_observado'=>limpiar($_POST['funcionario_observado'] ?? ''),
        'aplicado_por'=>$usuarioId,
        'observacion_general'=>limpiar($_POST['observacion_general'] ?? ''),
        'estado'=>$estadoApp,
        'material_estudio_visto'=>($materialMarcadoPost || $materialMarcadoAntes || empty($materialesEstudio)) ? 1 : 0,
    ];
    if(($materialMarcadoPost || $materialMarcadoAntes || empty($materialesEstudio)) && empty($aplicacion['material_estudio_visto_at'])){
        $dataApp['material_estudio_visto_at']=$fechaAhora;
    }
    if($finalizar && $requiereFirmaCierre){
        $dataApp['firma_base64']=$firmaBase64;
        $dataApp['firma_nombre']=$firmaNombre;
        $dataApp['firma_fecha']=$fechaAhora;
        $dataApp['firma_ip']=$_SERVER['REMOTE_ADDR'] ?? '';
    }

    if($aplicacion){
        $aplicacionId=(int)$aplicacion['id'];
        $dataApp['fecha_cierre']=$finalizar ? $fechaAhora : ($aplicacion['fecha_cierre'] ?? null);
        actualizarFlexible($db,'acreditacion_observacion_aplicaciones',$dataApp,'id=?',[$aplicacionId]);
    } else {
        $dataApp['fecha_inicio']=$fechaAhora;
        $dataApp['fecha_cierre']=$finalizar ? $fechaAhora : null;
        $aplicacionId=insertarFlexible($db,'acreditacion_observacion_aplicaciones',$dataApp);
    }

    if($stmt=$db->prepare("DELETE FROM acreditacion_lms_respuestas_detalle WHERE aplicacion_id=?")){ $stmt->bind_param('i',$aplicacionId); $stmt->execute(); $stmt->close(); }

    $totalMax=0.0; $totalPuntaje=0.0; $totalEvaluables=0; $totalCumple=0;
    foreach($items as $it){
        $itemId=(int)$it['id']; if($itemId<=0) continue;
        $tipoResp=(string)($it['tipo_respuesta'] ?? 'cumple_no_cumple');
        $tipoLms=(string)($it['tipo_pregunta_lms'] ?? 'ninguna');
        $puntaje=max(0, decimalValor($it['puntaje'] ?? 1, 1));
        $campo='respuesta_'.$itemId;
        $itemScore=0.0; $respuestaTexto=''; $esCorrecta=null; $opcionesSeleccionadas=[];

        if(in_array($tipoLms, ['opcion_unica','verdadero_falso'], true)){
            $opId=entero($_POST[$campo] ?? 0);
            if($opId>0) $opcionesSeleccionadas=[$opId];
            $correctas=[]; foreach($it['opciones'] as $op){ if(!empty($op['es_correcta'])) $correctas[]=(int)$op['id']; }
            $esCorrecta = ($opId>0 && in_array($opId,$correctas,true)) ? 1 : 0;
            $itemScore = $esCorrecta ? $puntaje : 0.0;
            if(!empty($opcionesSeleccionadas)){
                insertarFlexible($db,'acreditacion_lms_respuestas_detalle',[
                    'aplicacion_id'=>$aplicacionId,'item_id'=>$itemId,'opcion_id'=>$opId,'respuesta_texto'=>'','es_correcta'=>$esCorrecta,'puntaje_obtenido'=>$itemScore
                ]);
            } else {
                insertarFlexible($db,'acreditacion_lms_respuestas_detalle',[
                    'aplicacion_id'=>$aplicacionId,'item_id'=>$itemId,'opcion_id'=>null,'respuesta_texto'=>'','es_correcta'=>0,'puntaje_obtenido'=>0
                ]);
            }
            $totalMax += $puntaje; $totalPuntaje += $itemScore;
        } elseif($tipoLms === 'opcion_multiple'){
            $raw=$_POST[$campo] ?? [];
            if(!is_array($raw)) $raw=[$raw];
            foreach($raw as $v){ $id=entero($v); if($id>0)$opcionesSeleccionadas[$id]=$id; }
            $opcionesSeleccionadas=array_values($opcionesSeleccionadas);
            $correctas=[]; foreach($it['opciones'] as $op){ if(!empty($op['es_correcta'])) $correctas[]=(int)$op['id']; }
            sort($correctas); $sel=$opcionesSeleccionadas; sort($sel);
            $esCorrecta = (!empty($correctas) && $sel === $correctas) ? 1 : 0;
            $itemScore = $esCorrecta ? $puntaje : 0.0;
            if(empty($opcionesSeleccionadas)){
                insertarFlexible($db,'acreditacion_lms_respuestas_detalle',['aplicacion_id'=>$aplicacionId,'item_id'=>$itemId,'opcion_id'=>null,'respuesta_texto'=>'','es_correcta'=>0,'puntaje_obtenido'=>0]);
            } else {
                $primero=true;
                foreach($opcionesSeleccionadas as $opId){
                    insertarFlexible($db,'acreditacion_lms_respuestas_detalle',[
                        'aplicacion_id'=>$aplicacionId,'item_id'=>$itemId,'opcion_id'=>$opId,'respuesta_texto'=>'','es_correcta'=>$esCorrecta,'puntaje_obtenido'=>$primero?$itemScore:0
                    ]);
                    $primero=false;
                }
            }
            $totalMax += $puntaje; $totalPuntaje += $itemScore;
        } else {
            $respuestaTexto=limpiar($_POST[$campo] ?? '');
            if($tipoResp==='cumple_no_cumple'){
                if($respuestaTexto !== 'no_aplica'){
                    $totalEvaluables++; $totalMax += $puntaje;
                    if($respuestaTexto === 'cumple'){ $totalCumple++; $itemScore=$puntaje; }
                }
            } elseif($tipoResp==='si_no'){
                $totalEvaluables++; $totalMax += $puntaje;
                if($respuestaTexto === 'si'){ $totalCumple++; $itemScore=$puntaje; }
            } else {
                if($respuestaTexto!==''){ $totalEvaluables++; }
            }
            insertarFlexible($db,'acreditacion_lms_respuestas_detalle',[
                'aplicacion_id'=>$aplicacionId,'item_id'=>$itemId,'opcion_id'=>null,'respuesta_texto'=>$respuestaTexto,'es_correcta'=>null,'puntaje_obtenido'=>$itemScore
            ]);
            $totalPuntaje += $itemScore;
        }
    }

     
     
     
    $porcentaje = $totalMax > 0
        ? round(($totalPuntaje / $totalMax) * 100, 2)
        : ($totalEvaluables>0 ? round(($totalCumple/$totalEvaluables)*100,2) : 0);
    $umbral = decimalValor($asignacion['puntaje_aprobacion'] ?? $asignacion['umbral_porcentaje'] ?? 75, 75);
    $cumple = $finalizar ? ($porcentaje >= $umbral ? 1 : 0) : null;
    $notaFinal = notaDesdePorcentaje($porcentaje);

    actualizarFlexible($db,'acreditacion_observacion_aplicaciones',[
        'porcentaje_cumplimiento'=>$porcentaje,
        'puntaje_obtenido'=>$totalPuntaje,
        'nota_final'=>$notaFinal,
        'cumple'=>$cumple,
        'estado'=>$estadoApp,
        'fecha_cierre'=>$finalizar ? $fechaAhora : null,
    ],'id=?',[$aplicacionId]);

    actualizarFlexible($db,'acreditacion_observacion_asignaciones',[
        'estado'=>$finalizar?'finalizada':'en_proceso',
        'finalizada_at'=>$finalizar?$fechaAhora:null,
        'updated_at'=>$fechaAhora
    ],'id=?',[$asignacionId]);

    return $aplicacionId;
}




$usuarioId=$__usuarioSesionId;
$usuarioNombre=usuarioNombre($dbPrincipal,$usuarioId);
$verTodasAsignaciones = verTodasMisPautasActiva();
$mensaje_error=''; $mensaje_exito=''; $mensaje_advertencia='';
$erroresMig=asegurarTablasMisPautas($dbAcreditacion);
if($erroresMig) $mensaje_advertencia='Advertencia de base de datos: '.implode(' | ',$erroresMig);

$asignacionId=entero($_GET['asignacion_id'] ?? $_POST['asignacion_id'] ?? 0);
$asignacionActual=$asignacionId>0?obtenerAsignacionUsuario($dbAcreditacion,$asignacionId,$usuarioId):null;
$itemsActuales=$asignacionActual?obtenerItemsPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
$materialesActuales=$asignacionActual?obtenerMaterialesPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
$slidesActuales=$asignacionActual?obtenerSlidesIntroPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
$imagenesIntroActuales=materialesImagen($materialesActuales);
$aplicacionActual=$asignacionActual?obtenerAplicacionAsignacion($dbAcreditacion,$asignacionId):null;
$respuestasActuales=$aplicacionActual?obtenerRespuestasAplicacion($dbAcreditacion,(int)$aplicacionActual['id']):[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    $accion=limpiar($_POST['accion'] ?? '');
    $esAjaxPregunta = ($accion === 'guardar_respuesta_ajax');
    $esAjaxMaterial = ($accion === 'guardar_progreso_material');
    if(!validarCsrf()){
        if($esAjaxPregunta || $esAjaxMaterial){ header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'msg'=>'Token de seguridad inválido. Recarga la página.'], JSON_UNESCAPED_UNICODE); exit(); }
        $mensaje_error='Token de seguridad inválido. Recarga la página.';
    } else {
        try{
            if($accion==='guardar_progreso_material'){
                if(!$asignacionActual) throw new Exception('No se encontró la asignación o no pertenece a tu usuario.');
                $vistosRaw=json_decode((string)($_POST['vistos_json'] ?? '[]'), true);
                if(!is_array($vistosRaw)) $vistosRaw=[];
                $indice=entero($_POST['slide_index'] ?? 0);
                $progreso=guardarProgresoMaterialEstudio($dbAcreditacion,$usuarioId,$asignacionActual,$materialesActuales,$indice,$vistosRaw);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok'=>true,'msg'=>'Progreso del material guardado'] + $progreso, JSON_UNESCAPED_UNICODE);
                exit();
            }
            if($accion==='guardar_respuesta' || $accion==='finalizar_respuesta' || $accion==='guardar_respuesta_ajax'){
                if(!$asignacionActual) throw new Exception('No se encontró la asignación o no pertenece a tu usuario.');
                if(empty($itemsActuales)) throw new Exception('Esta pauta no tiene preguntas configuradas. Solicita revisar el contenido de la pauta.');
                $finalizar=$accion==='finalizar_respuesta';
                $aplicacionId=guardarRespuestaPauta($dbAcreditacion,$usuarioId,$asignacionActual,$itemsActuales,$finalizar);
                if($esAjaxPregunta){
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok'=>true,'msg'=>'Respuesta guardada','aplicacion_id'=>$aplicacionId,'estado'=>'en_proceso'], JSON_UNESCAPED_UNICODE);
                    exit();
                }
                header('Location: AcreditacionMisPautas.php?asignacion_id='.$asignacionId.'&ok='.($finalizar?'finalizada':'guardada'));
                exit();
            }
        } catch(Exception $e){
            if($esAjaxPregunta || $esAjaxMaterial){ header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'msg'=>$e->getMessage()], JSON_UNESCAPED_UNICODE); exit(); }
            $mensaje_error=$e->getMessage();
        }
    }
}
if(isset($_GET['ok'])){
    $mensaje_exito=[
        'guardada'=>'Respuesta guardada como avance. Puedes seguir completándola más tarde.',
        'finalizada'=>'Pauta finalizada correctamente. La respuesta quedó cerrada.',
    ][limpiar($_GET['ok'])] ?? 'Operación realizada.';
    if($asignacionId>0){
        $asignacionActual=obtenerAsignacionUsuario($dbAcreditacion,$asignacionId,$usuarioId);
        $itemsActuales=$asignacionActual?obtenerItemsPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
        $materialesActuales=$asignacionActual?obtenerMaterialesPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
        $slidesActuales=$asignacionActual?obtenerSlidesIntroPauta($dbAcreditacion,(int)$asignacionActual['instrumento_id']):[];
        $imagenesIntroActuales=materialesImagen($materialesActuales);
        $aplicacionActual=$asignacionActual?obtenerAplicacionAsignacion($dbAcreditacion,$asignacionId):null;
        $respuestasActuales=$aplicacionActual?obtenerRespuestasAplicacion($dbAcreditacion,(int)$aplicacionActual['id']):[];
    }
}




$filtroEstado=limpiar($_GET['estado'] ?? '');
$q=limpiar($_GET['q'] ?? '');
if(!in_array($filtroEstado,['pendiente','en_proceso','finalizada','vencida'],true)) $filtroEstado='';
$where=[whereUsuarioAsignacion($dbAcreditacion,'a'), "a.estado <> 'anulada'"];
$types=typesUsuarioAsignacion($dbAcreditacion);
$params=paramsUsuarioAsignacion($dbAcreditacion,$usuarioId);
if($filtroEstado!==''){ $where[]='a.estado=?'; $types.='s'; $params[]=$filtroEstado; }
if($q!==''){ $where[]='(i.codigo LIKE ? OR i.nombre LIKE ? OR i.descripcion LIKE ?)'; $like='%'.$q.'%'; $types.='sss'; $params[]=$like; $params[]=$like; $params[]=$like; }
if(existeColumna($dbAcreditacion,'acreditacion_observacion_instrumentos','eliminado')) $where[]='COALESCE(i.eliminado,0)=0';
$whereSql='WHERE '.implode(' AND ',$where);
$asignaciones=[];
if(existeTabla($dbAcreditacion,'acreditacion_observacion_asignaciones') && existeTabla($dbAcreditacion,'acreditacion_observacion_instrumentos')){
    $appCumpleSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'cumple', 'NULL', 'cumple');
    $appPorcentajeSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'porcentaje_cumplimiento', 'NULL', 'porcentaje_cumplimiento');
    $appFechaCierreSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'fecha_cierre', 'NULL', 'fecha_cierre');
    $appEstadoSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'estado', "'pendiente'", 'estado_aplicacion');
    $appMaterialVistoSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'material_estudio_visto', '0', 'material_estudio_visto');
    $appMaterialVistoAtSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'material_estudio_visto_at', 'NULL', 'material_estudio_visto_at');
    $appMaterialUltimaSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'material_estudio_ultima_diapositiva', '0', 'material_estudio_ultima_diapositiva');
    $appMaterialTotalSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'material_estudio_total_diapositivas', '0', 'material_estudio_total_diapositivas');
    $appMaterialPorcentajeSql = selectColumnaSql($dbAcreditacion, 'acreditacion_observacion_aplicaciones', 'app', 'material_estudio_porcentaje', '0', 'material_estudio_porcentaje');
    $sql="SELECT a.*, i.codigo, i.nombre, i.descripcion, i.tipo_instrumento, i.modalidad_pauta, i.tiempo_estimado_minutos, i.puntaje_aprobacion, i.umbral_porcentaje,
                 i.requiere_rut_paciente, i.requiere_firma, i.bloqueada_por_version,
                 COALESCE(it.total_items,0) total_items,
                 COALESCE(mat.total_materiales,0) total_materiales,
                 COALESCE(resp.total_respuestas_guardadas,0) total_respuestas_guardadas,
                 app.id aplicacion_id, {$appEstadoSql}, {$appPorcentajeSql}, {$appCumpleSql}, {$appFechaCierreSql},
                 {$appMaterialVistoSql}, {$appMaterialVistoAtSql}, {$appMaterialUltimaSql}, {$appMaterialTotalSql}, {$appMaterialPorcentajeSql}
          FROM acreditacion_observacion_asignaciones a
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id=a.instrumento_id
          LEFT JOIN (SELECT instrumento_id, COUNT(*) total_items FROM acreditacion_observacion_items WHERE activo=1 GROUP BY instrumento_id) it ON it.instrumento_id=i.id
          LEFT JOIN (SELECT instrumento_id, COUNT(*) total_materiales FROM acreditacion_lms_materiales WHERE activo=1 GROUP BY instrumento_id) mat ON mat.instrumento_id=i.id
          LEFT JOIN (
             SELECT ap1.* FROM acreditacion_observacion_aplicaciones ap1
             INNER JOIN (SELECT asignacion_id, MAX(id) max_id FROM acreditacion_observacion_aplicaciones WHERE asignacion_id IS NOT NULL GROUP BY asignacion_id) ult ON ult.max_id=ap1.id
          ) app ON app.asignacion_id=a.id
          LEFT JOIN (
             SELECT aplicacion_id, COUNT(DISTINCT item_id) total_respuestas_guardadas
             FROM acreditacion_lms_respuestas_detalle
             WHERE (opcion_id IS NOT NULL AND opcion_id > 0) OR (respuesta_texto IS NOT NULL AND TRIM(respuesta_texto) <> '')
             GROUP BY aplicacion_id
          ) resp ON resp.aplicacion_id=app.id
          {$whereSql}
          ORDER BY FIELD(a.estado,'vencida','pendiente','en_proceso','finalizada','anulada'), a.fecha_limite IS NULL, a.fecha_limite ASC, a.id DESC";
    if($stmt=$dbAcreditacion->prepare($sql)){
        bindParams($stmt,$types,$params); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()) $asignaciones[]=$r; $stmt->close();
    } else {
        $mensaje_error = $mensaje_error ?: 'Error al cargar mis pautas: '.$dbAcreditacion->error;
    }
}
$kpi=['pendiente'=>0,'en_proceso'=>0,'finalizada'=>0,'vencida'=>0];
foreach($asignaciones as $a){ $e=validarEstadoAsignacion((string)($a['estado']??'')); if(isset($kpi[$e])) $kpi[$e]++; }

function respuestaAnteriorTexto(array $respuestasActuales, int $itemId): string {
    if(empty($respuestasActuales[$itemId])) return '';
    foreach($respuestasActuales[$itemId] as $r){ if((string)($r['respuesta_texto'] ?? '') !== '') return (string)$r['respuesta_texto']; }
    return '';
}
function opcionSeleccionada(array $respuestasActuales, int $itemId, int $opId): bool {
    if(empty($respuestasActuales[$itemId])) return false;
    foreach($respuestasActuales[$itemId] as $r){ if((int)($r['opcion_id'] ?? 0)===$opId) return true; }
    return false;
}
function textoRespuestaPauta(array $item, array $respuestasActuales): string {
    $itemId=(int)($item['id'] ?? 0);
    if($itemId<=0 || empty($respuestasActuales[$itemId])) return '-';
    $map=['cumple'=>'Cumple','no_cumple'=>'No cumple','no_aplica'=>'No aplica','si'=>'Sí','no'=>'No'];
    $opciones=[];
    foreach(($item['opciones'] ?? []) as $op){ $opciones[(int)($op['id'] ?? 0)]=(string)($op['texto_opcion'] ?? ''); }
    $partes=[];
    foreach($respuestasActuales[$itemId] as $r){
        $opId=(int)($r['opcion_id'] ?? 0);
        if($opId>0 && isset($opciones[$opId])){ $partes[]=$opciones[$opId]; continue; }
        $txt=trim((string)($r['respuesta_texto'] ?? ''));
        if($txt!=='') $partes[]=$map[$txt] ?? $txt;
    }
    $partes=array_values(array_unique(array_filter($partes, fn($v)=>trim((string)$v)!=='')));
    return empty($partes) ? '-' : implode(', ', $partes);
}
function itemTieneRespuesta(array $item, array $respuestasActuales): bool {
    $itemId=(int)($item['id'] ?? 0);
    if($itemId<=0 || empty($respuestasActuales[$itemId])) return false;
    foreach($respuestasActuales[$itemId] as $r){
        if((int)($r['opcion_id'] ?? 0) > 0) return true;
        if(trim((string)($r['respuesta_texto'] ?? '')) !== '') return true;
    }
    return false;
}
function textoRespuestaCorta(array $item, array $respuestasActuales, int $max=80): string {
    $txt=textoRespuestaPauta($item,$respuestasActuales);
    if($txt==='-' || trim($txt)==='') return 'Sin respuesta';
    if(function_exists('mb_strlen') && mb_strlen($txt,'UTF-8')>$max) return mb_substr($txt,0,$max,'UTF-8').'…';
    if(strlen($txt)>$max) return substr($txt,0,$max).'…';
    return $txt;
}

function valorFlexible(array $row, array $keys, string $default=''): string {
    foreach($keys as $k){
        if(array_key_exists($k,$row) && trim((string)$row[$k])!=='') return trim((string)$row[$k]);
    }
    return $default;
}
function opcionesCorrectasTexto(array $item): string {
    $tipoLms=(string)($item['tipo_pregunta_lms'] ?? 'ninguna');
    $directa=valorFlexible($item,['respuesta_correcta','respuesta_correcta_texto','correcta','respuesta_esperada'],'');
    if($directa!=='') return $directa;
    if(in_array($tipoLms,['opcion_unica','opcion_multiple','verdadero_falso'],true)){
        $correctas=[];
        foreach(($item['opciones'] ?? []) as $op){
            if((int)($op['es_correcta'] ?? 0)===1){
                $correctas[]=valorFlexible($op,['texto_opcion','opcion','texto','nombre'],'Opción '.(int)($op['id'] ?? 0));
            }
        }
        return empty($correctas) ? 'No configurada en el diseñador' : implode(', ', $correctas);
    }
    $tipoResp=(string)($item['tipo_respuesta'] ?? '');
    if($tipoResp==='si_no') return 'Según criterio configurado';
    if($tipoResp==='cumple_no_cumple') return 'Cumple, según el criterio evaluado';
    return 'No aplica / no configurada';
}
function estadoRespuestaItem(array $item, array $respuestasActuales): ?bool {
    $itemId=(int)($item['id'] ?? 0);
    if($itemId<=0 || empty($respuestasActuales[$itemId])) return null;
    $tipoLms=(string)($item['tipo_pregunta_lms'] ?? 'ninguna');
    if(in_array($tipoLms,['opcion_unica','opcion_multiple','verdadero_falso'],true)){
        foreach($respuestasActuales[$itemId] as $r){
            if(isset($r['es_correcta']) && $r['es_correcta'] !== null) return (int)$r['es_correcta']===1;
        }
        return false;
    }
    return null;
}
function puntajeRespuestaItem(array $item, array $respuestasActuales): float {
    $itemId=(int)($item['id'] ?? 0); $punt=0.0;
    if($itemId>0 && !empty($respuestasActuales[$itemId])){
        foreach($respuestasActuales[$itemId] as $rr){ $punt += (float)($rr['puntaje_obtenido'] ?? 0); }
    }
    return $punt;
}
function feedbackRespuestaItem(array $item, ?bool $correcta): string {
    $keysGenerales=['retroalimentacion','realimentacion','feedback','explicacion','justificacion','comentario_respuesta','comentario','ayuda'];
    if($correcta===true){
        $txt=valorFlexible($item,['retroalimentacion_correcta','realimentacion_correcta','feedback_correcto','explicacion_correcta'],'');
        if($txt!=='') return $txt;
    }
    if($correcta===false){
        $txt=valorFlexible($item,['retroalimentacion_incorrecta','realimentacion_incorrecta','feedback_incorrecto','explicacion_incorrecta'],'');
        if($txt!=='') return $txt;
    }
    $txt=valorFlexible($item,$keysGenerales,'');
    if($txt!=='') return $txt;
    if($correcta===true) return 'Respuesta correcta. Puedes continuar aplicando este contenido en tu práctica diaria.';
    if($correcta===false) return 'Respuesta incorrecta. Revisa nuevamente el material de estudio y compara tu respuesta con la alternativa correcta.';
    return 'No hay realimentación configurada para esta pregunta en el diseñador.';
}
function renderRevisionRespuestasEvaluacion(array $itemsActuales, array $respuestasActuales, bool $paraPdf=false): string {
    if(empty($itemsActuales)) return '';
    ob_start();
    ?>
    <div class="review-box <?= $paraPdf ? 'review-print' : '' ?>">
        <div class="review-head">
            <div>
                <div class="section-label">Revisión posterior a la evaluación</div>
                <h5 class="fw-bold mb-1"><i class="bi bi-patch-question me-1 text-primary"></i>Respuestas correctas y realimentación</h5>
                <div class="small text-muted">Aquí puedes comparar tu respuesta con la alternativa correcta y leer la realimentación configurada.</div>
            </div>
        </div>
        <div class="review-list">
        <?php foreach($itemsActuales as $i=>$it):
            $itemId=(int)($it['id'] ?? 0);
            $correcta=estadoRespuestaItem($it,$respuestasActuales);
            $respondida=itemTieneRespuesta($it,$respuestasActuales);
            $estadoClase=$correcta===true?'ok':($correcta===false?'bad':'neutral');
            $estadoTxt=$correcta===true?'Correcta':($correcta===false?'Incorrecta':($respondida?'Respondida':'Sin respuesta'));
            $punt=puntajeRespuestaItem($it,$respuestasActuales);
            $puntMax=max(0, decimalValor($it['puntaje'] ?? 1, 1));
        ?>
            <div class="review-item <?= h($estadoClase) ?>">
                <div class="review-qline">
                    <span class="review-num"><?= $i+1 ?></span>
                    <div class="review-question"><?= nl2br(h($it['criterio'] ?? '')) ?></div>
                    <span class="review-status <?= h($estadoClase) ?>"><?= h($estadoTxt) ?></span>
                </div>
                <div class="review-grid">
                    <div class="review-mini"><small>Tu respuesta</small><strong><?= h(textoRespuestaPauta($it,$respuestasActuales)) ?></strong></div>
                    <div class="review-mini"><small>Respuesta correcta</small><strong><?= h(opcionesCorrectasTexto($it)) ?></strong></div>
                    <div class="review-mini"><small>Puntaje</small><strong><?= h(number_format($punt,1,',','.')) ?> / <?= h(number_format($puntMax,1,',','.')) ?></strong></div>
                </div>
                <div class="review-feedback"><strong>Realimentación:</strong> <?= nl2br(h(feedbackRespuestaItem($it,$correcta))) ?></div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
function resultadoPautaTexto(?array $aplicacionActual, ?array $asignacionActual): string {
    if(!$aplicacionActual || (($aplicacionActual['estado'] ?? '') !== 'finalizada')) return 'EN PROCESO';
    return ((int)($aplicacionActual['cumple'] ?? 0) === 1) ? 'LOGRADO' : 'NO LOGRADO';
}
function resultadoPautaClase(?array $aplicacionActual): string {
    if(!$aplicacionActual || (($aplicacionActual['estado'] ?? '') !== 'finalizada')) return 'res-warn';
    return ((int)($aplicacionActual['cumple'] ?? 0) === 1) ? 'res-ok' : 'res-bad';
}
function notaDesdePorcentaje(float $porcentaje): float {
    $porcentaje=max(0,min(100,$porcentaje));
    return round(1.0 + (($porcentaje/100) * 6.0), 1);
}
function umbralCertificadoInduccion(array $asignacion): float {
    $p=decimalValor($asignacion['puntaje_aprobacion'] ?? '', -1);
    if($p >= 0) return $p;
    return decimalValor($asignacion['umbral_porcentaje'] ?? 70, 70);
}
function induccionAprobada(?array $aplicacion, array $asignacion): bool {
    if(!$aplicacion || (($aplicacion['estado'] ?? '') !== 'finalizada')) return false;
    if(isset($aplicacion['cumple']) && $aplicacion['cumple'] !== null) return (int)$aplicacion['cumple'] === 1;
    return (float)($aplicacion['porcentaje_cumplimiento'] ?? 0) >= umbralCertificadoInduccion($asignacion);
}
function logoApsSrc(bool $paraPdf=false): string {
     
     
    $candidatos = [
        __DIR__ . '/img/LogoCorp.png'      => 'img/LogoCorp.png',
        __DIR__ . '/img/logoAPS.png'       => 'img/logoAPS.png',
        __DIR__ . '/img/LogoAPS.png'       => 'img/LogoAPS.png',
        __DIR__ . '/img/logoCorp.png'      => 'img/logoCorp.png',
        __DIR__ . '/img/logo.png'          => 'img/logo.png',
        __DIR__ . '/assets/img/logo.png'   => 'assets/img/logo.png',
        __DIR__ . '/assets/img/LogoCorp.png' => 'assets/img/LogoCorp.png',
    ];
    foreach($candidatos as $local=>$web){
        if(file_exists($local) && is_file($local)){
            if($paraPdf){
                $mime = 'image/png';
                if(function_exists('mime_content_type')){
                    $detectado = @mime_content_type($local);
                    if(is_string($detectado) && $detectado !== '') $mime = $detectado;
                }
                $contenido = @file_get_contents($local);
                if($contenido !== false){
                    return 'data:'.$mime.';base64,'.base64_encode($contenido);
                }
            }
            return $web;
        }
    }
    return '';
}
function renderCertificadoInduccion(array $asignacionActual, ?array $aplicacionActual, string $usuarioNombre, bool $paraPdf=false): string {
    $porcentaje=(float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0);
    $nota=notaDesdePorcentaje($porcentaje);
    $umbral=umbralCertificadoInduccion($asignacionActual);
    $aprobado=induccionAprobada($aplicacionActual,$asignacionActual);
    $estado=$aprobado?'APROBADO':'NO APROBADO';
    $fechaCierre=fechaHoraChile($aplicacionActual['fecha_cierre'] ?? null);
    $logoCertificado=logoApsSrc($paraPdf);
    $colorEstado=$aprobado ? '#15803d' : '#b91c1c';
    $fondoEstado=$aprobado ? '#f0fdf4' : '#fff1f2';
    $bordeEstado=$aprobado ? '#86efac' : '#fecaca';
    ob_start();
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Certificado - <?= h($asignacionActual['codigo'] ?? 'EVALUACION') ?></title>
<style>
@page{size:A4 landscape;margin:8mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,Arial,Helvetica,sans-serif;margin:0;background:#eef2f7;color:#0f172a}.pdf-mode{background:#fff}.acciones{max-width:1120px;margin:12px auto;text-align:right}.btn{display:inline-block;background:#0b5ed7;color:#fff;text-decoration:none;border-radius:10px;padding:9px 13px;margin-left:6px;font-weight:bold;font-size:13px}.btn2{background:#475569}.cert{max-width:1120px;margin:12px auto;background:#fff;border:1px solid #dbe4ef;border-radius:20px;overflow:hidden;box-shadow:0 18px 45px rgba(15,23,42,.12);page-break-inside:avoid}.pdf-mode .cert{width:100%;max-width:none;margin:0;box-shadow:none;border-radius:16px}.cert-head{background:#003e7a;color:#fff;border-bottom:6px solid #ffcc00;padding:16px 22px}.head-table{width:100%;border-collapse:collapse}.head-logo{width:88px;vertical-align:middle}.head-logo img{width:68px;background:#fff;border-radius:12px;padding:7px}.logo-fallback{width:68px;height:44px;background:#fff;border-radius:12px;color:#003e7a;font-weight:950;font-size:18px;display:block;text-align:center;line-height:44px}.head-text{vertical-align:middle}.kicker{font-size:10px;text-transform:uppercase;letter-spacing:.12em;color:#dbeafe;font-weight:900}.cert-title{font-size:24px;font-weight:900;margin:2px 0}.cert-sub{color:#dbeafe;font-size:12px}.cert-body{padding:18px 22px}.main-table{width:100%;border-collapse:separate;border-spacing:0 0}.main-left{width:62%;vertical-align:top;padding-right:12px}.main-right{width:38%;vertical-align:top}.person{border:1px solid #bfdbfe;border-left:6px solid #0b5ed7;background:#eff6ff;border-radius:16px;padding:14px 16px;margin-bottom:12px}.person-label{color:#1d4ed8;font-weight:900;text-transform:uppercase;font-size:10px;letter-spacing:.08em}.person-name{font-size:20px;font-weight:900;margin:4px 0 6px}.desc{font-size:12.5px;line-height:1.45;color:#334155}.seal{border:2px solid <?= $bordeEstado ?>;background:<?= $fondoEstado ?>;color:<?= $colorEstado ?>;border-radius:16px;padding:14px 16px;min-height:148px}.seal-label{font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em}.seal-state{font-size:26px;font-weight:950;margin:6px 0 10px}.seal-note{font-size:42px;font-weight:950;line-height:1;text-align:right}.seal-note-label{text-align:right;font-weight:900;font-size:12px}.info-table{width:100%;border-collapse:separate;border-spacing:8px;margin:4px -8px 0}.info-table td{width:25%;border:1px solid #dbe4ef;background:#f8fafc;border-radius:12px;padding:9px 10px;vertical-align:top}.info-table small{display:block;color:#64748b;text-transform:uppercase;font-size:8.5px;font-weight:900;letter-spacing:.07em}.info-table strong{font-size:12.5px;display:block;margin-top:2px}.note-box{border:1px solid #e2e8f0;background:#fff;border-radius:14px;padding:11px 13px;margin-top:10px}.sign-table{width:100%;border-collapse:separate;border-spacing:18px 0;margin-top:18px}.sign-table td{width:50%;border-top:1px solid #0f172a;text-align:center;padding-top:6px;font-size:10.5px;color:#334155}.foot{background:#0f172a;color:#dbeafe;text-align:center;font-size:10.5px;padding:10px 18px}@media print{body{background:#fff}.acciones{display:none}.cert{box-shadow:none;margin:0;max-width:none;border-radius:16px}}
</style>
</head>
<body class="<?= $paraPdf ? 'pdf-mode' : '' ?>">
<?php if(!$paraPdf): ?><div class="acciones"><a href="#" onclick="window.print();return false" class="btn">Imprimir / Guardar PDF</a><a href="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>" class="btn btn2">Volver</a></div><?php endif; ?>
<div class="cert">
    <div class="cert-head">
        <table class="head-table"><tr><td class="head-logo"><?php if($logoCertificado !== ''): ?><img src="<?= h($logoCertificado) ?>" alt="APS"><?php else: ?><div class="logo-fallback">APS</div><?php endif; ?></td><td class="head-text"><div class="kicker">Certificado institucional</div><div class="cert-title">Certificado de Evaluación</div><div class="cert-sub"><?= h(textoModalidadCertificado($asignacionActual)) ?> - Corporación Municipal de Punta Arenas</div></td></tr></table>
    </div>
    <div class="cert-body">
        <table class="main-table"><tr><td class="main-left">
            <div class="person"><div class="person-label">Se certifica que</div><div class="person-name"><?= h($usuarioNombre) ?></div><div class="desc">ha completado el material de estudio y la prueba asociada a <strong><?= h($asignacionActual['nombre'] ?? '') ?></strong>, registrada en el sistema de acreditación APS.</div></div>
            <div class="note-box desc">Este certificado se emite automáticamente desde la plataforma institucional de acreditación, considerando el porcentaje obtenido en la prueba asociada al material de estudio.</div>
        </td><td class="main-right">
            <div class="seal"><div class="seal-label">Resultado de aprobación</div><div class="seal-state"><?= h($estado) ?></div><div class="seal-note"><?= h(number_format($porcentaje,1,',','.')) ?>%</div><div class="seal-note-label">Porcentaje obtenido</div></div>
        </td></tr></table>
        <table class="info-table">
            <tr>
                <td><small>Porcentaje obtenido</small><strong><?= h(number_format($porcentaje,1,',','.')) ?>%</strong></td>
                <td><small>Mínimo aprobación</small><strong><?= h(number_format($umbral,1,',','.')) ?>%</strong></td>
                <td><small>Fecha cierre</small><strong><?= h($fechaCierre) ?></strong></td>
                <td><small>Código</small><strong><?= h($asignacionActual['codigo'] ?? '-') ?></strong></td>
            </tr>
            <tr>
                <td><small>Modalidad</small><strong><?= h(textoModalidadCertificado($asignacionActual)) ?></strong></td>
                <td><small>Resultado</small><strong><?= h($estado) ?></strong></td>
                <td><small>Asignación ID</small><strong><?= h($asignacionActual['id'] ?? '-') ?></strong></td>
                <td><small>Aplicación ID</small><strong><?= h($aplicacionActual['id'] ?? '-') ?></strong></td>
            </tr>
        </table>
        <table class="sign-table"><tr><td><strong>Calidad y Acreditación APS</strong><br>CORMUPA Salud</td><td><strong>Registro automático del sistema</strong><br><?= h(date('d-m-Y H:i')) ?></td></tr></table>
    </div>
    <div class="foot">CORMUPA - APS Salud - Calidad y Acreditación - Punta Arenas</div>
</div>
<?php if(!empty($_GET['auto_print'])): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.focus();window.print();},450);});</script><?php endif; ?>
</body>
</html>
    <?php
    return ob_get_clean();
}

function renderPautaImprimible(array $asignacionActual, ?array $aplicacionActual, array $itemsActuales, array $respuestasActuales, string $usuarioNombre, bool $paraPdf=false): string {
    $resultado=resultadoPautaTexto($aplicacionActual,$asignacionActual);
    $resClass=resultadoPautaClase($aplicacionActual);
    $porcentaje=$aplicacionActual ? number_format((float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0),1,',','.') : '0,0';
    $umbral=number_format((float)($asignacionActual['umbral_porcentaje'] ?? $asignacionActual['puntaje_aprobacion'] ?? 75),1,',','.');
    $requiereFirmaCierre = pautaRequiereFirmaCierre($asignacionActual, $itemsActuales);
    ob_start();
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?= h(($asignacionActual['codigo'] ?? 'PAUTA').' - '.$resultado) ?></title>
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;background:#eef2f7;color:#111827}.page{max-width:980px;margin:18px auto;background:#fff;border:1px solid #dbe4ef;border-radius:18px;overflow:hidden}.head{display:flex;gap:18px;align-items:center;background:#003e7a;color:#fff;padding:22px 28px;border-bottom:5px solid #ffcc00}.head img{width:82px;background:#fff;border-radius:14px;padding:8px}.head h1{font-size:22px;margin:0}.head p{margin:4px 0 0;color:#dbeafe;font-size:13px}.body{padding:24px 28px}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:16px 0}.box{border:1px solid #dbe4ef;border-radius:12px;padding:10px;background:#f8fafc}.box small{display:block;color:#64748b;font-weight:bold;text-transform:uppercase;font-size:10px;letter-spacing:.06em}.box strong{font-size:14px}.result{border-radius:14px;padding:16px 18px;margin:18px 0;border:2px solid #dbe4ef}.res-ok{background:#f0fdf4;border-color:#22c55e;color:#14532d}.res-bad{background:#fff1f2;border-color:#ef4444;color:#7f1d1d}.res-warn{background:#fffbeb;border-color:#f59e0b;color:#78350f}.result .big{font-size:26px;font-weight:900}.table{width:100%;border-collapse:collapse;margin-top:12px}.table th{background:#f1f5f9;color:#334155;font-size:11px;text-transform:uppercase;text-align:left}.table th,.table td{border:1px solid #dbe4ef;padding:9px;vertical-align:top;font-size:12px}.review-box{border:1px solid #bfdbfe;background:#eff6ff;border-radius:14px;padding:12px;margin-top:16px}.review-box h5{margin:0 0 4px}.review-list{display:block}.review-item{background:#fff;border:1px solid #dbe4ef;border-left:5px solid #94a3b8;border-radius:12px;padding:10px;margin-top:10px;page-break-inside:avoid}.review-item.ok{border-left-color:#16a34a}.review-item.bad{border-left-color:#dc2626}.review-qline{font-weight:bold;margin-bottom:8px}.review-num{display:inline-block;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:8px;padding:3px 7px;margin-right:6px}.review-status{float:right;border-radius:999px;padding:3px 8px;font-size:10px;font-weight:bold}.review-status.ok{background:#dcfce7;color:#166534}.review-status.bad{background:#fee2e2;color:#991b1b}.review-status.neutral{background:#f1f5f9;color:#334155}.review-grid{width:100%;display:table;border-spacing:8px 0;margin:6px -8px}.review-mini{display:table-cell;width:33%;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;vertical-align:top}.review-mini small{display:block;color:#64748b;font-size:9px;text-transform:uppercase;font-weight:bold}.review-mini strong{font-size:11px}.review-feedback{font-size:11.5px;color:#334155;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:10px;padding:8px;margin-top:8px}.obs{border:1px solid #dbe4ef;background:#f8fafc;border-radius:12px;padding:12px;margin-top:14px;min-height:45px}.firma{margin-top:22px;display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:end}.firma-box{border:1px solid #dbe4ef;border-radius:12px;padding:12px;min-height:120px;text-align:center;background:#fff}.firma-box img{max-width:100%;max-height:95px}.linea{border-top:1px solid #111827;margin-top:18px;padding-top:6px;font-size:12px}.acciones{max-width:980px;margin:16px auto;text-align:right}.btn{display:inline-block;background:#0b5ed7;color:#fff;text-decoration:none;border-radius:10px;padding:10px 14px;margin-left:6px;font-weight:bold}.btn2{background:#475569}@media print{body{background:#fff}.page{margin:0;border:0;border-radius:0}.acciones{display:none}.body{padding:18px}.head{border-radius:0}.grid{grid-template-columns:repeat(4,1fr)}@page{size:A4;margin:12mm}}

 
.answer-shell{align-items:start;position:relative;}
@media(min-width:1101px){
  .sticky-side{align-self:start;will-change:top,left;}
  .sticky-side.side-fixed,
  .sticky-side.side-bottom{box-shadow:0 18px 42px rgba(15,23,42,.10);border-radius:var(--radius);background:transparent;}
  .sticky-side.side-fixed{position:fixed!important;z-index:900;overflow-y:auto;overflow-x:hidden;scrollbar-width:thin;}
  .sticky-side.side-bottom{position:absolute!important;z-index:80;overflow-y:auto;overflow-x:hidden;scrollbar-width:thin;}
}
@media(max-width:1100px){.sticky-side.side-fixed,.sticky-side.side-bottom{position:relative!important;left:auto!important;top:auto!important;width:auto!important;max-height:none!important;overflow:visible!important;}}

</style>
</head>
<body>
<?php if(!$paraPdf): ?><div class="acciones"><a href="#" onclick="window.print();return false" class="btn">Imprimir / Guardar PDF</a><a href="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>" class="btn btn2">Volver</a></div><?php endif; ?>
<div class="page">
    <div class="head"><img src="<?= h(logoApsSrc($paraPdf)) ?>" alt="APS"><div><h1>Pauta de Acreditación APS</h1><p>Corporación Municipal de Punta Arenas - Área Salud</p><p><?= h($asignacionActual['codigo'] ?? '') ?> · <?= h($asignacionActual['nombre'] ?? '') ?></p></div></div>
    <div class="body">
        <div class="result <?= h($resClass) ?>"><div class="big"><?= h($resultado) ?></div><div>Resultado: <strong><?= h($porcentaje) ?>%</strong> · Umbral requerido: <strong><?= h($umbral) ?>%</strong></div></div>
        <div class="grid">
            <div class="box"><small>Código</small><strong><?= h($asignacionActual['codigo'] ?? '-') ?></strong></div>
            <div class="box"><small>Modalidad</small><strong><?= h(textoModalidad((string)($asignacionActual['modalidad_pauta'] ?? ''))) ?></strong></div>
            <div class="box"><small>Fecha inicio</small><strong><?= h(fechaChile($asignacionActual['fecha_inicio'] ?? null)) ?></strong></div>
            <div class="box"><small>Fecha cierre</small><strong><?= h(fechaHoraChile($aplicacionActual['fecha_cierre'] ?? null)) ?></strong></div>
            <div class="box"><small>Unidad / sector</small><strong><?= h($asignacionActual['unidad_evaluada'] ?? '-') ?></strong></div>
            <div class="box"><small>Respondida por</small><strong><?= h($usuarioNombre) ?></strong></div>
            <div class="box"><small>Paciente / funcionario</small><strong><?= h(($aplicacionActual['nombre_paciente'] ?? '') ?: ($aplicacionActual['funcionario_observado'] ?? '-')) ?></strong></div>
            <div class="box"><small>Estado</small><strong><?= h($aplicacionActual['estado'] ?? $asignacionActual['estado'] ?? '-') ?></strong></div>
        </div>
        <h3 style="margin:20px 0 8px">Detalle de respuestas</h3>
        <table class="table"><thead><tr><th style="width:45px">N°</th><th>Criterio / pregunta</th><th style="width:210px">Respuesta</th><th style="width:90px">Puntaje</th></tr></thead><tbody>
        <?php foreach($itemsActuales as $i=>$it): $itemId=(int)($it['id'] ?? 0); $punt=0; if(!empty($respuestasActuales[$itemId])){ foreach($respuestasActuales[$itemId] as $rr){ $punt += (float)($rr['puntaje_obtenido'] ?? 0); } } ?>
            <tr><td><?= $i+1 ?></td><td><?= nl2br(h($it['criterio'] ?? '')) ?><?php if(!empty($it['ayuda'])): ?><br><small style="color:#64748b"><?= nl2br(h($it['ayuda'])) ?></small><?php endif; ?></td><td><strong><?= h(textoRespuestaPauta($it,$respuestasActuales)) ?></strong></td><td><?= h(number_format($punt,1,',','.')) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php if(esPautaConMaterialYPrueba($asignacionActual)): ?>
            <?= renderRevisionRespuestasEvaluacion($itemsActuales,$respuestasActuales,true) ?>
        <?php endif; ?>
        <h3 style="margin:20px 0 8px">Observación general</h3>
        <div class="obs"><?= nl2br(h($aplicacionActual['observacion_general'] ?? 'Sin observaciones.')) ?></div>
        <?php if($requiereFirmaCierre || !empty($aplicacionActual['firma_base64'])): ?>
        <div class="firma">
            <div class="firma-box">
                <?php if(!empty($aplicacionActual['firma_base64'])): ?><img src="<?= h($aplicacionActual['firma_base64']) ?>" alt="Firma digital"><?php else: ?><div style="padding-top:38px;color:#64748b">Sin firma registrada</div><?php endif; ?>
                <div class="linea"><strong><?= h($aplicacionActual['firma_nombre'] ?? $usuarioNombre) ?></strong><br>Firma responsable</div>
            </div>
            <div class="firma-box" style="text-align:left">
                <strong>Registro de cierre</strong><br><br>
                Fecha firma: <?= h(fechaHoraChile($aplicacionActual['firma_fecha'] ?? $aplicacionActual['fecha_cierre'] ?? null)) ?><br>
                IP registro: <?= h($aplicacionActual['firma_ip'] ?? '-') ?><br>
                Aplicación ID: <?= h($aplicacionActual['id'] ?? '-') ?><br>
                Asignación ID: <?= h($asignacionActual['id'] ?? '-') ?>
            </div>
        </div>
        <?php else: ?>
        <div class="obs" style="margin-top:20px"><strong>Firma digital:</strong> No exigida por el diseño del formulario/pauta.</div>
        <?php endif; ?>
    </div>
</div>
<?php if(!empty($_GET['auto_print'])): ?>
<script>
window.addEventListener('load', function(){
    setTimeout(function(){
        window.focus();
        window.print();
    }, 450);
});
</script>
<?php endif; ?>
</body>
</html>
    <?php
    return ob_get_clean();
}
$soloLectura = $asignacionActual && (($asignacionActual['estado'] ?? '') === 'finalizada' || ($aplicacionActual['estado'] ?? '') === 'finalizada');
$requiereFirmaCierre = $asignacionActual ? pautaRequiereFirmaCierre($asignacionActual, $itemsActuales) : false;
$esPautaMaterialPrueba = $asignacionActual ? esPautaConMaterialYPrueba($asignacionActual) : false;
$materialProgresoActual = progresoMaterialDesdeAplicacion($aplicacionActual, count($materialesActuales));
$materialEstudioMarcado = !$esPautaMaterialPrueba || $soloLectura || empty($materialesActuales) || $materialProgresoActual['completo'];
if($asignacionActual && !empty($_GET['imprimir'])){
    if(esPautaConMaterialYPrueba($asignacionActual) && !empty($_GET['certificado'])) echo renderCertificadoInduccion($asignacionActual,$aplicacionActual,$usuarioNombre,false);
    else echo renderPautaImprimible($asignacionActual,$aplicacionActual,$itemsActuales,$respuestasActuales,$usuarioNombre,false);
    exit();
}
if($asignacionActual && !empty($_GET['pdf'])){
    $htmlPdf=(esPautaConMaterialYPrueba($asignacionActual) && !empty($_GET['certificado']))
        ? renderCertificadoInduccion($asignacionActual,$aplicacionActual,$usuarioNombre,true)
        : renderPautaImprimible($asignacionActual,$aplicacionActual,$itemsActuales,$respuestasActuales,$usuarioNombre,true);
    $autoload=__DIR__ . '/vendor/autoload.php';
    if(file_exists($autoload)) require_once $autoload;
    if(class_exists('Dompdf\Dompdf')){
        $dompdf=new Dompdf\Dompdf(['isRemoteEnabled'=>true,'isHtml5ParserEnabled'=>true]);
        if(method_exists($dompdf,'set_option')){ $dompdf->set_option('defaultMediaType','print'); }
        $dompdf->loadHtml($htmlPdf,'UTF-8');
        $orientacionPdf=(esPautaConMaterialYPrueba($asignacionActual) && !empty($_GET['certificado'])) ? 'landscape' : 'portrait';
        $dompdf->setPaper('A4',$orientacionPdf);
        $dompdf->render();
        $nombre=(esPautaConMaterialYPrueba($asignacionActual) && !empty($_GET['certificado']))
            ? 'Certificado_Evaluacion_'.$asignacionActual['codigo'].'.pdf'
            : 'Pauta_'.$asignacionActual['codigo'].'_'.resultadoPautaTexto($aplicacionActual,$asignacionActual).'.pdf';
        $dompdf->stream(preg_replace('/[^A-Za-z0-9_\-.]+/','_',$nombre), ['Attachment'=>true]);
        exit();
    }
     
     
    if(strpos($htmlPdf, 'auto_print') === false){
        $htmlPdf = str_replace('</body>', '<script>window.addEventListener("load",function(){setTimeout(function(){window.focus();window.print();},450);});</script></body>', $htmlPdf);
    }
    echo $htmlPdf;
    exit();
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acreditación APS - Mis Pautas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
<style>
:root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--yellow:#ffc107;--green:#16a34a;--shadow:0 14px 34px rgba(15,23,42,.08);--radius:20px}
body{background:var(--bg);color:var(--navy)}.page-shell{padding:1rem 1.1rem 2rem}.card-pro{background:#fff;border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}.hero{border-top:5px solid var(--yellow);overflow:hidden}.hero-band{background:linear-gradient(135deg,#003e7a,#0b5ed7);color:#fff;border-radius:18px;padding:1.15rem}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.08rem;color:#64748b;font-weight:900}.hero .section-label{color:#dbeafe}.btn-round{border-radius:13px}.kpi-val{font-size:1.65rem;font-weight:950;line-height:1}.pauta-card{border:1px solid #dbe4ef;border-radius:18px;background:#fff;box-shadow:0 8px 18px rgba(15,23,42,.045);padding:1rem;transition:.15s}.pauta-card:hover{transform:translateY(-1px);box-shadow:0 12px 24px rgba(15,23,42,.08)}.pauta-code{display:inline-flex;align-items:center;gap:.35rem;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:999px;padding:.25rem .6rem;font-size:.74rem;font-weight:900}.meta-pill{display:inline-flex;align-items:center;gap:.28rem;padding:.3rem .6rem;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0;color:#334155;font-size:.74rem;font-weight:800;white-space:nowrap}.answer-shell{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:1rem}.question-card{border:1px solid #dbe4ef;background:#fff;border-radius:18px;padding:1rem}.question-number{width:32px;height:32px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:#eff6ff;color:#1d4ed8;font-weight:950}.material-card{border:1px solid #fde68a;background:linear-gradient(135deg,#fffbeb,#fff);border-radius:18px;padding:.85rem}.sticky-side{position:sticky;top:92px;align-self:flex-start;max-height:calc(100vh - 112px);overflow-y:auto;overflow-x:hidden;padding-right:.25rem;scrollbar-width:thin;z-index:20}.sticky-side::-webkit-scrollbar{width:7px}.sticky-side::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:999px}.form-label{font-size:.75rem;font-weight:900;color:#26364f}.readonly-cover{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:.9rem}.result-box{border:1px solid #bbf7d0;background:#f0fdf4;border-radius:18px;padding:1rem}.danger-box{border:1px solid #fecaca;background:#fff1f2;color:#991b1b;border-radius:16px;padding:.9rem}.video-preview{width:100%;max-height:260px;border-radius:14px;background:#0f172a}.img-preview{max-width:100%;border-radius:14px;border:1px solid #e2e8f0}.option-line{border:1px solid #e2e8f0;border-radius:14px;padding:.6rem .75rem;background:#fff;margin:.4rem 0}.option-line:hover{background:#f8fafc}.signature-pad{border:2px dashed #cbd5e1;border-radius:16px;background:#fff;min-height:180px;touch-action:none;width:100%}.signature-preview{max-width:100%;max-height:110px;border:1px solid #e2e8f0;border-radius:12px;background:#fff}.resultado-badge{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.35rem .7rem;font-weight:900;font-size:.78rem}.resultado-logrado{background:#dcfce7;color:#166534;border:1px solid #86efac}.resultado-no{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}.resultado-proceso{background:#fef3c7;color:#92400e;border:1px solid #fde68a}.dynamic-intro{border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff,#fff);border-radius:22px;overflow:hidden}.dynamic-intro .carousel-inner{background:linear-gradient(135deg,#f8fafc,#eef6ff);border:1px solid #dbeafe;border-radius:18px;padding:.55rem}.dynamic-intro .carousel-item{text-align:center}.intro-slide{min-height:220px;border-radius:18px;padding:1rem;color:#fff;position:relative;overflow:hidden;display:flex;flex-direction:column;justify-content:flex-end}.intro-slide:before{content:'';position:absolute;inset:0;background:radial-gradient(circle at top right,rgba(255,255,255,.28),transparent 32%),linear-gradient(180deg,rgba(0,0,0,.04),rgba(0,0,0,.20))}.intro-slide>*{position:relative;z-index:1}.intro-primary{background:linear-gradient(135deg,#003e7a,#0b5ed7)}.intro-success{background:linear-gradient(135deg,#047857,#16a34a)}.intro-warning{background:linear-gradient(135deg,#b45309,#f59e0b)}.intro-danger{background:linear-gradient(135deg,#991b1b,#dc2626)}.intro-info{background:linear-gradient(135deg,#075985,#0ea5e9)}.intro-purple{background:linear-gradient(135deg,#4c1d95,#7c3aed)}.intro-dark{background:linear-gradient(135deg,#0f172a,#334155)}.intro-img{display:block;width:auto;max-width:100%;height:auto;max-height:235px;object-fit:contain;background:#fff;border-radius:14px;margin:0 auto;box-shadow:0 8px 22px rgba(15,23,42,.10);border:1px solid #e2e8f0}.intro-caption{background:#f8fafc!important;color:#334155!important;border:1px solid #dbe4ef;border-radius:14px;padding:.55rem .75rem;text-align:left;box-shadow:none}.intro-caption.text-white{color:#334155!important}.intro-caption .text-white-50{color:#64748b!important}.form-section{border:1px solid #dbeafe;background:#fff;border-radius:20px;overflow:hidden}.form-section-title{background:linear-gradient(135deg,#003e7a,#0b5ed7);color:#fff;padding:.85rem 1rem;font-weight:950;display:flex;align-items:center;gap:.55rem}.form-field-card{border:1px solid #dbe4ef;background:linear-gradient(180deg,#fff,#f8fbff);border-radius:18px;padding:1rem}.form-field-label{font-weight:900;color:#0f172a}.field-required{color:#dc2626;margin-left:.25rem}.field-help{font-size:.82rem;color:#64748b;margin:.25rem 0 .6rem}.field-type-pill{display:inline-flex;align-items:center;gap:.25rem;font-size:.68rem;font-weight:900;text-transform:uppercase;letter-spacing:.04rem;color:#1d4ed8;background:#eff6ff;border:1px solid #bfdbfe;border-radius:999px;padding:.22rem .5rem}.material-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:.75rem}.support-banner{border:1px solid #facc15;background:linear-gradient(135deg,#fffbeb,#fff);border-radius:20px;padding:1rem}.material-thumb{width:100%;height:160px;object-fit:cover;border-radius:14px;border:1px solid #e2e8f0;background:#f8fafc}.study-carousel-shell{border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff,#fff);border-radius:22px;padding:.85rem}.study-carousel-shell .carousel-inner{background:linear-gradient(135deg,#f8fafc,#eef6ff);border:1px solid #dbeafe;border-radius:18px;padding:.65rem}.study-carousel-shell .carousel-item{text-align:center}.study-slide-card{background:#fff;border:1px solid #dbe4ef;border-radius:18px;padding:1rem;box-shadow:0 10px 24px rgba(15,23,42,.06)}.study-slide-card .study-title{font-size:1.05rem;font-weight:950;color:#0f172a}.study-media-frame{min-height:290px;display:flex;align-items:center;justify-content:center;border-radius:18px;background:linear-gradient(180deg,#fff,#f8fbff);border:1px solid #dbe4ef;padding:1rem;overflow:hidden}.study-preview-img{display:block;max-width:100%;max-height:380px;width:auto;height:auto;object-fit:contain;border-radius:14px;border:1px solid #e2e8f0;background:#fff;box-shadow:0 8px 22px rgba(15,23,42,.08)}.study-preview-video{width:100%;max-height:380px;border-radius:14px;background:#0f172a}.study-preview-doc{width:100%;min-height:230px;border-radius:16px;border:1px dashed #cbd5e1;background:#f8fafc;display:flex;align-items:center;justify-content:center;flex-direction:column;padding:1.2rem;color:#334155}.study-slide-meta{display:flex;flex-wrap:wrap;gap:.5rem;justify-content:space-between;align-items:center;margin-top:.9rem}.study-count-pill{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.35rem .7rem;font-size:.76rem;font-weight:900;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}.study-progress-box{border:1px solid #bfdbfe;background:#fff;border-radius:18px;padding:.85rem;margin-bottom:.85rem;box-shadow:0 8px 18px rgba(15,23,42,.04)}.study-progress-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-bottom:.55rem}.study-progress-title{font-size:.84rem;font-weight:950;color:#0f172a}.study-progress-status{font-size:.78rem;color:#64748b;font-weight:800}.study-progress-track{height:10px;border-radius:999px;background:#e2e8f0;overflow:hidden}.study-progress-track span{display:block;height:100%;width:0%;background:linear-gradient(90deg,#0d6efd,#16a34a);transition:.25s}.study-read-list{display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.7rem}.study-read-dot{width:28px;height:28px;border-radius:10px;border:1px solid #dbe4ef;background:#f8fafc;color:#64748b;font-size:.72rem;font-weight:950;display:inline-flex;align-items:center;justify-content:center}.study-read-dot.done{background:#dcfce7;color:#166534;border-color:#86efac}.study-read-dot.current{outline:2px solid #0d6efd;outline-offset:1px}.study-save-status{font-size:.76rem;color:#64748b;font-weight:800}.study-save-status.ok{color:#166534}.study-slide-desc{font-size:.88rem;color:#64748b;margin-top:.55rem;white-space:pre-line;text-align:left}.study-toolbar-actions{display:flex;gap:.5rem;flex-wrap:wrap;align-items:center}.study-carousel-shell .carousel-control-prev,.study-carousel-shell .carousel-control-next{display:none}.study-carousel-shell .carousel-indicators [data-bs-target]{background-color:#0d6efd}.study-carousel-nav{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-top:1rem;padding:.85rem;background:#fff;border:1px solid #dbe4ef;border-radius:18px;box-shadow:0 8px 18px rgba(15,23,42,.05)}.study-carousel-nav .btn{min-width:150px;font-weight:950}.study-carousel-nav .nav-center{font-size:.82rem;color:#64748b;text-align:center;font-weight:800}.study-carousel-nav .nav-center strong{color:#0d6efd}.study-modal-nav{position:sticky;bottom:0;z-index:20;margin-top:1rem;background:rgba(244,247,251,.92);backdrop-filter:blur(8px)}@media(max-width:576px){.study-carousel-nav{flex-direction:column}.study-carousel-nav .btn{width:100%;min-width:0}.study-carousel-nav .nav-center{order:-1}}.study-full-img{display:block;width:auto;max-width:100%;height:auto;max-height:75vh;object-fit:contain;border-radius:18px;border:1px solid #e2e8f0;background:#fff;box-shadow:0 18px 42px rgba(15,23,42,.16);margin:0 auto}.study-full-video{width:100%;max-height:75vh;border-radius:18px;background:#0f172a}.study-full-doc{width:100%;min-height:68vh;border-radius:18px;border:1px dashed #cbd5e1;background:#f8fafc;display:flex;align-items:center;justify-content:center;flex-direction:column;padding:1.5rem;color:#334155}.study-full-caption{margin-top:1rem;border:1px solid #dbe4ef;border-radius:18px;background:#fff;padding:1rem;box-shadow:0 12px 24px rgba(15,23,42,.06)}.wizard-question.is-hidden{display:none!important}.form-section.wizard-section-hidden{display:none!important}.form-section.wizard-section-active{box-shadow:0 14px 30px rgba(13,110,253,.08)}.wizard-actions{border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff,#ffffff);border-radius:18px;padding:1rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap}.wizard-counter{font-weight:950;color:#003e7a}.wizard-muted{font-size:.82rem;color:#64748b}.question-map{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:.45rem}.qnav-btn{height:38px;border-radius:12px;border:1px solid #dbe4ef;background:#f8fafc;color:#334155;font-weight:950;transition:.15s}.qnav-btn:hover{border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}.qnav-btn.active{background:#0d6efd;color:#fff;border-color:#0d6efd;box-shadow:0 8px 18px rgba(13,110,253,.22)}.qnav-btn.answered{background:#dcfce7;color:#166534;border-color:#86efac}.qnav-btn.answered.active{background:#16a34a;color:#fff;border-color:#16a34a}.qnav-btn.pending{background:#fef3c7;color:#92400e;border-color:#fde68a}.answer-summary{max-height:260px;overflow:auto;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.answer-summary-row{display:flex;gap:.5rem;padding:.55rem .65rem;border-bottom:1px solid #e2e8f0;font-size:.78rem;color:#64748b}.answer-summary-row:last-child{border-bottom:0}.answer-summary-row.answered{background:#f0fdf4;color:#166534}.answer-summary-row.active{outline:2px solid #93c5fd;background:#eff6ff}.answer-summary-row strong{min-width:28px;color:#0d6efd}.question-progress-bar{height:8px;border-radius:999px;background:#e2e8f0;overflow:hidden}.question-progress-bar span{display:block;height:100%;background:linear-gradient(90deg,#0d6efd,#16a34a);width:0%;transition:.25s}.single-question-hint{border:1px dashed #bfdbfe;background:#eff6ff;border-radius:16px;padding:.75rem;color:#1e3a8a;font-size:.86rem;font-weight:700}.btn-send-question{box-shadow:0 10px 20px rgba(22,163,74,.18)}.study-gate{border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#ffffff);border-radius:18px;padding:1rem}.study-gate.ok{border-color:#86efac;background:linear-gradient(135deg,#f0fdf4,#ffffff)}.bloque-prueba-pauta.prueba-bloqueada{opacity:.50;filter:grayscale(.18);position:relative}.bloque-prueba-pauta.prueba-bloqueada:after{content:'Primero debes revisar el material de estudio';position:absolute;inset:.75rem;border:2px dashed #f59e0b;background:rgba(255,251,235,.88);color:#92400e;border-radius:18px;display:flex;align-items:center;justify-content:center;text-align:center;font-weight:950;z-index:50;padding:1rem;pointer-events:none}.nota-pill{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.35rem .7rem;font-weight:950;font-size:.78rem;background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe}.review-box{border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#fff);border-radius:20px;padding:1rem}.review-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin-bottom:.85rem}.review-list{display:grid;gap:.75rem}.review-item{background:#fff;border:1px solid #dbe4ef;border-left:6px solid #94a3b8;border-radius:18px;padding:1rem;box-shadow:0 8px 18px rgba(15,23,42,.045)}.review-item.ok{border-left-color:#16a34a}.review-item.bad{border-left-color:#dc2626}.review-qline{display:flex;gap:.7rem;align-items:flex-start}.review-num{min-width:32px;height:32px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-weight:950;display:inline-flex;align-items:center;justify-content:center}.review-question{font-weight:900;flex:1}.review-status{border-radius:999px;padding:.3rem .65rem;font-size:.74rem;font-weight:950;white-space:nowrap}.review-status.ok{background:#dcfce7;color:#166534;border:1px solid #86efac}.review-status.bad{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}.review-status.neutral{background:#f1f5f9;color:#334155;border:1px solid #e2e8f0}.review-grid{display:grid;grid-template-columns:1fr 1fr 160px;gap:.65rem;margin-top:.85rem}.review-mini{background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:.7rem}.review-mini small{display:block;color:#64748b;font-size:.68rem;text-transform:uppercase;font-weight:950;letter-spacing:.04rem}.review-mini strong{display:block;margin-top:.2rem;color:#0f172a}.review-feedback{margin-top:.75rem;border:1px dashed #cbd5e1;background:#f8fafc;border-radius:14px;padding:.75rem;color:#334155;font-size:.9rem}.review-print{background:#fff}
@media(max-width:1100px){.answer-shell{grid-template-columns:1fr}.sticky-side{position:relative;top:auto;max-height:none;overflow:visible;padding-right:0}.question-map{grid-template-columns:repeat(8,minmax(0,1fr))}}@media(max-width:768px){.page-shell{padding:.65rem}.hero-band{padding:1rem}.pauta-card{padding:.85rem}.meta-pill{white-space:normal}.d-mobile-grid{display:grid!important;grid-template-columns:1fr;gap:.5rem}.d-mobile-grid .btn{width:100%}.review-grid{grid-template-columns:1fr}.review-qline{flex-direction:column}.review-status{align-self:flex-start}}
</style>
<style>
 
.estado-respuesta-card{
    background:#f4f7fb;
}
.course-progress-card{border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff,#ffffff);border-radius:18px;padding:.9rem;margin-top:.85rem;box-shadow:0 8px 18px rgba(15,23,42,.045)}
.course-progress-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-bottom:.7rem}
.course-progress-title{font-size:.82rem;font-weight:950;color:#0f172a;text-transform:uppercase;letter-spacing:.04rem}
.course-step-chip{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.32rem .65rem;font-size:.74rem;font-weight:950;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8}
.course-step-chip.done{background:#dcfce7;color:#166534;border-color:#86efac}.course-step-chip.ready{background:#fef3c7;color:#92400e;border-color:#fde68a}.course-step-chip.test{background:#eef2ff;color:#3730a3;border-color:#c7d2fe}
.course-progress-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem}
.course-progress-item{background:#fff;border:1px solid #e2e8f0;border-radius:15px;padding:.75rem}
.course-progress-top{display:flex;align-items:center;justify-content:space-between;gap:.6rem;font-size:.82rem;font-weight:950;color:#334155;margin-bottom:.5rem}
.course-progress-track{height:9px;border-radius:999px;background:#e2e8f0;overflow:hidden}.course-progress-track span{display:block;height:100%;background:linear-gradient(90deg,#0d6efd,#16a34a)}
.course-progress-muted{font-size:.75rem;color:#64748b;font-weight:700;margin-top:.45rem}
@media(max-width:768px){.course-progress-grid{grid-template-columns:1fr}}

@media(min-width:1101px){
    .sticky-side .estado-respuesta-card{
        position:sticky;
        top:0;
        z-index:60;
        border:1px solid #c7d2fe;
        box-shadow:0 14px 30px rgba(15,23,42,.12);
    }
    .sticky-side .estado-respuesta-card::before{
        content:'';
        position:absolute;
        left:-.35rem;
        right:-.35rem;
        top:-.45rem;
        height:.55rem;
        background:#f4f7fb;
        border-radius:14px 14px 0 0;
    }
    .sticky-side .answer-summary{max-height:190px;}
}
.intro-toolbar-actions{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;justify-content:flex-end;}
.btn-intro-full{border-radius:999px;font-weight:850;box-shadow:0 10px 22px rgba(13,110,253,.16);}
.modal-intro-full .modal-content{background:#f4f7fb;color:#0f172a;border:0;border-radius:0;min-height:100vh;}
.modal-intro-full .modal-header{border-color:#dbe4ef;background:linear-gradient(135deg,#003e7a,#0b5ed7);color:#fff;}
.modal-intro-full .modal-title{font-weight:950;}
.modal-intro-full .btn-close{filter:invert(1) grayscale(100%);}
.modal-intro-full .carousel-inner{background:#fff;border:1px solid #dbe4ef;border-radius:18px;padding:.75rem;box-shadow:0 18px 42px rgba(15,23,42,.10);}
.intro-img-full{display:block;width:auto;max-width:100%;height:auto;max-height:calc(100vh - 210px);min-height:360px;object-fit:contain;background:#fff;border-radius:14px;margin:0 auto;}
.intro-caption-full{background:#fff;color:#334155;border:1px solid #dbe4ef;border-radius:16px;padding:.75rem 1rem;margin-top:.75rem;box-shadow:0 10px 24px rgba(15,23,42,.08);}
.intro-slide-full{min-height:calc(100vh - 190px);border-radius:22px;padding:2rem 2.2rem;display:flex;flex-direction:column;justify-content:flex-end;color:#fff;}
@media(max-width:768px){
    .dynamic-intro{padding:.7rem!important;}
    .dynamic-intro .carousel-inner{padding:.35rem;}
    .intro-img{max-height:180px;width:auto;height:auto;}
    .intro-slide{min-height:180px;}
    .intro-img-full{max-height:calc(100vh - 165px);min-height:260px;width:auto;height:auto;}
    .intro-slide-full{min-height:calc(100vh - 165px);padding:1.25rem;}
}
</style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="hero-band">
                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
                    <div>
                        <div class="section-label mb-1">Acreditación APS / Usuario: <?= h($usuarioNombre) ?></div>
                        <h1 class="h4 fw-bold mb-1"><i class="bi bi-ui-checks-grid me-2 text-warning"></i>Mis Pautas Asignadas</h1>
                        <div class="small text-white-50">Abre la pauta desde el correo, revisa el material de apoyo y responde directamente en esta pantalla.</div>
                    </div>
                    <?php if($asignacionActual): ?><a href="AcreditacionMisPautas.php<?= $verTodasAsignaciones ? '?ver_todas=1' : '' ?>" class="btn btn-light btn-round"><i class="bi bi-arrow-left me-1"></i>Volver al listado</a><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if($mensaje_exito): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if($mensaje_error): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
    <?php if($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 border-0 shadow-sm"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>

    <?php if($asignacionActual): ?>
        <?php if(!$asignacionActual): ?>
            <div class="card card-pro"><div class="card-body p-5 text-center text-muted">No se encontró la asignación.</div></div>
        <?php else: ?>
        <form method="POST" id="formResponderPauta" novalidate>
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="asignacion_id" value="<?= (int)$asignacionActual['id'] ?>">
            <input type="hidden" name="accion" id="accionRespuesta" value="guardar_respuesta">
            <input type="hidden" name="firma_base64" id="firma_base64" value="">
            <input type="hidden" name="firma_nombre" value="<?= h($usuarioNombre) ?>">
            <input type="hidden" name="material_estudiado" id="material_estudiado" value="<?= $materialEstudioMarcado ? '1' : '0' ?>">
            <div class="answer-shell">
                <div class="d-grid gap-3">
                    <div class="card card-pro">
                        <div class="card-body p-3 p-lg-4">
                            <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                <div>
                                    <div class="d-flex flex-wrap gap-2 mb-2">
                                        <span class="pauta-code"><i class="bi bi-hash"></i><?= h($asignacionActual['codigo'] ?? 'S/C') ?></span>
                                        <?= badgeEstado((string)($asignacionActual['estado'] ?? 'pendiente')) ?>
                                        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h(textoTipoAsignacion((string)($asignacionActual['tipo_asignacion'] ?? $asignacionActual['modalidad_asignacion'] ?? 'responsable_aplica'))) ?></span>
                                        <span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle"><?= h(textoModalidad((string)($asignacionActual['modalidad_pauta'] ?? 'observacion_responsable'))) ?></span>
                                    </div>
                                    <h2 class="h4 fw-bold mb-1"><?= h($asignacionActual['nombre'] ?? '') ?></h2>
                                    <div class="text-muted small"><?= nl2br(h($asignacionActual['descripcion'] ?? '')) ?></div>
                                </div>
                                <div class="text-lg-end">
                                    <div class="meta-pill mb-1"><i class="bi bi-calendar-event"></i>Inicio <?= h(fechaChile($asignacionActual['fecha_inicio'] ?? null)) ?></div><br>
                                    <div class="meta-pill"><i class="bi bi-calendar-check"></i>Límite <?= h(fechaChile($asignacionActual['fecha_limite'] ?? null)) ?></div>
                                </div>
                            </div>
                            <?php if(!empty($asignacionActual['instrucciones'])): ?>
                            <div class="alert alert-light border rounded-4 small mt-3 mb-0"><strong>Instrucciones:</strong><br><?= nl2br(h($asignacionActual['instrucciones'])) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if(!empty($asignacionActual['bloqueada_por_version'])): ?>
                        <div class="danger-box"><i class="bi bi-lock-fill me-1"></i>Esta pauta está bloqueada porque existe una versión posterior. No se puede responder esta versión.</div>
                    <?php endif; ?>

                    <?php if(!empty($asignacionActual['requiere_rut_paciente'])): ?>
                    <div class="card card-pro"><div class="card-body p-3"><h6 class="fw-bold mb-3"><i class="bi bi-person-vcard me-1 text-primary"></i>Datos requeridos</h6><div class="row g-3"><div class="col-md-6"><label class="form-label">RUT paciente</label><input name="rut_paciente" class="form-control rounded-3" value="<?= h($aplicacionActual['rut_paciente'] ?? '') ?>" <?= $soloLectura?'readonly':'' ?>></div><div class="col-md-6"><label class="form-label">Nombre paciente</label><input name="nombre_paciente" class="form-control rounded-3" value="<?= h($aplicacionActual['nombre_paciente'] ?? '') ?>" <?= $soloLectura?'readonly':'' ?>></div></div></div></div>
                    <?php endif; ?>

                    <?php if($esPautaMaterialPrueba): ?>
                    <div class="card card-pro induction-material-main"><div class="card-body p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                            <div>
                                <h5 class="fw-bold mb-1"><i class="bi bi-collection-play me-1 text-warning"></i>Material de estudio obligatorio</h5>
                                <div class="small text-muted">Primero revisa el material de estudio. Después se habilita la prueba con puntaje, nota y certificado.</div>
                            </div>
                            <span class="meta-pill align-self-start"><i class="bi bi-mortarboard"></i><?= h(textoModalidadCertificado($asignacionActual)) ?></span>
                        </div>
                        <?php if(empty($materialesActuales)): ?>
                            <div class="text-center text-muted border rounded-4 p-4 bg-light"><i class="bi bi-folder-x fs-2 d-block mb-2"></i>Esta pauta aún no tiene material de estudio cargado.</div>
                        <?php else: ?>
                            <div class="study-carousel-shell">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                                    <div>
                                        <div class="section-label">Modo diapositivas</div>
                                        <div class="small text-muted">Avanza con los botones <strong>Siguiente</strong> y <strong>Anterior</strong>. Si el material es una imagen, también se mostrará como diapositiva.</div>
                                    </div>
                                    <div class="study-toolbar-actions align-self-start">
                                        <span class="meta-pill"><i class="bi bi-view-stacked"></i><?= count($materialesActuales) ?> diapositiva(s)</span>
                                        <button type="button" class="btn btn-primary btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalMaterialEstudioGrande">
                                            <i class="bi bi-arrows-fullscreen me-1"></i>Ver grande
                                        </button>
                                    </div>
                                </div>
                                <div class="study-progress-box" id="studyProgressBox" data-total="<?= count($materialesActuales) ?>">
                                    <div class="study-progress-head">
                                        <div>
                                            <div class="study-progress-title"><i class="bi bi-bookmark-check me-1 text-primary"></i>Avance del material de estudio</div>
                                            <div class="study-progress-status" id="studyProgressText"><?= count($materialProgresoActual['vistos']) ?> de <?= count($materialesActuales) ?> diapositiva(s) revisada(s)</div>
                                        </div>
                                        <div class="study-save-status" id="studySaveStatus"><i class="bi bi-cloud-check me-1"></i>Guardado en tu avance</div>
                                    </div>
                                    <div class="study-progress-track"><span id="studyProgressBar" style="width:<?= h((string)$materialProgresoActual['porcentaje']) ?>%"></span></div>
                                    <div class="study-read-list" id="studyReadList">
                                        <?php $vistosMaterialMap=array_flip($materialProgresoActual['vistos']); foreach($materialesActuales as $i=>$m): ?>
                                            <span class="study-read-dot <?= isset($vistosMaterialMap[$i]) ? 'done' : '' ?> <?= $i===(int)$materialProgresoActual['ultima'] ? 'current' : '' ?>" data-study-dot="<?= $i ?>"><?= $i+1 ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div id="carouselMaterialEstudio" class="carousel slide" data-bs-ride="false" data-bs-touch="true" data-bs-interval="false">
                                    <div class="carousel-indicators">
                                        <?php foreach($materialesActuales as $i=>$m): ?><button type="button" data-bs-target="#carouselMaterialEstudio" data-bs-slide-to="<?= $i ?>" class="<?= $i===0?'active':'' ?>" <?= $i===0?'aria-current="true"':'' ?> aria-label="Diapositiva <?= $i+1 ?>"></button><?php endforeach; ?>
                                    </div>
                                    <div class="carousel-inner">
                                        <?php foreach($materialesActuales as $i=>$m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); $ext=extensionArchivo($url); $tipo=(string)($m['tipo_material']??'archivo'); ?>
                                            <div class="carousel-item <?= $i===0?'active':'' ?>" data-study-index="<?= $i ?>">
                                                <div class="study-slide-card">
                                                    <div class="study-title"><?= h($m['titulo'] ?? ('Material de estudio '.($i+1))) ?></div>
                                                    <?php if(!empty($m['descripcion'])): ?><div class="study-slide-desc"><?= h($m['descripcion']) ?></div><?php endif; ?>
                                                    <div class="study-media-frame mt-3">
                                                        <?php if($url): ?>
                                                            <?php if($tipo==='video' || in_array($ext,['mp4','webm','mov','m4v'],true)): ?>
                                                                <video class="study-preview-video" controls preload="metadata"><source src="<?= h($url) ?>"></video>
                                                            <?php elseif($tipo==='imagen' || in_array($ext,['jpg','jpeg','png','webp','gif'],true)): ?>
                                                                <img class="study-preview-img" src="<?= h($url) ?>" alt="<?= h($m['titulo'] ?? 'Material de estudio') ?>">
                                                            <?php elseif($tipo==='pdf'): ?>
                                                                <div class="study-preview-doc">
                                                                    <i class="bi bi-file-earmark-pdf fs-1 text-danger mb-2"></i>
                                                                    <div class="fw-bold">Documento PDF</div>
                                                                    <div class="small text-muted">Ábrelo en una nueva pestaña si necesitas verlo completo.</div>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="study-preview-doc">
                                                                    <i class="bi bi-file-earmark-richtext fs-1 text-primary mb-2"></i>
                                                                    <div class="fw-bold">Archivo o enlace de apoyo</div>
                                                                    <div class="small text-muted">Puedes abrirlo para revisarlo en detalle.</div>
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <div class="study-preview-doc">
                                                                <i class="bi bi-folder-x fs-1 text-secondary mb-2"></i>
                                                                <div class="fw-bold">Material sin archivo</div>
                                                                <div class="small text-muted">No tiene enlace o archivo registrado.</div>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="study-slide-meta">
                                                        <span class="study-count-pill"><i class="bi bi-easel"></i>Diapositiva <?= $i+1 ?> de <?= count($materialesActuales) ?></span>
                                                        <span class="study-count-pill"><i class="bi bi-check2-circle"></i>Se marca al visualizarla</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="study-carousel-nav">
                                    <button class="btn btn-outline-primary btn-round" type="button" data-bs-target="#carouselMaterialEstudio" data-bs-slide="prev">
                                        <i class="bi bi-chevron-left me-1"></i>Anterior
                                    </button>
                                    <div class="nav-center">
                                        <strong>Material de estudio</strong><br>Avanza con estos botones para revisar las diapositivas.
                                    </div>
                                    <button class="btn btn-primary btn-round" type="button" data-bs-target="#carouselMaterialEstudio" data-bs-slide="next">
                                        Siguiente<i class="bi bi-chevron-right ms-1"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if(!$soloLectura): ?>
                            <div class="study-gate mt-3 <?= $materialEstudioMarcado ? 'ok' : '' ?>" id="materialGate">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center">
                                    <div>
                                        <div class="fw-bold"><i class="bi bi-shield-check me-1 text-primary"></i>Paso obligatorio antes de la prueba</div>
                                        <div class="small text-muted" id="materialGateText"><?= $materialEstudioMarcado ? 'Material de estudio completado y guardado. Ya puedes responder la prueba.' : 'El avance se guarda automáticamente. Revisa todas las diapositivas para habilitar la prueba.' ?></div>
                                    </div>
                                    <button type="button" class="btn <?= $materialEstudioMarcado ? 'btn-success' : 'btn-secondary' ?> btn-round" id="btnConfirmarMaterial" <?= (!$materialEstudioMarcado && !empty($materialesActuales)) ? 'disabled' : '' ?>>
                                        <i class="bi bi-check2-circle me-1"></i><?= $materialEstudioMarcado ? 'Material completo, comenzar prueba' : 'Debes revisar todas las diapositivas' ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div></div>
                    <?php endif; ?>

                    <?php if(esFormularioDigital($asignacionActual) && (!empty($slidesActuales) || !empty($imagenesIntroActuales))): ?>
                    <div class="dynamic-intro p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                            <div>
                                <div class="section-label">Introducción configurada desde diseño</div>
                                <h5 class="fw-bold mb-1"><i class="bi bi-images me-1 text-primary"></i>Portada visual del formulario</h5>
                                <div class="small text-muted">Esta sección se muestra porque fue cargada en el diseñador del formulario.</div>
                            </div>
                            <div class="intro-toolbar-actions align-self-start">
                                <span class="meta-pill"><i class="bi bi-sliders"></i>Diseño controlado por la pauta</span>
                                <button type="button" class="btn btn-primary btn-sm btn-intro-full" data-bs-toggle="modal" data-bs-target="#modalIntroGrande">
                                    <i class="bi bi-arrows-fullscreen me-1"></i>Ver grande
                                </button>
                            </div>
                        </div>
                        <?php if(!empty($imagenesIntroActuales)): ?>
                            <div id="carouselIntroFormulario" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5500">
                                <div class="carousel-indicators">
                                    <?php foreach($imagenesIntroActuales as $i=>$m): ?><button type="button" data-bs-target="#carouselIntroFormulario" data-bs-slide-to="<?= $i ?>" class="<?= $i===0?'active':'' ?>" <?= $i===0?'aria-current="true"':'' ?> aria-label="Diapositiva <?= $i+1 ?>"></button><?php endforeach; ?>
                                </div>
                                <div class="carousel-inner">
                                    <?php foreach($imagenesIntroActuales as $i=>$m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); ?>
                                        <div class="carousel-item <?= $i===0?'active':'' ?>">
                                            <img src="<?= h($url) ?>" class="intro-img" alt="<?= h($m['titulo'] ?? 'Diapositiva') ?>">
                                            <div class="intro-caption mt-2 text-white">
                                                <div class="fw-bold"><?= h($m['titulo'] ?? ('Diapositiva '.($i+1))) ?></div>
                                                <?php if(!empty($m['descripcion'])): ?><div class="small text-white-50"><?= nl2br(h($m['descripcion'])) ?></div><?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="carousel-control-prev" type="button" data-bs-target="#carouselIntroFormulario" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Anterior</span></button>
                                <button class="carousel-control-next" type="button" data-bs-target="#carouselIntroFormulario" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Siguiente</span></button>
                            </div>
                        <?php elseif(!empty($slidesActuales)): ?>
                            <div id="carouselIntroTexto" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5500">
                                <div class="carousel-inner">
                                    <?php foreach($slidesActuales as $i=>$s): ?>
                                        <div class="carousel-item <?= $i===0?'active':'' ?>">
                                            <div class="intro-slide <?= h(temaSlideClase((string)($s['tema'] ?? 'primary'))) ?>">
                                                <div class="small fw-bold text-uppercase opacity-75 mb-2"><i class="bi bi-<?= h($s['icono'] ?: 'clipboard2-pulse') ?> me-1"></i>Introducción del formulario</div>
                                                <h2 class="fw-bold mb-2"><?= h($s['titulo'] ?? '') ?></h2>
                                                <?php if(!empty($s['subtitulo'])): ?><div class="h5 mb-3"><?= h($s['subtitulo']) ?></div><?php endif; ?>
                                                <?php if(!empty($s['descripcion'])): ?><div class="fs-6 lh-lg"><?= nl2br(h($s['descripcion'])) ?></div><?php endif; ?>
                                                <div class="mt-3 small opacity-75">Diapositiva <?= $i+1 ?> de <?= count($slidesActuales) ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="carousel-control-prev" type="button" data-bs-target="#carouselIntroTexto" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Anterior</span></button>
                                <button class="carousel-control-next" type="button" data-bs-target="#carouselIntroTexto" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Siguiente</span></button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="card card-pro bloque-prueba-pauta"><div class="card-body p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                            <div>
                                <h5 class="fw-bold mb-1"><i class="bi bi-<?= h(iconoContenidoInstrumento($asignacionActual)) ?> me-1 text-primary"></i><?= $esPautaMaterialPrueba ? 'Prueba / evaluación digital' : h(labelContenidoInstrumento($asignacionActual)) ?></h5>
                                <div class="small text-muted"><?php if(esFormularioDigital($asignacionActual)): ?>Campos y secciones cargados desde el diseñador del formulario.<?php elseif($esPautaMaterialPrueba): ?>Preguntas de evaluación cargadas desde el diseñador. Primero se debe revisar el material de estudio.<?php else: ?>Criterios y preguntas cargados desde el diseñador de pautas.<?php endif; ?></div>
                            </div>
                            <span class="meta-pill align-self-start"><i class="bi bi-magic"></i>Respeta diseño original</span>
                        </div>
                        <?php if(empty($itemsActuales)): ?>
                            <div class="text-center text-muted border rounded-4 p-4 bg-light"><i class="bi bi-inbox fs-2 d-block mb-2"></i>Este instrumento aún no tiene contenido configurado.</div>
                        <?php elseif(esFormularioDigital($asignacionActual)): ?>
                            <?php $gruposFormulario=agruparItemsPorSeccion($itemsActuales); $contadorCampo=1; ?>
                            <div class="d-grid gap-3">
                                <?php foreach($gruposFormulario as $seccion=>$campos): ?>
                                    <div class="form-section">
                                        <div class="form-section-title"><i class="bi bi-folder2-open"></i><?= h($seccion) ?><span class="badge text-bg-light ms-auto"><?= count($campos) ?> campo(s)</span></div>
                                        <div class="p-3 d-grid gap-3">
                                        <?php foreach($campos as $it): $idxCampo=$contadorCampo-1; $itemId=(int)$it['id']; $tipoCampo=(string)($it['tipo_campo_formulario'] ?? 'texto_largo'); $oldText=respuestaAnteriorTexto($respuestasActuales,$itemId); $obligatorio=!empty($it['obligatorio']); ?>
                                            <div class="form-field-card wizard-question" data-q-index="<?= $idxCampo ?>" data-q-id="<?= $itemId ?>" data-q-required="<?= $obligatorio ? '1':'0' ?>" data-q-section="<?= h($seccion) ?>">
                                                <div class="d-flex gap-3 align-items-start">
                                                    <span class="question-number"><?= $contadorCampo++ ?></span>
                                                    <div class="flex-grow-1">
                                                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                                                            <div class="form-field-label"><?= nl2br(h($it['criterio'] ?? '')) ?><?php if($obligatorio): ?><span class="field-required">*</span><?php endif; ?></div>
                                                            <span class="field-type-pill"><i class="bi bi-input-cursor-text"></i><?= h(labelTipoCampoFormulario($tipoCampo)) ?></span>
                                                        </div>
                                                        <?php if(!empty($it['ayuda'])): ?><div class="field-help"><?= nl2br(h($it['ayuda'])) ?></div><?php endif; ?>
                                                        <?php if($tipoCampo==='texto_corto'): ?>
                                                            <input type="text" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h($oldText) ?>" placeholder="Escribe tu respuesta" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>>
                                                        <?php elseif($tipoCampo==='fecha'): ?>
                                                            <input type="date" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h(valorInputFecha($oldText)) ?>" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>>
                                                        <?php elseif($tipoCampo==='fecha_hora'): ?>
                                                            <input type="datetime-local" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h(valorInputFechaHora($oldText)) ?>" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>>
                                                        <?php elseif($tipoCampo==='numero'): ?>
                                                            <input type="number" step="0.01" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h($oldText) ?>" placeholder="0" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>>
                                                        <?php elseif($tipoCampo==='rut'): ?>
                                                            <input type="text" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h($oldText) ?>" placeholder="Ej: 12.345.678-9" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>>
                                                        <?php elseif($tipoCampo==='selector' && !empty($it['opciones'])): ?>
                                                            <select name="respuesta_<?= $itemId ?>" class="form-select rounded-3" <?= $soloLectura?'disabled':'' ?> <?= $obligatorio?'required':'' ?>>
                                                                <option value="">Seleccione una opción</option>
                                                                <?php foreach($it['opciones'] as $op): $txt=(string)($op['texto_opcion'] ?? ''); ?>
                                                                    <option value="<?= h($txt) ?>" <?= $oldText===$txt?'selected':'' ?>><?= h($txt) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <?php if($soloLectura): ?><input type="hidden" name="respuesta_<?= $itemId ?>" value="<?= h($oldText) ?>"><?php endif; ?>
                                                        <?php elseif($tipoCampo==='firma'): ?>
                                                            <div class="readonly-cover small"><i class="bi bi-pen me-1 text-primary"></i>La firma digital se registra al finalizar el formulario en el bloque de cierre.</div>
                                                            <input type="hidden" name="respuesta_<?= $itemId ?>" value="<?= h($oldText ?: 'Firma digital registrada al cierre') ?>">
                                                        <?php else: ?>
                                                            <textarea name="respuesta_<?= $itemId ?>" class="form-control rounded-3" rows="4" placeholder="Escribe tu respuesta" <?= $soloLectura?'readonly':'' ?> <?= $obligatorio?'required':'' ?>><?= h($oldText) ?></textarea>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="d-grid gap-3">
                            <?php foreach($itemsActuales as $idx=>$it): $itemId=(int)$it['id']; $tipoResp=(string)($it['tipo_respuesta']??'cumple_no_cumple'); $tipoLms=(string)($it['tipo_pregunta_lms']??'ninguna'); $oldText=respuestaAnteriorTexto($respuestasActuales,$itemId); ?>
                                <div class="question-card wizard-question" data-q-index="<?= $idx ?>" data-q-id="<?= $itemId ?>" data-q-required="<?= !empty($it['obligatorio']) ? '1':'0' ?>">
                                    <div class="d-flex gap-3 align-items-start">
                                        <span class="question-number"><?= $idx+1 ?></span>
                                        <div class="flex-grow-1">
                                            <div class="fw-bold mb-1"><?= nl2br(h($it['criterio'] ?? '')) ?><?php if(!empty($it['obligatorio'])): ?><span class="field-required">*</span><?php endif; ?></div>
                                            <?php if(!empty($it['ayuda'])): ?><div class="small text-muted mb-2"><?= nl2br(h($it['ayuda'])) ?></div><?php endif; ?>
                                            <?php if($tipoLms==='opcion_unica' || $tipoLms==='verdadero_falso'): ?>
                                                <?php foreach($it['opciones'] as $op): $opId=(int)$op['id']; ?>
                                                    <label class="option-line d-flex gap-2 align-items-start"><input type="radio" name="respuesta_<?= $itemId ?>" value="<?= $opId ?>" <?= opcionSeleccionada($respuestasActuales,$itemId,$opId)?'checked':'' ?> <?= $soloLectura?'disabled':'' ?> <?= !empty($it['obligatorio'])?'required':'' ?>> <span><?= h($op['texto_opcion'] ?? '') ?></span></label>
                                                <?php endforeach; ?>
                                            <?php elseif($tipoLms==='opcion_multiple'): ?>
                                                <?php foreach($it['opciones'] as $op): $opId=(int)$op['id']; ?>
                                                    <label class="option-line d-flex gap-2 align-items-start"><input type="checkbox" name="respuesta_<?= $itemId ?>[]" value="<?= $opId ?>" <?= opcionSeleccionada($respuestasActuales,$itemId,$opId)?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> <span><?= h($op['texto_opcion'] ?? '') ?></span></label>
                                                <?php endforeach; ?>
                                            <?php elseif($tipoLms==='texto_libre'): ?>
                                                <textarea name="respuesta_<?= $itemId ?>" class="form-control rounded-3" rows="3" placeholder="Escribe tu respuesta" <?= $soloLectura?'readonly':'' ?> <?= !empty($it['obligatorio'])?'required':'' ?>><?= h($oldText) ?></textarea>
                                            <?php elseif($tipoResp==='si_no'): ?>
                                                <div class="d-flex flex-wrap gap-2"><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="si" <?= $oldText==='si'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?> <?= !empty($it['obligatorio'])?'required':'' ?>> Sí</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no" <?= $oldText==='no'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No</label></div>
                                            <?php elseif($tipoResp==='valor_numerico'): ?>
                                                <input type="number" step="0.01" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h($oldText) ?>" <?= $soloLectura?'readonly':'' ?> <?= !empty($it['obligatorio'])?'required':'' ?>>
                                            <?php else: ?>
                                                <div class="d-flex flex-wrap gap-2"><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="cumple" <?= $oldText==='cumple'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?> <?= !empty($it['obligatorio'])?'required':'' ?>> Cumple</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no_cumple" <?= $oldText==='no_cumple'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No cumple</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no_aplica" <?= $oldText==='no_aplica'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No aplica</label></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if(!empty($itemsActuales)): ?>
                        <div class="single-question-hint mt-3"><i class="bi bi-lightbulb me-1"></i>El llenado ahora es de una pregunta a la vez. Responde y presiona <strong>Enviar respuesta</strong>; el número quedará verde en el panel derecho.</div>
                        <div class="wizard-actions mt-3" id="wizardActions" data-total="<?= count($itemsActuales) ?>">
                            <button type="button" class="btn btn-outline-secondary btn-round" id="btnWizardPrev"><i class="bi bi-arrow-left me-1"></i>Anterior</button>
                            <div class="flex-grow-1 text-center">
                                <div class="wizard-counter" id="wizardCounter">Pregunta 1 de <?= count($itemsActuales) ?></div>
                                <div class="wizard-muted" id="wizardStatusText">Completa la respuesta y envíala para avanzar.</div>
                                <div class="question-progress-bar mt-2"><span id="wizardProgressBar"></span></div>
                            </div>
                            <?php if(!$soloLectura): ?>
                                <button type="button" class="btn btn-success btn-round btn-send-question" id="btnEnviarPregunta"><i class="bi bi-send-check me-1"></i>Enviar respuesta</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline-primary btn-round" id="btnWizardNext">Siguiente<i class="bi bi-arrow-right ms-1"></i></button>
                        </div>
                        <?php endif; ?>
                    </div></div>

                    <?php if($soloLectura && $esPautaMaterialPrueba && !empty($itemsActuales)): ?>
                    <div class="card card-pro"><div class="card-body p-3 p-lg-4">
                        <?= renderRevisionRespuestasEvaluacion($itemsActuales,$respuestasActuales,false) ?>
                    </div></div>
                    <?php endif; ?>

                    <div class="card card-pro"><div class="card-body p-3"><label class="form-label">Observación general</label><textarea name="observacion_general" class="form-control rounded-3" rows="3" placeholder="Observaciones, comentarios o respaldo adicional..." <?= $soloLectura?'readonly':'' ?>><?= h($aplicacionActual['observacion_general'] ?? '') ?></textarea></div></div>

                    <?php if($requiereFirmaCierre || !empty($aplicacionActual['firma_base64'])): ?>
                    <div class="card card-pro" id="bloqueFirmaPauta"><div class="card-body p-3 p-lg-4">
                        <h5 class="fw-bold mb-2"><i class="bi bi-pen me-1 text-primary"></i>Firma digital de cierre</h5>
                        <div class="small text-muted mb-3">Al finalizar, la pauta quedará cerrada y la firma se guardará como respaldo de la respuesta porque fue exigida desde el diseñador.</div>
                        <?php if($soloLectura && !empty($aplicacionActual['firma_base64'])): ?>
                            <div class="readonly-cover">
                                <div class="row g-3 align-items-center">
                                    <div class="col-md-5 text-center"><img src="<?= h($aplicacionActual['firma_base64']) ?>" class="signature-preview" alt="Firma digital"></div>
                                    <div class="col-md-7 small"><strong>Firmado por:</strong> <?= h($aplicacionActual['firma_nombre'] ?? $usuarioNombre) ?><br><strong>Fecha firma:</strong> <?= h(fechaHoraChile($aplicacionActual['firma_fecha'] ?? $aplicacionActual['fecha_cierre'] ?? null)) ?><br><strong>IP registro:</strong> <?= h($aplicacionActual['firma_ip'] ?? '-') ?></div>
                                </div>
                            </div>
                        <?php elseif($soloLectura): ?>
                            <div class="readonly-cover text-muted"><i class="bi bi-exclamation-circle me-1"></i>Esta pauta fue finalizada sin firma registrada.</div>
                        <?php else: ?>
                            <canvas id="firmaCanvas" class="signature-pad"></canvas>
                            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-2">
                                <div class="small text-muted"><i class="bi bi-info-circle me-1"></i>Firma con mouse, lápiz táctil o dedo.</div>
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-round" id="btnLimpiarFirma"><i class="bi bi-eraser me-1"></i>Limpiar firma</button>
                            </div>
                        <?php endif; ?>
                    </div></div>
                    <?php endif; ?>
                </div>

                <aside class="sticky-side">
                    <div class="card card-pro mb-3 estado-respuesta-card"><div class="card-body p-3">
                        <h6 class="fw-bold mb-3"><i class="bi bi-graph-up-arrow me-1 text-success"></i>Estado de respuesta</h6>
                        <?php if($aplicacionActual): ?>
                            <div class="<?= ($aplicacionActual['estado']??'')==='finalizada'?'result-box':'readonly-cover' ?> mb-2">
                                <div class="small text-muted">Resultado actual</div>
                                <?php $resultadoTxt=resultadoPautaTexto($aplicacionActual,$asignacionActual); $resultadoClase=$resultadoTxt==='LOGRADO'?'resultado-logrado':($resultadoTxt==='NO LOGRADO'?'resultado-no':'resultado-proceso'); ?>
                                <div class="mb-2"><span class="resultado-badge <?= h($resultadoClase) ?>"><i class="bi bi-award"></i><?= h($resultadoTxt) ?></span></div>
                                <div class="h4 fw-bold mb-0"><?= h(number_format((float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0),1,',','.')) ?>%</div>
                                <?php if($esPautaMaterialPrueba): ?><div class="mb-1"><span class="nota-pill"><i class="bi bi-star-fill"></i>Nota <?= h(number_format(notaDesdePorcentaje((float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0)),1,',','.')) ?></span></div><?php endif; ?>
                                <div class="small">Estado: <strong><?= h($aplicacionActual['estado'] ?? '-') ?></strong></div>
                                <?php if(!empty($aplicacionActual['fecha_cierre'])): ?><div class="small text-muted">Cierre: <?= h(fechaHoraChile($aplicacionActual['fecha_cierre'])) ?></div><?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="readonly-cover mb-2"><div class="small text-muted">Aún no hay respuesta guardada.</div></div>
                        <?php endif; ?>
                        <div class="d-grid gap-2">
                            <?php if($soloLectura): ?>
                                <button type="button" class="btn btn-outline-success btn-round" disabled><i class="bi bi-check-circle me-1"></i>Pauta finalizada</button>
                                <?php if($esPautaMaterialPrueba): ?>
                                    <button type="button" class="btn btn-warning btn-round btn-pdf-directo" data-pdf-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&pdf=1&certificado=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-award me-1"></i>Certificado PDF</button>
                                    <button type="button" class="btn btn-outline-primary btn-round btn-imprimir-directo" data-print-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&imprimir=1&certificado=1&auto_print=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-printer me-1"></i>Imprimir certificado</button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-primary btn-round btn-imprimir-directo" data-print-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&imprimir=1&auto_print=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-printer me-1"></i>Imprimir pauta</button>
                                <button type="button" class="btn btn-danger btn-round btn-pdf-directo" data-pdf-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&pdf=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Descargar PDF</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-outline-primary btn-round" id="btnGuardarAvance" onclick="document.getElementById('accionRespuesta').value='guardar_respuesta'"><i class="bi bi-save2 me-1"></i>Guardar avance</button>
                                <button type="button" class="btn btn-success btn-round" id="btnFinalizar"><i class="bi bi-check2-circle me-1"></i><?= $esPautaMaterialPrueba ? 'Finalizar prueba' : 'Finalizar pauta' ?></button>
                            <?php endif; ?>
                            <a href="AcreditacionMisPautas.php<?= $verTodasAsignaciones ? '?ver_todas=1' : '' ?>" class="btn btn-outline-secondary btn-round"><i class="bi bi-arrow-left me-1"></i>Volver</a>
                        </div>
                    </div></div>

                    <?php if(!empty($itemsActuales)): ?>
                    <div class="card card-pro mb-3"><div class="card-body p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-grid-3x3-gap me-1 text-primary"></i>Mapa de preguntas y respuestas</h6>
                        <div class="small text-muted mb-2">Cada número representa una pregunta. Al enviar la respuesta queda en verde.</div>
                        <div class="question-map mb-3" id="questionMap">
                            <?php foreach($itemsActuales as $i=>$it): $respondida=itemTieneRespuesta($it,$respuestasActuales); ?>
                                <button type="button" class="qnav-btn <?= $respondida ? 'answered':'' ?>" data-target-question="<?= $i ?>" title="<?= h(strip_tags((string)($it['criterio'] ?? 'Pregunta '.($i+1)))) ?>"><?= $i+1 ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="d-flex justify-content-between small mb-2">
                            <span><strong id="wizardAnsweredCount">0</strong> / <?= count($itemsActuales) ?> respondidas</span>
                            <span id="wizardPercent" class="fw-bold text-primary">0%</span>
                        </div>
                        <div class="answer-summary" id="answerSummaryBox">
                            <?php foreach($itemsActuales as $i=>$it): $respondida=itemTieneRespuesta($it,$respuestasActuales); ?>
                                <div class="answer-summary-row <?= $respondida ? 'answered':'' ?>" data-summary-index="<?= $i ?>">
                                    <strong><?= $i+1 ?></strong><span class="summary-text"><?= h(textoRespuestaCorta($it,$respuestasActuales,90)) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div></div>
                    <?php endif; ?>

                    <div class="card card-pro"><div class="card-body p-3">
                        <h6 class="fw-bold mb-3"><i class="bi bi-folder2-open me-1 text-warning"></i>Material de apoyo</h6>
                        <?php $materialesSidebar = esFormularioDigital($asignacionActual) ? materialesNoImagen($materialesActuales) : $materialesActuales; ?>
                        <?php if(empty($materialesActuales)): ?>
                            <div class="text-center text-muted border rounded-4 p-3 bg-light small">Sin material de apoyo.</div>
                        <?php else: ?>
                            <?php if(esFormularioDigital($asignacionActual) && !empty($imagenesIntroActuales)): ?>
                                <div class="support-banner mb-3 small"><i class="bi bi-images me-1 text-warning"></i><strong><?= count($imagenesIntroActuales) ?> imagen(es)</strong> se están usando como portada visual del formulario.</div>
                            <?php endif; ?>
                            <?php if(empty($materialesSidebar)): ?>
                                <div class="text-center text-muted border rounded-4 p-3 bg-light small">No hay otros documentos o videos de apoyo.</div>
                            <?php else: ?>
                            <div class="d-grid gap-2">
                            <?php foreach($materialesSidebar as $m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); $ext=extensionArchivo($url); $tipo=(string)($m['tipo_material']??'archivo'); ?>
                                <div class="material-card">
                                    <div class="fw-bold small mb-1"><?= h($m['titulo'] ?? 'Material') ?></div>
                                    <?php if(!empty($m['descripcion'])): ?><div class="small text-muted mb-2"><?= nl2br(h($m['descripcion'])) ?></div><?php endif; ?>
                                    <?php if($url): ?>
                                        <?php if($tipo==='video' || in_array($ext,['mp4','webm','mov','m4v'],true)): ?>
                                            <video class="video-preview mb-2" controls preload="metadata"><source src="<?= h($url) ?>"></video>
                                        <?php elseif($tipo==='imagen' || in_array($ext,['jpg','jpeg','png','webp','gif'],true)): ?>
                                            <img class="img-preview mb-2" src="<?= h($url) ?>" alt="Material de apoyo">
                                        <?php elseif($tipo==='pdf'): ?>
                                            <div class="readonly-cover mb-2 small"><i class="bi bi-file-earmark-pdf me-1 text-danger"></i>Documento PDF disponible para revisión.</div>
                                        <?php else: ?>
                                            <div class="readonly-cover mb-2 small"><i class="bi bi-file-earmark-text me-1 text-primary"></i>Archivo o enlace de apoyo disponible.</div>
                                        <?php endif; ?>
                                        <a href="<?= h($url) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-warning btn-round w-100"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir material de apoyo</a>
                                    <?php else: ?>
                                        <div class="small text-muted">Material sin enlace o archivo registrado.</div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div></div>
                </aside>
            </div>
        </form>
        <?php if($esPautaMaterialPrueba && !empty($materialesActuales)): ?>
        <div class="modal fade modal-intro-full" id="modalMaterialEstudioGrande" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-fullscreen">
                <div class="modal-content">
                    <div class="modal-header px-4">
                        <div>
                            <div class="small text-white-50 fw-bold text-uppercase">Material de estudio en diapositivas</div>
                            <h5 class="modal-title mb-0"><i class="bi bi-collection-play me-2 text-warning"></i><?= h($asignacionActual['nombre'] ?? 'Material de estudio') ?></h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body p-3 p-lg-4">
                        <div id="carouselMaterialEstudioGrande" class="carousel slide" data-bs-ride="false" data-bs-touch="true" data-bs-interval="false">
                            <div class="carousel-indicators">
                                <?php foreach($materialesActuales as $i=>$m): ?><button type="button" data-bs-target="#carouselMaterialEstudioGrande" data-bs-slide-to="<?= $i ?>" class="<?= $i===0?'active':'' ?>" <?= $i===0?'aria-current="true"':'' ?> aria-label="Diapositiva <?= $i+1 ?>"></button><?php endforeach; ?>
                            </div>
                            <div class="carousel-inner">
                                <?php foreach($materialesActuales as $i=>$m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); $ext=extensionArchivo($url); $tipo=(string)($m['tipo_material']??'archivo'); ?>
                                    <div class="carousel-item <?= $i===0?'active':'' ?>" data-study-index="<?= $i ?>">
                                        <?php if($url && ($tipo==='video' || in_array($ext,['mp4','webm','mov','m4v'],true))): ?>
                                            <video class="study-full-video" controls preload="metadata"><source src="<?= h($url) ?>"></video>
                                        <?php elseif($url && ($tipo==='imagen' || in_array($ext,['jpg','jpeg','png','webp','gif'],true))): ?>
                                            <img src="<?= h($url) ?>" class="study-full-img" alt="<?= h($m['titulo'] ?? 'Material de estudio') ?>">
                                        <?php elseif($url && $tipo==='pdf'): ?>
                                            <div class="study-full-doc">
                                                <i class="bi bi-file-earmark-pdf fs-1 text-danger mb-3"></i>
                                                <div class="fw-bold fs-4 mb-2">Documento PDF</div>
                                                <div class="text-muted mb-3">Ábrelo en una nueva pestaña para revisarlo con más detalle.</div>
                                                <a href="<?= h($url) ?>" target="_blank" rel="noopener" class="btn btn-warning btn-round"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir PDF</a>
                                            </div>
                                        <?php elseif($url): ?>
                                            <div class="study-full-doc">
                                                <i class="bi bi-file-earmark-richtext fs-1 text-primary mb-3"></i>
                                                <div class="fw-bold fs-4 mb-2">Archivo o enlace de apoyo</div>
                                                <div class="text-muted mb-3">Puedes abrirlo para revisarlo en detalle.</div>
                                            </div>
                                        <?php else: ?>
                                            <div class="study-full-doc">
                                                <i class="bi bi-folder-x fs-1 text-secondary mb-3"></i>
                                                <div class="fw-bold fs-4 mb-2">Material sin archivo</div>
                                                <div class="text-muted">No tiene enlace o archivo registrado.</div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="study-full-caption">
                                            <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 align-items-lg-center">
                                                <div>
                                                    <div class="fw-bold fs-5"><?= h($m['titulo'] ?? ('Material de estudio '.($i+1))) ?></div>
                                                    <?php if(!empty($m['descripcion'])): ?><div class="small text-muted mt-1" style="white-space:pre-line"><?= h($m['descripcion']) ?></div><?php endif; ?>
                                                </div>
                                                <span class="study-count-pill"><i class="bi bi-easel"></i>Diapositiva <?= $i+1 ?> de <?= count($materialesActuales) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="study-carousel-nav study-modal-nav">
                            <button class="btn btn-outline-primary btn-round" type="button" data-bs-target="#carouselMaterialEstudioGrande" data-bs-slide="prev">
                                <i class="bi bi-chevron-left me-1"></i>Anterior
                            </button>
                            <div class="nav-center">
                                <strong>Vista grande</strong><br>Usa Anterior y Siguiente para pasar el material.
                            </div>
                            <button class="btn btn-primary btn-round" type="button" data-bs-target="#carouselMaterialEstudioGrande" data-bs-slide="next">
                                Siguiente<i class="bi bi-chevron-right ms-1"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if(esFormularioDigital($asignacionActual) && (!empty($slidesActuales) || !empty($imagenesIntroActuales))): ?>
        <div class="modal fade modal-intro-full" id="modalIntroGrande" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-fullscreen">
                <div class="modal-content">
                    <div class="modal-header px-4">
                        <div>
                            <div class="small text-white-50 fw-bold text-uppercase">Portada visual del formulario</div>
                            <h5 class="modal-title mb-0"><i class="bi bi-images me-2 text-warning"></i><?= h($asignacionActual['nombre'] ?? 'Formulario digital') ?></h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body p-3 p-lg-4">
                        <?php if(!empty($imagenesIntroActuales)): ?>
                            <div id="carouselIntroGrande" class="carousel slide" data-bs-ride="false">
                                <div class="carousel-indicators">
                                    <?php foreach($imagenesIntroActuales as $i=>$m): ?><button type="button" data-bs-target="#carouselIntroGrande" data-bs-slide-to="<?= $i ?>" class="<?= $i===0?'active':'' ?>" <?= $i===0?'aria-current="true"':'' ?> aria-label="Diapositiva <?= $i+1 ?>"></button><?php endforeach; ?>
                                </div>
                                <div class="carousel-inner">
                                    <?php foreach($imagenesIntroActuales as $i=>$m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); ?>
                                        <div class="carousel-item <?= $i===0?'active':'' ?>">
                                            <img src="<?= h($url) ?>" class="intro-img-full" alt="<?= h($m['titulo'] ?? 'Diapositiva') ?>">
                                            <div class="intro-caption-full">
                                                <div class="fw-bold fs-5"><?= h($m['titulo'] ?? ('Diapositiva '.($i+1))) ?></div>
                                                <?php if(!empty($m['descripcion'])): ?><div class="small text-white-50"><?= nl2br(h($m['descripcion'])) ?></div><?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="carousel-control-prev" type="button" data-bs-target="#carouselIntroGrande" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Anterior</span></button>
                                <button class="carousel-control-next" type="button" data-bs-target="#carouselIntroGrande" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Siguiente</span></button>
                            </div>
                        <?php elseif(!empty($slidesActuales)): ?>
                            <div id="carouselIntroTextoGrande" class="carousel slide" data-bs-ride="false">
                                <div class="carousel-inner">
                                    <?php foreach($slidesActuales as $i=>$s): ?>
                                        <div class="carousel-item <?= $i===0?'active':'' ?>">
                                            <div class="intro-slide intro-slide-full <?= h(temaSlideClase((string)($s['tema'] ?? 'primary'))) ?>">
                                                <div class="small fw-bold text-uppercase opacity-75 mb-2"><i class="bi bi-<?= h($s['icono'] ?: 'clipboard2-pulse') ?> me-1"></i>Introducción del formulario</div>
                                                <h1 class="fw-bold mb-3"><?= h($s['titulo'] ?? '') ?></h1>
                                                <?php if(!empty($s['subtitulo'])): ?><div class="h3 mb-3"><?= h($s['subtitulo']) ?></div><?php endif; ?>
                                                <?php if(!empty($s['descripcion'])): ?><div class="fs-5 lh-lg"><?= nl2br(h($s['descripcion'])) ?></div><?php endif; ?>
                                                <div class="mt-4 small opacity-75">Diapositiva <?= $i+1 ?> de <?= count($slidesActuales) ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="carousel-control-prev" type="button" data-bs-target="#carouselIntroTextoGrande" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Anterior</span></button>
                                <button class="carousel-control-next" type="button" data-bs-target="#carouselIntroTextoGrande" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Siguiente</span></button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <div class="row g-3 mb-3">
            <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Pendientes</div><div class="kpi-val text-warning"><?= (int)$kpi['pendiente'] ?></div></div></div></div>
            <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">En proceso</div><div class="kpi-val text-primary"><?= (int)$kpi['en_proceso'] ?></div></div></div></div>
            <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Finalizadas</div><div class="kpi-val text-success"><?= (int)$kpi['finalizada'] ?></div></div></div></div>
            <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Vencidas</div><div class="kpi-val text-danger"><?= (int)$kpi['vencida'] ?></div></div></div></div>
        </div>

        <div class="card card-pro mb-3"><div class="card-body p-3"><form method="GET" class="row g-2 align-items-end"><div class="col-lg-5"><label class="form-label">Buscar</label><input name="q" class="form-control rounded-3" value="<?= h($q) ?>" placeholder="Código, nombre o descripción"></div><div class="col-lg-3"><label class="form-label">Estado</label><select name="estado" class="form-select rounded-3"><option value="">Todos</option><?php foreach(['pendiente'=>'Pendiente','en_proceso'=>'En proceso','finalizada'=>'Finalizada','vencida'=>'Vencida'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= $filtroEstado===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div><div class="col-lg-2 d-grid"><button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Filtrar</button></div><div class="col-lg-2 d-grid"><a href="AcreditacionMisPautas.php" class="btn btn-outline-secondary btn-round">Limpiar</a></div></form></div></div>

        <?php if(empty($asignaciones)): ?>
            <div class="card card-pro"><div class="card-body p-5 text-center text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                <h5 class="fw-bold text-dark mb-2">No se encontraron pautas asignadas para este usuario.</h5>
                <p class="mb-3">Revisa que estés ingresando con el mismo usuario/correo al que fue enviada la asignación.</p>
                <?php if(esAdminSesionMisPautas() && !$verTodasAsignaciones): ?>
                    <a href="AcreditacionMisPautas.php?ver_todas=1" class="btn btn-outline-primary btn-round"><i class="bi bi-shield-check me-1"></i>Ver todas las asignaciones para revisar</a>
                <?php endif; ?>
            </div></div>
        <?php else: ?>
            <div class="d-grid gap-3">
            <?php foreach($asignaciones as $a): $estado=(string)($a['estado']??'pendiente'); $finalizada=$estado==='finalizada' || ($a['estado_aplicacion']??'')==='finalizada'; $matProg=progresoListadoMaterial($a); $pruebaProg=progresoListadoPrueba($a); $faseProg=faseListadoPauta($a,$matProg,$pruebaProg); ?>
                <div class="pauta-card">
                    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-2 mb-2"><span class="pauta-code"><i class="bi bi-hash"></i><?= h($a['codigo'] ?? 'S/C') ?></span><?= badgeEstado($estado) ?><span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h(textoTipoAsignacion((string)($a['tipo_asignacion'] ?? $a['modalidad_asignacion'] ?? 'responsable_aplica'))) ?></span><?php if(!empty($a['bloqueada_por_version'])): ?><span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-lock-fill me-1"></i>Bloqueada</span><?php endif; ?></div>
                            <h2 class="h6 fw-bold mb-1"><?= h($a['nombre'] ?? '') ?></h2>
                            <div class="small text-muted mb-2"><?= h($a['descripcion'] ?? '') ?></div>
                            <div class="d-flex flex-wrap gap-2"><span class="meta-pill"><i class="bi bi-question-square"></i><?= (int)($a['total_items'] ?? 0) ?> pregunta(s)</span><span class="meta-pill"><i class="bi bi-folder2-open"></i><?= (int)($a['total_materiales'] ?? 0) ?> material(es)</span><span class="meta-pill"><i class="bi bi-calendar"></i>Inicio <?= h(fechaChile($a['fecha_inicio'] ?? null)) ?></span><span class="meta-pill"><i class="bi bi-calendar-check"></i>Límite <?= h(fechaChile($a['fecha_limite'] ?? null)) ?></span><?php if(($a['porcentaje_cumplimiento'] ?? null)!==null): ?><span class="meta-pill"><i class="bi bi-graph-up"></i><?= h(number_format((float)$a['porcentaje_cumplimiento'],1,',','.')) ?>%</span><?php endif; ?></div>
                            <div class="course-progress-card">
                                <div class="course-progress-head">
                                    <div class="course-progress-title"><i class="bi bi-activity me-1 text-primary"></i>Progreso actual</div>
                                    <span class="course-step-chip <?= h($faseProg[1]) ?>"><i class="bi <?= h($faseProg[2]) ?>"></i><?= h($faseProg[0]) ?></span>
                                </div>
                                <div class="course-progress-grid">
                                    <?php if(esPautaConMaterialYPrueba($a)): ?>
                                    <div class="course-progress-item">
                                        <div class="course-progress-top"><span><i class="bi bi-collection-play me-1 text-primary"></i>Material</span><strong><?= h(number_format((float)$matProg['porcentaje'],0,',','.')) ?>%</strong></div>
                                        <div class="course-progress-track"><span style="width:<?= h((string)$matProg['porcentaje']) ?>%"></span></div>
                                        <div class="course-progress-muted"><?= h($matProg['detalle']) ?><?php if(!empty($a['material_estudio_visto_at'])): ?> · Completado <?= h(fechaChile($a['material_estudio_visto_at'])) ?><?php endif; ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="course-progress-item">
                                        <div class="course-progress-top"><span><i class="bi bi-ui-checks-grid me-1 text-success"></i><?= esPautaConMaterialYPrueba($a) ? 'Prueba' : 'Respuestas' ?></span><strong><?= h(number_format((float)$pruebaProg['porcentaje'],0,',','.')) ?>%</strong></div>
                                        <div class="course-progress-track"><span style="width:<?= h((string)$pruebaProg['porcentaje']) ?>%"></span></div>
                                        <div class="course-progress-muted"><?= h($pruebaProg['detalle']) ?></div>
                                    </div>
                                </div>
                            </div>
                            <?php if(!empty($a['instrucciones'])): ?><div class="alert alert-light border rounded-4 small mt-3 mb-0"><strong>Instrucciones:</strong> <?= nl2br(h($a['instrucciones'])) ?></div><?php endif; ?>
                        </div>
                        <div class="d-grid gap-2 align-self-lg-start d-mobile-grid" style="min-width:230px">
                            <a class="btn <?= $finalizada?'btn-outline-success':'btn-success' ?> btn-round" href="AcreditacionMisPautas.php?asignacion_id=<?= (int)$a['id'] ?><?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-pencil-square me-1"></i><?= $finalizada?'Ver respuesta':'Abrir / responder' ?></a>
                            <?php if($finalizada && esPautaConMaterialYPrueba($a)): ?><button type="button" class="btn btn-warning btn-round btn-pdf-directo" data-pdf-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$a['id'] ?>&pdf=1&certificado=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-award me-1"></i>Certificado</button><?php endif; ?>
                            <?php if($finalizada): ?><button type="button" class="btn btn-outline-danger btn-round btn-pdf-directo" data-pdf-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$a['id'] ?>&pdf=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF pauta</button><?php endif; ?>
                            <?php if($finalizada && !empty($a['fecha_cierre'])): ?><div class="small text-muted text-center">Cerrada: <?= h(fechaChile($a['fecha_cierre'])) ?></div><?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('show.bs.modal', function(ev){
    if(!ev.target) return;
    function activeIndex(car){
        if(!car) return 0;
        const items = Array.from(car.querySelectorAll('.carousel-item'));
        return Math.max(0, items.findIndex(i=>i.classList.contains('active')));
    }
    if(ev.target.id === 'modalIntroGrande'){
        const smallImgCarousel = document.getElementById('carouselIntroFormulario');
        const bigImgCarousel = document.getElementById('carouselIntroGrande');
        const smallTxtCarousel = document.getElementById('carouselIntroTexto');
        const bigTxtCarousel = document.getElementById('carouselIntroTextoGrande');
        const idx = smallImgCarousel ? activeIndex(smallImgCarousel) : activeIndex(smallTxtCarousel);
        const target = bigImgCarousel || bigTxtCarousel;
        if(target && window.bootstrap){ bootstrap.Carousel.getOrCreateInstance(target, {interval:false, ride:false}).to(idx); }
        return;
    }
    if(ev.target.id === 'modalMaterialEstudioGrande'){
        const smallStudyCarousel = document.getElementById('carouselMaterialEstudio');
        const bigStudyCarousel = document.getElementById('carouselMaterialEstudioGrande');
        const idx = activeIndex(smallStudyCarousel);
        if(bigStudyCarousel && window.bootstrap){ bootstrap.Carousel.getOrCreateInstance(bigStudyCarousel, {interval:false, ride:false}).to(idx); }
    }
});
</script>
<script>
function abrirIframeOculto(url, tipo){
    let frame = document.getElementById('iframe_accion_directa_pauta');
    if(!frame){
        frame = document.createElement('iframe');
        frame.id = 'iframe_accion_directa_pauta';
        frame.name = 'iframe_accion_directa_pauta';
        frame.style.position = 'fixed';
        frame.style.right = '0';
        frame.style.bottom = '0';
        frame.style.width = '1px';
        frame.style.height = '1px';
        frame.style.opacity = '0';
        frame.style.pointerEvents = 'none';
        frame.style.border = '0';
        document.body.appendChild(frame);
    }
    if(tipo === 'pdf' && window.Swal){
        Swal.fire({
            title:'Preparando PDF',
            text:'Se iniciará la descarga automáticamente.',
            icon:'info',
            timer:1400,
            showConfirmButton:false
        });
    }
    frame.src = url + (url.includes('?') ? '&' : '?') + '_t=' + Date.now();
}
document.addEventListener('click', function(e){
    const btnPrint = e.target.closest('.btn-imprimir-directo');
    if(btnPrint){
        e.preventDefault();
        abrirIframeOculto(btnPrint.dataset.printUrl, 'print');
        return;
    }
    const btnPdf = e.target.closest('.btn-pdf-directo');
    if(btnPdf){
        e.preventDefault();
        abrirIframeOculto(btnPdf.dataset.pdfUrl, 'pdf');
    }
});
</script>


<script>
(function(){
    const requiereMaterial = <?= $esPautaMaterialPrueba ? 'true' : 'false' ?>;
    const soloLectura = <?= $soloLectura ? 'true' : 'false' ?>;
    if(!requiereMaterial || soloLectura) return;

    const asignacionId = <?= $asignacionActual ? (int)$asignacionActual['id'] : 0 ?>;
    const totalSlides = <?= (int)count($materialesActuales) ?>;
    const initialVisited = <?= json_encode($materialProgresoActual['vistos'] ?? [], JSON_UNESCAPED_UNICODE) ?>;
    const initialComplete = <?= !empty($materialProgresoActual['completo']) ? 'true' : 'false' ?>;

    const hidden = document.getElementById('material_estudiado');
    const gate = document.getElementById('materialGate');
    const gateText = document.getElementById('materialGateText');
    const btn = document.getElementById('btnConfirmarMaterial');
    const btnFinalizar = document.getElementById('btnFinalizar');
    const btnGuardar = document.getElementById('btnGuardarAvance');
    const btnEnviar = document.getElementById('btnEnviarPregunta');
    const blocks = Array.from(document.querySelectorAll('.bloque-prueba-pauta'));
    const progressText = document.getElementById('studyProgressText');
    const progressBar = document.getElementById('studyProgressBar');
    const saveStatus = document.getElementById('studySaveStatus');
    const dots = Array.from(document.querySelectorAll('[data-study-dot]'));
    const carousel = document.getElementById('carouselMaterialEstudio');
    const carouselBig = document.getElementById('carouselMaterialEstudioGrande');

    let visited = new Set((initialVisited || []).map(v=>parseInt(v,10)).filter(v=>Number.isInteger(v) && v>=0 && v<totalSlides));
    let currentIndex = 0;
    let saveTimer = null;

    function csrf(){ return document.querySelector('input[name="csrf_token"]')?.value || ''; }
    function isComplete(){ return totalSlides <= 0 || visited.size >= totalSlides || initialComplete; }
    function pct(){ return totalSlides ? Math.round((visited.size / totalSlides) * 100) : 100; }
    function setSaveStatus(text, ok=false){
        if(!saveStatus) return;
        saveStatus.classList.toggle('ok', !!ok);
        saveStatus.innerHTML = ok ? '<i class="bi bi-cloud-check me-1"></i>' + text : '<i class="bi bi-cloud-arrow-up me-1"></i>' + text;
    }
    function setUnlocked(ok){
        if(hidden) hidden.value = ok ? '1' : '0';
        blocks.forEach(block=>{
            block.classList.toggle('prueba-bloqueada', !ok);
            block.querySelectorAll('input, textarea, select, button').forEach(el=>{
                if(el.type === 'hidden') return;
                el.disabled = !ok;
            });
        });
        [btnFinalizar, btnGuardar, btnEnviar].forEach(el=>{ if(el) el.disabled = !ok; });
        if(gate){ gate.classList.toggle('ok', ok); }
        if(gateText){
            gateText.textContent = ok
                ? 'Material de estudio completado y guardado. Ya puedes responder la prueba.'
                : 'El avance se guarda automáticamente. Revisa todas las diapositivas para habilitar la prueba.';
        }
        if(btn){
            btn.disabled = !ok;
            btn.classList.toggle('btn-success', ok);
            btn.classList.toggle('btn-secondary', !ok);
            btn.classList.toggle('btn-primary', false);
            btn.innerHTML = ok
                ? '<i class="bi bi-check2-circle me-1"></i>Material completo, comenzar prueba'
                : '<i class="bi bi-lock me-1"></i>Debes revisar todas las diapositivas';
        }
    }
    function updateProgress(){
        const complete = isComplete();
        const porcentaje = complete ? 100 : pct();
        if(progressText) progressText.textContent = (complete ? totalSlides : visited.size) + ' de ' + totalSlides + ' diapositiva(s) revisada(s)';
        if(progressBar) progressBar.style.width = porcentaje + '%';
        dots.forEach(dot=>{
            const idx = parseInt(dot.dataset.studyDot || '0',10);
            dot.classList.toggle('done', complete || visited.has(idx));
            dot.classList.toggle('current', idx === currentIndex);
        });
        setUnlocked(complete);
    }
    async function saveProgress(index){
        if(totalSlides <= 0 || asignacionId <= 0) return;
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(async ()=>{
            try{
                setSaveStatus('Guardando avance...', false);
                const fd = new FormData();
                fd.set('csrf_token', csrf());
                fd.set('asignacion_id', String(asignacionId));
                fd.set('accion', 'guardar_progreso_material');
                fd.set('slide_index', String(index));
                fd.set('vistos_json', JSON.stringify(Array.from(visited).sort((a,b)=>a-b)));
                const res = await fetch(window.location.href, {method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'}});
                const data = await res.json().catch(()=>null);
                if(!res.ok || !data || !data.ok) throw new Error((data && data.msg) ? data.msg : 'No se pudo guardar el avance.');
                visited = new Set((data.vistos || []).map(v=>parseInt(v,10)).filter(v=>Number.isInteger(v) && v>=0 && v<totalSlides));
                updateProgress();
                setSaveStatus(data.completo ? 'Material completo guardado' : 'Avance guardado', true);
            }catch(err){
                setSaveStatus('No se pudo guardar avance', false);
                console.error(err);
            }
        }, 250);
    }
    function markSlide(index, persist=true){
        if(totalSlides <= 0) return;
        index = parseInt(index,10);
        if(!Number.isInteger(index) || index < 0 || index >= totalSlides) index = 0;
        currentIndex = index;
        visited.add(index);
        updateProgress();
        if(persist) saveProgress(index);
    }
    function activeIndex(car){
        if(!car) return 0;
        const items = Array.from(car.querySelectorAll('.carousel-item'));
        return Math.max(0, items.findIndex(i=>i.classList.contains('active')));
    }

    carousel?.addEventListener('slid.bs.carousel', ev=>markSlide(typeof ev.to === 'number' ? ev.to : activeIndex(carousel), true));
    carouselBig?.addEventListener('slid.bs.carousel', ev=>markSlide(typeof ev.to === 'number' ? ev.to : activeIndex(carouselBig), true));

    updateProgress();
    setTimeout(()=>markSlide(activeIndex(carousel), !visited.has(activeIndex(carousel))), 600);

    btn?.addEventListener('click', function(){
        if(!isComplete()) return;
        setUnlocked(true);
        setTimeout(()=>document.querySelector('.bloque-prueba-pauta')?.scrollIntoView({behavior:'smooth', block:'start'}), 120);
    });

    window.validarMaterialEstudioObligatorio = function(){
        if(hidden && hidden.value === '1') return true;
        if(window.Swal) Swal.fire('Material de estudio pendiente','Debes revisar todas las diapositivas. El avance queda guardado automáticamente y al completar se habilita la prueba.','warning').then(()=>gate?.scrollIntoView({behavior:'smooth',block:'center'}));
        else alert('Debes revisar todas las diapositivas antes de comenzar la prueba.');
        return false;
    };
})();
</script>

<script>
(function(){
    const form = document.getElementById('formResponderPauta');
    const questions = Array.from(document.querySelectorAll('.wizard-question'));
    const qButtons = Array.from(document.querySelectorAll('.qnav-btn'));
    const summaryRows = Array.from(document.querySelectorAll('.answer-summary-row'));
    const btnPrev = document.getElementById('btnWizardPrev');
    const btnNext = document.getElementById('btnWizardNext');
    const btnSend = document.getElementById('btnEnviarPregunta');
    const counter = document.getElementById('wizardCounter');
    const statusText = document.getElementById('wizardStatusText');
    const progressBar = document.getElementById('wizardProgressBar');
    const answeredCount = document.getElementById('wizardAnsweredCount');
    const percentBox = document.getElementById('wizardPercent');
    const accion = document.getElementById('accionRespuesta');
    let current = 0;
    let saving = false;
    if(!form || !questions.length) return;

    function controls(q){
        return Array.from(q.querySelectorAll('input, textarea, select')).filter(el => el.name && el.type !== 'hidden');
    }
    function valueText(q){
        const partes=[];
        controls(q).forEach(el=>{
            if((el.type==='radio' || el.type==='checkbox')){
                if(el.checked){
                    const label=el.closest('label');
                    partes.push((label ? label.innerText : el.value).trim());
                }
            } else if(el.tagName==='SELECT'){
                const txt=el.options && el.selectedIndex>=0 ? el.options[el.selectedIndex].text : '';
                if((el.value||'').trim()!=='') partes.push((txt||el.value).trim());
            } else if((el.value||'').trim()!=='') {
                partes.push(el.value.trim());
            }
        });
        return partes.join(', ');
    }
    function isAnswered(q){ return valueText(q).trim() !== ''; }
    function isRequired(q){ return q.dataset.qRequired === '1' || controls(q).some(el=>el.required); }
    function validateCurrent(){
        const q=questions[current];
        if(!q) return true;
        if(isRequired(q) && !isAnswered(q)){
            if(window.Swal){ Swal.fire('Respuesta requerida','Completa esta pregunta antes de enviarla.','warning'); }
            else alert('Completa esta pregunta antes de enviarla.');
            const first=controls(q)[0]; if(first) first.focus();
            return false;
        }
        return true;
    }
    function updateSectionVisibility(){
        document.querySelectorAll('.form-section').forEach(sec=>{
            const hasActive = !!sec.querySelector('.wizard-question:not(.is-hidden)');
            sec.classList.toggle('wizard-section-hidden', !hasActive);
            sec.classList.toggle('wizard-section-active', hasActive);
        });
    }
    function showQuestion(i, scroll=true){
        if(i<0 || i>=questions.length) return;
        current=i;
        questions.forEach((q,idx)=>q.classList.toggle('is-hidden', idx!==current));
        qButtons.forEach((b,idx)=>b.classList.toggle('active', idx===current));
        summaryRows.forEach((r,idx)=>r.classList.toggle('active', idx===current));
        updateSectionVisibility();
        refreshStatus();
        if(scroll){
            const card=questions[current].closest('.card-pro') || questions[current];
            setTimeout(()=>card.scrollIntoView({behavior:'smooth',block:'start'}),60);
        }
    }
    function markPending(idx){
        const btn=qButtons[idx];
        const row=summaryRows[idx];
        if(btn && !btn.classList.contains('answered')) btn.classList.toggle('pending', isAnswered(questions[idx]));
        if(row) row.querySelector('.summary-text').textContent = valueText(questions[idx]) || 'Sin respuesta';
        refreshStatus();
    }
    function markAnswered(idx){
        const btn=qButtons[idx];
        const row=summaryRows[idx];
        if(btn){ btn.classList.add('answered'); btn.classList.remove('pending'); }
        if(row){ row.classList.add('answered'); row.querySelector('.summary-text').textContent = valueText(questions[idx]) || 'Respuesta enviada'; }
        refreshStatus();
    }
    function refreshStatus(){
        const total=questions.length;
        const answered=qButtons.filter(b=>b.classList.contains('answered')).length;
        if(counter) counter.textContent = 'Pregunta ' + (current+1) + ' de ' + total;
        if(answeredCount) answeredCount.textContent = answered;
        const pct=total ? Math.round((answered/total)*100) : 0;
        if(percentBox) percentBox.textContent = pct + '%';
        if(progressBar) progressBar.style.width = pct + '%';
        if(statusText){
            statusText.textContent = qButtons[current]?.classList.contains('answered') ? 'Esta respuesta ya fue enviada. Puedes editarla y enviarla nuevamente.' : 'Completa la respuesta y presiona Enviar respuesta.';
        }
        if(btnPrev) btnPrev.disabled = current<=0;
        if(btnNext) btnNext.disabled = current>=total-1;
    }
    async function saveCurrent(){
        if(saving) return;
        if(window.validarMaterialEstudioObligatorio && !window.validarMaterialEstudioObligatorio()) return;
        if(!validateCurrent()) return;
        saving=true;
        const oldHtml = btnSend ? btnSend.innerHTML : '';
        if(btnSend){ btnSend.disabled=true; btnSend.innerHTML='<span class="spinner-border spinner-border-sm me-1"></span>Guardando'; }
        try{
            const fd = new FormData(form);
            fd.set('accion','guardar_respuesta_ajax');
            const res = await fetch(window.location.href, {method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'}});
            let data=null;
            try{ data = await res.json(); }catch(e){ data=null; }
            if(!res.ok || !data || !data.ok) throw new Error((data && data.msg) ? data.msg : 'No se pudo guardar la respuesta.');
            markAnswered(current);
            if(window.Swal){
                Swal.fire({title:'Respuesta enviada', text:'Avance guardado correctamente.', icon:'success', timer:900, showConfirmButton:false});
            }
            const next = qButtons.findIndex((b,idx)=>idx>current && !b.classList.contains('answered'));
            if(next>=0) showQuestion(next);
            else if(current < questions.length-1) showQuestion(current+1);
        }catch(err){
            if(window.Swal) Swal.fire('No se pudo guardar', err.message || 'Intenta nuevamente.', 'error');
            else alert(err.message || 'No se pudo guardar');
        }finally{
            saving=false;
            if(btnSend){ btnSend.disabled=false; btnSend.innerHTML=oldHtml; }
            if(accion) accion.value='guardar_respuesta';
        }
    }
    questions.forEach((q,idx)=>{
        controls(q).forEach(el=>{
            el.addEventListener('change',()=>markPending(idx));
            el.addEventListener('input',()=>markPending(idx));
        });
    });
    qButtons.forEach((b,idx)=>b.addEventListener('click',()=>showQuestion(idx)));
    btnPrev?.addEventListener('click',()=>showQuestion(current-1));
    btnNext?.addEventListener('click',()=>showQuestion(current+1));
    btnSend?.addEventListener('click',saveCurrent);

    window.validarPreguntasObligatoriasWizard = function(){
        for(let i=0;i<questions.length;i++){
            if(isRequired(questions[i]) && !isAnswered(questions[i])){
                showQuestion(i);
                if(window.Swal) Swal.fire('Faltan respuestas obligatorias','Completa la pregunta ' + (i+1) + ' antes de finalizar.','warning');
                else alert('Completa la pregunta ' + (i+1) + ' antes de finalizar.');
                return false;
            }
        }
        return true;
    };

    const firstPending = qButtons.findIndex(b=>!b.classList.contains('answered'));
    showQuestion(firstPending>=0 ? firstPending : 0, false);
})();
</script>

<script>
(function(){
    const shell = document.querySelector('.answer-shell');
    const side  = document.querySelector('.sticky-side');
    if(!shell || !side) return;

    let raf = null;
    const desktopMin = 1101;

    function limpiarPanel(){
        side.classList.remove('side-fixed','side-bottom');
        side.style.position = '';
        side.style.top = '';
        side.style.left = '';
        side.style.right = '';
        side.style.width = '';
        side.style.maxHeight = '';
        side.style.overflowY = '';
    }

    function medirAncho(){
        if(!side.classList.contains('side-fixed') && !side.classList.contains('side-bottom')){
            const w = side.getBoundingClientRect().width;
            if(w > 0) side.dataset.stickyWidth = String(w);
        }
        return parseFloat(side.dataset.stickyWidth || '360') || 360;
    }

    function offsetSuperior(){
        const posibles = [
            document.querySelector('.navbar.fixed-top'),
            document.querySelector('.topbar'),
            document.querySelector('.app-header'),
            document.querySelector('header')
        ].filter(Boolean);
        let alto = 0;
        posibles.forEach(el => {
            const r = el.getBoundingClientRect();
            if(r.height > 0 && r.top <= 5) alto = Math.max(alto, r.height);
        });
        
        return Math.max(88, Math.ceil(alto + 18));
    }

    function actualizarPanel(){
        raf = null;
        if(window.innerWidth < desktopMin){ limpiarPanel(); return; }

        const top = offsetSuperior();
        const margenInferior = 20;
        const maxHeight = Math.max(260, window.innerHeight - top - margenInferior);

        
        const estabaFlotando = side.classList.contains('side-fixed') || side.classList.contains('side-bottom');
        if(estabaFlotando){
            side.classList.remove('side-fixed','side-bottom');
            side.style.position = '';
            side.style.top = '';
            side.style.left = '';
            side.style.width = '';
        }

        const shellRect = shell.getBoundingClientRect();
        const shellTop = window.scrollY + shellRect.top;
        const shellHeight = shell.offsetHeight;
        const shellBottom = shellTop + shellHeight;
        const sideWidth = medirAncho();
        const left = shellRect.left + shellRect.width - sideWidth;
        const scrollY = window.scrollY;
        const altoVisiblePanel = Math.min(side.scrollHeight, maxHeight);

        
        if(scrollY + top <= shellTop){
            limpiarPanel();
            side.style.maxHeight = maxHeight + 'px';
            side.style.overflowY = 'auto';
            return;
        }

        
        if(scrollY + top + altoVisiblePanel >= shellBottom){
            side.classList.add('side-bottom');
            side.style.top = Math.max(0, shellHeight - altoVisiblePanel) + 'px';
            side.style.left = Math.max(0, shell.offsetWidth - sideWidth) + 'px';
            side.style.width = sideWidth + 'px';
            side.style.maxHeight = maxHeight + 'px';
            side.style.overflowY = 'auto';
            return;
        }

        
        side.classList.add('side-fixed');
        side.style.top = top + 'px';
        side.style.left = left + 'px';
        side.style.width = sideWidth + 'px';
        side.style.maxHeight = maxHeight + 'px';
        side.style.overflowY = 'auto';
    }

    function solicitarActualizacion(){
        if(raf) return;
        raf = window.requestAnimationFrame(actualizarPanel);
    }

    window.addEventListener('scroll', solicitarActualizacion, {passive:true});
    window.addEventListener('resize', function(){ limpiarPanel(); solicitarActualizacion(); });
    window.addEventListener('load', solicitarActualizacion);
    setTimeout(solicitarActualizacion, 250);
    setTimeout(solicitarActualizacion, 1000);
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
(function(){
    const canvas=document.getElementById('firmaCanvas');
    const hidden=document.getElementById('firma_base64');
    const requiereFirmaCierre = <?= $requiereFirmaCierre ? 'true' : 'false' ?>;
    let firmado=false, dibujando=false, last=null;
    function resizeCanvas(){
        if(!canvas) return;
        const rect=canvas.getBoundingClientRect();
        const ratio=window.devicePixelRatio || 1;
        const tmp=document.createElement('canvas');
        tmp.width=canvas.width; tmp.height=canvas.height;
        const tctx=tmp.getContext('2d'); if(tctx) tctx.drawImage(canvas,0,0);
        canvas.width=Math.max(600, Math.floor(rect.width*ratio));
        canvas.height=Math.floor(180*ratio);
        const ctx=canvas.getContext('2d');
        ctx.fillStyle='#ffffff'; ctx.fillRect(0,0,canvas.width,canvas.height);
        ctx.lineWidth=2.5*ratio; ctx.lineCap='round'; ctx.lineJoin='round'; ctx.strokeStyle='#111827';
        if(firmado && tmp.width>0) ctx.drawImage(tmp,0,0,canvas.width,canvas.height);
    }
    function pos(e){
        const rect=canvas.getBoundingClientRect();
        const ratioX=canvas.width/rect.width;
        const ratioY=canvas.height/rect.height;
        return {x:(e.clientX-rect.left)*ratioX,y:(e.clientY-rect.top)*ratioY};
    }
    function updateHidden(){ if(hidden && canvas) hidden.value=canvas.toDataURL('image/png'); }
    if(canvas){
        setTimeout(resizeCanvas,150); window.addEventListener('resize',resizeCanvas);
        canvas.addEventListener('pointerdown',e=>{dibujando=true; firmado=true; last=pos(e); canvas.setPointerCapture(e.pointerId);});
        canvas.addEventListener('pointermove',e=>{if(!dibujando) return; const p=pos(e); const ctx=canvas.getContext('2d'); ctx.beginPath(); ctx.moveTo(last.x,last.y); ctx.lineTo(p.x,p.y); ctx.stroke(); last=p; updateHidden();});
        canvas.addEventListener('pointerup',e=>{dibujando=false; updateHidden();});
        canvas.addEventListener('pointerleave',()=>{dibujando=false;});
    }
    document.getElementById('btnLimpiarFirma')?.addEventListener('click',()=>{ firmado=false; if(hidden) hidden.value=''; resizeCanvas(); });
    document.getElementById('btnFinalizar')?.addEventListener('click', function(){
        if(window.validarMaterialEstudioObligatorio && !window.validarMaterialEstudioObligatorio()) return;
        if(window.validarPreguntasObligatoriasWizard && !window.validarPreguntasObligatoriasWizard()) return;
        if(requiereFirmaCierre && canvas && (!hidden || !hidden.value)){
            Swal.fire('Falta firma','Antes de finalizar debes firmar digitalmente, porque el Diseñador dejó la firma como obligatoria.','warning').then(()=>document.getElementById('bloqueFirmaPauta')?.scrollIntoView({behavior:'smooth',block:'center'}));
            return;
        }
        Swal.fire({
            title: requiereFirmaCierre ? '¿Finalizar y firmar?' : '¿Finalizar respuesta?',
            html: requiereFirmaCierre
                ? 'Al finalizar, la respuesta quedará <strong>cerrada</strong> y firmada digitalmente.'
                : 'Al finalizar, la respuesta quedará <strong>cerrada</strong>. La firma digital no fue exigida en el Diseñador.',
            icon:'question',
            showCancelButton:true,
            confirmButtonText: requiereFirmaCierre ? 'Sí, finalizar y firmar' : 'Sí, finalizar',
            cancelButtonText:'Cancelar',
            confirmButtonColor:'#198754'
        }).then(r=>{
            if(r.isConfirmed){
                if(requiereFirmaCierre) updateHidden();
                document.getElementById('accionRespuesta').value='finalizar_respuesta';
                document.getElementById('formResponderPauta').submit();
            }
        });
    });
})();
</script>
</body>
</html>
