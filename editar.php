<?php
require_once 'includes/seguridad.php';
exigir_admin();
require_once 'config/conexion.php';

$id = (int)($_GET['id'] ?? $_POST['id_producto'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$error = '';
$categorias = [];
$producto = null;

try {
    $categorias = $pdo->query("SELECT id_categoria, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();

    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id_producto = ?");
    $stmt->execute([$id]);
    $producto = $stmt->fetch();

    if (!$producto) {
        header('Location: index.php');
        exit;
    }
} catch (Throwable $e) {
    $error = 'No se pudo cargar la información del producto.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $producto) {
    verificar_csrf();

    $codigo = trim($_POST['codigo'] ?? '');
    $nombre = trim($_POST['nombre'] ?? '');
    $id_categoria = (int)($_POST['id_categoria'] ?? 0);
    $precio = (float)($_POST['precio'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $stock_minimo = (int)($_POST['stock_minimo'] ?? 5);
    $activo = isset($_POST['activo']) ? 1 : 0;

    if ($codigo === '' || $nombre === '') {
        $error = 'El código y el nombre del producto son obligatorios.';
    } elseif ($precio < 0) {
        $error = 'El precio no puede ser negativo.';
    } elseif ($stock < 0 || $stock_minimo < 0) {
        $error = 'El stock y el stock mínimo no pueden ser negativos.';
    } else {
        try {
            $catVal = $id_categoria > 0 ? $id_categoria : null;
            $stmtUpd = $pdo->prepare("UPDATE productos
                                      SET codigo = ?, nombre = ?, id_categoria = ?, precio = ?, stock = ?, stock_minimo = ?, activo = ?
                                      WHERE id_producto = ?");
            $stmtUpd->execute([$codigo, $nombre, $catVal, $precio, $stock, $stock_minimo, $activo, $id]);

            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'Ese código ya pertenece a otro producto.';
            } else {
                $error = 'No se pudieron guardar los cambios.';
            }
        } catch (Throwable $e) {
            $error = 'Ocurrió un error al actualizar el producto.';
        }
    }

    $producto['codigo'] = $codigo;
    $producto['nombre'] = $nombre;
    $producto['id_categoria'] = $id_categoria;
    $producto['precio'] = $precio;
    $producto['stock'] = $stock;
    $producto['stock_minimo'] = $stock_minimo;
    $producto['activo'] = $activo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Producto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4" style="max-width: 720px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="mb-0">Editar Producto</h2>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Volver al catálogo
            </a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($producto): ?>
        <form method="POST" class="card shadow-sm p-4">
            <?= csrf_campo() ?>
            <input type="hidden" name="id_producto" value="<?= (int)$producto['id_producto'] ?>">

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold">Código</label>
                    <input type="text" name="codigo" class="form-control" required value="<?= e($producto['codigo']) ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-bold">Nombre del producto</label>
                    <input type="text" name="nombre" class="form-control" required value="<?= e($producto['nombre']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Categoría</label>
                    <select name="id_categoria" class="form-select">
                        <option value="0">Sin categoría</option>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?= (int)$cat['id_categoria'] ?>" <?= (int)$producto['id_categoria'] === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
                                <?= e($cat['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Precio unitario ($)</label>
                    <input type="number" step="0.01" min="0" name="precio" class="form-control" required value="<?= e((string)$producto['precio']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Stock actual</label>
                    <input type="number" min="0" name="stock" class="form-control" required value="<?= (int)$producto['stock'] ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Stock mínimo (alerta)</label>
                    <input type="number" min="0" name="stock_minimo" class="form-control" required value="<?= (int)$producto['stock_minimo'] ?>">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="activo" id="activo" <?= (int)$producto['activo'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activo">Producto activo en el catálogo</label>
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="index.php" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Actualizar Producto</button>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
