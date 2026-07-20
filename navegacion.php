<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/seguridad_sesion.php';

$navPaginaActual = basename($_SERVER['PHP_SELF'] ?? '');
$navRol = (int)($_SESSION['tipos_roles'] ?? ($_SESSION['roles'][0] ?? 0));
$navEsAdmin = $navRol === 1;
$navNombre = trim((string)($_SESSION['nombre_cuenta'] ?? 'Usuario'));

$navPermisos = $_SESSION['menu_permissions']['Acreditación']
    ?? $_SESSION['menu_permissions']['Acreditacion']
    ?? [];

if (!is_array($navPermisos)) {
    $navPermisos = [];
}

$navTiene = static function (array $acciones) use ($navEsAdmin, $navPermisos): bool {
    if ($navEsAdmin) {
        return true;
    }

    foreach ($acciones as $accion) {
        if (in_array($accion, $navPermisos, true)) {
            return true;
        }
    }

    return false;
};

$navOpciones = [
    ['AcreditacionDashboard.php', 'Dashboard', 'speedometer2', []],
    ['AcreditacionPautas.php', 'Diseñar pautas', 'ui-checks-grid', ['Pautas de Observación', 'Ver Diseñador Pautas', 'Diseñar Pautas Observación', 'Gestionar Pautas Observación']],
    ['AcreditacionMisPautas.php', 'Mis pautas', 'person-check', []],
    ['AcreditacionPautasAplicadas.php', 'Pautas aplicadas', 'clipboard2-check', ['Pautas Aplicadas', 'Ver Pautas Aplicadas', 'Ver Aplicaciones Pautas', 'Aplicar Pautas']],
    ['AcreditacionConsolidadoPautas.php', 'Consolidado', 'bar-chart-line', ['Consolidado Pautas', 'Ver Consolidado Pautas', 'Pautas de Observación']],
    ['AcreditacionEstructura.php', 'Estructura', 'diagram-3', ['Pautas', 'Estructura']],
    ['AcreditacionEvaluacion.php', 'Evaluación de cotejo', 'clipboard-data', ['Evaluación', 'Crear Evaluación', 'Editar Resultado']],
    ['AcreditacionAplicabilidad.php', 'Aplicabilidad', 'buildings', ['Ver Aplicabilidad', 'Editar Aplicabilidad']],
    ['AcreditacionEvidenciaCelda.php', 'Evidencia por celda', 'paperclip', ['Evidencias', 'Subir Evidencia']],
    ['AcreditacionDocumentoDigital.php', 'Documentos digitales', 'file-earmark-richtext', ['Documentos Digitales', 'Ver Documentos Digitales', 'Gestionar Documentos Digitales']],
    ['AcreditacionDocumentos.php', 'Evidencias', 'folder2-open', ['Evidencias', 'Subir Evidencia']],
    ['AcreditacionPlanes.php', 'Planes de mejora', 'tools', ['Planes de Mejora', 'Crear Plan de Mejora']],
    ['AcreditacionAuditoria.php', 'Auditoría', 'clock-history', ['Auditoría', 'Restaurar Auditoría']],
    ['AcreditacionNotificaciones.php', 'Notificaciones', 'bell', ['Notificaciones', 'Ver Alertas']],
    ['AcreditacionReportes.php', 'Reportes', 'file-earmark-bar-graph', ['Reportes', 'Dashboard', 'Ver Consolidado Pautas']],
];
?>
<style>
    .acred-navbar{background:#0b2748;border-bottom:3px solid #f4c430;box-shadow:0 8px 24px rgba(15,23,42,.16);position:sticky;top:0;z-index:1040}
    .acred-navbar .navbar-brand,.acred-navbar .nav-link{color:#fff}
    .acred-navbar .nav-link:hover,.acred-navbar .nav-link:focus{color:#f4c430}
    .acred-logo{height:34px;width:auto;background:#fff;border-radius:8px;padding:3px}
    .acred-offcanvas{background:#0b2748;color:#fff}
    .acred-menu-link{display:flex;align-items:center;gap:.65rem;color:#dbeafe;text-decoration:none;padding:.7rem .8rem;border-radius:12px;margin-bottom:.25rem}
    .acred-menu-link:hover,.acred-menu-link.active{background:#174b7a;color:#fff}
    .acred-menu-link.active{box-shadow:inset 3px 0 0 #f4c430}
</style>
<nav class="navbar navbar-expand-lg acred-navbar mb-3" data-bs-theme="dark">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="AcreditacionDashboard.php">
            <img src="img/LogoCorp.png" class="acred-logo" alt="Logo institucional">
            <span>Acreditación APS</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#acredMenu" aria-controls="acredMenu" aria-label="Abrir navegación">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="d-none d-lg-flex align-items-center gap-3 ms-auto text-white small">
            <span><i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($navNombre, ENT_QUOTES, 'UTF-8') ?></span>
            <a class="btn btn-outline-light btn-sm rounded-3" href="logout.php"><i class="bi bi-box-arrow-right me-1"></i>Salir</a>
        </div>
    </div>
</nav>

<div class="offcanvas offcanvas-start acred-offcanvas" tabindex="-1" id="acredMenu" aria-labelledby="acredMenuLabel">
    <div class="offcanvas-header border-bottom border-light border-opacity-25">
        <h2 class="offcanvas-title h5 mb-0" id="acredMenuLabel">Sistema de Acreditación</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body">
        <a class="acred-menu-link <?= $navPaginaActual === 'AcreditacionDashboard.php' ? 'active' : '' ?>" href="AcreditacionDashboard.php"><i class="bi bi-house-door"></i>Inicio</a>
        <?php foreach ($navOpciones as [$archivo, $titulo, $icono, $acciones]): ?>
            <?php if ($acciones === [] || $navTiene($acciones)): ?>
                <a class="acred-menu-link <?= $navPaginaActual === $archivo ? 'active' : '' ?>" href="<?= htmlspecialchars($archivo, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-<?= htmlspecialchars($icono, ENT_QUOTES, 'UTF-8') ?>"></i>
                    <?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
        <hr class="border-light border-opacity-25">
        <div class="small text-white-50 mb-2">Sesión: <?= htmlspecialchars($navNombre, ENT_QUOTES, 'UTF-8') ?></div>
        <a class="btn btn-outline-light w-100 rounded-3" href="logout.php"><i class="bi bi-box-arrow-right me-1"></i>Cerrar sesión</a>
    </div>
</div>
