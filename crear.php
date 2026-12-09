<?php
require_once 'includes/seguridad.php';
exigir_admin();
require_once 'config/conexion.php';

$error = '';
$categorias = [];

try {
    $categorias = $pdo->query("SELECT id_categoria, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();
} catch (Throwable $e) {
    $error = 'No se pudieron cargar las categorías.';
}

$codigo = trim($_POST['codigo'] ?? '');
$nombre = trim($_POST['nombre'] ?? '');
$id_categoria = (int)($_POST['id_categoria'] ?? 0);
$precio = (float)($_POST['precio'] ?? 0);
$stock = (int)($_POST['stock'] ?? 0);
$stock_minimo = (int)($_POST['stock_minimo'] ?? 5);
$activo = isset($_POST['activo']) ? 1 : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    if ($codigo === '' || $nombre === '') {
        $error = 'El código y el nombre del producto son obligatorios.';
    } elseif ($precio < 0) {
        $error = 'El precio no puede ser negativo.';
    } elseif ($stock < 0 || $stock_minimo < 0) {
        $error = 'El stock y el stock mínimo no pueden ser negativos.';
    } else {
        try {
            $catVal = $id_categoria > 0 ? $id_categoria : null;
            $stmt = $pdo->prepare("INSERT INTO productos (codigo, nombre, id_categoria, precio, stock, stock_minimo, activo)
                                   VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$codigo, $nombre, $catVal, $precio, $stock, $stock_minimo, $activo]);

            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'Ya existe un producto registrado con ese código.';
            } else {
                $error = 'No se pudo guardar el producto.';
            }
        } catch (Throwable $e) {
            $error = 'Ocurrió un error al registrar el producto.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nuevo Producto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4" style="max-width: 720px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="mb-0">Nuevo Producto</h2>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Volver al catálogo
            </a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="card shadow-sm p-4">
            <?= csrf_campo() ?>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold">Código</label>
                    <input type="text" name="codigo" class="form-control" required value="<?= e($codigo) ?>" placeholder="Ej. BEB-005">
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-bold">Nombre del producto</label>
                    <input type="text" name="nombre" class="form-control" required value="<?= e($nombre) ?>" placeholder="Ej. Soda de Naranja 2L">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Categoría</label>
                    <select name="id_categoria" class="form-select">
                        <option value="0">Sin categoría</option>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?= (int)$cat['id_categoria'] ?>" <?= $id_categoria === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
                                <?= e($cat['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Precio unitario ($)</label>
                    <input type="number" step="0.01" min="0" name="precio" class="form-control" required value="<?= e((string)$precio) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Stock inicial</label>
                    <input type="number" min="0" name="stock" class="form-control" required value="<?= (int)$stock ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Stock mínimo (alerta)</label>
                    <input type="number" min="0" name="stock_minimo" class="form-control" required value="<?= (int)$stock_minimo ?>">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="activo" id="activo" <?= $activo === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activo">Producto activo en el catálogo</label>
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="index.php" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Guardar Producto</button>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
