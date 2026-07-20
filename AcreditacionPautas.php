<?php














if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion ?? null;
$dbPrincipal    = $conn ?? null;
if (!$dbAcreditacion instanceof mysqli) { die('Error: no se encontró $conn_acreditacion en DB/conexion.php'); }
if (!$dbPrincipal instanceof mysqli) { die('Error: no se encontró $conn en DB/conexion.php'); }
if (!isset($_SESSION['id_usuario'])) { header('Location: index.php'); exit(); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }








if (!defined('SMTP_ACREDITACION_EMAIL_ORIGEN')) {
    define('SMTP_ACREDITACION_EMAIL_ORIGEN', 'web.acreditacion@cormupa.cl');
}
if (!defined('SMTP_ACREDITACION_FROM_NAME')) {
    define('SMTP_ACREDITACION_FROM_NAME', 'Información de Acreditación APS');
}
$acreditacionBaseUrl = trim((string)(getenv('ACREDITACION_BASE_URL') ?: ''));
if ($acreditacionBaseUrl === '') {
    $acreditacionEsHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $acreditacionHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $acreditacionDirectorio = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $acreditacionBaseUrl = ($acreditacionEsHttps ? 'https' : 'http') . '://' . $acreditacionHost . $acreditacionDirectorio;
}
$acreditacionBaseUrl = rtrim($acreditacionBaseUrl, '/');
if (!defined('ACREDITACION_CORREO_LOGO_URL')) {
    define('ACREDITACION_CORREO_LOGO_URL', $acreditacionBaseUrl . '/img/LogoCorp.png');
}
if (!defined('ACREDITACION_CORREO_PORTAL_URL')) {
    define('ACREDITACION_CORREO_PORTAL_URL', $acreditacionBaseUrl . '/AcreditacionMisPautas.php');
}
if (!defined('ACREDITACION_INTENTAR_ENVIO_INMEDIATO')) {
    define('ACREDITACION_INTENTAR_ENVIO_INMEDIATO', true);
}




