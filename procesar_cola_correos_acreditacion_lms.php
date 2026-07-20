<?php




require_once __DIR__ . '/DB/conexion.php';
$dbAcreditacion = $conn_acreditacion ?? null;
if (!$dbAcreditacion instanceof mysqli) { die("Sin conexión acreditación\n"); }
function enviarMailSimple(string $to, string $subject, string $html): bool {
    $headers=[];
    $headers[]='MIME-Version: 1.0';
    $headers[]='Content-type: text/html; charset=UTF-8';
    $headers[]='From: Acreditación APS <no-reply@cormupa.cl>';
    return @mail($to, '=?UTF-8?B?'.base64_encode($subject).'?=', $html, implode("\r\n", $headers));
}
$res=$dbAcreditacion->query("SELECT * FROM acreditacion_correos_cola WHERE estado='pendiente' AND intentos < 5 ORDER BY id ASC LIMIT 50");
$ok=0; $err=0;
if($res){while($m=$res->fetch_assoc()){
    $id=(int)$m['id']; $to=(string)$m['destinatario_email']; $subject=(string)$m['asunto']; $html=(string)$m['cuerpo_html'];
    $sent=enviarMailSimple($to,$subject,$html);
    if($sent){$stmt=$dbAcreditacion->prepare("UPDATE acreditacion_correos_cola SET estado='enviado', enviado_at=NOW(), intentos=intentos+1 WHERE id=?"); $ok++;}
    else {$stmt=$dbAcreditacion->prepare("UPDATE acreditacion_correos_cola SET estado='error', ultimo_error='No fue posible enviar con mail()', intentos=intentos+1 WHERE id=?"); $err++;}
    if($stmt){$stmt->bind_param('i',$id);$stmt->execute();$stmt->close();}
}}
echo "Correos enviados: {$ok} | errores: {$err}\n";
