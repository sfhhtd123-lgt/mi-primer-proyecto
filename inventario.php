<?php
require_once 'includes/seguridad.php';
exigir_admin();
require_once 'config/conexion.php';

$mensaje = '';
$error = '';
$productos = [];
$movimientos = [];
$alertas_bajo_stock = [];

$id_producto_sel = (int)($_POST['id_producto'] ?? 0);
$tipo_sel = $_POST['tipo'] ?? 'entrada';
$cantidad_sel = (int)($_POST['cantidad'] ?? 1);
$motivo_sel = trim($_POST['motivo'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $tipo = in_array($tipo_sel, ['entrada', 'salida'], true) ? $tipo_sel : 'entrada';

    if ($id_producto_sel <= 0) {
        $error = 'Debes seleccionar un producto.';
    } elseif ($cantidad_sel <= 0) {
        $error = 'La cantidad debe ser mayor a cero.';
    } elseif ($motivo_sel === '') {
        $error = 'El motivo del movimiento es obligatorio.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmtProd = $pdo->prepare("SELECT id_producto, codigo, nombre, stock, stock_minimo FROM productos WHERE id_producto = ? FOR UPDATE");
            $stmtProd->execute([$id_producto_sel]);
            $prod = $stmtProd->fetch();

            if (!$prod) {
                throw new Exception('El producto seleccionado no existe.');
            }

            $stockActual = (int)$prod['stock'];

            if ($tipo === 'salida' && $cantidad_sel > $stockActual) {
                throw new Exception("No hay suficiente stock para la salida. Disponible: {$stockActual}, solicitado: {$cantidad_sel}.");
            }

            $nuevoStock = ($tipo === 'entrada')
                ? ($stockActual + $cantidad_sel)
                : ($stockActual - $cantidad_sel);

            $stmtUpd = $pdo->prepare("UPDATE productos SET stock = ? WHERE id_producto = ?");
            $stmtUpd->execute([$nuevoStock, $id_producto_sel]);

            $id_usuario = (int)$_SESSION['id_usuario'];
            $stmtMov = $pdo->prepare("INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad, motivo)
                                     VALUES (?, ?, ?, ?, ?)");
            $stmtMov->execute([$id_producto_sel, $id_usuario, $tipo, $cantidad_sel, $motivo_sel]);

            $pdo->commit();

            $mensaje = "Movimiento de {$tipo} registrado correctamente. Nuevo stock de {$prod['codigo']} ({$prod['nombre']}): {$nuevoStock}.";
            $id_producto_sel = 0;
            $cantidad_sel = 1;
            $motivo_sel = '';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }
}

try {
    $productos = $pdo->query("SELECT id_producto, codigo, nombre, stock, stock_minimo, activo
                              FROM productos
                              ORDER BY nombre ASC")->fetchAll();

    foreach ($productos as $p) {
        if ((int)$p['activo'] === 1 && (int)$p['stock'] <= (int)$p['stock_minimo']) {
            $alertas_bajo_stock[] = $p;
        }
    }

    $movimientos = $pdo->query("SELECT m.id_movimiento, m.tipo, m.cantidad, m.motivo, m.fecha,
                                       p.codigo, p.nombre AS producto,
                                       u.nombre AS usuario
                                FROM movimientos_inventario m
                                INNER JOIN productos p ON m.id_producto = p.id_producto
                                INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
                                ORDER BY m.id_movimiento DESC
                                LIMIT 30")->fetchAll();
} catch (Throwable $e) {
    if ($error === '') {
        $error = 'No se pudo cargar la información de inventario.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Movimientos de Inventario</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h2 class="mb-0">Movimientos de Inventario</h2>
                <p class="text-muted mb-0">Registro de entradas y salidas con control de stock mínimo</p>
            </div>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Volver al catálogo
            </a>
        </div>

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-success"><?= e($mensaje) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($alertas_bajo_stock)): ?>
            <div class="alert alert-warning shadow-sm">
                <div class="fw-bold mb-1">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Productos en o por debajo del stock mínimo (<?= count($alertas_bajo_stock) ?>):
                </div>
                <ul class="mb-0 small">
                    <?php foreach ($alertas_bajo_stock as $alerta): ?>
                        <li>
                            <strong><?= e($alerta['codigo']) ?> - <?= e($alerta['nombre']) ?></strong>:
                            Stock <strong><?= (int)$alerta['stock'] ?></strong> / Mínimo <strong><?= (int)$alerta['stock_minimo'] ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" class="card shadow-sm p-4 mb-4">
            <?= csrf_campo() ?>
            <h5 class="mb-3">Registrar Movimiento</h5>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold">Producto</label>
                    <select name="id_producto" class="form-select" required>
                        <option value="">Seleccione un producto...</option>
                        <?php foreach ($productos as $prod): ?>
                            <option value="<?= (int)$prod['id_producto'] ?>" <?= $id_producto_sel === (int)$prod['id_producto'] ? 'selected' : '' ?>>
                                <?= e($prod['codigo']) ?> - <?= e($prod['nombre']) ?> (Stock: <?= (int)$prod['stock'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Tipo</label>
                    <select name="tipo" class="form-select">
                        <option value="entrada" <?= $tipo_sel === 'entrada' ? 'selected' : '' ?>>Entrada</option>
                        <option value="salida" <?= $tipo_sel === 'salida' ? 'selected' : '' ?>>Salida</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Cantidad</label>
                    <input type="number" name="cantidad" class="form-control" min="1" required value="<?= (int)$cantidad_sel ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">Motivo</label>
                    <input type="text" name="motivo" class="form-control" required value="<?= e($motivo_sel) ?>" placeholder="Ej. Compra a proveedor / Merma">
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2-circle"></i> Guardar Movimiento
                </button>
            </div>
        </form>

        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white">
                <strong>Historial de Movimientos (últimos 30)</strong>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Fecha</th>
                            <th>Producto</th>
                            <th class="text-center">Tipo</th>
                            <th class="text-center">Cantidad</th>
                            <th>Motivo</th>
                            <th>Responsable</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimientos)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Aún no hay movimientos registrados.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimientos as $mov): ?>
                                <tr>
                                    <td><?= e($mov['fecha']) ?></td>
                                    <td><strong><?= e($mov['codigo']) ?></strong> - <?= e($mov['producto']) ?></td>
                                    <td class="text-center">
                                        <?php if ($mov['tipo'] === 'entrada'): ?>
                                            <span class="badge bg-success">Entrada</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Salida</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center fw-bold"><?= (int)$mov['cantidad'] ?></td>
                                    <td><?= e($mov['motivo']) ?></td>
                                    <td><?= e($mov['usuario']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>