function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function limpiar($v): string { return trim((string)$v); }
function entero($v, int $d = 0): int { return is_numeric($v) ? (int)$v : $d; }
function decimalValor($v, float $d = 0): float { if ($v === null || $v === '') return $d; $v = str_replace(',', '.', (string)$v); return is_numeric($v) ? (float)$v : $d; }
function nullableInt($v): ?int { $v = entero($v); return $v > 0 ? $v : null; }
function normalizarFecha(?string $f): ?string { $f = trim((string)$f); if ($f === '') return null; $ts = strtotime($f); return $ts ? date('Y-m-d', $ts) : null; }
function fechaChile(?string $f): string { if (!$f) return '-'; $ts = strtotime($f); return $ts ? date('d-m-Y', $ts) : '-'; }
function cortarTexto($txt, int $n = 120): string { $txt = trim((string)$txt); if ($txt === '') return ''; return function_exists('mb_strimwidth') ? mb_strimwidth($txt, 0, $n, '...', 'UTF-8') : (strlen($txt) > $n ? substr($txt, 0, $n-3).'...' : $txt); }
function validarCsrf(): bool { return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']); }
function bindParams(mysqli_stmt $stmt, string $types, array $params): bool { $refs=[]; foreach($params as $k=>$v){$refs[$k]=&$params[$k];} return $types==='' ? true : $stmt->bind_param($types, ...$refs); }
function dbTypes(array $vals): string { $t=''; foreach($vals as $v){ $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); } return $t; }
function existeTabla(mysqli $db, string $tabla): bool { if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla))return false; $r=$db->query("SHOW TABLES LIKE '".$db->real_escape_string($tabla)."'"); return $r && $r->num_rows>0; }
function columnasTabla(mysqli $db, string $tabla): array { if(!existeTabla($db,$tabla)) return []; $cols=[]; $r=$db->query("SHOW COLUMNS FROM `{$tabla}`"); if($r){while($row=$r->fetch_assoc()){$cols[]=$row['Field'];}} return $cols; }
function existeColumna(mysqli $db, string $tabla, string $col): bool { return in_array($col, columnasTabla($db,$tabla), true); }
function columnaDisponible(mysqli $db, string $tabla, array $posibles): ?string { $cols=columnasTabla($db,$tabla); foreach($posibles as $c){if(in_array($c,$cols,true))return $c;} return null; }
function enumColumnaIncluye(mysqli $db, string $tabla, string $columna, string $valor): bool {
    if(!preg_match('/^[a-zA-Z0-9_]+$/',$tabla) || !preg_match('/^[a-zA-Z0-9_]+$/',$columna)) return false;
    if(!existeTabla($db,$tabla)) return false;
    $res=$db->query("SHOW COLUMNS FROM `{$tabla}` LIKE '".$db->real_escape_string($columna)."'");
    if(!$res || !$row=$res->fetch_assoc()) return false;
    return strpos((string)($row['Type']??''), "'".$valor."'") !== false;
}
function normalizarCodigo(string $txt): string { $txt=strtoupper(trim($txt)); $txt=str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'],['A','E','I','O','U','N','U'],$txt); $txt=preg_replace('/[^A-Z0-9]+/','-',$txt); return trim(preg_replace('/-+/', '-', (string)$txt), '-'); }
function inicialesPalabrasClave(string $nombre): string {
    $nombre = strtoupper(trim($nombre));
    $nombre = str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'], ['A','E','I','O','U','N','U'], $nombre);
    $palabras = preg_split('/[^A-Z0-9]+/', $nombre, -1, PREG_SPLIT_NO_EMPTY);
    $stop = ['DE'=>1,'DEL'=>1,'LA'=>1,'LAS'=>1,'EL'=>1,'LOS'=>1,'Y'=>1,'E'=>1,'O'=>1,'U'=>1,'A'=>1,'EN'=>1,'POR'=>1,'PARA'=>1,'CON'=>1,'SIN'=>1,'AL'=>1];
    $ini = '';
    foreach ($palabras as $w) {
        if (isset($stop[$w])) { continue; }
        if (strlen($w) >= 5) { $ini .= substr($w, 0, 1); }
    }
    if ($ini === '') {
        foreach ($palabras as $w) { if (!isset($stop[$w]) && $w !== '') { $ini .= substr($w, 0, 1); } }
    }
    return $ini !== '' ? $ini : 'PAUTA';
}
function sanitizarCodigoPautaAutomatico(string $txt): string {
    $txt = strtoupper(trim($txt));
    $txt = str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'], ['A','E','I','O','U','N','U'], $txt);
    $txt = preg_replace('/[^A-Z0-9.\-_]+/', '-', $txt);
    $txt = preg_replace('/-+/', '-', (string)$txt);
    return trim((string)$txt, '-');
}
function normalizarVersionPauta(string $version): string {
    $version = trim($version);
    $version = str_replace(',', '.', $version);
    $version = str_ireplace('o', '0', $version);  
    $version = preg_replace('/[^0-9A-Za-z.\-_]+/', '', $version);
    return $version !== '' ? $version : '1.0';
}
function generarCodigoAutomaticoPauta(string $nombre, string $version): string {
    $version = normalizarVersionPauta($version);
    return sanitizarCodigoPautaAutomatico(inicialesPalabrasClave($nombre) . '-' . $version);
}
function codigoUnicoPauta(mysqli $db, string $codigoBase, int $idActual = 0): string {
    $codigoBase = sanitizarCodigoPautaAutomatico($codigoBase);
    if ($codigoBase === '') { $codigoBase = 'PAUTA-1-0'; }
    $codigo = $codigoBase;
    $n = 2;
    while (true) {
        $sql = 'SELECT id FROM acreditacion_observacion_instrumentos WHERE codigo = ?' . ($idActual > 0 ? ' AND id <> ?' : '') . ' LIMIT 1';
        $stmt = $db->prepare($sql);
        if (!$stmt) { return $codigo; }
        if ($idActual > 0) { $stmt->bind_param('si', $codigo, $idActual); } else { $stmt->bind_param('s', $codigo); }
        $stmt->execute();
        $existe = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if (!$existe) { return $codigo; }
        $codigo = $codigoBase . '-' . $n;
        $n++;
    }
}
function correoValido(?string $c): bool { return filter_var(trim((string)$c), FILTER_VALIDATE_EMAIL) !== false; }

function usuarioTienePermiso($menu_item, $componente = null): bool {
    $mp = $_SESSION['menu_permissions'] ?? [];
    if ($componente !== null) return isset($mp[$menu_item]) && in_array($componente, (array)$mp[$menu_item], true);
    return isset($mp[$menu_item]);
}
function tienePermisoAcreditacion(?string $componente = null): bool {
    $mods = ['Acreditación','Acreditacion','Acreditación APS','Acreditacion APS','Calidad y Acreditación'];
    foreach($mods as $m){ if($componente===null && usuarioTienePermiso($m)) return true; if($componente!==null && usuarioTienePermiso($m,$componente)) return true; }
    return false;
}
function usuarioActualId(): int { return (int)($_SESSION['id_usuario'] ?? 0); }
function esAdminSesion(): bool { $rol=(int)($_SESSION['tipos_roles'] ?? $_SESSION['rol_id'] ?? 0); $rn=strtolower((string)($_SESSION['rol_nombre'] ?? $_SESSION['nombre_rol'] ?? '')); return $rol===1 || strpos($rn,'admin')!==false || strpos($rn,'super')!==false; }

function insertarRegistro(mysqli $db, string $tabla, array $data): int {
    $cols = array_keys($data);
    foreach($cols as $c){ if(!preg_match('/^[a-zA-Z0-9_]+$/',$c)) throw new Exception('Columna inválida: '.$c); }
    $sql = "INSERT INTO `{$tabla}` (`".implode('`,`',$cols)."`) VALUES (".implode(',', array_fill(0,count($cols),'?')).")";
    $stmt=$db->prepare($sql); if(!$stmt) throw new Exception($db->error);
    $vals=array_values($data); bindParams($stmt, dbTypes($vals), $vals);
    if(!$stmt->execute()){ $err=$stmt->error; $stmt->close(); throw new Exception($err); }
    $id=(int)$stmt->insert_id; if($id<=0) $id=(int)$db->insert_id; $stmt->close(); return $id;
}
function actualizarRegistro(mysqli $db, string $tabla, array $data, string $where, array $whereParams): bool {
    $sets=[]; foreach(array_keys($data) as $c){ if(!preg_match('/^[a-zA-Z0-9_]+$/',$c)) throw new Exception('Columna inválida: '.$c); $sets[]="`{$c}` = ?"; }
    $sql="UPDATE `{$tabla}` SET ".implode(', ',$sets)." WHERE {$where}"; $stmt=$db->prepare($sql); if(!$stmt) throw new Exception($db->error);
    $vals=array_merge(array_values($data), $whereParams); bindParams($stmt, dbTypes($vals), $vals);
    $ok=$stmt->execute(); if(!$ok){$err=$stmt->error; $stmt->close(); throw new Exception($err);} $stmt->close(); return true;
}

function textoModalidad(string $m): string {
    return [
        'observacion_responsable'=>'Observación en terreno',
        'responsable_aplica'=>'Responsable aplica en unidad',
        'autoaplicada'=>'Autoaplicada por funcionario',
        'formulario'=>'Formulario digital',
        'lms_induccion'=>'Inducción institucional',
        'curso'=>'Evaluación digital',
    ][$m] ?? 'Observación en terreno';
}
function badgeModalidad(string $m): string {
    $d=[
        'observacion_responsable'=>['Observación','primary','clipboard-check'],
        'responsable_aplica'=>['Responsable aplica','info','person-check'],
        'autoaplicada'=>['Autoaplicada','success','person-lines-fill'],
        'formulario'=>['Formulario','primary','window-sidebar'],
        'lms_induccion'=>['Inducción','warning','mortarboard'],
        'curso'=>['Evaluación','dark','clipboard2-check'],
    ][$m] ?? ['Observación','primary','clipboard-check'];
    return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle"><i class="bi bi-'.$d[2].' me-1"></i>'.h($d[0]).'</span>';
}
function badgeEstado(string $e): string { $d=['vigente'=>['Vigente','success'],'borrador'=>['Borrador','warning'],'inactivo'=>['Inactivo','secondary'],'eliminado'=>['Eliminado','danger']][$e] ?? ['Sin estado','secondary']; return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle">'.h($d[0]).'</span>'; }




function asegurarTablasEmpresariales(mysqli $db): array {
    $errores=[]; $queries=[];
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumentos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        establecimiento_id INT NULL,
        pauta_id INT NULL, caracteristica_id INT NULL, elemento_id INT NULL, punto_verificacion_id INT NULL,
        tipo_instrumento ENUM('digital','formulario','consolidado_excel','mixto','induccion') NOT NULL DEFAULT 'digital',
        modalidad_pauta ENUM('observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso') NOT NULL DEFAULT 'observacion_responsable',
        codigo VARCHAR(80) NOT NULL, nombre VARCHAR(255) NOT NULL, descripcion TEXT NULL, origen_documento VARCHAR(255) NULL,
        fecha_creacion_pauta DATE NULL, fecha_proxima_revision DATE NULL, fecha_inicio_publicacion DATE NULL, fecha_vencimiento_global DATE NULL,
        tiempo_estimado_minutos INT UNSIGNED NOT NULL DEFAULT 15, plazo_cumplimiento_dias INT UNSIGNED NOT NULL DEFAULT 5,
        tipo_sujeto_evaluado ENUM('funcionario','paciente','unidad','documento') NOT NULL DEFAULT 'funcionario',
        requiere_rut_paciente TINYINT(1) NOT NULL DEFAULT 0, requiere_firma TINYINT(1) NULL DEFAULT NULL,
        notificar_asignacion TINYINT(1) NOT NULL DEFAULT 1, notificar_vencimiento TINYINT(1) NOT NULL DEFAULT 1, dias_aviso_vencimiento INT UNSIGNED NOT NULL DEFAULT 3,
        requiere_material_lms TINYINT(1) NOT NULL DEFAULT 0, puntaje_aprobacion DECIMAL(5,2) NOT NULL DEFAULT 70.00, permite_reintento TINYINT(1) NOT NULL DEFAULT 1, intentos_maximos INT UNSIGNED NOT NULL DEFAULT 3,
        version VARCHAR(50) NULL DEFAULT '1.0', version_de_id INT NULL, es_version_actual TINYINT(1) NOT NULL DEFAULT 1,
        bloqueada_por_version TINYINT(1) NOT NULL DEFAULT 0, bloqueada_at DATETIME NULL, bloqueada_por INT NULL,
        umbral_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 75.00, estado ENUM('borrador','vigente','inactivo') NOT NULL DEFAULT 'borrador',
        eliminado TINYINT(1) NOT NULL DEFAULT 0, deleted_at DATETIME NULL, deleted_by INT NULL, deleted_reason TEXT NULL,
        creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_codigo (codigo), INDEX idx_establecimiento (establecimiento_id), INDEX idx_estado (estado), INDEX idx_modalidad (modalidad_pauta), INDEX idx_vencimiento (fecha_vencimiento_global)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumento_establecimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        establecimiento_id INT NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_instrumento_establecimiento (instrumento_id, establecimiento_id),
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_establecimiento (establecimiento_id),
        CONSTRAINT fk_obs_inst_est_inst FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_instrumento_puntos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        instrumento_id INT NOT NULL,
        elemento_id INT NULL,
        punto_verificacion_id INT NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_instrumento_punto (instrumento_id, punto_verificacion_id),
        INDEX idx_instrumento (instrumento_id),
        INDEX idx_elemento (elemento_id),
        INDEX idx_punto (punto_verificacion_id),
        CONSTRAINT fk_obs_inst_puntos_inst FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_items (
        id INT AUTO_INCREMENT PRIMARY KEY, instrumento_id INT NOT NULL, orden INT NOT NULL DEFAULT 0,
        criterio TEXT NOT NULL, ayuda TEXT NULL, obligatorio TINYINT(1) NOT NULL DEFAULT 1, requiere_fecha TINYINT(1) NOT NULL DEFAULT 0,
        tipo_respuesta ENUM('cumple_no_cumple','si_no','valor_numerico') NOT NULL DEFAULT 'cumple_no_cumple',
        tipo_pregunta_lms ENUM('ninguna','opcion_unica','opcion_multiple','verdadero_falso','texto_libre') NOT NULL DEFAULT 'ninguna', puntaje DECIMAL(6,2) NOT NULL DEFAULT 1.00, retroalimentacion TEXT NULL,
        seccion_formulario VARCHAR(220) NULL, tipo_campo_formulario ENUM('criterio','texto_corto','texto_largo','fecha','fecha_hora','numero','selector','rut','firma') NOT NULL DEFAULT 'criterio',
        activo TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), CONSTRAINT fk_obs_items_inst_emp FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_item_opciones (
        id INT AUTO_INCREMENT PRIMARY KEY, item_id INT NOT NULL, orden INT NOT NULL DEFAULT 0, texto_opcion TEXT NOT NULL, valor_opcion VARCHAR(80) NULL, es_correcta TINYINT(1) NOT NULL DEFAULT 0, activo TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_item (item_id), CONSTRAINT fk_obs_item_opc_emp FOREIGN KEY (item_id) REFERENCES acreditacion_observacion_items(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_lms_materiales (
        id INT AUTO_INCREMENT PRIMARY KEY, instrumento_id INT NOT NULL,
        tipo_material ENUM('video','lectura','imagen','pdf','link','archivo') NOT NULL DEFAULT 'lectura', titulo VARCHAR(220) NOT NULL, descripcion TEXT NULL, url TEXT NULL, archivo_path VARCHAR(500) NULL,
        orden INT NOT NULL DEFAULT 0, obligatorio TINYINT(1) NOT NULL DEFAULT 1, activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), CONSTRAINT fk_lms_mat_inst_emp FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_formulario_slides_intro (
        id INT AUTO_INCREMENT PRIMARY KEY, instrumento_id INT NOT NULL,
        titulo VARCHAR(220) NOT NULL, subtitulo VARCHAR(220) NULL, descripcion TEXT NULL,
        icono VARCHAR(80) NULL, tema VARCHAR(40) NOT NULL DEFAULT 'primary', orden INT NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1, creado_por INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), CONSTRAINT fk_form_slide_inst FOREIGN KEY (instrumento_id) REFERENCES acreditacion_observacion_instrumentos(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_lms_lotes_asignacion (
        id INT AUTO_INCREMENT PRIMARY KEY, instrumento_id INT NOT NULL, tipo_lote ENUM('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica', nombre_lote VARCHAR(220) NULL,
        establecimiento_id INT NULL, unidad_evaluada VARCHAR(180) NULL, fecha_inicio DATE NULL, fecha_limite DATE NULL, total_asignados INT NOT NULL DEFAULT 0, instrucciones TEXT NULL, creado_por INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), INDEX idx_fecha_limite (fecha_limite)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_asignaciones (
        id INT AUTO_INCREMENT PRIMARY KEY, lote_id INT NULL, instrumento_id INT NOT NULL, establecimiento_id INT NULL, punto_verificacion_id INT NULL,
        tipo_asignacion ENUM('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica', unidad_evaluada VARCHAR(180) NULL,
        asignado_a_usuario_id INT NOT NULL, usuario_destinatario_id INT NULL, requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0, asignado_por INT NOT NULL, fecha_asignacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fecha_inicio DATE NULL, fecha_limite DATE NULL, instrucciones TEXT NULL, estado ENUM('pendiente','en_proceso','finalizada','vencida','anulada') NOT NULL DEFAULT 'pendiente', notificado_at DATETIME NULL, recordatorio_vencimiento_at DATETIME NULL, finalizada_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), INDEX idx_usuario (asignado_a_usuario_id), INDEX idx_destinatario (usuario_destinatario_id), INDEX idx_estado (estado), INDEX idx_fecha_limite (fecha_limite)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_observacion_aplicaciones (
        id INT AUTO_INCREMENT PRIMARY KEY, asignacion_id INT NULL, instrumento_id INT NOT NULL, establecimiento_id INT NULL, unidad_evaluada VARCHAR(180) NULL, fecha_observacion DATE NULL,
        rut_paciente VARCHAR(15) NULL, nombre_paciente VARCHAR(180) NULL, rut_funcionario_observado VARCHAR(15) NULL, funcionario_observado VARCHAR(180) NULL, aplicado_por INT NULL, fecha_inicio DATETIME NULL, fecha_cierre DATETIME NULL,
        porcentaje_cumplimiento DECIMAL(7,2) NULL, cumple TINYINT(1) NULL, estado ENUM('pendiente','en_proceso','finalizada','anulada') NOT NULL DEFAULT 'pendiente', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_instrumento (instrumento_id), INDEX idx_asignacion (asignacion_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_lms_respuestas_detalle (
        id INT AUTO_INCREMENT PRIMARY KEY, aplicacion_id INT NOT NULL, item_id INT NOT NULL, opcion_id INT NULL, respuesta_texto TEXT NULL, es_correcta TINYINT(1) NULL, puntaje_obtenido DECIMAL(7,2) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_aplicacion (aplicacion_id), INDEX idx_item (item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_correos_cola (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tipo VARCHAR(80) NOT NULL DEFAULT 'general',
        correo_origen VARCHAR(180) NULL DEFAULT 'web.acreditacion@cormupa.cl',
        nombre_origen VARCHAR(220) NULL DEFAULT 'Información de Acreditación APS',
        destinatario_email VARCHAR(180) NOT NULL,
        destinatario_nombre VARCHAR(220) NULL,
        asunto VARCHAR(255) NOT NULL,
        cuerpo_html MEDIUMTEXT NOT NULL,
        cuerpo_texto MEDIUMTEXT NULL,
        usuario_id INT NULL,
        instrumento_id INT NULL,
        asignacion_id INT NULL,
        estado ENUM('pendiente','enviado','error','cancelado') NOT NULL DEFAULT 'pendiente',
        intentos INT NOT NULL DEFAULT 0,
        ultimo_error TEXT NULL,
        enviado_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_estado (estado),
        INDEX idx_tipo (tipo),
        INDEX idx_correo_origen (correo_origen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $queries[]="CREATE TABLE IF NOT EXISTS acreditacion_auditoria_detallada (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, usuario_id INT NULL, modulo VARCHAR(120) NOT NULL, accion VARCHAR(80) NOT NULL, tabla_afectada VARCHAR(120) NULL, registro_id INT NULL, detalle TEXT NULL, datos_anteriores MEDIUMTEXT NULL, datos_nuevos MEDIUMTEXT NULL, ip_usuario VARCHAR(80) NULL, user_agent TEXT NULL, restaurado TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_accion (accion), INDEX idx_tabla (tabla_afectada, registro_id), INDEX idx_usuario (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    foreach($queries as $q){ if(!$db->query($q)) $errores[]=$db->error; }

    if(existeColumna($db,'acreditacion_observacion_instrumentos','tipo_instrumento') && !enumColumnaIncluye($db,'acreditacion_observacion_instrumentos','tipo_instrumento','formulario')){
        if(!$db->query("ALTER TABLE acreditacion_observacion_instrumentos MODIFY COLUMN tipo_instrumento ENUM('digital','formulario','consolidado_excel','mixto','induccion') NOT NULL DEFAULT 'digital'")) $errores[]=$db->error;
    }
    if(existeColumna($db,'acreditacion_observacion_instrumentos','modalidad_pauta') && !enumColumnaIncluye($db,'acreditacion_observacion_instrumentos','modalidad_pauta','formulario')){
        if(!$db->query("ALTER TABLE acreditacion_observacion_instrumentos MODIFY COLUMN modalidad_pauta ENUM('observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso') NOT NULL DEFAULT 'observacion_responsable'")) $errores[]=$db->error;
    }

    $alters=[
        ['acreditacion_observacion_instrumentos','establecimiento_id',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN establecimiento_id INT NULL AFTER id"],
        ['acreditacion_observacion_instrumentos','modalidad_pauta',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN modalidad_pauta ENUM('observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso') NOT NULL DEFAULT 'observacion_responsable' AFTER tipo_instrumento"],
        ['acreditacion_observacion_instrumentos','fecha_inicio_publicacion',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN fecha_inicio_publicacion DATE NULL AFTER fecha_proxima_revision"],
        ['acreditacion_observacion_instrumentos','fecha_vencimiento_global',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN fecha_vencimiento_global DATE NULL AFTER fecha_inicio_publicacion"],
        ['acreditacion_observacion_instrumentos','notificar_asignacion',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN notificar_asignacion TINYINT(1) NOT NULL DEFAULT 1 AFTER requiere_firma"],
        ['acreditacion_observacion_instrumentos','notificar_vencimiento',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN notificar_vencimiento TINYINT(1) NOT NULL DEFAULT 1 AFTER notificar_asignacion"],
        ['acreditacion_observacion_instrumentos','dias_aviso_vencimiento',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN dias_aviso_vencimiento INT UNSIGNED NOT NULL DEFAULT 3 AFTER notificar_vencimiento"],
        ['acreditacion_observacion_instrumentos','requiere_material_lms',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN requiere_material_lms TINYINT(1) NOT NULL DEFAULT 0 AFTER dias_aviso_vencimiento"],
        ['acreditacion_observacion_instrumentos','puntaje_aprobacion',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN puntaje_aprobacion DECIMAL(5,2) NOT NULL DEFAULT 70.00 AFTER requiere_material_lms"],
        ['acreditacion_observacion_instrumentos','permite_reintento',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN permite_reintento TINYINT(1) NOT NULL DEFAULT 1 AFTER puntaje_aprobacion"],
        ['acreditacion_observacion_instrumentos','intentos_maximos',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN intentos_maximos INT UNSIGNED NOT NULL DEFAULT 3 AFTER permite_reintento"],
        ['acreditacion_observacion_instrumentos','version_de_id',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN version_de_id INT NULL AFTER version"],
        ['acreditacion_observacion_instrumentos','es_version_actual',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN es_version_actual TINYINT(1) NOT NULL DEFAULT 1 AFTER version_de_id"],
        ['acreditacion_observacion_instrumentos','bloqueada_por_version',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN bloqueada_por_version TINYINT(1) NOT NULL DEFAULT 0 AFTER es_version_actual"],
        ['acreditacion_observacion_instrumentos','bloqueada_at',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN bloqueada_at DATETIME NULL AFTER bloqueada_por_version"],
        ['acreditacion_observacion_instrumentos','bloqueada_por',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN bloqueada_por INT NULL AFTER bloqueada_at"],
        ['acreditacion_observacion_instrumentos','eliminado',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN eliminado TINYINT(1) NOT NULL DEFAULT 0 AFTER estado"],
        ['acreditacion_observacion_instrumentos','deleted_at',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN deleted_at DATETIME NULL AFTER eliminado"],
        ['acreditacion_observacion_instrumentos','deleted_by',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN deleted_by INT NULL AFTER deleted_at"],
        ['acreditacion_observacion_instrumentos','deleted_reason',"ALTER TABLE acreditacion_observacion_instrumentos ADD COLUMN deleted_reason TEXT NULL AFTER deleted_by"],
        ['acreditacion_observacion_items','tipo_pregunta_lms',"ALTER TABLE acreditacion_observacion_items ADD COLUMN tipo_pregunta_lms ENUM('ninguna','opcion_unica','opcion_multiple','verdadero_falso','texto_libre') NOT NULL DEFAULT 'ninguna' AFTER tipo_respuesta"],
        ['acreditacion_observacion_items','puntaje',"ALTER TABLE acreditacion_observacion_items ADD COLUMN puntaje DECIMAL(6,2) NOT NULL DEFAULT 1.00 AFTER tipo_pregunta_lms"],
        ['acreditacion_observacion_items','retroalimentacion',"ALTER TABLE acreditacion_observacion_items ADD COLUMN retroalimentacion TEXT NULL AFTER puntaje"],
        ['acreditacion_observacion_items','seccion_formulario',"ALTER TABLE acreditacion_observacion_items ADD COLUMN seccion_formulario VARCHAR(220) NULL AFTER retroalimentacion"],
        ['acreditacion_observacion_items','tipo_campo_formulario',"ALTER TABLE acreditacion_observacion_items ADD COLUMN tipo_campo_formulario ENUM('criterio','texto_corto','texto_largo','fecha','fecha_hora','numero','selector','rut','firma') NOT NULL DEFAULT 'criterio' AFTER seccion_formulario"],
        ['acreditacion_observacion_asignaciones','lote_id',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN lote_id INT NULL AFTER id"],
        ['acreditacion_observacion_asignaciones','tipo_asignacion',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN tipo_asignacion ENUM('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica' AFTER punto_verificacion_id"],
        ['acreditacion_observacion_asignaciones','usuario_destinatario_id',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN usuario_destinatario_id INT NULL AFTER asignado_a_usuario_id"],
        ['acreditacion_observacion_asignaciones','requiere_respuesta_personal',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN requiere_respuesta_personal TINYINT(1) NOT NULL DEFAULT 0 AFTER usuario_destinatario_id"],
        ['acreditacion_observacion_asignaciones','notificado_at',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN notificado_at DATETIME NULL AFTER estado"],
        ['acreditacion_observacion_asignaciones','recordatorio_vencimiento_at',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN recordatorio_vencimiento_at DATETIME NULL AFTER notificado_at"],
        ['acreditacion_observacion_asignaciones','finalizada_at',"ALTER TABLE acreditacion_observacion_asignaciones ADD COLUMN finalizada_at DATETIME NULL AFTER recordatorio_vencimiento_at"],
        ['acreditacion_correos_cola','correo_origen',"ALTER TABLE acreditacion_correos_cola ADD COLUMN correo_origen VARCHAR(180) NULL DEFAULT 'web.acreditacion@cormupa.cl' AFTER tipo"],
        ['acreditacion_correos_cola','nombre_origen',"ALTER TABLE acreditacion_correos_cola ADD COLUMN nombre_origen VARCHAR(220) NULL DEFAULT 'Información de Acreditación APS' AFTER correo_origen"],
    ];
    foreach($alters as $a){ [$t,$c,$sql]=$a; if(!existeColumna($db,$t,$c)){ if(!$db->query($sql)) $errores[]=$db->error; } }
    if(existeColumna($db,'acreditacion_observacion_instrumentos','establecimiento_id')){
        $resIdx = $db->query("SHOW INDEX FROM acreditacion_observacion_instrumentos WHERE Key_name = 'idx_establecimiento'");
        if($resIdx && $resIdx->num_rows === 0){
            if(!$db->query("ALTER TABLE acreditacion_observacion_instrumentos ADD INDEX idx_establecimiento (establecimiento_id)")) $errores[]=$db->error;
        }
    }

     
     
    if(existeTabla($db,'acreditacion_observacion_instrumento_establecimientos') && existeColumna($db,'acreditacion_observacion_instrumentos','establecimiento_id')){
        $sqlMigraEst = "INSERT IGNORE INTO acreditacion_observacion_instrumento_establecimientos (instrumento_id, establecimiento_id, activo)
                        SELECT id, establecimiento_id, 1
                        FROM acreditacion_observacion_instrumentos
                        WHERE establecimiento_id IS NOT NULL AND establecimiento_id > 0";
        if(!$db->query($sqlMigraEst)) $errores[]=$db->error;
    }
    return $errores;
}

function registrarAuditoria(mysqli $db, int $usuarioId, string $accion, string $tabla, ?int $registroId, string $detalle, ?array $antes=null, ?array $despues=null): void {
    if(!existeTabla($db,'acreditacion_auditoria_detallada')) return;
    $ip=$_SERVER['REMOTE_ADDR']??''; $ua=$_SERVER['HTTP_USER_AGENT']??'';
    $a=$antes?json_encode($antes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null; $d=$despues?json_encode($despues,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;
    try { insertarRegistro($db,'acreditacion_auditoria_detallada',['usuario_id'=>$usuarioId,'modulo'=>'Diseñador Empresarial de Pautas','accion'=>$accion,'tabla_afectada'=>$tabla,'registro_id'=>$registroId,'detalle'=>$detalle,'datos_anteriores'=>$a,'datos_nuevos'=>$d,'ip_usuario'=>$ip,'user_agent'=>$ua]); } catch(Exception $e) {}
}
function htmlCorreoBase(string $titulo, string $contenido, string $botonTexto='', string $botonUrl=''): string {
    $tituloSeguro = h($titulo);
    $logoUrl = h(ACREDITACION_CORREO_LOGO_URL);
    $portalUrl = $botonUrl !== '' ? h($botonUrl) : h(ACREDITACION_CORREO_PORTAL_URL);
    $boton = ($botonTexto !== '')
        ? '<div style="text-align:center;padding:8px 0 0 0;"><a href="'.$portalUrl.'" style="display:inline-block;background:linear-gradient(135deg,#0b5ed7 0%,#003e7a 100%);color:#ffffff;text-decoration:none;padding:14px 24px;border-radius:14px;font-weight:800;font-size:14px;letter-spacing:.2px;box-shadow:0 8px 18px rgba(0,62,122,.24);">'.h($botonTexto).'</a></div>'
        : '';

    return '<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>'.$tituloSeguro.'</title>
</head>
<body style="margin:0;padding:0;background:#eef3f8;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;margin:0;padding:24px 0;">
<tr>
<td align="center">
<table role="presentation" width="700" cellpadding="0" cellspacing="0" style="width:700px;max-width:700px;background:#ffffff;border:1px solid #d9e4f1;border-radius:24px;overflow:hidden;box-shadow:0 14px 36px rgba(15,23,42,.10);">
<tr>
<td style="background:linear-gradient(135deg,#003e7a 0%,#0b5ed7 100%);padding:26px 30px;border-bottom:5px solid #ffcc00;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
<tr>
<td style="vertical-align:middle;">
<table role="presentation" cellpadding="0" cellspacing="0">
<tr>
<td style="padding-right:14px;vertical-align:middle;"><img src="'.$logoUrl.'" alt="Logo APS CORMUPA" style="display:block;width:74px;max-width:74px;height:auto;background:#ffffff;border-radius:14px;padding:8px;"></td>
<td style="vertical-align:middle;">
<div style="font-size:22px;font-weight:800;color:#ffffff;line-height:1.2;">Información de Acreditación APS</div>
<div style="font-size:13px;color:#dbeafe;margin-top:4px;">Corporación Municipal de Punta Arenas · Área Salud</div>
<div style="font-size:12px;color:#bfdbfe;margin-top:6px;">Sistema de pautas, asignaciones, inducciones y evaluaciones</div>
</td>
</tr>
</table>
</td>
<td align="right" style="vertical-align:top;">
<span style="display:inline-block;background:rgba(255,255,255,.14);color:#ffffff;border:1px solid rgba(255,255,255,.24);padding:8px 12px;border-radius:999px;font-size:12px;font-weight:700;">Calidad y Acreditación</span>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td style="padding:32px 34px 18px 34px;">
<div style="background:linear-gradient(135deg,#eff6ff 0%,#ffffff 100%);border:1px solid #dbeafe;border-radius:18px;padding:18px 20px 16px 20px;">
<div style="font-size:21px;font-weight:800;color:#0f172a;line-height:1.3;margin:0 0 6px 0;">'.$tituloSeguro.'</div>
<div style="font-size:13px;color:#475569;">Notificación automática del sistema institucional CORMUPA.</div>
</div>
<div style="padding:24px 2px 12px 2px;font-size:15px;line-height:1.7;color:#334155;">
'.$contenido.'
</div>
'.$boton.'
<div style="margin-top:24px;background:#f8fafc;border:1px solid #dbe4ef;border-left:5px solid #ffcc00;border-radius:16px;padding:16px 18px;">
<div style="font-size:14px;font-weight:800;color:#003e7a;margin-bottom:6px;">Importante</div>
<div style="font-size:13px;color:#475569;line-height:1.65;">
Este mensaje fue generado automáticamente por la plataforma de acreditación de CORMUPA.<br>
<strong>No conteste este correo.</strong> Si necesita apoyo o más información, contacte al área responsable por los canales internos.
</div>
</div>
<div style="margin-top:22px;border-top:1px solid #e5e7eb;padding-top:14px;font-size:12px;color:#64748b;line-height:1.7;">
<strong>Acceso directo a la plataforma:</strong> <a href="'.h(ACREDITACION_CORREO_PORTAL_URL).'" style="color:#0b5ed7;text-decoration:none;">'.h(ACREDITACION_CORREO_PORTAL_URL).'</a><br>
<strong>Fecha de envío:</strong> '.h(date('d-m-Y H:i:s')).'<br>
<strong>Correo emisor:</strong> '.h(SMTP_ACREDITACION_EMAIL_ORIGEN).'
</div>
</td>
</tr>
<tr>
<td style="background:#0f172a;padding:18px 28px;text-align:center;">
<div style="font-size:12px;color:#dbeafe;font-weight:700;">CORMUPA · APS Salud · Calidad y Acreditación</div>
<div style="font-size:11px;color:#93c5fd;margin-top:5px;">Mensaje institucional automático · Punta Arenas</div>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>';
}
function cargarHelperCorreoAcreditacion(): bool {
    static $cargado = null;
    if ($cargado !== null) { return $cargado; }

    $rutas = [
        __DIR__ . '/mail/enviar_notificacion_acreditacion.php',
        __DIR__ . '/enviar_notificacion_acreditacion.php'
    ];

    foreach ($rutas as $ruta) {
        if (file_exists($ruta)) {
            require_once $ruta;
            $cargado = function_exists('enviarCorreoAcreditacionSMTP');
            return $cargado;
        }
    }

    $cargado = false;
    return false;
}

function procesarCorreoAcreditacionInmediato(mysqli $dbAcred, mysqli $dbPrincipal, int $correoId): bool {
    if ($correoId <= 0 || !ACREDITACION_INTENTAR_ENVIO_INMEDIATO || !cargarHelperCorreoAcreditacion()) {
        return false;
    }

    $stmt = $dbAcred->prepare("SELECT * FROM acreditacion_correos_cola WHERE id = ? AND estado = 'pendiente' LIMIT 1");
    if (!$stmt) { return false; }
    $stmt->bind_param('i', $correoId);
    $stmt->execute();
    $m = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$m) { return false; }

    $ok = enviarCorreoAcreditacionSMTP(
        $dbPrincipal,
        trim((string)($m['destinatario_email'] ?? '')),
        trim((string)($m['destinatario_nombre'] ?? '')),
        trim((string)($m['asunto'] ?? 'Notificación de Acreditación APS')),
        (string)($m['cuerpo_html'] ?? ''),
        (string)($m['cuerpo_texto'] ?? ''),
        true
    );

    if ($ok) {
        $upd = $dbAcred->prepare("UPDATE acreditacion_correos_cola
            SET estado = 'enviado', enviado_at = NOW(), intentos = intentos + 1, ultimo_error = NULL
            WHERE id = ?");
    } else {
        $upd = $dbAcred->prepare("UPDATE acreditacion_correos_cola
            SET estado = CASE WHEN intentos + 1 >= 5 THEN 'error' ELSE 'pendiente' END,
                intentos = intentos + 1,
                ultimo_error = 'No fue posible enviar inmediatamente. Revisar SMTP/PHPMailer o procesar cola.'
            WHERE id = ?");
    }
    if ($upd) { $upd->bind_param('i', $correoId); $upd->execute(); $upd->close(); }

    return $ok;
}

function encolarCorreo(mysqli $db, string $para, string $nombre, string $asunto, string $html, string $tipo='general', ?int $usuarioId=null, ?int $instrumentoId=null, ?int $asignacionId=null): ?int {
    if(!correoValido($para) || !existeTabla($db,'acreditacion_correos_cola')) return null;

    $data = [
        'tipo'=>$tipo,
        'destinatario_email'=>trim($para),
        'destinatario_nombre'=>$nombre,
        'asunto'=>$asunto,
        'cuerpo_html'=>$html,
        'cuerpo_texto'=>strip_tags(str_replace(['<br>','<br/>','<br />'], "\n", $html)),
        'usuario_id'=>$usuarioId,
        'instrumento_id'=>$instrumentoId,
        'asignacion_id'=>$asignacionId,
        'estado'=>'pendiente'
    ];

    if (existeColumna($db, 'acreditacion_correos_cola', 'correo_origen')) {
        $data['correo_origen'] = SMTP_ACREDITACION_EMAIL_ORIGEN;
    }
    if (existeColumna($db, 'acreditacion_correos_cola', 'nombre_origen')) {
        $data['nombre_origen'] = SMTP_ACREDITACION_FROM_NAME;
    }

    try {
        $correoId = insertarRegistro($db,'acreditacion_correos_cola',$data);

        global $dbPrincipal;
        if ($dbPrincipal instanceof mysqli) {
            procesarCorreoAcreditacionInmediato($db, $dbPrincipal, $correoId);
        }

        return $correoId;
    } catch(Exception $e) {
        return null;
    }
}

function usuarioCorreo(mysqli $db, int $id): array {
    if($id<=0 || !existeTabla($db,'usuarios')) return ['nombre'=>'Usuario '.$id,'correo'=>''];

    $idCol=columnaDisponible($db,'usuarios',['id_usuario','id','usuario_id']);
    if(!$idCol) return ['nombre'=>'Usuario '.$id,'correo'=>''];

    $nom=columnaDisponible($db,'usuarios',['nombre_completo','nombre','nombres','usuario','username','nombre_usuario']);
    $ape=columnaDisponible($db,'usuarios',['apellido','apellidos','apellido_paterno','apellido_materno']);
    $mail=columnaDisponible($db,'usuarios',[
        'correo','email','correo_electronico','correo_institucional','mail','email_usuario','correo_usuario','email_institucional'
    ]);

    $expr=$nom?"COALESCE(`{$nom}`,'')":"CAST(`{$idCol}` AS CHAR)";
    if($ape) $expr="TRIM(CONCAT_WS(' ',{$expr},COALESCE(`{$ape}`,'')))";
    $exprMail=$mail?"COALESCE(`{$mail}`,'')":"''";

    $stmt=$db->prepare("SELECT *, {$expr} AS nombre, {$exprMail} AS correo FROM usuarios WHERE `{$idCol}`=? LIMIT 1");
    if(!$stmt) return ['nombre'=>'Usuario '.$id,'correo'=>''];
    $stmt->bind_param('i',$id);
    $stmt->execute();
    $r=$stmt->get_result()->fetch_assoc();
    $stmt->close();

    $nombre = trim((string)($r['nombre']??'')) ?: 'Usuario '.$id;
    $correo = trim((string)($r['correo']??''));

    if($correo === '' && existeTabla($db,'funcionarios')){
        $funcMail = columnaDisponible($db,'funcionarios',[
            'correo','email','correo_electronico','correo_institucional','mail','email_funcionario','email_institucional'
        ]);
        if($funcMail){
            $funcIdCol = columnaDisponible($db,'funcionarios',['id_funcionario','id','funcionario_id']);
            $userFuncRef = columnaDisponible($db,'usuarios',['id_funcionario','funcionario_id']);
            if($funcIdCol && $userFuncRef && !empty($r[$userFuncRef])){
                $fid=(int)$r[$userFuncRef];
                if($fid>0 && ($st=$db->prepare("SELECT COALESCE(`{$funcMail}`,'') correo FROM funcionarios WHERE `{$funcIdCol}`=? LIMIT 1"))){
                    $st->bind_param('i',$fid); $st->execute(); $rr=$st->get_result()->fetch_assoc(); $st->close();
                    $correo = trim((string)($rr['correo']??''));
                }
            }
            if($correo === ''){
                $rutUserCol = columnaDisponible($db,'usuarios',['rut','run','rut_usuario','rut_funcionario']);
                $rutFuncCol = columnaDisponible($db,'funcionarios',['rut','run','rut_funcionario']);
                if($rutUserCol && $rutFuncCol && !empty($r[$rutUserCol])){
                    $rut=(string)$r[$rutUserCol];
                    if(($st=$db->prepare("SELECT COALESCE(`{$funcMail}`,'') correo FROM funcionarios WHERE REPLACE(REPLACE(UPPER(`{$rutFuncCol}`),'.',''),'-','') = REPLACE(REPLACE(UPPER(?),'.',''),'-','') LIMIT 1"))){
                        $st->bind_param('s',$rut); $st->execute(); $rr=$st->get_result()->fetch_assoc(); $st->close();
                        $correo = trim((string)($rr['correo']??''));
                    }
                }
            }
        }
    }

    return ['nombre'=>$nombre, 'correo'=>$correo];
}

function obtenerUsuarios(mysqli $db): array {
    if(!existeTabla($db,'usuarios')) return [];
    $idCol=columnaDisponible($db,'usuarios',['id_usuario','id','usuario_id']); if(!$idCol) return [];
    $nom=columnaDisponible($db,'usuarios',['nombre_completo','nombre','nombres','usuario','username','nombre_usuario']);
    $ape=columnaDisponible($db,'usuarios',['apellido','apellidos','apellido_paterno','apellido_materno']);
    $mail=columnaDisponible($db,'usuarios',[
        'correo','email','correo_electronico','correo_institucional','mail','email_usuario','correo_usuario','email_institucional'
    ]);
    $act=columnaDisponible($db,'usuarios',['activo','estado','habilitado']);
    $exprNombre=$nom?"COALESCE(`{$nom}`,'')":"CAST(`{$idCol}` AS CHAR)";
    if($ape) $exprNombre="TRIM(CONCAT_WS(' ',{$exprNombre},COALESCE(`{$ape}`,'')))";
    $exprCorreo=$mail?"COALESCE(`{$mail}`,'')":"''";
    $where=$act?"WHERE (`{$act}` IN (1,'1','activo','Activo','ACTIVO','habilitado','Habilitado') OR `{$act}` IS NULL)":"";
    $out=[]; 
    $sql="SELECT `{$idCol}` AS id, {$exprNombre} AS nombre, {$exprCorreo} AS correo FROM usuarios {$where} ORDER BY nombre ASC LIMIT 1200";
    if($res=$db->query($sql)){
        while($r=$res->fetch_assoc()){
            $id=(int)$r['id']; 
            if($id<=0) continue;
            $nombre=trim((string)($r['nombre']??'')) ?: 'Usuario '.$id;
            $correo=trim((string)($r['correo']??''));
            if($correo===''){
                $uc=usuarioCorreo($db,$id);
                $correo=trim((string)($uc['correo']??''));
                if($nombre==='Usuario '.$id && !empty($uc['nombre'])) $nombre=$uc['nombre'];
            }
            $label=$nombre;
            if($correo!=='') $label.=' · '.$correo;
            $out[]=['id'=>$id,'nombre'=>$label,'nombre_sin_correo'=>$nombre,'correo'=>$correo];
        }
    }
    usort($out, function($a,$b){ return strcasecmp($a['nombre_sin_correo'] ?? $a['nombre'], $b['nombre_sin_correo'] ?? $b['nombre']); });
    return $out;
}

function obtenerEstablecimientos(mysqli $db): array {
    $tabla=existeTabla($db,'establecimientos')?'establecimientos':(existeTabla($db,'establecimiento')?'establecimiento':''); if(!$tabla)return [];
    $id=columnaDisponible($db,$tabla,['id','id_establecimiento','establecimiento_id']); $nom=columnaDisponible($db,$tabla,['nombre','nombre_establecimiento','establecimiento','descripcion']); if(!$id||!$nom)return [];
    $out=[]; if($res=$db->query("SELECT `{$id}` AS id, `{$nom}` AS nombre FROM `{$tabla}` ORDER BY `{$nom}` ASC LIMIT 400")){while($r=$res->fetch_assoc()){if((int)$r['id']>0)$out[]=['id'=>(int)$r['id'],'nombre'=>trim((string)$r['nombre'])];}} return $out;
}

function idsDesdeValorMixto($valor): array {
    if(is_array($valor)) $raw=$valor;
    else $raw=preg_split('/[,\s;|]+/', (string)$valor, -1, PREG_SPLIT_NO_EMPTY);
    $ids=[];
    foreach($raw as $v){ $id=entero($v); if($id>0)$ids[$id]=$id; }
    return array_values($ids);
}

function obtenerEstablecimientosUsuario(mysqli $db, int $usuarioId, array $catalogoEstablecimientos=[]): array {
    if($usuarioId<=0) return [];
    $ids=[];
    $nombres=[];

    $agregarValor = function($valor) use (&$ids, &$nombres) {
        if(is_array($valor)){
            foreach($valor as $v){
                if(is_array($v)){
                    foreach(['id','id_establecimiento','establecimiento_id','id_ubicacion','ubicacion_id','id_sucursal','sucursal_id','nombre','nombre_establecimiento','establecimiento','ubicacion','sucursal'] as $kk){
                        if(isset($v[$kk])){
                            $vv=$v[$kk];
                            if(is_numeric($vv) && (int)$vv>0) $ids[(int)$vv]=(int)$vv;
                            else { $txt=trim((string)$vv); if($txt!=='') $nombres[]=$txt; }
                        }
                    }
                } else {
                    $txt=trim((string)$v);
                    if($txt==='') continue;
                    if(is_numeric($txt) && (int)$txt>0) $ids[(int)$txt]=(int)$txt;
                    else $nombres[]=$txt;
                }
            }
            return;
        }
        $txt=trim((string)$valor);
        if($txt==='') return;
        foreach(preg_split('/[;,|]+/', $txt, -1, PREG_SPLIT_NO_EMPTY) as $parte){
            $parte=trim($parte);
            if($parte==='') continue;
            if(is_numeric($parte) && (int)$parte>0) $ids[(int)$parte]=(int)$parte;
            else $nombres[]=$parte;
        }
    };

    foreach(['ubicaciones_permitidas','establecimientos_permitidos','establecimientos_ids','establecimientos_asignados','id_establecimiento','establecimiento_id','id_ubicacion','ubicacion_id','id_sucursal','sucursal_id','ubicacion_actual','establecimiento_actual','establecimiento','nombre_establecimiento','sucursal_nombre'] as $k){
        if(isset($_SESSION[$k])) $agregarValor($_SESSION[$k]);
    }

    if(isset($_SESSION['usuario']) && is_array($_SESSION['usuario'])){
        foreach(['ubicaciones_permitidas','establecimientos_permitidos','establecimientos_ids','establecimientos_asignados','id_establecimiento','establecimiento_id','id_ubicacion','ubicacion_id','id_sucursal','sucursal_id','ubicacion_actual','establecimiento_actual','establecimiento','nombre_establecimiento','sucursal_nombre'] as $k){
            if(isset($_SESSION['usuario'][$k])) $agregarValor($_SESSION['usuario'][$k]);
        }
    }

    foreach(['usuario_establecimiento','usuarios_establecimientos','usuario_establecimientos','usuario_ubicacion','usuarios_ubicaciones','usuario_sucursal','usuarios_sucursales'] as $tabla){
        if(!existeTabla($db,$tabla)) continue;
        $userCol=columnaDisponible($db,$tabla,['id_usuario','usuario_id','user_id','id_user']);
        $estCol=columnaDisponible($db,$tabla,['id_establecimiento','establecimiento_id','id_ubicacion','ubicacion_id','id_sucursal','sucursal_id']);
        if(!$userCol || !$estCol) continue;
        $sql="SELECT DISTINCT `{$estCol}` AS id FROM `{$tabla}` WHERE `{$userCol}` = ?";
        if($stmt=$db->prepare($sql)){
            $stmt->bind_param('i',$usuarioId);
            $stmt->execute();
            $res=$stmt->get_result();
            while($r=$res->fetch_assoc()){ $id=(int)($r['id']??0); if($id>0)$ids[$id]=$id; }
            $stmt->close();
        }
    }

    if(existeTabla($db,'usuarios')){
        $idCol=columnaDisponible($db,'usuarios',['id_usuario','id','usuario_id']);
        $estCol=columnaDisponible($db,'usuarios',['id_establecimiento','establecimiento_id','id_ubicacion','ubicacion_id','id_sucursal','sucursal_id']);
        if($idCol && $estCol){
            if($stmt=$db->prepare("SELECT `{$estCol}` AS id FROM usuarios WHERE `{$idCol}`=? LIMIT 1")){
                $stmt->bind_param('i',$usuarioId);
                $stmt->execute();
                $r=$stmt->get_result()->fetch_assoc();
                $stmt->close();
                $id=(int)($r['id']??0); if($id>0)$ids[$id]=$id;
            }
        }
    }

    $catalogo=[];
    foreach($catalogoEstablecimientos as $e){
        $eid=(int)($e['id']??0);
        if($eid>0) $catalogo[$eid]=trim((string)($e['nombre']??('Establecimiento '.$eid)));
    }
    if(empty($catalogo)){
        foreach(obtenerEstablecimientos($db) as $e){
            $eid=(int)($e['id']??0);
            if($eid>0) $catalogo[$eid]=trim((string)($e['nombre']??('Establecimiento '.$eid)));
        }
    }

    $norm = function(string $txt): string {
        $txt=strtoupper(trim($txt));
        $txt=str_replace(['Á','É','Í','Ó','Ú','Ñ','Ü'], ['A','E','I','O','U','N','U'], $txt);
        $txt=preg_replace('/\s+/', ' ', $txt);
        return $txt;
    };

    foreach($nombres as $nombreSesion){
        $nSesion=$norm($nombreSesion);
        if($nSesion==='') continue;
        foreach($catalogo as $eid=>$nombreCatalogo){
            $nCat=$norm($nombreCatalogo);
            if($nCat===$nSesion || strpos($nCat,$nSesion)!==false || strpos($nSesion,$nCat)!==false){
                $ids[(int)$eid]=(int)$eid;
            }
        }
    }

    if(empty($ids)) return [];

    $out=[];
    foreach($ids as $id){
        $out[]=['id'=>$id,'nombre'=>$catalogo[$id] ?? ('Establecimiento '.$id)];
    }
    usort($out, fn($a,$b)=>strcasecmp($a['nombre'],$b['nombre']));
    return $out;
}

function idsArrayPost(string $key): array { $raw=$_POST[$key]??[]; if(!is_array($raw)) $raw=[$raw]; $out=[]; foreach($raw as $v){$id=entero($v); if($id>0)$out[$id]=$id;} return array_values($out); }

function guardarOpcionesPreguntaSinRomperHistorial(mysqli $db, int $itemId, array $opciones): int {
    if($itemId<=0 || !existeTabla($db,'acreditacion_observacion_item_opciones')) return 0;

    $existentes=[];
    if($stmt=$db->prepare("SELECT id FROM acreditacion_observacion_item_opciones WHERE item_id=?")){
        $stmt->bind_param('i',$itemId);
        $stmt->execute();
        $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){ $oid=(int)($r['id']??0); if($oid>0)$existentes[$oid]=$oid; }
        $stmt->close();
    }

    $guardadas=[];
    $orden=1;
    foreach($opciones as $op){
        if(!is_array($op)) continue;
        $txt=limpiar($op['texto'] ?? $op['texto_opcion'] ?? '');
        if($txt==='') continue;
        $opId=entero($op['id'] ?? $op['opcion_id'] ?? 0);
        $data=[
            'item_id'=>$itemId,
            'orden'=>entero($op['orden'] ?? 0) ?: $orden,
            'texto_opcion'=>$txt,
            'valor_opcion'=>normalizarCodigo($txt),
            'es_correcta'=>!empty($op['correcta']) || !empty($op['es_correcta']) ? 1 : 0,
            'activo'=>1
        ];
        if($opId>0 && isset($existentes[$opId])){
            actualizarRegistro($db,'acreditacion_observacion_item_opciones',$data,'id=?',[$opId]);
            $guardadas[$opId]=$opId;
        } else {
            $nuevoId=insertarRegistro($db,'acreditacion_observacion_item_opciones',$data);
            if($nuevoId>0) $guardadas[$nuevoId]=$nuevoId;
        }
        $orden++;
    }

     
     
    foreach($existentes as $oldId){
        if(!isset($guardadas[$oldId])){
            try{ actualizarRegistro($db,'acreditacion_observacion_item_opciones',['activo'=>0],'id=?',[$oldId]); }catch(Exception $e){}
        }
    }
    return count($guardadas);
}

function guardarItemsPreguntas(mysqli $db, int $instrumentoId, string $json): int {
    if($instrumentoId<=0) return 0;
    $items=json_decode(trim($json)==='' ? '[]' : $json,true);
    if(!is_array($items)) return 0;

    $existentes=[];
    if($stmt=$db->prepare("SELECT id FROM acreditacion_observacion_items WHERE instrumento_id=?")){
        $stmt->bind_param('i',$instrumentoId);
        $stmt->execute();
        $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){ $iid=(int)($r['id']??0); if($iid>0)$existentes[$iid]=$iid; }
        $stmt->close();
    }

    $guardados=[];
    $creadosOActualizados=0;
    $ordenAuto=1;
    $tieneSeccion = existeColumna($db,'acreditacion_observacion_items','seccion_formulario');
    $tieneTipoCampo = existeColumna($db,'acreditacion_observacion_items','tipo_campo_formulario');
    $tiposCampoPermitidos=['criterio','texto_corto','texto_largo','fecha','fecha_hora','numero','selector','rut','firma'];

    foreach($items as $it){
        if(!is_array($it)) continue;
        $criterio=limpiar($it['criterio']??'');
        if($criterio==='') continue;
        $tipo=limpiar($it['tipo_respuesta']??'cumple_no_cumple');
        if(!in_array($tipo,['cumple_no_cumple','si_no','valor_numerico'],true)) $tipo='cumple_no_cumple';
        $tipoLms=limpiar($it['tipo_pregunta_lms']??'ninguna');
        if(!in_array($tipoLms,['ninguna','opcion_unica','opcion_multiple','verdadero_falso','texto_libre'],true)) $tipoLms='ninguna';
        $tipoCampo=limpiar($it['tipo_campo_formulario']??'criterio');
        if(!in_array($tipoCampo,$tiposCampoPermitidos,true)) $tipoCampo='criterio';

        $dataItem=[
            'instrumento_id'=>$instrumentoId,
            'orden'=>entero($it['orden']??0) ?: $ordenAuto,
            'criterio'=>$criterio,
            'ayuda'=>limpiar($it['ayuda']??''),
            'obligatorio'=>!empty($it['obligatorio'])?1:0,
            'requiere_fecha'=>!empty($it['requiere_fecha'])?1:0,
            'tipo_respuesta'=>$tipo,
            'tipo_pregunta_lms'=>$tipoLms,
            'puntaje'=>decimalValor($it['puntaje']??1,1),
            'retroalimentacion'=>limpiar($it['retroalimentacion']??''),
            'activo'=>1
        ];
        if($tieneSeccion) $dataItem['seccion_formulario']=limpiar($it['seccion_formulario']??'');
        if($tieneTipoCampo) $dataItem['tipo_campo_formulario']=$tipoCampo;

        $itemId=entero($it['id'] ?? $it['item_id'] ?? 0);
        if($itemId>0 && isset($existentes[$itemId])){
            actualizarRegistro($db,'acreditacion_observacion_items',$dataItem,'id=?',[$itemId]);
        } else {
            $itemId=insertarRegistro($db,'acreditacion_observacion_items',$dataItem);
        }
        if($itemId>0){
            $guardados[$itemId]=$itemId;
            guardarOpcionesPreguntaSinRomperHistorial($db,$itemId,is_array($it['opciones']??null)?$it['opciones']:[]);
            $creadosOActualizados++;
        }
        $ordenAuto++;
    }

     
     
    foreach($existentes as $oldId){
        if(!isset($guardados[$oldId])){
            try{ actualizarRegistro($db,'acreditacion_observacion_items',['activo'=>0],'id=?',[$oldId]); }catch(Exception $e){}
            if($stmt=$db->prepare("UPDATE acreditacion_observacion_item_opciones SET activo=0 WHERE item_id=?")){
                $stmt->bind_param('i',$oldId); $stmt->execute(); $stmt->close();
            }
        }
    }
    return $creadosOActualizados;
}

function guardarMateriales(mysqli $db, int $instrumentoId, string $json, int $usuarioId): int {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_lms_materiales')) return 0;
    $items=json_decode(trim($json)==='' ? '[]' : $json,true);
    if(!is_array($items)) return 0;

    $existentes=[];
    if($stmt=$db->prepare("SELECT id FROM acreditacion_lms_materiales WHERE instrumento_id=?")){
        $stmt->bind_param('i',$instrumentoId);
        $stmt->execute();
        $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){ $mid=(int)($r['id']??0); if($mid>0)$existentes[$mid]=$mid; }
        $stmt->close();
    }

    $guardados=[];
    $n=0;
    $orden=1;
    foreach($items as $m){
        if(!is_array($m)) continue;
        $titulo=limpiar($m['titulo']??'');
        if($titulo==='') continue;
        $tipo=limpiar($m['tipo_material']??'lectura');
        if(!in_array($tipo,['video','lectura','imagen','pdf','link','archivo'],true)) $tipo='lectura';
        $data=[
            'instrumento_id'=>$instrumentoId,
            'tipo_material'=>$tipo,
            'titulo'=>$titulo,
            'descripcion'=>limpiar($m['descripcion']??''),
            'url'=>limpiar($m['url']??''),
            'archivo_path'=>limpiar($m['archivo_path']??''),
            'orden'=>entero($m['orden']??0) ?: $orden,
            'obligatorio'=>!empty($m['obligatorio'])?1:0,
            'activo'=>1,
            'creado_por'=>$usuarioId
        ];
        $matId=entero($m['id'] ?? $m['material_id'] ?? 0);
        if($matId>0 && isset($existentes[$matId])){
            actualizarRegistro($db,'acreditacion_lms_materiales',$data,'id=?',[$matId]);
        } else {
            $matId=insertarRegistro($db,'acreditacion_lms_materiales',$data);
        }
        if($matId>0){ $guardados[$matId]=$matId; $n++; }
        $orden++;
    }

     
     
    foreach($existentes as $oldId){
        if(!isset($guardados[$oldId])){
            try{ actualizarRegistro($db,'acreditacion_lms_materiales',['activo'=>0],'id=?',[$oldId]); }catch(Exception $e){}
        }
    }
    return $n;
}

function guardarSlidesIntro(mysqli $db, int $instrumentoId, string $json, int $usuarioId): int {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_formulario_slides_intro')) return 0;
    $items=json_decode(trim($json)==='' ? '[]' : $json,true);
    if(!is_array($items)) return 0;

    $existentes=[];
    if($stmt=$db->prepare("SELECT id FROM acreditacion_formulario_slides_intro WHERE instrumento_id=?")){
        $stmt->bind_param('i',$instrumentoId);
        $stmt->execute();
        $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){ $sid=(int)($r['id']??0); if($sid>0)$existentes[$sid]=$sid; }
        $stmt->close();
    }

    $permitidos=['primary','success','warning','danger','info','purple','dark'];
    $guardados=[];
    $n=0;
    $orden=1;
    foreach($items as $s){
        if(!is_array($s)) continue;
        $titulo=limpiar($s['titulo']??'');
        if($titulo==='') continue;
        $tema=limpiar($s['tema']??'primary');
        if(!in_array($tema,$permitidos,true)) $tema='primary';
        $data=[
            'instrumento_id'=>$instrumentoId,
            'titulo'=>$titulo,
            'subtitulo'=>limpiar($s['subtitulo']??''),
            'descripcion'=>limpiar($s['descripcion']??''),
            'icono'=>limpiar($s['icono']??'clipboard2-pulse'),
            'tema'=>$tema,
            'orden'=>entero($s['orden']??0) ?: $orden,
            'activo'=>1,
            'creado_por'=>$usuarioId
        ];
        $slideId=entero($s['id'] ?? $s['slide_id'] ?? 0);
        if($slideId>0 && isset($existentes[$slideId])){
            actualizarRegistro($db,'acreditacion_formulario_slides_intro',$data,'id=?',[$slideId]);
        } else {
            $slideId=insertarRegistro($db,'acreditacion_formulario_slides_intro',$data);
        }
        if($slideId>0){ $guardados[$slideId]=$slideId; $n++; }
        $orden++;
    }

    foreach($existentes as $oldId){
        if(!isset($guardados[$oldId])){
            try{ actualizarRegistro($db,'acreditacion_formulario_slides_intro',['activo'=>0],'id=?',[$oldId]); }catch(Exception $e){}
        }
    }
    return $n;
}

function tipoMaterialDesdeExtension(string $ext): string {
    $ext = strtolower(trim($ext));
    if(in_array($ext, ['mp4','mov','m4v','webm','avi','mkv','wmv'], true)) return 'video';
    if(in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) return 'imagen';
    if($ext === 'pdf') return 'pdf';
    return 'archivo';
}
function mensajePermisosCarpeta(string $relDir, string $absDir): string {
    $usuarioServidor = function_exists('get_current_user') ? (string)get_current_user() : 'usuario del servidor web';
    return "La carpeta no tiene permisos de escritura: {$relDir}. Ruta física: {$absDir}. Solución en el servidor: entregar permisos de escritura al usuario de Apache/IIS ({$usuarioServidor}) sobre la carpeta uploads/acreditacion/material_apoyo.";
}
function asegurarDirectorioMaterialApoyo(int $instrumentoId): array {
    if($instrumentoId <= 0) throw new Exception('Primero debes guardar la pauta antes de subir material.');

    $partes = ['uploads','acreditacion','material_apoyo',(string)$instrumentoId];
    $relActual = '';
    $absActual = __DIR__;
    $umaskAnterior = umask(0002);

    try {
        foreach($partes as $parte){
            $relActual = $relActual === '' ? $parte : ($relActual . '/' . $parte);
            $absActual .= '/' . $parte;
            if(!is_dir($absActual)){
                if(!@mkdir($absActual, 0775, true) && !is_dir($absActual)){
                    throw new Exception('No se pudo crear la carpeta de subida: '.$relActual.'. Verifica permisos sobre la carpeta raíz del sistema.');
                }
            }
            @chmod($absActual, 0775);
        }
    } finally {
        umask($umaskAnterior);
    }

    $relDir = 'uploads/acreditacion/material_apoyo/'.$instrumentoId;
    $absDir = __DIR__ . '/' . $relDir;

     
    $test = $absDir . '/.write_test_' . bin2hex(random_bytes(4));
    $okWrite = @file_put_contents($test, 'ok') !== false;
    if($okWrite){ @unlink($test); }
    if(!$okWrite || !is_writable($absDir)){
        throw new Exception(mensajePermisosCarpeta($relDir, $absDir));
    }

    if(!file_exists($absDir.'/index.html')){ @file_put_contents($absDir.'/index.html', ''); @chmod($absDir.'/index.html', 0664); }
    return [$relDir, $absDir];
}
function normalizarArchivoSubidoMaterial(string $campo, int $indice=0): array {
    if(empty($_FILES[$campo]) || !isset($_FILES[$campo]['error'])) throw new Exception('No se recibió ningún archivo.');
    $f = $_FILES[$campo];
    $esMultiple = is_array($f['error'] ?? null);
    if($esMultiple){
        return [
            'name'=>(string)($f['name'][$indice] ?? ''),
            'type'=>(string)($f['type'][$indice] ?? ''),
            'tmp_name'=>(string)($f['tmp_name'][$indice] ?? ''),
            'error'=>(int)($f['error'][$indice] ?? UPLOAD_ERR_NO_FILE),
            'size'=>(int)($f['size'][$indice] ?? 0),
        ];
    }
    return [
        'name'=>(string)($f['name'] ?? ''),
        'type'=>(string)($f['type'] ?? ''),
        'tmp_name'=>(string)($f['tmp_name'] ?? ''),
        'error'=>(int)($f['error'] ?? UPLOAD_ERR_NO_FILE),
        'size'=>(int)($f['size'] ?? 0),
    ];
}
function guardarArchivoMaterialApoyo(int $instrumentoId, array $archivo): array {
    if($instrumentoId <= 0) throw new Exception('Primero debes guardar la pauta antes de subir material.');
    $err = (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
    if($err === UPLOAD_ERR_NO_FILE) throw new Exception('Selecciona un archivo desde el computador.');
    if($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera el límite configurado en PHP upload_max_filesize.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite permitido por el formulario.',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente. Intenta nuevamente.',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta carpeta temporal en el servidor.',
            UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir el archivo.',
            UPLOAD_ERR_EXTENSION => 'Una extensión de PHP bloqueó la subida.'
        ];
        throw new Exception($map[$err] ?? 'Error al subir el archivo. Código: '.$err);
    }

    $size = (int)($archivo['size'] ?? 0);
    $max = 700 * 1024 * 1024;  
    if($size <= 0) throw new Exception('El archivo está vacío.');
    if($size > $max) throw new Exception('El archivo supera 700 MB. Reduce el tamaño o aumenta el límite del servidor.');

    $original = basename((string)($archivo['name'] ?? 'material'));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $permitidas = ['mp4','mov','m4v','webm','avi','mkv','wmv','pdf','doc','docx','ppt','pptx','xls','xlsx','jpg','jpeg','png','gif','webp','txt'];
    if(!in_array($ext, $permitidas, true)) throw new Exception('Formato no permitido en '.$original.'. Usa videos MP4/MOV/WEBM/AVI/MKV, PDF, Office o imágenes JPG/PNG/WEBP.');

    [$relDir, $absDir] = asegurarDirectorioMaterialApoyo($instrumentoId);

    $base = pathinfo($original, PATHINFO_FILENAME);
    $base = sanitizarCodigoPautaAutomatico($base);
    if($base === '') $base = 'MATERIAL';

    $nombreArchivo = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '_' . $base . '.' . $ext;
    $destino = $absDir . '/' . $nombreArchivo;
    if(!is_uploaded_file((string)($archivo['tmp_name'] ?? ''))) throw new Exception('El archivo no llegó correctamente al servidor: '.$original);
    if(!move_uploaded_file((string)$archivo['tmp_name'], $destino)) throw new Exception('No se pudo guardar el archivo en el servidor. Revisa permisos de escritura en: '.$relDir);
    @chmod($destino, 0664);

    $mime = function_exists('mime_content_type') ? (string)@mime_content_type($destino) : '';
    return [
        'archivo_path' => $relDir . '/' . $nombreArchivo,
        'nombre_original' => $original,
        'extension' => $ext,
        'mime' => $mime,
        'size_bytes' => $size,
        'tipo_material' => tipoMaterialDesdeExtension($ext)
    ];
}
function subirArchivoMaterialApoyo(int $instrumentoId, string $campo='material_archivo'): array {
    return guardarArchivoMaterialApoyo($instrumentoId, normalizarArchivoSubidoMaterial($campo, 0));
}
function subirArchivosMaterialApoyo(int $instrumentoId, string $campo='material_archivos'): array {
    if($instrumentoId <= 0) throw new Exception('Primero debes guardar la pauta antes de subir material.');
    if(empty($_FILES[$campo]) || !isset($_FILES[$campo]['error'])) throw new Exception('No se recibió ningún archivo.');
    $errores = $_FILES[$campo]['error'];
    $total = is_array($errores) ? count($errores) : 1;
    if($total <= 0) throw new Exception('Selecciona uno o más archivos desde el computador.');
    if($total > 30) throw new Exception('Puedes subir hasta 30 archivos por vez para evitar bloqueo del servidor.');

    $subidos=[];
    for($i=0; $i<$total; $i++){
        $archivo = normalizarArchivoSubidoMaterial($campo, $i);
        if((int)$archivo['error'] === UPLOAD_ERR_NO_FILE) continue;
        $subidos[] = guardarArchivoMaterialApoyo($instrumentoId, $archivo);
    }
    if(empty($subidos)) throw new Exception('Selecciona uno o más archivos desde el computador.');
    return $subidos;
}

function obtenerLoteAsignacionPrincipal(mysqli $db, int $instrumentoId): ?array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_lms_lotes_asignacion')) return null;
    $stmt=$db->prepare("SELECT * FROM acreditacion_lms_lotes_asignacion WHERE instrumento_id=? ORDER BY id DESC LIMIT 1");
    if(!$stmt) return null;
    $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $r ?: null;
}

function obtenerAsignacionPrincipal(mysqli $db, int $instrumentoId): ?array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_asignaciones')) return null;
    $sql="SELECT a.*, l.nombre_lote
          FROM acreditacion_observacion_asignaciones a
          LEFT JOIN acreditacion_lms_lotes_asignacion l ON l.id = a.lote_id
          WHERE a.instrumento_id=? AND a.estado <> 'anulada'
          ORDER BY FIELD(a.estado,'pendiente','en_proceso','vencida','finalizada'), a.id DESC
          LIMIT 1";
    $stmt=$db->prepare($sql); if(!$stmt) return null;
    $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $r ?: null;
}

function obtenerUsuariosAsignadosPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_asignaciones')) return [];
    $out=[];
    $stmt=$db->prepare("SELECT DISTINCT asignado_a_usuario_id FROM acreditacion_observacion_asignaciones WHERE instrumento_id=? AND estado <> 'anulada' ORDER BY asignado_a_usuario_id");
    if($stmt){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()){ $id=(int)$r['asignado_a_usuario_id']; if($id>0)$out[$id]=$id; } $stmt->close(); }
    return $out;
}


function textoTipoAsignacion(string $t): string {
    return [
        'responsable_aplica'=>'Responsable',
        'funcionario_responde'=>'Funcionario responde',
        'lms_individual'=>'Individual',
        'lms_masivo'=>'Masivo'
    ][$t] ?? 'Responsable';
}
function badgeEstadoAsignacion(string $e): string {
    $d=[
        'pendiente'=>['Pendiente','warning','hourglass-split'],
        'en_proceso'=>['En proceso','info','play-circle'],
        'finalizada'=>['Finalizada','success','check-circle'],
        'vencida'=>['Vencida','danger','exclamation-triangle'],
        'anulada'=>['Anulada','secondary','x-circle']
    ][$e] ?? ['Sin estado','secondary','question-circle'];
    return '<span class="badge rounded-pill bg-'.$d[1].'-subtle text-'.$d[1].'-emphasis border border-'.$d[1].'-subtle"><i class="bi bi-'.$d[2].' me-1"></i>'.h($d[0]).'</span>';
}
function nombreEstablecimientoPorId(array $catalogo, ?int $id): string {
    $id=(int)$id;
    if($id<=0) return '-';
    foreach($catalogo as $e){ if((int)($e['id']??0)===$id) return trim((string)($e['nombre']??('Establecimiento '.$id))); }
    return 'Establecimiento '.$id;
}
function obtenerAsignacionPorId(mysqli $db, int $asignacionId): ?array {
    if($asignacionId<=0 || !existeTabla($db,'acreditacion_observacion_asignaciones')) return null;
    $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_asignaciones WHERE id=? LIMIT 1");
    if(!$stmt) return null;
    $stmt->bind_param('i',$asignacionId); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $r ?: null;
}
function obtenerAsignacionesDetallePauta(mysqli $dbAcred, mysqli $dbPrincipal, int $instrumentoId, array $establecimientosCatalogo=[]): array {
    if($instrumentoId<=0 || !existeTabla($dbAcred,'acreditacion_observacion_asignaciones')) return [];
    $sql="SELECT a.*, l.nombre_lote
          FROM acreditacion_observacion_asignaciones a
          LEFT JOIN acreditacion_lms_lotes_asignacion l ON l.id = a.lote_id
          WHERE a.instrumento_id=? AND a.estado <> 'anulada'
          ORDER BY FIELD(a.estado,'pendiente','en_proceso','vencida','finalizada'), a.fecha_limite IS NULL, a.fecha_limite ASC, a.id DESC";
    $out=[];
    $stmt=$dbAcred->prepare($sql);
    if(!$stmt) return [];
    $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result();
    while($r=$res->fetch_assoc()){
        $uid=(int)($r['asignado_a_usuario_id']??0);
        $u=usuarioCorreo($dbPrincipal,$uid);
        $r['funcionario_nombre']=trim((string)($u['nombre']??'')) ?: 'Usuario '.$uid;
        $r['funcionario_correo']=trim((string)($u['correo']??''));
        $r['establecimiento_nombre']=nombreEstablecimientoPorId($establecimientosCatalogo, nullableInt($r['establecimiento_id']??0));
        $out[]=$r;
    }
    $stmt->close();
    return $out;
}
function recalcularTotalLoteAsignacion(mysqli $db, int $loteId): void {
    if($loteId<=0 || !existeTabla($db,'acreditacion_lms_lotes_asignacion') || !existeTabla($db,'acreditacion_observacion_asignaciones')) return;
    $total=0;
    if($stmt=$db->prepare("SELECT COUNT(*) total FROM acreditacion_observacion_asignaciones WHERE lote_id=? AND estado <> 'anulada'")){
        $stmt->bind_param('i',$loteId); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close();
        $total=(int)($r['total']??0);
    }
    try{ actualizarRegistro($db,'acreditacion_lms_lotes_asignacion',['total_asignados'=>$total],'id=?',[$loteId]); }catch(Exception $e){}
}

function establecimientosVisiblesParaPauta(bool $esAdmin, array $todos, array $asociados): array {
    $lista = $esAdmin ? $todos : $asociados;
    $unicos=[];
    foreach($lista as $e){
        $id=(int)($e['id']??0);
        if($id>0) $unicos[$id]=['id'=>$id,'nombre'=>trim((string)($e['nombre']??('Establecimiento '.$id)))];
    }
    uasort($unicos, fn($a,$b)=>strcasecmp($a['nombre'],$b['nombre']));
    return array_values($unicos);
}

function validarEstablecimientosPautaSeleccionados(array $establecimientosVisibles, array $establecimientosPost): array {
    $permitidos=[];
    foreach($establecimientosVisibles as $e){
        $id=(int)($e['id']??0);
        if($id>0) $permitidos[$id]=$id;
    }
    if(empty($permitidos)) return [];

    $seleccionados=[];
    foreach($establecimientosPost as $v){
        $id=entero($v);
        if($id>0 && isset($permitidos[$id])) $seleccionados[$id]=$id;
    }

     
    if(empty($seleccionados) && count($permitidos)===1){
        $idUnico=(int)array_key_first($permitidos);
        $seleccionados[$idUnico]=$idUnico;
    }

    return array_values($seleccionados);
}

function obtenerEstablecimientosSeleccionadosPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0) return [];
    $out=[];
    if(existeTabla($db,'acreditacion_observacion_instrumento_establecimientos')){
        $stmt=$db->prepare("SELECT establecimiento_id FROM acreditacion_observacion_instrumento_establecimientos WHERE instrumento_id=? AND activo=1 ORDER BY establecimiento_id");
        if($stmt){
            $stmt->bind_param('i',$instrumentoId);
            $stmt->execute();
            $res=$stmt->get_result();
            while($r=$res->fetch_assoc()){
                $id=(int)($r['establecimiento_id']??0);
                if($id>0) $out[$id]=$id;
            }
            $stmt->close();
        }
    }

     
    if(empty($out)){
        $p=obtenerPauta($db,$instrumentoId);
        $id=(int)($p['establecimiento_id']??0);
        if($id>0) $out[$id]=$id;
    }
    return array_values($out);
}

function guardarEstablecimientosPauta(mysqli $db, int $instrumentoId, array $establecimientosIds): void {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_instrumento_establecimientos')) return;
    $establecimientosIds=array_values(array_unique(array_filter(array_map('intval',$establecimientosIds), fn($v)=>$v>0)));

    if($stmt=$db->prepare("DELETE FROM acreditacion_observacion_instrumento_establecimientos WHERE instrumento_id=?")){
        $stmt->bind_param('i',$instrumentoId);
        $stmt->execute();
        $stmt->close();
    }

    foreach($establecimientosIds as $eid){
        insertarRegistro($db,'acreditacion_observacion_instrumento_establecimientos',[
            'instrumento_id'=>$instrumentoId,
            'establecimiento_id'=>$eid,
            'activo'=>1
        ]);
    }
}

function nombresEstablecimientosPauta(array $catalogo, array $establecimientosIds, ?int $fallbackId=null): string {
    $map=[];
    foreach($catalogo as $e){
        $id=(int)($e['id']??0);
        if($id>0) $map[$id]=trim((string)($e['nombre']??('Establecimiento '.$id)));
    }
    $ids=[];
    foreach($establecimientosIds as $id){ $id=(int)$id; if($id>0)$ids[$id]=$id; }
    if(empty($ids) && $fallbackId){ $ids[(int)$fallbackId]=(int)$fallbackId; }
    if(empty($ids)) return 'Sin establecimiento';

    $nombres=[];
    foreach($ids as $id){ $nombres[]=$map[$id] ?? ('Establecimiento '.$id); }
    sort($nombres, SORT_NATURAL | SORT_FLAG_CASE);
    return implode(', ', $nombres);
}

function mapearEstablecimientosInstrumentos(mysqli $db, array $instrumentos): array {
    $ids=[];
    foreach($instrumentos as $i){
        $id=(int)($i['id']??0);
        if($id>0) $ids[$id]=$id;
    }
    if(empty($ids)) return [];

    $map=[];
    if(existeTabla($db,'acreditacion_observacion_instrumento_establecimientos')){
        $placeholders=implode(',', array_fill(0,count($ids),'?'));
        $params=array_values($ids);
        $sql="SELECT instrumento_id, establecimiento_id
              FROM acreditacion_observacion_instrumento_establecimientos
              WHERE activo=1 AND instrumento_id IN ($placeholders)
              ORDER BY instrumento_id, establecimiento_id";
        if($stmt=$db->prepare($sql)){
            bindParams($stmt, str_repeat('i', count($params)), $params);
            $stmt->execute();
            $res=$stmt->get_result();
            while($r=$res->fetch_assoc()){
                $iid=(int)($r['instrumento_id']??0);
                $eid=(int)($r['establecimiento_id']??0);
                if($iid>0 && $eid>0) $map[$iid][$eid]=$eid;
            }
            $stmt->close();
        }
    }

     
    foreach($instrumentos as $i){
        $iid=(int)($i['id']??0);
        $eid=(int)($i['establecimiento_id']??0);
        if($iid>0 && $eid>0 && empty($map[$iid])) $map[$iid][$eid]=$eid;
    }
    foreach($map as $iid=>$idsEst){ $map[$iid]=array_values($idsEst); }
    return $map;
}

function filtrarEstablecimientosPorPauta(array $establecimientosBase, array $establecimientosPauta): array {
    $idsPauta=[];
    foreach($establecimientosPauta as $id){ $id=(int)$id; if($id>0)$idsPauta[$id]=$id; }
    if(empty($idsPauta)) return $establecimientosBase;
    $out=[];
    foreach($establecimientosBase as $e){
        $id=(int)($e['id']??0);
        if($id>0 && isset($idsPauta[$id])) $out[]=$e;
    }
    return $out;
}

function establecimientoPermitidoParaUsuario(mysqli $dbPrincipal, int $usuarioId, ?int $estPost): ?int {
    $establecimientosUsuario=obtenerEstablecimientosUsuario($dbPrincipal,$usuarioId,obtenerEstablecimientos($dbPrincipal));
    $idsPermitidos=array_map(fn($e)=>(int)$e['id'],$establecimientosUsuario);
    if(!empty($idsPermitidos)){
        return ($estPost && in_array($estPost,$idsPermitidos,true)) ? $estPost : (int)$idsPermitidos[0];
    }
    return null;
}
function actualizarAsignacionIndividual(mysqli $dbAcred, mysqli $dbPrincipal, int $asignacionId, int $instrumentoId, array $pauta, int $usuarioId): void {
    if($asignacionId<=0 || $instrumentoId<=0) throw new Exception('Asignación inválida.');
    $actual=obtenerAsignacionPorId($dbAcred,$asignacionId);
    if(!$actual || (int)($actual['instrumento_id']??0)!==$instrumentoId || ($actual['estado']??'')==='anulada') throw new Exception('La asignación no existe o ya fue eliminada.');

    $nuevoUsuario=entero($_POST['usuario_destinatario_id_individual']??0);
    if($nuevoUsuario<=0) throw new Exception('Debes seleccionar el funcionario de la asignación.');

    $tipo=limpiar($_POST['tipo_asignacion_individual']??'responsable_aplica');
    if(!in_array($tipo,['responsable_aplica','funcionario_responde'],true)) $tipo='responsable_aplica';

    $estado=limpiar($_POST['estado_asignacion_individual']??($actual['estado']??'pendiente'));
    if(!in_array($estado,['pendiente','en_proceso','finalizada','vencida'],true)) $estado='pendiente';

    if($stmt=$dbAcred->prepare("SELECT id FROM acreditacion_observacion_asignaciones WHERE instrumento_id=? AND asignado_a_usuario_id=? AND estado <> 'anulada' AND id <> ? LIMIT 1")){
        $stmt->bind_param('iii',$instrumentoId,$nuevoUsuario,$asignacionId);
        $stmt->execute(); $existe=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if($existe) throw new Exception('Este funcionario ya tiene una asignación vigente para esta pauta. Edita esa asignación o elimínala primero.');
    }

    $est=establecimientoPermitidoParaUsuario($dbPrincipal,$usuarioId,nullableInt($_POST['establecimiento_id_individual']??0));
    $unidad=limpiar($_POST['unidad_evaluada_individual']??'');
    $fi=normalizarFecha($_POST['fecha_inicio_individual']??date('Y-m-d')) ?: date('Y-m-d');
    $fl=normalizarFecha($_POST['fecha_limite_individual']??'');
    $inst=limpiar($_POST['instrucciones_individual']??'');
    $reqPersonal=$tipo==='funcionario_responde'?1:0;
    $loteId=(int)($actual['lote_id']??0);
    if($loteId<=0){
        $loteId=insertarRegistro($dbAcred,'acreditacion_lms_lotes_asignacion',[
            'instrumento_id'=>$instrumentoId,
            'tipo_lote'=>$tipo,
            'nombre_lote'=>'Asignación '.limpiar($pauta['codigo'] ?? ('PAUTA-'.$instrumentoId)),
            'establecimiento_id'=>$est,
            'unidad_evaluada'=>$unidad,
            'fecha_inicio'=>$fi,
            'fecha_limite'=>$fl,
            'total_asignados'=>1,
            'instrucciones'=>$inst,
            'creado_por'=>$usuarioId
        ]);
    }

    actualizarRegistro($dbAcred,'acreditacion_observacion_asignaciones',[
        'lote_id'=>$loteId,
        'establecimiento_id'=>$est,
        'punto_verificacion_id'=>nullableInt($pauta['punto_verificacion_id']??0),
        'tipo_asignacion'=>$tipo,
        'unidad_evaluada'=>$unidad,
        'asignado_a_usuario_id'=>$nuevoUsuario,
        'usuario_destinatario_id'=>$nuevoUsuario,
        'requiere_respuesta_personal'=>$reqPersonal,
        'fecha_inicio'=>$fi,
        'fecha_limite'=>$fl,
        'instrucciones'=>$inst,
        'estado'=>$estado
    ],'id=?',[$asignacionId]);

    if(existeTabla($dbAcred,'acreditacion_lms_lotes_asignacion')){
        try{ actualizarRegistro($dbAcred,'acreditacion_lms_lotes_asignacion',[
            'tipo_lote'=>$tipo,
            'establecimiento_id'=>$est,
            'unidad_evaluada'=>$unidad,
            'fecha_inicio'=>$fi,
            'fecha_limite'=>$fl,
            'instrucciones'=>$inst
        ],'id=?',[$loteId]); }catch(Exception $e){}
        recalcularTotalLoteAsignacion($dbAcred,$loteId);
    }

    if(isset($_POST['reenviar_individual'])){
        enviarNotificacionAsignacionPauta($dbAcred,$dbPrincipal,$nuevoUsuario,$instrumentoId,$asignacionId,$pauta,$unidad,$fl,$inst);
    }
}
function eliminarAsignacionIndividual(mysqli $db, int $asignacionId, int $instrumentoId): void {
    $actual=obtenerAsignacionPorId($db,$asignacionId);
    if(!$actual || (int)($actual['instrumento_id']??0)!==$instrumentoId || ($actual['estado']??'')==='anulada') throw new Exception('La asignación no existe o ya fue eliminada.');
    actualizarRegistro($db,'acreditacion_observacion_asignaciones',['estado'=>'anulada'],'id=?',[$asignacionId]);
    recalcularTotalLoteAsignacion($db,(int)($actual['lote_id']??0));
}
function eliminarTodasAsignacionesPauta(mysqli $db, int $instrumentoId): int {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_asignaciones')) return 0;
    $ids=[]; $lotes=[];
    $stmt=$db->prepare("SELECT id,lote_id FROM acreditacion_observacion_asignaciones WHERE instrumento_id=? AND estado <> 'anulada' AND estado <> 'finalizada'");
    if($stmt){
        $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result();
        while($r=$res->fetch_assoc()){ $ids[]=(int)$r['id']; if((int)($r['lote_id']??0)>0)$lotes[(int)$r['lote_id']]=(int)$r['lote_id']; }
        $stmt->close();
    }
    foreach($ids as $id){ actualizarRegistro($db,'acreditacion_observacion_asignaciones',['estado'=>'anulada'],'id=?',[$id]); }
    foreach($lotes as $loteId){ recalcularTotalLoteAsignacion($db,$loteId); }
    return count($ids);
}

function enviarNotificacionAsignacionPauta(mysqli $dbAcred, mysqli $dbPrincipal, int $uid, int $instrumentoId, int $asigId, array $pauta, string $unidad, ?string $fechaLimite, string $instrucciones): ?int {
    if(empty($pauta['notificar_asignacion'])) return null;
    $u=usuarioCorreo($dbPrincipal,$uid);
    if(!correoValido($u['correo'])) return null;

    $contenido='<p>Estimado/a <strong>'.h($u['nombre']).'</strong>,</p><p>Se le ha asignado una pauta en la plataforma de Acreditación APS.</p><ul><li><strong>Pauta:</strong> '.h($pauta['nombre']).'</li><li><strong>Modalidad:</strong> '.h(textoModalidad($pauta['modalidad_pauta'])).'</li>'.($unidad?'<li><strong>Unidad/Sector:</strong> '.h($unidad).'</li>':'').($fechaLimite?'<li><strong>Fecha límite:</strong> '.h(fechaChile($fechaLimite)).'</li>':'').'</ul>'.($instrucciones?'<p><strong>Instrucciones:</strong><br>'.nl2br(h($instrucciones)).'</p>':'');

    $correoId = encolarCorreo(
        $dbAcred,
        $u['correo'],
        $u['nombre'],
        'Nueva pauta asignada - Acreditación APS',
        htmlCorreoBase('Nueva pauta asignada',$contenido,'Ingresar a mis pautas', ACREDITACION_CORREO_PORTAL_URL),
        'asignacion_pauta',
        $uid,
        $instrumentoId,
        $asigId
    );

    if($correoId){
        actualizarRegistro($dbAcred,'acreditacion_observacion_asignaciones',['notificado_at'=>date('Y-m-d H:i:s')],'id=?',[$asigId]);
    }

    return $correoId;
}

function guardarAsignaciones(mysqli $dbAcred, mysqli $dbPrincipal, int $instrumentoId, array $pauta, int $usuarioId): int {
    if($instrumentoId<=0 || !existeTabla($dbAcred,'acreditacion_observacion_asignaciones')) return 0;

    $usuarios=idsArrayPost('usuarios_destinatarios_ids');
    $responsable=$usuarioId;  

     
    if(empty($usuarios) && $responsable>0) $usuarios=[$responsable];
    $usuarios=array_values(array_unique(array_filter(array_map('intval',$usuarios), fn($v)=>$v>0)));

    $tipo=limpiar($_POST['tipo_asignacion_empresarial']??'responsable_aplica');
    if(!in_array($tipo,['responsable_aplica','funcionario_responde'],true)) $tipo='responsable_aplica';

    $establecimientosUsuario=obtenerEstablecimientosUsuario($dbPrincipal,$usuarioId,obtenerEstablecimientos($dbPrincipal));
    $idsPermitidos=array_map(fn($e)=>(int)$e['id'],$establecimientosUsuario);
    $estPost=nullableInt($_POST['asignacion_establecimiento_id']??0);
    if(!empty($idsPermitidos)){
        $est=($estPost && in_array($estPost,$idsPermitidos,true)) ? $estPost : (int)$idsPermitidos[0];
    } else {
        $est=null;
    }

    $pv=nullableInt($_POST['asignacion_punto_verificacion_id']??0);
    $unidad=limpiar($_POST['asignacion_unidad_evaluada']??'');
    $fi=normalizarFecha($_POST['asignacion_fecha_inicio']??date('Y-m-d')) ?: date('Y-m-d');
    $fl=normalizarFecha($_POST['asignacion_fecha_limite']??($pauta['fecha_vencimiento_global']??''));
    $inst=limpiar($_POST['asignacion_instrucciones']??'');
    $nombreLote='Asignación '.limpiar($pauta['codigo'] ?? ('PAUTA-'.$instrumentoId));
    $reenviar = isset($_POST['reenviar_notificacion_asignacion']);

    $actuales=[];
    $stmt=$dbAcred->prepare("SELECT * FROM acreditacion_observacion_asignaciones WHERE instrumento_id=? AND estado <> 'anulada'");
    if($stmt){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc()){ $uid=(int)$r['asignado_a_usuario_id']; if($uid>0 && !isset($actuales[$uid])) $actuales[$uid]=$r; } $stmt->close(); }

     
    if(empty($usuarios)){
        foreach($actuales as $r){
            if(($r['estado'] ?? '') !== 'finalizada'){
                actualizarRegistro($dbAcred,'acreditacion_observacion_asignaciones',['estado'=>'anulada'],'id=?',[(int)$r['id']]);
            }
        }
        return 0;
    }

    $lote = obtenerLoteAsignacionPrincipal($dbAcred,$instrumentoId);
    if($lote){
        $loteId=(int)$lote['id'];
        actualizarRegistro($dbAcred,'acreditacion_lms_lotes_asignacion',[
            'tipo_lote'=>$tipo,
            'nombre_lote'=>$nombreLote,
            'establecimiento_id'=>$est,
            'unidad_evaluada'=>$unidad,
            'fecha_inicio'=>$fi,
            'fecha_limite'=>$fl,
            'total_asignados'=>count($usuarios),
            'instrucciones'=>$inst
        ],'id=?',[$loteId]);
    } else {
        $loteId=insertarRegistro($dbAcred,'acreditacion_lms_lotes_asignacion',[
            'instrumento_id'=>$instrumentoId,
            'tipo_lote'=>$tipo,
            'nombre_lote'=>$nombreLote,
            'establecimiento_id'=>$est,
            'unidad_evaluada'=>$unidad,
            'fecha_inicio'=>$fi,
            'fecha_limite'=>$fl,
            'total_asignados'=>count($usuarios),
            'instrucciones'=>$inst,
            'creado_por'=>$usuarioId
        ]);
    }

    $creadas=0;
    $seleccionados=array_fill_keys($usuarios,true);
    $reqPersonal=$tipo==='funcionario_responde'?1:0;

    foreach($usuarios as $uid){
        if(isset($actuales[$uid])){
            $asigId=(int)$actuales[$uid]['id'];
            actualizarRegistro($dbAcred,'acreditacion_observacion_asignaciones',[
                'lote_id'=>$loteId,
                'establecimiento_id'=>$est,
                'punto_verificacion_id'=>$pv,
                'tipo_asignacion'=>$tipo,
                'unidad_evaluada'=>$unidad,
                'usuario_destinatario_id'=>$uid,
                'requiere_respuesta_personal'=>$reqPersonal,
                'fecha_inicio'=>$fi,
                'fecha_limite'=>$fl,
                'instrucciones'=>$inst
            ],'id=?',[$asigId]);

            if($reenviar){
                enviarNotificacionAsignacionPauta($dbAcred,$dbPrincipal,$uid,$instrumentoId,$asigId,$pauta,$unidad,$fl,$inst);
            }
        } else {
            $asigId=insertarRegistro($dbAcred,'acreditacion_observacion_asignaciones',[
                'lote_id'=>$loteId,
                'instrumento_id'=>$instrumentoId,
                'establecimiento_id'=>$est,
                'punto_verificacion_id'=>$pv,
                'tipo_asignacion'=>$tipo,
                'unidad_evaluada'=>$unidad,
                'asignado_a_usuario_id'=>$uid,
                'usuario_destinatario_id'=>$uid,
                'requiere_respuesta_personal'=>$reqPersonal,
                'asignado_por'=>$usuarioId,
                'fecha_inicio'=>$fi,
                'fecha_limite'=>$fl,
                'instrucciones'=>$inst,
                'estado'=>'pendiente'
            ]);
            $creadas++;
            enviarNotificacionAsignacionPauta($dbAcred,$dbPrincipal,$uid,$instrumentoId,$asigId,$pauta,$unidad,$fl,$inst);
        }
    }

    foreach($actuales as $uid=>$r){
        if(!isset($seleccionados[$uid]) && ($r['estado'] ?? '') !== 'finalizada'){
            actualizarRegistro($dbAcred,'acreditacion_observacion_asignaciones',['estado'=>'anulada'],'id=?',[(int)$r['id']]);
        }
    }

    return $creadas;
}

function obtenerPauta(mysqli $db, int $id): ?array { if($id<=0)return null; $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_instrumentos WHERE id=? LIMIT 1"); if(!$stmt)return null; $stmt->bind_param('i',$id); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc(); $stmt->close(); return $r?:null; }
function obtenerMaterialesJson(mysqli $db, int $instrumentoId): string { $arr=[]; if($stmt=$db->prepare("SELECT id,tipo_material,titulo,descripcion,url,archivo_path,orden,obligatorio FROM acreditacion_lms_materiales WHERE instrumento_id=? AND activo=1 ORDER BY orden,id")){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc())$arr[]=$r; $stmt->close(); } return json_encode($arr,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }
function obtenerSlidesIntroJson(mysqli $db, int $instrumentoId): string { $arr=[]; if(existeTabla($db,'acreditacion_formulario_slides_intro') && ($stmt=$db->prepare("SELECT id,titulo,subtitulo,descripcion,icono,tema,orden FROM acreditacion_formulario_slides_intro WHERE instrumento_id=? AND activo=1 ORDER BY orden,id"))){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc())$arr[]=$r; $stmt->close(); } return json_encode($arr,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }
function obtenerPreguntasJson(mysqli $db, int $instrumentoId): string { $arr=[]; if($stmt=$db->prepare("SELECT * FROM acreditacion_observacion_items WHERE instrumento_id=? AND activo=1 ORDER BY orden,id")){ $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result(); while($it=$res->fetch_assoc()){ $it['opciones']=[]; if($stmtO=$db->prepare("SELECT id, texto_opcion AS texto, es_correcta AS correcta, orden FROM acreditacion_observacion_item_opciones WHERE item_id=? AND activo=1 ORDER BY orden,id")){ $iid=(int)$it['id']; $stmtO->bind_param('i',$iid); $stmtO->execute(); $opRes=$stmtO->get_result(); while($op=$opRes->fetch_assoc())$it['opciones'][]=$op; $stmtO->close(); } $arr[]=$it; } $stmt->close(); } return json_encode($arr,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }

function obtenerPuntosSeleccionadosPauta(mysqli $db, int $instrumentoId): array {
    if($instrumentoId<=0) return [];
    $out=[];
    if(existeTabla($db,'acreditacion_observacion_instrumento_puntos')){
        $stmt=$db->prepare("SELECT punto_verificacion_id FROM acreditacion_observacion_instrumento_puntos WHERE instrumento_id=? AND activo=1 ORDER BY id");
        if($stmt){
            $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $res=$stmt->get_result();
            while($r=$res->fetch_assoc()){ $pid=(int)($r['punto_verificacion_id']??0); if($pid>0)$out[$pid]=$pid; }
            $stmt->close();
        }
    }
    if(empty($out)){
        $p=obtenerPauta($db,$instrumentoId);
        $pid=(int)($p['punto_verificacion_id']??0);
        if($pid>0)$out[$pid]=$pid;
    }
    return array_values($out);
}
function guardarPuntosPauta(mysqli $db, int $instrumentoId, ?int $elementoId, array $puntosIds): void {
    if($instrumentoId<=0 || !existeTabla($db,'acreditacion_observacion_instrumento_puntos')) return;
    $puntosIds=array_values(array_unique(array_filter(array_map('intval',$puntosIds), fn($v)=>$v>0)));
    if($stmt=$db->prepare("DELETE FROM acreditacion_observacion_instrumento_puntos WHERE instrumento_id=?")){
        $stmt->bind_param('i',$instrumentoId); $stmt->execute(); $stmt->close();
    }
    foreach($puntosIds as $pid){
        insertarRegistro($db,'acreditacion_observacion_instrumento_puntos',[
            'instrumento_id'=>$instrumentoId,
            'elemento_id'=>$elementoId,
            'punto_verificacion_id'=>$pid,
            'activo'=>1
        ]);
    }
}
function esPautaBloqueadaPorVersion(?array $pauta): bool {
    return $pauta && !empty($pauta['bloqueada_por_version']);
}
function bloquearVersionesAnteriores(mysqli $db, int $instrumentoId, string $nombre, string $versionNueva, int $usuarioId): void {
    if($instrumentoId<=0 || trim($nombre)==='') return;
    if(!existeColumna($db,'acreditacion_observacion_instrumentos','bloqueada_por_version')) return;
    $versionNueva=normalizarVersionPauta($versionNueva);
    $stmt=$db->prepare("SELECT id, version FROM acreditacion_observacion_instrumentos WHERE eliminado=0 AND id<>? AND nombre=?");
    if(!$stmt) return;
    $stmt->bind_param('is',$instrumentoId,$nombre); $stmt->execute(); $res=$stmt->get_result();
    $idsBloquear=[]; $versionPadreId=null; $versionPadre='';
    while($r=$res->fetch_assoc()){
        $idAnt=(int)($r['id']??0); $verAnt=normalizarVersionPauta((string)($r['version']??'1.0'));
        if($idAnt>0 && version_compare($verAnt,$versionNueva,'<')){
            $idsBloquear[]=$idAnt;
            if($versionPadreId===null || version_compare($verAnt,$versionPadre,'>')){ $versionPadreId=$idAnt; $versionPadre=$verAnt; }
        }
    }
    $stmt->close();
    foreach($idsBloquear as $idAnt){
        try{
            actualizarRegistro($db,'acreditacion_observacion_instrumentos',[
                'estado'=>'inactivo',
                'es_version_actual'=>0,
                'bloqueada_por_version'=>1,
                'bloqueada_at'=>date('Y-m-d H:i:s'),
                'bloqueada_por'=>$usuarioId
            ],'id=?',[$idAnt]);
        }catch(Exception $e){}
    }
    $data=['es_version_actual'=>1,'bloqueada_por_version'=>0,'bloqueada_at'=>null,'bloqueada_por'=>null];
    if($versionPadreId!==null && existeColumna($db,'acreditacion_observacion_instrumentos','version_de_id')) $data['version_de_id']=$versionPadreId;
    try{ actualizarRegistro($db,'acreditacion_observacion_instrumentos',$data,'id=?',[$instrumentoId]); }catch(Exception $e){}
}

function siguienteVersionMayor(string $version): string {
    $version = normalizarVersionPauta($version);
    if(preg_match('/^(\d+)(?:\.(\d+))?/', $version, $m)){
        return ((int)$m[1] + 1) . '.0';
    }
    return '2.0';
}

function duplicarContenidoPauta(mysqli $db, int $origenId, int $nuevoId, int $usuarioId): void {
    if($origenId<=0 || $nuevoId<=0) return;

    if(existeTabla($db,'acreditacion_lms_materiales')){
        $stmt=$db->prepare("SELECT tipo_material,titulo,descripcion,url,archivo_path,orden,obligatorio,activo FROM acreditacion_lms_materiales WHERE instrumento_id=? ORDER BY orden,id");
        if($stmt){
            $stmt->bind_param('i',$origenId); $stmt->execute(); $res=$stmt->get_result();
            while($m=$res->fetch_assoc()){
                insertarRegistro($db,'acreditacion_lms_materiales',[
                    'instrumento_id'=>$nuevoId,
                    'tipo_material'=>$m['tipo_material'] ?? 'lectura',
                    'titulo'=>$m['titulo'] ?? '',
                    'descripcion'=>$m['descripcion'] ?? '',
                    'url'=>$m['url'] ?? '',
                    'archivo_path'=>$m['archivo_path'] ?? '',
                    'orden'=>(int)($m['orden'] ?? 0),
                    'obligatorio'=>(int)($m['obligatorio'] ?? 1),
                    'activo'=>(int)($m['activo'] ?? 1),
                    'creado_por'=>$usuarioId
                ]);
            }
            $stmt->close();
        }
    }

    if(existeTabla($db,'acreditacion_formulario_slides_intro')){
        $stmt=$db->prepare("SELECT titulo,subtitulo,descripcion,icono,tema,orden,activo FROM acreditacion_formulario_slides_intro WHERE instrumento_id=? ORDER BY orden,id");
        if($stmt){
            $stmt->bind_param('i',$origenId); $stmt->execute(); $res=$stmt->get_result();
            while($s=$res->fetch_assoc()){
                insertarRegistro($db,'acreditacion_formulario_slides_intro',[
                    'instrumento_id'=>$nuevoId,
                    'titulo'=>$s['titulo'] ?? '',
                    'subtitulo'=>$s['subtitulo'] ?? '',
                    'descripcion'=>$s['descripcion'] ?? '',
                    'icono'=>$s['icono'] ?? 'clipboard2-pulse',
                    'tema'=>$s['tema'] ?? 'primary',
                    'orden'=>(int)($s['orden'] ?? 0),
                    'activo'=>(int)($s['activo'] ?? 1),
                    'creado_por'=>$usuarioId
                ]);
            }
            $stmt->close();
        }
    }

    if(existeTabla($db,'acreditacion_observacion_items')){
        $stmt=$db->prepare("SELECT * FROM acreditacion_observacion_items WHERE instrumento_id=? ORDER BY orden,id");
        if($stmt){
            $stmt->bind_param('i',$origenId); $stmt->execute(); $res=$stmt->get_result();
            while($it=$res->fetch_assoc()){
                $oldItemId=(int)($it['id'] ?? 0);
                $dataItemDuplicado=[
                    'instrumento_id'=>$nuevoId,
                    'orden'=>(int)($it['orden'] ?? 0),
                    'criterio'=>$it['criterio'] ?? '',
                    'ayuda'=>$it['ayuda'] ?? '',
                    'obligatorio'=>(int)($it['obligatorio'] ?? 1),
                    'requiere_fecha'=>(int)($it['requiere_fecha'] ?? 0),
                    'tipo_respuesta'=>$it['tipo_respuesta'] ?? 'cumple_no_cumple',
                    'tipo_pregunta_lms'=>$it['tipo_pregunta_lms'] ?? 'ninguna',
                    'puntaje'=>decimalValor($it['puntaje'] ?? 1,1),
                    'retroalimentacion'=>$it['retroalimentacion'] ?? '',
                    'activo'=>(int)($it['activo'] ?? 1)
                ];
                if(existeColumna($db,'acreditacion_observacion_items','seccion_formulario')) $dataItemDuplicado['seccion_formulario']=$it['seccion_formulario'] ?? '';
                if(existeColumna($db,'acreditacion_observacion_items','tipo_campo_formulario')) $dataItemDuplicado['tipo_campo_formulario']=$it['tipo_campo_formulario'] ?? 'criterio';
                $newItemId=insertarRegistro($db,'acreditacion_observacion_items',$dataItemDuplicado);

                if($oldItemId>0 && $newItemId>0 && existeTabla($db,'acreditacion_observacion_item_opciones')){
                    $stmtO=$db->prepare("SELECT orden,texto_opcion,valor_opcion,es_correcta,activo FROM acreditacion_observacion_item_opciones WHERE item_id=? ORDER BY orden,id");
                    if($stmtO){
                        $stmtO->bind_param('i',$oldItemId); $stmtO->execute(); $resO=$stmtO->get_result();
                        while($op=$resO->fetch_assoc()){
                            insertarRegistro($db,'acreditacion_observacion_item_opciones',[
                                'item_id'=>$newItemId,
                                'orden'=>(int)($op['orden'] ?? 0),
                                'texto_opcion'=>$op['texto_opcion'] ?? '',
                                'valor_opcion'=>$op['valor_opcion'] ?? normalizarCodigo((string)($op['texto_opcion'] ?? '')),
                                'es_correcta'=>(int)($op['es_correcta'] ?? 0),
                                'activo'=>(int)($op['activo'] ?? 1)
                            ]);
                        }
                        $stmtO->close();
                    }
                }
            }
            $stmt->close();
        }
    }
}

function duplicarPautaCompleta(mysqli $db, int $origenId, int $usuarioId, bool $comoNuevaVersion): int {
    $origen=obtenerPauta($db,$origenId);
    if(!$origen || !empty($origen['eliminado'])) throw new Exception('No se encontró la pauta a duplicar.');

    $nombreOriginal=limpiar($origen['nombre'] ?? 'Pauta');
    $versionOriginal=normalizarVersionPauta((string)($origen['version'] ?? '1.0'));
    $nuevaVersion=$comoNuevaVersion ? siguienteVersionMayor($versionOriginal) : $versionOriginal;
    $nuevoNombre=$comoNuevaVersion ? $nombreOriginal : ('Copia de '.$nombreOriginal);
    $nuevoCodigo=codigoUnicoPauta($db, generarCodigoAutomaticoPauta($nuevoNombre,$nuevaVersion), 0);

    $data=[
        'establecimiento_id'=>nullableInt($origen['establecimiento_id'] ?? 0),
        'pauta_id'=>nullableInt($origen['pauta_id'] ?? 0),
        'caracteristica_id'=>nullableInt($origen['caracteristica_id'] ?? 0),
        'elemento_id'=>nullableInt($origen['elemento_id'] ?? 0),
        'punto_verificacion_id'=>nullableInt($origen['punto_verificacion_id'] ?? 0),
        'tipo_instrumento'=>$origen['tipo_instrumento'] ?? 'digital',
        'modalidad_pauta'=>$origen['modalidad_pauta'] ?? 'observacion_responsable',
        'codigo'=>$nuevoCodigo,
        'nombre'=>$nuevoNombre,
        'descripcion'=>$origen['descripcion'] ?? '',
        'origen_documento'=>$origen['origen_documento'] ?? '',
        'fecha_creacion_pauta'=>date('Y-m-d'),
        'fecha_proxima_revision'=>$origen['fecha_proxima_revision'] ?? null,
        'fecha_inicio_publicacion'=>$origen['fecha_inicio_publicacion'] ?? null,
        'fecha_vencimiento_global'=>$origen['fecha_vencimiento_global'] ?? null,
        'tiempo_estimado_minutos'=>(int)($origen['tiempo_estimado_minutos'] ?? 15),
        'plazo_cumplimiento_dias'=>(int)($origen['plazo_cumplimiento_dias'] ?? 5),
        'tipo_sujeto_evaluado'=>$origen['tipo_sujeto_evaluado'] ?? 'funcionario',
        'requiere_rut_paciente'=>(int)($origen['requiere_rut_paciente'] ?? 0),
        'requiere_firma'=>$origen['requiere_firma'] ?? null,
        'notificar_asignacion'=>(int)($origen['notificar_asignacion'] ?? 1),
        'notificar_vencimiento'=>(int)($origen['notificar_vencimiento'] ?? 1),
        'dias_aviso_vencimiento'=>(int)($origen['dias_aviso_vencimiento'] ?? 3),
        'requiere_material_lms'=>(int)($origen['requiere_material_lms'] ?? 0),
        'puntaje_aprobacion'=>decimalValor($origen['puntaje_aprobacion'] ?? 70,70),
        'permite_reintento'=>(int)($origen['permite_reintento'] ?? 1),
        'intentos_maximos'=>(int)($origen['intentos_maximos'] ?? 3),
        'version'=>$nuevaVersion,
        'umbral_porcentaje'=>decimalValor($origen['umbral_porcentaje'] ?? 75,75),
        'estado'=>$comoNuevaVersion ? 'vigente' : 'borrador',
        'eliminado'=>0,
        'creado_por'=>$usuarioId
    ];

    if(existeColumna($db,'acreditacion_observacion_instrumentos','version_de_id')) $data['version_de_id']=$comoNuevaVersion ? $origenId : null;
    if(existeColumna($db,'acreditacion_observacion_instrumentos','es_version_actual')) $data['es_version_actual']=1;
    if(existeColumna($db,'acreditacion_observacion_instrumentos','bloqueada_por_version')) $data['bloqueada_por_version']=0;
    if(existeColumna($db,'acreditacion_observacion_instrumentos','bloqueada_at')) $data['bloqueada_at']=null;
    if(existeColumna($db,'acreditacion_observacion_instrumentos','bloqueada_por')) $data['bloqueada_por']=null;

    $nuevoId=insertarRegistro($db,'acreditacion_observacion_instrumentos',$data);

    $puntos=obtenerPuntosSeleccionadosPauta($db,$origenId);
    guardarPuntosPauta($db,$nuevoId,nullableInt($origen['elemento_id'] ?? 0),$puntos);
    guardarEstablecimientosPauta($db,$nuevoId,obtenerEstablecimientosSeleccionadosPauta($db,$origenId));
    duplicarContenidoPauta($db,$origenId,$nuevoId,$usuarioId);

    if($comoNuevaVersion){
        bloquearVersionesAnteriores($db,$nuevoId,$nombreOriginal,$nuevaVersion,$usuarioId);
    }

    return $nuevoId;
}




$usuarioId=usuarioActualId(); $esAdmin=esAdminSesion();
$puedeVer=$esAdmin||tienePermisoAcreditacion()||tienePermisoAcreditacion('Ver Diseñador Pautas')||tienePermisoAcreditacion('Pautas de Observación');
$puedeCrear=$esAdmin||tienePermisoAcreditacion('Crear Pautas Observación')||tienePermisoAcreditacion('Gestionar Pautas Observación')||tienePermisoAcreditacion('Diseñar Pautas Observación');
$puedeEditar=$esAdmin||tienePermisoAcreditacion('Editar Pautas Observación')||tienePermisoAcreditacion('Gestionar Pautas Observación')||tienePermisoAcreditacion('Diseñar Pautas Observación');
$puedeEliminar=$esAdmin||tienePermisoAcreditacion('Eliminar Pautas Observación')||tienePermisoAcreditacion('Gestionar Pautas Observación');
if(!$puedeVer){ header('Location: menu.php?error=acceso_denegado'); exit(); }
$erroresMig=asegurarTablasEmpresariales($dbAcreditacion); $mensaje_error=''; $mensaje_exito=''; $mensaje_advertencia=$erroresMig?'No se pudieron verificar algunas tablas: '.implode(' | ',$erroresMig):'';

if ($mensaje_advertencia === '' && !file_exists(__DIR__ . '/procesar_cola_correos_acreditacion_smtp.php') && !file_exists(__DIR__ . '/mail/enviar_notificacion_acreditacion.php') && !file_exists(__DIR__ . '/enviar_notificacion_acreditacion.php')) {
    $mensaje_advertencia = 'Las notificaciones se guardarán en cola. Para enviar correos instala procesar_cola_correos_acreditacion_smtp.php y mail/enviar_notificacion_acreditacion.php configurado con ' . SMTP_ACREDITACION_EMAIL_ORIGEN . '.';
}

$usuariosAsignables=obtenerUsuarios($dbPrincipal); $establecimientos=obtenerEstablecimientos($dbPrincipal); $usuarioSesionInfo=usuarioCorreo($dbPrincipal,$usuarioId); $establecimientosSesion=obtenerEstablecimientosUsuario($dbPrincipal,$usuarioId,$establecimientos); $establecimientosParaPauta=establecimientosVisiblesParaPauta($esAdmin,$establecimientos,$establecimientosSesion); $idsEstablecimientosParaPauta=array_map(fn($e)=>(int)$e['id'],$establecimientosParaPauta);
$caracteristicas=[]; if(existeTabla($dbAcreditacion,'acreditacion_caracteristicas')){ $sql="SELECT id,codigo,nombre FROM acreditacion_caracteristicas ORDER BY codigo,nombre"; if($res=$dbAcreditacion->query($sql)){while($r=$res->fetch_assoc())$caracteristicas[]=$r;}}
$elementos=[]; if(existeTabla($dbAcreditacion,'acreditacion_elementos')){ if($res=$dbAcreditacion->query("SELECT id,caracteristica_id,codigo,descripcion FROM acreditacion_elementos ORDER BY caracteristica_id,id")){while($r=$res->fetch_assoc())$elementos[]=$r;}}
$puntos=[]; if(existeTabla($dbAcreditacion,'acreditacion_puntos_verificacion')){ if($res=$dbAcreditacion->query("SELECT id,caracteristica_id,codigo,nombre FROM acreditacion_puntos_verificacion ORDER BY caracteristica_id,id")){while($r=$res->fetch_assoc())$puntos[]=$r;}}
$relacionesElementoPunto=[]; $relacionesElementoPuntoDetalle=[];
if(existeTabla($dbAcreditacion,'acreditacion_elemento_punto') && existeTabla($dbAcreditacion,'acreditacion_elementos') && existeTabla($dbAcreditacion,'acreditacion_puntos_verificacion')){
    $condAplica = existeColumna($dbAcreditacion,'acreditacion_elemento_punto','aplica') ? ' AND ep.aplica = 1' : '';
    $sqlRel = "SELECT ep.elemento_id, ep.punto_verificacion_id, COALESCE(e.codigo,'Elemento') elemento_codigo, e.descripcion elemento_descripcion, COALESCE(pv.codigo,'PV') punto_codigo, pv.nombre punto_nombre
               FROM acreditacion_elemento_punto ep
               INNER JOIN acreditacion_elementos e ON e.id = ep.elemento_id
               INNER JOIN acreditacion_puntos_verificacion pv ON pv.id = ep.punto_verificacion_id
               WHERE 1=1 {$condAplica}
               ORDER BY ep.elemento_id, ep.punto_verificacion_id";
    if($resRel=$dbAcreditacion->query($sqlRel)){
        while($rr=$resRel->fetch_assoc()){
            $eid=(int)($rr['elemento_id']??0); $pid=(int)($rr['punto_verificacion_id']??0);
            if($eid<=0 || $pid<=0) continue;
            $relacionesElementoPunto[$eid][]=$pid;
            $relacionesElementoPuntoDetalle[$eid][]=[
                'punto_id'=>$pid,
                'elemento_texto'=>trim((string)($rr['elemento_codigo']??'Elemento').' · '.(string)($rr['elemento_descripcion']??'')),
                'punto_texto'=>trim((string)($rr['punto_codigo']??'PV').' · '.(string)($rr['punto_nombre']??'')),
            ];
        }
    }
}
$pautaIdDefault=0; if(existeTabla($dbAcreditacion,'acreditacion_pautas')){ if($res=$dbAcreditacion->query("SELECT id FROM acreditacion_pautas ORDER BY id DESC LIMIT 1")){ if($r=$res->fetch_assoc())$pautaIdDefault=(int)$r['id']; }}




if($_SERVER['REQUEST_METHOD']==='POST'){
    $accion=limpiar($_POST['accion']??'');

    if($accion === 'subir_material_apoyo_ajax'){
        header('Content-Type: application/json; charset=utf-8');
        try {
            if(!validarCsrf()) throw new Exception('Token de seguridad inválido. Recarga la página.');
            if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para subir material de apoyo.');
            $instrumentoId = entero($_POST['instrumento_id'] ?? 0);
            $pauta = obtenerPauta($dbAcreditacion, $instrumentoId);
            if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
            if(esPautaBloqueadaPorVersion($pauta)) throw new Exception('Esta pauta está bloqueada porque existe una versión posterior.');
            if(!empty($_FILES['material_archivos'])){
                $archivos = subirArchivosMaterialApoyo($instrumentoId, 'material_archivos');
            } else {
                $archivos = [subirArchivoMaterialApoyo($instrumentoId, 'material_archivo')];
            }
            echo json_encode(['ok'=>true, 'archivo'=>$archivos[0] ?? null, 'archivos'=>$archivos, 'total'=>count($archivos)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch(Exception $e) {
            http_response_code(400);
            echo json_encode(['ok'=>false, 'message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit();
    }

    if(!validarCsrf()) $mensaje_error='Token de seguridad inválido. Recarga la página.';
    else {
        try {
            if($accion==='guardar_pauta'){
                if(!$puedeCrear && !$puedeEditar) throw new Exception('No tienes permiso para guardar pautas.');
                $id=entero($_POST['instrumento_id']??0); $antes=$id>0?obtenerPauta($dbAcreditacion,$id):null;
                if($id>0 && esPautaBloqueadaPorVersion($antes)) throw new Exception('Esta pauta está bloqueada porque existe una versión posterior. Crea una nueva versión o edita la versión vigente.');
                $nombre=limpiar($_POST['nombre']??''); if($nombre==='') throw new Exception('Debes ingresar el nombre de la pauta.');
                $establecimientosIdsPauta=validarEstablecimientosPautaSeleccionados($establecimientosParaPauta, (array)($_POST['establecimientos_ids'] ?? []));
                if(empty($establecimientosIdsPauta)){
                    throw new Exception('Debes seleccionar al menos un establecimiento para la pauta.');
                }
                $establecimientoIdPauta=(int)$establecimientosIdsPauta[0];  
                if($establecimientoIdPauta===null){
                    if(empty($establecimientosParaPauta)) throw new Exception('No se encontraron establecimientos asociados a tu usuario. Revisa la asignación de establecimientos antes de crear la pauta.');
                    throw new Exception('Debes seleccionar un establecimiento permitido para tu usuario.');
                }
                $versionPost=normalizarVersionPauta(limpiar($_POST['version']??'1.0'));
                $codigo=codigoUnicoPauta($dbAcreditacion, generarCodigoAutomaticoPauta($nombre,$versionPost), $id);
                if($codigo==='') throw new Exception('No se pudo generar código automático.');
                 
                 
                $modalidad=limpiar($_POST['modalidad_pauta']??($antes['modalidad_pauta']??'observacion_responsable')); if(!in_array($modalidad,['observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso'],true))$modalidad='observacion_responsable';
                $tipo=limpiar($_POST['tipo_instrumento']??($antes['tipo_instrumento']??'digital')); if(!in_array($tipo,['digital','formulario','consolidado_excel','mixto','induccion'],true))$tipo='digital';
                if($tipo==='formulario') $modalidad='formulario';
                if($modalidad==='formulario') $tipo='formulario';
                if(in_array($modalidad,['lms_induccion','curso'],true)) $tipo='induccion';
                $sujeto=limpiar($_POST['tipo_sujeto_evaluado']??($antes['tipo_sujeto_evaluado']??'funcionario')); if(!in_array($sujeto,['funcionario','paciente','unidad','documento'],true))$sujeto='funcionario';
                $requiereRut=array_key_exists('requiere_rut_paciente', $_POST)?1:(int)($antes['requiere_rut_paciente']??($sujeto==='paciente'?1:0));
                $firmaModo=array_key_exists('requiere_firma_modo', $_POST)?limpiar($_POST['requiere_firma_modo']):'__preservar__';
                $requiereFirma=$firmaModo==='__preservar__'?($antes['requiere_firma']??null):($firmaModo==='si'?1:($firmaModo==='no'?0:null));
                $fechaCreacion=normalizarFecha($_POST['fecha_creacion_pauta']??($antes['fecha_creacion_pauta']??date('Y-m-d'))) ?: date('Y-m-d');
                $fechaRevision=normalizarFecha($_POST['fecha_proxima_revision']??($antes['fecha_proxima_revision']??null));
                $fechaInicioPublicacion=normalizarFecha($_POST['fecha_inicio_publicacion']??($antes['fecha_inicio_publicacion']??null));
                $fechaVencimientoGlobal=normalizarFecha($_POST['fecha_vencimiento_global']??($antes['fecha_vencimiento_global']??null));
                $tiempoEstimado=max(1,entero($_POST['tiempo_estimado_minutos']??($antes['tiempo_estimado_minutos']??15),15));
                $plazoCumplimiento=max(1,entero($_POST['plazo_cumplimiento_dias']??($antes['plazo_cumplimiento_dias']??5),5));
                $notificarAsignacion=array_key_exists('notificar_asignacion', $_POST)?1:(int)($antes['notificar_asignacion']??1);
                $notificarVencimiento=array_key_exists('notificar_vencimiento', $_POST)?1:(int)($antes['notificar_vencimiento']??1);
                $diasAvisoVencimiento=max(0,entero($_POST['dias_aviso_vencimiento']??($antes['dias_aviso_vencimiento']??3),3));
                $requiereMaterialLms=array_key_exists('requiere_material_lms', $_POST)?1:(int)($antes['requiere_material_lms']??(in_array($modalidad,['lms_induccion','curso'],true)?1:0));
                $puntajeAprobacion=min(100,max(0,decimalValor($_POST['puntaje_aprobacion']??($antes['puntaje_aprobacion']??70),70)));
                $permiteReintento=array_key_exists('permite_reintento', $_POST)?1:(int)($antes['permite_reintento']??1);
                $intentosMaximos=max(1,entero($_POST['intentos_maximos']??($antes['intentos_maximos']??3),3));
                $puntosSeleccionados=idsArrayPost('puntos_verificacion_ids');
                if(empty($puntosSeleccionados)){ $puntoUnico=nullableInt($_POST['punto_verificacion_id']??0); if($puntoUnico) $puntosSeleccionados=[$puntoUnico]; }
                $puntoPrincipal=!empty($puntosSeleccionados)?(int)$puntosSeleccionados[0]:null;
                $elementoPrincipal=nullableInt($_POST['elemento_id']??0);
                $data=[
                    'establecimiento_id'=>$establecimientoIdPauta,
                    'pauta_id'=>nullableInt($_POST['pauta_id']??$pautaIdDefault), 'caracteristica_id'=>nullableInt($_POST['caracteristica_id']??0), 'elemento_id'=>$elementoPrincipal, 'punto_verificacion_id'=>$puntoPrincipal,
                    'tipo_instrumento'=>$tipo, 'modalidad_pauta'=>$modalidad, 'codigo'=>$codigo, 'nombre'=>$nombre, 'descripcion'=>limpiar($_POST['descripcion']??''), 'origen_documento'=>'',
                    'fecha_creacion_pauta'=>$fechaCreacion, 'fecha_proxima_revision'=>$fechaRevision, 'fecha_inicio_publicacion'=>$fechaInicioPublicacion, 'fecha_vencimiento_global'=>$fechaVencimientoGlobal,
                    'tiempo_estimado_minutos'=>$tiempoEstimado, 'plazo_cumplimiento_dias'=>$plazoCumplimiento, 'tipo_sujeto_evaluado'=>$sujeto, 'requiere_rut_paciente'=>$requiereRut, 'requiere_firma'=>$requiereFirma,
                    'notificar_asignacion'=>$notificarAsignacion, 'notificar_vencimiento'=>$notificarVencimiento, 'dias_aviso_vencimiento'=>$diasAvisoVencimiento,
                    'requiere_material_lms'=>$requiereMaterialLms, 'puntaje_aprobacion'=>$puntajeAprobacion, 'permite_reintento'=>$permiteReintento, 'intentos_maximos'=>$intentosMaximos,
                    'version'=>$versionPost, 'umbral_porcentaje'=>min(100,max(0,decimalValor($_POST['umbral_porcentaje']??75,75))), 'estado'=>limpiar($_POST['estado']??'borrador') ?: 'borrador'
                ];
                if(existeColumna($dbAcreditacion,'acreditacion_observacion_instrumentos','es_version_actual')) $data['es_version_actual']=1;
                if(existeColumna($dbAcreditacion,'acreditacion_observacion_instrumentos','bloqueada_por_version')) $data['bloqueada_por_version']=0;
                if(!in_array($data['estado'],['borrador','vigente','inactivo'],true))$data['estado']='borrador';
                if($id>0){ $data['updated_at']=date('Y-m-d H:i:s'); actualizarRegistro($dbAcreditacion,'acreditacion_observacion_instrumentos',$data,'id=?',[$id]); $instrumentoId=$id; }
                else { $data['creado_por']=$usuarioId; $instrumentoId=insertarRegistro($dbAcreditacion,'acreditacion_observacion_instrumentos',$data); }
                guardarPuntosPauta($dbAcreditacion,$instrumentoId,$elementoPrincipal,$puntosSeleccionados);
                guardarEstablecimientosPauta($dbAcreditacion,$instrumentoId,$establecimientosIdsPauta);
                bloquearVersionesAnteriores($dbAcreditacion,$instrumentoId,$nombre,$versionPost,$usuarioId);
                $pautaFinal=obtenerPauta($dbAcreditacion,$instrumentoId) ?: $data;
                registrarAuditoria($dbAcreditacion,$usuarioId,$id>0?'editar_pauta_empresarial':'crear_pauta_empresarial','acreditacion_observacion_instrumentos',$instrumentoId,'Se guardaron los datos generales. Asignación y Contenido y preguntas se gestionan desde botones externos.',$antes,$pautaFinal);
                header('Location: AcreditacionPautas.php?ok=guardada&instrumento_id='.$instrumentoId); exit();
            }
            if($accion==='guardar_configuracion_lms'){
                if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para gestionar contenido y preguntas.');
                $instrumentoId=entero($_POST['instrumento_id']??0);
                $pauta=obtenerPauta($dbAcreditacion,$instrumentoId);
                if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                if(esPautaBloqueadaPorVersion($pauta)) throw new Exception('Esta pauta está bloqueada porque existe una versión posterior. Solo se puede consultar.');

                $modalidad=limpiar($_POST['modalidad_pauta']??($pauta['modalidad_pauta']??'observacion_responsable'));
                if(!in_array($modalidad,['observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso'],true)) $modalidad='observacion_responsable';
                $tipo=limpiar($pauta['tipo_instrumento']??'digital');
                if($modalidad==='formulario') $tipo='formulario';
                if(in_array($modalidad,['lms_induccion','curso'],true)) $tipo='induccion';
                if(!in_array($tipo,['digital','formulario','consolidado_excel','mixto','induccion'],true)) $tipo='digital';

                $sujeto=limpiar($_POST['tipo_sujeto_evaluado']??($pauta['tipo_sujeto_evaluado']??'funcionario'));
                if(!in_array($sujeto,['funcionario','paciente','unidad','documento'],true)) $sujeto='funcionario';
                $firmaModo=limpiar($_POST['requiere_firma_modo']??'auto');
                $requiereFirma=$firmaModo==='si'?1:($firmaModo==='no'?0:null);

                $esObservacionTerreno = $modalidad === 'observacion_responsable';
                $esAutoaplicada = $modalidad === 'autoaplicada';
                $esInduccionInstitucional = $modalidad === 'lms_induccion';
                if($esObservacionTerreno || $esAutoaplicada || $esInduccionInstitucional){
                     
                    $sujeto='funcionario';
                    $tipo = $esInduccionInstitucional ? 'induccion' : 'digital';
                }
                $fechaCreacionAutomatica = ($esObservacionTerreno || $esAutoaplicada || $esInduccionInstitucional);
                $ocultarTiempoYAprobacion = ($esObservacionTerreno || $esAutoaplicada);
                $ocultarRutPaciente = ($esObservacionTerreno || $esAutoaplicada || $esInduccionInstitucional);
                $ocultarPlazoCumplimiento = ($esObservacionTerreno || $esInduccionInstitucional);

                $data=[
                    'modalidad_pauta'=>$modalidad,
                    'tipo_instrumento'=>$tipo,
                    'fecha_creacion_pauta'=>$fechaCreacionAutomatica ? date('Y-m-d') : (normalizarFecha($_POST['fecha_creacion_pauta']??($pauta['fecha_creacion_pauta']??date('Y-m-d'))) ?: date('Y-m-d')),
                    'fecha_proxima_revision'=>normalizarFecha($_POST['fecha_proxima_revision']??null),
                    'fecha_inicio_publicacion'=>normalizarFecha($_POST['fecha_inicio_publicacion']??null),
                    'fecha_vencimiento_global'=>normalizarFecha($_POST['fecha_vencimiento_global']??null),
                    'tiempo_estimado_minutos'=>$ocultarTiempoYAprobacion ? max(1,entero($pauta['tiempo_estimado_minutos']??15,15)) : max(1,entero($_POST['tiempo_estimado_minutos']??15,15)),
                    'plazo_cumplimiento_dias'=>$ocultarPlazoCumplimiento ? max(1,entero($pauta['plazo_cumplimiento_dias']??5,5)) : max(1,entero($_POST['plazo_cumplimiento_dias']??5,5)),
                    'tipo_sujeto_evaluado'=>$sujeto,
                    'requiere_rut_paciente'=>$ocultarRutPaciente ? 0 : (isset($_POST['requiere_rut_paciente'])||$sujeto==='paciente'?1:0),
                    'requiere_firma'=>$requiereFirma,
                    'notificar_asignacion'=>isset($_POST['notificar_asignacion'])?1:0,
                    'notificar_vencimiento'=>isset($_POST['notificar_vencimiento'])?1:0,
                    'dias_aviso_vencimiento'=>max(0,entero($_POST['dias_aviso_vencimiento']??3,3)),
                    'requiere_material_lms'=>$esObservacionTerreno ? 0 : ($esInduccionInstitucional ? 1 : (isset($_POST['requiere_material_lms'])||$modalidad==='curso'?1:0)),
                    'puntaje_aprobacion'=>$ocultarTiempoYAprobacion ? min(100,max(0,decimalValor($pauta['puntaje_aprobacion']??70,70))) : min(100,max(0,decimalValor($_POST['puntaje_aprobacion']??70,70))),
                    'permite_reintento'=>$esObservacionTerreno ? 0 : (isset($_POST['permite_reintento'])?1:0),
                    'intentos_maximos'=>$esObservacionTerreno ? max(1,entero($pauta['intentos_maximos']??1,1)) : max(1,entero($_POST['intentos_maximos']??3,3)),
                    'updated_at'=>date('Y-m-d H:i:s')
                ];
                 
                $dbAcreditacion->begin_transaction();
                try{
                    actualizarRegistro($dbAcreditacion,'acreditacion_observacion_instrumentos',$data,'id=?',[$instrumentoId]);
                    guardarItemsPreguntas($dbAcreditacion,$instrumentoId,trim((string)($_POST['preguntas_json']??'')));
                    guardarMateriales($dbAcreditacion,$instrumentoId,trim((string)($_POST['materiales_json']??'')),$usuarioId);
                    guardarSlidesIntro($dbAcreditacion,$instrumentoId,trim((string)($_POST['slides_intro_json']??'')),$usuarioId);
                    registrarAuditoria($dbAcreditacion,$usuarioId,'gestionar_configuracion_lms','acreditacion_observacion_instrumentos',$instrumentoId,'Se actualizó modalidad, fechas, correos, material de apoyo, introducción visual y preguntas sin borrar historial de preguntas/materiales.',$pauta,obtenerPauta($dbAcreditacion,$instrumentoId));
                    $dbAcreditacion->commit();
                }catch(Exception $e){
                    $dbAcreditacion->rollback();
                    throw $e;
                }
                header('Location: AcreditacionPautas.php?ok=configuracion&instrumento_id='.$instrumentoId); exit();
            }
            if($accion==='guardar_asignaciones'){
                if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para gestionar asignaciones.');
                $instrumentoId=entero($_POST['instrumento_id']??0);
                $pauta=obtenerPauta($dbAcreditacion,$instrumentoId);
                if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                $creadas=guardarAsignaciones($dbAcreditacion,$dbPrincipal,$instrumentoId,$pauta,$usuarioId);
                registrarAuditoria($dbAcreditacion,$usuarioId,'gestionar_asignaciones_pauta','acreditacion_observacion_asignaciones',$instrumentoId,'Se actualizaron asignaciones. Asignaciones nuevas: '.$creadas,null,$pauta);
                header('Location: AcreditacionPautas.php?ok=asignaciones&instrumento_id='.$instrumentoId); exit();
            }
            if($accion==='editar_asignacion_individual'){
                if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para editar asignaciones.');
                $instrumentoId=entero($_POST['instrumento_id']??0);
                $asignacionId=entero($_POST['asignacion_id']??0);
                $pauta=obtenerPauta($dbAcreditacion,$instrumentoId);
                if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                actualizarAsignacionIndividual($dbAcreditacion,$dbPrincipal,$asignacionId,$instrumentoId,$pauta,$usuarioId);
                registrarAuditoria($dbAcreditacion,$usuarioId,'editar_asignacion_individual','acreditacion_observacion_asignaciones',$asignacionId,'Se editó una asignación individual de la pauta.',null,obtenerAsignacionPorId($dbAcreditacion,$asignacionId));
                header('Location: AcreditacionPautas.php?ok=asignacion_editada&asig_id='.$instrumentoId); exit();
            }
            if($accion==='eliminar_asignacion_individual'){
                if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para eliminar asignaciones.');
                $instrumentoId=entero($_POST['instrumento_id']??0);
                $asignacionId=entero($_POST['asignacion_id']??0);
                $pauta=obtenerPauta($dbAcreditacion,$instrumentoId);
                if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                $antes=obtenerAsignacionPorId($dbAcreditacion,$asignacionId);
                eliminarAsignacionIndividual($dbAcreditacion,$asignacionId,$instrumentoId);
                registrarAuditoria($dbAcreditacion,$usuarioId,'eliminar_asignacion_individual','acreditacion_observacion_asignaciones',$asignacionId,'Se eliminó/anuló una asignación individual de la pauta.',$antes,obtenerAsignacionPorId($dbAcreditacion,$asignacionId));
                header('Location: AcreditacionPautas.php?ok=asignacion_eliminada&asig_id='.$instrumentoId); exit();
            }
            if($accion==='eliminar_todas_asignaciones'){
                if(!$puedeEditar && !$puedeCrear) throw new Exception('No tienes permiso para eliminar asignaciones.');
                $instrumentoId=entero($_POST['instrumento_id']??0);
                $pauta=obtenerPauta($dbAcreditacion,$instrumentoId);
                if(!$pauta || !empty($pauta['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                $eliminadas=eliminarTodasAsignacionesPauta($dbAcreditacion,$instrumentoId);
                registrarAuditoria($dbAcreditacion,$usuarioId,'eliminar_todas_asignaciones','acreditacion_observacion_asignaciones',$instrumentoId,'Se eliminaron/anularon asignaciones abiertas. Total: '.$eliminadas,null,$pauta);
                header('Location: AcreditacionPautas.php?ok=asignaciones_eliminadas&asig_id='.$instrumentoId); exit();
            }
            if($accion==='duplicar_pauta'){
                if(!$puedeCrear) throw new Exception('No tienes permiso para duplicar pautas.');
                $id=entero($_POST['instrumento_id']??0);
                $origen=obtenerPauta($dbAcreditacion,$id);
                if(!$origen || !empty($origen['eliminado'])) throw new Exception('Pauta no encontrada o eliminada.');
                $comoVersion=!empty($_POST['duplicar_como_version']);
                $nuevoId=duplicarPautaCompleta($dbAcreditacion,$id,$usuarioId,$comoVersion);
                $nuevo=obtenerPauta($dbAcreditacion,$nuevoId);
                $detalle=$comoVersion
                    ? 'Se duplicó la pauta como nueva versión. La versión anterior quedó bloqueada para consulta histórica.'
                    : 'Se duplicó la pauta como copia independiente en estado borrador.';
                registrarAuditoria($dbAcreditacion,$usuarioId,$comoVersion?'duplicar_pauta_version':'duplicar_pauta_copia','acreditacion_observacion_instrumentos',$nuevoId,$detalle,$origen,$nuevo);
                header('Location: AcreditacionPautas.php?ok=duplicada&instrumento_id='.$nuevoId); exit();
            }
            if($accion==='eliminar_pauta'){
                if(!$puedeEliminar) throw new Exception('No tienes permiso para eliminar pautas.'); $id=entero($_POST['instrumento_id']??0); $antes=obtenerPauta($dbAcreditacion,$id); if(!$antes) throw new Exception('Pauta no encontrada.');
                actualizarRegistro($dbAcreditacion,'acreditacion_observacion_instrumentos',['eliminado'=>1,'estado'=>'inactivo','deleted_at'=>date('Y-m-d H:i:s'),'deleted_by'=>$usuarioId,'deleted_reason'=>limpiar($_POST['motivo']??'Eliminación lógica desde diseñador empresarial')],'id=?',[$id]);
                registrarAuditoria($dbAcreditacion,$usuarioId,'eliminar_logico','acreditacion_observacion_instrumentos',$id,'Pauta enviada a papelera lógica.',$antes,null); header('Location: AcreditacionPautas.php?ok=eliminada'); exit();
            }
            if($accion==='restaurar_pauta'){
                if(!$puedeEditar) throw new Exception('No tienes permiso para restaurar pautas.'); $id=entero($_POST['instrumento_id']??0); $antes=obtenerPauta($dbAcreditacion,$id); if(!$antes) throw new Exception('Pauta no encontrada.');
                actualizarRegistro($dbAcreditacion,'acreditacion_observacion_instrumentos',['eliminado'=>0,'estado'=>'borrador','deleted_at'=>null,'deleted_by'=>null,'deleted_reason'=>null],'id=?',[$id]);
                registrarAuditoria($dbAcreditacion,$usuarioId,'restaurar_pauta','acreditacion_observacion_instrumentos',$id,'Pauta restaurada desde papelera lógica.',$antes,obtenerPauta($dbAcreditacion,$id)); header('Location: AcreditacionPautas.php?ok=restaurada&instrumento_id='.$id); exit();
            }
        } catch(Exception $e){ $mensaje_error=$e->getMessage(); }
    }
}
if(isset($_GET['ok'])){ $mensaje_exito=['guardada'=>'Pauta guardada correctamente. Ahora puedes usar los botones Asignación y Contenido y preguntas.','configuracion'=>'Contenido y preguntas actualizado correctamente.','asignaciones'=>'Asignaciones actualizadas correctamente.','asignacion_editada'=>'Asignación editada correctamente.','asignacion_eliminada'=>'Asignación eliminada correctamente.','asignaciones_eliminadas'=>'Asignaciones abiertas eliminadas correctamente.','duplicada'=>'Pauta duplicada correctamente. Si fue creada como nueva versión, la versión anterior quedó bloqueada para consulta histórica.','eliminada'=>'Pauta enviada a papelera lógica.','restaurada'=>'Pauta restaurada correctamente.'][$_GET['ok']]??'Operación realizada.'; }




$editId=entero($_GET['edit_id']??0); $instrumentoSeleccionado=entero($_GET['instrumento_id']??0); $q=limpiar($_GET['q']??''); $fModalidad=limpiar($_GET['modalidad']??''); $fEstado=limpiar($_GET['estado']??''); $verPapelera=isset($_GET['papelera']);
$where=['i.eliminado = '.($verPapelera?'1':'0')]; $types=''; $params=[];
if(!$esAdmin){
    if(!empty($idsEstablecimientosParaPauta)){
        $placeholdersEst=implode(',', array_fill(0,count($idsEstablecimientosParaPauta),'?'));
        $where[]="(i.establecimiento_id IS NULL
                   OR i.establecimiento_id IN ($placeholdersEst)
                   OR EXISTS (
                        SELECT 1
                        FROM acreditacion_observacion_instrumento_establecimientos ie
                        WHERE ie.instrumento_id = i.id
                          AND ie.activo = 1
                          AND ie.establecimiento_id IN ($placeholdersEst)
                   ))";
        $types .= str_repeat('i', count($idsEstablecimientosParaPauta));
        foreach($idsEstablecimientosParaPauta as $idEstVisible){ $params[]=(int)$idEstVisible; }
        $types .= str_repeat('i', count($idsEstablecimientosParaPauta));
        foreach($idsEstablecimientosParaPauta as $idEstVisible){ $params[]=(int)$idEstVisible; }
    } else {
        $where[]='i.establecimiento_id IS NULL';
    }
}
if($q!==''){ $where[]='(i.codigo LIKE ? OR i.nombre LIKE ? OR i.descripcion LIKE ?)'; $like='%'.$q.'%'; $types.='sss'; $params[]=$like;$params[]=$like;$params[]=$like; }
if(in_array($fModalidad,['observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso'],true)){ $where[]='i.modalidad_pauta=?'; $types.='s'; $params[]=$fModalidad; }
if(in_array($fEstado,['borrador','vigente','inactivo'],true)){ $where[]='i.estado=?'; $types.='s'; $params[]=$fEstado; }
$sql="SELECT i.*, COALESCE(it.total_items,0) total_items, COALESCE(mat.total_mat,0) total_materiales, COALESCE(asig.total_asig,0) total_asignaciones, COALESCE(asig.pendientes,0) asignaciones_pendientes, COALESCE(asig.anuladas,0) asignaciones_anuladas
      FROM acreditacion_observacion_instrumentos i
      LEFT JOIN (SELECT instrumento_id, COUNT(*) total_items FROM acreditacion_observacion_items WHERE activo=1 GROUP BY instrumento_id) it ON it.instrumento_id=i.id
      LEFT JOIN (SELECT instrumento_id, COUNT(*) total_mat FROM acreditacion_lms_materiales WHERE activo=1 GROUP BY instrumento_id) mat ON mat.instrumento_id=i.id
      LEFT JOIN (
          SELECT instrumento_id,
                 SUM(CASE WHEN estado <> 'anulada' THEN 1 ELSE 0 END) total_asig,
                 SUM(CASE WHEN estado IN ('pendiente','en_proceso','vencida') THEN 1 ELSE 0 END) pendientes,
                 SUM(CASE WHEN estado = 'anulada' THEN 1 ELSE 0 END) anuladas
          FROM acreditacion_observacion_asignaciones
          GROUP BY instrumento_id
      ) asig ON asig.instrumento_id=i.id
      WHERE ".implode(' AND ',$where)." ORDER BY i.updated_at DESC, i.id DESC LIMIT 150";
$instrumentos=[]; if($stmt=$dbAcreditacion->prepare($sql)){ if($types)bindParams($stmt,$types,$params); $stmt->execute(); $res=$stmt->get_result(); while($r=$res->fetch_assoc())$instrumentos[]=$r; $stmt->close(); }
$establecimientosInstrumentosMap=mapearEstablecimientosInstrumentos($dbAcreditacion,$instrumentos);
if($instrumentoSeleccionado<=0 && !empty($instrumentos)) $instrumentoSeleccionado=(int)$instrumentos[0]['id'];
$abrirNuevaPauta=isset($_GET['nueva']);
$editPauta=$editId>0?obtenerPauta($dbAcreditacion,$editId):null;
$pautaBloqueada=esPautaBloqueadaPorVersion($editPauta);
$editMateriales='[]'; $editPreguntas='[]';
$configId=entero($_GET['config_id']??0);
$configPauta=$configId>0?obtenerPauta($dbAcreditacion,$configId):null;
$configPautaBloqueada=esPautaBloqueadaPorVersion($configPauta);
$configMateriales=$configPauta?obtenerMaterialesJson($dbAcreditacion,(int)$configPauta['id']):'[]';
$configSlidesIntro=$configPauta?obtenerSlidesIntroJson($dbAcreditacion,(int)$configPauta['id']):'[]';
$configPreguntas=$configPauta?obtenerPreguntasJson($dbAcreditacion,(int)$configPauta['id']):'[]';
$editPuntosSeleccionados=$editPauta?obtenerPuntosSeleccionadosPauta($dbAcreditacion,(int)$editPauta['id']):[];
$editPuntosSeleccionadosSet=array_fill_keys($editPuntosSeleccionados,true);
$editEstablecimientosSeleccionados=$editPauta?obtenerEstablecimientosSeleccionadosPauta($dbAcreditacion,(int)$editPauta['id']):[];
$editEstablecimientosSeleccionadosSet=array_fill_keys($editEstablecimientosSeleccionados,true);
$editAsignacion=$editPauta?obtenerAsignacionPrincipal($dbAcreditacion,(int)$editPauta['id']):null;
$editAsignacionUsuarios=$editPauta?obtenerUsuariosAsignadosPauta($dbAcreditacion,(int)$editPauta['id']):[];
$asigId=entero($_GET['asig_id']??0);
$asigPauta=$asigId>0?obtenerPauta($dbAcreditacion,$asigId):null;
$asigAsignacion=$asigPauta?obtenerAsignacionPrincipal($dbAcreditacion,(int)$asigPauta['id']):null;
$asigAsignacionUsuarios=$asigPauta?obtenerUsuariosAsignadosPauta($dbAcreditacion,(int)$asigPauta['id']):[];
$asigDetalle=$asigPauta?obtenerAsignacionesDetallePauta($dbAcreditacion,$dbPrincipal,(int)$asigPauta['id'],$establecimientos):[];
$kpi=['total'=>0,'lms'=>0,'asignadas'=>0,'vencen'=>0]; if($res=$dbAcreditacion->query("SELECT COUNT(*) total, SUM(CASE WHEN modalidad_pauta IN ('formulario','lms_induccion','curso') THEN 1 ELSE 0 END) lms FROM acreditacion_observacion_instrumentos WHERE eliminado=0")){ $r=$res->fetch_assoc(); $kpi['total']=(int)$r['total']; $kpi['lms']=(int)$r['lms']; }
if($res=$dbAcreditacion->query("SELECT COUNT(*) total, SUM(CASE WHEN fecha_limite IS NOT NULL AND fecha_limite <= DATE_ADD(CURDATE(), INTERVAL 3 DAY) AND estado IN ('pendiente','en_proceso') THEN 1 ELSE 0 END) vencen FROM acreditacion_observacion_asignaciones WHERE estado <> 'anulada'")){ $r=$res->fetch_assoc(); $kpi['asignadas']=(int)$r['total']; $kpi['vencen']=(int)$r['vencen']; }
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acreditación APS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css" rel="stylesheet">
<style>
:root{--bg:#f4f7fb;--card:#fff;--border:#e2e8f0;--navy:#0f172a;--muted:#64748b;--blue:#0d6efd;--yellow:#ffc107;--shadow:0 12px 30px rgba(15,23,42,.07);--radius:18px}
body{background:var(--bg);color:var(--navy)}.page-shell{padding:1rem 1.1rem 2rem}.card-pro{border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow);background:var(--card)}.hero{border-top:4px solid var(--yellow)}.section-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.07rem;color:var(--muted);font-weight:900}.btn-round{border-radius:12px}.form-label{font-size:.76rem;font-weight:900;color:#26364f}.muted{color:#64748b}.kpi-val{font-size:1.45rem;font-weight:950;line-height:1}.pill{display:inline-flex;gap:.35rem;align-items:center;border:1px solid #dbe4ef;background:#f8fafc;border-radius:999px;padding:.24rem .55rem;font-size:.74rem;font-weight:800}.mode-card{border:1px solid #dbe4ef;background:#fff;border-radius:16px;padding:.85rem;cursor:pointer;height:100%;transition:.18s}.mode-card:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(15,23,42,.08);border-color:#93c5fd}.mode-card.active{border-color:#0d6efd;background:#f8fbff;box-shadow:0 0 0 3px rgba(13,110,253,.12)}.mode-card input{position:absolute;opacity:0}.form-section{border:1px solid #e2e8f0;border-radius:18px;background:#fff;overflow:hidden}.form-section-head{display:flex;gap:.7rem;padding:1rem;border-bottom:1px solid #edf2f7;background:linear-gradient(90deg,#f8fbff,#fff)}.form-section-icon{width:38px;height:38px;border-radius:14px;background:#eff6ff;color:#0d6efd;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto}.form-section-body{padding:1rem}.lms-box{border:1px solid #fde68a;background:linear-gradient(135deg,#fffbeb,#fff);border-radius:18px;padding:1rem}.assign-box{border:1px solid #bbf7d0;background:linear-gradient(135deg,#f0fdf4,#fff);border-radius:18px;padding:1rem}.question-preview,.material-preview{display:grid;gap:.55rem;max-height:260px;overflow:auto}.preview-item{border:1px solid #e2e8f0;background:#fff;border-radius:14px;padding:.7rem;display:flex;justify-content:space-between;gap:.6rem}.table thead th{font-size:.68rem;text-transform:uppercase;color:#64748b;letter-spacing:.06rem;background:#f8fafc}.sticky-actions{position:sticky;bottom:0;background:#fff;border-top:1px solid #e2e8f0;padding:1rem;margin:0 -1rem -1rem}.modal-xl{--bs-modal-width:1180px}.full-preview-box{border:1px solid #dbe4ef;background:#f8fafc;border-radius:14px;padding:.68rem .8rem;min-height:52px;font-size:.82rem;color:#334155;line-height:1.35}.full-preview-empty{color:#64748b}.relation-box{border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#ffffff);border-radius:16px;padding:.78rem .9rem;max-height:170px;overflow:auto}.relation-title{font-size:.7rem;text-transform:uppercase;letter-spacing:.06rem;color:#1d4ed8;font-weight:950;margin-bottom:.45rem}.relation-chip{display:inline-flex;align-items:center;gap:.25rem;border:1px solid #bae6fd;background:#ecfeff;color:#155e75;border-radius:999px;padding:.22rem .5rem;font-size:.75rem;font-weight:850;margin:.15rem}.relation-check{display:flex;gap:.5rem;align-items:flex-start;border:1px solid #dbeafe;background:#fff;border-radius:14px;padding:.55rem .7rem;margin:.35rem 0;font-size:.82rem;font-weight:800;color:#1e3a8a}.relation-check input{margin-top:.2rem}.locked-panel{border:1px solid #fecaca;background:#fff1f2;color:#991b1b;border-radius:16px;padding:.85rem 1rem;font-weight:800}.code-auto-box{background:#f8fafc;border:1px solid #e2e8f0}.code-auto-box input[readonly]{background:#fff;font-weight:900;letter-spacing:.02rem}.modal{overflow-y:auto}.modal-dialog-scrollable{height:calc(100% - 1.5rem)}.modal-dialog-scrollable .modal-content{max-height:100%;overflow:hidden}.modal-dialog-scrollable .modal-body{overflow-y:auto;max-height:calc(100vh - 190px)}.modal-dialog-scrollable form{display:flex;flex-direction:column;min-height:0;max-height:100%}.modal-dialog-scrollable form>.modal-body{flex:1 1 auto;min-height:0}.modal-dialog-scrollable form>.modal-footer{flex:0 0 auto}.sticky-actions{z-index:3}.btn-assign{border-color:#22c55e;color:#166534;background:#f0fdf4}.btn-assign:hover{background:#16a34a;border-color:#16a34a;color:#fff}.btn-icon-only{width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;padding:0}.btn-icon-only i{margin:0!important}.modal-content{border-radius:18px}.modal-header{padding:1rem 1.25rem}.modal-body{background:#fff;padding-bottom:1.25rem!important}.modal-footer.sticky-actions{position:relative;bottom:auto;margin:0;padding:.95rem 1.25rem;background:#fff;border-top:1px solid #e2e8f0;display:flex;align-items:center;justify-content:flex-end;gap:.55rem;z-index:5}.modal-footer.sticky-actions .btn{min-height:38px}.modal-dialog-scrollable .modal-body{overflow-y:auto;max-height:calc(100vh - 165px);padding-bottom:1.25rem!important}.modal-dialog-scrollable .modal-content{max-height:calc(100vh - 1.5rem);overflow:hidden}.modal-dialog-scrollable form{display:flex;flex-direction:column;max-height:calc(100vh - 1.5rem);min-height:0}.modal-dialog-scrollable form>.modal-body{flex:1 1 auto;min-height:0}.modal-dialog-scrollable form>.modal-footer{flex:0 0 auto}.actions-cell{display:inline-flex;gap:.28rem;align-items:center;justify-content:flex-end;flex-wrap:nowrap}
.builder-shell{border:1px solid #dbe4ef;background:linear-gradient(135deg,#f8fbff 0%,#ffffff 58%,#f8fafc 100%);border-radius:20px;padding:1rem}.builder-toolbar{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-bottom:.85rem}.builder-title{display:flex;align-items:center;gap:.65rem}.builder-title .icon{width:42px;height:42px;border-radius:15px;display:inline-flex;align-items:center;justify-content:center;background:#e0f2fe;color:#075985}.builder-note{border:1px dashed #bae6fd;background:#f0f9ff;color:#075985;border-radius:14px;padding:.65rem .8rem;font-size:.82rem;font-weight:700}.builder-card{border:1px solid #e2e8f0;background:#fff;border-radius:18px;padding:1rem;box-shadow:0 8px 22px rgba(15,23,42,.045)}.builder-list{display:grid;gap:.7rem;max-height:430px;overflow:auto;padding-right:.25rem}.builder-empty{border:1px dashed #cbd5e1;background:#f8fafc;border-radius:18px;padding:1.25rem;text-align:center;color:#64748b;font-weight:800}.item-card{border:1px solid #dbe4ef;background:#fff;border-radius:18px;padding:.85rem;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.75rem;align-items:start}.item-card:hover{border-color:#93c5fd;box-shadow:0 10px 24px rgba(15,23,42,.07)}.item-meta{display:flex;gap:.35rem;flex-wrap:wrap;margin:.38rem 0}.soft-badge{display:inline-flex;align-items:center;gap:.28rem;border:1px solid #dbe4ef;background:#f8fafc;border-radius:999px;padding:.18rem .48rem;font-size:.72rem;font-weight:850;color:#475569}.soft-badge.ok{border-color:#bbf7d0;background:#f0fdf4;color:#166534}.soft-badge.warn{border-color:#fde68a;background:#fffbeb;color:#92400e}.soft-badge.blue{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}.item-actions{display:flex;gap:.28rem;align-items:center;flex-wrap:nowrap}.option-builder{border:1px solid #e2e8f0;background:#f8fafc;border-radius:16px;padding:.75rem}.option-pill{display:flex;justify-content:space-between;gap:.6rem;align-items:center;border:1px solid #e2e8f0;background:#fff;border-radius:14px;padding:.48rem .6rem;margin-top:.45rem}.option-pill.correct{border-color:#86efac;background:#f0fdf4}.edit-state{border:1px solid #fed7aa;background:#fff7ed;color:#9a3412;border-radius:14px;padding:.55rem .75rem;font-size:.82rem;font-weight:850;display:none}.edit-state.show{display:block}.mode-card strong,.mode-card small{display:block}.mode-card i{font-size:1.25rem;color:#0d6efd;margin-bottom:.35rem}.mode-card small{color:#64748b;font-size:.72rem;margin-top:.18rem}.support-box{border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#ffffff);border-radius:18px;padding:1rem}.support-preview{display:grid;gap:.6rem;max-height:330px;overflow:auto}.btn-soft-primary{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}.btn-soft-primary:hover{background:#0d6efd;color:#fff;border-color:#0d6efd}.btn-soft-warning{border-color:#fde68a;background:#fffbeb;color:#92400e}.btn-soft-warning:hover{background:#ffc107;color:#111;border-color:#ffc107}.observacion-locked{background:#f8fafc!important;color:#64748b!important;cursor:not-allowed}.option-row-pro{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:.55rem;align-items:center}.option-col-check{min-width:112px}.option-col-btn .btn{min-width:48px;white-space:nowrap}.option-col-btn .btn i{margin:0}.option-builder .form-check-label{line-height:1.15}.observacion-locked{font-weight:900}@media(max-width:520px){.option-row-pro{grid-template-columns:1fr}.option-col-check{min-width:0}.option-col-btn .btn{width:100%}}

.form-designer-banner{border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff 0%,#ffffff 55%,#f8fafc 100%);border-radius:20px;padding:1rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1rem}.designer-kicker{font-size:.7rem;text-transform:uppercase;letter-spacing:.08rem;font-weight:950;color:#1d4ed8}.designer-title{font-weight:950;color:#0f172a;margin:0}.designer-subtitle{color:#64748b;font-size:.86rem;margin:0}.designer-actions{display:flex;gap:.5rem;flex-wrap:wrap}.quick-field-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.45rem;margin-top:.75rem}.quick-field-btn{border:1px solid #dbe4ef;background:#fff;border-radius:14px;padding:.55rem .45rem;text-align:left;font-size:.75rem;font-weight:850;color:#334155;transition:.15s}.quick-field-btn:hover{border-color:#60a5fa;background:#eff6ff;color:#1d4ed8}.quick-field-btn i{margin-right:.25rem}.google-form-preview{background:#f1f5f9;border:1px solid #dbe4ef;border-radius:22px;padding:1rem;max-height:520px;overflow:auto}.gf-cover{background:#fff;border-top:8px solid #0d6efd;border-radius:18px;border-left:1px solid #e2e8f0;border-right:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;padding:1.1rem 1.2rem;margin-bottom:1rem;box-shadow:0 8px 18px rgba(15,23,42,.05)}.gf-cover-title{font-size:1.15rem;font-weight:950;color:#0f172a;margin:0}.gf-cover-desc{font-size:.84rem;color:#64748b;margin:.3rem 0 0}.gf-section{background:#fff;border:1px solid #e2e8f0;border-radius:18px;margin-bottom:1rem;overflow:hidden;box-shadow:0 8px 18px rgba(15,23,42,.04)}.gf-section-head{background:linear-gradient(90deg,#0d6efd,#003e7a);color:#fff;padding:.8rem 1rem;font-weight:900}.gf-field{padding:1rem;border-top:1px solid #eef2f7}.gf-field:first-child{border-top:0}.gf-label{font-size:.92rem;font-weight:850;color:#111827;margin-bottom:.35rem}.gf-required{color:#dc2626;margin-left:.2rem}.gf-help{font-size:.78rem;color:#64748b;margin-bottom:.55rem}.gf-control{border:1px solid #cbd5e1;border-radius:12px;background:#fff;min-height:40px;padding:.55rem .75rem;color:#94a3b8;font-size:.86rem}.gf-control.textarea{min-height:92px}.gf-options{display:grid;gap:.42rem}.gf-option{display:flex;align-items:center;gap:.5rem;color:#475569;font-size:.86rem}.gf-radio{width:16px;height:16px;border:2px solid #94a3b8;border-radius:999px}.gf-check{width:16px;height:16px;border:2px solid #94a3b8;border-radius:4px}.gf-sign{height:70px;border:1px dashed #94a3b8;border-radius:12px;background:linear-gradient(135deg,#fff,#f8fafc);display:flex;align-items:center;justify-content:center;color:#64748b;font-size:.82rem}.gf-empty{border:1px dashed #cbd5e1;background:#fff;border-radius:18px;padding:1.3rem;text-align:center;color:#64748b;font-weight:850}.section-summary{display:flex;gap:.45rem;flex-wrap:wrap;margin-top:.5rem}.section-summary .soft-badge{background:#fff}.preview-heading{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-bottom:.75rem}.preview-heading h6{margin:0;font-weight:950}.preview-heading small{color:#64748b}.form-builder-grid{display:grid;grid-template-columns:420px minmax(0,1fr);gap:1rem}@media(max-width:1200px){.form-builder-grid{grid-template-columns:1fr}.quick-field-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}.intro-slide{position:relative;border-radius:24px;padding:1.15rem 1.25rem;min-height:250px;color:#fff;box-shadow:0 18px 42px rgba(15,23,42,.18);overflow:hidden;border:1px solid rgba(255,255,255,.18);isolation:isolate}.intro-slide:before{content:'';position:absolute;inset:0;background:radial-gradient(circle at top right,rgba(255,255,255,.24),transparent 30%),radial-gradient(circle at bottom left,rgba(255,204,0,.22),transparent 32%),linear-gradient(90deg,rgba(255,255,255,.08),transparent 45%);z-index:0}.intro-slide:after{content:'';position:absolute;right:-90px;bottom:-130px;width:360px;height:360px;border-radius:999px;border:34px solid rgba(255,255,255,.10);z-index:0}.intro-slide>*{position:relative;z-index:1}.intro-slide-brand{display:flex;align-items:center;justify-content:space-between;gap:.8rem;margin-bottom:1rem}.intro-slide-brand-left{display:flex;align-items:center;gap:.65rem;min-width:0}.intro-slide-logo-wrap{width:58px;height:58px;border-radius:18px;background:#fff;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 10px 22px rgba(15,23,42,.18);padding:.35rem;flex:0 0 auto}.intro-slide-logo{max-width:100%;max-height:100%;object-fit:contain}.intro-slide-brand-title{font-weight:950;font-size:.84rem;line-height:1.15}.intro-slide-brand-subtitle{font-size:.68rem;opacity:.84;font-weight:750}.intro-slide-brand-badge{border:1px solid rgba(255,255,255,.28);background:rgba(255,255,255,.14);border-radius:999px;padding:.28rem .58rem;font-size:.68rem;font-weight:950;white-space:nowrap}.intro-slide-content{display:grid;grid-template-columns:76px minmax(0,1fr);gap:1rem;align-items:start}.intro-slide-icon{width:76px;height:76px;border-radius:24px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.22);display:flex;align-items:center;justify-content:center;box-shadow:inset 0 1px 0 rgba(255,255,255,.20)}.intro-slide-icon i{font-size:2.05rem}.intro-slide-kicker{font-size:.72rem;text-transform:uppercase;letter-spacing:.10rem;font-weight:950;opacity:.94;color:#ffec99}.intro-slide-title{font-size:1.38rem;line-height:1.15;font-weight:950;margin-top:.28rem;letter-spacing:-.02rem}.intro-slide-subtitle{font-size:.96rem;font-weight:850;margin-top:.38rem;opacity:.98}.intro-slide-desc{font-size:.91rem;line-height:1.58;margin-top:.68rem;max-width:900px;opacity:.96}.intro-slide-footer{display:flex;gap:.45rem;flex-wrap:wrap;margin-top:1rem;padding-top:.75rem;border-top:1px solid rgba(255,255,255,.18)}.intro-slide .soft-badge{background:rgba(255,255,255,.15);color:#fff;border-color:rgba(255,255,255,.25)}.intro-slide.mini{min-height:auto;margin-bottom:.85rem;padding:1rem}.intro-slide.mini .intro-slide-brand{margin-bottom:.75rem}.intro-slide.mini .intro-slide-logo-wrap{width:44px;height:44px;border-radius:14px}.intro-slide.mini .intro-slide-content{grid-template-columns:54px minmax(0,1fr);gap:.75rem}.intro-slide.mini .intro-slide-icon{width:54px;height:54px;border-radius:17px}.intro-slide.mini .intro-slide-icon i{font-size:1.45rem}.intro-slide.mini .intro-slide-title{font-size:1.08rem}.intro-slide.mini .intro-slide-desc{font-size:.84rem}.intro-stack{display:grid;gap:.8rem}.theme-primary{background:linear-gradient(135deg,#003e7a 0%,#0b5ed7 64%,#0f172a 100%)}.theme-success{background:linear-gradient(135deg,#003e7a 0%,#198754 68%,#0f5132 100%)}.theme-warning{background:linear-gradient(135deg,#003e7a 0%,#f59e0b 72%,#8a5a00 100%)}.theme-danger{background:linear-gradient(135deg,#003e7a 0%,#dc3545 68%,#7f1d1d 100%)}.theme-info{background:linear-gradient(135deg,#003e7a 0%,#0ea5e9 72%,#075985 100%)}.theme-purple{background:linear-gradient(135deg,#003e7a 0%,#7c3aed 70%,#4c1d95 100%)}.theme-dark{background:linear-gradient(135deg,#003e7a 0%,#1e293b 62%,#0f172a 100%)}.carousel-control-prev,.carousel-control-next{width:10%}.carousel-indicators [data-bs-target]{background-color:#003e7a}.support-preview,.builder-list{scrollbar-width:thin}










.modal-xl{--bs-modal-width:min(1280px,92vw)}
.modal-dialog-scrollable .modal-content{max-height:calc(100vh - 1rem)}
.modal-dialog-scrollable form{max-height:calc(100vh - 1rem)}
.modal-dialog-scrollable .modal-body{max-height:calc(100vh - 145px);padding:1.35rem!important;background:#f8fafc}
#modalConfigLms .modal-header,
#modalContenidoPreguntas .modal-header{padding:1.15rem 1.4rem}
#modalConfigLms .modal-footer,
#modalContenidoPreguntas .modal-footer{padding:1rem 1.4rem}
.builder-shell{padding:1.25rem;margin-bottom:1.25rem;background:linear-gradient(135deg,#ffffff 0%,#f8fbff 100%)}
.builder-toolbar{margin-bottom:1.1rem;padding-bottom:.9rem;border-bottom:1px solid #e8eef7}
.builder-title .icon{width:48px;height:48px;border-radius:16px;font-size:1.15rem}
.builder-title h6{font-size:1.04rem}
.builder-title .small{font-size:.86rem;line-height:1.45}
.builder-card{padding:1.25rem;border-radius:20px}
.form-builder-grid{grid-template-columns:minmax(500px,540px) minmax(620px,1fr);gap:1.35rem;align-items:start}
#modalConfigLms .form-label,
#modalContenidoPreguntas .form-label{font-size:.80rem;margin-bottom:.4rem}
#modalConfigLms .form-control,
#modalConfigLms .form-select,
#modalContenidoPreguntas .form-control,
#modalContenidoPreguntas .form-select{min-height:44px;font-size:.94rem}
#modalConfigLms textarea.form-control,
#modalContenidoPreguntas textarea.form-control{line-height:1.45}
.option-builder{padding:1rem;border-radius:18px;margin-top:1rem!important}
.option-row-pro{grid-template-columns:minmax(0,1fr) 130px 110px;gap:.75rem}
.option-col-btn .btn{min-width:100px}
.quick-field-grid{gap:.7rem;margin-top:1rem}
.quick-field-btn{padding:.75rem .7rem;font-size:.82rem;border-radius:16px}
.builder-list{gap:.9rem;max-height:500px;padding-right:.45rem}
.item-card{padding:1rem;border-radius:20px;gap:1rem}
.item-card strong{font-size:.96rem;line-height:1.35}
.item-meta{gap:.45rem;margin:.55rem 0}
.soft-badge{font-size:.75rem;padding:.24rem .55rem}
.preview-heading{background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;padding:.85rem 1rem;margin-bottom:1rem;box-shadow:0 6px 16px rgba(15,23,42,.04)}
.preview-heading h6{font-size:1rem;line-height:1.25}
.preview-heading small{font-size:.84rem;line-height:1.4;display:block;margin-top:.15rem}
.google-form-preview{max-height:680px;padding:1.25rem;border-radius:24px;background:#eef2f7}
.gf-cover{padding:1.45rem 1.55rem;margin-bottom:1.25rem;border-radius:20px}
.gf-cover-title{font-size:1.30rem;line-height:1.25}
.gf-cover-desc{font-size:.92rem;line-height:1.55;margin-top:.45rem}
.gf-section{border-radius:20px;margin-bottom:1.25rem}
.gf-section-head{padding:1rem 1.2rem;font-size:1rem;line-height:1.25}
.gf-field{padding:1.25rem 1.3rem}
.gf-label{font-size:1rem;line-height:1.4;margin-bottom:.55rem}
.gf-help{font-size:.86rem;line-height:1.5;margin-bottom:.75rem}
.gf-options{gap:.6rem}
.gf-option{font-size:.93rem;line-height:1.35;align-items:flex-start}
.gf-radio,.gf-check{margin-top:.1rem;flex:0 0 auto}
.gf-control{min-height:46px;font-size:.93rem;padding:.7rem .85rem}
.gf-control.textarea{min-height:115px}
.gf-sign{height:92px;font-size:.9rem}
.support-preview{max-height:430px}

@media(max-width:1399.98px){
    .form-builder-grid{grid-template-columns:minmax(450px,500px) minmax(0,1fr)}
}
@media(max-width:1200px){
    .form-builder-grid{grid-template-columns:1fr!important}
    .google-form-preview{max-height:560px}
}
@media(max-width:768px){
    .modal-dialog-scrollable .modal-body{padding:1rem!important}
    .builder-shell{padding:1rem}
    .builder-card{padding:1rem}
    .option-row-pro{grid-template-columns:1fr}
    .option-col-btn .btn{width:100%}
}

@media(max-width:992px){.page-shell{padding:.65rem}.mode-grid{grid-template-columns:1fr!important}.table-responsive-card thead{display:none}.table-responsive-card tr,.table-responsive-card td{display:block;width:100%}.table-responsive-card tr{border:1px solid #e2e8f0;border-radius:16px;margin:.75rem;background:#fff}.table-responsive-card td{border:0;border-bottom:1px solid #edf2f7;display:flex;justify-content:space-between;gap:1rem}.table-responsive-card td::before{content:attr(data-label);font-weight:900;color:#64748b;font-size:.7rem;text-transform:uppercase}} 





 
#modalConfiguracionPauta .modal-dialog.modal-config-amplio{width:min(1320px,92vw);max-width:min(1320px,92vw);height:auto;margin:1.5rem auto;}
#modalConfiguracionPauta .modal-config-amplio .modal-content{max-height:calc(100vh - 3rem);border-radius:22px!important;overflow:hidden;}
#modalConfiguracionPauta .modal-header{padding:.95rem 1.25rem;background:linear-gradient(135deg,#003e7a,#0b5ed7)!important;border-bottom:5px solid #ffcc00;}
#modalConfiguracionPauta .modal-title{font-size:1.08rem;line-height:1.2;}
#modalConfiguracionPauta .modal-body{height:auto;max-height:calc(100vh - 175px);overflow:auto;background:#f4f7fb;padding:1.15rem 1.25rem!important;}
#modalConfiguracionPauta .modal-footer{min-height:64px;padding:.85rem 1.25rem;background:#fff;border-top:1px solid #dbe4ef;position:relative;bottom:auto;z-index:20;}
#modalConfiguracionPauta .d-grid.gap-3{gap:1rem!important;}
#modalConfiguracionPauta .form-section{border-radius:20px;box-shadow:0 8px 20px rgba(15,23,42,.045);}
#modalConfiguracionPauta .form-section-head{padding:.95rem 1.1rem;}
#modalConfiguracionPauta .form-section-body{padding:1.05rem;}
#modalConfiguracionPauta .builder-shell{padding:1.1rem;border-radius:22px;margin-bottom:1.1rem;}
#modalConfiguracionPauta .builder-toolbar{padding-bottom:.85rem;margin-bottom:1rem;border-bottom:1px solid #dbe4ef;}
#modalConfiguracionPauta .builder-card{padding:1.1rem;border-radius:20px;}
#modalConfiguracionPauta .form-builder-grid{display:grid;grid-template-columns:minmax(430px,500px) minmax(600px,1fr);gap:1.15rem;align-items:start;}
#modalConfiguracionPauta .builder-list{max-height:470px;min-height:260px;gap:.75rem;padding-right:.35rem;}
#modalConfiguracionPauta .support-preview{max-height:420px;min-height:230px;}
#modalConfiguracionPauta .google-form-preview{max-height:560px;min-height:420px;padding:1.1rem;border-radius:22px;}
#modalConfiguracionPauta .preview-heading{position:sticky;top:-1.15rem;z-index:8;background:#fff;border:1px solid #dbe4ef;}
#modalConfiguracionPauta .gf-cover{padding:1.2rem 1.3rem;}
#modalConfiguracionPauta .gf-field{padding:1.05rem 1.15rem;}
#modalConfiguracionPauta .item-card{grid-template-columns:minmax(0,1fr) auto;padding:.9rem;border-radius:18px;}
#modalConfiguracionPauta .item-actions{min-width:max-content;}
#modalConfiguracionPauta .option-row-pro{grid-template-columns:minmax(0,1fr) 122px 102px;gap:.65rem;}
#modalConfiguracionPauta .quick-field-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:.6rem;}
#modalConfiguracionPauta .mode-grid{grid-template-columns:repeat(auto-fit,minmax(175px,1fr))!important;}
#modalConfiguracionPauta .form-control,#modalConfiguracionPauta .form-select{min-height:42px;}
#modalConfiguracionPauta textarea.form-control{line-height:1.42;}
#modalConfiguracionPauta .builder-note{font-size:.84rem;line-height:1.45;}
@media(max-width:1399.98px){#modalConfiguracionPauta .modal-dialog.modal-config-amplio{width:min(1220px,94vw);max-width:min(1220px,94vw);}#modalConfiguracionPauta .form-builder-grid{grid-template-columns:minmax(410px,470px) minmax(0,1fr);}#modalConfiguracionPauta .quick-field-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:1199.98px){#modalConfiguracionPauta .modal-dialog.modal-config-amplio{width:94vw;max-width:94vw;margin:1rem auto;}#modalConfiguracionPauta .form-builder-grid{grid-template-columns:1fr;}#modalConfiguracionPauta .google-form-preview{min-height:380px;max-height:500px;}#modalConfiguracionPauta .builder-list,#modalConfiguracionPauta .support-preview{max-height:420px;}}
@media(max-width:767.98px){#modalConfiguracionPauta .modal-dialog.modal-config-amplio{width:96vw;max-width:96vw;margin:.75rem auto;}#modalConfiguracionPauta .modal-body{padding:1rem!important;max-height:calc(100vh - 155px);}#modalConfiguracionPauta .quick-field-grid{grid-template-columns:1fr;}#modalConfiguracionPauta .option-row-pro{grid-template-columns:1fr;}#modalConfiguracionPauta .item-card{grid-template-columns:1fr;}#modalConfiguracionPauta .item-actions{justify-content:flex-start;flex-wrap:wrap;}}
</style>
</head>
<body>
<?php include 'navegacion.php'; ?>
<div class="container-fluid page-shell">
    <div class="card card-pro hero mb-3"><div class="card-body p-3 p-lg-4"><div class="d-flex flex-column flex-xl-row justify-content-between gap-3 align-items-xl-center"><div><div class="section-label">Acreditación APS / Calidad</div><h1 class="h4 fw-bold mb-1">Centro de Pautas y Asignaciones</h1><p class="small text-muted mb-0">Crea pautas normales, pautas asignadas a responsables, autoaplicadas, inducciones y evaluaciones digitales.</p></div><?php if($puedeCrear): ?><a class="btn btn-primary btn-round" href="AcreditacionPautas.php?nueva=1"><i class="bi bi-plus-circle me-1"></i>Nueva pauta</a><?php endif; ?></div></div></div>

    <?php if($mensaje_exito): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?></div><?php endif; ?>
    <?php if($mensaje_error): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?></div><?php endif; ?>
    <?php if($mensaje_advertencia): ?><div class="alert alert-warning rounded-4 border-0 shadow-sm"><i class="bi bi-tools me-2"></i><?= h($mensaje_advertencia) ?></div><?php endif; ?>
    <?php if(empty($establecimientosParaPauta)): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><i class="bi bi-building-x me-2"></i>No se encontraron establecimientos asociados a tu usuario. Para crear pautas con establecimiento, primero debes tener asignado al menos uno.</div><?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Pautas</div><div class="kpi-val"><?= (int)$kpi['total'] ?></div><div class="small text-muted">Activas en sistema</div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Formularios / Inducciones</div><div class="kpi-val"><?= (int)$kpi['lms'] ?></div><div class="small text-muted">Formularios, apoyo o inducción</div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Asignaciones</div><div class="kpi-val"><?= (int)$kpi['asignadas'] ?></div><div class="small text-muted">Responsables/funcionarios</div></div></div></div>
        <div class="col-md-3"><div class="card card-pro"><div class="card-body"><div class="section-label">Alertas</div><div class="kpi-val"><?= (int)$kpi['vencen'] ?></div><div class="small text-muted">Vencen pronto</div></div></div></div>
    </div>

    <div class="card card-pro mb-3"><div class="card-body"><form class="row g-2 align-items-end"><div class="col-lg-4"><label class="form-label">Buscar</label><input name="q" class="form-control rounded-3" value="<?= h($q) ?>" placeholder="Código, nombre, descripción..."></div><div class="col-lg-3"><label class="form-label">Modalidad</label><select name="modalidad" class="form-select rounded-3"><option value="">Todas</option><?php foreach(['observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso'] as $m): ?><option value="<?= h($m) ?>" <?= $fModalidad===$m?'selected':'' ?>><?= h(textoModalidad($m)) ?></option><?php endforeach; ?></select></div><div class="col-lg-2"><label class="form-label">Estado</label><select name="estado" class="form-select rounded-3"><option value="">Todos</option><?php foreach(['borrador'=>'Borrador','vigente'=>'Vigente','inactivo'=>'Inactivo'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= $fEstado===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div><div class="col-lg-3 d-flex gap-2"><button class="btn btn-primary btn-round flex-fill"><i class="bi bi-search me-1"></i>Filtrar</button><a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round">Limpiar</a><a href="AcreditacionPautas.php?papelera=1" class="btn btn-outline-danger btn-round"><i class="bi bi-trash3"></i></a></div></form></div></div>

    <div class="card card-pro"><div class="card-body p-0"><div class="table-responsive table-responsive-card"><table class="table align-middle mb-0"><thead><tr><th>Pauta</th><th>Establecimientos</th><th>Modalidad</th><th>Fechas</th><th class="text-center">Contenido</th><th class="text-center">Asignaciones</th><th class="text-end">Acciones</th></tr></thead><tbody>
    <?php if(empty($instrumentos)): ?><tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-inbox fs-1 d-block mb-2"></i>No hay pautas con los filtros actuales.</td></tr><?php endif; ?>
    <?php foreach($instrumentos as $ins): ?>
        <tr>
            <td data-label="Pauta"><span class="pill text-primary border-primary-subtle bg-primary-subtle"><?= h($ins['codigo']) ?></span><?php if(!empty($ins['bloqueada_por_version'])): ?><span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle ms-1"><i class="bi bi-lock-fill me-1"></i>Versión bloqueada</span><?php endif; ?><div class="fw-bold mt-1"><?= h($ins['nombre']) ?></div><div class="small text-muted">Versión <?= h($ins['version']) ?> · Umbral <?= h(number_format((float)$ins['umbral_porcentaje'],1,',','.')) ?>%</div></td>
            <td data-label="Establecimientos"><span class="pill"><i class="bi bi-buildings"></i><?= h(nombresEstablecimientosPauta($establecimientos, $establecimientosInstrumentosMap[(int)$ins['id']] ?? [], nullableInt($ins['establecimiento_id'] ?? 0))) ?></span></td>
            <td data-label="Modalidad"><?= badgeModalidad($ins['modalidad_pauta']) ?><div class="mt-1"><?= badgeEstado($verPapelera?'eliminado':$ins['estado']) ?></div></td>
            <td data-label="Fechas"><div class="small"><strong>Inicio:</strong> <?= h(fechaChile($ins['fecha_inicio_publicacion'])) ?></div><div class="small"><strong>Vence:</strong> <?= h(fechaChile($ins['fecha_vencimiento_global'])) ?></div><div class="small text-muted">Aviso <?= (int)$ins['dias_aviso_vencimiento'] ?> día(s)</div></td>
            <td data-label="Contenido" class="text-center"><span class="pill"><i class="bi bi-question-square"></i><?= (int)$ins['total_items'] ?> preg.</span><span class="pill ms-1"><i class="bi bi-play-btn"></i><?= (int)$ins['total_materiales'] ?> mat.</span></td>
            <td data-label="Asignaciones" class="text-center"><span class="pill" title="Asignaciones no anuladas"><i class="bi bi-people"></i><?= (int)$ins['total_asignaciones'] ?></span><span class="pill ms-1 text-warning" title="Pendientes, en proceso o vencidas"><i class="bi bi-hourglass-split"></i><?= (int)$ins['asignaciones_pendientes'] ?></span><?php if(!empty($ins['asignaciones_anuladas'])): ?><div class="small text-muted mt-1" title="Asignaciones anuladas que quedan solo como historial"><i class="bi bi-archive me-1"></i><?= (int)$ins['asignaciones_anuladas'] ?> anulada(s) ocultas</div><?php endif; ?></td>
            <td data-label="Acciones" class="text-end"><div class="actions-cell">
                <?php if(!$verPapelera): ?>
                <a href="AcreditacionPautas.php?edit_id=<?= (int)$ins['id'] ?>" class="btn btn-sm btn-outline-primary btn-round btn-icon-only" title="<?= !empty($ins['bloqueada_por_version'])?'Ver':'Editar' ?>" aria-label="<?= !empty($ins['bloqueada_por_version'])?'Ver':'Editar' ?>"><i class="bi bi-<?= !empty($ins['bloqueada_por_version'])?'eye':'pencil-square' ?>"></i></a>
                <a href="AcreditacionPautas.php?config_id=<?= (int)$ins['id'] ?>" class="btn btn-sm btn-outline-warning btn-round btn-icon-only" title="Contenido y preguntas" aria-label="Contenido y preguntas"><i class="bi bi-journal-text"></i></a>
                <a href="AcreditacionPautas.php?asig_id=<?= (int)$ins['id'] ?>" class="btn btn-sm btn-success btn-round btn-icon-only" title="Asignación" aria-label="Asignación"><i class="bi bi-people-fill"></i></a>
                <?php $versionDuplicada=siguienteVersionMayor((string)($ins['version'] ?? '1.0')); ?>
                <form method="POST" class="d-inline form-duplicar" data-version="<?= h($versionDuplicada) ?>" data-codigo="<?= h($ins['codigo']) ?>"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="duplicar_pauta"><input type="hidden" name="instrumento_id" value="<?= (int)$ins['id'] ?>"><input type="hidden" name="duplicar_como_version" value="0"><button class="btn btn-sm btn-outline-secondary btn-round btn-icon-only" title="Duplicar pauta" aria-label="Duplicar pauta"><i class="bi bi-copy"></i></button></form>
                <?php if($puedeEliminar): ?><form method="POST" class="d-inline form-eliminar"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="eliminar_pauta"><input type="hidden" name="instrumento_id" value="<?= (int)$ins['id'] ?>"><button class="btn btn-sm btn-outline-danger btn-round btn-icon-only" title="Eliminar" aria-label="Eliminar"><i class="bi bi-trash3"></i></button></form><?php endif; ?>
                <?php else: ?>
                <form method="POST" class="d-inline"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="restaurar_pauta"><input type="hidden" name="instrumento_id" value="<?= (int)$ins['id'] ?>"><button class="btn btn-sm btn-success btn-round btn-icon-only" title="Restaurar" aria-label="Restaurar"><i class="bi bi-arrow-counterclockwise"></i></button></form>
                <?php endif; ?>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div></div></div>
</div>

 
<div class="modal fade" id="modalPauta" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content border-0 rounded-4 shadow-lg"><form method="POST" id="formPauta">
<input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="guardar_pauta"><input type="hidden" name="instrumento_id" value="<?= $editPauta?(int)$editPauta['id']:0 ?>"><input type="hidden" name="pauta_id" value="<?= (int)$pautaIdDefault ?>">
<div class="modal-header bg-dark text-white rounded-top-4"><div><h5 class="modal-title fw-bold"><i class="bi bi-ui-checks-grid me-2 text-warning"></i><?= $editPauta?'Editar pauta / formulario':'Nueva pauta / formulario' ?></h5><div class="small text-white-50">Diseño empresarial para Calidad: pautas digitales, formularios institucionales, elementos medibles y puntos de verificación.</div></div><button class="btn-close btn-close-white" type="button" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3 p-lg-4">
<div class="d-grid gap-3">
    <?php if($pautaBloqueada): ?><div class="locked-panel"><i class="bi bi-lock-fill me-1"></i>Esta versión está bloqueada porque existe una versión posterior vigente. Solo queda para consulta histórica.</div><?php endif; ?>
    <div class="form-section"><div class="form-section-head"><span class="form-section-icon"><i class="bi bi-diagram-3"></i></span><div><h6 class="fw-bold mb-1">Vinculación y datos generales</h6><div class="small text-muted">Relaciona la pauta con establecimiento, característica, elemento y punto de verificación.</div></div></div><div class="form-section-body"><div class="row g-3">
        <?php
            $establecimientosPautaActuales = $editEstablecimientosSeleccionados ?? [];
            if(empty($establecimientosPautaActuales) && !empty($editPauta['establecimiento_id'])){ $establecimientosPautaActuales=[(int)$editPauta['establecimiento_id']]; }
            if(empty($establecimientosPautaActuales) && count($establecimientosParaPauta) === 1){ $establecimientosPautaActuales=[(int)$establecimientosParaPauta[0]['id']]; }
            $establecimientosPautaActualesSet = array_fill_keys(array_map('intval',$establecimientosPautaActuales), true);
        ?>
        <div class="col-lg-4"><label class="form-label">Establecimientos *</label><select name="establecimientos_ids[]" id="establecimientos_ids" class="form-select rounded-3" <?= empty($establecimientosParaPauta)?'disabled':'' ?> multiple size="5" required><?php if(empty($establecimientosParaPauta)): ?><option value="">Sin establecimientos asociados al usuario</option><?php else: ?><?php foreach($establecimientosParaPauta as $e): $eidEst=(int)$e['id']; ?><option value="<?= $eidEst ?>" <?= isset($establecimientosPautaActualesSet[$eidEst])?'selected':'' ?>><?= h($e['nombre']) ?></option><?php endforeach; ?><?php endif; ?></select><?php if(empty($establecimientosParaPauta)): ?><div class="small text-danger mt-1">No se encontraron establecimientos visibles para tu usuario.</div><?php else: ?><div class="small text-muted mt-1">Puedes seleccionar varios CESFAM, CECOSF o Postas. Mantén presionado Ctrl para marcar más de uno.</div><?php endif; ?></div>
        <div class="col-lg-4"><label class="form-label">Característica oficial</label><select name="caracteristica_id" id="caracteristica_id" class="form-select rounded-3"><option value="0">Sin vincular</option><?php foreach($caracteristicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $editPauta && (int)$editPauta['caracteristica_id']===(int)$c['id']?'selected':'' ?>><?= h(($c['codigo']?:'S/C').' · '.$c['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="col-lg-4"><label class="form-label">Elemento medible</label><select name="elemento_id" id="elemento_id" class="form-select rounded-3"><option value="0">Seleccione</option><?php foreach($elementos as $e): ?><option data-caracteristica="<?= (int)$e['caracteristica_id'] ?>" data-full="<?= h(($e['codigo']?:'Elemento').' · '.$e['descripcion']) ?>" value="<?= (int)$e['id'] ?>" <?= $editPauta && (int)$editPauta['elemento_id']===(int)$e['id']?'selected':'' ?>><?= h(($e['codigo']?:'Elemento').' · '.cortarTexto($e['descripcion'],80)) ?></option><?php endforeach; ?></select><div id="elemento_full_preview" class="full-preview-box mt-2"><span class="full-preview-empty">Selecciona un elemento para ver el nombre completo.</span></div></div>
        <div class="col-lg-4"><label class="form-label">Puntos de verificación asociados</label><select name="puntos_verificacion_ids[]" id="punto_verificacion_id" class="form-select rounded-3" multiple size="5"><?php foreach($puntos as $pv): $pidPv=(int)$pv['id']; ?><option data-caracteristica="<?= (int)$pv['caracteristica_id'] ?>" data-full="<?= h(($pv['codigo']?:'PV').' · '.$pv['nombre']) ?>" value="<?= $pidPv ?>" <?= isset($editPuntosSeleccionadosSet[$pidPv])?'selected':'' ?>><?= h(($pv['codigo']?:'PV').' · '.cortarTexto($pv['nombre'],80)) ?></option><?php endforeach; ?></select><div id="punto_full_preview" class="full-preview-box mt-2"><span class="full-preview-empty">Selecciona uno o más puntos asociados.</span></div><div class="small text-muted mt-1">Se pueden marcar/desmarcar. Al cambiar el elemento se cargan todos los puntos asociados.</div></div>
        <div class="col-12"><div id="matriz_elemento_punto_preview" class="relation-box"><div class="full-preview-empty"><i class="bi bi-diagram-3 me-1"></i>Al seleccionar un elemento medible, aquí aparecerán automáticamente los puntos de verificación asociados desde la matriz oficial.</div></div></div>
        <div class="col-lg-3"><label class="form-label">Tipo</label><select name="tipo_instrumento" id="tipo_instrumento" class="form-select rounded-3"><?php $tipoActual=$editPauta['tipo_instrumento']??'digital'; foreach(['digital'=>'Pauta digital','formulario'=>'Formulario digital','induccion'=>'Inducción','consolidado_excel'=>'Consolidado Excel','mixto'=>'Mixto'] as $tv=>$tl): ?><option value="<?= h($tv) ?>" <?= $tipoActual===$tv?'selected':'' ?>><?= h($tl) ?></option><?php endforeach; ?></select><div class="small text-muted mt-1">Para análisis EA / evento centinela selecciona <strong>Formulario digital</strong>.</div></div>
        <div class="col-lg-9"><label class="form-label">Nombre *</label><input name="nombre" id="nombre" class="form-control rounded-3" value="<?= h($editPauta['nombre']??'') ?>" required placeholder="Ej: Pauta de Programa de Inducción"></div>
        <div class="col-md-2"><label class="form-label">Versión</label><input name="version" id="version" class="form-control rounded-3" value="<?= h($editPauta['version']??'1.0') ?>"></div>
        <div class="col-md-2"><label class="form-label">Umbral %</label><input name="umbral_porcentaje" type="number" step="0.01" min="0" max="100" class="form-control rounded-3" value="<?= h($editPauta['umbral_porcentaje']??'75') ?>"></div>
        <div class="col-md-4"><label class="form-label">Estado</label><select name="estado" class="form-select rounded-3"><?php foreach(['borrador'=>'Borrador','vigente'=>'Vigente','inactivo'=>'Inactivo'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= ($editPauta['estado']??'borrador')===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Código automático</label><input name="codigo" id="codigo" class="form-control rounded-3 fw-bold bg-light" value="<?= h($editPauta['codigo']??'') ?>" readonly placeholder="Se genera automático"></div>
        <div class="col-12"><label class="form-label">Descripción / objetivo</label><textarea name="descripcion" class="form-control rounded-3" rows="3"><?= h($editPauta['descripcion']??'') ?></textarea></div>
    </div></div></div>

</div>
</div>
<div class="modal-footer sticky-actions"><a class="btn btn-outline-secondary btn-round" href="AcreditacionPautas.php">Cancelar</a><button class="btn btn-primary btn-round" <?= $pautaBloqueada?'disabled':'' ?>><i class="bi bi-save2 me-1"></i>Guardar pauta / formulario</button></div>
</form></div></div></div>



 
<?php if($configPauta): ?>
<?php
    $modalidadesContenido = [
        'observacion_responsable'=>['Observación en terreno','Evalúa cumplimiento en terreno con responsable definido.','clipboard-check'],
        'responsable_aplica'=>['Responsable aplica','El responsable registra la pauta en su unidad o sector.','person-check'],
        'autoaplicada'=>['Autoaplicada','El funcionario completa su propia pauta asignada.','person-lines-fill'],
        'formulario'=>['Formulario digital','Formulario institucional por secciones, tipo Google Forms, para análisis o registros.','window-sidebar'],
        'lms_induccion'=>['Inducción institucional','Material de apoyo y preguntas para acreditar comprensión.','mortarboard'],
        'curso'=>['Evaluación digital','Preguntas con aprobación mínima y reintentos controlados.','clipboard2-check'],
    ];
?>
<div class="modal fade" id="modalConfiguracionPauta" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-xl modal-dialog-scrollable modal-config-amplio">
<div class="modal-content border-0 rounded-4 shadow-lg">
<form method="POST" id="formConfiguracionPauta" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
<input type="hidden" name="accion" value="guardar_configuracion_lms">
<input type="hidden" name="instrumento_id" value="<?= (int)$configPauta['id'] ?>">
<input type="hidden" name="preguntas_json" id="preguntas_json">
<input type="hidden" name="materiales_json" id="materiales_json">
<input type="hidden" name="slides_intro_json" id="slides_intro_json">
<div class="modal-header bg-primary text-white rounded-top-4">
    <div>
        <h5 class="modal-title fw-bold"><i class="bi bi-journal-check me-2 text-warning"></i>Contenido y preguntas</h5>
        <div class="small text-white-50"><?= h($configPauta['codigo']) ?> · <?= h($configPauta['nombre']) ?></div>
    </div>
    <a href="AcreditacionPautas.php" class="btn-close btn-close-white" aria-label="Cerrar"></a>
</div>
<div class="modal-body p-3 p-lg-4">
<div class="d-grid gap-3">
    <?php if($configPautaBloqueada): ?><div class="locked-panel"><i class="bi bi-lock-fill me-1"></i>Esta versión está bloqueada porque existe una versión posterior vigente. Solo queda para consulta histórica.</div><?php endif; ?>

    <div class="builder-note"><i class="bi bi-info-circle me-1"></i>En esta sección puedes definir la forma de aplicación, material de apoyo y preguntas. Las preguntas y sus alternativas ahora se pueden editar, actualizar, eliminar y reordenar sin perder lo ya creado.</div>

    <div class="form-section">
        <div class="form-section-head">
            <span class="form-section-icon"><i class="bi bi-sliders2"></i></span>
            <div><h6 class="fw-bold mb-1">Parámetros de aplicación</h6><div class="small text-muted">Define modalidad, fechas, avisos, aprobación y reglas de firma.</div></div>
        </div>
        <div class="form-section-body">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Modalidad de formato</label>
                    <div class="mode-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.75rem">
                        <?php foreach($modalidadesContenido as $k=>$m): ?>
                        <label class="mode-card <?= ($configPauta['modalidad_pauta']??'observacion_responsable')===$k?'active':'' ?>">
                            <input type="radio" name="modalidad_pauta" value="<?= h($k) ?>" <?= ($configPauta['modalidad_pauta']??'observacion_responsable')===$k?'checked':'' ?>>
                            <i class="bi bi-<?= h($m[2]) ?>"></i>
                            <strong><?= h($m[0]) ?></strong>
                            <small><?= h($m[1]) ?></small>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12 js-only-observacion d-none">
                    <div class="builder-note"><i class="bi bi-clipboard-check me-1"></i><strong>Modo Observación en terreno:</strong> se usa para muestras y evaluación directa. La fecha de creación queda automática del día, el sujeto evaluado queda fijo como funcionario y se ocultan material de apoyo, introducción visual, aprobación mínima, reintentos, tiempo estimado, plazo de cumplimiento y solicitud de RUT paciente.</div>
                </div>
                <div class="col-12 js-only-autoaplicada d-none">
                    <div class="builder-note"><i class="bi bi-person-check me-1"></i><strong>Modo Autoaplicada:</strong> el funcionario completa su propia pauta. La fecha de creación queda automática del día, el sujeto evaluado queda fijo como funcionario y se ocultan tiempo estimado, aprobación mínima y solicitud de RUT paciente.</div>
                </div>
                <div class="col-12 js-only-induccion d-none">
                    <div class="builder-note"><i class="bi bi-mortarboard me-1"></i><strong>Modo Inducción institucional:</strong> la fecha de creación queda automática del día, el sujeto evaluado queda fijo como funcionario y el material de apoyo es obligatorio. Primero se mostrará el material y luego las preguntas/evaluación.</div>
                </div>
                <div class="col-md-3" data-config-field="fecha_creacion"><label class="form-label">Fecha creación</label><input name="fecha_creacion_pauta" id="fecha_creacion_pauta_config" type="date" class="form-control rounded-3" value="<?= h($configPauta['fecha_creacion_pauta']??date('Y-m-d')) ?>"><div class="small text-muted mt-1 js-fecha-auto-msg d-none"><i class="bi bi-lock me-1"></i>Automática del día y no modificable.</div></div>
                <div class="col-md-3"><label class="form-label">Próxima revisión</label><input name="fecha_proxima_revision" type="date" class="form-control rounded-3" value="<?= h($configPauta['fecha_proxima_revision']??'') ?>"></div>
                <div class="col-md-3"><label class="form-label">Inicio publicación</label><input name="fecha_inicio_publicacion" type="date" class="form-control rounded-3" value="<?= h($configPauta['fecha_inicio_publicacion']??date('Y-m-d')) ?>"></div>
                <div class="col-md-3"><label class="form-label">Vencimiento general</label><input name="fecha_vencimiento_global" type="date" class="form-control rounded-3" value="<?= h($configPauta['fecha_vencimiento_global']??'') ?>"></div>
                <div class="col-md-3 js-hide-observacion js-hide-autoaplicada"><label class="form-label">Tiempo estimado</label><div class="input-group"><input name="tiempo_estimado_minutos" type="number" min="1" class="form-control" value="<?= h($configPauta['tiempo_estimado_minutos']??'15') ?>"><span class="input-group-text">min</span></div></div>
                <div class="col-md-3 js-hide-observacion js-hide-induccion"><label class="form-label">Plazo cumplimiento</label><div class="input-group"><input name="plazo_cumplimiento_dias" type="number" min="1" class="form-control" value="<?= h($configPauta['plazo_cumplimiento_dias']??'5') ?>"><span class="input-group-text">días</span></div></div>
                <div class="col-md-3"><label class="form-label">Aviso vencimiento</label><div class="input-group"><input name="dias_aviso_vencimiento" type="number" min="0" class="form-control" value="<?= h($configPauta['dias_aviso_vencimiento']??'3') ?>"><span class="input-group-text">días antes</span></div></div>
                <div class="col-md-3 js-hide-observacion js-hide-autoaplicada"><label class="form-label">Aprobación mínima</label><div class="input-group"><input name="puntaje_aprobacion" type="number" min="0" max="100" step="0.01" class="form-control" value="<?= h($configPauta['puntaje_aprobacion']??'70') ?>"><span class="input-group-text">%</span></div></div>
                <div class="col-md-3 js-hide-observacion js-hide-autoaplicada js-hide-induccion" data-config-field="sujeto"><label class="form-label">Sujeto evaluado</label><select name="tipo_sujeto_evaluado" id="tipo_sujeto_evaluado_config" class="form-select rounded-3"><?php foreach(['funcionario'=>'Funcionario','paciente'=>'Paciente / ficha','unidad'=>'Unidad / sector','documento'=>'Documento'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= ($configPauta['tipo_sujeto_evaluado']??'funcionario')===$k?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div><div class="col-md-3 js-only-observacion d-none"><label class="form-label">Sujeto evaluado</label><div class="form-control rounded-3 bg-light fw-bold">Funcionario</div><div class="small text-muted mt-1">Fijo para observación en terreno.</div></div><div class="col-md-3 js-only-autoaplicada d-none"><label class="form-label">Sujeto evaluado</label><div class="form-control rounded-3 bg-light fw-bold">Funcionario</div><div class="small text-muted mt-1">Fijo para autoaplicada.</div></div><div class="col-md-3 js-only-induccion d-none"><label class="form-label">Sujeto evaluado</label><div class="form-control rounded-3 bg-light fw-bold">Funcionario</div><div class="small text-muted mt-1">Fijo para inducción institucional.</div></div>
                <div class="col-md-3"><label class="form-label">Firma</label><select name="requiere_firma_modo" class="form-select rounded-3"><option value="auto">Automática</option><option value="si" <?= isset($configPauta['requiere_firma'])&&(int)$configPauta['requiere_firma']===1?'selected':'' ?>>Siempre exigir</option><option value="no" <?= isset($configPauta['requiere_firma'])&&$configPauta['requiere_firma']!==null&&(int)$configPauta['requiere_firma']===0?'selected':'' ?>>No exigir</option></select></div>
                <div class="col-md-3 js-hide-observacion js-hide-autoaplicada js-hide-induccion"><div class="form-check form-switch mt-4"><input class="form-check-input" id="requiere_rut_paciente_config" type="checkbox" name="requiere_rut_paciente" <?= !empty($configPauta['requiere_rut_paciente'])?'checked':'' ?>><label class="form-check-label fw-bold">Solicitar RUT paciente</label></div></div>
                <div class="col-md-3"><div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" name="notificar_asignacion" <?= ($configPauta['notificar_asignacion']??1)?'checked':'' ?>><label class="form-check-label fw-bold">Correo al asignar</label></div></div>
                <div class="col-md-3"><div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" name="notificar_vencimiento" <?= ($configPauta['notificar_vencimiento']??1)?'checked':'' ?>><label class="form-check-label fw-bold">Correo vencimiento</label></div></div>
                <div class="col-md-3 js-hide-observacion js-hide-induccion"><div class="form-check form-switch mt-4"><input class="form-check-input" id="requiere_material_lms_config" type="checkbox" name="requiere_material_lms" <?= ($configPauta['requiere_material_lms']??0)?'checked':'' ?>><label class="form-check-label fw-bold">Requiere material de apoyo</label></div></div><div class="col-md-3 js-only-induccion d-none"><label class="form-label">Material de apoyo</label><div class="form-control rounded-3 bg-warning-subtle fw-bold border-warning-subtle">Obligatorio</div><div class="small text-muted mt-1">Primero material, luego evaluación.</div></div>
                <div class="col-md-3 js-hide-observacion"><div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" name="permite_reintento" <?= ($configPauta['permite_reintento']??1)?'checked':'' ?>><label class="form-check-label fw-bold">Permite reintento</label></div></div>
                <div class="col-md-3 js-hide-observacion"><label class="form-label">Intentos máximos</label><input name="intentos_maximos" type="number" min="1" class="form-control rounded-3" value="<?= h($configPauta['intentos_maximos']??'3') ?>"></div>
            </div>
        </div>
    </div>

    <div class="builder-shell js-hide-observacion" id="bloqueMaterialApoyo">
        <div class="builder-toolbar">
            <div class="builder-title"><span class="icon"><i class="bi bi-collection-play"></i></span><div><h6 class="fw-bold mb-0">Material de apoyo</h6><div class="small text-muted">Sube videos y documentos directamente desde el computador para respaldar la pauta.<span class="d-block small text-warning fw-bold js-only-induccion d-none mt-1"><i class="bi bi-exclamation-circle me-1"></i>En Inducción institucional este material se mostrará primero y es obligatorio.</span></div></div></div>
            <span class="soft-badge blue"><i class="bi bi-pencil-square"></i>Editable</span>
        </div>
        <div class="row g-3">
            <div class="col-lg-5">
                <div class="builder-card">
                    <div id="matEditState" class="edit-state mb-3"><i class="bi bi-pencil-square me-1"></i>Editando material seleccionado</div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4"><label class="form-label">Tipo</label><select id="mat_tipo" class="form-select rounded-3"><option value="video">Video</option><option value="lectura">Lectura</option><option value="imagen">Imagen</option><option value="pdf">PDF</option><option value="link">Link externo</option><option value="archivo">Archivo</option></select></div>
                        <div class="col-md-8"><label class="form-label">Título</label><input id="mat_titulo" class="form-control rounded-3" placeholder="Ej: Higiene de manos - video institucional"></div>
                        <div class="col-12" id="mat_file_wrap"><label class="form-label">Archivo desde computador</label><input id="mat_archivo" type="file" class="form-control rounded-3" multiple accept="video/*,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.webp,.txt"><div class="small text-muted mt-1"><strong>Ahora puedes seleccionar varias imágenes o archivos a la vez.</strong> Para videos usa preferentemente MP4. También acepta MOV, WEBM, AVI, MKV y documentos de apoyo.</div><div id="mat_file_counter" class="mt-2 d-none"></div><div id="mat_current_file" class="mt-2 d-none"></div></div>
                        <div class="col-12 d-none" id="mat_url_wrap"><label class="form-label">Enlace externo</label><input id="mat_url" class="form-control rounded-3" placeholder="https://..."><div class="small text-muted mt-1">Usa este campo solo si el material es un enlace externo.</div></div>
                        <div class="col-12"><label class="form-label">Descripción</label><textarea id="mat_desc" class="form-control rounded-3" rows="2" placeholder="Resumen breve del contenido"></textarea></div>
                        <div class="col-12 d-flex gap-2"><button type="button" id="btnMat" class="btn btn-soft-primary btn-round flex-fill"><i class="bi bi-plus-circle me-1"></i>Agregar material</button><button type="button" id="btnMatReset" class="btn btn-outline-secondary btn-round"><i class="bi bi-x-circle me-1"></i>Limpiar</button></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-7"><div id="materialPreview" class="support-preview"></div></div>
        </div>
    </div>

    <div class="builder-shell js-hide-observacion" id="bloqueIntroVisualFormulario">
        <div class="builder-toolbar">
            <div class="builder-title"><span class="icon"><i class="bi bi-images"></i></span><div><h6 class="fw-bold mb-0">Introducción visual del formulario</h6><div class="small text-muted">Convierte el texto inicial en diapositivas modernas que cambian automáticamente antes del formulario.</div></div></div>
            <div class="d-flex gap-2 flex-wrap"><span class="soft-badge blue"><i class="bi bi-play-circle"></i>Slider automático</span><span class="soft-badge ok"><i class="bi bi-pencil-square"></i>Editable</span></div>
        </div>
        <div class="row g-3">
            <div class="col-lg-5">
                <div class="builder-card">
                    <div id="slideEditState" class="edit-state mb-3"><i class="bi bi-pencil-square me-1"></i>Editando diapositiva seleccionada</div>
                    <div class="builder-note mb-3"><i class="bi bi-lightbulb me-1"></i>Úsalo para mostrar al inicio qué se notifica, definiciones y alertas importantes.</div>
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label">Título</label><input id="slide_titulo" class="form-control rounded-3" placeholder="Ej: ¿Qué puedes notificar?"></div>
                        <div class="col-md-4"><label class="form-label">Ícono</label><select id="slide_icono" class="form-select rounded-3"><option value="clipboard2-pulse">Notificación</option><option value="shield-exclamation">Seguridad</option><option value="exclamation-diamond">Evento adverso</option><option value="bullseye">Evento centinela</option><option value="capsule-pill">RAM</option><option value="shield-plus">ESAVI</option><option value="cpu">Tecnovigilancia</option><option value="diagram-3">Proceso</option><option value="journal-medical">Definición</option></select></div>
                        <div class="col-12"><label class="form-label">Subtítulo</label><input id="slide_subtitulo" class="form-control rounded-3" placeholder="Ej: Eventos adversos, RAM, ESAVI y tecnovigilancia"></div>
                        <div class="col-12"><label class="form-label">Descripción</label><textarea id="slide_desc" class="form-control rounded-3" rows="4" placeholder="Escribe el texto que se mostrará dentro de la diapositiva."></textarea></div>
                        <div class="col-md-6"><label class="form-label">Tema visual</label><select id="slide_tema" class="form-select rounded-3"><option value="primary">Azul APS corporativo</option><option value="success">Verde clínico APS</option><option value="warning">Dorado / alerta APS</option><option value="danger">Rojo crítico institucional</option><option value="info">Celeste salud APS</option><option value="purple">Morado análisis corporativo</option><option value="dark">Azul noche ejecutivo</option></select></div>
                        <div class="col-md-6"><label class="form-label">Orden</label><input id="slide_orden" type="number" min="0" class="form-control rounded-3" placeholder="Automático"></div>
                    </div>
                    <div class="d-flex gap-2 mt-3"><button type="button" id="btnSlide" class="btn btn-soft-primary btn-round flex-fill"><i class="bi bi-plus-circle me-1"></i>Agregar diapositiva</button><button type="button" id="btnSlidePlantilla" class="btn btn-soft-warning btn-round"><i class="bi bi-magic me-1"></i>Plantilla sugerida</button><button type="button" id="btnSlideReset" class="btn btn-outline-secondary btn-round"><i class="bi bi-x-circle me-1"></i>Limpiar</button></div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="preview-heading"><div><h6><i class="bi bi-easel2 me-1 text-primary"></i>Diapositivas creadas</h6><small>Se mostrarán antes del formulario y cambiarán automáticamente.</small></div><span class="soft-badge blue"><i class="bi bi-sliders"></i>Portada dinámica</span></div>
                <div id="slidesPreview" class="builder-list mb-3"></div>
                <div class="preview-heading"><div><h6><i class="bi bi-play-btn me-1 text-primary"></i>Vista previa de portada</h6><small>Simulación de cómo verá el usuario la introducción del formulario.</small></div></div>
                <div id="slidesCarouselPreview" class="google-form-preview"></div>
            </div>
        </div>
    </div>

    <div class="builder-shell">
        <div class="builder-toolbar">
            <div class="builder-title"><span class="icon"><i class="bi bi-ui-checks"></i></span><div><h6 class="fw-bold mb-0">Diseñador profesional de formularios</h6><div class="small text-muted">Crea campos por secciones, igual de simple que Google Forms, pero dentro del sistema CORMUPA.</div></div></div>
            <div class="d-flex gap-2 flex-wrap"><span class="soft-badge ok"><i class="bi bi-check2-circle"></i>Editable</span><span class="soft-badge blue"><i class="bi bi-eye"></i>Vista previa</span></div>
        </div>
<div class="form-builder-grid">
            <div>
                <div class="builder-card">
                    <div id="pregEditState" class="edit-state mb-3"><i class="bi bi-pencil-square me-1"></i>Editando pregunta seleccionada</div>
                    <label class="form-label">Pregunta o criterio *</label>
                    <textarea id="q_texto" class="form-control rounded-3" rows="3" placeholder="Ej: Realiza higiene de manos antes del procedimiento"></textarea>
                    <label class="form-label mt-2">Ayuda o aclaración</label>
                    <textarea id="q_ayuda" class="form-control rounded-3" rows="2" placeholder="Texto visible para orientar al evaluador"></textarea>
                    <div class="row g-2 mt-1">
                        <div class="col-md-6"><label class="form-label">Sección del formulario</label><input id="q_seccion" class="form-control rounded-3" list="seccionesFormularioSugeridas" placeholder="Ej: 1. Datos Generales del Evento"><datalist id="seccionesFormularioSugeridas"><option value="1. Datos Generales del Evento"><option value="2. Clasificación inicial y notificación"><option value="3. Causas del Evento - Los 5 Porqués"><option value="4. Factores Contribuyentes"><option value="5. Acciones Correctivas y Preventivas"><option value="6. Seguimiento y Evaluación"></datalist></div>
                        <div class="col-md-6"><label class="form-label">Tipo de campo</label><select id="q_campo" class="form-select rounded-3"><option value="criterio">Criterio / pregunta</option><option value="texto_corto">Texto corto</option><option value="texto_largo">Texto largo</option><option value="fecha">Fecha</option><option value="fecha_hora">Fecha y hora</option><option value="numero">Número</option><option value="selector">Selector</option><option value="rut">RUT</option><option value="firma">Firma</option></select></div>
                        <div class="col-md-6"><label class="form-label">Tipo respuesta</label><select id="q_tipo" class="form-select rounded-3"><option value="cumple_no_cumple">Cumple / No cumple</option><option value="si_no">Sí / No</option><option value="valor_numerico">Valor numérico</option></select></div>
                        <div class="col-md-6"><label class="form-label">Formato</label><select id="q_lms" class="form-select rounded-3"><option value="ninguna">Solo pauta</option><option value="opcion_unica">Opción única</option><option value="opcion_multiple">Opción múltiple</option><option value="verdadero_falso">Verdadero / Falso</option><option value="texto_libre">Texto libre</option></select></div>
                        <div class="col-md-6"><label class="form-label">Puntaje</label><input id="q_puntaje" type="number" step="0.1" min="0" class="form-control rounded-3" value="1"></div>
                        <div class="col-md-6"><label class="form-label">Orden</label><input id="q_orden" type="number" min="0" class="form-control rounded-3" placeholder="Automático"></div>
                        <div class="col-12"><label class="form-label">Retroalimentación</label><input id="q_retro" class="form-control rounded-3" placeholder="Mensaje opcional al revisar la respuesta"></div>
                        <div class="col-6"><div class="form-check form-switch"><input id="q_oblig" type="checkbox" class="form-check-input" checked><label class="form-check-label">Obligatoria</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input id="q_fecha" type="checkbox" class="form-check-input"><label class="form-check-label">Solicita fecha</label></div></div>
                    </div>
                    <div class="option-builder mt-3">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2"><div><label class="form-label mb-0">Opciones de respuesta</label><div class="small text-muted">Útil para alternativa única, múltiple o verdadero/falso.</div></div><button type="button" id="btnVF" class="btn btn-sm btn-outline-primary btn-round"><i class="bi bi-lightning-charge me-1"></i>Verdadero/Falso</button></div>
                        <div class="option-row-pro">
                            <div class="option-col-text"><input id="op_texto" class="form-control rounded-3" placeholder="Escribe una alternativa"></div>
                            <div class="option-col-check"><div class="form-check form-switch mb-0"><input id="op_correcta" type="checkbox" class="form-check-input"><label class="form-check-label fw-bold small">Correcta</label></div></div>
                            <div class="option-col-btn"><button type="button" id="btnOpcion" class="btn btn-outline-success btn-round"><i class="bi bi-plus-lg"></i><span class="d-none d-xl-inline ms-1">Agregar</span></button></div>
                        </div>
                        <div id="opcionesPreview" class="mt-2"></div>
                    </div>
                    <div class="quick-field-grid">
                        <button type="button" class="quick-field-btn" data-quick-field="texto_corto"><i class="bi bi-input-cursor-text"></i>Texto corto</button>
                        <button type="button" class="quick-field-btn" data-quick-field="texto_largo"><i class="bi bi-card-text"></i>Texto largo</button>
                        <button type="button" class="quick-field-btn" data-quick-field="fecha_hora"><i class="bi bi-calendar2-week"></i>Fecha y hora</button>
                        <button type="button" class="quick-field-btn" data-quick-field="selector"><i class="bi bi-list-ul"></i>Selector</button>
                    </div>
                    <div class="d-flex gap-2 mt-3"><button type="button" id="btnPregunta" class="btn btn-primary btn-round flex-fill"><i class="bi bi-plus-circle me-1"></i>Agregar campo</button><button type="button" id="btnPreguntaReset" class="btn btn-outline-secondary btn-round"><i class="bi bi-x-circle me-1"></i>Limpiar</button></div>
                </div>
            </div>
            <div>
                <div class="preview-heading"><div><h6><i class="bi bi-list-check me-1 text-primary"></i>Campos creados</h6><small>Lista editable, ordenable y agrupada por secciones.</small></div></div>
                <div id="preguntaPreview" class="builder-list"></div>
                <div class="preview-heading mt-3" id="formularioPreviewAnchor"><div><h6><i class="bi bi-window-sidebar me-1 text-primary"></i>Vista previa tipo formulario</h6><small>Así lo verá el funcionario o responsable al completarlo.</small></div></div>
                <div id="formularioGooglePreview" class="google-form-preview"></div>
            </div>
        </div>
    </div>
</div>
</div>
<div class="modal-footer sticky-actions">
    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round">Cancelar</a>
    <button class="btn btn-primary btn-round" <?= $configPautaBloqueada?'disabled':'' ?>><i class="bi bi-save2 me-1"></i>Guardar contenido y preguntas</button>
</div>
</form>
</div>
</div>
</div>
<?php endif; ?>

 
<?php if($asigPauta): ?>
<?php
    $nombreResponsableSesion = trim((string)($usuarioSesionInfo['nombre'] ?? ('Usuario '.$usuarioId)));
    $nombreLoteAutomatico = 'Asignación '.trim((string)($asigPauta['codigo'] ?? ('PAUTA-'.$asigPauta['id'])));
    $establecimientosPautaAsignacion = obtenerEstablecimientosSeleccionadosPauta($dbAcreditacion,(int)$asigPauta['id']);
    $establecimientosParaAsignacion = filtrarEstablecimientosPorPauta($establecimientosSesion, $establecimientosPautaAsignacion);
    if(empty($establecimientosParaAsignacion) && $esAdmin){ $establecimientosParaAsignacion = filtrarEstablecimientosPorPauta($establecimientos, $establecimientosPautaAsignacion); }
    if(empty($establecimientosParaAsignacion) && empty($establecimientosPautaAsignacion)){ $establecimientosParaAsignacion = $establecimientosSesion; }
    $idsEstSesion = array_map(fn($e)=>(int)$e['id'], $establecimientosParaAsignacion);
    $establecimientoAsignacionActual = (int)($asigAsignacion['establecimiento_id'] ?? 0);
    $establecimientoSeleccionado = 0;
    if(!empty($idsEstSesion)){
        $establecimientoSeleccionado = in_array($establecimientoAsignacionActual, $idsEstSesion, true) ? $establecimientoAsignacionActual : (int)$idsEstSesion[0];
    }
?>
<div class="modal fade" id="modalAsignaciones" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-xl modal-dialog-scrollable">
<div class="modal-content border-0 rounded-4 shadow-lg">
<div class="modal-header bg-success text-white rounded-top-4">
    <div>
        <h5 class="modal-title fw-bold"><i class="bi bi-people-fill me-2"></i>Asignación</h5>
        <div class="small text-white-50"><?= h($asigPauta['codigo']) ?> · <?= h($asigPauta['nombre']) ?></div>
    </div>
    <a href="AcreditacionPautas.php" class="btn-close btn-close-white" aria-label="Cerrar"></a>
</div>
<div class="modal-body p-3 p-lg-4">
    <div class="d-grid gap-3">
        <div class="form-section">
            <div class="form-section-head">
                <span class="form-section-icon"><i class="bi bi-person-plus"></i></span>
                <div>
                    <h6 class="fw-bold mb-1">Agregar / actualizar asignación masiva</h6>
                    <div class="small text-muted">Selecciona funcionarios para crear o actualizar asignaciones sin duplicar registros.</div>
                </div>
            </div>
            <div class="form-section-body">
                <form method="POST" id="formAsignaciones">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="accion" value="guardar_asignaciones">
                    <input type="hidden" name="instrumento_id" value="<?= (int)$asigPauta['id'] ?>">
                    <input type="hidden" name="asignacion_punto_verificacion_id" value="<?= (int)($asigPauta['punto_verificacion_id'] ?? 0) ?>">
                    <input type="hidden" name="asignado_a_usuario_id" value="<?= (int)$usuarioId ?>">
                    <input type="hidden" name="nombre_lote_asignacion" value="<?= h($nombreLoteAutomatico) ?>">
                    <div class="assign-box">
                        <div class="alert alert-info border-0 rounded-4 py-2 small mb-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Esta sección <strong>crea o actualiza</strong> la asignación vigente. Abajo puedes editar o eliminar una asignación individual.
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Tipo asignación</label>
                                <select name="tipo_asignacion_empresarial" class="form-select rounded-3">
                                    <?php foreach(['responsable_aplica'=>'Responsable','funcionario_responde'=>'Funcionario responde'] as $ta=>$txt): ?>
                                        <option value="<?= h($ta) ?>" <?= (($asigAsignacion['tipo_asignacion'] ?? 'responsable_aplica')===$ta)?'selected':'' ?>><?= h($txt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Responsable principal</label>
                                <input class="form-control rounded-3 bg-light fw-bold" value="<?= h($nombreResponsableSesion) ?>" readonly>
                                <div class="small text-muted mt-1">Usuario con sesión activa.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Nombre lote</label>
                                <input class="form-control rounded-3 bg-light fw-bold" value="<?= h($nombreLoteAutomatico) ?>" readonly>
                                <div class="small text-muted mt-1">Se genera automáticamente con el código de la pauta.</div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Establecimiento asignado / permitido por la pauta</label>
                                <select name="asignacion_establecimiento_id" class="form-select rounded-3" <?= empty($establecimientosParaAsignacion)?'disabled':'' ?>>
                                    <?php if(empty($establecimientosParaAsignacion)): ?>
                                        <option value="0">Sin establecimiento asignado al usuario</option>
                                    <?php else: ?>
                                        <?php foreach($establecimientosParaAsignacion as $e): ?>
                                            <option value="<?= (int)$e['id'] ?>" <?= ((int)$establecimientoSeleccionado===(int)$e['id'])?'selected':'' ?>><?= h($e['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                <?php if(empty($establecimientosParaAsignacion)): ?>
                                    <input type="hidden" name="asignacion_establecimiento_id" value="0">
                                    <div class="small text-danger mt-1">No se encontró establecimiento asociado al usuario.</div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-3"><label class="form-label">Unidad / sector</label><input name="asignacion_unidad_evaluada" class="form-control rounded-3" value="<?= h($asigAsignacion['unidad_evaluada'] ?? '') ?>" placeholder="Ej: Toma de muestras"></div>
                            <div class="col-md-2"><label class="form-label">Inicio</label><input name="asignacion_fecha_inicio" type="date" class="form-control rounded-3" value="<?= h($asigAsignacion['fecha_inicio'] ?? date('Y-m-d')) ?>"></div>
                            <div class="col-md-2"><label class="form-label">Fecha límite</label><input name="asignacion_fecha_limite" type="date" class="form-control rounded-3" value="<?= h($asigAsignacion['fecha_limite'] ?? ($asigPauta['fecha_vencimiento_global'] ?? '')) ?>"></div>
                            <div class="col-12">
                                <label class="form-label">Funcionarios asignados</label>
                                <select name="usuarios_destinatarios_ids[]" class="form-select rounded-3" multiple size="8">
                                    <?php foreach($usuariosAsignables as $u): $uidOpt=(int)$u['id']; ?>
                                        <option value="<?= $uidOpt ?>" <?= isset($asigAsignacionUsuarios[$uidOpt])?'selected':'' ?>><?= h($u['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="small text-muted mt-1">Los funcionarios se muestran ordenados por nombre y con correo cuando está registrado. Usa Ctrl + clic para seleccionar varios.</div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="reenviar_notificacion_asignacion" id="reenviar_notificacion_asignacion">
                                    <label class="form-check-label fw-bold" for="reenviar_notificacion_asignacion">Reenviar correo a asignados existentes</label>
                                    <div class="small text-muted">Los nuevos asignados reciben correo automáticamente. Este check reenvía también a quienes ya estaban asignados.</div>
                                </div>
                            </div>
                            <div class="col-12"><label class="form-label">Instrucciones correo / aplicación</label><textarea name="asignacion_instrucciones" class="form-control rounded-3" rows="2" placeholder="Ej: Revisar el material y completar la prueba antes de la fecha límite."><?= h($asigAsignacion['instrucciones'] ?? '') ?></textarea></div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-head">
                <span class="form-section-icon"><i class="bi bi-list-check"></i></span>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">Asignaciones no anuladas</h6>
                    <div class="small text-muted">Aquí aparecen las asignaciones reales de la pauta. Las anuladas quedan ocultas como historial y no se cuentan arriba.</div>
                </div>
                <?php if(!empty($asigDetalle)): ?>
                <form method="POST" class="form-eliminar-asignaciones-todas ms-auto">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="accion" value="eliminar_todas_asignaciones">
                    <input type="hidden" name="instrumento_id" value="<?= (int)$asigPauta['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger btn-round"><i class="bi bi-trash3 me-1"></i>Eliminar abiertas</button>
                </form>
                <?php endif; ?>
            </div>
            <div class="form-section-body">
                <?php if(empty($asigDetalle)): ?>
                    <div class="text-center text-muted border rounded-4 p-4 bg-light"><i class="bi bi-inbox fs-2 d-block mb-2"></i>Esta pauta aún no tiene asignaciones vigentes.</div>
                <?php else: ?>
                    <div class="d-grid gap-2">
                    <?php foreach($asigDetalle as $a): $aid=(int)$a['id']; $uidA=(int)($a['asignado_a_usuario_id']??0); ?>
                        <div class="border rounded-4 bg-white p-3">
                            <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 align-items-lg-center">
                                <div>
                                    <div class="fw-bold"><i class="bi bi-person-badge me-1 text-success"></i><?= h($a['funcionario_nombre'] ?? ('Usuario '.$uidA)) ?></div>
                                    <div class="small text-muted"><?= h($a['funcionario_correo'] ?: 'Sin correo registrado') ?></div>
                                    <div class="small text-muted mt-1"><strong>Establecimiento:</strong> <?= h($a['establecimiento_nombre'] ?? '-') ?> · <strong>Unidad:</strong> <?= h($a['unidad_evaluada'] ?: '-') ?></div>
                                </div>
                                <div class="text-lg-end">
                                    <div class="mb-1"><?= badgeEstadoAsignacion((string)($a['estado'] ?? 'pendiente')) ?></div>
                                    <div class="small text-muted"><strong>Tipo:</strong> <?= h(textoTipoAsignacion((string)($a['tipo_asignacion'] ?? 'responsable_aplica'))) ?></div>
                                    <div class="small text-muted"><strong>Inicio:</strong> <?= h(fechaChile($a['fecha_inicio'] ?? null)) ?> · <strong>Límite:</strong> <?= h(fechaChile($a['fecha_limite'] ?? null)) ?></div>
                                </div>
                                <div class="d-flex gap-1 justify-content-end">
                                    <button class="btn btn-sm btn-outline-primary btn-round" type="button" data-bs-toggle="collapse" data-bs-target="#editarAsignacion<?= $aid ?>"><i class="bi bi-pencil-square me-1"></i>Editar</button>
                                    <form method="POST" class="form-eliminar-asignacion d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="accion" value="eliminar_asignacion_individual">
                                        <input type="hidden" name="instrumento_id" value="<?= (int)$asigPauta['id'] ?>">
                                        <input type="hidden" name="asignacion_id" value="<?= $aid ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-round"><i class="bi bi-trash3 me-1"></i>Eliminar</button>
                                    </form>
                                </div>
                            </div>
                            <div class="collapse mt-3" id="editarAsignacion<?= $aid ?>">
                                <form method="POST" class="border rounded-4 p-3 bg-light">
                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="accion" value="editar_asignacion_individual">
                                    <input type="hidden" name="instrumento_id" value="<?= (int)$asigPauta['id'] ?>">
                                    <input type="hidden" name="asignacion_id" value="<?= $aid ?>">
                                    <div class="row g-3 align-items-end">
                                        <div class="col-md-3"><label class="form-label">Tipo</label><select name="tipo_asignacion_individual" class="form-select rounded-3"><?php foreach(['responsable_aplica'=>'Responsable','funcionario_responde'=>'Funcionario responde'] as $ta=>$txt): ?><option value="<?= h($ta) ?>" <?= (($a['tipo_asignacion'] ?? 'responsable_aplica')===$ta)?'selected':'' ?>><?= h($txt) ?></option><?php endforeach; ?></select></div>
                                        <div class="col-md-5"><label class="form-label">Funcionario</label><select name="usuario_destinatario_id_individual" class="form-select rounded-3"><?php foreach($usuariosAsignables as $u): $uidOpt=(int)$u['id']; ?><option value="<?= $uidOpt ?>" <?= $uidOpt===$uidA?'selected':'' ?>><?= h($u['nombre']) ?></option><?php endforeach; ?></select></div>
                                        <div class="col-md-4"><label class="form-label">Estado</label><select name="estado_asignacion_individual" class="form-select rounded-3"><?php foreach(['pendiente'=>'Pendiente','en_proceso'=>'En proceso','finalizada'=>'Finalizada','vencida'=>'Vencida'] as $k=>$v): ?><option value="<?= h($k) ?>" <?= (($a['estado'] ?? 'pendiente')===$k)?'selected':'' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
                                        <div class="col-md-4"><label class="form-label">Establecimiento</label><select name="establecimiento_id_individual" class="form-select rounded-3" <?= empty($establecimientosParaAsignacion)?'disabled':'' ?>><?php if(empty($establecimientosParaAsignacion)): ?><option value="0">Sin establecimiento asignado</option><?php else: ?><?php foreach($establecimientosParaAsignacion as $e): ?><option value="<?= (int)$e['id'] ?>" <?= ((int)($a['establecimiento_id']??0)===(int)$e['id'])?'selected':'' ?>><?= h($e['nombre']) ?></option><?php endforeach; ?><?php endif; ?></select><?php if(empty($establecimientosParaAsignacion)): ?><input type="hidden" name="establecimiento_id_individual" value="0"><?php endif; ?></div>
                                        <div class="col-md-4"><label class="form-label">Unidad / sector</label><input name="unidad_evaluada_individual" class="form-control rounded-3" value="<?= h($a['unidad_evaluada'] ?? '') ?>"></div>
                                        <div class="col-md-2"><label class="form-label">Inicio</label><input name="fecha_inicio_individual" type="date" class="form-control rounded-3" value="<?= h($a['fecha_inicio'] ?? date('Y-m-d')) ?>"></div>
                                        <div class="col-md-2"><label class="form-label">Fecha límite</label><input name="fecha_limite_individual" type="date" class="form-control rounded-3" value="<?= h($a['fecha_limite'] ?? '') ?>"></div>
                                        <div class="col-12"><label class="form-label">Instrucciones</label><textarea name="instrucciones_individual" class="form-control rounded-3" rows="2"><?= h($a['instrucciones'] ?? '') ?></textarea></div>
                                        <div class="col-md-8"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="reenviar_individual" id="reenviar_individual_<?= $aid ?>"><label class="form-check-label fw-bold" for="reenviar_individual_<?= $aid ?>">Reenviar correo de asignación al guardar</label></div></div>
                                        <div class="col-md-4 text-end"><button class="btn btn-primary btn-round"><i class="bi bi-save2 me-1"></i>Guardar cambios</button></div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <div class="small text-muted mt-2"><i class="bi bi-shield-check me-1"></i>Eliminar una asignación la deja como <strong>anulada</strong> para mantener auditoría e historial.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<div class="modal-footer sticky-actions">
    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary btn-round">Cancelar</a>
    <button class="btn btn-success btn-round" type="submit" form="formAsignaciones"><i class="bi bi-save2 me-1"></i>Guardar asignación masiva</button>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script>
const editMode = <?= $editPauta?'true':'false' ?>;
const newMode = <?= $abrirNuevaPauta?'true':'false' ?>;
const asigMode = <?= $asigPauta?'true':'false' ?>;
const configMode = <?= $configPauta?'true':'false' ?>;
const pautaBloqueada = <?= $pautaBloqueada?'true':'false' ?>;
const configPautaBloqueada = <?= $configPautaBloqueada?'true':'false' ?>;
const materiales = <?= $configMateriales ?: '[]' ?>;
const slidesIntro = <?= $configSlidesIntro ?: '[]' ?>;
const preguntas = <?= $configPreguntas ?: '[]' ?>;
const fechaHoySistema = '<?= date('Y-m-d') ?>';
const configInstrumentoId = <?= $configPauta ? (int)$configPauta['id'] : 0 ?>;
const configPautaNombre = <?= json_encode($configPauta['nombre'] ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const configPautaDescripcion = <?= json_encode($configPauta['descripcion'] ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const configPautaModalidad = <?= json_encode($configPauta['modalidad_pauta'] ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const csrfToken = <?= json_encode($_SESSION['csrf_token'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const puntosSeleccionadosInicial = <?= json_encode(array_values($editPuntosSeleccionados), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>.map(String);
const relacionesElementoPunto = <?= json_encode($relacionesElementoPunto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const relacionesElementoPuntoDetalle = <?= json_encode($relacionesElementoPuntoDetalle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
function esc(s){return String(s||'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));}
function codigoDesdeNombreVersion(nombre, version){
    const stop = new Set(['DE','DEL','LA','LAS','EL','LOS','Y','E','O','U','A','EN','POR','PARA','CON','SIN','AL']);
    const normal = String(nombre || '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase();
    const words = normal.split(/[^A-Z0-9]+/).filter(Boolean);
    let ini = '';
    words.forEach(w => { if(!stop.has(w) && w.length >= 5) ini += w.substring(0,1); });
    if(!ini){ words.forEach(w => { if(!stop.has(w)) ini += w.substring(0,1); }); }
    if(!ini) ini='PAUTA';
    version = String(version || '1.0').trim().replace(/,/g,'.').replace(/o/ig,'0').replace(/[^0-9A-Za-z.\-_]+/g,'') || '1.0';
    return (ini + '-' + version).replace(/[^A-Z0-9.\-_]+/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');
}
function actualizarCodigoAutomatico(){
    const nombre=document.getElementById('nombre');
    const version=document.getElementById('version');
    const codigo=document.getElementById('codigo');
    if(!nombre || !version || !codigo) return;
    codigo.value = codigoDesdeNombreVersion(nombre.value, version.value);
}
function puntosSeleccionados(){
    const pv=document.getElementById('punto_verificacion_id');
    if(!pv) return [];
    return Array.from(pv.selectedOptions).map(o=>String(o.value)).filter(v=>v && v !== '0');
}
function setPuntosSeleccionados(ids){
    const pv=document.getElementById('punto_verificacion_id');
    if(!pv) return;
    const set=new Set((ids||[]).map(String));
    Array.from(pv.options).forEach(o=>{ if(!o.hidden) o.selected=set.has(String(o.value)); });
}
function actualizarPreviewEstructura(){
    const elem=document.getElementById('elemento_id');
    const pv=document.getElementById('punto_verificacion_id');
    const elemPrev=document.getElementById('elemento_full_preview');
    const pvPrev=document.getElementById('punto_full_preview');
    const relBox=document.getElementById('matriz_elemento_punto_preview');
    if(elemPrev){
        const o=elem?.selectedOptions?.[0];
        elemPrev.innerHTML = o && o.value !== '0' ? '<strong>Elemento seleccionado:</strong><br>'+esc(o.dataset.full || o.textContent) : '<span class="full-preview-empty">Selecciona un elemento para ver el nombre completo.</span>';
    }
    if(pvPrev){
        const seleccionados = Array.from(pv?.selectedOptions || []).filter(o=>o.value !== '0');
        pvPrev.innerHTML = seleccionados.length
            ? '<strong>Puntos seleccionados:</strong><br>' + seleccionados.map(o=>'<div>• '+esc(o.dataset.full || o.textContent)+'</div>').join('')
            : '<span class="full-preview-empty">Selecciona uno o más puntos asociados.</span>';
    }
    if(relBox){
        const elemId = elem?.value || '0';
        const det = relacionesElementoPuntoDetalle[elemId] || relacionesElementoPuntoDetalle[parseInt(elemId,10)] || [];
        const seleccion = new Set(puntosSeleccionados());
        if(!elemId || elemId === '0'){
            relBox.innerHTML = '<div class="full-preview-empty"><i class="bi bi-diagram-3 me-1"></i>Al seleccionar un elemento medible, aquí aparecerán todos los puntos de verificación asociados para marcarlos o desmarcarlos.</div>';
        } else if(!det.length){
            relBox.innerHTML = '<div class="relation-title"><i class="bi bi-exclamation-triangle me-1"></i>Matriz oficial</div><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Este elemento no tiene puntos asociados en acreditacion_elemento_punto.</span>';
        } else {
            relBox.innerHTML = '<div class="relation-title"><i class="bi bi-database-check me-1"></i>Puntos asociados al elemento seleccionado</div>' + det.map(x=>{
                const id=String(x.punto_id || '');
                const checked=seleccion.has(id)?'checked':'';
                return '<label class="relation-check"><input type="checkbox" class="pv-check" value="'+esc(id)+'" '+checked+'> <span><i class="bi bi-geo-alt me-1"></i>'+esc(x.punto_texto || '')+'</span></label>';
            }).join('') + '<div class="small text-muted mt-2">Puedes desmarcar los puntos que no aplican a esta pauta.</div>';
            relBox.querySelectorAll('.pv-check').forEach(ch=>ch.addEventListener('change',()=>{
                const ids=Array.from(relBox.querySelectorAll('.pv-check:checked')).map(x=>x.value);
                setPuntosSeleccionados(ids);
                actualizarPreviewEstructura();
            }));
        }
    }
}
function filtrarEstructuraPorCaracteristica(){
    const car=document.getElementById('caracteristica_id');
    const elem=document.getElementById('elemento_id');
    const pv=document.getElementById('punto_verificacion_id');
    const carId=car?.value || '0';
    if(elem){
        Array.from(elem.options).forEach(o=>{
            if(!o.dataset.caracteristica) return;
            const show=carId==='0'||o.dataset.caracteristica===carId;
            o.hidden=!show;
            if(!show) o.selected=false;
        });
    }
    if(pv){
        const elemId = elem?.value || '0';
        const lista = elemId !== '0' ? (relacionesElementoPunto[elemId] || relacionesElementoPunto[parseInt(elemId,10)] || []).map(String) : [];
        Array.from(pv.options).forEach(o=>{
            const show = lista.length ? lista.includes(String(o.value)) : false;
            o.hidden = !show;
            if(!show) o.selected=false;
        });
    }
    actualizarPreviewEstructura();
}
function seleccionarPuntosPorElemento(){
    const elem=document.getElementById('elemento_id');
    const pv=document.getElementById('punto_verificacion_id');
    if(!elem || !pv) return;
    const elemId = elem.value || '0';
    const lista = elemId !== '0' ? (relacionesElementoPunto[elemId] || relacionesElementoPunto[parseInt(elemId,10)] || []).map(String) : [];
    Array.from(pv.options).forEach(o=>{
        const asociado=lista.includes(String(o.value));
        o.hidden=!asociado;
        o.selected=asociado;
    });
    actualizarPreviewEstructura();
}
function modalidadFormatoActual(){
    return document.querySelector('input[name="modalidad_pauta"]:checked')?.value || 'observacion_responsable';
}
function aplicarModoFormato(){
    const modo = modalidadFormatoActual();
    const esObs = modo === 'observacion_responsable';
    const esAuto = modo === 'autoaplicada';
    const esInduccion = modo === 'lms_induccion';
    const fechaAutomatica = esObs || esAuto || esInduccion;

    document.querySelectorAll('.js-hide-observacion').forEach(el=>{
        el.classList.toggle('d-none', esObs);
    });
    document.querySelectorAll('.js-only-observacion').forEach(el=>{
        el.classList.toggle('d-none', !esObs);
    });
    document.querySelectorAll('.js-hide-autoaplicada').forEach(el=>{
        el.classList.toggle('d-none', esAuto);
    });
    document.querySelectorAll('.js-only-autoaplicada').forEach(el=>{
        el.classList.toggle('d-none', !esAuto);
    });
    document.querySelectorAll('.js-hide-induccion').forEach(el=>{
        el.classList.toggle('d-none', esInduccion);
    });
    document.querySelectorAll('.js-only-induccion').forEach(el=>{
        el.classList.toggle('d-none', !esInduccion);
    });
    document.querySelectorAll('.js-fecha-auto-msg').forEach(el=>{
        el.classList.toggle('d-none', !fechaAutomatica);
    });

    const fecha = document.getElementById('fecha_creacion_pauta_config');
    if(fecha){
        if(fechaAutomatica){
            fecha.value = fechaHoySistema;
            fecha.readOnly = true;
            fecha.classList.add('observacion-locked');
        } else {
            fecha.readOnly = false;
            fecha.classList.remove('observacion-locked');
        }
    }

    const sujeto = document.getElementById('tipo_sujeto_evaluado_config');
    if((esObs || esAuto || esInduccion) && sujeto) sujeto.value = 'funcionario';

    const rut = document.getElementById('requiere_rut_paciente_config');
    if((esObs || esAuto || esInduccion) && rut) rut.checked = false;

    const mat = document.getElementById('requiere_material_lms_config');
    if(esObs && mat) mat.checked = false;
    if(esInduccion && mat) mat.checked = true;

    const ti = document.getElementById('tipo_instrumento');
    if(ti){
        if(modo === 'formulario') ti.value = 'formulario';
        else if(['lms_induccion','curso'].includes(modo)) ti.value = 'induccion';
        else if(esObs || esAuto) ti.value = 'digital';
    }
}
function sync(){
    const mj=document.getElementById('materiales_json');
    const sj=document.getElementById('slides_intro_json');
    const pj=document.getElementById('preguntas_json');
    if(mj) mj.value=JSON.stringify(materiales);
    if(sj) sj.value=JSON.stringify(slidesIntro);
    if(pj) pj.value=JSON.stringify(preguntas);
}
const tipoMaterialLabel={video:'Video',lectura:'Lectura',imagen:'Imagen',pdf:'PDF',link:'Link',archivo:'Archivo'};
const tipoRespuestaLabel={cumple_no_cumple:'Cumple / No cumple',si_no:'Sí / No',valor_numerico:'Valor numérico'};
const formatoPreguntaLabel={ninguna:'Solo pauta',opcion_unica:'Opción única',opcion_multiple:'Opción múltiple',verdadero_falso:'Verdadero / Falso',texto_libre:'Texto libre'};
const campoFormularioLabel={criterio:'Criterio / pregunta',texto_corto:'Texto corto',texto_largo:'Texto largo',fecha:'Fecha',fecha_hora:'Fecha y hora',numero:'Número',selector:'Selector',rut:'RUT',firma:'Firma'};
const slideTemaLabel={primary:'Azul APS corporativo',success:'Verde clínico APS',warning:'Dorado / alerta APS',danger:'Rojo crítico institucional',info:'Celeste salud APS',purple:'Morado análisis corporativo',dark:'Azul noche ejecutivo'};
const slideTemaClass={primary:'theme-primary',success:'theme-success',warning:'theme-warning',danger:'theme-danger',info:'theme-info',purple:'theme-purple',dark:'theme-dark'};
function rutaMaterial(m){return (m && (m.url || m.archivo_path)) ? (m.url || m.archivo_path) : '';}
let materialEditIndex=-1;
let slideEditIndex=-1;
let preguntaEditIndex=-1;
let optionDraft=[];
function normalizarOpciones(ops){
    if(!Array.isArray(ops)) return [];
    return ops.map(o=>{
        const obj={
            texto:String(o.texto||o.texto_opcion||'').trim(),
            correcta:(parseInt(o.correcta ?? o.es_correcta ?? 0,10)?1:0)
        };
        const id=parseInt(o.id ?? o.opcion_id ?? 0,10)||0;
        if(id>0) obj.id=id;
        const orden=parseInt(o.orden ?? 0,10)||0;
        if(orden>0) obj.orden=orden;
        return obj;
    }).filter(o=>o.texto);
}
function actualizarModoMaterial(){
    const tipo=document.getElementById('mat_tipo')?.value||'video';
    const fileWrap=document.getElementById('mat_file_wrap');
    const urlWrap=document.getElementById('mat_url_wrap');
    const fileInput=document.getElementById('mat_archivo');
    if(tipo==='link'){
        fileWrap?.classList.add('d-none');
        urlWrap?.classList.remove('d-none');
        if(fileInput) fileInput.value='';
    } else {
        fileWrap?.classList.remove('d-none');
        urlWrap?.classList.add('d-none');
    }
    if(fileInput){
        if(tipo==='video') fileInput.accept='video/*,.mp4,.mov,.m4v,.webm,.avi,.mkv,.wmv';
        else if(tipo==='imagen') fileInput.accept='image/*,.jpg,.jpeg,.png,.gif,.webp';
        else if(tipo==='pdf') fileInput.accept='.pdf,application/pdf';
        else fileInput.accept='video/*,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.webp,.txt';
    }
}
function mostrarArchivoActual(path){
    const box=document.getElementById('mat_current_file');
    if(!box) return;
    if(path){
        box.classList.remove('d-none');
        box.innerHTML='<span class="soft-badge ok"><i class="bi bi-cloud-check"></i>Archivo actual</span> <span class="small text-muted">'+esc(path)+'</span>';
    } else {
        box.classList.add('d-none');
        box.innerHTML='';
    }
}
function resetMaterialForm(){
    materialEditIndex=-1;
    ['mat_titulo','mat_url','mat_desc'].forEach(id=>{const el=document.getElementById(id); if(el) el.value='';});
    const file=document.getElementById('mat_archivo'); if(file) file.value='';
    actualizarContadorArchivos();
    const tipo=document.getElementById('mat_tipo'); if(tipo) tipo.value='video';
    const btn=document.getElementById('btnMat'); if(btn) btn.innerHTML='<i class="bi bi-plus-circle me-1"></i>Agregar material';
    document.getElementById('matEditState')?.classList.remove('show');
    mostrarArchivoActual('');
    actualizarModoMaterial();
}
function cargarMaterial(i){
    const m=materiales[i]; if(!m) return;
    materialEditIndex=i;
    const tipo=m.tipo_material||'video';
    document.getElementById('mat_tipo').value=tipo;
    document.getElementById('mat_titulo').value=m.titulo||'';
    document.getElementById('mat_url').value=m.url||'';
    document.getElementById('mat_desc').value=m.descripcion||'';
    const file=document.getElementById('mat_archivo'); if(file) file.value='';
    actualizarContadorArchivos();
    mostrarArchivoActual(m.archivo_path||m.url||'');
    actualizarModoMaterial();
    document.getElementById('btnMat').innerHTML='<i class="bi bi-check2-circle me-1"></i>Actualizar material';
    document.getElementById('matEditState')?.classList.add('show');
    document.getElementById('mat_titulo')?.focus();
}
async function subirArchivosMaterial(files, tipo){
    if(!configInstrumentoId){throw new Error('Primero guarda la pauta antes de subir material.');}
    const lista=Array.from(files||[]).filter(Boolean);
    if(!lista.length){throw new Error('Selecciona uno o más archivos desde el computador.');}
    if(lista.length>30){throw new Error('Puedes subir hasta 30 archivos por vez.');}
    const fd=new FormData();
    fd.append('accion','subir_material_apoyo_ajax');
    fd.append('csrf_token',csrfToken);
    fd.append('instrumento_id',String(configInstrumentoId));
    fd.append('tipo_material',tipo||'video');
    lista.forEach(file=>fd.append('material_archivos[]',file,file.name));
    const resp=await fetch('AcreditacionPautas.php',{method:'POST',body:fd,credentials:'same-origin'});
    let data=null;
    try{data=await resp.json();}catch(e){throw new Error('El servidor no devolvió una respuesta válida. Revisa tamaño máximo permitido y sesión.');}
    if(!resp.ok || !data || !data.ok){throw new Error((data&&data.message)?data.message:'No fue posible subir el archivo.');}
    return Array.isArray(data.archivos) ? data.archivos : (data.archivo ? [data.archivo] : []);
}
async function subirArchivoMaterial(file, tipo){
    const arr=await subirArchivosMaterial([file],tipo);
    return arr[0]||null;
}
function actualizarContadorArchivos(){
    const input=document.getElementById('mat_archivo');
    const box=document.getElementById('mat_file_counter');
    if(!input || !box) return;
    const files=Array.from(input.files||[]);
    if(!files.length){box.classList.add('d-none'); box.innerHTML=''; return;}
    const totalMb=files.reduce((a,f)=>a+(f.size||0),0)/1024/1024;
    box.classList.remove('d-none');
    box.innerHTML='<span class="soft-badge blue"><i class="bi bi-paperclip"></i>'+files.length+' archivo(s) seleccionado(s)</span> <span class="small text-muted">Peso total aprox.: '+totalMb.toFixed(1)+' MB</span>';
}
async function guardarMaterialActual(){
    let titulo=document.getElementById('mat_titulo')?.value.trim()||'';
    const tipo=document.getElementById('mat_tipo')?.value||'video';
    const fileInput=document.getElementById('mat_archivo');
    const files=Array.from(fileInput?.files||[]).filter(Boolean);
    const url=document.getElementById('mat_url')?.value.trim()||'';
    const descripcion=document.getElementById('mat_desc')?.value.trim()||'';
    const anterior=materialEditIndex>=0?(materiales[materialEditIndex]||{}):{};
    const pathAnterior=anterior.archivo_path||'';

    if(tipo==='link'){
        if(!titulo){Swal.fire('Falta título','Ingresa el título del material de apoyo.','warning');return;}
        if(!url){Swal.fire('Falta enlace','Ingresa el enlace externo del material.','warning');return;}
        const obj={id:anterior.id||0,tipo_material:'link',titulo:titulo,url:url,descripcion:descripcion,obligatorio:1,archivo_path:''};
        if(materialEditIndex>=0){materiales[materialEditIndex]=obj;} else {materiales.push(obj);}
        resetMaterialForm(); renderMat(); return;
    }

    if(materialEditIndex>=0 && files.length>1){
        Swal.fire('Solo un archivo al editar','Para reemplazar un material existente selecciona solo un archivo. Para cargar muchos, presiona Limpiar y agrégalos como nuevos.','warning');
        return;
    }
    if(!files.length && !pathAnterior){
        Swal.fire('Falta archivo','Selecciona uno o varios archivos desde el computador antes de agregar el material.','warning');
        return;
    }
    if(!titulo && files.length===1){titulo=files[0].name.replace(/\.[^.]+$/,'');}
    if(!titulo && files.length>1){titulo='';}
    if(!titulo && materialEditIndex>=0){titulo=anterior.titulo||'';}
    if(!titulo && !files.length){Swal.fire('Falta título','Ingresa el título del material de apoyo.','warning');return;}

    let uploads=[];
    if(files.length){
        try{
            Swal.fire({title:'Subiendo material',html:'Guardando <b>'+files.length+'</b> archivo(s) en el servidor...',allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
            uploads=await subirArchivosMaterial(files,tipo);
            Swal.close();
        }catch(e){
            Swal.fire('No se pudo subir',e.message||'Error al subir archivo.','error');
            return;
        }
    }

    if(materialEditIndex>=0){
        const up=uploads[0]||null;
        const obj={
            id:anterior.id||0,
            tipo_material:up?.tipo_material || tipo,
            titulo:titulo || anterior.titulo || (up?.nombre_original||'Material').replace(/\.[^.]+$/,''),
            url:'',
            descripcion:descripcion,
            obligatorio:1,
            archivo_path:up?.archivo_path || pathAnterior
        };
        materiales[materialEditIndex]=obj;
    } else if(uploads.length){
        uploads.forEach((up,idx)=>{
            const nombreBase=(up.nombre_original||('Material '+(idx+1))).replace(/\.[^.]+$/,'');
            materiales.push({
                tipo_material:up.tipo_material || tipo,
                titulo:files.length===1 && titulo ? titulo : nombreBase,
                url:'',
                descripcion:descripcion,
                obligatorio:1,
                archivo_path:up.archivo_path||''
            });
        });
    }
    resetMaterialForm(); renderMat();
}
function moverMaterial(i,dir){
    const j=i+dir; if(j<0||j>=materiales.length) return;
    [materiales[i],materiales[j]]=[materiales[j],materiales[i]];
    renderMat();
}
function eliminarMaterial(i){
    materiales.splice(i,1);
    if(materialEditIndex===i) resetMaterialForm();
    renderMat();
}
function renderMat(){
    const box=document.getElementById('materialPreview'); if(!box)return;
    if(!materiales.length){box.innerHTML='<div class="builder-empty"><i class="bi bi-folder2-open fs-3 d-block mb-2"></i>Sin material de apoyo agregado.</div>'; sync(); return;}
    box.innerHTML=materiales.map((m,i)=>{
        const ruta=rutaMaterial(m);
        const tipo=m.tipo_material||'Material';
        const icon=tipo==='video'?'camera-video':(tipo==='imagen'?'image':(tipo==='pdf'?'file-earmark-pdf':(tipo==='link'?'link-45deg':'file-earmark-text')));
        const rutaHtml=ruta?`<a class="soft-badge text-decoration-none" href="${esc(ruta)}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i>${esc(ruta)}</a>`:'<span class="soft-badge warn"><i class="bi bi-exclamation-circle"></i>Sin archivo</span>';
        return `<div class="item-card"><div><div class="d-flex align-items-center gap-2 flex-wrap"><span class="soft-badge blue">${i+1}</span><strong>${esc(m.titulo)}</strong></div><div class="item-meta"><span class="soft-badge"><i class="bi bi-${icon}"></i>${esc(tipoMaterialLabel[tipo]||tipo)}</span>${rutaHtml}</div>${m.descripcion?`<div class="small text-muted">${esc(m.descripcion)}</div>`:''}</div><div class="item-actions"><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Subir" onclick="moverMaterial(${i},-1)"><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Bajar" onclick="moverMaterial(${i},1)"><i class="bi bi-arrow-down"></i></button><button type="button" class="btn btn-sm btn-outline-primary btn-icon-only" title="Editar" onclick="cargarMaterial(${i})"><i class="bi bi-pencil-square"></i></button><button type="button" class="btn btn-sm btn-outline-danger btn-icon-only" title="Eliminar" onclick="eliminarMaterial(${i})"><i class="bi bi-trash3"></i></button></div></div>`;
    }).join('');
    sync();
}
function renderOpcionesDraft(){
    const box=document.getElementById('opcionesPreview'); if(!box) return;
    if(!optionDraft.length){box.innerHTML='<div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>Sin alternativas agregadas para esta pregunta.</div>'; return;}
    box.innerHTML=optionDraft.map((o,i)=>`<div class="option-pill ${o.correcta?'correct':''}"><div><span class="soft-badge ${o.correcta?'ok':''}">${o.correcta?'Correcta':'Alternativa'}</span> <strong>${esc(o.texto)}</strong></div><div class="item-actions"><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" onclick="editarOpcionDraft(${i})" title="Editar alternativa"><i class="bi bi-pencil"></i></button><button type="button" class="btn btn-sm btn-outline-danger btn-icon-only" onclick="eliminarOpcionDraft(${i})" title="Eliminar alternativa"><i class="bi bi-x-lg"></i></button></div></div>`).join('');
}
function agregarOpcionDraft(){
    const input=document.getElementById('op_texto');
    const txt=input?.value.trim()||'';
    if(!txt){Swal.fire('Falta alternativa','Escribe la alternativa antes de agregarla.','warning');return;}
    optionDraft.push({texto:txt,correcta:document.getElementById('op_correcta')?.checked?1:0});
    input.value=''; const chk=document.getElementById('op_correcta'); if(chk) chk.checked=false;
    renderOpcionesDraft(); input?.focus();
}
function editarOpcionDraft(i){
    const o=optionDraft[i]; if(!o) return;
    document.getElementById('op_texto').value=o.texto||'';
    document.getElementById('op_correcta').checked=!!parseInt(o.correcta||0,10);
    optionDraft.splice(i,1);
    renderOpcionesDraft();
    document.getElementById('op_texto')?.focus();
}
function eliminarOpcionDraft(i){optionDraft.splice(i,1);renderOpcionesDraft();}
function cargarVF(){
    optionDraft=[{texto:'Verdadero',correcta:1},{texto:'Falso',correcta:0}];
    const formato=document.getElementById('q_lms'); if(formato) formato.value='verdadero_falso';
    renderOpcionesDraft();
}
function resetPreguntaForm(){
    preguntaEditIndex=-1; optionDraft=[];
    ['q_texto','q_ayuda','q_retro','q_orden','op_texto','q_seccion'].forEach(id=>{const el=document.getElementById(id); if(el) el.value='';});
    const qTipo=document.getElementById('q_tipo'); if(qTipo) qTipo.value='cumple_no_cumple';
    const qCampo=document.getElementById('q_campo'); if(qCampo) qCampo.value='criterio';
    const qFormato=document.getElementById('q_lms'); if(qFormato) qFormato.value='ninguna';
    const qPuntaje=document.getElementById('q_puntaje'); if(qPuntaje) qPuntaje.value='1';
    const qOblig=document.getElementById('q_oblig'); if(qOblig) qOblig.checked=true;
    const qFecha=document.getElementById('q_fecha'); if(qFecha) qFecha.checked=false;
    const opCorrecta=document.getElementById('op_correcta'); if(opCorrecta) opCorrecta.checked=false;
    const btn=document.getElementById('btnPregunta'); if(btn) btn.innerHTML='<i class="bi bi-plus-circle me-1"></i>Agregar campo';
    document.getElementById('pregEditState')?.classList.remove('show');
    renderOpcionesDraft();
}
function cargarPregunta(i){
    const q=preguntas[i]; if(!q) return;
    preguntaEditIndex=i;
    document.getElementById('q_texto').value=q.criterio||'';
    document.getElementById('q_ayuda').value=q.ayuda||'';
    const qs=document.getElementById('q_seccion'); if(qs) qs.value=q.seccion_formulario||'';
    const qc=document.getElementById('q_campo'); if(qc) qc.value=q.tipo_campo_formulario||'criterio';
    document.getElementById('q_tipo').value=q.tipo_respuesta||'cumple_no_cumple';
    document.getElementById('q_lms').value=q.tipo_pregunta_lms||'ninguna';
    document.getElementById('q_puntaje').value=q.puntaje||1;
    document.getElementById('q_orden').value=parseInt(q.orden||0,10)||'';
    document.getElementById('q_retro').value=q.retroalimentacion||'';
    document.getElementById('q_oblig').checked=parseInt(q.obligatorio ?? 1,10)===1;
    document.getElementById('q_fecha').checked=parseInt(q.requiere_fecha ?? 0,10)===1;
    optionDraft=normalizarOpciones(q.opciones||[]);
    document.getElementById('btnPregunta').innerHTML='<i class="bi bi-check2-circle me-1"></i>Actualizar campo';
    document.getElementById('pregEditState')?.classList.add('show');
    renderOpcionesDraft();
    document.getElementById('q_texto')?.focus();
}
function guardarPreguntaActual(){
    const txt=document.getElementById('q_texto')?.value.trim()||'';
    if(!txt){Swal.fire('Falta pregunta','Escribe el criterio o pregunta.','warning');return;}
    const formato=document.getElementById('q_lms')?.value||'ninguna';
    const tipoCampoActual=document.getElementById('q_campo')?.value||'criterio';
    if(tipoCampoActual==='selector' && optionDraft.length<1){
        Swal.fire('Faltan opciones','Agrega al menos una opción para el selector.','warning');return;
    }
    if(['opcion_unica','opcion_multiple','verdadero_falso'].includes(formato) && optionDraft.length<2){
        Swal.fire('Faltan opciones','Agrega al menos dos alternativas para este formato.','warning');return;
    }
    if(['opcion_unica','opcion_multiple','verdadero_falso'].includes(formato) && !optionDraft.some(o=>parseInt(o.correcta||0,10)===1)){
        Swal.fire('Marca respuesta correcta','Debes marcar al menos una alternativa correcta.','warning');return;
    }
    const anteriorPregunta = preguntaEditIndex>=0 ? (preguntas[preguntaEditIndex]||{}) : {};
    const obj={
        id:parseInt(anteriorPregunta.id||0,10)||0,
        orden:parseInt(document.getElementById('q_orden')?.value||'0',10)||0,
        criterio:txt,
        ayuda:document.getElementById('q_ayuda')?.value.trim()||'',
        seccion_formulario:document.getElementById('q_seccion')?.value.trim()||'',
        tipo_campo_formulario:document.getElementById('q_campo')?.value||'criterio',
        tipo_respuesta:document.getElementById('q_tipo')?.value||'cumple_no_cumple',
        tipo_pregunta_lms:formato,
        puntaje:parseFloat(document.getElementById('q_puntaje')?.value||'1')||1,
        retroalimentacion:document.getElementById('q_retro')?.value.trim()||'',
        opciones:normalizarOpciones(optionDraft),
        obligatorio:document.getElementById('q_oblig')?.checked?1:0,
        requiere_fecha:document.getElementById('q_fecha')?.checked?1:0
    };
    if(preguntaEditIndex>=0){preguntas[preguntaEditIndex]=obj;} else {preguntas.push(obj);}
    resetPreguntaForm(); renderPreg();
}
function moverPregunta(i,dir){
    const j=i+dir; if(j<0||j>=preguntas.length) return;
    [preguntas[i],preguntas[j]]=[preguntas[j],preguntas[i]];
    renderPreg();
}
function eliminarPregunta(i){
    preguntas.splice(i,1);
    if(preguntaEditIndex===i) resetPreguntaForm();
    renderPreg();
}
function renderPreg(){
    const box=document.getElementById('preguntaPreview'); if(!box)return;
    preguntas.forEach((q,i)=>{ q.orden=i+1; q.opciones=normalizarOpciones(q.opciones||[]); });
    if(!preguntas.length){box.innerHTML='<div class="builder-empty"><i class="bi bi-ui-checks fs-3 d-block mb-2"></i>Sin campos agregados. Usa el diseñador para crear tu primer campo o carga la plantilla institucional.</div>'; sync(); renderFormularioGooglePreview(); return;}
    box.innerHTML=preguntas.map((q,i)=>`<div class="item-card"><div>${q.seccion_formulario?`<div class="small fw-bold text-primary mb-1"><i class="bi bi-folder2-open me-1"></i>${esc(q.seccion_formulario)}</div>`:''}<div class="d-flex align-items-start gap-2"><span class="soft-badge blue">${i+1}</span><strong>${esc(q.criterio)}</strong></div><div class="item-meta"><span class="soft-badge"><i class="bi bi-input-cursor-text"></i>${esc(campoFormularioLabel[q.tipo_campo_formulario||'criterio']||q.tipo_campo_formulario||'Criterio')}</span><span class="soft-badge"><i class="bi bi-check2-square"></i>${esc(tipoRespuestaLabel[q.tipo_respuesta]||q.tipo_respuesta)}</span><span class="soft-badge"><i class="bi bi-list-check"></i>${esc(formatoPreguntaLabel[q.tipo_pregunta_lms||'ninguna']||q.tipo_pregunta_lms||'Solo pauta')}</span>${parseFloat(q.puntaje||0)>0?`<span class="soft-badge warn"><i class="bi bi-star"></i>${esc(q.puntaje||1)} ptos</span>`:''}${parseInt(q.obligatorio??1,10)?'<span class="soft-badge ok"><i class="bi bi-shield-check"></i>Obligatoria</span>':''}${parseInt(q.requiere_fecha??0,10)?'<span class="soft-badge"><i class="bi bi-calendar2-check"></i>Fecha</span>':''}</div>${q.ayuda?`<div class="small text-muted mb-1"><strong>Ayuda:</strong> ${esc(q.ayuda)}</div>`:''}${q.opciones&&q.opciones.length?`<div class="small mt-1"><strong>Opciones:</strong> ${q.opciones.map(o=>`<span class="soft-badge ${o.correcta?'ok':''}">${o.correcta?'✓ ':''}${esc(o.texto)}</span>`).join(' ')}</div>`:''}${q.retroalimentacion?`<div class="small text-muted mt-1"><strong>Retro:</strong> ${esc(q.retroalimentacion)}</div>`:''}</div><div class="item-actions"><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Subir" onclick="moverPregunta(${i},-1)"><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Bajar" onclick="moverPregunta(${i},1)"><i class="bi bi-arrow-down"></i></button><button type="button" class="btn btn-sm btn-outline-primary btn-icon-only" title="Editar" onclick="cargarPregunta(${i})"><i class="bi bi-pencil-square"></i></button><button type="button" class="btn btn-sm btn-outline-danger btn-icon-only" title="Eliminar" onclick="eliminarPregunta(${i})"><i class="bi bi-trash3"></i></button></div></div>`).join('');
    sync();
    renderFormularioGooglePreview();
}

function normalizarSlides(arr){
    if(!Array.isArray(arr)) return [];
    return arr.map(s=>{
        const obj={
            titulo:String(s.titulo||'').trim(),
            subtitulo:String(s.subtitulo||'').trim(),
            descripcion:String(s.descripcion||'').trim(),
            icono:String(s.icono||'clipboard2-pulse').trim() || 'clipboard2-pulse',
            tema:String(s.tema||'primary').trim() || 'primary',
            orden:parseInt(s.orden||0,10)||0
        };
        const id=parseInt(s.id||0,10)||0;
        if(id>0) obj.id=id;
        return obj;
    }).filter(s=>s.titulo);
}
function resetSlideForm(){
    slideEditIndex=-1;
    ['slide_titulo','slide_subtitulo','slide_desc','slide_orden'].forEach(id=>{const el=document.getElementById(id); if(el) el.value='';});
    const icon=document.getElementById('slide_icono'); if(icon) icon.value='clipboard2-pulse';
    const tema=document.getElementById('slide_tema'); if(tema) tema.value='primary';
    const btn=document.getElementById('btnSlide'); if(btn) btn.innerHTML='<i class="bi bi-plus-circle me-1"></i>Agregar diapositiva';
    document.getElementById('slideEditState')?.classList.remove('show');
}
function cargarSlide(i){
    const s=slidesIntro[i]; if(!s) return;
    slideEditIndex=i;
    document.getElementById('slide_titulo').value=s.titulo||'';
    document.getElementById('slide_subtitulo').value=s.subtitulo||'';
    document.getElementById('slide_desc').value=s.descripcion||'';
    document.getElementById('slide_icono').value=s.icono||'clipboard2-pulse';
    document.getElementById('slide_tema').value=s.tema||'primary';
    document.getElementById('slide_orden').value=parseInt(s.orden||0,10)||'';
    const btn=document.getElementById('btnSlide'); if(btn) btn.innerHTML='<i class="bi bi-check2-circle me-1"></i>Actualizar diapositiva';
    document.getElementById('slideEditState')?.classList.add('show');
    document.getElementById('slide_titulo')?.focus();
}
function guardarSlideActual(){
    const titulo=document.getElementById('slide_titulo')?.value.trim()||'';
    if(!titulo){ Swal.fire('Falta título','Escribe el título principal de la diapositiva.','warning'); return; }
    const anteriorSlide = slideEditIndex>=0 ? (slidesIntro[slideEditIndex]||{}) : {};
    const obj={
        id:parseInt(anteriorSlide.id||0,10)||0,
        titulo,
        subtitulo:document.getElementById('slide_subtitulo')?.value.trim()||'',
        descripcion:document.getElementById('slide_desc')?.value.trim()||'',
        icono:document.getElementById('slide_icono')?.value||'clipboard2-pulse',
        tema:document.getElementById('slide_tema')?.value||'primary',
        orden:parseInt(document.getElementById('slide_orden')?.value||'0',10)||0
    };
    if(slideEditIndex>=0) slidesIntro[slideEditIndex]=obj; else slidesIntro.push(obj);
    resetSlideForm(); renderSlides();
}
function moverSlide(i,dir){ const j=i+dir; if(j<0||j>=slidesIntro.length) return; [slidesIntro[i],slidesIntro[j]]=[slidesIntro[j],slidesIntro[i]]; renderSlides(); }
function eliminarSlide(i){ slidesIntro.splice(i,1); if(slideEditIndex===i) resetSlideForm(); renderSlides(); }
function introSlideHtml(s,i,total,mini=false){
    const tema=esc(slideTemaClass[s.tema]||slideTemaClass.primary);
    const icono=esc(s.icono||'clipboard2-pulse');
    const subtitulo=s.subtitulo?`<div class="intro-slide-subtitle">${esc(s.subtitulo)}</div>`:'';
    const descripcion=s.descripcion?`<div class="intro-slide-desc">${esc(s.descripcion)}</div>`:'';
    const footer=mini?'':`<div class="intro-slide-footer"><span class="soft-badge"><i class="bi bi-images"></i>Diapositiva ${i+1} de ${total}</span><span class="soft-badge"><i class="bi bi-arrow-repeat"></i>Cambio automático</span><span class="soft-badge"><i class="bi bi-building-check"></i>APS Punta Arenas</span></div>`;
    return `<div class="intro-slide ${mini?'mini ':''}${tema}"><div class="intro-slide-brand"><div class="intro-slide-brand-left"><span class="intro-slide-logo-wrap"><img src="img/LogoCorp.png" alt="Logo APS Punta Arenas" class="intro-slide-logo" onerror="this.style.display='none'"></span><div><div class="intro-slide-brand-title">APS Punta Arenas</div><div class="intro-slide-brand-subtitle">Calidad y Acreditación · CORMUPA</div></div></div><span class="intro-slide-brand-badge">Institucional</span></div><div class="intro-slide-content"><div class="intro-slide-icon"><i class="bi bi-${icono}"></i></div><div><div class="intro-slide-kicker">Introducción del formulario</div><div class="intro-slide-title">${esc(s.titulo)}</div>${subtitulo}${descripcion}</div></div>${footer}</div>`;
}
function renderSlides(){
    const box=document.getElementById('slidesPreview'); if(!box) return;
    const normal=normalizarSlides(slidesIntro); slidesIntro.splice(0,slidesIntro.length,...normal); slidesIntro.forEach((s,i)=>s.orden=i+1);
    if(!slidesIntro.length){ box.innerHTML='<div class="builder-empty"><i class="bi bi-images fs-3 d-block mb-2"></i>Sin diapositivas iniciales. Crea una portada visual o carga la plantilla sugerida.</div>'; sync(); renderSlidesCarouselPreview(); renderFormularioGooglePreview(); return; }
    box.innerHTML=slidesIntro.map((s,i)=>`<div class="item-card"><div><div class="d-flex align-items-start gap-2"><span class="soft-badge blue">${i+1}</span><strong>${esc(s.titulo)}</strong></div>${s.subtitulo?`<div class="small fw-bold text-primary mt-1">${esc(s.subtitulo)}</div>`:''}${s.descripcion?`<div class="small text-muted mt-2">${esc(s.descripcion)}</div>`:''}<div class="item-meta"><span class="soft-badge"><i class="bi bi-${esc(s.icono||'clipboard2-pulse')}"></i>${esc(s.icono||'clipboard2-pulse')}</span><span class="soft-badge warn"><i class="bi bi-palette"></i>${esc(slideTemaLabel[s.tema]||s.tema||'Tema')}</span></div></div><div class="item-actions"><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Subir" onclick="moverSlide(${i},-1)"><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-sm btn-outline-secondary btn-icon-only" title="Bajar" onclick="moverSlide(${i},1)"><i class="bi bi-arrow-down"></i></button><button type="button" class="btn btn-sm btn-outline-primary btn-icon-only" title="Editar" onclick="cargarSlide(${i})"><i class="bi bi-pencil-square"></i></button><button type="button" class="btn btn-sm btn-outline-danger btn-icon-only" title="Eliminar" onclick="eliminarSlide(${i})"><i class="bi bi-trash3"></i></button></div></div>`).join('');
    sync(); renderSlidesCarouselPreview(); renderFormularioGooglePreview();
}
function renderSlidesCarouselPreview(){
    const box=document.getElementById('slidesCarouselPreview'); if(!box) return;
    if(!slidesIntro.length){ box.innerHTML='<div class="gf-empty"><i class="bi bi-play-btn fs-3 d-block mb-2"></i>Crea una o más diapositivas para mostrar una introducción visual al inicio del formulario.</div>'; return; }
    const slidesHtml=slidesIntro.map((s,i)=>`<div class="carousel-item ${i===0?'active':''}">${introSlideHtml(s,i,slidesIntro.length,false)}</div>`).join('');
    box.innerHTML=`<div id="slidesCarouselInterno" class="carousel slide" data-bs-ride="carousel"><div class="carousel-indicators">${slidesIntro.map((s,i)=>`<button type="button" data-bs-target="#slidesCarouselInterno" data-bs-slide-to="${i}" class="${i===0?'active':''}" ${i===0?'aria-current="true"':''} aria-label="Slide ${i+1}"></button>`).join('')}</div><div class="carousel-inner">${slidesHtml}</div><button class="carousel-control-prev" type="button" data-bs-target="#slidesCarouselInterno" data-bs-slide="prev"><span class="carousel-control-prev-icon"></span><span class="visually-hidden">Anterior</span></button><button class="carousel-control-next" type="button" data-bs-target="#slidesCarouselInterno" data-bs-slide="next"><span class="carousel-control-next-icon"></span><span class="visually-hidden">Siguiente</span></button></div>`;
    const car=box.querySelector('.carousel');
    if(car) bootstrap.Carousel.getOrCreateInstance(car,{interval:4500,ride:'carousel',pause:false});
}
function plantillaSlidesIntroEA(){
    return normalizarSlides([
        {titulo:'Notificación de seguridad del paciente',subtitulo:'EA, RAM, ESAVI, tecnovigilancia e incidentes',descripcion:'En este formulario usted puede notificar eventos adversos, reacciones a medicamentos, tecnovigilancia de dispositivos médicos, ESAVI e incidentes que puedan poner en riesgo la seguridad del paciente.',icono:'clipboard2-pulse',tema:'primary'},
        {titulo:'Incidente de Seguridad del Paciente',subtitulo:'Alerta temprana',descripcion:'Suceso inesperado e imprevisto relacionado con la atención en salud que no ha ocasionado daño al paciente. Sirve de aviso previo a la posibilidad de que ocurra un evento adverso.',icono:'shield-exclamation',tema:'info'},
        {titulo:'Evento Adverso y Evento Centinela',subtitulo:'Diferencia clave',descripcion:'Evento Adverso: suceso inesperado derivado de la atención o de la falta de atención que genera consecuencias negativas en el paciente. Evento Centinela: ocasiona daño severo, muerte, incapacidad funcional permanente o de larga evolución, hospitalización o intervención quirúrgica.',icono:'exclamation-diamond',tema:'danger'},
        {titulo:'ESAVI y RAM',subtitulo:'Vacunas y medicamentos',descripcion:'ESAVI: cualquier ocurrencia médica que sigue a la inmunización y que no necesariamente tiene relación causal con la vacuna. RAM: reacción nociva y no intencionada producida a dosis utilizadas normalmente en el ser humano.',icono:'capsule-pill',tema:'warning'},
        {titulo:'Error Programático y Tecnovigilancia',subtitulo:'Procesos y dispositivos',descripcion:'Error Programático: error humano en cualquier punto del proceso, desde la recepción hasta la administración. Tecnovigilancia: prevención, detección, investigación y difusión oportuna de información sobre eventos e incidentes adversos con dispositivos médicos durante su uso.',icono:'cpu',tema:'purple'}
    ]);
}
function cargarSlidesSugeridasEA(modo='reemplazar'){
    const plantilla=plantillaSlidesIntroEA();
    if(modo==='agregar') slidesIntro.push(...plantilla); else slidesIntro.splice(0,slidesIntro.length,...plantilla);
    resetSlideForm(); renderSlides();
    Swal.fire('Portada cargada','Se cargó una introducción visual con diapositivas modernas y editables.','success');
}
function confirmarSlidesSugeridasEA(){
    if(!slidesIntro.length){ cargarSlidesSugeridasEA('reemplazar'); return; }
    Swal.fire({
        title:'Cargar diapositivas sugeridas',
        text:'Ya tienes una introducción creada. ¿Quieres reemplazarla o agregar estas diapositivas al final?',
        icon:'question',
        showDenyButton:true,
        showCancelButton:true,
        confirmButtonText:'Reemplazar',
        denyButtonText:'Agregar al final',
        cancelButtonText:'Cancelar'
    }).then(r=>{ if(r.isConfirmed) cargarSlidesSugeridasEA('reemplazar'); else if(r.isDenied) cargarSlidesSugeridasEA('agregar'); });
}

function inputDemoCampo(q){
    const tipo=q.tipo_campo_formulario||'criterio';
    const formato=q.tipo_pregunta_lms||'ninguna';
    const ops=normalizarOpciones(q.opciones||[]);
    if(tipo==='texto_largo') return '<div class="gf-control textarea">Respuesta larga...</div>';
    if(tipo==='texto_corto' || tipo==='rut') return '<div class="gf-control">Respuesta corta...</div>';
    if(tipo==='fecha') return '<div class="gf-control"><i class="bi bi-calendar2 me-1"></i>dd-mm-aaaa</div>';
    if(tipo==='fecha_hora') return '<div class="gf-control"><i class="bi bi-calendar2-week me-1"></i>dd-mm-aaaa --:--</div>';
    if(tipo==='numero') return '<div class="gf-control">0</div>';
    if(tipo==='firma') return '<div class="gf-sign"><i class="bi bi-pen me-1"></i>Firma digital del responsable</div>';
    if(tipo==='selector'){
        const opciones=ops.length?ops.map(o=>`<option>${esc(o.texto)}</option>`).join(''):'<option>Seleccione una opción</option>';
        return `<select class="form-select rounded-3" disabled><option>Seleccione una opción</option>${opciones}</select>`;
    }
    if(['opcion_unica','verdadero_falso'].includes(formato)){
        const html=(ops.length?ops:[{texto:'Opción 1'},{texto:'Opción 2'}]).map(o=>`<div class="gf-option"><span class="gf-radio"></span>${esc(o.texto)}</div>`).join('');
        return `<div class="gf-options">${html}</div>`;
    }
    if(formato==='opcion_multiple'){
        const html=(ops.length?ops:[{texto:'Opción 1'},{texto:'Opción 2'}]).map(o=>`<div class="gf-option"><span class="gf-check"></span>${esc(o.texto)}</div>`).join('');
        return `<div class="gf-options">${html}</div>`;
    }
    if(formato==='texto_libre') return '<div class="gf-control textarea">Respuesta...</div>';
    return '<div class="gf-control">Cumple / No cumple / No aplica</div>';
}
function renderFormularioGooglePreview(){
    const box=document.getElementById('formularioGooglePreview'); if(!box) return;
    if(!preguntas.length && !slidesIntro.length){box.innerHTML='<div class="gf-empty"><i class="bi bi-window-sidebar fs-3 d-block mb-2"></i>Carga la plantilla o crea campos para ver la vista previa del formulario.</div>'; return;}
    const grupos=[]; const idx={};
    preguntas.forEach((q,i)=>{
        const sec=(q.seccion_formulario||'Formulario').trim()||'Formulario';
        if(idx[sec]===undefined){idx[sec]=grupos.length; grupos.push({titulo:sec,items:[]});}
        grupos[idx[sec]].items.push({...q,_i:i});
    });
    const portadaSlides = slidesIntro.length ? `<div class="gf-cover pt-3"><div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2"><h5 class="gf-cover-title mb-0">Introducción visual</h5><span class="soft-badge blue"><i class="bi bi-images"></i>${slidesIntro.length} diapositivas</span></div><div class="gf-cover-desc mb-3">Antes del formulario, el usuario verá una portada dinámica con definiciones y orientaciones importantes.</div><div class="intro-stack">${slidesIntro.map((s,i)=>introSlideHtml(s,i,slidesIntro.length,true)).join('')}</div></div>` : '';
    const cuerpo=grupos.map(g=>`<div class="gf-section"><div class="gf-section-head"><i class="bi bi-folder2-open me-1"></i>${esc(g.titulo)} <span class="badge text-bg-light ms-2">${g.items.length}</span></div>${g.items.map(q=>`<div class="gf-field"><div class="gf-label">${esc(q.criterio)}${parseInt(q.obligatorio??1,10)?'<span class="gf-required">*</span>':''}</div>${q.ayuda?`<div class="gf-help">${esc(q.ayuda)}</div>`:''}${inputDemoCampo(q)}<div class="mt-2 d-flex gap-1 flex-wrap"><span class="soft-badge"><i class="bi bi-input-cursor"></i>${esc(campoFormularioLabel[q.tipo_campo_formulario||'criterio']||'Campo')}</span>${parseFloat(q.puntaje||0)>0?`<span class="soft-badge warn"><i class="bi bi-star"></i>${esc(q.puntaje)} ptos</span>`:''}</div></div>`).join('')}</div>`).join('');
    const tituloPreview = (configPautaNombre || '').trim() || 'Vista previa del instrumento';
    const descBase = (configPautaDescripcion || '').trim();
    const textoModalidadPreview = {
        observacion_responsable:'Pauta de observación generada desde el diseñador institucional.',
        responsable_aplica:'Pauta para responsable de unidad generada desde el diseñador institucional.',
        autoaplicada:'Pauta autoaplicada generada desde el diseñador institucional.',
        formulario:'Formulario institucional CORMUPA generado desde la pauta.',
        lms_induccion:'Inducción institucional con material de estudio y evaluación.',
        curso:'Evaluación digital generada desde la pauta.'
    }[configPautaModalidad] || 'Instrumento institucional generado desde la pauta.';
    const descPreview = descBase || (textoModalidadPreview + ' Los campos marcados con * son obligatorios.');
    box.innerHTML=`<div class="gf-cover"><h5 class="gf-cover-title">${esc(tituloPreview)}</h5><p class="gf-cover-desc">${esc(descPreview)}</p></div>${portadaSlides}${cuerpo || '<div class="gf-empty">Agrega campos al formulario para completar la estructura después de la portada.</div>'}`;
}
function setCampoRapido(tipo){
    const campo=document.getElementById('q_campo'); if(campo) campo.value=tipo;
    const formato=document.getElementById('q_lms');
    const tipoResp=document.getElementById('q_tipo');
    const puntaje=document.getElementById('q_puntaje');
    const fecha=document.getElementById('q_fecha');
    if(['texto_corto','texto_largo','fecha','fecha_hora','rut','firma','selector'].includes(tipo) && formato) formato.value='texto_libre';
    if(tipo==='numero' && tipoResp) tipoResp.value='valor_numerico';
    if(tipo==='fecha' || tipo==='fecha_hora'){ if(fecha) fecha.checked=true; if(puntaje) puntaje.value='0'; }
    if(tipo==='selector' && !optionDraft.length){ optionDraft=[{texto:'Sí',correcta:0},{texto:'No',correcta:0},{texto:'No aplica',correcta:0}]; renderOpcionesDraft(); }
}
function sugerirCampoPorTipo(){
    const tipo=document.getElementById('q_campo')?.value||'criterio';
    setCampoRapido(tipo);
}

function campoFormularioEA(seccion, criterio, tipoCampo='texto_largo', ayuda=''){
    const requiereFecha = ['fecha','fecha_hora'].includes(tipoCampo) ? 1 : 0;
    return {
        orden:0,
        criterio,
        ayuda,
        seccion_formulario:seccion,
        tipo_campo_formulario:tipoCampo,
        tipo_respuesta: tipoCampo==='numero' ? 'valor_numerico' : 'cumple_no_cumple',
        tipo_pregunta_lms:'texto_libre',
        puntaje:0,
        retroalimentacion:'',
        opciones:[],
        obligatorio:1,
        requiere_fecha:requiereFecha
    };
}
function plantillaAnalisisEA(){
    const campo = campoFormularioEA;
    const selector = (seccion, criterio, opciones, ayuda='') => {
        const o = campo(seccion, criterio, 'selector', ayuda);
        o.tipo_pregunta_lms='texto_libre';
        o.opciones = opciones.map(x=>({texto:x,correcta:0}));
        return o;
    };
    return [
        campo('1. Datos Generales del Evento','Fecha y hora del evento','fecha_hora'),
        selector('1. Datos Generales del Evento','Establecimiento / dispositivo',['CESFAM Dr. Juan Damianovic','SAR Dr. Juan Damianovic','CECOSF Fortaleciendo Vidas','Posta de Salud Rural Agua Fresca','Otro']),
        campo('1. Datos Generales del Evento','Ubicación / unidad donde ocurrió','texto_corto'),
        campo('1. Datos Generales del Evento','Paciente involucrado','texto_corto','Registrar nombre, iniciales o identificación interna según protocolo local.'),
        selector('1. Datos Generales del Evento','¿El evento fue notificado a jefatura o referente de calidad?',['Sí','No','Pendiente']),
        campo('1. Datos Generales del Evento','Descripción breve del evento','texto_largo','Describe qué ocurrió, dónde, quiénes participaron y cuál fue el resultado inicial.'),
        selector('2. Clasificación inicial y notificación','Tipo de evento',['Evento adverso','Evento centinela','Incidente sin daño','Casi evento / cuasi falla','Otro']),
        selector('2. Clasificación inicial y notificación','Nivel de daño observado',['Sin daño','Leve','Moderado','Grave','Muerte','No determinado']),
        selector('2. Clasificación inicial y notificación','Probabilidad de recurrencia',['Baja','Media','Alta','No evaluada']),
        campo('2. Clasificación inicial y notificación','Medidas inmediatas adoptadas','texto_largo'),
        campo('3. Causas del Evento - Análisis de Causa Raíz: Los 5 Porqués','1. ¿Por qué ocurrió este evento?','texto_largo'),
        campo('3. Causas del Evento - Análisis de Causa Raíz: Los 5 Porqués','2. ¿Por qué ocurrió esta causa?','texto_largo'),
        campo('3. Causas del Evento - Análisis de Causa Raíz: Los 5 Porqués','3. ¿Por qué ocurrió esta causa?','texto_largo'),
        campo('3. Causas del Evento - Análisis de Causa Raíz: Los 5 Porqués','4. ¿Por qué ocurrió esta causa?','texto_largo'),
        campo('3. Causas del Evento - Análisis de Causa Raíz: Los 5 Porqués','5. ¿Por qué ocurrió esta causa?','texto_largo'),
        campo('4. Factores Contribuyentes','Factores Humanos','texto_largo'),
        campo('4. Factores Contribuyentes','Factores de Proceso','texto_largo'),
        campo('4. Factores Contribuyentes','Factores de Comunicación','texto_largo'),
        campo('4. Factores Contribuyentes','Factores de Infraestructura','texto_largo'),
        campo('4. Factores Contribuyentes','Otros Factores','texto_largo'),
        campo('5. Acciones Correctivas y Preventivas Propuestas','Acción Correctiva Inmediata','texto_largo'),
        campo('5. Acciones Correctivas y Preventivas Propuestas','Acción Preventiva Propuesta','texto_largo'),
        campo('5. Acciones Correctivas y Preventivas Propuestas','Responsable de implementación','texto_corto'),
        campo('5. Acciones Correctivas y Preventivas Propuestas','Plazo para Implementación','fecha'),
        campo('5. Acciones Correctivas y Preventivas Propuestas','Indicadores de Éxito','texto_largo'),
        campo('6. Seguimiento, Evaluación y Cierre','Fecha de Seguimiento','fecha'),
        campo('6. Seguimiento, Evaluación y Cierre','Resultado del Seguimiento','texto_largo'),
        campo('6. Seguimiento, Evaluación y Cierre','Observaciones Finales','texto_largo'),
        campo('6. Seguimiento, Evaluación y Cierre','Responsable del cierre','texto_corto'),
        campo('6. Seguimiento, Evaluación y Cierre','Firma digital de cierre','firma')
    ];
}
function cargarPlantillaAnalisisEA(modo='reemplazar'){
    const radioFormulario=document.querySelector('input[name="modalidad_pauta"][value="formulario"]');
    if(radioFormulario){
        radioFormulario.checked=true;
        document.querySelectorAll('.mode-card').forEach(c=>c.classList.remove('active'));
        radioFormulario.closest('.mode-card')?.classList.add('active');
        aplicarModoFormato();
    }
    const tipoInstrumento=document.getElementById('tipo_instrumento');
    if(tipoInstrumento) tipoInstrumento.value='formulario';
    const plantilla=plantillaAnalisisEA();
    if(modo==='agregar') preguntas.push(...plantilla);
    else { preguntas.splice(0,preguntas.length,...plantilla); }
    if(modo==='reemplazar' || !slidesIntro.length){ slidesIntro.splice(0,slidesIntro.length,...plantillaSlidesIntroEA()); renderSlides(); }
    resetPreguntaForm();
    renderPreg();
    Swal.fire('Formulario cargado','Se cargó la estructura del Análisis de Eventos Adversos y/o Eventos Centinelas, junto con una portada visual editable.','success');
}
function confirmarPlantillaEA(){
    if(!preguntas.length){ cargarPlantillaAnalisisEA('reemplazar'); return; }
    Swal.fire({
        title:'Cargar formulario de análisis',
        text:'Ya tienes preguntas o campos creados. ¿Quieres reemplazarlos o agregar esta plantilla al final?',
        icon:'question',
        showDenyButton:true,
        showCancelButton:true,
        confirmButtonText:'Reemplazar',
        denyButtonText:'Agregar al final',
        cancelButtonText:'Cancelar'
    }).then(r=>{ if(r.isConfirmed) cargarPlantillaAnalisisEA('reemplazar'); else if(r.isDenied) cargarPlantillaAnalisisEA('agregar'); });
}

document.querySelectorAll('.mode-card').forEach(c=>c.addEventListener('click',()=>{
    document.querySelectorAll('.mode-card').forEach(x=>x.classList.remove('active'));
    c.classList.add('active');
    const radio=c.querySelector('input'); if(radio) radio.checked=true;
    aplicarModoFormato();
}));
document.getElementById('btnMat')?.addEventListener('click',guardarMaterialActual);
document.getElementById('mat_tipo')?.addEventListener('change',actualizarModoMaterial);
document.getElementById('mat_archivo')?.addEventListener('change',actualizarContadorArchivos);
document.getElementById('btnMatReset')?.addEventListener('click',resetMaterialForm);
document.getElementById('btnSlide')?.addEventListener('click',guardarSlideActual);
document.getElementById('btnSlidePlantilla')?.addEventListener('click',confirmarSlidesSugeridasEA);
document.getElementById('btnSlideReset')?.addEventListener('click',resetSlideForm);
document.getElementById('btnOpcion')?.addEventListener('click',agregarOpcionDraft);
document.getElementById('op_texto')?.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();agregarOpcionDraft();}});
document.getElementById('btnVF')?.addEventListener('click',cargarVF);
document.getElementById('btnPregunta')?.addEventListener('click',guardarPreguntaActual);
document.getElementById('btnPlantillaEA')?.addEventListener('click',confirmarPlantillaEA);
document.getElementById('btnScrollPreviewForm')?.addEventListener('click',()=>document.getElementById('formularioPreviewAnchor')?.scrollIntoView({behavior:'smooth',block:'start'}));
document.getElementById('q_campo')?.addEventListener('change',sugerirCampoPorTipo);
document.querySelectorAll('[data-quick-field]').forEach(b=>b.addEventListener('click',()=>setCampoRapido(b.dataset.quickField||'texto_largo')));
document.getElementById('btnPreguntaReset')?.addEventListener('click',resetPreguntaForm);
document.getElementById('caracteristica_id')?.addEventListener('change',filtrarEstructuraPorCaracteristica);
document.getElementById('elemento_id')?.addEventListener('change',seleccionarPuntosPorElemento);
document.getElementById('punto_verificacion_id')?.addEventListener('change',actualizarPreviewEstructura);
document.getElementById('nombre')?.addEventListener('input',actualizarCodigoAutomatico);
document.getElementById('version')?.addEventListener('input',actualizarCodigoAutomatico);
document.querySelectorAll('.form-duplicar').forEach(f=>f.addEventListener('submit',e=>{
    e.preventDefault();
    const version=f.dataset.version || '2.0';
    const codigo=f.dataset.codigo || 'esta pauta';
    Swal.fire({
        title:'Duplicar pauta',
        html:'¿Deseas duplicar <strong>'+esc(codigo)+'</strong> como nueva versión <strong>'+esc(version)+'</strong>?<br><br><span class="text-danger fw-bold">Si eliges versión '+esc(version)+', la versión anterior quedará bloqueada y solo servirá como historial.</span><br><br>También puedes crear solo una copia independiente en borrador.',
        icon:'question',
        showDenyButton:true,
        showCancelButton:true,
        confirmButtonText:'Sí, versión '+version,
        denyButtonText:'No, solo copia',
        cancelButtonText:'Cancelar',
        confirmButtonColor:'#198754',
        denyButtonColor:'#0d6efd'
    }).then(r=>{
        if(r.isConfirmed){
            f.querySelector('input[name="duplicar_como_version"]').value='1';
            f.submit();
        } else if(r.isDenied){
            f.querySelector('input[name="duplicar_como_version"]').value='0';
            f.submit();
        }
    });
}));
document.querySelectorAll('.form-eliminar-asignacion').forEach(f=>f.addEventListener('submit',e=>{
    e.preventDefault();
    Swal.fire({
        title:'¿Eliminar esta asignación?',
        text:'La asignación quedará anulada para no perder auditoría. No se eliminará físicamente de la base de datos.',
        icon:'warning',
        showCancelButton:true,
        confirmButtonText:'Sí, eliminar',
        cancelButtonText:'Cancelar',
        confirmButtonColor:'#dc3545'
    }).then(r=>{if(r.isConfirmed)f.submit();});
}));
document.querySelectorAll('.form-eliminar-asignaciones-todas').forEach(f=>f.addEventListener('submit',e=>{
    e.preventDefault();
    Swal.fire({
        title:'¿Eliminar asignaciones abiertas?',
        text:'Se anularán las asignaciones pendientes, en proceso o vencidas. Las finalizadas se conservarán como historial.',
        icon:'warning',
        showCancelButton:true,
        confirmButtonText:'Sí, eliminar abiertas',
        cancelButtonText:'Cancelar',
        confirmButtonColor:'#dc3545'
    }).then(r=>{if(r.isConfirmed)f.submit();});
}));
document.querySelectorAll('.form-eliminar').forEach(f=>f.addEventListener('submit',e=>{e.preventDefault(); Swal.fire({title:'¿Enviar a papelera?',text:'No se eliminará definitivamente, podrá restaurarse desde la papelera.',icon:'warning',showCancelButton:true,confirmButtonText:'Sí, enviar',cancelButtonText:'Cancelar',confirmButtonColor:'#dc3545'}).then(r=>{if(r.isConfirmed)f.submit();});}));
filtrarEstructuraPorCaracteristica();
if(editMode && puntosSeleccionadosInicial.length){
    const pv=document.getElementById('punto_verificacion_id');
    const set=new Set(puntosSeleccionadosInicial.map(String));
    Array.from(pv?.options || []).forEach(o=>{
        if(set.has(String(o.value))){ o.hidden=false; o.selected=true; }
    });
} else if(!editMode){
    seleccionarPuntosPorElemento();
}
actualizarPreviewEstructura(); actualizarCodigoAutomatico(); actualizarModoMaterial(); aplicarModoFormato(); renderMat(); renderSlides(); renderPreg(); sync();
if(pautaBloqueada){
    document.querySelectorAll('#formPauta input, #formPauta select, #formPauta textarea, #formPauta button').forEach(el=>{
        if(el.type !== 'hidden' && el.name !== 'csrf_token') el.disabled=true;
    });
}
if(configPautaBloqueada){
    document.querySelectorAll('#formConfiguracionPauta input, #formConfiguracionPauta select, #formConfiguracionPauta textarea, #formConfiguracionPauta button').forEach(el=>{
        if(el.type !== 'hidden' && el.name !== 'csrf_token') el.disabled=true;
    });
}
if(editMode || newMode){setTimeout(()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPauta')).show(),250);}
if(configMode){setTimeout(()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('modalConfiguracionPauta')).show(),250);}
if(asigMode){setTimeout(()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAsignaciones')).show(),250);}
</script>
</body></html>
