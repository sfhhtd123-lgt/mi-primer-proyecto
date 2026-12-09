<?php
require_once 'includes/seguridad.php';
exigir_login();
require_once 'config/conexion.php';

$mensaje = '';
$error = '';
$editando = null;

// Cargar registro si se solicitó editar por GET
if (isset($_GET['editar'])) {
    $idEdit = (int)$_GET['editar'];
    if ($idEdit > 0) {
        try {
            $stmtEdit = $pdo->prepare("SELECT * FROM contactos WHERE id_contacto = ?");
            $stmtEdit->execute([$idEdit]);
            $editando = $stmtEdit->fetch() ?: null;
        } catch (Throwable $e) {
            $error = 'No se pudo cargar el contacto para editar.';
        }
    }
}

// Procesar formularios POST (crear, actualizar o eliminar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'eliminar') {
        if (!es_admin()) {
            $error = 'Solo el administrador puede eliminar contactos.';
        } else {
            $idDel = (int)($_POST['id_contacto'] ?? 0);
            if ($idDel > 0) {
                try {
                    $stmtDel = $pdo->prepare("DELETE FROM contactos WHERE id_contacto = ?");
                    $stmtDel->execute([$idDel]);
                    $mensaje = 'Contacto eliminado correctamente.';
                } catch (Throwable $e) {
                    $error = 'No se pudo eliminar el contacto.';
                }
            }
        }
    } elseif ($accion === 'guardar') {
        $id_contacto = (int)($_POST['id_contacto'] ?? 0);
        $tipo = in_array($_POST['tipo'] ?? '', ['cliente', 'proveedor'], true) ? $_POST['tipo'] : '';
        $nombre = trim($_POST['nombre'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $activo = isset($_POST['activo']) ? 1 : 0;

        if ($tipo === '' || $nombre === '') {
            $error = 'El tipo (cliente o proveedor) y el nombre son obligatorios.';
        } elseif ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $error = 'El formato del correo electrónico no es válido.';
        } elseif ($telefono !== '' && !preg_match('/^[0-9]{4}-?[0-9]{4}$/', $telefono)) {
            $error = 'El teléfono debe tener 8 dígitos (ejemplo: 7845-1234).';
        } else {
            // Normalizar teléfono a formato 0000-0000 si ingresó 8 dígitos seguidos
            if ($telefono !== '' && strlen($telefono) === 8) {
                $telefono = substr($telefono, 0, 4) . '-' . substr($telefono, 4, 4);
            }

            try {
                if ($id_contacto > 0) {
                    $stmtUpd = $pdo->prepare("UPDATE contactos
                                              SET tipo = ?, nombre = ?, telefono = ?, correo = ?, direccion = ?, activo = ?
                                              WHERE id_contacto = ?");
                    $stmtUpd->execute([
                        $tipo,
                        $nombre,
                        $telefono !== '' ? $telefono : null,
                        $correo !== '' ? $correo : null,
                        $direccion !== '' ? $direccion : null,
                        $activo,
                        $id_contacto
                    ]);
                    $mensaje = 'Contacto actualizado correctamente.';
                    $editando = null;
                } else {
                    $stmtIns = $pdo->prepare("INSERT INTO contactos (tipo, nombre, telefono, correo, direccion, activo)
                                              VALUES (?, ?, ?, ?, ?, ?)");
                    $stmtIns->execute([
                        $tipo,
                        $nombre,
                        $telefono !== '' ? $telefono : null,
                        $correo !== '' ? $correo : null,
                        $direccion !== '' ? $direccion : null,
                        $activo
                    ]);
                    $mensaje = ucfirst($tipo) . ' registrado correctamente.';
                }
            } catch (Throwable $e) {
                $error = 'No se pudo guardar el contacto en la base de datos.';
            }
        }

        if ($error !== '' && $id_contacto > 0) {
            $editando = [
                'id_contacto' => $id_contacto,
                'tipo' => $tipo,
                'nombre' => $nombre,
                'telefono' => $telefono,
                'correo' => $correo,
                'direccion' => $direccion,
                'activo' => $activo
            ];
        }
    }
}

// Búsqueda y filtro del listado
$buscar = trim($_GET['buscar'] ?? '');
$filtro_tipo = in_array($_GET['tipo'] ?? '', ['cliente', 'proveedor'], true) ? $_GET['tipo'] : '';
$contactos = [];

try {
    $sql = "SELECT * FROM contactos WHERE 1=1";
    $params = [];

    if ($filtro_tipo !== '') {
        $sql .= " AND tipo = ?";
        $params[] = $filtro_tipo;
    }

    if ($buscar !== '') {
        $sql .= " AND (nombre LIKE ? OR telefono LIKE ? OR correo LIKE ?)";
        $like = "%{$buscar}%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= " ORDER BY id_contacto DESC";
    $stmtList = $pdo->prepare($sql);
    $stmtList->execute($params);
    $contactos = $stmtList->fetchAll();
} catch (Throwable $e) {
    if ($error === '') {
        $error = 'No se pudo cargar el listado de contactos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes y Proveedores</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h2 class="mb-0">Clientes y Proveedores</h2>
                <p class="text-muted mb-0">Administración de contactos comerciales con validación de datos</p>
            </div>
        </div>

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-success"><?= e($mensaje) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <!-- Formulario Crear / Editar -->
        <form method="POST" class="card shadow-sm p-4 mb-4">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id_contacto" value="<?= (int)($editando['id_contacto'] ?? 0) ?>">

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <?= $editando ? 'Editar Contacto #' . (int)$editando['id_contacto'] : 'Nuevo Cliente o Proveedor' ?>
                </h5>
                <?php if ($editando): ?>
                    <a href="contactos.php" class="btn btn-outline-secondary btn-sm">Cancelar edición</a>
                <?php endif; ?>
            </div>

            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Tipo *</label>
                    <select name="tipo" class="form-select" required>
                        <option value="cliente" <?= ($editando['tipo'] ?? '') === 'cliente' ? 'selected' : '' ?>>Cliente</option>
                        <option value="proveedor" <?= ($editando['tipo'] ?? '') === 'proveedor' ? 'selected' : '' ?>>Proveedor</option>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-bold">Nombre completo o empresa *</label>
                    <input type="text" name="nombre" class="form-control" required
                           value="<?= e($editando['nombre'] ?? '') ?>" placeholder="Ej. María López / Distribuidora Sol">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">Teléfono (8 dígitos)</label>
                    <input type="text" name="telefono" class="form-control"
                           value="<?= e($editando['telefono'] ?? '') ?>" placeholder="Ej. 7845-1234">
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-bold">Correo electrónico</label>
                    <input type="email" name="correo" class="form-control"
                           value="<?= e($editando['correo'] ?? '') ?>" placeholder="Ej. contacto@empresa.sv">
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-bold">Dirección</label>
                    <input type="text" name="direccion" class="form-control"
                           value="<?= e($editando['direccion'] ?? '') ?>" placeholder="Ej. Barrio El Centro, San Miguel">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="activo" id="activo"
                               <?= !isset($editando['activo']) || (int)$editando['activo'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activo">Activo</label>
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save"></i> <?= $editando ? 'Actualizar Contacto' : 'Guardar Contacto' ?>
                </button>
            </div>
        </form>

        <!-- Buscador y Filtro -->
        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="buscar" class="form-control"
                       placeholder="Buscar por nombre, teléfono o correo..." value="<?= e($buscar) ?>">
            </div>
            <div class="col-md-3">
                <select name="tipo" class="form-select">
                    <option value="">Todos (Clientes y Proveedores)</option>
                    <option value="cliente" <?= $filtro_tipo === 'cliente' ? 'selected' : '' ?>>Solo Clientes</option>
                    <option value="proveedor" <?= $filtro_tipo === 'proveedor' ? 'selected' : '' ?>>Solo Proveedores</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Buscar</button>
                <?php if ($buscar !== '' || $filtro_tipo !== ''): ?>
                    <a href="contactos.php" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Tabla de Contactos -->
        <div class="card shadow-sm">
            <div class="card-body table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Tipo</th>
                            <th>Nombre</th>
                            <th>Teléfono</th>
                            <th>Correo</th>
                            <th>Dirección</th>
                            <th class="text-center">Estado</th>
                            <th class="text-center" style="width: 140px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($contactos)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No hay contactos registrados con ese filtro.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($contactos as $c): ?>
                                <tr>
                                    <td>
                                        <?php if ($c['tipo'] === 'cliente'): ?>
                                            <span class="badge bg-info text-dark">Cliente</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary">Proveedor</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-semibold"><?= e($c['nombre']) ?></td>
                                    <td><?= e($c['telefono'] ?? '—') ?></td>
                                    <td><?= e($c['correo'] ?? '—') ?></td>
                                    <td><?= e($c['direccion'] ?? '—') ?></td>
                                    <td class="text-center">
                                        <?php if ((int)$c['activo'] === 1): ?>
                                            <span class="badge bg-success">Activo</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Inactivo</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="contactos.php?editar=<?= (int)$c['id_contacto'] ?>" class="btn btn-sm btn-warning" title="Editar">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <?php if (es_admin()): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este contacto?');">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="id_contacto" value="<?= (int)$c['id_contacto'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="Eliminar">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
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