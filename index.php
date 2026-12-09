<?php
require_once 'includes/seguridad.php';
exigir_login();
require_once 'config/conexion.php';

$busqueda = trim($_GET['buscar'] ?? '');
$id_categoria = (int)($_GET['categoria'] ?? 0);

$productos = [];
$categorias = [];
$alertas_bajo_stock = [];
$error = '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

try {
    $categorias = $pdo->query("SELECT id_categoria, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();

    $sql = "SELECT p.id_producto, p.codigo, p.nombre, p.id_categoria, p.precio, p.stock, p.stock_minimo, p.activo,
                   c.nombre AS categoria
            FROM productos p
            LEFT JOIN categorias c ON p.id_categoria = c.id_categoria
            WHERE 1=1";
    $params = [];

    if ($busqueda !== '') {
        $sql .= " AND (p.codigo LIKE ? OR p.nombre LIKE ?)";
        $like = "%{$busqueda}%";
        $params[] = $like;
        $params[] = $like;
    }

    if ($id_categoria > 0) {
        $sql .= " AND p.id_categoria = ?";
        $params[] = $id_categoria;
    }

    $sql .= " ORDER BY p.id_producto DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $productos = $stmt->fetchAll();

    foreach ($productos as $prod) {
        if ((int)$prod['activo'] === 1 && (int)$prod['stock'] <= (int)$prod['stock_minimo']) {
            $alertas_bajo_stock[] = $prod;
        }
    }
} catch (Throwable $e) {
    $error = 'No se pudo cargar el catálogo de productos.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catálogo de Productos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h2 class="mb-0">Catálogo de Productos</h2>
                <p class="text-muted mb-0">Consulta de productos, existencias y alertas de stock mínimo</p>
            </div>
            <?php if (es_admin()): ?>
                <div class="d-flex gap-2">
                    <a href="inventario.php" class="btn btn-outline-primary">
                        <i class="bi bi-arrow-left-right"></i> Movimientos Stock
                    </a>
                    <a href="crear.php" class="btn btn-success">
                        <i class="bi bi-plus-circle"></i> Nuevo Producto
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($flash_error !== ''): ?>
            <div class="alert alert-danger"><?= e($flash_error) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($alertas_bajo_stock)): ?>
            <div class="alert alert-warning shadow-sm">
                <div class="fw-bold mb-1">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Alerta de stock bajo o agotado (<?= count($alertas_bajo_stock) ?> producto(s)):
                </div>
                <ul class="mb-0 small">
                    <?php foreach ($alertas_bajo_stock as $alerta): ?>
                        <li>
                            <strong><?= e($alerta['codigo']) ?> — <?= e($alerta['nombre']) ?></strong>:
                            Stock actual <strong><?= (int)$alerta['stock'] ?></strong> (Mínimo: <?= (int)$alerta['stock_minimo'] ?>)
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="buscar" class="form-control" placeholder="Buscar por código o nombre..." value="<?= e($busqueda) ?>">
            </div>
            <div class="col-md-4">
                <select name="categoria" class="form-select">
                    <option value="0">Todas las categorías</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= (int)$cat['id_categoria'] ?>" <?= $id_categoria === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
                            <?= e($cat['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Filtrar</button>
                <?php if ($busqueda !== '' || $id_categoria > 0): ?>
                    <a href="index.php" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card shadow-sm">
            <div class="card-body table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th class="text-end">Precio</th>
                            <th class="text-center">Stock</th>
                            <th class="text-center">Mínimo</th>
                            <th class="text-center">Estado</th>
                            <?php if (es_admin()): ?>
                                <th class="text-center" style="width: 140px;">Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($productos)): ?>
                            <tr>
                                <td colspan="<?= es_admin() ? '8' : '7' ?>" class="text-center text-muted py-4">No se encontraron productos con ese criterio.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($productos as $p): ?>
                                <?php
                                $stockActual = (int)$p['stock'];
                                $stockMinimo = (int)$p['stock_minimo'];
                                $esBajo = ((int)$p['activo'] === 1) && ($stockActual <= $stockMinimo);
                                ?>
                                <tr class="<?= $esBajo ? 'table-warning' : '' ?>">
                                    <td><?= e($p['codigo']) ?></td>
                                    <td><?= e($p['nombre']) ?></td>
                                    <td><?= e($p['categoria'] ?? 'Sin categoría') ?></td>
                                    <td class="text-end">$<?= number_format((float)$p['precio'], 2) ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= $stockActual <= 0 ? 'bg-danger' : ($esBajo ? 'bg-warning text-dark' : 'bg-secondary') ?>">
                                            <?= $stockActual ?>
                                        </span>
                                    </td>
                                    <td class="text-center"><?= $stockMinimo ?></td>
                                    <td class="text-center">
                                        <?php if ((int)$p['activo'] === 1): ?>
                                            <span class="badge bg-success">Activo</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Inactivo</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (es_admin()): ?>
                                        <td class="text-center">
                                            <a href="editar.php?id=<?= (int)$p['id_producto'] ?>" class="btn btn-sm btn-warning" title="Editar">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="POST" action="eliminar.php" class="d-inline" onsubmit="return confirm('¿Eliminar este producto?');">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="id_producto" value="<?= (int)$p['id_producto'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="Eliminar">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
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
