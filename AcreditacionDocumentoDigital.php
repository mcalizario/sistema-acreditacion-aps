<?php









if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;

if (!$dbAcreditacion instanceof mysqli) { die('Error: no se encontró $conn_acreditacion.'); }
if (!$dbPrincipal instanceof mysqli) { die('Error: no se encontró $conn.'); }
if (!isset($_SESSION['id_usuario'])) { header('Location: index.php'); exit(); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

$SELF_FILE = basename(__FILE__);

const DOC_PDF_DIR = 'uploads/acreditacion/documentos_digitales/pdf_final';
const DOC_ANEXO_DIR = 'uploads/acreditacion/documentos_digitales/anexos';
const DOC_MAX_FILE = 31457280;

 
 
const DOC_LOGO_PRINCIPAL = 'img/LogoCorp.png';
 
const DOC_LOGO_SECUNDARIO = 'img/logoAPS.png';

$TIPOS_DOCUMENTO = [
    'protocolo'=>'Protocolo',
    'procedimiento'=>'Procedimiento',
    'instructivo'=>'Instructivo',
    'manual'=>'Manual',
    'plan'=>'Plan',
    'informe'=>'Informe',
    'acta'=>'Acta',
    'pauta'=>'Pauta institucional',
    'indicador'=>'Indicador',
    'otro'=>'Otro'
];

if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle): bool {
        return $needle === '' || strpos((string)$haystack, (string)$needle) !== false;
    }
}

$ESTADOS_DOCUMENTO = [
    'borrador'=>'Borrador',
    'en_revision'=>'En revisión',
    'observado'=>'Observado',
    'corregido'=>'Corregido',
    'revisado'=>'Revisado',
    'en_aprobacion'=>'En aprobación',
    'aprobado'=>'Aprobado',
    'vigente'=>'Vigente',
    'obsoleto'=>'Obsoleto',
    'anulado'=>'Anulado'
];




function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function limpiar($v): string { return trim((string)$v); }
function entero($v, int $d=0): int { return is_numeric($v) ? (int)$v : $d; }
function validarCsrf(): bool { return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']); }
function bindParams(mysqli_stmt $stmt, string $types, array $params): bool { if ($types==='') return true; $refs=[]; foreach($params as $k=>$v){$refs[$k]=&$params[$k];} return $stmt->bind_param($types, ...$refs); }
function existeTabla(mysqli $db, string $tabla): bool { if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla)) return false; $t=$db->real_escape_string($tabla); $r=$db->query("SHOW TABLES LIKE '{$t}'"); return $r && $r->num_rows>0; }
function columnasTabla(mysqli $db, string $tabla): array { if(!existeTabla($db,$tabla)) return []; $out=[]; if($r=$db->query("SHOW COLUMNS FROM `{$tabla}`")){while($x=$r->fetch_assoc()){$out[]=$x['Field'];}} return $out; }
function existeColumna(mysqli $db, string $tabla, string $col): bool { return in_array($col, columnasTabla($db,$tabla), true); }
function columnaDisponible(mysqli $db, string $tabla, array $cols): ?string { $actual=columnasTabla($db,$tabla); foreach($cols as $c){ if(in_array($c,$actual,true)) return $c; } return null; }
function fechaChile(?string $f): string { if(!$f || $f==='0000-00-00' || $f==='0000-00-00 00:00:00') return '-'; $t=strtotime($f); return $t?date('d-m-Y H:i',$t):'-'; }
function fechaCorta(?string $f): string { if(!$f || $f==='0000-00-00') return '-'; $t=strtotime($f); return $t?date('d-m-Y',$t):'-'; }
function fechaInput(?string $f): string { if(!$f || $f==='0000-00-00') return ''; $t=strtotime($f); return $t?date('Y-m-d',$t):''; }
function cortar($txt, int $n=120): string { $txt=trim((string)$txt); if($txt==='') return ''; return function_exists('mb_strimwidth') ? mb_strimwidth($txt,0,$n,'...','UTF-8') : (strlen($txt)>$n?substr($txt,0,$n-3).'...':$txt); }
function textoElementoCorto($txt, int $n=90): string { $txt=trim((string)$txt); if($txt==='') return ''; $pos=function_exists('mb_strpos') ? mb_strpos($txt, ':', 0, 'UTF-8') : strpos($txt, ':'); if($pos!==false){ $txt=function_exists('mb_substr') ? mb_substr($txt, $pos+1, null, 'UTF-8') : substr($txt, $pos+1); $txt=trim($txt); } return cortar($txt,$n); }
function textoElementoCompleto(array $e): string { return trim((string)($e['codigo'] ?? 'EM')).' · '.trim((string)($e['descripcion'] ?? '')); }
function normalizarCodigo(string $txt): string { $txt=strtoupper(trim($txt)); $txt=str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü',' ','/','.',',',':',';','(',')','_'],['A','E','I','O','U','N','U','-','-','-','-','-','-','','','-'],$txt); $txt=preg_replace('/[^A-Z0-9\-]/','',$txt); $txt=preg_replace('/-+/','-',$txt); return trim($txt,'-'); }
function quitarAcentosCodigo(string $txt): string { return str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü','á','é','í','ó','ú','ñ','ü'],['A','E','I','O','U','N','U','a','e','i','o','u','n','u'],$txt); }
function inicialesCodigoDesdeTexto(string $txt, int $minLargo=1, int $max=14): string {
    $txt = quitarAcentosCodigo($txt);
    $txt = preg_replace('/[^A-Za-z0-9]+/u', ' ', $txt);
    $palabras = preg_split('/\s+/', trim((string)$txt));
    $out = '';
    foreach($palabras as $palabra){
        $palabra = trim($palabra);
        if($palabra === '') continue;
        if(strlen($palabra) >= $minLargo){
            $out .= strtoupper(substr($palabra,0,1));
            if(strlen($out) >= $max) break;
        }
    }
    return $out;
}
function codigoTipoDocumentoAuto(string $tipo): string {
    $map = [
        'protocolo'=>'PRO', 'procedimiento'=>'PROC', 'instructivo'=>'INS', 'manual'=>'MAN',
        'plan'=>'PLAN', 'informe'=>'INF', 'acta'=>'ACT', 'pauta'=>'PAU', 'indicador'=>'IND', 'otro'=>'OTR'
    ];
    $tipo = strtolower(trim($tipo));
    return $map[$tipo] ?? strtoupper(substr(normalizarCodigo($tipo ?: 'DOC'),0,4));
}
function codigoPlantillaAuto(mysqli $db, int $plantillaId): string {
    if($plantillaId <= 0) return 'PB';
    $nombre = '';
    if(existeTabla($db,'acreditacion_documento_plantillas') && ($st=$db->prepare("SELECT nombre FROM acreditacion_documento_plantillas WHERE id=? LIMIT 1"))){
        $st->bind_param('i',$plantillaId);
        $st->execute();
        $row=$st->get_result()->fetch_assoc();
        $st->close();
        $nombre=(string)($row['nombre']??'');
    }
    $ini = inicialesCodigoDesdeTexto($nombre,1,5);
    return $ini ?: 'PL';
}
function codigoCaracteristicaAuto(mysqli $db, int $caracteristicaId): string {
    if($caracteristicaId <= 0) return 'CAR';
    $codigo = '';
    if(existeTabla($db,'acreditacion_caracteristicas') && ($st=$db->prepare("SELECT codigo FROM acreditacion_caracteristicas WHERE id=? LIMIT 1"))){
        $st->bind_param('i',$caracteristicaId);
        $st->execute();
        $row=$st->get_result()->fetch_assoc();
        $st->close();
        $codigo=(string)($row['codigo']??'');
    }
    return normalizarCodigo($codigo ?: 'CAR');
}
function versionCodigoAuto(string $version): string {
    $version = trim($version);
    if($version === '') $version='1';
    $version = preg_replace('/^v/i','',$version);
    $version = preg_replace('/[^0-9A-Za-z]+/','',$version);
    return 'V'.($version ?: '1');
}
function generarCodigoDocumentoAuto(mysqli $db, int $caracteristicaId, int $plantillaId, string $tipo, string $version, string $nombreDocumento): string {
    $car = codigoCaracteristicaAuto($db,$caracteristicaId);
    $pla = codigoPlantillaAuto($db,$plantillaId);
    $tip = codigoTipoDocumentoAuto($tipo);
    $ver = versionCodigoAuto($version);
     
    $nom = inicialesCodigoDesdeTexto($nombreDocumento,6,12);
    if($nom === '') $nom = inicialesCodigoDesdeTexto($nombreDocumento,1,8) ?: 'DOC';
    return normalizarCodigo($car.'-'.$pla.'-'.$tip.'-'.$ver.'-'.$nom);
}
function seguroArchivo(string $name): string { $name=preg_replace('/\s+/','_',trim($name)); $name=str_replace(['á','é','í','ó','ú','ñ','Á','É','Í','Ó','Ú','Ñ'],['a','e','i','o','u','n','A','E','I','O','U','N'],$name); $name=preg_replace('/[^A-Za-z0-9_.-]/','',$name); return $name ?: 'archivo'; }
function dirOk(string $rel): array { $rel=trim($rel,'/'); $abs=__DIR__.'/'.$rel; if(!is_dir($abs) && !mkdir($abs,0775,true) && !is_dir($abs)){ return ['ok'=>false,'rel'=>$rel,'abs'=>$abs,'msg'=>'No se pudo crear directorio: '.$rel]; } return ['ok'=>true,'rel'=>$rel,'abs'=>$abs,'msg'=>'']; }
function logoDocumentoHtml(string $rutaRelativa, string $textoAlternativo = 'APS CORMUPA'): string {
    $rutaRelativa = ltrim(trim($rutaRelativa), '/');
    $rutaAbsoluta = __DIR__ . '/' . $rutaRelativa;

    if (is_file($rutaAbsoluta) && is_readable($rutaAbsoluta)) {
        $ext = strtolower(pathinfo($rutaAbsoluta, PATHINFO_EXTENSION));
        $mime = 'image/png';
        if (function_exists('mime_content_type')) {
            $detectado = mime_content_type($rutaAbsoluta);
            if ($detectado) { $mime = $detectado; }
        } else {
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/png',
            };
        }

        $contenido = file_get_contents($rutaAbsoluta);
        if ($contenido !== false) {
            return '<img src="data:' . h($mime) . ';base64,' . base64_encode($contenido) . '" alt="' . h($textoAlternativo) . '" style="max-width:105px;max-height:74px;object-fit:contain;display:block;margin:0 auto;">';
        }
    }

    return '<div style="font-weight:bold;text-align:center;line-height:1.25;">APS<br>CORMUPA<br><span style="font-size:8px;color:#64748b;">Logo no encontrado</span></div>';
}
function formatearTextoPegadoDocumental(string $html): string {
    $raw = trim((string)$html);
    if ($raw === '') { return ''; }

     
    if (preg_match('/<\s*(p|ul|ol|li|table|h3|h4|strong|b)\b/i', $raw)) {
        return $raw;
    }

     
    $txt = html_entity_decode(strip_tags($raw), ENT_QUOTES, 'UTF-8');
    $txt = str_replace(["\r\n", "\r"], "\n", $txt);
    $txt = preg_replace('/[ \t]+/', ' ', $txt);
    $txt = preg_replace('/\n{2,}/', "\n", $txt);

    $lineas = preg_split('/\n/', $txt);
    $bloques = [];
    $buffer = '';

    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if ($linea === '') { continue; }

         
        $esInicio = preg_match('/^([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñüÜ\/\.\(\)\s\-]{1,80}:)\s*/u', $linea)
            || preg_match('/^\d+[\)\.]\s+/u', $linea)
            || preg_match('/^[-•]\s+/u', $linea);

        if ($esInicio && $buffer !== '') {
            $bloques[] = trim($buffer);
            $buffer = $linea;
        } else {
            $buffer = trim($buffer . ' ' . $linea);
        }
    }
    if ($buffer !== '') { $bloques[] = trim($buffer); }

    $out = '';
    $listaAbierta = false;
    foreach ($bloques as $b) {
        $b = trim($b);
        if ($b === '') { continue; }

        if (preg_match('/^[-•]\s*(.+)$/u', $b, $m)) {
            if (!$listaAbierta) { $out .= '<ul>'; $listaAbierta = true; }
            $out .= '<li>' . h($m[1]) . '</li>';
            continue;
        }

        if ($listaAbierta) { $out .= '</ul>'; $listaAbierta = false; }

        if (preg_match('/^([^:]{2,90}:)\s*(.*)$/u', $b, $m)) {
            $out .= '<p><strong>' . h($m[1]) . '</strong> ' . h($m[2]) . '</p>';
        } else {
            $out .= '<p>' . h($b) . '</p>';
        }
    }
    if ($listaAbierta) { $out .= '</ul>'; }

    return $out !== '' ? $out : '<p>' . h($txt) . '</p>';
}

