<?php
require_once 'includes/seguridad.php';
exigir_login();
require_once 'config/conexion.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: historial_cotizaciones.php');
    exit;
}

$cotizacion = null;
$detalles = [];
$error = '';

try {
    $stmt = $pdo->prepare("SELECT * FROM cotizaciones WHERE id_cotizacion = ?");
    $stmt->execute([$id]);
    $cotizacion = $stmt->fetch();

    if (!$cotizacion) {
        header('Location: historial_cotizaciones.php');
        exit;
    }

    $stmtDet = $pdo->prepare("SELECT d.cantidad, d.precio_unitario, d.subtotal,
                                     p.codigo, p.nombre
                              FROM detalle_cotizacion d
                              INNER JOIN productos p ON d.id_producto = p.id_producto
                              WHERE d.id_cotizacion = ?");
    $stmtDet->execute([$id]);
    $detalles = $stmtDet->fetchAll();
} catch (Throwable $e) {
    $error = 'No se pudo cargar la factura.';
}

$descuento = (float)($cotizacion['descuento'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factura #<?= (int)$id ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: #fff !important;
            }
            .card {
                box-shadow: none !important;
                border: none !important;
            }
        }
    </style>
</head>
<body class="bg-light">
    <div class="container my-4" style="max-width: 820px;">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <a href="historial_cotizaciones.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Volver al historial
            </a>
            <button type="button" onclick="window.print();" class="btn btn-dark btn-sm">
                <i class="bi bi-printer"></i> Imprimir / Guardar PDF
            </button>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif ($cotizacion): ?>
            <div class="card shadow-sm p-4">
                <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                    <div>
                        <h3 class="mb-1">Comprobante de Cotización / Venta</h3>
                        <div class="text-muted small">Sistema de Tienda · PyME El Salvador</div>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold fs-5">N.º <?= str_pad((string)$cotizacion['id_cotizacion'], 5, '0', STR_PAD_LEFT) ?></div>
                        <div class="text-muted small">Fecha: <?= e($cotizacion['fecha']) ?></div>
                    </div>
                </div>

                <div class="mb-4">
                    <strong>Cliente:</strong> <?= e($cotizacion['cliente']) ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-end">Precio Unit.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detalles as $d): ?>
                                <tr>
                                    <td><?= e($d['codigo']) ?></td>
                                    <td><?= e($d['nombre']) ?></td>
                                    <td class="text-center"><?= (int)$d['cantidad'] ?></td>
                                    <td class="text-end">$<?= number_format((float)$d['precio_unitario'], 2) ?></td>
                                    <td class="text-end">$<?= number_format((float)$d['subtotal'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row justify-content-end mt-2">
                    <div class="col-sm-6 col-md-5">
                        <table class="table table-sm mb-0">
                            <tr>
                                <th>Subtotal:</th>
                                <td class="text-end">$<?= number_format((float)$cotizacion['subtotal'], 2) ?></td>
                            </tr>
                            <?php if ($descuento > 0): ?>
                                <tr>
                                    <th>Descuento por volumen:</th>
                                    <td class="text-end text-success">-$<?= number_format($descuento, 2) ?></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <th>IVA (13%):</th>
                                <td class="text-end">$<?= number_format((float)$cotizacion['iva'], 2) ?></td>
                            </tr>
                            <tr class="table-dark">
                                <th>Total a pagar:</th>
                                <td class="text-end fw-bold">$<?= number_format((float)$cotizacion['total'], 2) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
