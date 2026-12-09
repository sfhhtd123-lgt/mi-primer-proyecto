<?php
require_once 'includes/seguridad.php';
require_once 'config/conexion.php';

if (!empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$usuario_input = trim($_POST['usuario'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $password_input = $_POST['password'] ?? '';

    if ($usuario_input === '' || $password_input === '') {
        $error = 'Debes ingresar tu usuario y contraseña.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id_usuario, usuario, nombre, password, rol
                                    FROM usuarios
                                    WHERE usuario = ?
                                    LIMIT 1");
            $stmt->execute([$usuario_input]);
            $user = $stmt->fetch();

            if ($user && password_verify($password_input, (string)$user['password'])) {
                session_regenerate_id(true);
                $_SESSION['id_usuario'] = (int)$user['id_usuario'];
                $_SESSION['usuario'] = (string)$user['usuario'];
                $_SESSION['nombre'] = (string)$user['nombre'];
                $_SESSION['rol'] = (string)$user['rol'];

                header('Location: index.php');
                exit;
            }

            $error = 'Usuario o contraseña incorrectos.';
        } catch (Throwable $e) {
            $error = 'No se pudo iniciar sesión en este momento.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Sistema de Tienda</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="card shadow-sm p-4">
                    <div class="text-center mb-3">
                        <i class="bi bi-shop fs-1 text-primary"></i>
                        <h3 class="mt-2 mb-0">Iniciar Sesión</h3>
                        <small class="text-muted">Sistema de Gestión PyME</small>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <?= csrf_campo() ?>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Usuario</label>
                            <input type="text" name="usuario" class="form-control" required autofocus
                                   value="<?= e($usuario_input) ?>" placeholder="Ej. admin">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Contraseña</label>
                            <input type="password" name="password" class="form-control" required
                                   placeholder="Ingresa tu contraseña">
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-box-arrow-in-right"></i> Ingresar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
