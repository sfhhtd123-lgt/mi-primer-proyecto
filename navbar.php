<?php
$pagina_actual = basename($_SERVER['PHP_SELF'] ?? '');
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">
            <i class="bi bi-shop"></i> Sistema de Tienda
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menuPrincipal">
            <div class="navbar-nav ms-auto align-items-lg-center gap-1">
                <a class="nav-link <?= $pagina_actual === 'index.php' ? 'active' : '' ?>" href="index.php">Catálogo</a>
                <a class="nav-link <?= $pagina_actual === 'cotizador.php' ? 'active' : '' ?>" href="cotizador.php">Cotizador</a>
                <a class="nav-link <?= $pagina_actual === 'contactos.php' ? 'active' : '' ?>" href="contactos.php">Contactos</a>
                <a class="nav-link <?= $pagina_actual === 'historial_cotizaciones.php' ? 'active' : '' ?>" href="historial_cotizaciones.php">Historial</a>
                <?php if (es_admin()): ?>
                    <a class="nav-link <?= $pagina_actual === 'inventario.php' ? 'active' : '' ?>" href="inventario.php">Inventario</a>
                    <a class="nav-link <?= $pagina_actual === 'reporte_metricas.php' ? 'active' : '' ?>" href="reporte_metricas.php">Reportes</a>
                <?php endif; ?>
                <span class="navbar-text text-light ms-lg-3 me-2">
                    Hola, <?= e($_SESSION['nombre'] ?? 'Usuario') ?>
                </span>
                <a class="btn btn-outline-light btn-sm" href="logout.php">
                    <i class="bi bi-box-arrow-right"></i> Salir
                </a>
            </div>
        </div>
    </div>
</nav>