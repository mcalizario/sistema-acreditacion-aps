<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/seguridad_sesion.php';

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

$nombreUsuario = trim((string)($_SESSION['nombre_cuenta'] ?? 'Usuario'));
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sistema de Acreditación APS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body{background:#f4f7fb;color:#0f172a}.hero-acred{background:linear-gradient(135deg,#0b2748,#175a8f);color:#fff;border-radius:24px;box-shadow:0 20px 45px rgba(15,23,42,.16)}
        .module-card{border:1px solid #e2e8f0;border-radius:18px;box-shadow:0 10px 28px rgba(15,23,42,.06);height:100%;transition:.2s;background:#fff}
        .module-card:hover{transform:translateY(-3px);box-shadow:0 18px 36px rgba(15,23,42,.11)}.module-icon{width:48px;height:48px;border-radius:15px;display:flex;align-items:center;justify-content:center;background:#e0f2fe;color:#075985;font-size:1.35rem}
    </style>
</head>
<body>
<?php include __DIR__ . '/navegacion.php'; ?>
<main class="container-fluid px-3 px-lg-4 pb-5">
    <section class="hero-acred p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-lg-8">
                <div class="text-warning fw-bold text-uppercase small mb-2">Proyecto de Título</div>
                <h1 class="display-6 fw-bold">Gestión y Seguimiento de Pautas de Acreditación</h1>
                <p class="lead mb-0 text-white-50">Bienvenido, <?= htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8') ?>. Seleccione una función para continuar.</p>
            </div>
            <div class="col-lg-4 text-lg-end"><i class="bi bi-shield-check display-1 text-warning"></i></div>
        </div>
    </section>
    <div class="row g-3">
        <?php
        $accesos = [
            ['AcreditacionDashboard.php','Dashboard','Indicadores, avances y brechas del proceso.','speedometer2'],
            ['AcreditacionPautas.php','Diseñar pautas','Creación, edición y asignación de pautas.','ui-checks-grid'],
            ['AcreditacionEvaluacion.php','Evaluación de cotejo','Aplicación y seguimiento de evaluaciones.','clipboard-data'],
            ['AcreditacionDocumentos.php','Evidencias','Carga y revisión de respaldos documentales.','folder2-open'],
            ['AcreditacionDocumentoDigital.php','Documentos digitales','Diseño, revisión, firma y PDF institucional.','file-earmark-richtext'],
            ['AcreditacionPlanes.php','Planes de mejora','Gestión de brechas, responsables y cierres.','tools'],
            ['AcreditacionAuditoria.php','Auditoría','Trazabilidad de las acciones realizadas.','clock-history'],
            ['AcreditacionReportes.php','Reportes','Resultados consolidados para la toma de decisiones.','file-earmark-bar-graph'],
        ];
        foreach ($accesos as [$url,$titulo,$descripcion,$icono]):
        ?>
            <div class="col-md-6 col-xl-3">
                <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
                    <article class="module-card p-3 p-lg-4">
                        <div class="module-icon mb-3"><i class="bi bi-<?= htmlspecialchars($icono, ENT_QUOTES, 'UTF-8') ?>"></i></div>
                        <h2 class="h5 fw-bold"><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="text-muted small mb-0"><?= htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') ?></p>
                    </article>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

