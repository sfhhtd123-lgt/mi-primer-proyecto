<?php
session_start();
if (!isset($_SESSION['id_usuario'])) {
    header('Location: login.php');
    exit;
}
require_once 'config/conexion.php';

$busqueda = trim($_GET['buscar'] ?? '');

if ($busqueda !== '') {
    $stmt = $pdo->prepare("
        SELECT * FROM cotizaciones
        WHERE cliente LIKE ? OR CAST(id_cotizacion AS CHAR) LIKE ?
        ORDER BY id_cotizacion DESC
    ");
    $like = "%{$busqueda}%";
    $stmt->execute([$like, $like]);
} else {
    $stmt = $pdo->query("SELECT * FROM cotizaciones ORDER BY id_cotizacion DESC");
}

$cotizaciones = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial de Cotizaciones</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="bi bi-shop"></i> Sistema de Tienda</a>
            <div class="navbar-nav ms-auto align-items-center">
                <a class="nav-link" href="index.php">Catálogo</a>
                <a class="nav-link" href="cotizador.php">Cotizador</a>
                <a class="nav-link active" href="historial_cotizaciones.php">Historial</a>
                <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin'): ?>
                    <a class="nav-link" href="reporte_metricas.php">Reportes</a>
                <?php endif; ?>
                <span class="navbar-text text-light ms-3 me-2">Hola, <?= htmlspecialchars($_SESSION['nombre'] ?? '') ?></span>
                <a class="btn btn-outline-light btn-sm" href="logout.php"><i class="bi bi-box-arrow-right"></i> Salir</a>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h2 class="mb-0">Historial de Cotizaciones</h2>
                <p class="text-muted mb-0">Consulta y reimprime comprobantes registrados</p>
            </div>
            <a href="cotizador.php" class="btn btn-success">
                <i class="bi bi-plus-circle"></i> Nueva Cotización
            </a>
        </div>

        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="buscar" class="form-control" placeholder="Buscar por cliente o N.º de cotización..." value="<?= htmlspecialchars($busqueda) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Buscar</button>
                <?php if ($busqueda !== ''): ?>
                    <a href="historial_cotizaciones.php" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card shadow-sm">
            <div class="card-body table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>N.º</th>
                            <th>Cliente</th>
                            <?php if (!empty($cotizaciones) && isset($cotizaciones[0]['fecha'])): ?>
                                <th>Fecha</th>
                            <?php endif; ?>
                            <th class="text-end">Subtotal</th>
                            <th class="text-end">IVA (13%)</th>
                            <th class="text-end">Total</th>
                            <th class="text-center" style="width: 170px;">Comprobante</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($cotizaciones)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No hay cotizaciones registradas.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($cotizaciones as $c): ?>
                                <tr>
                                    <td>#<?= (int)$c['id_cotizacion'] ?></td>
                                    <td><?= htmlspecialchars($c['cliente']) ?></td>
                                    <?php if (isset($c['fecha'])): ?>
                                        <td><?= htmlspecialchars($c['fecha']) ?></td>
                                    <?php endif; ?>
                                    <td class="text-end">$<?= number_format((float)$c['subtotal'], 2) ?></td>
                                    <td class="text-end">$<?= number_format((float)$c['iva'], 2) ?></td>
                                    <td class="text-end fw-bold">$<?= number_format((float)$c['total'], 2) ?></td>
                                    <td class="text-center">
                                        <a href="factura.php?id=<?= (int)$c['id_cotizacion'] ?>" target="_blank" class="btn btn-sm btn-primary">
                                            <i class="bi bi-printer"></i> Ver / Imprimir
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>