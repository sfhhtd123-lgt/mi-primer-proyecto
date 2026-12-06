<?php
session_start();
require_once 'config/conexion.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    die("ID de factura o cotización no válido.");
}

// Consultar encabezado de la cotización / venta
$stmt = $pdo->prepare("SELECT * FROM cotizaciones WHERE id_cotizacion = ?");
$stmt->execute([$id]);
$cotizacion = $stmt->fetch();

if (!$cotizacion) {
    die("Registro no encontrado.");
}

// Consultar detalle de productos
$stmtDetalle = $pdo->prepare("
    SELECT d.*, p.codigo, p.nombre
    FROM detalle_cotizacion d
    INNER JOIN productos p ON d.id_producto = p.id_producto
    WHERE d.id_cotizacion = ?
");
$stmtDetalle->execute([$id]);
$detalles = $stmtDetalle->fetchAll();

// Cálculo de totales (IVA 13%)
$subtotal = 0;
foreach ($detalles as $item) {
    $subtotal += ($item['cantidad'] * $item['precio_unitario']);
}
$iva = $subtotal * 0.13;
$total = $subtotal + $iva;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Factura / Comprobante #<?= htmlspecialchars($cotizacion['id_cotizacion']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .factura-box {
            max-width: 800px;
            margin: 30px auto;
            background: #fff;
            padding: 30px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
        }
        @media print {
            body {
                background-color: #fff;
            }
            .factura-box {
                margin: 0;
                padding: 10px;
                border: none;
                box-shadow: none;
                max-width: 100%;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="factura-box shadow-sm">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <a href="cotizador.php" class="btn btn-secondary btn-sm">Volver</a>
            <button type="button" class="btn btn-primary btn-sm" onclick="window.print();">Imprimir Factura</button>
        </div>

        <div class="row border-bottom pb-3 mb-4">
            <div class="col-6">
                <h4 class="fw-bold mb-1">Sistema de Tienda</h4>
                <p class="text-muted mb-0">Comprobante de Compra / Cotización</p>
            </div>
            <div class="col-6 text-end">
                <h5 class="mb-1">N.º <?= htmlspecialchars($cotizacion['id_cotizacion']) ?></h5>
                <p class="text-muted mb-0">Fecha: <?= htmlspecialchars($cotizacion['fecha'] ?? date('Y-m-d')) ?></p>
            </div>
        </div>

        <div class="mb-4">
            <strong>Cliente:</strong> <?= htmlspecialchars($cotizacion['cliente'] ?? 'Consumidor Final') ?>
        </div>

        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Código</th>
                    <th>Producto</th>
                    <th class="text-end">Cant.</th>
                    <th class="text-end">Precio Unit.</th>
                    <th class="text-end">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $d): ?>
                    <?php $lineaSubtotal = $d['cantidad'] * $d['precio_unitario']; ?>
                    <tr>
                        <td><?= htmlspecialchars($d['codigo']) ?></td>
                        <td><?= htmlspecialchars($d['nombre']) ?></td>
                        <td class="text-end"><?= (int)$d['cantidad'] ?></td>
                        <td class="text-end">$<?= number_format($d['precio_unitario'], 2) ?></td>
                        <td class="text-end">$<?= number_format($lineaSubtotal, 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="row justify-content-end mt-4">
            <div class="col-md-5">
                <table class="table table-sm">
                    <tr>
                        <th>Subtotal:</th>
                        <td class="text-end">$<?= number_format($subtotal, 2) ?></td>
                    </tr>
                    <tr>
                        <th>IVA (13%):</th>
                        <td class="text-end">$<?= number_format($iva, 2) ?></td>
                    </tr>
                    <tr class="table-dark">
                        <th>Total a Pagar:</th>
                        <td class="text-end fw-bold">$<?= number_format($total, 2) ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</body>
</html>