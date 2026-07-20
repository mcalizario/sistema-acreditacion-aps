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
        'lms_individual'=>'LMS individual',
        'lms_masivo'=>'LMS masivo',
        'autoaplicada'=>'Autoaplicada',
        'curso_induccion'=>'Curso / inducción'
    ][$t] ?? 'Asignación';
}
function textoModalidad(string $m): string {
    return [
        'observacion_responsable'=>'Observación',
        'responsable_aplica'=>'Responsable aplica',
        'autoaplicada'=>'Autoaplicada',
        'lms_induccion'=>'Material / inducción',
        'curso'=>'Curso',
        'curso_induccion'=>'Curso / inducción'
    ][$m] ?? 'Pauta digital';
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
    $alters=[
        ['acreditacion_observacion_asignaciones','usuario_destinatario_id',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN usuario_destinatario_id INT NULL AFTER asignado_a_usuario_id"],
        ['acreditacion_observacion_asignaciones','tipo_asignacion',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN tipo_asignacion ENUM('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica' AFTER punto_verificacion_id"],
        ['acreditacion_observacion_asignaciones','requiere_respuesta_personal',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0 AFTER usuario_destinatario_id"],
        ['acreditacion_observacion_asignaciones','finalizada_at',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN finalizada_at DATETIME NULL AFTER recordatorio_vencimiento_at"],
        ['acreditacion_observacion_aplicaciones','porcentaje_cumplimiento',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN porcentaje_cumplimiento DECIMAL(7,2) NULL AFTER fecha_cierre"],
        ['acreditacion_observacion_aplicaciones','puntaje_obtenido',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN puntaje_obtenido DECIMAL(7,2) NULL AFTER porcentaje_cumplimiento"],
        ['acreditacion_observacion_aplicaciones','cumple',"ALTER TABLE acreditacion_observacion_aplicaciones ADD COLUMN cumple TINYINT(1) NULL AFTER puntaje_obtenido"],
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




function guardarRespuestaPauta(mysqli $db, int $usuarioId, array $asignacion, array $items, bool $finalizar): int {
    $asignacionId=(int)$asignacion['id'];
    $instrumentoId=(int)$asignacion['instrumento_id'];
    if($asignacionId<=0 || $instrumentoId<=0) throw new Exception('Asignación inválida.');
    if(($asignacion['estado'] ?? '') === 'finalizada') throw new Exception('Esta pauta ya está finalizada y no puede modificarse.');
    if(!empty($asignacion['bloqueada_por_version'])) throw new Exception('Esta pauta corresponde a una versión bloqueada. Solicita una nueva asignación de la versión vigente.');

    $aplicacion=obtenerAplicacionAsignacion($db,$asignacionId);
    $estadoApp=$finalizar?'finalizada':'en_proceso';
    $fechaAhora=date('Y-m-d H:i:s');
    $firmaBase64=limpiar($_POST['firma_base64'] ?? '');
    $firmaNombre=limpiar($_POST['firma_nombre'] ?? ('Usuario '.$usuarioId));
    if($finalizar){
        $firmaAnterior=trim((string)($aplicacion['firma_base64'] ?? ''));
        if($firmaBase64==='' && $firmaAnterior===''){
            throw new Exception('Antes de finalizar debes firmar digitalmente la pauta.');
        }
        if($firmaBase64!=='' && !preg_match('/^data:image\/(png|jpeg);base64,/i',$firmaBase64)){
            throw new Exception('La firma digital no tiene un formato válido. Limpia la firma e inténtalo nuevamente.');
        }
        if($firmaBase64==='') $firmaBase64=$firmaAnterior;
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
    ];
    if($finalizar){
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

    $porcentaje = $totalMax > 0 ? round(($totalPuntaje / $totalMax) * 100, 2) : ($totalEvaluables>0 ? round(($totalCumple/$totalEvaluables)*100,2) : 0);
    $umbral = decimalValor($asignacion['umbral_porcentaje'] ?? $asignacion['puntaje_aprobacion'] ?? 75, 75);
    $cumple = $finalizar ? ($porcentaje >= $umbral ? 1 : 0) : null;

    actualizarFlexible($db,'acreditacion_observacion_aplicaciones',[
        'porcentaje_cumplimiento'=>$porcentaje,
        'puntaje_obtenido'=>$totalPuntaje,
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
$aplicacionActual=$asignacionActual?obtenerAplicacionAsignacion($dbAcreditacion,$asignacionId):null;
$respuestasActuales=$aplicacionActual?obtenerRespuestasAplicacion($dbAcreditacion,(int)$aplicacionActual['id']):[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    $accion=limpiar($_POST['accion'] ?? '');
    if(!validarCsrf()){
        $mensaje_error='Token de seguridad inválido. Recarga la página.';
    } else {
        try{
            if($accion==='guardar_respuesta' || $accion==='finalizar_respuesta'){
                if(!$asignacionActual) throw new Exception('No se encontró la asignación o no pertenece a tu usuario.');
                if(empty($itemsActuales)) throw new Exception('Esta pauta no tiene preguntas configuradas. Solicita revisar el contenido de la pauta.');
                $finalizar=$accion==='finalizar_respuesta';
                $aplicacionId=guardarRespuestaPauta($dbAcreditacion,$usuarioId,$asignacionActual,$itemsActuales,$finalizar);
                header('Location: AcreditacionMisPautas.php?asignacion_id='.$asignacionId.'&ok='.($finalizar?'finalizada':'guardada'));
                exit();
            }
        } catch(Exception $e){ $mensaje_error=$e->getMessage(); }
    }
}
if(isset($_GET['ok'])){
    $mensaje_exito=[
        'guardada'=>'Respuesta guardada como avance. Puedes seguir completándola más tarde.',
        'finalizada'=>'Pauta finalizada correctamente. La respuesta quedó cerrada.',
    ][limpiar($_GET['ok'])] ?? 'Operación realizada.';
    if($asignacionId>0){
        $asignacionActual=obtenerAsignacionUsuario($dbAcreditacion,$asignacionId,$usuarioId);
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
    $sql="SELECT a.*, i.codigo, i.nombre, i.descripcion, i.tipo_instrumento, i.modalidad_pauta, i.tiempo_estimado_minutos, i.puntaje_aprobacion, i.umbral_porcentaje,
                 i.requiere_rut_paciente, i.requiere_firma, i.bloqueada_por_version,
                 COALESCE(it.total_items,0) total_items,
                 COALESCE(mat.total_materiales,0) total_materiales,
                 app.id aplicacion_id, {$appEstadoSql}, {$appPorcentajeSql}, {$appCumpleSql}, {$appFechaCierreSql}
          FROM acreditacion_observacion_asignaciones a
          INNER JOIN acreditacion_observacion_instrumentos i ON i.id=a.instrumento_id
          LEFT JOIN (SELECT instrumento_id, COUNT(*) total_items FROM acreditacion_observacion_items WHERE activo=1 GROUP BY instrumento_id) it ON it.instrumento_id=i.id
          LEFT JOIN (SELECT instrumento_id, COUNT(*) total_materiales FROM acreditacion_lms_materiales WHERE activo=1 GROUP BY instrumento_id) mat ON mat.instrumento_id=i.id
          LEFT JOIN (
             SELECT ap1.* FROM acreditacion_observacion_aplicaciones ap1
             INNER JOIN (SELECT asignacion_id, MAX(id) max_id FROM acreditacion_observacion_aplicaciones WHERE asignacion_id IS NOT NULL GROUP BY asignacion_id) ult ON ult.max_id=ap1.id
          ) app ON app.asignacion_id=a.id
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
function resultadoPautaTexto(?array $aplicacionActual, ?array $asignacionActual): string {
    if(!$aplicacionActual || (($aplicacionActual['estado'] ?? '') !== 'finalizada')) return 'EN PROCESO';
    return ((int)($aplicacionActual['cumple'] ?? 0) === 1) ? 'LOGRADO' : 'NO LOGRADO';
}
function resultadoPautaClase(?array $aplicacionActual): string {
    if(!$aplicacionActual || (($aplicacionActual['estado'] ?? '') !== 'finalizada')) return 'res-warn';
    return ((int)($aplicacionActual['cumple'] ?? 0) === 1) ? 'res-ok' : 'res-bad';
}
function logoApsSrc(bool $paraPdf=false): string {
    




    static $logoDataUri = null;
    if($logoDataUri !== null) return $logoDataUri;

    $posibles = [
        __DIR__ . '/img/LogoCorp.png',
        __DIR__ . '/img/logoAPS.png',
        __DIR__ . '/img/LogoAPS.png',
        __DIR__ . '/img/logoCorp.png',
        __DIR__ . '/img/logo_corp.png',
    ];

    foreach($posibles as $local){
        if(is_file($local) && is_readable($local)){
            $bin = @file_get_contents($local);
            if($bin !== false && $bin !== ''){
                $ext = strtolower(pathinfo($local, PATHINFO_EXTENSION));
                $mime = 'image/png';
                if($ext === 'jpg' || $ext === 'jpeg') $mime = 'image/jpeg';
                elseif($ext === 'webp') $mime = 'image/webp';
                elseif($ext === 'gif') $mime = 'image/gif';
                elseif($ext === 'svg') $mime = 'image/svg+xml';
                $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($bin);
                return $logoDataUri;
            }
        }
    }

     
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="90" viewBox="0 0 220 90"><rect width="220" height="90" rx="14" fill="#ffffff"/><text x="110" y="36" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="24" font-weight="800" fill="#003e7a">APS</text><text x="110" y="60" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="14" font-weight="700" fill="#0f172a">CORMUPA</text></svg>';
    $logoDataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);
    return $logoDataUri;
}
function renderPautaImprimible(array $asignacionActual, ?array $aplicacionActual, array $itemsActuales, array $respuestasActuales, string $usuarioNombre, bool $paraPdf=false): string {
    $resultado=resultadoPautaTexto($aplicacionActual,$asignacionActual);
    $resClass=resultadoPautaClase($aplicacionActual);
    $porcentaje=$aplicacionActual ? number_format((float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0),1,',','.') : '0,0';
    $umbral=number_format((float)($asignacionActual['umbral_porcentaje'] ?? $asignacionActual['puntaje_aprobacion'] ?? 75),1,',','.');
    ob_start();
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?= h(($asignacionActual['codigo'] ?? 'PAUTA').' - '.$resultado) ?></title>
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;background:#eef2f7;color:#111827}.page{max-width:980px;margin:18px auto;background:#fff;border:1px solid #dbe4ef;border-radius:18px;overflow:hidden}.head{display:flex;gap:18px;align-items:center;background:#003e7a;color:#fff;padding:22px 28px;border-bottom:5px solid #ffcc00}.head img{width:82px;background:#fff;border-radius:14px;padding:8px}.head h1{font-size:22px;margin:0}.head p{margin:4px 0 0;color:#dbeafe;font-size:13px}.body{padding:24px 28px}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:16px 0}.box{border:1px solid #dbe4ef;border-radius:12px;padding:10px;background:#f8fafc}.box small{display:block;color:#64748b;font-weight:bold;text-transform:uppercase;font-size:10px;letter-spacing:.06em}.box strong{font-size:14px}.result{border-radius:14px;padding:16px 18px;margin:18px 0;border:2px solid #dbe4ef}.res-ok{background:#f0fdf4;border-color:#22c55e;color:#14532d}.res-bad{background:#fff1f2;border-color:#ef4444;color:#7f1d1d}.res-warn{background:#fffbeb;border-color:#f59e0b;color:#78350f}.result .big{font-size:26px;font-weight:900}.table{width:100%;border-collapse:collapse;margin-top:12px}.table th{background:#f1f5f9;color:#334155;font-size:11px;text-transform:uppercase;text-align:left}.table th,.table td{border:1px solid #dbe4ef;padding:9px;vertical-align:top;font-size:12px}.obs{border:1px solid #dbe4ef;background:#f8fafc;border-radius:12px;padding:12px;margin-top:14px;min-height:45px}.firma{margin-top:22px;display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:end}.firma-box{border:1px solid #dbe4ef;border-radius:12px;padding:12px;min-height:120px;text-align:center;background:#fff}.firma-box img{max-width:100%;max-height:95px}.linea{border-top:1px solid #111827;margin-top:18px;padding-top:6px;font-size:12px}.acciones{max-width:980px;margin:16px auto;text-align:right}.btn{display:inline-block;background:#0b5ed7;color:#fff;text-decoration:none;border-radius:10px;padding:10px 14px;margin-left:6px;font-weight:bold}.btn2{background:#475569}@media print{body{background:#fff}.page{margin:0;border:0;border-radius:0}.acciones{display:none}.body{padding:18px}.head{border-radius:0}.grid{grid-template-columns:repeat(4,1fr)}@page{size:A4;margin:12mm}}
</style>
</head>
<body>
<div class="acciones"><a href="#" onclick="window.print();return false" class="btn">Imprimir / Guardar PDF</a><a href="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>" class="btn btn2">Volver</a></div>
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
        <h3 style="margin:20px 0 8px">Observación general</h3>
        <div class="obs"><?= nl2br(h($aplicacionActual['observacion_general'] ?? 'Sin observaciones.')) ?></div>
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
if($asignacionActual && !empty($_GET['imprimir'])){
    echo renderPautaImprimible($asignacionActual,$aplicacionActual,$itemsActuales,$respuestasActuales,$usuarioNombre,false);
    exit();
}
if($asignacionActual && !empty($_GET['pdf'])){
    $htmlPdf=renderPautaImprimible($asignacionActual,$aplicacionActual,$itemsActuales,$respuestasActuales,$usuarioNombre,true);
    $autoload=__DIR__ . '/vendor/autoload.php';
    if(file_exists($autoload)) require_once $autoload;
    if(class_exists('Dompdf\Dompdf')){
        $dompdf=new Dompdf\Dompdf(['isRemoteEnabled'=>true,'isHtml5ParserEnabled'=>true]);
        $dompdf->loadHtml($htmlPdf,'UTF-8');
        $dompdf->setPaper('A4','portrait');
        $dompdf->render();
        $nombre='Pauta_'.$asignacionActual['codigo'].'_'.resultadoPautaTexto($aplicacionActual,$asignacionActual).'.pdf';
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
body{background:var(--bg);color:var(--navy)}.page-shell{padding:1rem 1.1rem 2rem}.card-pro{background:#fff;border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}.hero{border-top:5px solid var(--yellow);overflow:hidden}.hero-band{background:linear-gradient(135deg,#003e7a,#0b5ed7);color:#fff;border-radius:18px;padding:1.15rem}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.08rem;color:#64748b;font-weight:900}.hero .section-label{color:#dbeafe}.btn-round{border-radius:13px}.kpi-val{font-size:1.65rem;font-weight:950;line-height:1}.pauta-card{border:1px solid #dbe4ef;border-radius:18px;background:#fff;box-shadow:0 8px 18px rgba(15,23,42,.045);padding:1rem;transition:.15s}.pauta-card:hover{transform:translateY(-1px);box-shadow:0 12px 24px rgba(15,23,42,.08)}.pauta-code{display:inline-flex;align-items:center;gap:.35rem;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:999px;padding:.25rem .6rem;font-size:.74rem;font-weight:900}.meta-pill{display:inline-flex;align-items:center;gap:.28rem;padding:.3rem .6rem;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0;color:#334155;font-size:.74rem;font-weight:800;white-space:nowrap}.answer-shell{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:1rem}.question-card{border:1px solid #dbe4ef;background:#fff;border-radius:18px;padding:1rem}.question-number{width:32px;height:32px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:#eff6ff;color:#1d4ed8;font-weight:950}.material-card{border:1px solid #fde68a;background:linear-gradient(135deg,#fffbeb,#fff);border-radius:18px;padding:.85rem}.sticky-side{position:sticky;top:1rem}.form-label{font-size:.75rem;font-weight:900;color:#26364f}.readonly-cover{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:.9rem}.result-box{border:1px solid #bbf7d0;background:#f0fdf4;border-radius:18px;padding:1rem}.danger-box{border:1px solid #fecaca;background:#fff1f2;color:#991b1b;border-radius:16px;padding:.9rem}.video-preview{width:100%;max-height:260px;border-radius:14px;background:#0f172a}.img-preview{max-width:100%;border-radius:14px;border:1px solid #e2e8f0}.option-line{border:1px solid #e2e8f0;border-radius:14px;padding:.6rem .75rem;background:#fff;margin:.4rem 0}.option-line:hover{background:#f8fafc}.signature-pad{border:2px dashed #cbd5e1;border-radius:16px;background:#fff;min-height:180px;touch-action:none;width:100%}.signature-preview{max-width:100%;max-height:110px;border:1px solid #e2e8f0;border-radius:12px;background:#fff}.resultado-badge{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.35rem .7rem;font-weight:900;font-size:.78rem}.resultado-logrado{background:#dcfce7;color:#166534;border:1px solid #86efac}.resultado-no{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}.resultado-proceso{background:#fef3c7;color:#92400e;border:1px solid #fde68a}@media(max-width:1100px){.answer-shell{grid-template-columns:1fr}.sticky-side{position:relative;top:auto}}@media(max-width:768px){.page-shell{padding:.65rem}.hero-band{padding:1rem}.pauta-card{padding:.85rem}.meta-pill{white-space:normal}.d-mobile-grid{display:grid!important;grid-template-columns:1fr;gap:.5rem}.d-mobile-grid .btn{width:100%}}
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
        <form method="POST" id="formResponderPauta">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="asignacion_id" value="<?= (int)$asignacionActual['id'] ?>">
            <input type="hidden" name="accion" id="accionRespuesta" value="guardar_respuesta">
            <input type="hidden" name="firma_base64" id="firma_base64" value="">
            <input type="hidden" name="firma_nombre" value="<?= h($usuarioNombre) ?>">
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

                    <div class="card card-pro"><div class="card-body p-3 p-lg-4"><h5 class="fw-bold mb-3"><i class="bi bi-question-square me-1 text-primary"></i>Preguntas de la pauta</h5>
                        <?php if(empty($itemsActuales)): ?>
                            <div class="text-center text-muted border rounded-4 p-4 bg-light"><i class="bi bi-inbox fs-2 d-block mb-2"></i>Esta pauta aún no tiene preguntas configuradas.</div>
                        <?php else: ?>
                            <div class="d-grid gap-3">
                            <?php foreach($itemsActuales as $idx=>$it): $itemId=(int)$it['id']; $tipoResp=(string)($it['tipo_respuesta']??'cumple_no_cumple'); $tipoLms=(string)($it['tipo_pregunta_lms']??'ninguna'); $oldText=respuestaAnteriorTexto($respuestasActuales,$itemId); ?>
                                <div class="question-card">
                                    <div class="d-flex gap-3 align-items-start">
                                        <span class="question-number"><?= $idx+1 ?></span>
                                        <div class="flex-grow-1">
                                            <div class="fw-bold mb-1"><?= nl2br(h($it['criterio'] ?? '')) ?></div>
                                            <?php if(!empty($it['ayuda'])): ?><div class="small text-muted mb-2"><?= nl2br(h($it['ayuda'])) ?></div><?php endif; ?>
                                            <?php if($tipoLms==='opcion_unica' || $tipoLms==='verdadero_falso'): ?>
                                                <?php foreach($it['opciones'] as $op): $opId=(int)$op['id']; ?>
                                                    <label class="option-line d-flex gap-2 align-items-start"><input type="radio" name="respuesta_<?= $itemId ?>" value="<?= $opId ?>" <?= opcionSeleccionada($respuestasActuales,$itemId,$opId)?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> <span><?= h($op['texto_opcion'] ?? '') ?></span></label>
                                                <?php endforeach; ?>
                                            <?php elseif($tipoLms==='opcion_multiple'): ?>
                                                <?php foreach($it['opciones'] as $op): $opId=(int)$op['id']; ?>
                                                    <label class="option-line d-flex gap-2 align-items-start"><input type="checkbox" name="respuesta_<?= $itemId ?>[]" value="<?= $opId ?>" <?= opcionSeleccionada($respuestasActuales,$itemId,$opId)?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> <span><?= h($op['texto_opcion'] ?? '') ?></span></label>
                                                <?php endforeach; ?>
                                            <?php elseif($tipoLms==='texto_libre'): ?>
                                                <textarea name="respuesta_<?= $itemId ?>" class="form-control rounded-3" rows="3" placeholder="Escribe tu respuesta" <?= $soloLectura?'readonly':'' ?>><?= h($oldText) ?></textarea>
                                            <?php elseif($tipoResp==='si_no'): ?>
                                                <div class="d-flex flex-wrap gap-2"><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="si" <?= $oldText==='si'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> Sí</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no" <?= $oldText==='no'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No</label></div>
                                            <?php elseif($tipoResp==='valor_numerico'): ?>
                                                <input type="number" step="0.01" name="respuesta_<?= $itemId ?>" class="form-control rounded-3" value="<?= h($oldText) ?>" <?= $soloLectura?'readonly':'' ?>>
                                            <?php else: ?>
                                                <div class="d-flex flex-wrap gap-2"><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="cumple" <?= $oldText==='cumple'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> Cumple</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no_cumple" <?= $oldText==='no_cumple'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No cumple</label><label class="option-line"><input type="radio" name="respuesta_<?= $itemId ?>" value="no_aplica" <?= $oldText==='no_aplica'?'checked':'' ?> <?= $soloLectura?'disabled':'' ?>> No aplica</label></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div></div>

                    <div class="card card-pro"><div class="card-body p-3"><label class="form-label">Observación general</label><textarea name="observacion_general" class="form-control rounded-3" rows="3" placeholder="Observaciones, comentarios o respaldo adicional..." <?= $soloLectura?'readonly':'' ?>><?= h($aplicacionActual['observacion_general'] ?? '') ?></textarea></div></div>

                    <div class="card card-pro" id="bloqueFirmaPauta"><div class="card-body p-3 p-lg-4">
                        <h5 class="fw-bold mb-2"><i class="bi bi-pen me-1 text-primary"></i>Firma digital de cierre</h5>
                        <div class="small text-muted mb-3">Al finalizar, la pauta quedará cerrada y la firma se guardará como respaldo de la respuesta.</div>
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
                </div>

                <aside class="sticky-side">
                    <div class="card card-pro mb-3"><div class="card-body p-3">
                        <h6 class="fw-bold mb-3"><i class="bi bi-graph-up-arrow me-1 text-success"></i>Estado de respuesta</h6>
                        <?php if($aplicacionActual): ?>
                            <div class="<?= ($aplicacionActual['estado']??'')==='finalizada'?'result-box':'readonly-cover' ?> mb-2">
                                <div class="small text-muted">Resultado actual</div>
                                <?php $resultadoTxt=resultadoPautaTexto($aplicacionActual,$asignacionActual); $resultadoClase=$resultadoTxt==='LOGRADO'?'resultado-logrado':($resultadoTxt==='NO LOGRADO'?'resultado-no':'resultado-proceso'); ?>
                                <div class="mb-2"><span class="resultado-badge <?= h($resultadoClase) ?>"><i class="bi bi-award"></i><?= h($resultadoTxt) ?></span></div>
                                <div class="h4 fw-bold mb-0"><?= h(number_format((float)($aplicacionActual['porcentaje_cumplimiento'] ?? 0),1,',','.')) ?>%</div>
                                <div class="small">Estado: <strong><?= h($aplicacionActual['estado'] ?? '-') ?></strong></div>
                                <?php if(!empty($aplicacionActual['fecha_cierre'])): ?><div class="small text-muted">Cierre: <?= h(fechaHoraChile($aplicacionActual['fecha_cierre'])) ?></div><?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="readonly-cover mb-2"><div class="small text-muted">Aún no hay respuesta guardada.</div></div>
                        <?php endif; ?>
                        <div class="d-grid gap-2">
                            <?php if($soloLectura): ?>
                                <button type="button" class="btn btn-outline-success btn-round" disabled><i class="bi bi-check-circle me-1"></i>Pauta finalizada</button>
                                <button type="button" class="btn btn-primary btn-round btn-imprimir-directo" data-print-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&imprimir=1&auto_print=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-printer me-1"></i>Imprimir pauta</button>
                                <button type="button" class="btn btn-danger btn-round btn-pdf-directo" data-pdf-url="AcreditacionMisPautas.php?asignacion_id=<?= (int)$asignacionActual['id'] ?>&pdf=1<?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Descargar PDF</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-outline-primary btn-round" onclick="document.getElementById('accionRespuesta').value='guardar_respuesta'"><i class="bi bi-save2 me-1"></i>Guardar avance</button>
                                <button type="button" class="btn btn-success btn-round" id="btnFinalizar"><i class="bi bi-check2-circle me-1"></i>Finalizar pauta</button>
                            <?php endif; ?>
                            <a href="AcreditacionMisPautas.php<?= $verTodasAsignaciones ? '?ver_todas=1' : '' ?>" class="btn btn-outline-secondary btn-round"><i class="bi bi-arrow-left me-1"></i>Volver</a>
                        </div>
                    </div></div>

                    <div class="card card-pro"><div class="card-body p-3">
                        <h6 class="fw-bold mb-3"><i class="bi bi-folder2-open me-1 text-warning"></i>Material de apoyo</h6>
                        <?php if(empty($materialesActuales)): ?>
                            <div class="text-center text-muted border rounded-4 p-3 bg-light small">Sin material de apoyo.</div>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                            <?php foreach($materialesActuales as $m): $url=materialUrlWeb($m['archivo_path'] ?: ($m['url'] ?? '')); $ext=extensionArchivo($url); $tipo=(string)($m['tipo_material']??'archivo'); ?>
                                <div class="material-card">
                                    <div class="fw-bold small mb-1"><?= h($m['titulo'] ?? 'Material') ?></div>
                                    <?php if(!empty($m['descripcion'])): ?><div class="small text-muted mb-2"><?= nl2br(h($m['descripcion'])) ?></div><?php endif; ?>
                                    <?php if($url): ?>
                                        <?php if($tipo==='video' || in_array($ext,['mp4','webm','mov'],true)): ?>
                                            <div class="readonly-cover mb-2 small">
                                                <div class="fw-bold text-warning-emphasis"><i class="bi bi-play-btn me-1"></i>Video de apoyo</div>
                                                <div class="text-muted">El video se abre en una pestaña nueva para evitar pantalla negra o bloqueo dentro del panel.</div>
                                            </div>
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
                    </div></div>
                </aside>
            </div>
        </form>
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
            <?php foreach($asignaciones as $a): $estado=(string)($a['estado']??'pendiente'); $finalizada=$estado==='finalizada' || ($a['estado_aplicacion']??'')==='finalizada'; ?>
                <div class="pauta-card">
                    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-2 mb-2"><span class="pauta-code"><i class="bi bi-hash"></i><?= h($a['codigo'] ?? 'S/C') ?></span><?= badgeEstado($estado) ?><span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h(textoTipoAsignacion((string)($a['tipo_asignacion'] ?? $a['modalidad_asignacion'] ?? 'responsable_aplica'))) ?></span><?php if(!empty($a['bloqueada_por_version'])): ?><span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-lock-fill me-1"></i>Bloqueada</span><?php endif; ?></div>
                            <h2 class="h6 fw-bold mb-1"><?= h($a['nombre'] ?? '') ?></h2>
                            <div class="small text-muted mb-2"><?= h($a['descripcion'] ?? '') ?></div>
                            <div class="d-flex flex-wrap gap-2"><span class="meta-pill"><i class="bi bi-question-square"></i><?= (int)($a['total_items'] ?? 0) ?> pregunta(s)</span><span class="meta-pill"><i class="bi bi-folder2-open"></i><?= (int)($a['total_materiales'] ?? 0) ?> material(es)</span><span class="meta-pill"><i class="bi bi-calendar"></i>Inicio <?= h(fechaChile($a['fecha_inicio'] ?? null)) ?></span><span class="meta-pill"><i class="bi bi-calendar-check"></i>Límite <?= h(fechaChile($a['fecha_limite'] ?? null)) ?></span><?php if(($a['porcentaje_cumplimiento'] ?? null)!==null): ?><span class="meta-pill"><i class="bi bi-graph-up"></i><?= h(number_format((float)$a['porcentaje_cumplimiento'],1,',','.')) ?>%</span><?php endif; ?></div>
                            <?php if(!empty($a['instrucciones'])): ?><div class="alert alert-light border rounded-4 small mt-3 mb-0"><strong>Instrucciones:</strong> <?= nl2br(h($a['instrucciones'])) ?></div><?php endif; ?>
                        </div>
                        <div class="d-grid gap-2 align-self-lg-start d-mobile-grid" style="min-width:230px">
                            <a class="btn <?= $finalizada?'btn-outline-success':'btn-success' ?> btn-round" href="AcreditacionMisPautas.php?asignacion_id=<?= (int)$a['id'] ?><?= $verTodasAsignaciones ? '&ver_todas=1' : '' ?>"><i class="bi bi-pencil-square me-1"></i><?= $finalizada?'Ver respuesta':'Abrir / responder' ?></a>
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
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
(function(){
    const canvas=document.getElementById('firmaCanvas');
    const hidden=document.getElementById('firma_base64');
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
        if(canvas && (!hidden || !hidden.value)){
            Swal.fire('Falta firma','Antes de finalizar debes firmar digitalmente la pauta.','warning').then(()=>document.getElementById('bloqueFirmaPauta')?.scrollIntoView({behavior:'smooth',block:'center'}));
            return;
        }
        Swal.fire({
            title:'¿Finalizar y firmar pauta?',
            html:'Al finalizar, la pauta quedará <strong>cerrada</strong>, firmada digitalmente y disponible para imprimir o descargar en PDF.',
            icon:'question',
            showCancelButton:true,
            confirmButtonText:'Sí, finalizar y firmar',
            cancelButtonText:'Cancelar',
            confirmButtonColor:'#198754'
        }).then(r=>{
            if(r.isConfirmed){
                updateHidden();
                document.getElementById('accionRespuesta').value='finalizar_respuesta';
                document.getElementById('formResponderPauta').submit();
            }
        });
    });
})();
</script>
</body>
</html>