function limpiarHtml(string $html): string {
    $html = trim((string)$html);
    if ($html === '') { return ''; }

     
    $html = formatearTextoPegadoDocumental($html);

     
    $html = preg_replace('#<\s*(script|style|iframe|object|embed|form|input|button|link|meta|base)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
    $html = preg_replace('#<\s*/?\s*(script|style|iframe|object|embed|form|input|button|link|meta|base)[^>]*>#is', '', $html);

     
    $html = preg_replace('/\s+on\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/is', '', $html);
    $html = preg_replace('/\s+(style|class|id)\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/is', '', $html);
    $html = preg_replace('/(href|src)\s*=\s*([\'\"])\s*javascript:.*?\2/is', '$1="#"', $html);

     
    $permitidas = '<p><br><strong><b><em><i><u><ul><ol><li><table><thead><tbody><tr><th><td><h1><h2><h3><h4><h5><h6><blockquote><hr>';
    $html = strip_tags($html, $permitidas);

     
    if (class_exists('DOMDocument')) {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $allowedAttr = ['td'=>['colspan','rowspan'], 'th'=>['colspan','rowspan']];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if (!$node->hasAttributes()) { continue; }
            $remove = [];
            foreach ($node->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                $tag  = strtolower($node->nodeName);
                if (!isset($allowedAttr[$tag]) || !in_array($name, $allowedAttr[$tag], true)) {
                    $remove[] = $attr->nodeName;
                }
            }
            foreach ($remove as $attrName) { $node->removeAttribute($attrName); }
        }

        $root = $dom->documentElement;
        $out = '';
        if ($root) {
            foreach ($root->childNodes as $child) {
                $out .= $dom->saveHTML($child);
            }
            $html = $out;
        }
    }

    return trim($html);
}
function textoPlano(string $html): string { return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'))); }
function contenidoPlaceholder(string $texto): bool {
    $t = mb_strtolower(trim($texto), 'UTF-8');
    if ($t === '') { return true; }
    $placeholders = [
        'describir el contexto',
        'indicar el objetivo',
        'definir establecimientos',
        'incorporar conceptos',
        'describir responsabilidades',
        'describir el flujo',
        'registrar normas',
        'listar anexos',
        'registrar versiones'
    ];
    foreach ($placeholders as $p) {
        if (str_contains($t, $p)) { return true; }
    }
    return false;
}
function bytesHumanos(int $b): string { if($b<=0)return '0 B'; $u=['B','KB','MB','GB']; $i=0; $v=$b; while($v>=1024 && $i<count($u)-1){$v/=1024;$i++;} return number_format($v,$i?1:0,',','.').' '.$u[$i]; }
function mesNombre(int $m): string { $a=[0=>'Anual / general',1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre']; return $a[$m]??'Mes no válido'; }
function estadoBadge(string $e): string { $m=['borrador'=>['Borrador','secondary','pencil-square'],'en_revision'=>['En revisión','info','send'],'observado'=>['Observado','warning','exclamation-triangle'],'corregido'=>['Corregido','primary','arrow-repeat'],'revisado'=>['Revisado','primary','clipboard-check'],'en_aprobacion'=>['En aprobación','warning','hourglass'],'aprobado'=>['Aprobado','success','check-circle'],'vigente'=>['Vigente','success','shield-check'],'obsoleto'=>['Obsoleto','dark','archive'],'anulado'=>['Anulado','danger','x-octagon']]; $d=$m[$e]??$m['borrador']; return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle"><i class="bi bi-'.$d[2].' me-1"></i>'.h($d[0]).'</span>'; }
function tipoDocLabel(string $t): string { global $TIPOS_DOCUMENTO; return $TIPOS_DOCUMENTO[$t] ?? ucfirst($t); }
function tipoFirmaLabel(string $t): string { return ['elaboro'=>'Elaboró','reviso'=>'Revisó','aprobo'=>'Aprobó','tomo_conocimiento'=>'Toma conocimiento'][$t] ?? $t; }
function iconoDoc(string $t): string {
    return [
        'protocolo'=>'file-medical',
        'procedimiento'=>'file-earmark-check',
        'instructivo'=>'journal-text',
        'manual'=>'book',
        'plan'=>'diagram-3',
        'informe'=>'bar-chart-line',
        'acta'=>'file-earmark-text',
        'pauta'=>'ui-checks-grid',
        'indicador'=>'clipboard-data',
        'otro'=>'file-earmark'
    ][$t] ?? 'file-earmark';
}
function codigoVerificacion(int $id): string { return 'APS-'.date('Y').'-'.str_pad((string)$id,6,'0',STR_PAD_LEFT).'-'.strtoupper(substr(bin2hex(random_bytes(4)),0,8)); }

if (!function_exists('usuarioTienePermiso')) {
    function usuarioTienePermiso($menu_item, $componente = null): bool {
        $mp = $_SESSION['menu_permissions'] ?? [];
        if ($componente !== null) return isset($mp[$menu_item]) && in_array($componente, (array)$mp[$menu_item], true);
        return isset($mp[$menu_item]);
    }
}
function tienePermisoAcreditacion(?string $c=null): bool {
    foreach(['Acreditación','Acreditacion','Acreditación APS','Acreditacion APS','Calidad y Acreditación'] as $m){
        if($c===null && usuarioTienePermiso($m)) return true;
        if($c!==null && usuarioTienePermiso($m,$c)) return true;
    }
    return false;
}
function audDoc(mysqli $db,int $docId,?int $uid,string $accion,string $detalle='',?string $ea=null,?string $en=null): void {
    if(!existeTabla($db,'acreditacion_documento_historial')) return;
    $ip=$_SERVER['REMOTE_ADDR']??''; $ua=substr($_SERVER['HTTP_USER_AGENT']??'',0,255);
    if($st=$db->prepare("INSERT INTO acreditacion_documento_historial (documento_id,usuario_id,accion,detalle,estado_anterior,estado_nuevo,ip_usuario,user_agent,fecha) VALUES (?,?,?,?,?,?,?,?,NOW())")){
        bindParams($st,'iissssss',[$docId,$uid,$accion,$detalle,$ea,$en,$ip,$ua]); $st->execute(); $st->close();
    }
}

function migrarTipoDocumentoIndicador(mysqli $db): array {
    $err = [];
    $enum = "ENUM('protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro') NOT NULL DEFAULT 'procedimiento'";
    foreach (['acreditacion_documento_plantillas','acreditacion_documentos_digitales'] as $tabla) {
        if (existeTabla($db, $tabla) && existeColumna($db, $tabla, 'tipo_documento')) {
            $sql = "ALTER TABLE `$tabla` MODIFY tipo_documento $enum";
            if (!$db->query($sql)) { $err[] = $tabla . ': ' . $db->error; }
        }
    }
    return $err;
}





function asegurarBD(mysqli $db): array {
    $err=[]; $q=[];
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_evaluacion_celdas (
        id INT AUTO_INCREMENT PRIMARY KEY, establecimiento_id INT NOT NULL, caracteristica_id INT NOT NULL, elemento_id INT NOT NULL, punto_verificacion_id INT NOT NULL,
        anio SMALLINT UNSIGNED NOT NULL, mes TINYINT UNSIGNED NOT NULL DEFAULT 0, estado ENUM('pendiente','cumple','no_cumple','no_aplica') NOT NULL DEFAULT 'pendiente',
        observacion TEXT NULL, fecha_evaluacion DATETIME NULL, evaluado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_celda (establecimiento_id,caracteristica_id,elemento_id,punto_verificacion_id,anio,mes), INDEX idx_car (caracteristica_id), INDEX idx_periodo (anio,mes)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_plantillas (
        id INT AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(80) NOT NULL, nombre VARCHAR(180) NOT NULL, descripcion TEXT NULL,
        tipo_documento ENUM('protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro') NOT NULL DEFAULT 'procedimiento',
        estilo_pdf VARCHAR(80) NOT NULL DEFAULT 'institucional', activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_codigo (codigo), INDEX idx_tipo (tipo_documento), INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_plantilla_secciones (
        id INT AUTO_INCREMENT PRIMARY KEY, plantilla_id INT NOT NULL, orden INT NOT NULL DEFAULT 1, codigo_seccion VARCHAR(80) NOT NULL, titulo VARCHAR(180) NOT NULL, contenido_sugerido LONGTEXT NULL,
        obligatorio TINYINT(1) NOT NULL DEFAULT 1, activo TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_p (plantilla_id), UNIQUE KEY uk_p_sec (plantilla_id,codigo_seccion)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documentos_digitales (
        id INT AUTO_INCREMENT PRIMARY KEY, celda_id INT NULL, establecimiento_id INT NOT NULL, caracteristica_id INT NOT NULL, elemento_id INT NULL, punto_verificacion_id INT NULL, plantilla_id INT NULL,
        codigo_documento VARCHAR(80) NULL, nombre_documento VARCHAR(255) NOT NULL, subtitulo VARCHAR(255) NULL,
        tipo_documento ENUM('protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro') NOT NULL DEFAULT 'procedimiento',
        version_documental VARCHAR(30) NOT NULL DEFAULT '1', documento_origen_id INT NULL, es_version_actual TINYINT(1) NOT NULL DEFAULT 1,
        fecha_elaboracion DATE NULL, fecha_proxima_revision DATE NULL, fecha_vigencia_desde DATE NULL, fecha_vigencia_hasta DATE NULL,
        estado ENUM('borrador','en_revision','observado','corregido','revisado','en_aprobacion','aprobado','vigente','obsoleto','anulado') NOT NULL DEFAULT 'borrador',
        bloqueado TINYINT(1) NOT NULL DEFAULT 0, objetivo TEXT NULL, alcance TEXT NULL, contenido_html LONGTEXT NULL, contenido_texto LONGTEXT NULL, observacion_actual TEXT NULL,
        pdf_borrador_ruta VARCHAR(500) NULL, pdf_final_ruta VARCHAR(500) NULL, hash_documento VARCHAR(128) NULL, codigo_verificacion VARCHAR(100) NULL, qr_ruta VARCHAR(500) NULL, evidencia_celda_id INT NULL,
        creado_por INT NULL, actualizado_por INT NULL, enviado_revision_por INT NULL, aprobado_por INT NULL, fecha_envio_revision DATETIME NULL, fecha_aprobacion DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_celda (celda_id), INDEX idx_car (caracteristica_id), INDEX idx_estado (estado), INDEX idx_codigo (codigo_documento)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_secciones (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, orden INT NOT NULL DEFAULT 1, codigo_seccion VARCHAR(80) NULL, titulo VARCHAR(180) NOT NULL,
        contenido_html LONGTEXT NULL, contenido_texto LONGTEXT NULL, obligatorio TINYINT(1) NOT NULL DEFAULT 0, visible TINYINT(1) NOT NULL DEFAULT 1, bloqueado TINYINT(1) NOT NULL DEFAULT 0,
        creado_por INT NULL, actualizado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_doc (documento_id), INDEX idx_orden (orden)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_participantes (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, usuario_id INT NULL, nombre_participante VARCHAR(180) NOT NULL, cargo_participante VARCHAR(180) NULL, correo_participante VARCHAR(180) NULL,
        establecimiento_id INT NULL, rol_documento ENUM('elaborador','revisor','aprobador','lector','toma_conocimiento') NOT NULL DEFAULT 'lector', orden_firma INT NOT NULL DEFAULT 1, obligatorio TINYINT(1) NOT NULL DEFAULT 1,
        estado_participacion ENUM('pendiente','notificado','observado','firmado','rechazado','omitido') NOT NULL DEFAULT 'pendiente', observacion TEXT NULL, fecha_notificacion DATETIME NULL, fecha_accion DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_user (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_firmas (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, participante_id INT NULL, usuario_id INT NOT NULL, nombre_firmante VARCHAR(180) NOT NULL, cargo_firmante VARCHAR(180) NULL, correo_firmante VARCHAR(180) NULL,
        tipo_firma ENUM('elaboro','reviso','aprobo','tomo_conocimiento') NOT NULL, estado_firma ENUM('pendiente','firmado','rechazado','anulado') NOT NULL DEFAULT 'pendiente', observacion TEXT NULL, fecha_firma DATETIME NULL,
        ip_usuario VARCHAR(60) NULL, user_agent VARCHAR(255) NULL, hash_documento_al_firmar VARCHAR(128) NULL, hash_firma VARCHAR(128) NULL, codigo_firma VARCHAR(100) NULL, token_firma_hash VARCHAR(128) NULL, clave_confirmada TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_user (usuario_id), INDEX idx_tipo (tipo_firma)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_observaciones (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, seccion_id INT NULL, observado_por INT NULL, tipo_observacion ENUM('general','contenido','forma','firma','vigencia','anexo','otro') NOT NULL DEFAULT 'general',
        observacion TEXT NOT NULL, respuesta TEXT NULL, estado ENUM('abierta','respondida','resuelta','rechazada','cerrada') NOT NULL DEFAULT 'abierta', fecha_observacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_respuesta DATETIME NULL, respondido_por INT NULL, cerrado_por INT NULL, fecha_cierre DATETIME NULL,
        INDEX idx_doc (documento_id), INDEX idx_estado (estado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_anexos (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, titulo VARCHAR(180) NOT NULL, descripcion TEXT NULL, tipo_anexo ENUM('formulario','imagen','planilla','pdf','word','otro') NOT NULL DEFAULT 'otro',
        nombre_original VARCHAR(255) NULL, nombre_archivo VARCHAR(255) NULL, ruta_archivo VARCHAR(500) NULL, extension VARCHAR(20) NULL, mime_type VARCHAR(150) NULL, peso_archivo INT NULL, orden INT NOT NULL DEFAULT 1, incluido_en_pdf TINYINT(1) NOT NULL DEFAULT 1,
        activo TINYINT(1) NOT NULL DEFAULT 1, subido_por INT NULL, fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_equipo_trabajo (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, nombre VARCHAR(180) NOT NULL, cargo VARCHAR(180) NULL, dependencia VARCHAR(180) NULL,
        orden INT NOT NULL DEFAULT 1, activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_distribucion (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, establecimiento VARCHAR(180) NOT NULL, servicio_unidad VARCHAR(180) NULL, cargo VARCHAR(180) NULL,
        orden INT NOT NULL DEFAULT 1, activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_control_cambios (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, version_documental VARCHAR(30) NOT NULL DEFAULT '1', revisado_por VARCHAR(180) NULL,
        fecha_revision DATE NULL, cambios_ingresados TEXT NULL, orden INT NOT NULL DEFAULT 1, activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_doc (documento_id), INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_historial (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, usuario_id INT NULL, accion VARCHAR(100) NOT NULL, detalle TEXT NULL, estado_anterior VARCHAR(50) NULL, estado_nuevo VARCHAR(50) NULL,
        ip_usuario VARCHAR(60) NULL, user_agent VARCHAR(255) NULL, fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_doc (documento_id), INDEX idx_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_evidencia_vinculo (
        id INT AUTO_INCREMENT PRIMARY KEY, documento_id INT NOT NULL, celda_id INT NOT NULL, evidencia_id INT NULL, tipo_vinculo ENUM('pdf_final','borrador','anexo','respaldo','otro') NOT NULL DEFAULT 'pdf_final',
        observacion TEXT NULL, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uk_doc_celda_tipo (documento_id,celda_id,tipo_vinculo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_documento_establecimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        documento_id INT NOT NULL,
        establecimiento_id INT NOT NULL,
        orden INT NOT NULL DEFAULT 1,
        es_principal TINYINT(1) NOT NULL DEFAULT 0,
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_doc_est (documento_id,establecimiento_id),
        INDEX idx_doc (documento_id),
        INDEX idx_est (establecimiento_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $q[]="CREATE TABLE IF NOT EXISTS acreditacion_elemento_puntos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        elemento_id INT NOT NULL,
        punto_verificacion_id INT NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        creado_por INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_elemento_punto (elemento_id,punto_verificacion_id),
        INDEX idx_elemento (elemento_id),
        INDEX idx_punto (punto_verificacion_id),
        INDEX idx_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    foreach($q as $sql){ if(!$db->query($sql)) $err[]=$db->error; }
    if(existeTabla($db,'acreditacion_elemento_puntos')){
        if(!existeColumna($db,'acreditacion_elemento_puntos','activo')){ if(!$db->query("ALTER TABLE acreditacion_elemento_puntos ADD activo TINYINT(1) NOT NULL DEFAULT 1")) $err[]=$db->error; }
        if(!existeColumna($db,'acreditacion_elemento_puntos','creado_por')){ if(!$db->query("ALTER TABLE acreditacion_elemento_puntos ADD creado_por INT NULL")) $err[]=$db->error; }
        if(!existeColumna($db,'acreditacion_elemento_puntos','created_at')){ if(!$db->query("ALTER TABLE acreditacion_elemento_puntos ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP")) $err[]=$db->error; }
        if(!existeColumna($db,'acreditacion_elemento_puntos','updated_at')){ if(!$db->query("ALTER TABLE acreditacion_elemento_puntos ADD updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP")) $err[]=$db->error; }
    }
    $err = array_merge($err, migrarTipoDocumentoIndicador($db));
    seedPlantillas($db);
    return $err;
}
function seedPlantillas(mysqli $db): void {
    $ps=[
        ['PROCEDIMIENTO_INSTITUCIONAL','Procedimiento institucional','Formato base para procedimientos institucionales de acreditación.','procedimiento'],
        ['PROTOCOLO_INSTITUCIONAL','Protocolo institucional','Formato base para protocolos clínicos o administrativos.','protocolo'],
        ['INFORME_RESULTADOS','Informe de resultados','Formato base para análisis de indicadores y evaluación periódica.','informe'],
        ['ACTA_INSTITUCIONAL','Acta institucional','Formato base para actas, difusión o toma de conocimiento.','acta'],
        ['FICHA_INDICADOR','Ficha de indicador','Formato base para indicadores de acreditación con numerador, denominador, umbral, metodología y responsable.','indicador']
    ];
    foreach($ps as $p){
        if($st=$db->prepare("INSERT INTO acreditacion_documento_plantillas (codigo,nombre,descripcion,tipo_documento,estilo_pdf,activo) VALUES (?,?,?,?, 'institucional',1) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),descripcion=VALUES(descripcion),tipo_documento=VALUES(tipo_documento),activo=1")){
            $st->bind_param('ssss',$p[0],$p[1],$p[2],$p[3]); $st->execute(); $st->close();
        }
    }
    $secciones=[
        ['INTRODUCCION','I. Introducción','Describir el contexto, propósito y necesidad del documento.',1],
        ['OBJETIVO','II. Objetivo general','Indicar el objetivo principal del documento.',1],
        ['ALCANCE','III. Alcance','Definir establecimientos, unidades y funcionarios involucrados.',1],
        ['DEFINICIONES','IV. Definiciones','Incorporar conceptos, siglas y definiciones necesarias.',0],
        ['RESPONSABILIDADES','V. Ámbito de responsabilidad','Describir responsabilidades por cargo o unidad.',1],
        ['PROCEDIMIENTO','VI. Procedimiento','Describir el flujo operativo paso a paso.',1],
        ['INDICADORES','VII. Indicadores / evaluación','Definir indicadores, umbrales y periodicidad si corresponde.',0],
        ['REFERENCIAS','VIII. Referencias','Registrar normas, leyes o documentos de apoyo.',0],
        ['ANEXOS','IX. Anexos','Listar anexos.',0],
        ['REGISTRO_HISTORICO','X. Registro histórico','Registrar versiones, fechas y cambios ingresados.',1]
    ];
    foreach(['PROCEDIMIENTO_INSTITUCIONAL','PROTOCOLO_INSTITUCIONAL','INFORME_RESULTADOS','ACTA_INSTITUCIONAL'] as $cod){
        $pid=0; if($st=$db->prepare("SELECT id FROM acreditacion_documento_plantillas WHERE codigo=? LIMIT 1")){ $st->bind_param('s',$cod); $st->execute(); $r=$st->get_result()->fetch_assoc(); $pid=(int)($r['id']??0); $st->close(); }
        if($pid<=0) continue;
        foreach($secciones as $i=>$s){
            $orden=$i+1; if($st=$db->prepare("INSERT INTO acreditacion_documento_plantilla_secciones (plantilla_id,orden,codigo_seccion,titulo,contenido_sugerido,obligatorio,activo) VALUES (?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE titulo=VALUES(titulo),contenido_sugerido=VALUES(contenido_sugerido),obligatorio=VALUES(obligatorio),activo=1")){
                $st->bind_param('iisssi',$pid,$orden,$s[0],$s[1],$s[2],$s[3]); $st->execute(); $st->close();
            }
        }
    }

    $pid=0;
    if($st=$db->prepare("SELECT id FROM acreditacion_documento_plantillas WHERE codigo='FICHA_INDICADOR' LIMIT 1")){
        $st->execute();
        $r=$st->get_result()->fetch_assoc();
        $pid=(int)($r['id']??0);
        $st->close();
    }

    if($pid>0){
        foreach(seccionesCanonicasIndicador() as $cod=>$s){
            if($st=$db->prepare("INSERT INTO acreditacion_documento_plantilla_secciones (plantilla_id,orden,codigo_seccion,titulo,contenido_sugerido,obligatorio,activo) VALUES (?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE orden=VALUES(orden),titulo=VALUES(titulo),contenido_sugerido=VALUES(contenido_sugerido),obligatorio=VALUES(obligatorio),activo=1")){
                $st->bind_param('iisssi',$pid,$s['orden'],$cod,$s['titulo'],$s['sugerido'],$s['obligatorio']);
                $st->execute();
                $st->close();
            }
        }
    }
}




function establecimientos(mysqli $db): array {
    foreach(['establecimientos','establecimiento','centros_salud','ubicaciones'] as $tabla){
        if(!existeTabla($db,$tabla)) continue;
        $id=columnaDisponible($db,$tabla,['id','id_establecimiento','establecimiento_id','IdEstablecimiento']);
        $nom=columnaDisponible($db,$tabla,['nombre','nombre_establecimiento','establecimiento','descripcion','NombreEstablecimiento']);
        if(!$id||!$nom) continue; $out=[];
        if($r=$db->query("SELECT `$id` id, `$nom` nombre FROM `$tabla` ORDER BY `$nom` ASC")){
            while($x=$r->fetch_assoc()){ if((int)$x['id']>0 && trim($x['nombre'])!=='') $out[]=['id'=>(int)$x['id'],'nombre'=>$x['nombre']]; }
        }
        if($out) return $out;
    }
    return [];
}
function nombreEst(array $ests,int $id): string { foreach($ests as $e){ if((int)$e['id']===$id) return $e['nombre']; } return $id>0?'Establecimiento #'.$id:'Sin establecimiento'; }

function idsEstablecimientosPost(array $data): array {
    $raw=[];
    if(isset($data['establecimiento_ids']) && is_array($data['establecimiento_ids'])) {
        $raw=$data['establecimiento_ids'];
    } elseif(isset($data['establecimiento_id'])) {
        $raw=[$data['establecimiento_id']];
    }
    $ids=[];
    foreach($raw as $v){ $id=entero($v); if($id>0) $ids[$id]=$id; }
    return array_values($ids);
}
function idsEstablecimientosDocumento(mysqli $db,int $docId,int $principal=0): array {
    $ids=[];
    if($docId>0 && existeTabla($db,'acreditacion_documento_establecimientos')){
        if($st=$db->prepare("SELECT establecimiento_id FROM acreditacion_documento_establecimientos WHERE documento_id=? ORDER BY es_principal DESC, orden ASC, id ASC")){
            $st->bind_param('i',$docId);
            $st->execute();
            $r=$st->get_result();
            while($x=$r->fetch_assoc()){ $id=(int)($x['establecimiento_id']??0); if($id>0) $ids[$id]=$id; }
            $st->close();
        }
    }
    if(!$ids && $principal>0) $ids[$principal]=$principal;
    return array_values($ids);
}
function guardarEstablecimientosDocumento(mysqli $db,int $docId,array $ids,int $user=0): void {
    if($docId<=0 || !existeTabla($db,'acreditacion_documento_establecimientos')) return;
    $limpios=[];
    foreach($ids as $v){ $id=entero($v); if($id>0) $limpios[$id]=$id; }
    $limpios=array_values($limpios);
    if($st=$db->prepare("DELETE FROM acreditacion_documento_establecimientos WHERE documento_id=?")){
        $st->bind_param('i',$docId); $st->execute(); $st->close();
    }
    if(!$limpios) return;
    if($st=$db->prepare("INSERT INTO acreditacion_documento_establecimientos (documento_id,establecimiento_id,orden,es_principal,creado_por) VALUES (?,?,?,?,?)")){
        $orden=1;
        foreach($limpios as $estId){ $principal=$orden===1?1:0; $st->bind_param('iiiii',$docId,$estId,$orden,$principal,$user); $st->execute(); $orden++; }
        $st->close();
    }
}
function nombresEstablecimientosDocumento(mysqli $db,int $docId,array $catalogo,int $principal=0): array {
    $ids=idsEstablecimientosDocumento($db,$docId,$principal);
    $out=[];
    foreach($ids as $id){ $out[] = nombreEst($catalogo,(int)$id); }
    return $out;
}
function textoEstablecimientosDocumento(mysqli $db,int $docId,array $catalogo,int $principal=0,bool $html=true): string {
    $nombres=nombresEstablecimientosDocumento($db,$docId,$catalogo,$principal);
    if(!$nombres) $nombres=['Sin establecimiento'];
    $nombres=array_map('h',$nombres);
    return $html ? implode('<br>', $nombres) : implode(', ', $nombres);
}
function caracteristicas(mysqli $db): array {
    if(!existeTabla($db,'acreditacion_caracteristicas')) return [];
    $join=''; $extra="'' ambito_codigo, '' componente_codigo";
    if(existeTabla($db,'acreditacion_componentes')&&existeTabla($db,'acreditacion_ambitos')){ $join="LEFT JOIN acreditacion_componentes co ON co.id=ca.componente_id LEFT JOIN acreditacion_ambitos am ON am.id=co.ambito_id"; $extra="COALESCE(am.codigo,'') ambito_codigo, COALESCE(co.codigo,'') componente_codigo"; }
    $out=[]; if($r=$db->query("SELECT ca.id,ca.codigo,ca.nombre,ca.descripcion,$extra FROM acreditacion_caracteristicas ca $join ORDER BY ambito_codigo,componente_codigo,ca.codigo")){while($x=$r->fetch_assoc())$out[]=$x;} return $out;
}
function elementos(mysqli $db): array { if(!existeTabla($db,'acreditacion_elementos')) return []; $o=existeColumna($db,'acreditacion_elementos','orden_visual')?'orden_visual,id':'id'; $out=[]; if($r=$db->query("SELECT id,caracteristica_id,codigo,descripcion FROM acreditacion_elementos ORDER BY caracteristica_id,$o")){while($x=$r->fetch_assoc())$out[]=$x;} return $out; }
function puntos(mysqli $db): array { if(!existeTabla($db,'acreditacion_puntos_verificacion')) return []; $o=existeColumna($db,'acreditacion_puntos_verificacion','orden_visual')?'orden_visual,id':'id'; $out=[]; if($r=$db->query("SELECT id,caracteristica_id,codigo,nombre FROM acreditacion_puntos_verificacion ORDER BY caracteristica_id,$o")){while($x=$r->fetch_assoc())$out[]=$x;} return $out; }

function tablaRelacionElementoPunto(mysqli $db): ?string {
     
     
    if (existeTabla($db, 'acreditacion_elemento_punto')) { return 'acreditacion_elemento_punto'; }
    if (existeTabla($db, 'acreditacion_elemento_puntos')) { return 'acreditacion_elemento_puntos'; }
    return null;
}
function relacionesElementoPuntos(mysqli $db): array {
    $out=[];
    $tabla = tablaRelacionElementoPunto($db);
    if(!$tabla) return $out;

    $where = '';
    if(existeColumna($db, $tabla, 'activo')) { $where = ' WHERE activo=1 '; }
    $orden = existeColumna($db, $tabla, 'orden_visual') ? ' orden_visual ASC, id ASC ' : ' elemento_id ASC, punto_verificacion_id ASC ';

    if($r=$db->query("SELECT elemento_id,punto_verificacion_id FROM `$tabla` $where ORDER BY $orden")){
        while($x=$r->fetch_assoc()){
            $e=(int)($x['elemento_id']??0); $p=(int)($x['punto_verificacion_id']??0);
            if($e>0 && $p>0){
                if(!isset($out[$e])) $out[$e]=[];
                if(!in_array($p,$out[$e],true)) $out[$e][]=$p;
            }
        }
    }
    return $out;
}
function puntoPerteneceAElemento(mysqli $db,int $elementoId,int $puntoId): bool {
    if($elementoId<=0 || $puntoId<=0) return false;
    $tabla = tablaRelacionElementoPunto($db);
    if(!$tabla) return false;
    $activoSql = existeColumna($db,$tabla,'activo') ? ' AND activo=1 ' : '';
    if($st=$db->prepare("SELECT id FROM `$tabla` WHERE elemento_id=? AND punto_verificacion_id=? $activoSql LIMIT 1")){
        $st->bind_param('ii',$elementoId,$puntoId);
        $st->execute();
        $ok = (bool)$st->get_result()->fetch_assoc();
        $st->close();
        return $ok;
    }
    return false;
}
function crearPuntoVerificacionRapido(mysqli $db,int $caracteristicaId,string $codigo,string $nombre,int $user=0): int {
    if($caracteristicaId<=0 || trim($nombre)==='' || !existeTabla($db,'acreditacion_puntos_verificacion')) return 0;
    $codigo=normalizarCodigo($codigo ?: $nombre);
    $nombre=limpiar($nombre);
    $cols=columnasTabla($db,'acreditacion_puntos_verificacion');
    $orden=1;
    if(in_array('orden_visual',$cols,true)){
        if($r=$db->query("SELECT COALESCE(MAX(orden_visual),0)+1 n FROM acreditacion_puntos_verificacion WHERE caracteristica_id=".(int)$caracteristicaId)){
            $row=$r->fetch_assoc(); $orden=(int)($row['n']??1);
        }
    }
    if(in_array('orden_visual',$cols,true) && in_array('creado_por',$cols,true)){
        if($st=$db->prepare("INSERT INTO acreditacion_puntos_verificacion (caracteristica_id,codigo,nombre,orden_visual,creado_por) VALUES (?,?,?,?,?)")){
            $st->bind_param('issii',$caracteristicaId,$codigo,$nombre,$orden,$user); if($st->execute()){ $id=(int)$st->insert_id; $st->close(); return $id; } $st->close();
        }
    }
    if(in_array('orden_visual',$cols,true)){
        if($st=$db->prepare("INSERT INTO acreditacion_puntos_verificacion (caracteristica_id,codigo,nombre,orden_visual) VALUES (?,?,?,?)")){
            $st->bind_param('issi',$caracteristicaId,$codigo,$nombre,$orden); if($st->execute()){ $id=(int)$st->insert_id; $st->close(); return $id; } $st->close();
        }
    }
    if($st=$db->prepare("INSERT INTO acreditacion_puntos_verificacion (caracteristica_id,codigo,nombre) VALUES (?,?,?)")){
        $st->bind_param('iss',$caracteristicaId,$codigo,$nombre); if($st->execute()){ $id=(int)$st->insert_id; $st->close(); return $id; } $st->close();
    }
    return 0;
}
function plantillas(mysqli $db): array { $out=[]; if(existeTabla($db,'acreditacion_documento_plantillas')&&($r=$db->query("SELECT * FROM acreditacion_documento_plantillas WHERE activo=1 ORDER BY tipo_documento,nombre"))){while($x=$r->fetch_assoc())$out[]=$x;} return $out; }
function usuarios(mysqli $db): array { if(!existeTabla($db,'usuarios')) return []; $id=columnaDisponible($db,'usuarios',['id','id_usuario','usuario_id']); $nom=columnaDisponible($db,'usuarios',['nombre_completo','nombre','nombres','usuario']); $mail=columnaDisponible($db,'usuarios',['correo','email','mail']); if(!$id||!$nom)return[]; $mailSql=$mail?"`$mail`":"''"; $out=[]; if($r=$db->query("SELECT `$id` id, `$nom` nombre, $mailSql correo FROM usuarios ORDER BY `$nom` LIMIT 500")){while($x=$r->fetch_assoc())$out[]=$x;} return $out; }
function getCelda(mysqli $db,int $id): ?array { if($id<=0)return null; $sql="SELECT c.*, ca.codigo caracteristica_codigo, ca.nombre caracteristica_nombre, e.codigo elemento_codigo, e.descripcion elemento_descripcion, pv.codigo punto_codigo, pv.nombre punto_nombre FROM acreditacion_evaluacion_celdas c LEFT JOIN acreditacion_caracteristicas ca ON ca.id=c.caracteristica_id LEFT JOIN acreditacion_elementos e ON e.id=c.elemento_id LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id=c.punto_verificacion_id WHERE c.id=? LIMIT 1"; if($st=$db->prepare($sql)){ $st->bind_param('i',$id); $st->execute(); $row=$st->get_result()->fetch_assoc(); $st->close(); return $row?:null; } return null; }
function getDoc(mysqli $db,int $id): ?array { if($id<=0)return null; $sql="SELECT d.*, ca.codigo caracteristica_codigo, ca.nombre caracteristica_nombre, e.codigo elemento_codigo, e.descripcion elemento_descripcion, pv.codigo punto_codigo, pv.nombre punto_nombre FROM acreditacion_documentos_digitales d LEFT JOIN acreditacion_caracteristicas ca ON ca.id=d.caracteristica_id LEFT JOIN acreditacion_elementos e ON e.id=d.elemento_id LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id=d.punto_verificacion_id WHERE d.id=? LIMIT 1"; if($st=$db->prepare($sql)){ $st->bind_param('i',$id); $st->execute(); $row=$st->get_result()->fetch_assoc(); $st->close(); return $row?:null; } return null; }
function rowsByDoc(mysqli $db,string $tabla,int $doc,string $order='id'): array { $out=[]; if(!existeTabla($db,$tabla))return$out; if($st=$db->prepare("SELECT * FROM `$tabla` WHERE documento_id=? ORDER BY $order")){ $st->bind_param('i',$doc); $st->execute(); $r=$st->get_result(); while($x=$r->fetch_assoc())$out[]=$x; $st->close(); } return$out; }
function secciones(mysqli $db,int $doc): array { return rowsByDoc($db,'acreditacion_documento_secciones',$doc,'orden ASC, id ASC'); }
function participantes(mysqli $db,int $doc): array { return rowsByDoc($db,'acreditacion_documento_participantes',$doc,"FIELD(rol_documento,'elaborador','revisor','aprobador','toma_conocimiento','lector'), orden_firma ASC, id ASC"); }
function firmas(mysqli $db,int $doc): array { return rowsByDoc($db,'acreditacion_documento_firmas',$doc,"FIELD(tipo_firma,'elaboro','reviso','aprobo','tomo_conocimiento'), fecha_firma ASC, id ASC"); }
function anexos(mysqli $db,int $doc): array { $out=[]; if($st=$db->prepare("SELECT * FROM acreditacion_documento_anexos WHERE documento_id=? AND activo=1 ORDER BY orden ASC,id ASC")){ $st->bind_param('i',$doc); $st->execute(); $r=$st->get_result(); while($x=$r->fetch_assoc())$out[]=$x; $st->close(); } return$out; }

function equipoTrabajo(mysqli $db,int $doc): array { $out=[]; if(existeTabla($db,'acreditacion_documento_equipo_trabajo')&&($st=$db->prepare("SELECT * FROM acreditacion_documento_equipo_trabajo WHERE documento_id=? AND activo=1 ORDER BY orden ASC,id ASC"))){$st->bind_param('i',$doc);$st->execute();$r=$st->get_result();while($x=$r->fetch_assoc())$out[]=$x;$st->close();} return $out; }
function distribucionCopias(mysqli $db,int $doc): array { $out=[]; if(existeTabla($db,'acreditacion_documento_distribucion')&&($st=$db->prepare("SELECT * FROM acreditacion_documento_distribucion WHERE documento_id=? AND activo=1 ORDER BY orden ASC,id ASC"))){$st->bind_param('i',$doc);$st->execute();$r=$st->get_result();while($x=$r->fetch_assoc())$out[]=$x;$st->close();} return $out; }
function controlCambios(mysqli $db,int $doc): array { $out=[]; if(existeTabla($db,'acreditacion_documento_control_cambios')&&($st=$db->prepare("SELECT * FROM acreditacion_documento_control_cambios WHERE documento_id=? AND activo=1 ORDER BY orden ASC,id ASC"))){$st->bind_param('i',$doc);$st->execute();$r=$st->get_result();while($x=$r->fetch_assoc())$out[]=$x;$st->close();} return $out; }
function firmaPorTipo(array $firmas,string $tipo): ?array { foreach($firmas as $f){ if(($f['tipo_firma']??'')===$tipo) return $f; } return null; }
function participantePorRol(array $parts,string $rol): ?array { foreach($parts as $p){ if(($p['rol_documento']??'')===$rol) return $p; } return null; }
function firmaNombre(array $parts,array $firmas,string $tipoFirma,string $rol): array { $f=firmaPorTipo($firmas,$tipoFirma); if($f){return ['nombre'=>$f['nombre_firmante']??'','cargo'=>$f['cargo_firmante']??'','fecha'=>$f['fecha_firma']??'','codigo'=>$f['codigo_firma']??''];} $p=participantePorRol($parts,$rol); if($p){return ['nombre'=>$p['nombre_participante']??'','cargo'=>$p['cargo_participante']??'','fecha'=>'','codigo'=>'Pendiente'];} return ['nombre'=>'','cargo'=>'','fecha'=>'','codigo'=>'Pendiente']; }
function fechaMesAnio(?string $f): string { if(!$f||$f==='0000-00-00')return '-'; $t=strtotime($f); if(!$t)return '-'; $meses=[1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre']; return ($meses[(int)date('n',$t)]??date('m',$t)).' '.date('Y',$t); }
function filasTablaHtml(array $rows,array $cols,string $empty='Sin registros.'): string { if(!$rows){return '<p style="color:#64748b;font-style:italic;">'.h($empty).'</p>'; } $html='<table><thead><tr>'; foreach($cols as $label=>$field){ $html.='<th>'.h($label).'</th>'; } $html.='</tr></thead><tbody>'; foreach($rows as $row){ $html.='<tr>'; foreach($cols as $label=>$field){ $v=$field==='fecha_revision'?fechaCorta($row[$field]??''):(string)($row[$field]??''); $html.='<td>'.nl2br(h($v)).'</td>'; } $html.='</tr>'; } return $html.'</tbody></table>'; }

function observaciones(mysqli $db,int $doc): array { $out=[]; $sql="SELECT o.*, s.titulo seccion_titulo FROM acreditacion_documento_observaciones o LEFT JOIN acreditacion_documento_secciones s ON s.id=o.seccion_id WHERE o.documento_id=? ORDER BY FIELD(o.estado,'abierta','respondida','resuelta','cerrada','rechazada'), o.fecha_observacion DESC"; if($st=$db->prepare($sql)){ $st->bind_param('i',$doc); $st->execute(); $r=$st->get_result(); while($x=$r->fetch_assoc())$out[]=$x; $st->close(); } return$out; }
function historial(mysqli $db,int $doc): array { $out=[]; if($st=$db->prepare("SELECT * FROM acreditacion_documento_historial WHERE documento_id=? ORDER BY fecha DESC,id DESC LIMIT 80")){ $st->bind_param('i',$doc); $st->execute(); $r=$st->get_result(); while($x=$r->fetch_assoc())$out[]=$x; $st->close(); } return$out; }
function docsListado(mysqli $db,array $f): array {
    $w=[];$t='';$p=[];
    if(!empty($f['celda_id'])){$w[]='d.celda_id=?';$t.='i';$p[]=(int)$f['celda_id'];}
    if(!empty($f['caracteristica_id'])){$w[]='d.caracteristica_id=?';$t.='i';$p[]=(int)$f['caracteristica_id'];}
    if(!empty($f['estado'])){$w[]='d.estado=?';$t.='s';$p[]=(string)$f['estado'];}
    if(!empty($f['q'])){$w[]='(d.codigo_documento LIKE ? OR d.nombre_documento LIKE ? OR d.version_documental LIKE ?)';$like='%'.$f['q'].'%';$t.='sss';array_push($p,$like,$like,$like);}
    $ws=$w?'WHERE '.implode(' AND ',$w):'';
    $sql="SELECT d.*, ca.codigo caracteristica_codigo, pv.codigo punto_codigo, COALESCE(s.total,0) total_secciones, COALESCE(fir.total,0) total_firmas, COALESCE(obs.total,0) total_observaciones FROM acreditacion_documentos_digitales d LEFT JOIN acreditacion_caracteristicas ca ON ca.id=d.caracteristica_id LEFT JOIN acreditacion_puntos_verificacion pv ON pv.id=d.punto_verificacion_id LEFT JOIN (SELECT documento_id,COUNT(*) total FROM acreditacion_documento_secciones GROUP BY documento_id) s ON s.documento_id=d.id LEFT JOIN (SELECT documento_id,COUNT(*) total FROM acreditacion_documento_firmas WHERE estado_firma='firmado' GROUP BY documento_id) fir ON fir.documento_id=d.id LEFT JOIN (SELECT documento_id,COUNT(*) total FROM acreditacion_documento_observaciones WHERE estado IN ('abierta','respondida') GROUP BY documento_id) obs ON obs.documento_id=d.id $ws ORDER BY d.updated_at DESC,d.id DESC LIMIT 200";
    $out=[]; if($st=$db->prepare($sql)){ if($t)bindParams($st,$t,$p); $st->execute(); $r=$st->get_result(); while($x=$r->fetch_assoc())$out[]=$x; $st->close(); } return$out;
}




function normalizarCodigoSeccion(string $codigo, string $titulo=''): string {
    $c = strtoupper(trim($codigo));
    $t = mb_strtoupper(trim($titulo), 'UTF-8');

    if ($c === 'OBJETIVO_GENERAL' || str_contains($t, 'OBJETIVO GENERAL')) { return 'OBJETIVO'; }
    if ($c === 'INTRODUCCION' || str_contains($t, 'INTRODUCCIÓN') || str_contains($t, 'INTRODUCCION')) { return 'INTRODUCCION'; }
    if ($c === 'ALCANCE' || str_contains($t, 'ALCANCE')) { return 'ALCANCE'; }
    if ($c === 'DEFINICIONES' || str_contains($t, 'DEFINICIONES')) { return 'DEFINICIONES'; }
    if ($c === 'RESPONSABILIDADES' || str_contains($t, 'RESPONSABILIDAD')) { return 'RESPONSABILIDADES'; }
    if ($c === 'PROCEDIMIENTO' || str_contains($t, 'PROCEDIMIENTO')) { return 'PROCEDIMIENTO'; }
    if ($c === 'REFERENCIAS' || $c === 'BIBLIOGRAFIA' || $c === 'BIBLIOGRAFÍA' || str_contains($t, 'REFERENCIAS') || str_contains($t, 'BIBLIOGRAFÍA') || str_contains($t, 'BIBLIOGRAFIA')) { return 'BIBLIOGRAFIA'; }
    if ($c === 'ANEXOS' || str_contains($t, 'ANEXOS')) { return 'ANEXOS'; }
    if ($c === 'REGISTRO_HISTORICO' || str_contains($t, 'REGISTRO HISTÓRICO') || str_contains($t, 'REGISTRO HISTORICO')) { return 'REGISTRO_HISTORICO'; }

    if ($c === 'FICHA_INDICADOR' || str_contains($t, 'FICHA DEL INDICADOR') || str_contains($t, 'FICHA DE INDICADOR')) { return 'FICHA_INDICADOR'; }
    if ($c === 'METODOLOGIA_SELECCION' || str_contains($t, 'METODOLOGÍA DE SELECCIÓN') || str_contains($t, 'METODOLOGIA DE SELECCION')) { return 'METODOLOGIA_SELECCION'; }
    if ($c === 'METODOLOGIA_EVALUACION' || str_contains($t, 'METODOLOGÍA DE EVALUACIÓN') || str_contains($t, 'METODOLOGIA DE EVALUACION')) { return 'METODOLOGIA_EVALUACION'; }
    if ($c === 'CRITERIOS_MINIMOS' || str_contains($t, 'REQUISITOS MÍNIMOS') || str_contains($t, 'REQUISITOS MINIMOS') || str_contains($t, 'CRITERIOS MÍNIMOS') || str_contains($t, 'CRITERIOS MINIMOS')) { return 'CRITERIOS_MINIMOS'; }
    if ($c === 'RESPONSABLE_OBSERVACIONES' || str_contains($t, 'RESPONSABLE Y OBSERVACIONES')) { return 'RESPONSABLE_OBSERVACIONES'; }
    if ($c === 'PLANTILLA_REGISTRO' || str_contains($t, 'PLANTILLA DE REGISTRO')) { return 'PLANTILLA_REGISTRO'; }

    return $c !== '' ? normalizarCodigo($c) : normalizarCodigo($titulo);
}
function seccionesCanonicasProcedimiento(): array {
     
     
     
    return [
        'INTRODUCCION'       => ['orden'=>1, 'titulo'=>'I. Introducción', 'obligatorio'=>1, 'sugerido'=>'Describir el contexto, propósito y necesidad del documento.'],
        'OBJETIVO'           => ['orden'=>2, 'titulo'=>'II. Objetivo general', 'obligatorio'=>1, 'sugerido'=>'Indicar el objetivo principal del documento.'],
        'ALCANCE'            => ['orden'=>3, 'titulo'=>'III. Alcance', 'obligatorio'=>1, 'sugerido'=>'Definir establecimientos, unidades, funcionarios y usuarios involucrados.'],
        'RESPONSABILIDADES'  => ['orden'=>4, 'titulo'=>'IV. Ámbito de responsabilidad', 'obligatorio'=>1, 'sugerido'=>'Describir responsables de supervisión, aplicación, ejecución, registro y control.'],
        'DEFINICIONES'       => ['orden'=>5, 'titulo'=>'V. Definiciones', 'obligatorio'=>0, 'sugerido'=>'Incorporar conceptos, siglas y definiciones necesarias.'],
        'DESARROLLO'         => ['orden'=>6, 'titulo'=>'VI. Desarrollo', 'obligatorio'=>1, 'sugerido'=>'Describir criterios, materiales, medidas preventivas, procedimiento paso a paso, registros y consideraciones generales.'],
        'BIBLIOGRAFIA'       => ['orden'=>7, 'titulo'=>'VII. Bibliografía', 'obligatorio'=>0, 'sugerido'=>'Registrar normas, leyes, protocolos, guías o documentos de apoyo utilizados.'],
        'REGISTRO_HISTORICO' => ['orden'=>8, 'titulo'=>'VIII. Registro histórico control de cambios', 'obligatorio'=>0, 'sugerido'=>'El registro histórico se administra en la pestaña Estructura documental.'],
    ];
}

function seccionesCanonicasIndicador(): array {
    return [
        'FICHA_INDICADOR' => [
            'orden'=>1,
            'titulo'=>'I. Ficha del indicador',
            'obligatorio'=>1,
            'sugerido'=>
                '<table>
                    <tr><th>Campo</th><th>Descripción</th></tr>
                    <tr><td><strong>Título</strong></td><td>Porcentaje de consultas ambulatorias de morbilidad realizadas por profesional médico, que cuentan con el registro de requisitos mínimos en ficha clínica del usuario según protocolo.</td></tr>
                    <tr><td><strong>Tipo</strong></td><td>Resultado</td></tr>
                    <tr><td><strong>Numerador</strong></td><td>N° de consultas ambulatorias de morbilidad realizadas por profesional médico que cuentan con el registro de requisitos mínimos en ficha clínica del usuario según protocolo, en periodo evaluado. X100</td></tr>
                    <tr><td><strong>Denominador</strong></td><td>N° total de consultas ambulatorias de morbilidad realizadas por profesional médico, en periodo evaluado.</td></tr>
                    <tr><td><strong>Fuente primaria</strong></td><td>Fichas clínicas - Monitoreo de Actividades.</td></tr>
                    <tr><td><strong>Fuente secundaria</strong></td><td>Consolidado de datos.</td></tr>
                    <tr><td><strong>Umbral</strong></td><td>Mayor o igual a 90%.</td></tr>
                    <tr><td><strong>Periodicidad</strong></td><td>Mensual.</td></tr>
                </table>'
        ],
        'METODOLOGIA_SELECCION' => [
            'orden'=>2,
            'titulo'=>'II. Metodología de selección de casos',
            'obligatorio'=>1,
            'sugerido'=>
                '<p>La muestra se obtiene del universo del Monitoreo de Actividad de IRIS del año anterior, seleccionando instrumento médico. Luego, en la planilla Excel obtenida, se filtra en actividades “Consulta de Morbilidad”, eliminando los duplicados de la columna N.</p>
                 <p>Los datos se ingresan a la calculadora muestral de la Superintendencia de Salud, utilizando escenario 1, considerando un cumplimiento de 90% y un margen de error de 5%.</p>
                 <p>La cantidad obtenida se divide por los meses del año, dando la cantidad de fichas clínicas a revisar por mes. En caso de valor con decimal, se aproxima al entero más cercano.</p>'
        ],
        'METODOLOGIA_EVALUACION' => [
            'orden'=>3,
            'titulo'=>'III. Metodología de evaluación',
            'obligatorio'=>1,
            'sugerido'=>
                '<p>El mes siguiente al periodo evaluado se obtendrá el reporte Monitoreo de Actividades del mes anterior, seleccionando instrumento médico. En la planilla Excel obtenida se aplican los filtros correspondientes a consulta de morbilidad, usuarios mayores de 15 años y actividades/procedimientos relacionados con consulta otras morbilidades.</p>
                 <p>Posteriormente, se eliminan los datos duplicados en la columna N con la herramienta quitar duplicados. Luego, se agrega una nueva columna a la izquierda de la columna N y se aleatoriza la muestra en Excel mediante la fórmula =ALEATORIO().</p>
                 <p>Finalmente, se ordenan los datos de menor a mayor en la columna aleatorizada y se seleccionan los primeros usuarios de acuerdo con la muestra mensual, destacándolos en amarillo.</p>'
        ],
        'CRITERIOS_MINIMOS' => [
            'orden'=>4,
            'titulo'=>'IV. Requisitos mínimos del registro',
            'obligatorio'=>1,
            'sugerido'=>
                '<p>Para los casos seleccionados, se deberá constatar en el campo de anamnesis de la ficha clínica del usuario los siguientes requisitos mínimos:</p>
                 <ol>
                    <li>Antecedentes mórbidos.</li>
                    <li>Fármacos.</li>
                    <li>Alergias.</li>
                    <li>Antecedentes quirúrgicos.</li>
                    <li>Tabaco.</li>
                    <li>OH.</li>
                    <li>Drogas.</li>
                    <li>Presión arterial.</li>
                    <li>Frecuencia cardíaca.</li>
                 </ol>
                 <p>Se da por cumplida la pauta cuando cumple con los 9 criterios definidos.</p>'
        ],
        'RESPONSABLE_OBSERVACIONES' => [
            'orden'=>5,
            'titulo'=>'V. Responsable y observaciones',
            'obligatorio'=>1,
            'sugerido'=>
                '<p><strong>Responsable:</strong> Encargado de SOME o quien subrogue.</p>
                 <p><strong>Observaciones:</strong> Esta medición incluye a usuarios mayores de 15 años.</p>'
        ],
        'PLANTILLA_REGISTRO' => [
            'orden'=>6,
            'titulo'=>'VI. Plantilla de registro en ficha clínica',
            'obligatorio'=>1,
            'sugerido'=>
                '<p><strong>PLANTILLA DE CONSULTAS DE MORBILIDAD</strong></p>
                 <ol>
                    <li>Antecedentes mórbidos:</li>
                    <li>Fármacos:</li>
                    <li>Alergias:</li>
                    <li>Antecedentes quirúrgicos:</li>
                    <li>Tabaco:</li>
                    <li>OH:</li>
                    <li>Drogas:</li>
                    <li>Presión arterial:</li>
                    <li>Frecuencia cardíaca:</li>
                 </ol>'
        ],
        'REGISTRO_HISTORICO' => [
            'orden'=>7,
            'titulo'=>'VII. Registro histórico del indicador',
            'obligatorio'=>1,
            'sugerido'=>'Registrar versiones, fechas, responsables y modificaciones realizadas al indicador.'
        ],
    ];
}

function seccionesCanonicasPorTipo(string $tipo): array {
    return $tipo === 'indicador' ? seccionesCanonicasIndicador() : seccionesCanonicasProcedimiento();
}
function crearSeccionesPlantilla(mysqli $db,int $doc,int $plantilla,int $user, string $objetivoInicial='', string $alcanceInicial='', string $tipoDocumento='procedimiento'): void {
    $canon = seccionesCanonicasPorTipo($tipoDocumento);
    $secs=[];
    if($plantilla>0 && ($st=$db->prepare("SELECT * FROM acreditacion_documento_plantilla_secciones WHERE plantilla_id=? AND activo=1 ORDER BY orden,id"))){
        $st->bind_param('i',$plantilla);
        $st->execute();
        $r=$st->get_result();
        while($x=$r->fetch_assoc()) {
            $cod = normalizarCodigoSeccion((string)($x['codigo_seccion'] ?? ''), (string)($x['titulo'] ?? ''));
            if (isset($canon[$cod])) {
                $x['codigo_seccion'] = $cod;
                $x['orden'] = $canon[$cod]['orden'];
                $x['titulo'] = $canon[$cod]['titulo'];
                $x['obligatorio'] = $canon[$cod]['obligatorio'];
            }
             
            if (!isset($secs[$cod])) { $secs[$cod] = $x; }
        }
        $st->close();
    }

    if(!$secs){
        foreach ($canon as $cod=>$s) {
            $secs[$cod] = [
                'orden'=>$s['orden'],
                'codigo_seccion'=>$cod,
                'titulo'=>$s['titulo'],
                'contenido_sugerido'=>$s['sugerido'],
                'obligatorio'=>$s['obligatorio']
            ];
        }
    } else {
         
        foreach ($canon as $cod=>$s) {
            if (!isset($secs[$cod])) {
                $secs[$cod] = [
                    'orden'=>$s['orden'],
                    'codigo_seccion'=>$cod,
                    'titulo'=>$s['titulo'],
                    'contenido_sugerido'=>$s['sugerido'],
                    'obligatorio'=>$s['obligatorio']
                ];
            }
        }
    }

    uasort($secs, fn($a,$b)=>(int)$a['orden'] <=> (int)$b['orden']);

    if($st=$db->prepare("INSERT INTO acreditacion_documento_secciones (documento_id,orden,codigo_seccion,titulo,contenido_html,contenido_texto,obligatorio,visible,creado_por,actualizado_por) VALUES (?,?,?,?,?,?,?,1,?,?)")){
        foreach($secs as $cod=>$s){
            $contenido = (string)($s['contenido_sugerido'] ?? '');
            if ($cod === 'OBJETIVO' && trim($objetivoInicial) !== '') { $contenido = $objetivoInicial; }
            if ($cod === 'ALCANCE' && trim($alcanceInicial) !== '') { $contenido = $alcanceInicial; }
            $html = str_contains($contenido, '<') ? limpiarHtml($contenido) : '<p>'.h($contenido).'</p>';
            $txt=textoPlano($html);
            $ord=(int)$s['orden'];
            $codSec=normalizarCodigoSeccion((string)($s['codigo_seccion'] ?? $cod), (string)$s['titulo']);
            $tit=$canon[$codSec]['titulo'] ?? (string)$s['titulo'];
            $obl=(int)($canon[$codSec]['obligatorio'] ?? ($s['obligatorio'] ?? 0));
            $st->bind_param('iissssiii',$doc,$ord,$codSec,$tit,$html,$txt,$obl,$user,$user);
            $st->execute();
        }
        $st->close();
    }
}
function normalizarSeccionesDocumento(mysqli $db, int $docId, int $user): array {
    $doc = getDoc($db, $docId);
    if (!$doc) { return ['ok'=>false, 'msg'=>'Documento no encontrado.']; }
    if ((int)$doc['bloqueado'] === 1) { return ['ok'=>false, 'msg'=>'El documento está bloqueado.']; }

    $canon = seccionesCanonicasPorTipo((string)$doc['tipo_documento']);
    $secs  = secciones($db, $docId);
    $usadas = [];

    foreach ($secs as $s) {
        $sid = (int)$s['id'];
        $cod = normalizarCodigoSeccion((string)($s['codigo_seccion'] ?? ''), (string)($s['titulo'] ?? ''));
        if (isset($canon[$cod]) && !isset($usadas[$cod])) {
            $c = $canon[$cod];
            if ($st=$db->prepare("UPDATE acreditacion_documento_secciones SET codigo_seccion=?, orden=?, titulo=?, obligatorio=?, visible=1, updated_at=NOW(), actualizado_por=? WHERE id=? AND documento_id=?")) {
                $st->bind_param('sisiiii', $cod, $c['orden'], $c['titulo'], $c['obligatorio'], $user, $sid, $docId);
                $st->execute();
                $st->close();
            }
            $usadas[$cod] = $sid;
        } elseif (isset($canon[$cod]) && isset($usadas[$cod])) {
             
            if ($st=$db->prepare("UPDATE acreditacion_documento_secciones SET visible=0, obligatorio=0, titulo=CONCAT('Duplicado desactivado - ', titulo), updated_at=NOW(), actualizado_por=? WHERE id=? AND documento_id=?")) {
                $st->bind_param('iii', $user, $sid, $docId);
                $st->execute();
                $st->close();
            }
        }
    }

    foreach ($canon as $cod=>$c) {
        if (!isset($usadas[$cod])) {
            $html = str_contains((string)$c['sugerido'], '<') ? limpiarHtml((string)$c['sugerido']) : '<p>'.h($c['sugerido']).'</p>';
            $txt = textoPlano($html);
            if ($st=$db->prepare("INSERT INTO acreditacion_documento_secciones (documento_id,orden,codigo_seccion,titulo,contenido_html,contenido_texto,obligatorio,visible,creado_por,actualizado_por) VALUES (?,?,?,?,?,?,?,1,?,?)")) {
                $st->bind_param('iissssiii', $docId, $c['orden'], $cod, $c['titulo'], $html, $txt, $c['obligatorio'], $user, $user);
                $st->execute();
                $st->close();
            }
        }
    }

    audDoc($db,$docId,$user,'normalizar_secciones','Se normalizó estructura obligatoria, orden y duplicados.');
    return ['ok'=>true, 'msg'=>'Estructura normalizada correctamente.'];
}
function validarDocumentoParaFlujo(mysqli $db, int $docId, string $etapa='revision'): array {
    $errores = [];
    $advertencias = [];
    $doc = getDoc($db, $docId);
    if (!$doc) { return ['ok'=>false,'errores'=>['Documento no encontrado.'],'advertencias'=>[]]; }

    if (trim((string)$doc['codigo_documento']) === '') { $errores[] = 'Falta código del documento.'; }
    if (trim((string)$doc['nombre_documento']) === '') { $errores[] = 'Falta nombre del documento.'; }
    if (trim((string)$doc['version_documental']) === '') { $errores[] = 'Falta versión documental.'; }
    if (empty($doc['fecha_elaboracion'])) { $errores[] = 'Falta fecha de elaboración.'; }
    if (empty($doc['fecha_proxima_revision'])) { $errores[] = 'Falta próxima revisión.'; }

    $secs = secciones($db, $docId);
    $canon = seccionesCanonicasPorTipo((string)$doc['tipo_documento']);
    $vistos = [];
    foreach ($secs as $s) {
        if ((int)$s['visible'] !== 1) { continue; }
        $cod = normalizarCodigoSeccion((string)($s['codigo_seccion'] ?? ''), (string)($s['titulo'] ?? ''));
        if (isset($vistos[$cod])) { $errores[] = 'Existe una sección duplicada visible: '.$s['titulo'].'. Usa "Normalizar estructura".'; }
        $vistos[$cod] = true;

        $txt = textoPlano((string)($s['contenido_html'] ?? ''));
        if ((int)$s['obligatorio'] === 1 && contenidoPlaceholder($txt)) {
            $errores[] = 'La sección obligatoria "'.$s['titulo'].'" todavía tiene texto de plantilla o está vacía.';
        }
        if ((int)$s['obligatorio'] === 1 && mb_strlen($txt, 'UTF-8') < 30) {
            $errores[] = 'La sección obligatoria "'.$s['titulo'].'" tiene contenido muy breve.';
        }
    }
    foreach ($canon as $cod=>$c) {
        if ((int)$c['obligatorio'] === 1 && !isset($vistos[$cod])) {
            $errores[] = 'Falta la sección obligatoria: '.$c['titulo'].'.';
        }
    }

    $parts = participantes($db, $docId);
    $roles = array_column($parts, 'rol_documento');
    foreach (['elaborador'=>'Elaborador', 'revisor'=>'Revisor', 'aprobador'=>'Aprobador'] as $r=>$label) {
        if (!in_array($r, $roles, true)) { $errores[] = 'Falta responsable con rol: '.$label.'.'; }
    }

    if (in_array($etapa, ['aprobacion','pdf'], true)) {
        foreach (observaciones($db, $docId) as $o) {
            if (in_array($o['estado'], ['abierta','respondida'], true)) {
                $errores[] = 'Existen observaciones abiertas o respondidas pendientes de cierre.';
                break;
            }
        }
    }

    if ($etapa === 'pdf') {
        $firmas = firmas($db, $docId);
        $tiposFirma = array_column($firmas, 'tipo_firma');
        foreach (['elaboro'=>'Elaboró', 'reviso'=>'Revisó', 'aprobo'=>'Aprobó'] as $t=>$label) {
            if (!in_array($t, $tiposFirma, true)) { $errores[] = 'Falta firma digital interna: '.$label.'.'; }
        }
    }

    if (!$errores && count($secs) < 5) { $advertencias[] = 'El documento tiene pocas secciones. Revisa si corresponde agregar anexos, referencias o registro histórico.'; }

    return ['ok'=>empty($errores), 'errores'=>$errores, 'advertencias'=>$advertencias];
}
function crearDoc(mysqli $db,array $data,?array $celda,int $user): array {
    $celdaId=(int)($data['celda_id']??0);
    $establecimientoIds=idsEstablecimientosPost($data);
    if($celda && !$establecimientoIds){ $establecimientoIds=[(int)$celda['establecimiento_id']]; }
    $est=(int)($establecimientoIds[0] ?? 0);  
    $car=$celda?(int)$celda['caracteristica_id']:entero($data['caracteristica_id']??0);
    $ele=$celda?(int)$celda['elemento_id']:entero($data['elemento_id']??0);
    $pv=$celda?(int)$celda['punto_verificacion_id']:entero($data['punto_verificacion_id']??0);
    $plant=entero($data['plantilla_id']??0);
    $cod=normalizarCodigo(limpiar($data['codigo_documento']??''));
    $nom=limpiar($data['nombre_documento']??'');
    $sub=limpiar($data['subtitulo']??'');
    $tipo=limpiar($data['tipo_documento']??'procedimiento');
    $ver=limpiar($data['version_documental']??'1') ?: '1';
    $fec=limpiar($data['fecha_elaboracion']??'') ?: null;
    $rev=limpiar($data['fecha_proxima_revision']??'') ?: null;
    $obj=limpiar($data['objetivo']??'');
    $alc=limpiar($data['alcance']??'');

     
     
    if($ele>0 && $pv>0 && !puntoPerteneceAElemento($db,$ele,$pv)){
        return ['ok'=>false,'id'=>0,'msg'=>'El punto de verificación seleccionado no pertenece al elemento medible. Revisa la pauta de cotejo cargada.'];
    }

    if($est<=0||$car<=0)return['ok'=>false,'id'=>0,'msg'=>'Falta establecimiento o característica.'];
    if($nom==='')return['ok'=>false,'id'=>0,'msg'=>'Debes ingresar nombre del documento.'];
    if(!in_array($tipo,['protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro'],true))$tipo='procedimiento';
     
    $cod = generarCodigoDocumentoAuto($db,$car,$plant,$tipo,$ver,$nom);
    $celdaVal=$celdaId>0?$celdaId:null; $eleVal=$ele>0?$ele:null; $pvVal=$pv>0?$pv:null; $plantVal=$plant>0?$plant:null;
    $sql="INSERT INTO acreditacion_documentos_digitales (celda_id,establecimiento_id,caracteristica_id,elemento_id,punto_verificacion_id,plantilla_id,codigo_documento,nombre_documento,subtitulo,tipo_documento,version_documental,fecha_elaboracion,fecha_proxima_revision,objetivo,alcance,estado,bloqueado,creado_por,actualizado_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'borrador',0,?,?)";
    if(!$st=$db->prepare($sql))return['ok'=>false,'id'=>0,'msg'=>'Error: '.$db->error];
    bindParams($st,'iiiiiisssssssssii',[$celdaVal,$est,$car,$eleVal,$pvVal,$plantVal,$cod,$nom,$sub,$tipo,$ver,$fec,$rev,$obj,$alc,$user,$user]);
    if(!$st->execute()){ $m=$st->error; $st->close(); return['ok'=>false,'id'=>0,'msg'=>'No fue posible crear: '.$m]; }
    $id=(int)$st->insert_id;
    $st->close();
    guardarEstablecimientosDocumento($db,$id,$establecimientoIds,$user);
    crearSeccionesPlantilla($db,$id,$plant,$user,$obj,$alc,$tipo);
    audDoc($db,$id,$user,'crear_documento','Documento digital creado. Establecimientos asociados: '.count($establecimientoIds),null,'borrador');
    return['ok'=>true,'id'=>$id,'msg'=>'Documento creado.'];
}
function cambiarEstado(mysqli $db,int $id,string $nuevo,int $user,string $detalle=''): array {
    $doc=getDoc($db,$id);
    if(!$doc) { return ['ok'=>false,'msg'=>'Documento no encontrado.']; }

    $permit=['borrador','en_revision','observado','corregido','revisado','en_aprobacion','aprobado','vigente','obsoleto','anulado'];
    if(!in_array($nuevo,$permit,true)) { return ['ok'=>false,'msg'=>'Estado no válido.']; }

     
    if ($nuevo === 'en_revision') {
        $val = validarDocumentoParaFlujo($db, $id, 'revision');
        if (!$val['ok']) {
            return ['ok'=>false, 'msg'=>"No se puede enviar a revisión. Pendientes:\\n- ".implode("\\n- ", $val['errores'])];
        }
    }
    if (in_array($nuevo, ['revisado','en_aprobacion','aprobado'], true)) {
        $val = validarDocumentoParaFlujo($db, $id, 'aprobacion');
        if (!$val['ok']) {
            return ['ok'=>false, 'msg'=>"No se puede avanzar el documento. Pendientes:\\n- ".implode("\\n- ", $val['errores'])];
        }
    }

    $extra='';
    if($nuevo==='en_revision') { $extra=", enviado_revision_por=$user, fecha_envio_revision=NOW()"; }
    if(in_array($nuevo,['aprobado','vigente'],true)) { $extra=", aprobado_por=$user, fecha_aprobacion=NOW()"; }

    if($st=$db->prepare("UPDATE acreditacion_documentos_digitales SET estado=?, actualizado_por=?, updated_at=NOW() $extra WHERE id=?")){
        $st->bind_param('sii',$nuevo,$user,$id);
        $st->execute();
        $st->close();
        audDoc($db,$id,$user,'cambiar_estado',$detalle?:'Cambio de estado',$doc['estado'],$nuevo);
        return['ok'=>true,'msg'=>'Estado actualizado.'];
    }
    return['ok'=>false,'msg'=>'No fue posible cambiar estado.'];
}
function validarClave(mysqli $db,int $uid,string $clave): bool {
    if($clave==='')return false; if(!existeTabla($db,'usuarios'))return strtoupper($clave)==='FIRMAR';
    $id=columnaDisponible($db,'usuarios',['id','id_usuario','usuario_id']); $p=columnaDisponible($db,'usuarios',['password','clave','contrasena','contraseña','password_hash','clave_usuario']);
    if(!$id||!$p)return strtoupper($clave)==='FIRMAR';
    if($st=$db->prepare("SELECT `$p` passhash FROM usuarios WHERE `$id`=? LIMIT 1")){ $st->bind_param('i',$uid); $st->execute(); $r=$st->get_result()->fetch_assoc(); $st->close(); $hash=(string)($r['passhash']??''); if($hash&&password_verify($clave,$hash))return true; if($hash&&hash_equals($hash,$clave))return true; if($hash&&hash_equals($hash,md5($clave)))return true; }
    return false;
}
function firmarDoc(mysqli $db,mysqli $dbp,int $id,array $data,int $uid): array {
    $doc=getDoc($db,$id); if(!$doc)return['ok'=>false,'msg'=>'Documento no encontrado.'];
    $tipo=limpiar($data['tipo_firma']??'reviso'); if(!in_array($tipo,['elaboro','reviso','aprobo','tomo_conocimiento'],true))$tipo='reviso';
    if(!validarClave($dbp,$uid,(string)($data['clave_firma']??'')))return['ok'=>false,'msg'=>'Clave de confirmación no válida.'];
    $nom=limpiar($data['nombre_firmante']??($_SESSION['nombre']??$_SESSION['nombre_usuario']??'Usuario '.$uid)); $cargo=limpiar($data['cargo_firmante']??($_SESSION['cargo']??'')); $correo=limpiar($data['correo_firmante']??($_SESSION['correo']??'')); $obs=limpiar($data['observacion']??'');
    $hashDoc=hash('sha256',json_encode($doc,JSON_UNESCAPED_UNICODE).'|'.time()); $codigo='FIR-'.strtoupper(substr(bin2hex(random_bytes(6)),0,12)); $hashFirma=hash('sha256',$id.'|'.$uid.'|'.$tipo.'|'.$hashDoc.'|'.$codigo);
    $ip=$_SERVER['REMOTE_ADDR']??''; $ua=substr($_SERVER['HTTP_USER_AGENT']??'',0,255);
    $sql="INSERT INTO acreditacion_documento_firmas (documento_id,usuario_id,nombre_firmante,cargo_firmante,correo_firmante,tipo_firma,estado_firma,observacion,fecha_firma,ip_usuario,user_agent,hash_documento_al_firmar,hash_firma,codigo_firma,clave_confirmada) VALUES (?,?,?,?,?,?,'firmado',?,NOW(),?,?,?,?,?,1)";
    if($st=$db->prepare($sql)){ bindParams($st,'iissssssssss',[$id,$uid,$nom,$cargo,$correo,$tipo,$obs,$ip,$ua,$hashDoc,$hashFirma,$codigo]); if($st->execute()){ $st->close(); audDoc($db,$id,$uid,'firmar_documento','Firma registrada: '.tipoFirmaLabel($tipo).' / '.$codigo); return['ok'=>true,'msg'=>'Documento firmado.']; } $m=$st->error; $st->close(); return['ok'=>false,'msg'=>$m]; }
    return['ok'=>false,'msg'=>'Error al firmar.'];
}
function htmlDocumento(array $doc,array $secs,array $parts,array $firmas,array $anexos,array $ests): string {
    global $dbAcreditacion;

    $docId=(int)($doc['id']??0);
    $equipo=($dbAcreditacion instanceof mysqli)?equipoTrabajo($dbAcreditacion,$docId):[];
    $dist=($dbAcreditacion instanceof mysqli)?distribucionCopias($dbAcreditacion,$docId):[];
    $cambios=($dbAcreditacion instanceof mysqli)?controlCambios($dbAcreditacion,$docId):[];

    $est=textoEstablecimientosDocumento($dbAcreditacion,$docId,$ests,(int)$doc['establecimiento_id'],true);
    $cod=h($doc['codigo_documento']?:'S/C');
    $nom=h($doc['nombre_documento']);
    $ver=h($doc['version_documental']);
    $car=h(($doc['caracteristica_codigo']??'S/C').' · '.($doc['caracteristica_nombre']??''));
    $fe=fechaMesAnio($doc['fecha_elaboracion']??'');
    $fr=fechaMesAnio($doc['fecha_proxima_revision']??'');
    $cv=h($doc['codigo_verificacion']??'');
    $logoPrincipal=logoDocumentoHtml(DOC_LOGO_PRINCIPAL,'APS Punta Arenas');
    $logoSecundario=logoDocumentoHtml(DOC_LOGO_SECUNDARIO,'Establecimiento');

    $firmaElabora=firmaNombre($parts,$firmas,'elaboro','elaborador');
    $firmaRevisa=firmaNombre($parts,$firmas,'reviso','revisor');
    $firmaAprueba=firmaNombre($parts,$firmas,'aprobo','aprobador');

    $toc='';
    $n=1;
    foreach($secs as $s){
        if((int)$s['visible']!==1) continue;
        $toc.='<tr><td>'.($n++).'</td><td>'.h($s['titulo']).'</td><td style="text-align:right;color:#64748b;">Digital</td></tr>';
    }
    if($toc==='') $toc='<tr><td colspan="3">Sin secciones visibles.</td></tr>';

    $css="<style>
        @page{margin:18mm 16mm 22mm 16mm;}
        body{font-family:DejaVu Sans,Arial,sans-serif;font-size:11.4px;color:#111827;line-height:1.42;}
        .doc-header{width:100%;border-collapse:collapse;margin-bottom:18px;table-layout:fixed;}
        .doc-header td{border:1px solid #111827;padding:7px;vertical-align:middle;}
        .logo-cell{width:18%;text-align:center;}
        .center-cell{width:36%;text-align:center;font-weight:bold;text-transform:uppercase;}
        .center-cell .est{font-size:10.5px;line-height:1.35;font-weight:700;}
        .center-cell .title{font-size:12.2px;line-height:1.25;margin-top:8px;}
        .meta-cell{width:28%;padding:0!important;}
        .meta-cell table{width:100%;height:100%;border-collapse:collapse;}
        .meta-cell td{border:1px solid #111827;padding:6px;font-size:10px;}
        .right-logo{width:18%;text-align:center;}
        h1{font-size:16px;text-align:center;text-transform:uppercase;margin:18px 0 10px;}
        h2{font-size:13px;text-transform:uppercase;margin:16px 0 8px;color:#0f172a;}
        h3{font-size:12px;margin:12px 0 6px;}
        p{margin:0 0 8px;text-align:justify;}
        ul,ol{margin-top:4px;margin-bottom:8px;}
        li{margin-bottom:3px;}
        table{width:100%;border-collapse:collapse;}
        th,td{border:1px solid #334155;padding:5px;vertical-align:top;}
        th{background:#f1f5f9;font-weight:bold;text-align:center;}
        .muted{color:#64748b;}
        .signature-table{margin-top:70mm;}
        .signature-table th,.signature-table td{font-size:10.5px;}
        .section{page-break-inside:auto;margin-bottom:12px;}
        .page-break{page-break-after:always;}
        .toc td{border-left:0;border-right:0;border-top:0;border-bottom:1px dotted #94a3b8;}
        .box{border:1px solid #cbd5e1;background:#f8fafc;padding:8px;margin:8px 0;}
        .footer-note{font-size:9px;color:#64748b;border-top:1px solid #cbd5e1;margin-top:20px;padding-top:7px;}
    </style>";

    $header='<table class="doc-header"><tr>'
        .'<td class="logo-cell">'.$logoPrincipal.'</td>'
        .'<td class="center-cell"><div class="est">'.h($est).'</div><div class="title">'.$nom.'</div></td>'
        .'<td class="meta-cell"><table>'
            .'<tr><td><b>Característica</b></td><td>'.$car.'</td></tr>'
            .'<tr><td><b>Versión</b></td><td>'.$ver.'</td></tr>'
            .'<tr><td><b>Fecha de Elaboración</b></td><td>'.h($fe).'</td></tr>'
            .'<tr><td><b>Próxima Revisión</b></td><td>'.h($fr).'</td></tr>'
            .'<tr><td><b>Páginas</b></td><td>Generadas automáticamente</td></tr>'
        .'</table></td>'
        .'<td class="right-logo">'.$logoSecundario.'</td>'
    .'</tr></table>';

    $html='<!DOCTYPE html><html><head><meta charset="UTF-8">'.$css.'</head><body>';

     
    $html.=$header;
    $html.='<h1>'.$nom.'</h1>';
    if(!empty($doc['subtitulo'])) $html.='<p style="text-align:center;color:#475569;">'.h($doc['subtitulo']).'</p>';
    $html.='<div class="box"><b>Tipo documental:</b> '.h(tipoDocLabel($doc['tipo_documento'])).' &nbsp; | &nbsp; <b>Estado:</b> '.h($doc['estado']).' &nbsp; | &nbsp; <b>Código:</b> '.$cod.'</div>';
    $html.='<table class="signature-table"><thead><tr><th style="width:16%;"></th><th>NOMBRE</th><th>CARGO</th><th>FIRMA DIGITAL / CÓDIGO</th></tr></thead><tbody>';
    foreach([
        'ELABORADO POR:'=>$firmaElabora,
        'REVISADO POR:'=>$firmaRevisa,
        'APROBADO POR:'=>$firmaAprueba,
    ] as $label=>$f){
        $codigo=$f['codigo']?:'Pendiente';
        $fecha=!empty($f['fecha'])?'<br><span class="muted">'.h(fechaChile($f['fecha'])).'</span>':'';
        $html.='<tr><td><b>'.h($label).'</b></td><td>'.h($f['nombre']).'</td><td>'.h($f['cargo']).'</td><td>'.h($codigo).$fecha.'</td></tr>';
    }
    $html.='</tbody></table><div class="page-break"></div>';

     
    $html.=$header;
    $html.='<h2>Grupo de trabajo</h2>'.filasTablaHtml($equipo,['NOMBRE'=>'nombre','CARGO'=>'cargo','DEPENDENCIA'=>'dependencia'],'Sin grupo de trabajo registrado.');
    $html.='<h2>Distribución de copias</h2>'.filasTablaHtml($dist,['ESTABLECIMIENTOS'=>'establecimiento','SERVICIOS / UNIDADES'=>'servicio_unidad','CARGO'=>'cargo'],'Sin distribución registrada.');
    $html.='<h2>Tabla de contenido</h2><table class="toc"><tbody>'.$toc.'</tbody></table>';
    $html.='<div class="page-break"></div>';

     
    $html.=$header;
    foreach($secs as $s){
        if((int)$s['visible']!==1) continue;
        $html.='<div class="section"><h2>'.h($s['titulo']).'</h2>'.($s['contenido_html']?:'<p class="muted">Sin contenido registrado.</p>').'</div>';
    }

    if($anexos){
        $html.='<h2>Anexos</h2><table><thead><tr><th>N°</th><th>Título</th><th>Archivo</th><th>Descripción</th></tr></thead><tbody>';
        foreach($anexos as $i=>$a){$html.='<tr><td>'.($i+1).'</td><td>'.h($a['titulo']).'</td><td>'.h($a['nombre_original']??'').'</td><td>'.nl2br(h($a['descripcion']??'')).'</td></tr>';}
        $html.='</tbody></table>';
    }

    $html.='<h2>Registro histórico control de cambios</h2>'.filasTablaHtml($cambios,['VERSIÓN'=>'version_documental','REVISADO POR'=>'revisado_por','FECHA'=>'fecha_revision','CAMBIOS INGRESADOS'=>'cambios_ingresados'],'Sin control de cambios registrado.');
    $html.='<h2>Firmas digitales internas</h2>';
    if(!$firmas) $html.='<p class="muted">Sin firmas registradas.</p>'; else {
        $html.='<table><thead><tr><th>Tipo</th><th>Firmante</th><th>Cargo</th><th>Fecha</th><th>Código</th></tr></thead><tbody>';
        foreach($firmas as $f){$html.='<tr><td>'.h(tipoFirmaLabel($f['tipo_firma'])).'</td><td>'.h($f['nombre_firmante']).'</td><td>'.h($f['cargo_firmante']).'</td><td>'.h(fechaChile($f['fecha_firma'])).'</td><td>'.h($f['codigo_firma']).'</td></tr>';}
        $html.='</tbody></table>';
    }
    $html.='<div class="footer-note">Documento generado digitalmente por Sistema APS CORMUPA. Código de verificación: '.$cv.'. Hash y auditoría disponibles en plataforma.</div>';
    $html.='</body></html>';
    return $html;
}
function registrarEvidencia(mysqli $db,int $docId,string $rutaRel,string $rutaAbs,int $uid): int {
    $doc=getDoc($db,$docId); if(!$doc||empty($doc['celda_id'])||!existeTabla($db,'acreditacion_evidencias_celda'))return 0;
    $cols=columnasTabla($db,'acreditacion_evidencias_celda'); $extraC=[];$extraT='';$extraV=[];
    foreach([['codigo_documento','s',$doc['codigo_documento']],['version_documental','s',$doc['version_documental']],['fecha_documento','s',$doc['fecha_elaboracion']?:null],['fecha_vigencia','s',$doc['fecha_proxima_revision']?:null]] as $e){ if(in_array($e[0],$cols,true)){ $extraC[]=$e[0]; $extraT.=$e[1]; $extraV[]=$e[2]; } }
    $base=['celda_id','tipo_evidencia','nombre_original','nombre_archivo','ruta_archivo','extension','mime_type','peso_archivo','descripcion','version_numero','es_version_actual','estado_revision','subido_por'];
    $all=array_merge($base,$extraC); $place=implode(',',array_fill(0,count($all),'?')); $sql="INSERT INTO acreditacion_evidencias_celda (".implode(',',$all).") VALUES ($place)";
    $tipo=in_array($doc['tipo_documento'],['protocolo','procedimiento','instructivo'],true)?'protocolo':'informe'; $nombre=($doc['codigo_documento']?:'Documento').' V'.$doc['version_documental'].' - '.$doc['nombre_documento'].'.pdf'; $peso=is_file($rutaAbs)?filesize($rutaAbs):0; $desc='Documento digital generado y firmado en sistema. Código verificación: '.($doc['codigo_verificacion']??'');
    $types='issssssisiisi'.$extraT; $vals=[(int)$doc['celda_id'],$tipo,$nombre,basename($rutaRel),$rutaRel,'pdf','application/pdf',$peso,$desc,1,1,'aprobado',$uid]; $vals=array_merge($vals,$extraV);
    $eid=0; if($st=$db->prepare($sql)){ bindParams($st,$types,$vals); if($st->execute())$eid=(int)$st->insert_id; $st->close(); }
    if($eid>0){ if($st=$db->prepare("UPDATE acreditacion_documentos_digitales SET evidencia_celda_id=? WHERE id=?")){$st->bind_param('ii',$eid,$docId);$st->execute();$st->close();} if($st=$db->prepare("INSERT INTO acreditacion_documento_evidencia_vinculo (documento_id,celda_id,evidencia_id,tipo_vinculo,observacion,creado_por) VALUES (?,?,?,'pdf_final','PDF final generado automáticamente.',?) ON DUPLICATE KEY UPDATE evidencia_id=VALUES(evidencia_id), observacion=VALUES(observacion)")){$cel=(int)$doc['celda_id'];$st->bind_param('iiii',$docId,$cel,$eid,$uid);$st->execute();$st->close();} }
    return $eid;
}
function generarPdf(mysqli $db,int $docId,array $ests,int $uid): array {
    $doc=getDoc($db,$docId); if(!$doc)return['ok'=>false,'msg'=>'Documento no encontrado.'];
    if(!in_array($doc['estado'],['revisado','en_aprobacion','aprobado','vigente'],true))return['ok'=>false,'msg'=>'Para generar PDF debe estar revisado, en aprobación, aprobado o vigente.'];
    $val = validarDocumentoParaFlujo($db, $docId, 'pdf');
    if (!$val['ok']) { return ['ok'=>false, 'msg'=>"No se puede generar PDF final. Pendientes:\n- ".implode("\n- ", $val['errores'])]; }
    $cod=$doc['codigo_verificacion']?:codigoVerificacion($docId); if(!$doc['codigo_verificacion']){ if($st=$db->prepare("UPDATE acreditacion_documentos_digitales SET codigo_verificacion=? WHERE id=?")){$st->bind_param('si',$cod,$docId);$st->execute();$st->close();}$doc['codigo_verificacion']=$cod; }
    $html=htmlDocumento($doc,secciones($db,$docId),participantes($db,$docId),firmas($db,$docId),anexos($db,$docId),$ests);
    $dir=dirOk(DOC_PDF_DIR.'/'.date('Y')); if(!$dir['ok'])return['ok'=>false,'msg'=>$dir['msg']];
    $base='DOC_'.$docId.'_'.normalizarCodigo($doc['codigo_documento']?:$doc['nombre_documento']).'_V'.seguroArchivo($doc['version_documental']).'_'.date('YmdHis');
    $pdfRel=$dir['rel'].'/'.$base.'.pdf'; $pdfAbs=$dir['abs'].'/'.$base.'.pdf';
    if(file_exists(__DIR__.'/vendor/autoload.php')) require_once __DIR__.'/vendor/autoload.php';
    if(!class_exists('Dompdf\\Dompdf')){ $htmlRel=$dir['rel'].'/'.$base.'.html'; file_put_contents($dir['abs'].'/'.$base.'.html',$html); return['ok'=>false,'msg'=>'No se encontró Dompdf. Se generó HTML en '.$htmlRel.'. Instala: composer require dompdf/dompdf']; }
    $dompdf=new Dompdf\Dompdf(['isRemoteEnabled'=>true,'isPhpEnabled'=>true]); $dompdf->loadHtml($html,'UTF-8'); $dompdf->setPaper('letter','portrait'); $dompdf->render(); $canvas=$dompdf->getCanvas(); $font=$dompdf->getFontMetrics()->getFont('DejaVu Sans','normal'); $canvas->page_text(470, 755, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [100,116,139]); file_put_contents($pdfAbs,$dompdf->output());
    $hash=hash_file('sha256',$pdfAbs); if($st=$db->prepare("UPDATE acreditacion_documentos_digitales SET pdf_final_ruta=?, hash_documento=?, codigo_verificacion=?, bloqueado=1, estado='vigente', aprobado_por=?, fecha_aprobacion=COALESCE(fecha_aprobacion,NOW()), actualizado_por=?, updated_at=NOW() WHERE id=?")){$st->bind_param('sssiii',$pdfRel,$hash,$cod,$uid,$uid,$docId);$st->execute();$st->close();}
    $eid=registrarEvidencia($db,$docId,$pdfRel,$pdfAbs,$uid); audDoc($db,$docId,$uid,'generar_pdf_final','PDF final generado. Hash: '.$hash,$doc['estado'],'vigente'); return['ok'=>true,'msg'=>'PDF generado.','evidencia_id'=>$eid];
}




$usuarioId=(int)($_SESSION['id_usuario']??0);
$rol=(int)($_SESSION['tipos_roles']??$_SESSION['rol_id']??($_SESSION['usuario']['tipos_roles']??0));
$rolNombre=strtolower((string)($_SESSION['rol_nombre']??$_SESSION['nombre_rol']??($_SESSION['usuario']['rol']??'')));
$esAdmin=($rol===1)||strpos($rolNombre,'admin')!==false||strpos($rolNombre,'super')!==false;

$puedeVer=$esAdmin||tienePermisoAcreditacion()||tienePermisoAcreditacion('Documentos Digitales')||tienePermisoAcreditacion('Ver Documentos Digitales');
$puedeCrear=$esAdmin||tienePermisoAcreditacion('Crear Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales')||tienePermisoAcreditacion('Documentos Digitales');
$puedeEditar=$esAdmin||tienePermisoAcreditacion('Editar Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
$puedeRevisar=$esAdmin||tienePermisoAcreditacion('Revisar Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
$puedeAprobar=$esAdmin||tienePermisoAcreditacion('Aprobar Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
$puedeFirmar=$esAdmin||tienePermisoAcreditacion('Firmar Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
$puedePdf=$esAdmin||tienePermisoAcreditacion('Generar PDF Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
$puedeEliminar=$esAdmin||tienePermisoAcreditacion('Eliminar Documentos Digitales')||tienePermisoAcreditacion('Gestionar Documentos Digitales');
if(!$puedeVer){ header('Location: menu.php?error=acceso_denegado'); exit(); }

$mensaje_exito=''; $mensaje_error=''; $mensaje_advertencia='';
$err=asegurarBD($dbAcreditacion); if($err)$mensaje_advertencia='No se pudieron verificar todas las tablas: '.implode(' | ',$err);

$establecimientos=establecimientos($dbPrincipal);
$caracteristicas=caracteristicas($dbAcreditacion);
$elementos=elementos($dbAcreditacion);
$puntos=puntos($dbAcreditacion);
$relacionesPuntos=relacionesElementoPuntos($dbAcreditacion);
$plantillas=plantillas($dbAcreditacion);
$usuarios=usuarios($dbPrincipal);




if($_SERVER['REQUEST_METHOD']==='POST'){
    $accion=limpiar($_POST['accion']??'');
    if(!validarCsrf()) $mensaje_error='Token de seguridad inválido. Recarga la página.';
    else {
        if($accion==='crear_documento'){
            if(!$puedeCrear)$mensaje_error='No tienes permiso para crear documentos.';
            else { $celdaPost=getCelda($dbAcreditacion,entero($_POST['celda_id']??0)); $r=crearDoc($dbAcreditacion,$_POST,$celdaPost,$usuarioId); if($r['ok']){header('Location: '.$SELF_FILE.'?documento_id='.$r['id'].'&ok=creado');exit();} $mensaje_error=$r['msg']; }
        }
        if($accion==='editar_datos'){
            $id=entero($_POST['documento_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) $mensaje_error='No se puede editar el documento.';
            else {
                $cod=normalizarCodigo(limpiar($_POST['codigo_documento']??'')); $nom=limpiar($_POST['nombre_documento']??''); $sub=limpiar($_POST['subtitulo']??''); $tipo=limpiar($_POST['tipo_documento']??'procedimiento'); if(!in_array($tipo,['protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro'],true))$tipo='procedimiento'; $ver=limpiar($_POST['version_documental']??'1'); $fec=limpiar($_POST['fecha_elaboracion']??'')?:null; $rev=limpiar($_POST['fecha_proxima_revision']??'')?:null; $obj=limpiar($_POST['objetivo']??''); $alc=limpiar($_POST['alcance']??'');
                if($nom==='')$mensaje_error='Debes ingresar nombre del documento.'; else { if($cod==='')$cod=normalizarCodigo($nom); if($st=$dbAcreditacion->prepare("UPDATE acreditacion_documentos_digitales SET codigo_documento=?,nombre_documento=?,subtitulo=?,tipo_documento=?,version_documental=?,fecha_elaboracion=?,fecha_proxima_revision=?,objetivo=?,alcance=?,actualizado_por=?,updated_at=NOW() WHERE id=?")){ bindParams($st,'sssssssssii',[$cod,$nom,$sub,$tipo,$ver,$fec,$rev,$obj,$alc,$usuarioId,$id]); $st->execute(); $st->close(); $estIdsEdit=idsEstablecimientosPost($_POST); if($estIdsEdit){ $estPrincipal=(int)$estIdsEdit[0]; if($stEst=$dbAcreditacion->prepare("UPDATE acreditacion_documentos_digitales SET establecimiento_id=? WHERE id=?")){ $stEst->bind_param('ii',$estPrincipal,$id); $stEst->execute(); $stEst->close(); } guardarEstablecimientosDocumento($dbAcreditacion,$id,$estIdsEdit,$usuarioId); } audDoc($dbAcreditacion,$id,$usuarioId,'editar_datos','Datos generales y establecimientos actualizados.'); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=datos');exit(); } }
            }
        }
        if($accion==='guardar_seccion'){
            $id=entero($_POST['documento_id']??0); $sec=entero($_POST['seccion_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) {
                $mensaje_error='No se puede editar sección.';
            } else {
                $tit=limpiar($_POST['titulo']??'');
                $ord=entero($_POST['orden']??1,1);
                $vis=isset($_POST['visible'])?1:0;
                $html=limpiarHtml((string)($_POST['contenido_html']??''));
                $txt=textoPlano($html);

                 
                 
                $secActual = null;
                if ($sec > 0 && ($stSec=$dbAcreditacion->prepare("SELECT * FROM acreditacion_documento_secciones WHERE id=? AND documento_id=? LIMIT 1"))) {
                    $stSec->bind_param('ii', $sec, $id);
                    $stSec->execute();
                    $secActual = $stSec->get_result()->fetch_assoc();
                    $stSec->close();
                }
                if ($secActual && (int)$secActual['obligatorio'] === 1) {
                    $tit = (string)$secActual['titulo'];
                    $ord = (int)$secActual['orden'];
                    $vis = 1;
                }

                if($tit==='') {
                    $mensaje_error='Título requerido.';
                } else if($sec>0 && ($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_secciones SET orden=?,titulo=?,contenido_html=?,contenido_texto=?,visible=?,actualizado_por=?,updated_at=NOW() WHERE id=? AND documento_id=?"))){
                    $st->bind_param('isssiiii',$ord,$tit,$html,$txt,$vis,$usuarioId,$sec,$id);
                    $st->execute();
                    $st->close();
                    audDoc($dbAcreditacion,$id,$usuarioId,'editar_seccion','Sección: '.$tit);
                    header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=seccion');exit();
                } else if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_secciones (documento_id,orden,codigo_seccion,titulo,contenido_html,contenido_texto,obligatorio,visible,creado_por,actualizado_por) VALUES (?,?,?,?,?,?,0,?,?,?)")){
                    $cod=normalizarCodigo($tit);
                    $st->bind_param('iissssiii',$id,$ord,$cod,$tit,$html,$txt,$vis,$usuarioId,$usuarioId);
                    $st->execute();
                    $st->close();
                    audDoc($dbAcreditacion,$id,$usuarioId,'crear_seccion','Sección: '.$tit);
                    header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=seccion');exit();
                }
            }
        }
        if($accion==='normalizar_secciones'){
            $id=entero($_POST['documento_id']??0);
            $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) {
                $mensaje_error='No se puede normalizar la estructura del documento.';
            } else {
                $r = normalizarSeccionesDocumento($dbAcreditacion, $id, $usuarioId);
                if($r['ok']){ header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=normalizado'); exit(); }
                $mensaje_error=$r['msg'];
            }
        }
        if($accion==='eliminar_seccion'){
            $id=entero($_POST['documento_id']??0); $sec=entero($_POST['seccion_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if($puedeEditar&&$doc&&!$doc['bloqueado']&&($st=$dbAcreditacion->prepare("DELETE FROM acreditacion_documento_secciones WHERE id=? AND documento_id=? AND obligatorio=0"))){$st->bind_param('ii',$sec,$id);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_seccion','Se eliminó sección no obligatoria.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=seccion_eliminada');exit();}
        }
        if($accion==='agregar_participante'){
            $id=entero($_POST['documento_id']??0); if(!$puedeEditar)$mensaje_error='No tienes permiso.'; else {
                $nom=limpiar($_POST['nombre_participante']??''); $cargo=limpiar($_POST['cargo_participante']??''); $correo=limpiar($_POST['correo_participante']??''); $uid=entero($_POST['usuario_id']??0); $rol=limpiar($_POST['rol_documento']??'lector'); $orden=entero($_POST['orden_firma']??1,1); $obl=isset($_POST['obligatorio'])?1:0; if($nom==='')$mensaje_error='Nombre requerido.'; else { $uval=$uid>0?$uid:null; if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_participantes (documento_id,usuario_id,nombre_participante,cargo_participante,correo_participante,rol_documento,orden_firma,obligatorio) VALUES (?,?,?,?,?,?,?,?)")){bindParams($st,'iissssii',[$id,$uval,$nom,$cargo,$correo,$rol,$orden,$obl]);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'agregar_participante','Participante: '.$nom);header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=participante');exit();} }
            }
        }
        if($accion==='eliminar_participante'){
            $id=entero($_POST['documento_id']??0);$pid=entero($_POST['participante_id']??0); if($puedeEditar&&($st=$dbAcreditacion->prepare("DELETE FROM acreditacion_documento_participantes WHERE id=? AND documento_id=?"))){$st->bind_param('ii',$pid,$id);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_participante','Participante eliminado.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=participante_eliminado');exit();}
        }
        if($accion==='cambiar_estado'){
            $id=entero($_POST['documento_id']??0); $nuevo=limpiar($_POST['nuevo_estado']??'borrador'); $perm=($nuevo==='en_revision'&&$puedeEditar)||(in_array($nuevo,['observado','revisado'],true)&&$puedeRevisar)||(in_array($nuevo,['en_aprobacion','aprobado','vigente'],true)&&$puedeAprobar)||($nuevo==='anulado'&&$puedeEliminar)||($nuevo==='corregido'&&$puedeEditar);
            if(!$perm)$mensaje_error='No tienes permiso para cambiar estado.'; else { $r=cambiarEstado($dbAcreditacion,$id,$nuevo,$usuarioId); if($r['ok']){header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estado');exit();} $mensaje_error=$r['msg']; }
        }
        if($accion==='agregar_observacion'){
            $id=entero($_POST['documento_id']??0); if(!$puedeRevisar)$mensaje_error='No tienes permiso.'; else { $sec=entero($_POST['seccion_id']??0); $tipo=limpiar($_POST['tipo_observacion']??'general'); $obs=limpiar($_POST['observacion']??''); $secVal=$sec>0?$sec:null; if($obs==='')$mensaje_error='Observación requerida.'; else if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_observaciones (documento_id,seccion_id,observado_por,tipo_observacion,observacion,estado) VALUES (?,?,?,?,?,'abierta')")){bindParams($st,'iiiss',[$id,$secVal,$usuarioId,$tipo,$obs]);$st->execute();$st->close();cambiarEstado($dbAcreditacion,$id,'observado',$usuarioId,'Documento observado.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=observacion');exit();} }
        }
        if($accion==='responder_observacion'){
            $id=entero($_POST['documento_id']??0);$oid=entero($_POST['observacion_id']??0);$resp=limpiar($_POST['respuesta']??''); if($puedeEditar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_observaciones SET respuesta=?,estado='respondida',fecha_respuesta=NOW(),respondido_por=? WHERE id=? AND documento_id=?"))){$st->bind_param('siii',$resp,$usuarioId,$oid,$id);$st->execute();$st->close();cambiarEstado($dbAcreditacion,$id,'corregido',$usuarioId,'Observación respondida.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=observacion_respondida');exit();}
        }
        if($accion==='cerrar_observacion'){
            $id=entero($_POST['documento_id']??0);$oid=entero($_POST['observacion_id']??0); if($puedeRevisar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_observaciones SET estado='cerrada',cerrado_por=?,fecha_cierre=NOW() WHERE id=? AND documento_id=?"))){$st->bind_param('iii',$usuarioId,$oid,$id);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'cerrar_observacion','Observación cerrada.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=observacion_cerrada');exit();}
        }
        if($accion==='firmar_documento'){
            $id=entero($_POST['documento_id']??0); if(!$puedeFirmar)$mensaje_error='No tienes permiso para firmar.'; else { $r=firmarDoc($dbAcreditacion,$dbPrincipal,$id,$_POST,$usuarioId); if($r['ok']){header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=firma');exit();} $mensaje_error=$r['msg']; }
        }
        if($accion==='generar_pdf_final'){
            $id=entero($_POST['documento_id']??0); if(!$puedePdf)$mensaje_error='No tienes permiso.'; else { $r=generarPdf($dbAcreditacion,$id,$establecimientos,$usuarioId); if($r['ok']){header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=pdf');exit();} $mensaje_error=$r['msg']; }
        }
        if($accion==='subir_anexo'){
            $id=entero($_POST['documento_id']??0);$doc=getDoc($dbAcreditacion,$id); if(!$puedeEditar||!$doc||$doc['bloqueado'])$mensaje_error='No se puede subir anexo.'; else {
                $tit=limpiar($_POST['titulo']??'');$desc=limpiar($_POST['descripcion']??'');$tipo=limpiar($_POST['tipo_anexo']??'otro');$ord=entero($_POST['orden']??1,1); if($tit==='')$mensaje_error='Título requerido.'; else {
                    $file=$_FILES['archivo']??null; $nomOrig=null;$nomArch=null;$ruta=null;$ext=null;$mime=null;$peso=null;
                    if($file&&($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK){$peso=(int)$file['size']; if($peso>DOC_MAX_FILE)$mensaje_error='Archivo demasiado grande.'; else {$nomOrig=$file['name'];$ext=strtolower(pathinfo($nomOrig,PATHINFO_EXTENSION)); if(!in_array($ext,['pdf','doc','docx','xls','xlsx','csv','jpg','jpeg','png','webp','zip'],true))$mensaje_error='Extensión no permitida.'; else {$dir=dirOk(DOC_ANEXO_DIR.'/'.date('Y')); if(!$dir['ok'])$mensaje_error=$dir['msg']; else {$nomArch='ANEXO_DOC'.$id.'_'.date('YmdHis').'_'.bin2hex(random_bytes(3)).'_'.seguroArchivo(pathinfo($nomOrig,PATHINFO_FILENAME)).'.'.$ext; if(!move_uploaded_file($file['tmp_name'],$dir['abs'].'/'.$nomArch))$mensaje_error='No se pudo guardar archivo.'; else {$ruta=$dir['rel'].'/'.$nomArch;$mime=$file['type']??'';}}}}}
                    if(!$mensaje_error&&($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_anexos (documento_id,titulo,descripcion,tipo_anexo,nombre_original,nombre_archivo,ruta_archivo,extension,mime_type,peso_archivo,orden,incluido_en_pdf,subido_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)"))){bindParams($st,'issssssssiii',[$id,$tit,$desc,$tipo,$nomOrig,$nomArch,$ruta,$ext,$mime,$peso,$ord,$usuarioId]);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'subir_anexo','Anexo: '.$tit);header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=anexo');exit();}
                }
            }
        }
        if($accion==='eliminar_anexo'){ $id=entero($_POST['documento_id']??0);$aid=entero($_POST['anexo_id']??0); if($puedeEditar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_anexos SET activo=0 WHERE id=? AND documento_id=?"))){$st->bind_param('ii',$aid,$id);$st->execute();$st->close();audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_anexo','Anexo inactivado.');header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=anexo_eliminado');exit();} }
        if($accion==='guardar_equipo_trabajo'){
            $id=entero($_POST['documento_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) $mensaje_error='No se puede editar grupo de trabajo.';
            else { $nom=limpiar($_POST['nombre']??''); $cargo=limpiar($_POST['cargo']??''); $dep=limpiar($_POST['dependencia']??''); $ord=entero($_POST['orden']??1,1); if($nom==='')$mensaje_error='Nombre requerido.'; else if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_equipo_trabajo (documento_id,nombre,cargo,dependencia,orden,creado_por) VALUES (?,?,?,?,?,?)")){ $st->bind_param('isssii',$id,$nom,$cargo,$dep,$ord,$usuarioId); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'guardar_equipo_trabajo','Integrante agregado: '.$nom); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); } }
        }
        if($accion==='eliminar_equipo_trabajo'){
            $id=entero($_POST['documento_id']??0); $rid=entero($_POST['registro_id']??0); if($puedeEditar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_equipo_trabajo SET activo=0 WHERE id=? AND documento_id=?"))){ $st->bind_param('ii',$rid,$id); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_equipo_trabajo','Integrante inactivado.'); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); }
        }
        if($accion==='guardar_distribucion_copia'){
            $id=entero($_POST['documento_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) $mensaje_error='No se puede editar distribución.';
            else { $estd=limpiar($_POST['establecimiento']??''); $serv=limpiar($_POST['servicio_unidad']??''); $cargo=limpiar($_POST['cargo']??''); $ord=entero($_POST['orden']??1,1); if($estd==='')$mensaje_error='Establecimiento requerido.'; else if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_distribucion (documento_id,establecimiento,servicio_unidad,cargo,orden,creado_por) VALUES (?,?,?,?,?,?)")){ $st->bind_param('isssii',$id,$estd,$serv,$cargo,$ord,$usuarioId); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'guardar_distribucion','Distribución agregada: '.$estd); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); } }
        }
        if($accion==='eliminar_distribucion_copia'){
            $id=entero($_POST['documento_id']??0); $rid=entero($_POST['registro_id']??0); if($puedeEditar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_distribucion SET activo=0 WHERE id=? AND documento_id=?"))){ $st->bind_param('ii',$rid,$id); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_distribucion','Distribución inactivada.'); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); }
        }
        if($accion==='guardar_control_cambio'){
            $id=entero($_POST['documento_id']??0); $doc=getDoc($dbAcreditacion,$id);
            if(!$puedeEditar||!$doc||$doc['bloqueado']) $mensaje_error='No se puede editar control de cambios.';
            else { $ver=limpiar($_POST['version_documental']??($doc['version_documental']??'1')); $revp=limpiar($_POST['revisado_por']??''); $fecha=limpiar($_POST['fecha_revision']??'')?:null; $cam=limpiar($_POST['cambios_ingresados']??''); $ord=entero($_POST['orden']??1,1); if($ver==='')$mensaje_error='Versión requerida.'; else if($st=$dbAcreditacion->prepare("INSERT INTO acreditacion_documento_control_cambios (documento_id,version_documental,revisado_por,fecha_revision,cambios_ingresados,orden,creado_por) VALUES (?,?,?,?,?,?,?)")){ bindParams($st,'issssii',[$id,$ver,$revp,$fecha,$cam,$ord,$usuarioId]); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'guardar_control_cambio','Control de cambios versión '.$ver); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); } }
        }
        if($accion==='eliminar_control_cambio'){
            $id=entero($_POST['documento_id']??0); $rid=entero($_POST['registro_id']??0); if($puedeEditar&&($st=$dbAcreditacion->prepare("UPDATE acreditacion_documento_control_cambios SET activo=0 WHERE id=? AND documento_id=?"))){ $st->bind_param('ii',$rid,$id); $st->execute(); $st->close(); audDoc($dbAcreditacion,$id,$usuarioId,'eliminar_control_cambio','Control de cambios inactivado.'); header('Location: '.$SELF_FILE.'?documento_id='.$id.'&ok=estructura'); exit(); }
        }
    }
}
if(isset($_GET['ok'])&&!$mensaje_exito){$map=['creado'=>'Documento digital creado correctamente.','datos'=>'Datos generales actualizados.','seccion'=>'Sección guardada.','seccion_eliminada'=>'Sección eliminada.','normalizado'=>'Estructura normalizada correctamente. Se bloquearon secciones obligatorias y se desactivaron duplicados.','participante'=>'Participante agregado.','participante_eliminado'=>'Participante eliminado.','estado'=>'Estado actualizado.','observacion'=>'Observación registrada.','observacion_respondida'=>'Observación respondida.','observacion_cerrada'=>'Observación cerrada.','firma'=>'Documento firmado correctamente.','pdf'=>'PDF final generado y guardado como evidencia.','anexo'=>'Anexo guardado.','anexo_eliminado'=>'Anexo inactivado.','estructura'=>'Estructura documental actualizada.'];$mensaje_exito=$map[limpiar($_GET['ok'])]??'Operación realizada.';}




$documentoId=entero($_GET['documento_id']??0);
$celdaId=entero($_GET['celda_id']??0);
$filtroQ=limpiar($_GET['q']??'');
$filtroEstado=limpiar($_GET['estado']??'');
$filtroCaracteristica=entero($_GET['caracteristica_id']??0);

$doc=getDoc($dbAcreditacion,$documentoId);
if($documentoId>0&&!$doc){$mensaje_advertencia=trim($mensaje_advertencia.' No se encontró el documento solicitado.');$documentoId=0;}
$celda=$celdaId>0?getCelda($dbAcreditacion,$celdaId):null;
if(!$celda&&$doc&&!empty($doc['celda_id']))$celda=getCelda($dbAcreditacion,(int)$doc['celda_id']);

$secs=$doc?secciones($dbAcreditacion,(int)$doc['id']):[];
$parts=$doc?participantes($dbAcreditacion,(int)$doc['id']):[];
$firms=$doc?firmas($dbAcreditacion,(int)$doc['id']):[];
$obs=$doc?observaciones($dbAcreditacion,(int)$doc['id']):[];
$hist=$doc?historial($dbAcreditacion,(int)$doc['id']):[];
$anex=$doc?anexos($dbAcreditacion,(int)$doc['id']):[];
$equipoDoc=$doc?equipoTrabajo($dbAcreditacion,(int)$doc['id']):[];
$distribucionDoc=$doc?distribucionCopias($dbAcreditacion,(int)$doc['id']):[];
$cambiosDoc=$doc?controlCambios($dbAcreditacion,(int)$doc['id']):[];
$list=docsListado($dbAcreditacion,['celda_id'=>$celda?(int)$celda['id']:0,'q'=>$filtroQ,'estado'=>$filtroEstado,'caracteristica_id'=>$filtroCaracteristica]);
$preview=$doc?htmlDocumento($doc,$secs,$parts,$firms,$anex,$establecimientos):'';
$bloqueado=$doc?((int)$doc['bloqueado']===1||in_array($doc['estado'],['vigente','obsoleto','anulado'],true)):false;
$puedeEditarDoc=$puedeEditar&&$doc&&!$bloqueado;
$validacionDoc=$doc?validarDocumentoParaFlujo($dbAcreditacion,(int)$doc['id'],'revision'):['ok'=>false,'errores'=>[],'advertencias'=>[]];
$validacionPdf=$doc?validarDocumentoParaFlujo($dbAcreditacion,(int)$doc['id'],'pdf'):['ok'=>false,'errores'=>[],'advertencias'=>[]];
$estIdsDocActual=$doc?idsEstablecimientosDocumento($dbAcreditacion,(int)$doc['id'],(int)$doc['establecimiento_id']):[];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Acreditación - Documento Digital</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
<style>
:root{--bg:#f4f7fb;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--yellow:#ffc107;--shadow:0 10px 24px rgba(15,23,42,.065);--radius:16px}
body{background:var(--bg);color:var(--navy)}.page-shell{padding:.9rem 1.1rem 2rem}.card-pro{background:#fff;border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow)}.hero{border-top:4px solid var(--yellow)}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}.btn-round{border-radius:12px}.form-label{font-size:.75rem;font-weight:900;color:#26364f}.meta-pill{display:inline-flex;align-items:center;gap:.25rem;padding:.25rem .55rem;border-radius:999px;background:#f1f5f9;color:#334155;font-size:.73rem;font-weight:800;white-space:nowrap}.sticky-side{position:sticky;top:1rem}.empty{border:1px dashed #cbd5e1;border-radius:18px;background:#f8fafc}.modal-header-dark{background:#141a22;color:#fff}.kpi-val{font-size:1.35rem;font-weight:950}.doc-card{display:block;text-decoration:none;color:inherit;border:1px solid #e2e8f0;background:#fff;border-radius:16px;padding:.85rem;transition:.18s}.doc-card:hover{border-color:#93c5fd;box-shadow:0 8px 18px rgba(15,23,42,.07);color:inherit}.doc-card.active{border-color:#0d6efd;background:#eff6ff;box-shadow:0 0 0 3px rgba(13,110,253,.12)}.doc-head{background:linear-gradient(90deg,#eff6ff,#fff);border:1px solid #dbeafe;border-radius:18px;padding:1rem}.linked-text{line-height:1.28;font-size:.84rem;color:#334155}.section-card{border:1px solid #e2e8f0;background:#fff;border-radius:18px;padding:1rem;margin-bottom:.75rem}.section-card.invisible-section{opacity:.6;background:#f8fafc}.section-content{border-top:1px solid #edf2f7;margin-top:.75rem;padding-top:.75rem;color:#111827;line-height:1.55}.section-content p{margin:0 0 .7rem}.section-content ul,.section-content ol{margin:.35rem 0 .8rem 1.2rem}.section-content li{margin-bottom:.25rem}.section-content table{width:100%;border-collapse:collapse}.section-content td,.section-content th{border:1px solid #cbd5e1;padding:.4rem}.firm-card{border:1px solid #dbeafe;background:#f8fbff;border-radius:16px;padding:.8rem}.obs-card{border:1px solid #fde68a;background:#fff7ed;border-radius:16px;padding:.85rem}.obs-card.cerrada,.obs-card.resuelta{border-color:#bbf7d0;background:#f0fdf4}.preview-frame{width:100%;height:70vh;border:1px solid #cbd5e1;border-radius:16px;background:#fff}.file-mini{border:1px solid #e2e8f0;background:#fff;border-radius:14px;padding:.65rem}.action-zone{border:1px solid #dbeafe;background:linear-gradient(90deg,#f8fbff,#fff);border-radius:18px;padding:1rem}.doc-structure{border:1px solid #e2e8f0;border-radius:16px;background:#fff;padding:.85rem}.structure-title{font-weight:900;color:#0f172a;font-size:.92rem}.mini-table th{font-size:.72rem;text-transform:uppercase;letter-spacing:.04rem;color:#475569}.mini-table td{font-size:.82rem}.editor-help{background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:.75rem;color:#475569;font-size:.82rem}.modal-acreditacion{width:min(1180px,calc(100vw - 18px));max-width:min(1180px,calc(100vw - 18px));height:calc(100dvh - .9rem);margin:.45rem auto!important;display:flex!important;align-items:stretch!important;pointer-events:none}.modal-acreditacion .modal-content{height:100%;display:flex;flex-direction:column;overflow:hidden;pointer-events:auto}.modal-acreditacion form{height:100%;display:flex;flex-direction:column;overflow:hidden}.modal-acreditacion .modal-body{flex:1 1 auto;overflow:auto}.textarea-doc{min-height:320px;font-family:Arial,sans-serif}
.fw-black{font-weight:950}.modal-doc-pro{max-width:min(1540px,calc(100vw - 18px));width:min(1540px,calc(100vw - 18px))}.modal-create-header{background:linear-gradient(135deg,#0f172a,#1e293b 55%,#0b4aa2);color:#fff;padding:1rem 1.25rem}.create-icon{width:46px;height:46px;border-radius:16px;display:grid;place-items:center;background:rgba(255,193,7,.16);border:1px solid rgba(255,193,7,.34);color:#ffc107;font-size:1.35rem}.bg-create{background:#eef4fb}.create-sidebar{background:#0f172a;color:#fff;border-right:1px solid rgba(255,255,255,.08)}.wizard-step{display:flex;gap:.75rem;align-items:center;padding:.75rem;border-radius:16px;color:#cbd5e1;margin-bottom:.55rem}.wizard-step span{width:30px;height:30px;border-radius:12px;background:rgba(255,255,255,.08);display:grid;place-items:center;font-weight:900}.wizard-step small{display:block;color:#94a3b8;font-size:.72rem}.wizard-step.active{background:rgba(13,110,253,.22);color:#fff}.wizard-step.active span{background:#0d6efd}.create-summary{border:1px solid rgba(255,255,255,.12);border-radius:18px;padding:.9rem;background:rgba(255,255,255,.06)}.summary-title{font-weight:900;margin-bottom:.55rem}.summary-line{display:grid;gap:.15rem;border-top:1px solid rgba(255,255,255,.1);padding:.5rem 0;font-size:.8rem}.summary-line b{color:#e2e8f0}.summary-line span{color:#cbd5e1}.create-content{overflow:auto}.create-block{background:#fff;border:1px solid #dbe4f0;border-radius:24px;padding:1.35rem;box-shadow:0 8px 20px rgba(15,23,42,.045)}.block-head{display:flex;justify-content:space-between;align-items:start;gap:1rem;border-bottom:1px solid #eef2f7;padding-bottom:.75rem;margin-bottom:.3rem}.matriz-box{max-height:340px;overflow:auto;border:1px solid #dbe4f0;border-radius:20px;background:#f8fafc;padding:.75rem}.matriz-check{display:flex;align-items:flex-start;gap:.65rem;padding:.82rem;border-radius:16px;cursor:pointer;font-size:.9rem;margin-bottom:.38rem;border:1px solid transparent}.matriz-check:hover{background:#fff;border-color:#bfdbfe}.matriz-check input{margin-top:.15rem}.matriz-check.is-selected{background:#eff6ff;border-color:#93c5fd}.new-point-card{border:1px dashed #93c5fd;background:#f8fbff;border-radius:20px;padding:1.05rem}.puntos-asociados-box{min-height:260px;max-height:410px;overflow:auto;border:1px solid #dbeafe;border-radius:22px;background:linear-gradient(180deg,#f8fbff,#fff);padding:.85rem}.punto-asociado-item{display:flex;gap:.8rem;align-items:flex-start;padding:.9rem 1rem;border:1px solid #dbeafe;background:#fff;border-radius:18px;margin-bottom:.65rem;box-shadow:0 4px 12px rgba(15,23,42,.035)}.punto-asociado-icon{width:32px;height:32px;border-radius:12px;background:#dcfce7;color:#15803d;display:grid;place-items:center;flex:0 0 auto}.readonly-info-card{border:1px solid #e2e8f0;background:#f8fafc;border-radius:22px;padding:1.15rem}.readonly-info-icon{width:42px;height:42px;border-radius:16px;background:#e0f2fe;color:#0369a1;display:grid;place-items:center;font-size:1.25rem;margin-bottom:.75rem}.modal-doc-pro select[multiple]{min-height:220px;background:#fff}.modal-doc-pro select[multiple] option{padding:.35rem .5rem;border-radius:8px;margin:2px}.selector-help{font-size:.78rem;color:#64748b;margin-top:.45rem;line-height:1.35}.select-disabled-note{display:none;font-size:.78rem;color:#b45309;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:.55rem .7rem;margin-top:.55rem}.select-disabled-note.show{display:block}.readonly-point-field{min-height:92px;border:1px solid #dbeafe;background:#f8fbff;border-radius:18px;padding:1rem;color:#475569;font-size:.88rem;line-height:1.45;display:flex;align-items:flex-start;gap:.35rem}.matriz-placeholder{border:1px dashed #cbd5e1;border-radius:18px;background:#fff;padding:1rem;text-align:center;color:#64748b}.matriz-check.is-disabled{opacity:.55}.create-footer{background:#fff;border-top:1px solid #e2e8f0!important}@media(max-width:991.98px){.create-sidebar{border-right:0;border-bottom:1px solid rgba(255,255,255,.08)}.wizard-step{display:inline-flex;margin-right:.25rem}.create-summary{display:none}}
@media(max-width:1199.98px){.sticky-side{position:relative;top:0}}@media(max-width:768px){.page-shell{padding:.65rem}.modal-acreditacion{width:calc(100vw - 8px);height:calc(100dvh - .5rem);margin:.25rem auto!important}}
</style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
<div class="card card-pro hero mb-3"><div class="card-body p-3 p-lg-4"><div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3"><div><div class="section-label mb-1">Acreditación APS / Documento Digital</div><h1 class="h4 fw-bold mb-1">Crear, Diseñar, Revisar, Firmar y Generar Documentos Digitales</h1><p class="text-muted mb-0 small">Protocolos, procedimientos, indicadores, informes y actas con trazabilidad, versión documental, firma interna y PDF final como evidencia.</p></div><div class="d-flex flex-wrap gap-2"><?php if($celda): ?><a class="btn btn-outline-secondary btn-round" href="AcreditacionEvidenciaCelda.php?celda_id=<?= (int)$celda['id'] ?>"><i class="bi bi-arrow-left me-1"></i>Volver a evidencia</a><?php endif; ?><?php if($puedeCrear): ?><button class="btn btn-primary btn-round" data-bs-toggle="modal" data-bs-target="#modalCrearDocumento"><i class="bi bi-file-earmark-plus me-1"></i>Crear documento digital</button><?php endif; ?></div></div></div></div>

<?php if($mensaje_exito): ?><div class="alert alert-success rounded-4 shadow-sm border-0"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
<?php if($mensaje_error): ?><div class="alert alert-danger rounded-4 shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
<?php if($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 shadow-sm border-0"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>

<div class="row g-3">
<div class="col-12 col-xl-4 col-xxl-3"><div class="sticky-side d-grid gap-3">
<div class="card card-pro"><div class="card-body p-3"><h2 class="h6 fw-bold mb-3"><i class="bi bi-search me-1"></i>Buscar documentos</h2><form method="GET" class="d-grid gap-2"><?php if($celda): ?><input type="hidden" name="celda_id" value="<?= (int)$celda['id'] ?>"><?php endif; ?><div><label class="form-label">Texto</label><input name="q" class="form-control rounded-3" value="<?= h($filtroQ) ?>" placeholder="Código, nombre, versión..."></div><div><label class="form-label">Estado</label><select name="estado" class="form-select rounded-3"><option value="">Todos</option><?php foreach($ESTADOS_DOCUMENTO as $k=>$v): ?><option value="<?= h($k) ?>" <?= $filtroEstado===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div><div><label class="form-label">Característica</label><select name="caracteristica_id" class="form-select rounded-3"><option value="0">Todas</option><?php foreach($caracteristicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $filtroCaracteristica===(int)$c['id']?'selected':'' ?>><?= h(($c['codigo']?:'S/C').' · '.cortar($c['nombre'],80)) ?></option><?php endforeach; ?></select></div><button class="btn btn-primary btn-round"><i class="bi bi-search me-1"></i>Filtrar</button><a href="<?= h($SELF_FILE.($celda?'?celda_id='.(int)$celda['id']:'')) ?>" class="btn btn-outline-secondary btn-round">Limpiar</a></form></div></div>

<?php if($celda): ?><div class="card card-pro"><div class="card-body p-3"><div class="section-label mb-1">Celda origen</div><h2 class="h6 fw-bold mb-2"><?= h(($celda['caracteristica_codigo']??'S/C').' · '.($celda['caracteristica_nombre']??'')) ?></h2><div class="linked-text"><strong>Establecimiento:</strong> <?= h(nombreEst($establecimientos,(int)$celda['establecimiento_id'])) ?></div><div class="linked-text"><strong>Elemento:</strong> <?= h(($celda['elemento_codigo']??'EM').' · '.($celda['elemento_descripcion']??'')) ?></div><div class="linked-text"><strong>Punto:</strong> <?= h(($celda['punto_codigo']??'PV').' · '.($celda['punto_nombre']??'')) ?></div><div class="mt-2"><span class="meta-pill"><i class="bi bi-calendar3"></i><?= h(mesNombre((int)$celda['mes'])) ?> <?= (int)$celda['anio'] ?></span></div></div></div><?php endif; ?>

<div class="card card-pro"><div class="card-body p-3"><h2 class="h6 fw-bold mb-3"><i class="bi bi-files me-1"></i>Documentos</h2><?php if(empty($list)): ?><div class="empty p-3 text-center small text-muted">No hay documentos con los filtros actuales.</div><?php else: ?><div class="d-grid gap-2"><?php foreach($list as $d): $act=$doc&&(int)$doc['id']===(int)$d['id']; ?><a class="doc-card <?= $act?'active':'' ?>" href="<?= h($SELF_FILE) ?>?documento_id=<?= (int)$d['id'] ?>"><div class="d-flex justify-content-between gap-2 mb-1"><strong><?= h(cortar($d['codigo_documento']?:'S/C',38)) ?></strong><?= estadoBadge($d['estado']) ?></div><div class="fw-bold small"><?= h(cortar($d['nombre_documento'],90)) ?></div><div class="small text-muted">v<?= h($d['version_documental']) ?> · <?= h(tipoDocLabel($d['tipo_documento'])) ?></div><div class="d-flex flex-wrap gap-1 mt-2"><span class="badge bg-light text-dark border"><?= (int)$d['total_secciones'] ?> secc.</span><span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><?= (int)$d['total_firmas'] ?> firmas</span><?php if((int)$d['total_observaciones']>0): ?><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?= (int)$d['total_observaciones'] ?> obs.</span><?php endif; ?></div></a><?php endforeach; ?></div><?php endif; ?></div></div>
</div></div>

<div class="col-12 col-xl-8 col-xxl-9">
<?php if(!$doc): ?>
<div class="card card-pro"><div class="card-body p-5 text-center"><div class="empty p-5"><i class="bi bi-file-earmark-plus fs-1 d-block mb-3 text-primary"></i><h2 class="h5 fw-bold">Crea o selecciona un documento digital</h2><p class="text-muted mb-3">Crea un protocolo, procedimiento, indicador o informe profesional; envíalo a revisión, fírmalo y genera PDF final sin papel.</p><?php if($puedeCrear): ?><button class="btn btn-primary btn-round" data-bs-toggle="modal" data-bs-target="#modalCrearDocumento"><i class="bi bi-file-earmark-plus me-1"></i>Crear documento digital</button><?php endif; ?></div></div></div>
<?php else: ?>
<div class="doc-head mb-3"><div class="d-flex flex-column flex-lg-row justify-content-between gap-3"><div><div class="section-label mb-1">Documento seleccionado</div><h2 class="h4 fw-bold mb-1"><i class="bi bi-<?= h(iconoDoc($doc['tipo_documento'])) ?> me-1 text-primary"></i><?= h($doc['nombre_documento']) ?></h2><div class="d-flex flex-wrap gap-2 my-2"><?= estadoBadge($doc['estado']) ?><span class="meta-pill"><i class="bi bi-tag"></i><?= h($doc['codigo_documento']?:'Sin código') ?></span><span class="meta-pill"><i class="bi bi-layers"></i>Versión <?= h($doc['version_documental']) ?></span><?php if($bloqueado): ?><span class="meta-pill text-danger"><i class="bi bi-lock"></i>Bloqueado</span><?php endif; ?></div><div class="linked-text"><strong>Característica:</strong> <?= h(($doc['caracteristica_codigo']??'S/C').' · '.($doc['caracteristica_nombre']??'')) ?></div><div class="linked-text"><strong>Elaboración:</strong> <?= h(fechaCorta($doc['fecha_elaboracion']??'')) ?> · <strong>Próx. revisión:</strong> <?= h(fechaCorta($doc['fecha_proxima_revision']??'')) ?></div><?php if(!empty($doc['pdf_final_ruta'])): ?><div class="mt-2"><a class="btn btn-sm btn-success btn-round" target="_blank" href="<?= h($doc['pdf_final_ruta']) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Ver PDF final</a></div><?php endif; ?></div><div class="d-flex flex-wrap gap-2 align-content-start"><?php if($puedeEditarDoc): ?><button class="btn btn-outline-primary btn-round" data-bs-toggle="modal" data-bs-target="#modalEditarDatos"><i class="bi bi-pencil-square me-1"></i>Datos</button><?php endif; ?><button class="btn btn-outline-secondary btn-round" data-bs-toggle="modal" data-bs-target="#modalVistaPrevia"><i class="bi bi-eye me-1"></i>Vista previa</button><?php if($puedeFirmar): ?><button class="btn btn-outline-success btn-round" data-bs-toggle="modal" data-bs-target="#modalFirmar"><i class="bi bi-pen me-1"></i>Firmar</button><?php endif; ?><?php if($puedePdf): ?><button class="btn btn-danger btn-round" data-bs-toggle="modal" data-bs-target="#modalGenerarPdf"><i class="bi bi-file-earmark-pdf me-1"></i>PDF final</button><?php endif; ?></div></div></div>


<?php if($doc): ?>
<div class="card card-pro mb-3">
  <div class="card-body p-3">
    <div class="d-flex flex-column flex-lg-row justify-content-between gap-2">
      <div>
        <div class="section-label">Control automático de calidad documental</div>
        <h2 class="h6 fw-bold mb-1"><?= $validacionDoc['ok'] ? 'Documento listo para revisión' : 'Pendientes antes de enviar a revisión' ?></h2>
        <div class="small text-muted">El sistema bloquea errores de estructura, secciones vacías, duplicados y falta de responsables antes de avanzar el flujo.</div>
      </div>
      <?php if($puedeEditarDoc): ?>
      <form method="POST" class="form-confirm" data-title="¿Normalizar estructura?">
        <input type="hidden" name="accion" value="normalizar_secciones">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>">
        <button class="btn btn-outline-dark btn-sm btn-round"><i class="bi bi-magic me-1"></i>Normalizar estructura</button>
      </form>
      <?php endif; ?>
    </div>
    <div class="mt-3">
      <?php if($validacionDoc['ok']): ?>
        <div class="alert alert-success rounded-4 mb-0 small"><i class="bi bi-check-circle-fill me-1"></i>La estructura mínima está completa para revisión.</div>
      <?php else: ?>
        <div class="alert alert-warning rounded-4 mb-0 small">
          <strong>Corrige estos puntos:</strong>
          <ul class="mb-0 mt-1">
            <?php foreach($validacionDoc['errores'] as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <?php if(!empty($validacionDoc['advertencias'])): ?>
        <div class="alert alert-info rounded-4 mt-2 mb-0 small">
          <strong>Advertencias:</strong>
          <ul class="mb-0 mt-1">
            <?php foreach($validacionDoc['advertencias'] as $w): ?><li><?= h($w) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-3"><div class="col-6 col-md-3"><div class="card card-pro"><div class="card-body p-3"><div class="small text-muted">Secciones</div><div class="kpi-val"><?= count($secs) ?></div></div></div></div><div class="col-6 col-md-3"><div class="card card-pro"><div class="card-body p-3"><div class="small text-muted">Participantes</div><div class="kpi-val"><?= count($parts) ?></div></div></div></div><div class="col-6 col-md-3"><div class="card card-pro"><div class="card-body p-3"><div class="small text-muted">Firmas</div><div class="kpi-val text-success"><?= count($firms) ?></div></div></div></div><div class="col-6 col-md-3"><div class="card card-pro"><div class="card-body p-3"><div class="small text-muted">Observaciones</div><div class="kpi-val text-warning"><?= count($obs) ?></div></div></div></div></div>

<div class="action-zone mb-3"><div class="row g-2 align-items-center"><div class="col-lg-7"><div class="section-label">Flujo documental</div><div class="small text-muted">Borrador → revisión → observación/corrección → aprobación → firma → PDF final.</div></div><div class="col-lg-5"><div class="d-flex flex-wrap gap-2 justify-content-lg-end"><?php if($puedeEditar&&!$bloqueado): ?><form method="POST"><input type="hidden" name="accion" value="cambiar_estado"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="nuevo_estado" value="en_revision"><button class="btn btn-outline-info btn-sm btn-round" <?= $validacionDoc['ok'] ? '' : 'disabled title="Primero corrige los pendientes del control documental"' ?>><i class="bi bi-send me-1"></i>Enviar revisión</button></form><?php endif; ?><?php if($puedeRevisar): ?><button class="btn btn-outline-warning btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalObservar"><i class="bi bi-chat-left-text me-1"></i>Observar</button><form method="POST"><input type="hidden" name="accion" value="cambiar_estado"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="nuevo_estado" value="revisado"><button class="btn btn-outline-primary btn-sm btn-round"><i class="bi bi-clipboard-check me-1"></i>Marcar revisado</button></form><?php endif; ?><?php if($puedeAprobar): ?><form method="POST"><input type="hidden" name="accion" value="cambiar_estado"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="nuevo_estado" value="aprobado"><button class="btn btn-success btn-sm btn-round"><i class="bi bi-check2-circle me-1"></i>Aprobar</button></form><?php endif; ?></div></div></div></div>

<ul class="nav nav-pills mb-3"><li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabSecciones">Contenido</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabEstructura">Estructura documental</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabFirmas">Responsables/Firmas</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabObs">Observaciones</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabAnexos">Anexos</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabHistorial">Historial</button></li></ul>

<div class="tab-content">
<div class="tab-pane fade show active" id="tabSecciones"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="section-label">Editor documental</div><h2 class="h6 fw-bold mb-0">Secciones del documento</h2></div><?php if($puedeEditarDoc): ?><button class="btn btn-primary btn-sm btn-round btn-nueva-seccion" data-bs-toggle="modal" data-bs-target="#modalSeccion"><i class="bi bi-plus-circle me-1"></i>Nueva sección</button><?php endif; ?></div><?php foreach($secs as $s): ?><div class="section-card <?= (int)$s['visible']===1?'':'invisible-section' ?>"><div class="d-flex flex-column flex-lg-row justify-content-between gap-2"><div><div class="section-label">Orden <?= (int)$s['orden'] ?> <?= (int)$s['obligatorio']===1?'· Obligatoria':'' ?></div><h3 class="h6 fw-bold mb-0"><?= h($s['titulo']) ?></h3></div><div class="d-flex gap-1 flex-wrap"><?php if($puedeEditarDoc): ?><button class="btn btn-outline-primary btn-sm btn-round btn-editar-seccion" data-bs-toggle="modal" data-bs-target="#modalSeccion" data-id="<?= (int)$s['id'] ?>" data-orden="<?= (int)$s['orden'] ?>" data-titulo="<?= h($s['titulo']) ?>" data-visible="<?= (int)$s['visible'] ?>" data-contenido="<?= h($s['contenido_html']) ?>" data-obligatorio="<?= (int)$s['obligatorio'] ?>" data-codigo="<?= h($s['codigo_seccion'] ?? '') ?>"><i class="bi bi-pencil"></i></button><?php if((int)$s['obligatorio']!==1): ?><form method="POST" class="form-confirm d-inline" data-title="¿Eliminar sección?"><input type="hidden" name="accion" value="eliminar_seccion"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="seccion_id" value="<?= (int)$s['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-trash3"></i></button></form><?php endif; ?><?php endif; ?></div></div><div class="section-content"><?= $s['contenido_html'] ?: '<span class="text-muted">Sin contenido.</span>' ?></div></div><?php endforeach; ?></div></div></div>


<div class="tab-pane fade" id="tabEstructura"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="section-label">Formato institucional</div><h2 class="h6 fw-bold mb-0">Portada, grupo de trabajo, distribución y control de cambios</h2><div class="small text-muted">Estos datos alimentan la portada y las primeras páginas del PDF final, evitando armar el Word manualmente.</div></div></div><div class="row g-3"><div class="col-12 col-lg-6"><div class="doc-structure h-100"><div class="structure-title mb-2"><i class="bi bi-people me-1 text-primary"></i>Grupo de trabajo</div><?php if($equipoDoc): ?><div class="table-responsive"><table class="table table-sm mini-table align-middle"><thead><tr><th>Nombre</th><th>Cargo</th><th>Dependencia</th><th></th></tr></thead><tbody><?php foreach($equipoDoc as $r): ?><tr><td><?= h($r['nombre']) ?></td><td><?= h($r['cargo']) ?></td><td><?= h($r['dependencia']) ?></td><td><?php if($puedeEditarDoc): ?><form method="POST" class="form-confirm d-inline"><input type="hidden" name="accion" value="eliminar_equipo_trabajo"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="registro_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-x"></i></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty p-3 text-center small text-muted mb-2">Sin integrantes.</div><?php endif; ?><?php if($puedeEditarDoc): ?><form method="POST" class="row g-2 mt-1"><input type="hidden" name="accion" value="guardar_equipo_trabajo"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="col-md-5"><input name="nombre" class="form-control form-control-sm rounded-3" placeholder="Nombre" required></div><div class="col-md-3"><input name="cargo" class="form-control form-control-sm rounded-3" placeholder="Cargo"></div><div class="col-md-3"><input name="dependencia" class="form-control form-control-sm rounded-3" placeholder="Dependencia"></div><div class="col-md-1"><input type="hidden" name="orden" value="<?= count($equipoDoc)+1 ?>"><button class="btn btn-primary btn-sm btn-round"><i class="bi bi-plus"></i></button></div></form><?php endif; ?></div></div><div class="col-12 col-lg-6"><div class="doc-structure h-100"><div class="structure-title mb-2"><i class="bi bi-diagram-3 me-1 text-primary"></i>Distribución de copias</div><?php if($distribucionDoc): ?><div class="table-responsive"><table class="table table-sm mini-table align-middle"><thead><tr><th>Establecimiento</th><th>Servicio/Unidad</th><th>Cargo</th><th></th></tr></thead><tbody><?php foreach($distribucionDoc as $r): ?><tr><td><?= h($r['establecimiento']) ?></td><td><?= h($r['servicio_unidad']) ?></td><td><?= h($r['cargo']) ?></td><td><?php if($puedeEditarDoc): ?><form method="POST" class="form-confirm d-inline"><input type="hidden" name="accion" value="eliminar_distribucion_copia"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="registro_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-x"></i></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty p-3 text-center small text-muted mb-2">Sin distribución.</div><?php endif; ?><?php if($puedeEditarDoc): ?><form method="POST" class="row g-2 mt-1"><input type="hidden" name="accion" value="guardar_distribucion_copia"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="col-md-4"><input name="establecimiento" class="form-control form-control-sm rounded-3" placeholder="Establecimiento" required></div><div class="col-md-4"><input name="servicio_unidad" class="form-control form-control-sm rounded-3" placeholder="Servicio / Unidad"></div><div class="col-md-3"><input name="cargo" class="form-control form-control-sm rounded-3" placeholder="Cargo"></div><div class="col-md-1"><input type="hidden" name="orden" value="<?= count($distribucionDoc)+1 ?>"><button class="btn btn-primary btn-sm btn-round"><i class="bi bi-plus"></i></button></div></form><?php endif; ?></div></div><div class="col-12"><div class="doc-structure"><div class="structure-title mb-2"><i class="bi bi-clock-history me-1 text-primary"></i>Registro histórico control de cambios</div><?php if($cambiosDoc): ?><div class="table-responsive"><table class="table table-sm mini-table align-middle"><thead><tr><th>Versión</th><th>Revisado por</th><th>Fecha</th><th>Cambios ingresados</th><th></th></tr></thead><tbody><?php foreach($cambiosDoc as $r): ?><tr><td><?= h($r['version_documental']) ?></td><td><?= h($r['revisado_por']) ?></td><td><?= h(fechaCorta($r['fecha_revision'])) ?></td><td><?= nl2br(h($r['cambios_ingresados'])) ?></td><td><?php if($puedeEditarDoc): ?><form method="POST" class="form-confirm d-inline"><input type="hidden" name="accion" value="eliminar_control_cambio"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="registro_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-x"></i></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty p-3 text-center small text-muted mb-2">Sin control de cambios.</div><?php endif; ?><?php if($puedeEditarDoc): ?><form method="POST" class="row g-2 mt-1"><input type="hidden" name="accion" value="guardar_control_cambio"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="col-md-2"><input name="version_documental" class="form-control form-control-sm rounded-3" value="<?= h($doc['version_documental']) ?>" placeholder="Versión" required></div><div class="col-md-3"><input name="revisado_por" class="form-control form-control-sm rounded-3" placeholder="Revisado por"></div><div class="col-md-2"><input type="date" name="fecha_revision" class="form-control form-control-sm rounded-3" value="<?= h(date('Y-m-d')) ?>"></div><div class="col-md-4"><input name="cambios_ingresados" class="form-control form-control-sm rounded-3" placeholder="Cambios ingresados"></div><div class="col-md-1"><input type="hidden" name="orden" value="<?= count($cambiosDoc)+1 ?>"><button class="btn btn-primary btn-sm btn-round"><i class="bi bi-plus"></i></button></div></form><?php endif; ?></div></div></div></div></div></div>
<div class="tab-pane fade" id="tabFirmas"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="section-label">Responsables</div><h2 class="h6 fw-bold mb-0">Participantes del documento</h2></div><?php if($puedeEditarDoc): ?><button class="btn btn-primary btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalParticipante"><i class="bi bi-person-plus me-1"></i>Agregar responsable</button><?php endif; ?></div><?php if(empty($parts)): ?><div class="empty p-4 text-center text-muted">Sin responsables definidos.</div><?php else: ?><div class="row g-2"><?php foreach($parts as $p): ?><div class="col-md-6"><div class="firm-card"><div class="d-flex justify-content-between gap-2"><div><strong><?= h($p['nombre_participante']) ?></strong><div class="small text-muted"><?= h($p['cargo_participante']) ?></div><span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h($p['rol_documento']) ?></span> <?= (int)$p['obligatorio']===1?'<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle">Obligatorio</span>':'' ?></div><?php if($puedeEditarDoc): ?><form method="POST" class="form-confirm"><input type="hidden" name="accion" value="eliminar_participante"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="participante_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-x"></i></button></form><?php endif; ?></div></div></div><?php endforeach; ?></div><?php endif; ?><hr><div class="section-label mb-2">Firmas registradas</div><?php if(empty($firms)): ?><div class="empty p-4 text-center text-muted">Aún no existen firmas.</div><?php else: ?><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Tipo</th><th>Firmante</th><th>Cargo</th><th>Fecha</th><th>Código</th></tr></thead><tbody><?php foreach($firms as $f): ?><tr><td><?= h(tipoFirmaLabel($f['tipo_firma'])) ?></td><td><?= h($f['nombre_firmante']) ?></td><td><?= h($f['cargo_firmante']) ?></td><td><?= h(fechaChile($f['fecha_firma'])) ?></td><td><code><?= h($f['codigo_firma']) ?></code></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div></div>

<div class="tab-pane fade" id="tabObs"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="section-label">Revisión</div><h2 class="h6 fw-bold mb-0">Observaciones y correcciones</h2></div><?php if($puedeRevisar): ?><button class="btn btn-warning btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalObservar"><i class="bi bi-chat-left-text me-1"></i>Nueva observación</button><?php endif; ?></div><?php if(empty($obs)): ?><div class="empty p-4 text-center text-muted">Sin observaciones registradas.</div><?php else: ?><div class="d-grid gap-2"><?php foreach($obs as $o): ?><div class="obs-card <?= h($o['estado']) ?>"><div class="d-flex justify-content-between gap-2 flex-wrap"><strong><?= h(ucfirst($o['tipo_observacion'])) ?> <?= !empty($o['seccion_titulo'])?'· '.h($o['seccion_titulo']):'' ?></strong><span class="badge bg-light text-dark border"><?= h($o['estado']) ?></span></div><div class="mt-2"><?= nl2br(h($o['observacion'])) ?></div><?php if(!empty($o['respuesta'])): ?><div class="alert alert-light border rounded-4 small mt-2 mb-0"><strong>Respuesta:</strong><br><?= nl2br(h($o['respuesta'])) ?></div><?php endif; ?><div class="d-flex flex-wrap gap-1 mt-2"><?php if($puedeEditarDoc&&$o['estado']==='abierta'): ?><button class="btn btn-outline-primary btn-sm btn-round btn-responder-obs" data-bs-toggle="modal" data-bs-target="#modalResponderObservacion" data-id="<?= (int)$o['id'] ?>"><i class="bi bi-reply me-1"></i>Responder</button><?php endif; ?><?php if($puedeRevisar&&in_array($o['estado'],['abierta','respondida'],true)): ?><form method="POST"><input type="hidden" name="accion" value="cerrar_observacion"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="observacion_id" value="<?= (int)$o['id'] ?>"><button class="btn btn-outline-success btn-sm btn-round"><i class="bi bi-check2 me-1"></i>Cerrar</button></form><?php endif; ?></div></div><?php endforeach; ?></div><?php endif; ?></div></div></div>

<div class="tab-pane fade" id="tabAnexos"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="section-label">Anexos</div><h2 class="h6 fw-bold mb-0">Archivos anexos</h2></div><?php if($puedeEditarDoc): ?><button class="btn btn-primary btn-sm btn-round" data-bs-toggle="modal" data-bs-target="#modalAnexo"><i class="bi bi-paperclip me-1"></i>Agregar anexo</button><?php endif; ?></div><?php if(empty($anex)): ?><div class="empty p-4 text-center text-muted">Sin anexos.</div><?php else: ?><div class="row g-2"><?php foreach($anex as $a): ?><div class="col-md-6"><div class="file-mini"><div class="d-flex justify-content-between gap-2"><div><strong><?= h($a['titulo']) ?></strong><div class="small text-muted"><?= h($a['nombre_original']?:'Sin archivo físico') ?></div><?php if(!empty($a['descripcion'])): ?><div class="small mt-1"><?= nl2br(h($a['descripcion'])) ?></div><?php endif; ?></div><div class="d-flex gap-1"><?php if(!empty($a['ruta_archivo'])): ?><a class="btn btn-outline-primary btn-sm btn-round" target="_blank" href="<?= h($a['ruta_archivo']) ?>"><i class="bi bi-eye"></i></a><?php endif; ?><?php if($puedeEditarDoc): ?><form method="POST" class="form-confirm"><input type="hidden" name="accion" value="eliminar_anexo"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="anexo_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-outline-danger btn-sm btn-round"><i class="bi bi-trash3"></i></button></form><?php endif; ?></div></div></div></div><?php endforeach; ?></div><?php endif; ?></div></div></div>

<div class="tab-pane fade" id="tabHistorial"><div class="card card-pro mb-3"><div class="card-body p-3"><div class="section-label">Auditoría</div><h2 class="h6 fw-bold mb-3">Historial</h2><?php if(empty($hist)): ?><div class="empty p-4 text-center text-muted">Sin historial.</div><?php else: ?><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Fecha</th><th>Acción</th><th>Detalle</th><th>Estado</th></tr></thead><tbody><?php foreach($hist as $hrow): ?><tr><td><?= h(fechaChile($hrow['fecha'])) ?></td><td><strong><?= h($hrow['accion']) ?></strong></td><td><?= h(cortar($hrow['detalle'],150)) ?></td><td><?= h(($hrow['estado_anterior']?:'-').' → '.($hrow['estado_nuevo']?:'-')) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div></div>
</div>
<?php endif; ?>
</div></div>
</div>

 
<div class="modal fade" id="modalCrearDocumento" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-fullscreen-lg-down modal-xl modal-dialog-scrollable modal-acreditacion modal-doc-pro">
    <div class="modal-content border-0 shadow-lg overflow-hidden">
      <form method="POST" id="formCrearDocumentoDigital">
        <input type="hidden" name="accion" value="crear_documento">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="celda_id" value="<?= $celda?(int)$celda['id']:0 ?>">

        <div class="modal-header modal-create-header border-0">
          <div class="d-flex align-items-center gap-3">
            <div class="create-icon"><i class="bi bi-file-earmark-richtext"></i></div>
            <div>
              <h5 class="modal-title fw-black mb-0">Crear documento digital institucional</h5>
              <div class="small text-white-50">Constructor guiado: establecimientos, característica, elemento medible, puntos asociados y PDF final.</div>
            </div>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body p-0 bg-create">
          <div class="row g-0 h-100">
            <aside class="col-12 col-lg-2 create-sidebar p-4">
              <div class="wizard-step active" data-step="1"><span>1</span><div><strong>Matriz</strong><small>Ubicación documental</small></div></div>
              <div class="wizard-step" data-step="2"><span>2</span><div><strong>Documento</strong><small>Datos y versión</small></div></div>
              <div class="wizard-step" data-step="3"><span>3</span><div><strong>Contenido</strong><small>Objetivo y alcance</small></div></div>
              <div class="create-summary mt-4">
                <div class="summary-title"><i class="bi bi-diagram-3 me-1"></i>Resumen</div>
                <div class="summary-line"><b>Establecimiento:</b><span id="sum_establecimiento">Pendiente</span></div>
                <div class="summary-line"><b>Característica:</b><span id="sum_caracteristica">Pendiente</span></div>
                <div class="summary-line"><b>Elemento:</b><span id="sum_elemento">Pendiente</span></div>
                <div class="summary-line"><b>Puntos:</b><span id="sum_punto">Según elemento</span></div>
              </div>
            </aside>

            <section class="col-12 col-lg-10 p-4 p-xl-5 create-content">
              <?php if($celda): ?>
                <div class="alert alert-info rounded-4 border-0 shadow-sm mb-4">
                  <div class="fw-bold mb-1"><i class="bi bi-link-45deg me-1"></i>Documento asociado a celda de evaluación</div>
                  <div class="small">
                    <strong>Establecimiento:</strong> <?= h(nombreEst($establecimientos,(int)$celda['establecimiento_id'])) ?> ·
                    <strong>Característica:</strong> <?= h(($celda['caracteristica_codigo']??'S/C').' · '.($celda['caracteristica_nombre']??'')) ?> ·
                    <strong>Elemento:</strong> <?= h(($celda['elemento_codigo']??'EM').' · '.cortar($celda['elemento_descripcion']??'',80)) ?> ·
                    <strong>Punto:</strong> <?= h(($celda['punto_codigo']??'PV').' · '.cortar($celda['punto_nombre']??'',80)) ?>
                  </div>
                </div>
              <?php else: ?>
                <div class="create-block mb-4">
                  <div class="block-head">
                    <div>
                      <div class="section-label">Paso 1</div>
                      <h6 class="fw-black mb-0">Matriz de acreditación</h6>
                    </div>
                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Cruce cargado</span>
                  </div>
                  <div class="row g-4 mt-2 align-items-start">
                    <div class="col-lg-5">
                      <label class="form-label">Establecimientos que aplican *</label>
                      <select name="establecimiento_ids[]" id="new_establecimiento" class="form-select rounded-4" multiple size="8" required>
                        <?php foreach($establecimientos as $e): ?>
                          <option value="<?= (int)$e['id'] ?>"><?= h($e['nombre']) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <div class="selector-help"><i class="bi bi-info-circle me-1"></i>Puedes seleccionar varios establecimientos. En la portada del PDF aparecerán en líneas separadas.</div>
                    </div>
                    <div class="col-lg-7">
                      <label class="form-label">Característica *</label>
                      <select name="caracteristica_id" id="new_caracteristica" class="form-select rounded-4" required>
                        <option value="0">Seleccione característica</option>
                        <?php foreach($caracteristicas as $c): ?>
                          <option value="<?= (int)$c['id'] ?>" data-codigo="<?= h($c['codigo']?:'S/C') ?>"><?= h(($c['codigo']?:'S/C').' · '.cortar($c['nombre'],90)) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-lg-6">
                      <label class="form-label">Elemento medible</label>
                      <select name="elemento_id" id="new_elemento" class="form-select rounded-4">
                        <option value="0">Seleccione elemento</option>
                        <?php foreach($elementos as $e): ?>
                          <?php $elemFull = textoElementoCompleto($e); $elemShort = textoElementoCorto($e['descripcion'] ?? '', 95); ?>
                          <option value="<?= (int)$e['id'] ?>" data-caracteristica="<?= (int)$e['caracteristica_id'] ?>" data-full="<?= h($elemFull) ?>" title="<?= h($elemFull) ?>"><?= h($elemShort ?: $elemFull) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <div class="selector-help">Primero selecciona característica. Luego se listarán sus elementos medibles.</div>
                    </div>
                    <div class="col-lg-6">
                      <input type="hidden" name="punto_verificacion_id" value="0">
                      <label class="form-label">Elemento medible completo</label>
                      <div class="readonly-point-field" id="puntoNota">
                        <i class="bi bi-info-circle me-1"></i>Selecciona el elemento medible para ver aquí su nombre completo. Abajo se mostrarán sus puntos asociados.
                      </div>
                    </div>
                  </div>
                </div>

                <div class="create-block mb-4 d-none" id="panelMatrizElemento">
                  <div class="block-head">
                    <div>
                      <div class="section-label">Puntos del elemento</div>
                      <h6 class="fw-black mb-0">Puntos de verificación asociados al elemento medible</h6>
                      <div class="small text-muted">Solo se muestran los puntos que ya están cruzados en la Pauta de Cotejo. Esta pantalla no modifica la matriz.</div>
                    </div>
                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-shield-check me-1"></i>Solo lectura</span>
                  </div>
                  <div class="row g-4 mt-1 align-items-stretch">
                    <div class="col-lg-8">
                      <div class="puntos-asociados-box" id="matrizPuntosBox">
                        <?php foreach($puntos as $pv): ?>
                          <div class="punto-asociado-item d-none" data-caracteristica="<?= (int)$pv['caracteristica_id'] ?>" data-punto="<?= (int)$pv['id'] ?>">
                            <div class="punto-asociado-icon"><i class="bi bi-check2-circle"></i></div>
                            <div class="min-w-0">
                              <div class="fw-bold"><?= h($pv['codigo']?:'PV') ?></div>
                              <div class="small text-muted"><?= h($pv['nombre']) ?></div>
                            </div>
                          </div>
                        <?php endforeach; ?>
                        <div class="matriz-placeholder" id="matrizEmpty"><i class="bi bi-cursor-fill me-1"></i>Selecciona un elemento medible para ver sus puntos de verificación asociados.</div>
                      </div>
                    </div>
                    <div class="col-lg-4">
                      <div class="readonly-info-card h-100">
                        <div class="readonly-info-icon"><i class="bi bi-info-circle"></i></div>
                        <h6 class="fw-black mb-2">Cruce de datos protegido</h6>
                        <p class="small text-muted mb-2">Los elementos medibles y puntos de verificación ya vienen configurados desde la pauta completa.</p>
                        <p class="small text-muted mb-0">Para cambiar asociaciones se debe usar el módulo donde cargaste la estructura, no este constructor documental.</p>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endif; ?>

              <div class="create-block mb-4">
                <div class="block-head">
                  <div>
                    <div class="section-label">Paso 2</div>
                    <h6 class="fw-black mb-0">Datos documentales</h6>
                  </div>
                </div>
                <div class="row g-3 mt-1">
                  <div class="col-md-6 col-xl-4">
                    <label class="form-label">Plantilla</label>
                    <select name="plantilla_id" id="new_plantilla" class="form-select rounded-4">
                      <option value="0">Plantilla básica</option>
                      <?php foreach($plantillas as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" data-iniciales="<?= h(inicialesCodigoDesdeTexto($p['nombre'] ?? '',1,5) ?: 'PL') ?>"><?= h($p['nombre']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-6 col-xl-4">
                    <label class="form-label">Tipo</label>
                    <select name="tipo_documento" id="new_tipo_documento" class="form-select rounded-4">
                      <?php foreach($TIPOS_DOCUMENTO as $k=>$v): ?><option value="<?= h($k) ?>"><?= h($v) ?></option><?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-6 col-xl-4">
                    <label class="form-label">Versión</label>
                    <input name="version_documental" id="new_version_documental" class="form-control rounded-4" value="1.0">
                  </div>
                  <div class="col-md-5">
                    <label class="form-label">Código documento automático</label>
                    <input name="codigo_documento" id="new_codigo_documento" class="form-control rounded-4 bg-light fw-bold" placeholder="Se genera automáticamente" readonly>
                    <div class="selector-help"><i class="bi bi-magic me-1"></i>Formato: característica-plantilla-tipo-versión-iniciales del nombre.</div>
                  </div>
                  <div class="col-md-7">
                    <label class="form-label">Nombre del documento *</label>
                    <input name="nombre_documento" id="new_nombre_documento" class="form-control rounded-4" required placeholder="Ej: Procedimiento de gestión de reclamos y solicitudes ciudadanas">
                    <div class="selector-help"><i class="bi bi-fonts me-1"></i>Para el código se tomarán solo las iniciales de palabras con más de 5 letras.</div>
                  </div>
                  <div class="col-12">
                    <label class="form-label">Subtítulo</label>
                    <input name="subtitulo" class="form-control rounded-4" placeholder="Opcional">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Fecha elaboración</label>
                    <input type="date" name="fecha_elaboracion" class="form-control rounded-4" value="<?= date('Y-m-d') ?>">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Próxima revisión</label>
                    <input type="date" name="fecha_proxima_revision" class="form-control rounded-4" value="<?= date('Y-m-d', strtotime('+5 years')) ?>">
                  </div>
                </div>
              </div>

              <div class="create-block">
                <div class="block-head">
                  <div>
                    <div class="section-label">Paso 3</div>
                    <h6 class="fw-black mb-0">Contenido inicial</h6>
                  </div>
                  <span class="small text-muted">Después podrás editar secciones completas tipo Word.</span>
                </div>
                <div class="row g-3 mt-1">
                  <div class="col-md-6">
                    <label class="form-label">Objetivo</label>
                    <textarea name="objetivo" class="form-control rounded-4" rows="4" placeholder="Indica el objetivo principal del documento"></textarea>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Alcance</label>
                    <textarea name="alcance" class="form-control rounded-4" rows="4" placeholder="Indica establecimientos, unidades, funcionarios o usuarios a los que aplica"></textarea>
                  </div>
                </div>
              </div>
            </section>
          </div>
        </div>

        <div class="modal-footer create-footer border-0">
          <div class="small text-muted me-auto"><i class="bi bi-shield-check me-1"></i>Se generarán secciones base, trazabilidad y estructura para PDF institucional.</div>
          <button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button>
          <button class="btn btn-primary btn-round px-4"><i class="bi bi-save2 me-1"></i>Crear documento</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php if($doc): ?>
 
<div class="modal fade" id="modalEditarDatos" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="editar_datos"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-warning"></i>Datos generales</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="row g-3"><div class="col-12"><label class="form-label">Establecimientos que aplican</label><select name="establecimiento_ids[]" class="form-select rounded-3" multiple size="6"><?php foreach($establecimientos as $e): ?><option value="<?= (int)$e['id'] ?>" <?= in_array((int)$e['id'],$estIdsDocActual,true)?'selected':'' ?>><?= h($e['nombre']) ?></option><?php endforeach; ?></select><div class="small text-muted mt-1">Este listado se usará en la portada del PDF. Puedes seleccionar varios establecimientos con Ctrl + clic.</div></div><div class="col-md-4"><label class="form-label">Tipo</label><select name="tipo_documento" class="form-select rounded-3"><?php foreach($TIPOS_DOCUMENTO as $k=>$v): ?><option value="<?= h($k) ?>" <?= $doc['tipo_documento']===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div><div class="col-md-4"><label class="form-label">Código</label><input name="codigo_documento" class="form-control rounded-3" value="<?= h($doc['codigo_documento']) ?>"></div><div class="col-md-4"><label class="form-label">Versión</label><input name="version_documental" class="form-control rounded-3" value="<?= h($doc['version_documental']) ?>"></div><div class="col-12"><label class="form-label">Nombre *</label><input name="nombre_documento" class="form-control rounded-3" value="<?= h($doc['nombre_documento']) ?>" required></div><div class="col-12"><label class="form-label">Subtítulo</label><input name="subtitulo" class="form-control rounded-3" value="<?= h($doc['subtitulo']) ?>"></div><div class="col-md-6"><label class="form-label">Fecha elaboración</label><input type="date" name="fecha_elaboracion" class="form-control rounded-3" value="<?= h(fechaInput($doc['fecha_elaboracion'])) ?>"></div><div class="col-md-6"><label class="form-label">Próxima revisión</label><input type="date" name="fecha_proxima_revision" class="form-control rounded-3" value="<?= h(fechaInput($doc['fecha_proxima_revision'])) ?>"></div><div class="col-md-6"><label class="form-label">Objetivo</label><textarea name="objetivo" class="form-control rounded-3" rows="4"><?= h($doc['objetivo']) ?></textarea></div><div class="col-md-6"><label class="form-label">Alcance</label><textarea name="alcance" class="form-control rounded-3" rows="4"><?= h($doc['alcance']) ?></textarea></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary btn-round">Guardar</button></div></form></div></div></div>

<div class="modal fade" id="modalSeccion" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="guardar_seccion"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="seccion_id" id="sec_id" value="0"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-text-paragraph me-2 text-warning"></i>Editar sección</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="row g-3"><div class="col-md-2"><label class="form-label">Orden</label><input type="number" name="orden" id="sec_orden" class="form-control rounded-3" value="1"></div><div class="col-md-8"><label class="form-label">Título</label><input name="titulo" id="sec_titulo" class="form-control rounded-3" required></div><div class="col-md-2 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="visible" id="sec_visible" checked><label class="form-check-label" for="sec_visible">Visible</label></div></div><div class="col-12"><div class="editor-help mb-2"><strong>Editor visual seguro:</strong> escribe como en Word. No necesitas usar etiquetas HTML. El sistema limpiará código peligroso y cerrará etiquetas mal formadas automáticamente.</div><textarea name="contenido_html" id="sec_contenido" class="form-control rounded-3 textarea-doc editor-documental"></textarea></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary btn-round">Guardar sección</button></div></form></div></div></div>

<div class="modal fade" id="modalParticipante" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="agregar_participante"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-person-plus me-2 text-warning"></i>Agregar responsable</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="row g-3"><div class="col-md-6"><label class="form-label">Usuario sistema opcional</label><select name="usuario_id" class="form-select rounded-3"><option value="0">Sin usuario asociado</option><?php foreach($usuarios as $u): ?><option value="<?= (int)$u['id'] ?>"><?= h($u['nombre'].' · '.$u['correo']) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label">Rol</label><select name="rol_documento" class="form-select rounded-3"><option value="elaborador">Elaborador</option><option value="revisor">Revisor</option><option value="aprobador">Aprobador</option><option value="toma_conocimiento">Toma conocimiento</option><option value="lector">Lector</option></select></div><div class="col-md-6"><label class="form-label">Nombre *</label><input name="nombre_participante" class="form-control rounded-3" required></div><div class="col-md-6"><label class="form-label">Cargo</label><input name="cargo_participante" class="form-control rounded-3"></div><div class="col-md-6"><label class="form-label">Correo</label><input name="correo_participante" class="form-control rounded-3"></div><div class="col-md-3"><label class="form-label">Orden firma</label><input type="number" name="orden_firma" class="form-control rounded-3" value="1"></div><div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="obligatorio" checked><label class="form-check-label">Obligatorio</label></div></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary btn-round">Guardar</button></div></form></div></div></div>

<div class="modal fade" id="modalObservar" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="agregar_observacion"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-chat-left-text me-2 text-warning"></i>Observar documento</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="row g-3"><div class="col-md-6"><label class="form-label">Sección</label><select name="seccion_id" class="form-select rounded-3"><option value="0">General</option><?php foreach($secs as $s): ?><option value="<?= (int)$s['id'] ?>"><?= h($s['titulo']) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label">Tipo</label><select name="tipo_observacion" class="form-select rounded-3"><option value="general">General</option><option value="contenido">Contenido</option><option value="forma">Forma</option><option value="firma">Firma</option><option value="vigencia">Vigencia</option><option value="anexo">Anexo</option><option value="otro">Otro</option></select></div><div class="col-12"><label class="form-label">Observación</label><textarea name="observacion" class="form-control rounded-3" rows="6" required></textarea></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-warning btn-round">Guardar observación</button></div></form></div></div></div>

<div class="modal fade" id="modalResponderObservacion" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="responder_observacion"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><input type="hidden" name="observacion_id" id="resp_obs_id"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-reply me-2 text-warning"></i>Responder observación</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><label class="form-label">Respuesta / corrección realizada</label><textarea name="respuesta" class="form-control rounded-3" rows="6" required></textarea></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary btn-round">Responder</button></div></form></div></div></div>

<div class="modal fade" id="modalFirmar" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="firmar_documento"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><div><h5 class="modal-title fw-bold"><i class="bi bi-pen me-2 text-warning"></i>Firmar documento digital</h5><div class="small text-white-50">Registra usuario, fecha, IP, navegador, hash y código.</div></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="alert alert-warning rounded-4 small"><strong>Firma interna:</strong> trazabilidad institucional. Para firma electrónica avanzada se requiere integración externa.</div><div class="row g-3"><div class="col-md-6"><label class="form-label">Tipo de firma</label><select name="tipo_firma" class="form-select rounded-3"><option value="elaboro">Elaboró</option><option value="reviso">Revisó</option><option value="aprobo">Aprobó</option><option value="tomo_conocimiento">Toma conocimiento</option></select></div><div class="col-md-6"><label class="form-label">Clave de confirmación</label><input type="password" name="clave_firma" class="form-control rounded-3" required><div class="small text-muted mt-1">Si tu sistema no valida clave, escribe FIRMAR.</div></div><div class="col-md-6"><label class="form-label">Nombre</label><input name="nombre_firmante" class="form-control rounded-3" value="<?= h($_SESSION['nombre']??$_SESSION['nombre_usuario']??'') ?>" required></div><div class="col-md-6"><label class="form-label">Cargo</label><input name="cargo_firmante" class="form-control rounded-3" value="<?= h($_SESSION['cargo']??'') ?>"></div><div class="col-12"><label class="form-label">Correo</label><input name="correo_firmante" class="form-control rounded-3" value="<?= h($_SESSION['correo']??'') ?>"></div><div class="col-12"><label class="form-label">Observación</label><textarea name="observacion" class="form-control rounded-3" rows="3"></textarea></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-success btn-round"><i class="bi bi-pen me-1"></i>Firmar documento</button></div></form></div></div></div>

<div class="modal fade" id="modalGenerarPdf" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST"><input type="hidden" name="accion" value="generar_pdf_final"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-pdf me-2 text-warning"></i>Generar PDF final</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="alert alert-danger rounded-4"><strong>Atención:</strong> el documento quedará <strong>vigente y bloqueado</strong>, y se guardará como evidencia de celda si tiene celda asociada.</div><p class="mb-0">El PDF se generará con el formato institucional y quedará asociado a la celda como evidencia, cuando corresponda.</p></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-danger btn-round">Generar PDF final</button></div></form></div></div></div>

<div class="modal fade" id="modalAnexo" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><form method="POST" enctype="multipart/form-data"><input type="hidden" name="accion" value="subir_anexo"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="documento_id" value="<?= (int)$doc['id'] ?>"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-paperclip me-2 text-warning"></i>Agregar anexo</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="row g-3"><div class="col-md-8"><label class="form-label">Título *</label><input name="titulo" class="form-control rounded-3" required></div><div class="col-md-4"><label class="form-label">Orden</label><input type="number" name="orden" class="form-control rounded-3" value="1"></div><div class="col-md-6"><label class="form-label">Tipo</label><select name="tipo_anexo" class="form-select rounded-3"><option value="formulario">Formulario</option><option value="imagen">Imagen</option><option value="planilla">Planilla</option><option value="pdf">PDF</option><option value="word">Word</option><option value="otro">Otro</option></select></div><div class="col-md-6"><label class="form-label">Archivo opcional</label><input type="file" name="archivo" class="form-control rounded-3" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.jpg,.jpeg,.png,.webp,.zip"></div><div class="col-12"><label class="form-label">Descripción</label><textarea name="descripcion" class="form-control rounded-3" rows="4"></textarea></div></div></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary btn-round">Guardar anexo</button></div></form></div></div></div>

<div class="modal fade" id="modalVistaPrevia" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable modal-acreditacion"><div class="modal-content border-0 shadow-lg"><div class="modal-header modal-header-dark border-0"><h5 class="modal-title fw-bold"><i class="bi bi-eye me-2 text-warning"></i>Vista previa</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-0"><iframe class="preview-frame" srcdoc="<?= h($preview) ?>"></iframe></div><div class="modal-footer border-0"><button type="button" class="btn btn-outline-secondary btn-round" data-bs-dismiss="modal">Cerrar</button></div></div></div></div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/tinymce@6/tinymce.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const car=document.getElementById('new_caracteristica'), elem=document.getElementById('new_elemento'), pv=document.getElementById('new_punto'), est=document.getElementById('new_establecimiento');
    const relacionesElementoPuntos = <?= json_encode($relacionesPuntos ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    function txtSelected(sel){ if(!sel || !sel.selectedOptions.length) return 'Pendiente'; const arr=Array.from(sel.selectedOptions).map(o=>o.textContent.trim()).filter(Boolean); return arr.length>2 ? arr.slice(0,2).join(', ') + ' +' + (arr.length-2) : arr.join(', '); }
    function escapeHtml(v){ return String(v || '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch])); }
    const inputCodigoDoc=document.getElementById('new_codigo_documento');
    const inputNombreDoc=document.getElementById('new_nombre_documento');
    const selPlantilla=document.getElementById('new_plantilla');
    const selTipoDoc=document.getElementById('new_tipo_documento');
    const inputVersionDoc=document.getElementById('new_version_documental');
    function quitarAcentosJs(txt){ return String(txt||'').normalize('NFD').replace(/[\u0300-\u036f]/g,''); }
    function normalizarCodigoJs(txt){
        return quitarAcentosJs(txt).toUpperCase().replace(/[^A-Z0-9]+/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');
    }
    function inicialesTextoJs(txt,minLargo,max){
        const palabras = quitarAcentosJs(txt).replace(/[^A-Za-z0-9]+/g,' ').trim().split(/\s+/).filter(Boolean);
        let out='';
        palabras.forEach(p=>{ if(out.length < max && p.length >= minLargo) out += p.substring(0,1).toUpperCase(); });
        return out;
    }
    function codigoTipoJs(tipo){
        const map={protocolo:'PRO',procedimiento:'PROC',instructivo:'INS',manual:'MAN',plan:'PLAN',informe:'INF',acta:'ACT',pauta:'PAU',indicador:'IND',otro:'OTR'};
        return map[String(tipo||'').toLowerCase()] || normalizarCodigoJs(tipo || 'DOC').substring(0,4);
    }
    function versionCodigoJs(v){
        v=String(v||'1').replace(/^v/i,'').replace(/[^0-9A-Za-z]+/g,'');
        return 'V'+(v || '1');
    }
    function actualizarCodigoDocumento(){
        if(!inputCodigoDoc) return;
        const carOpt=car?.selectedOptions?.[0];
        const plantillaOpt=selPlantilla?.selectedOptions?.[0];
        const carCode = carOpt ? (carOpt.dataset.codigo || carOpt.textContent.split('·')[0] || 'CAR') : 'CAR';
        const plantillaCode = plantillaOpt ? (plantillaOpt.dataset.iniciales || inicialesTextoJs(plantillaOpt.textContent,1,5) || 'PB') : 'PB';
        const tipoCode = codigoTipoJs(selTipoDoc?.value || 'protocolo');
        const verCode = versionCodigoJs(inputVersionDoc?.value || '1');
        let nomCode = inicialesTextoJs(inputNombreDoc?.value || '',6,12);
        if(!nomCode) nomCode = inicialesTextoJs(inputNombreDoc?.value || '',1,8) || 'DOC';
        const generado = normalizarCodigoJs([carCode,plantillaCode,tipoCode,verCode,nomCode].filter(Boolean).join('-'));
        inputCodigoDoc.value = generado;
    }
    function elementoFullText(){ const opt=elem?.selectedOptions?.[0]; return opt ? (opt.dataset.full || opt.getAttribute('title') || opt.textContent.trim()) : ''; }
    function setSummary(){
        const sEst=document.getElementById('sum_establecimiento'), sCar=document.getElementById('sum_caracteristica'), sElem=document.getElementById('sum_elemento'), sPv=document.getElementById('sum_punto');
        if(sEst) sEst.textContent = est && est.selectedOptions && est.selectedOptions.length ? txtSelected(est) : 'Pendiente';
        if(sCar) sCar.textContent = car && car.value && car.value !== '0' ? txtSelected(car) : 'Pendiente';
        if(sElem) sElem.textContent = elem && elem.value && elem.value !== '0' ? txtSelected(elem) : 'Pendiente';
        if(sPv){
            if(pv && pv.value && pv.value !== '0') {
                sPv.textContent = txtSelected(pv);
            } else {
                const cant = matrizIdsElemento().length;
                sPv.textContent = cant > 0 ? (cant + ' punto(s) asociado(s)') : 'Según elemento';
            }
        }
    }
    function matrizIdsElemento(){
        const e=elem?.value||'0';
        return (relacionesElementoPuntos[e] || []).map(String);
    }
    function setPuntoPlaceholder(texto){
        if(!pv) return;
        const opt0=pv.querySelector('option[value="0"]');
        if(opt0) opt0.textContent=texto;
    }
    function filtrarElementos(){
        const id=car?.value||'0';
        if(!elem) return;
        Array.from(elem.options).forEach(o=>{
            if(o.value==='0'){
                o.hidden=false;
                o.textContent = id==='0' ? 'Seleccione primero característica' : 'Seleccione elemento medible';
                return;
            }
            const show=id!=='0' && o.dataset.caracteristica===id;
            o.hidden=!show;
            if(!show&&o.selected) elem.value='0';
        });
        elem.disabled = id==='0';
    }
    function actualizarSelectPuntos(){
        if(!pv) return;
        const id=car?.value||'0';
        const elementoSeleccionado=elem && elem.value && elem.value!=='0';
        const idsRelacionados=matrizIdsElemento();
        let visibles=0;
        Array.from(pv.options).forEach(o=>{
            if(o.value==='0'){ o.hidden=false; return; }
            const show=elementoSeleccionado && id!=='0' && o.dataset.caracteristica===id && idsRelacionados.includes(String(o.value));
            o.hidden=!show;
            if(show) visibles++;
            if(!show && o.selected) pv.value='0';
        });
        const nota=document.getElementById('puntoNota');
        if(!elementoSeleccionado){
            pv.disabled=true;
            pv.value='0';
            setPuntoPlaceholder('Seleccione primero elemento medible');
            if(nota){ nota.classList.add('show'); nota.innerHTML='<i class="bi bi-info-circle me-1"></i>Los puntos aparecerán solo después de seleccionar un elemento medible.'; }
            return;
        }
        if(visibles===0){
            pv.disabled=true;
            pv.value='0';
            setPuntoPlaceholder('Sin puntos asociados al elemento');
            if(nota){ nota.classList.add('show'); nota.innerHTML='<i class="bi bi-exclamation-triangle me-1"></i>Este elemento no tiene puntos asociados en el cruce cargado de la pauta.'; }
            return;
        }
        pv.disabled=false;
        setPuntoPlaceholder('Seleccione punto asociado');
        if(nota) nota.classList.remove('show');
    }
    function filtrarPuntos(){
        const id=car?.value||'0';
        const elementoSeleccionado=elem && elem.value && elem.value!=='0';
        const idsRel=matrizIdsElemento();
        const panel=document.getElementById('panelMatrizElemento');
        if(panel) panel.classList.toggle('d-none', !elementoSeleccionado);
        let disponibles=0;
        document.querySelectorAll('.punto-asociado-item').forEach(item=>{
            const byCar=id!=='0' && item.dataset.caracteristica===id;
            const relacionado=idsRel.includes(String(item.dataset.punto));
            const show=elementoSeleccionado && byCar && relacionado;
            item.classList.toggle('d-none', !show);
            if(show) disponibles++;
        });
        const empty=document.getElementById('matrizEmpty');
        const nota=document.getElementById('puntoNota');
        if(empty){
            empty.classList.toggle('d-none', elementoSeleccionado && disponibles>0);
            if(!elementoSeleccionado){
                empty.innerHTML='<i class="bi bi-cursor-fill me-1"></i>Selecciona un elemento medible para ver sus puntos de verificación asociados.';
            } else if(disponibles===0){
                empty.innerHTML='<i class="bi bi-exclamation-circle me-1"></i>Este elemento medible no tiene puntos asociados en el cruce cargado de la pauta.';
            }
        }
        if(nota && !pv){
            if(!elementoSeleccionado){
                nota.innerHTML='<i class="bi bi-info-circle me-1"></i>Selecciona el elemento medible para ver aquí su nombre completo. Abajo se mostrarán sus puntos asociados.';
            } else {
                const full = elementoFullText();
                nota.innerHTML='<div class="small text-muted mb-1"><i class="bi bi-card-text me-1"></i>Nombre completo del elemento medible</div><strong>'+escapeHtml(full)+'</strong>';
            }
        }
        actualizarSelectPuntos();
    }
    function filtrar(){ filtrarElementos(); filtrarPuntos(); setSummary(); }
    est?.addEventListener('change', setSummary);
    car?.addEventListener('change',()=>{ if(elem) elem.value='0'; if(pv) pv.value='0'; filtrar(); actualizarCodigoDocumento(); });
    elem?.addEventListener('change',()=>{ if(pv) pv.value='0'; filtrar(); });
    pv?.addEventListener('change', setSummary);
    selPlantilla?.addEventListener('change', actualizarCodigoDocumento);
    selTipoDoc?.addEventListener('change', actualizarCodigoDocumento);
    inputVersionDoc?.addEventListener('input', actualizarCodigoDocumento);
    inputNombreDoc?.addEventListener('input', actualizarCodigoDocumento);
    filtrar();
    actualizarCodigoDocumento();

    function formatearPegadoPlano(html) {
        let tmp = document.createElement('div');
        tmp.innerHTML = html || '';
        const tieneHtmlUtil = /<(p|ul|ol|li|table|h3|h4|strong|b)\b/i.test(html || '');
        if (tieneHtmlUtil) return html;

        let texto = (tmp.textContent || html || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        texto = texto.replace(/[ \t]+/g, ' ').replace(/\n{2,}/g, '\n').trim();
        if (!texto) return '';

        const lineas = texto.split('\n').map(l => l.trim()).filter(Boolean);
        const bloques = [];
        let buffer = '';
        const esInicio = (l) => /^([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñüÜ\/\.\(\)\s\-]{1,80}:)\s*/u.test(l) || /^\d+[\)\.]\s+/u.test(l) || /^[-•]\s+/u.test(l);

        lineas.forEach(l => {
            if (esInicio(l) && buffer) {
                bloques.push(buffer.trim());
                buffer = l;
            } else {
                buffer = (buffer + ' ' + l).trim();
            }
        });
        if (buffer) bloques.push(buffer.trim());

        const esc = (v) => String(v).replace(/[&<>'"]/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch]));
        let out = '';
        let lista = false;
        bloques.forEach(b => {
            let m;
            if ((m = b.match(/^[-•]\s*(.+)$/u))) {
                if (!lista) { out += '<ul>'; lista = true; }
                out += '<li>' + esc(m[1]) + '</li>';
                return;
            }
            if (lista) { out += '</ul>'; lista = false; }
            if ((m = b.match(/^([^:]{2,90}:)\s*(.*)$/u))) {
                out += '<p><strong>' + esc(m[1]) + '</strong> ' + esc(m[2]) + '</p>';
            } else {
                out += '<p>' + esc(b) + '</p>';
            }
        });
        if (lista) out += '</ul>';
        return out;
    }

    if (window.tinymce) {
        tinymce.init({
            selector: '#sec_contenido',
            height: 430,
            menubar: false,
            branding: false,
            statusbar: true,
            language: 'es',
            plugins: 'lists table link paste autoresize code',
            toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | table | removeformat | code',
            block_formats: 'Párrafo=p; Título 3=h3; Título 4=h4',
            valid_elements: 'p,strong/b,em/i,u,br,ul,ol,li,h3,h4,h5,table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],blockquote,hr',
            invalid_elements: 'script,iframe,object,embed,style,form,input,button',
            forced_root_block: 'p',
            paste_data_images: false,
            paste_as_text: false,
            paste_preprocess: (plugin, args) => {
                args.content = formatearPegadoPlano(args.content || '');
            },
            content_style: 'body{font-family:Arial,sans-serif;font-size:14px;color:#111827;} table{border-collapse:collapse;width:100%;} td,th{border:1px solid #cbd5e1;padding:6px;} th{background:#f1f5f9;}',
            setup: (editor) => {
                editor.on('change keyup', () => editor.save());
            }
        });
    }

    function setEditorContent(html){
        const ed = window.tinymce ? tinymce.get('sec_contenido') : null;
        if (ed) { ed.setContent(html || ''); ed.save(); }
        const ta = document.getElementById('sec_contenido');
        if (ta) ta.value = html || '';
    }

    function bloquearCamposSeccion(obligatoria){
        const orden = document.getElementById('sec_orden');
        const titulo = document.getElementById('sec_titulo');
        const visible = document.getElementById('sec_visible');
        if (orden) orden.readOnly = !!obligatoria;
        if (titulo) titulo.readOnly = !!obligatoria;
        if (visible) { visible.disabled = !!obligatoria; if (obligatoria) visible.checked = true; }
        const help = document.querySelector('#modalSeccion .editor-help');
        if (help) {
            help.innerHTML = obligatoria
              ? '<strong>Sección obligatoria:</strong> el título, orden y visibilidad están bloqueados para evitar errores. Solo edita el contenido.'
              : '<strong>Editor visual seguro:</strong> escribe como en Word. No necesitas usar etiquetas HTML.';
        }
    }

    document.querySelectorAll('.btn-editar-seccion').forEach(btn=>btn.addEventListener('click',()=>{
        const obligatoria = btn.dataset.obligatorio === '1';
        document.getElementById('sec_id').value=btn.dataset.id||'0';
        document.getElementById('sec_orden').value=btn.dataset.orden||'1';
        document.getElementById('sec_titulo').value=btn.dataset.titulo||'';
        document.getElementById('sec_visible').checked=btn.dataset.visible==='1';
        bloquearCamposSeccion(obligatoria);
        setTimeout(()=>setEditorContent(btn.dataset.contenido||''),100);
    }));
    document.querySelectorAll('.btn-nueva-seccion').forEach(btn=>btn.addEventListener('click',()=>{
        document.getElementById('sec_id').value='0';
        document.getElementById('sec_orden').value='<?= count($secs)+1 ?>';
        document.getElementById('sec_titulo').value='';
        document.getElementById('sec_visible').checked=true;
        bloquearCamposSeccion(false);
        setTimeout(()=>setEditorContent(''),100);
    }));

    document.querySelector('#modalSeccion form')?.addEventListener('submit', (e) => {
        function formatearPegadoPlano(html) {
        let tmp = document.createElement('div');
        tmp.innerHTML = html || '';
        const tieneHtmlUtil = /<(p|ul|ol|li|table|h3|h4|strong|b)\b/i.test(html || '');
        if (tieneHtmlUtil) return html;

        let texto = (tmp.textContent || html || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        texto = texto.replace(/[ \t]+/g, ' ').replace(/\n{2,}/g, '\n').trim();
        if (!texto) return '';

        const lineas = texto.split('\n').map(l => l.trim()).filter(Boolean);
        const bloques = [];
        let buffer = '';
        const esInicio = (l) => /^([A-ZÁÉÍÓÚÑ][A-Za-zÁÉÍÓÚÑáéíóúñüÜ\/\.\(\)\s\-]{1,80}:)\s*/u.test(l) || /^\d+[\)\.]\s+/u.test(l) || /^[-•]\s+/u.test(l);

        lineas.forEach(l => {
            if (esInicio(l) && buffer) {
                bloques.push(buffer.trim());
                buffer = l;
            } else {
                buffer = (buffer + ' ' + l).trim();
            }
        });
        if (buffer) bloques.push(buffer.trim());

        const esc = (v) => String(v).replace(/[&<>'"]/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch]));
        let out = '';
        let lista = false;
        bloques.forEach(b => {
            let m;
            if ((m = b.match(/^[-•]\s*(.+)$/u))) {
                if (!lista) { out += '<ul>'; lista = true; }
                out += '<li>' + esc(m[1]) + '</li>';
                return;
            }
            if (lista) { out += '</ul>'; lista = false; }
            if ((m = b.match(/^([^:]{2,90}:)\s*(.*)$/u))) {
                out += '<p><strong>' + esc(m[1]) + '</strong> ' + esc(m[2]) + '</p>';
            } else {
                out += '<p>' + esc(b) + '</p>';
            }
        });
        if (lista) out += '</ul>';
        return out;
    }

    if (window.tinymce) { tinymce.triggerSave(); }
        const contenido = (document.getElementById('sec_contenido')?.value || '').replace(/<[^>]+>/g,'').trim();
        if (contenido.length < 10) {
            e.preventDefault();
            Swal.fire({icon:'warning', title:'Contenido incompleto', text:'La sección debe tener contenido antes de guardarse.'});
        }
    });
    document.querySelectorAll('.btn-responder-obs').forEach(btn=>btn.addEventListener('click',()=>{document.getElementById('resp_obs_id').value=btn.dataset.id||'';}));
    document.querySelectorAll('.form-confirm').forEach(form=>form.addEventListener('submit',e=>{e.preventDefault();Swal.fire({title:form.dataset.title||'¿Confirmar acción?',icon:'warning',showCancelButton:true,confirmButtonText:'Sí, continuar',cancelButtonText:'Cancelar'}).then(r=>{if(r.isConfirmed)form.submit();});}));
    function prep(modal){const d=modal.querySelector('.modal-dialog.modal-acreditacion'),c=modal.querySelector('.modal-content'),f=c?c.querySelector(':scope > form'):null,b=modal.querySelector('.modal-body'); if(d){d.style.height='calc(100dvh - .9rem)';d.style.display='flex';d.style.alignItems='stretch';} if(c){c.style.height='100%';c.style.display='flex';c.style.flexDirection='column';c.style.overflow='hidden';} if(f){f.style.height='100%';f.style.display='flex';f.style.flexDirection='column';f.style.overflow='hidden';} if(b){b.style.flex='1 1 auto';b.style.overflowY='auto';b.style.overflowX='hidden';}}
    document.querySelectorAll('.modal').forEach(m=>{m.addEventListener('show.bs.modal',()=>prep(m));m.addEventListener('shown.bs.modal',()=>prep(m));});
});
</script>
</body>
</html>
