<?php

session_start();
// Si el usuario no es admin, lo expulsamos al catálogo o al cotizador
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header('Location: index.php');
    exit;
}
if (!isset($_SESSION['id_usuario'])) {
    header('Location: login.php');
    exit;
}
require_once 'config/conexion.php';

// Consulta SQL avanzada con JOIN, GROUP BY e IVA 13%
$sql_metricas = "
    SELECT 
        p.nombre AS producto,
        c.nombre AS categoria,
        SUM(dt.cantidad) AS total_vendido,
        SUM(dt.subtotal) AS ingreso_neto,
        SUM(dt.subtotal * 0.13) AS iva_generado,
        SUM(dt.subtotal * 1.13) AS ingreso_total_con_iva
    FROM detalle_cotizacion dt
    INNER JOIN productos p ON dt.id_producto = p.id_producto
    LEFT JOIN categorias c ON p.id_categoria = c.id_categoria
    GROUP BY p.id_producto, p.nombre, c.nombre
    ORDER BY total_vendido DESC
";

$stmt = $pdo->query($sql_metricas);
$metricas = $stmt->fetchAll();

// Totales generales
$sql_totales = "
    SELECT 
        COUNT(id_cotizacion) AS total_cotizaciones,
        SUM(subtotal) AS suma_subtotal,
        SUM(iva) AS suma_iva,
        SUM(total) AS suma_total
    FROM cotizaciones
";
$totales = $pdo->query($sql_totales)->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reportes Analíticos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="bi bi-shop"></i> Sistema de Tienda</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="index.php">Catálogo</a>
                <a class="nav-link" href="cotizador.php">Cotizador</a>
                <a class="nav-link active" href="reporte_metricas.php">Reportes</a>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <h2>Reportes Analíticos y Métricas</h2>

        <!-- Tarjetas de resumen -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card text-white bg-primary shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title">Total Cotizaciones</h5>
                        <h3><?= $totales['total_cotizaciones'] ?? 0 ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-success shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title">Ingresos Netos</h5>
                        <h3>$<?= number_format($totales['suma_subtotal'] ?? 0, 2) ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-dark shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title">Total con IVA (13%)</h5>
                        <h3>$<?= number_format($totales['suma_total'] ?? 0, 2) ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-secondary text-white">
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Producto</th>
                                <th>Categoría</th>
                                <th>Unidades Vendidas</th>
                                <th>Subtotal Neto</th>
                                <th>IVA (13%)</th>
                                <th>Total con IVA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($metricas)): ?>
                                <tr>
                                    <td colspan="6" class="text-center">No hay registros de ventas/cotizaciones aún.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($metricas as $m): ?>
                                <tr>
                                    <td><?= htmlspecialchars($m['producto']) ?></td>
                                    <td><?= htmlspecialchars($m['categoria'] ?? 'Sin categoría') ?></td>
                                    <td><span class="badge bg-info text-dark"><?= $m['total_vendido'] ?></span></td>
                                    <td>$<?= number_format($m['ingreso_neto'], 2) ?></td>
                                    <td>$<?= number_format($m['iva_generado'], 2) ?></td>
                                    <td class="fw-bold">$<?= number_format($m['ingreso_total_con_iva'], 2) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
