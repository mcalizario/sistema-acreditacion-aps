<?php





if (PHP_SAPI !== 'cli') {   }
require_once __DIR__ . '/DB/conexion.php';
$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal = $conn ?? null;
if (!$dbAcreditacion instanceof mysqli || !$dbPrincipal instanceof mysqli) { die("Sin conexión a BD\n"); }

function existeTablaCron(mysqli $db, string $tabla): bool { $r=$db->query("SHOW TABLES LIKE '".$db->real_escape_string($tabla)."'"); return $r && $r->num_rows>0; }
function columnasTablaCron(mysqli $db, string $tabla): array { $out=[]; if(!$r=$db->query("SHOW COLUMNS FROM `{$tabla}`"))return $out; while($row=$r->fetch_assoc())$out[]=$row['Field']; return $out; }
function colCron(mysqli $db,string $tabla,array $pos): ?string { $cols=columnasTablaCron($db,$tabla); foreach($pos as $p){if(in_array($p,$cols,true))return $p;} return null; }
function hcron($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function correoValidoCron($c): bool { return filter_var(trim((string)$c), FILTER_VALIDATE_EMAIL)!==false; }
function usuarioCorreoCron(mysqli $db, int $id): array {
    if($id<=0 || !existeTablaCron($db,'usuarios'))return ['nombre'=>'Usuario '.$id,'correo'=>''];
    $idCol=colCron($db,'usuarios',['id_usuario','id','usuario_id']); if(!$idCol)return ['nombre'=>'Usuario '.$id,'correo'=>''];
    $nom=colCron($db,'usuarios',['nombre_completo','nombre','nombres','usuario','username']); $ape=colCron($db,'usuarios',['apellido','apellidos']); $mail=colCron($db,'usuarios',['correo','email','correo_electronico']);
    $expr=$nom?"COALESCE(`{$nom}`,'')":"CAST(`{$idCol}` AS CHAR)"; if($ape)$expr="TRIM(CONCAT_WS(' ',{$expr},COALESCE(`{$ape}`,'')))"; $exprMail=$mail?"COALESCE(`{$mail}`,'')":"''";
    $stmt=$db->prepare("SELECT {$expr} AS nombre, {$exprMail} AS correo FROM usuarios WHERE `{$idCol}`=? LIMIT 1"); if(!$stmt)return ['nombre'=>'Usuario '.$id,'correo'=>''];
    $stmt->bind_param('i',$id); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close(); return ['nombre'=>trim($r['nombre']??'')?:'Usuario '.$id,'correo'=>trim($r['correo']??'')];
}
function htmlCorreoCron(string $titulo,string $contenido): string { return '<div style="font-family:Arial,sans-serif;background:#f4f7fb;padding:22px;color:#0f172a"><div style="max-width:720px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:18px;overflow:hidden"><div style="background:#141a22;color:#fff;padding:18px 22px"><h2 style="margin:0;font-size:20px">'.hcron($titulo).'</h2><p style="margin:4px 0 0;color:#cbd5e1;font-size:13px">Sistema de Acreditación APS</p></div><div style="padding:22px;font-size:14px;line-height:1.55">'.$contenido.'<p style="margin-top:20px"><a href="AcreditacionMisPautasLMS.php" style="background:#0d6efd;color:#fff;text-decoration:none;padding:11px 16px;border-radius:10px;font-weight:700;display:inline-block">Ver mis pautas</a></p><hr style="border:0;border-top:1px solid #e2e8f0;margin:22px 0"><p style="font-size:12px;color:#64748b;margin:0">Correo automático.</p></div></div></div>'; }
function encolarCron(mysqli $db,string $para,string $nombre,string $asunto,string $html,string $tipo,int $uid,int $iid,int $aid): void {
    if(!correoValidoCron($para) || !existeTablaCron($db,'acreditacion_correos_cola'))return;
    $txt=strip_tags(str_replace(['<br>','<br/>','<br />'],"\n",$html));
    $stmt=$db->prepare("INSERT INTO acreditacion_correos_cola (tipo,destinatario_email,destinatario_nombre,asunto,cuerpo_html,cuerpo_texto,usuario_id,instrumento_id,asignacion_id,estado,created_at) VALUES (?,?,?,?,?,?,?,?,?,'pendiente',NOW())");
    if($stmt){$stmt->bind_param('ssssssiii',$tipo,$para,$nombre,$asunto,$html,$txt,$uid,$iid,$aid);$stmt->execute();$stmt->close();}
}

if (!existeTablaCron($dbAcreditacion,'acreditacion_observacion_asignaciones')) { die("No existe tabla asignaciones\n"); }
 
$dbAcreditacion->query("UPDATE acreditacion_observacion_asignaciones SET estado='vencida' WHERE fecha_limite IS NOT NULL AND fecha_limite < CURDATE() AND estado IN ('pendiente','en_proceso')");

$sql="SELECT a.id,a.instrumento_id,a.usuario_destinatario_id,a.asignado_a_usuario_id,a.fecha_limite,a.unidad_evaluada,a.recordatorio_vencimiento_at,
             i.nombre,i.codigo,i.dias_aviso_vencimiento,i.notificar_vencimiento,i.modalidad_pauta
      FROM acreditacion_observacion_asignaciones a
      INNER JOIN acreditacion_observacion_instrumentos i ON i.id=a.instrumento_id
      WHERE a.fecha_limite IS NOT NULL
        AND a.estado IN ('pendiente','en_proceso','vencida')
        AND COALESCE(i.notificar_vencimiento,1)=1
        AND (a.recordatorio_vencimiento_at IS NULL OR DATE(a.recordatorio_vencimiento_at) < CURDATE())
        AND a.fecha_limite <= DATE_ADD(CURDATE(), INTERVAL COALESCE(i.dias_aviso_vencimiento,3) DAY)
      LIMIT 300";
$res=$dbAcreditacion->query($sql); $count=0;
if($res){ while($a=$res->fetch_assoc()){
    $uid=(int)($a['usuario_destinatario_id'] ?: $a['asignado_a_usuario_id']);
    $u=usuarioCorreoCron($dbPrincipal,$uid); if(!correoValidoCron($u['correo'])) continue;
    $vence=date('d-m-Y', strtotime($a['fecha_limite']));
    $contenido='<p>Estimado/a <strong>'.hcron($u['nombre']).'</strong>,</p><p>Le recordamos que tiene una pauta/curso pendiente próximo a vencer.</p><ul><li><strong>Pauta:</strong> '.hcron($a['codigo'].' · '.$a['nombre']).'</li><li><strong>Fecha límite:</strong> '.hcron($vence).'</li>'.(!empty($a['unidad_evaluada'])?'<li><strong>Unidad:</strong> '.hcron($a['unidad_evaluada']).'</li>':'').'</ul>';
    encolarCron($dbAcreditacion,$u['correo'],$u['nombre'],'Recordatorio de vencimiento - Acreditación APS',htmlCorreoCron('Recordatorio de vencimiento',$contenido),'vencimiento_pauta',$uid,(int)$a['instrumento_id'],(int)$a['id']);
    $stmt=$dbAcreditacion->prepare("UPDATE acreditacion_observacion_asignaciones SET recordatorio_vencimiento_at=NOW() WHERE id=?"); if($stmt){$id=(int)$a['id'];$stmt->bind_param('i',$id);$stmt->execute();$stmt->close();}
    $count++;
}}
echo "Alertas encoladas: {$count}\n";
