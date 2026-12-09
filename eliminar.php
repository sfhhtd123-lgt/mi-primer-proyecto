<?php
require_once 'includes/seguridad.php';
exigir_admin();
require_once 'config/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

verificar_csrf();

$id = (int)($_POST['id_producto'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM productos WHERE id_producto = ?");
    $stmt->execute([$id]);
    header('Location: index.php');
    exit;
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        $_SESSION['flash_error'] = 'No se puede eliminar el producto porque ya tiene cotizaciones o movimientos registrados. Puedes marcarlo como inactivo al editarlo.';
    } else {
        $_SESSION['flash_error'] = 'No se pudo eliminar el producto.';
    }
    header('Location: index.php');
    exit;
} catch (Throwable $e) {
    $_SESSION['flash_error'] = 'Ocurrió un error al intentar eliminar el producto.';
    header('Location: index.php');
    exit;
}
