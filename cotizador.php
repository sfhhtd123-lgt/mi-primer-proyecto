<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
if (!isset($_SESSION['id_usuario'])) {
    header('Location: login.php');
    exit;
}
require_once 'config/conexion.php';

$mensaje = '';
$error = '';
$id_cotizacion = null;

$stmt_prod = $pdo->query("SELECT p.id_producto, p.codigo, p.nombre, p.precio, p.stock, c.nombre AS categoria 
                          FROM productos p 
                          LEFT JOIN categorias c ON p.id_categoria = c.id_categoria 
                          WHERE p.activo = 1 
                          ORDER BY p.nombre ASC");
$productos = $stmt_prod->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['procesar_cotizacion'])) {
    $cliente = trim($_POST['cliente'] ?? '');
    $productos_seleccionados = $_POST['productos'] ?? [];

    if (empty($cliente)) {
        $error = "El nombre del cliente es obligatorio.";
    } elseif (empty($productos_seleccionados)) {
        $error = "Debe agregar al menos un producto con cantidad mayor a cero.";
    } else {
        try {
            $pdo->beginTransaction();

            $subtotal_acumulado = 0;
            $items_a_insertar = [];

            foreach ($productos_seleccionados as $id_prod => $cantidad) {
                $id_prod = intval($id_prod);
                $cantidad = intval($cantidad);

                if ($cantidad > 0) {
                    $stmt_p = $pdo->prepare("SELECT nombre, precio, stock FROM productos WHERE id_producto = ? AND activo = 1");
                    $stmt_p->execute([$id_prod]);
                    $prod_info = $stmt_p->fetch();

                    if (!$prod_info) {
                        throw new Exception("Uno de los productos seleccionados no existe o está inactivo.");
                    }

                    $stock_actual = intval($prod_info['stock']);
                    if ($cantidad > $stock_actual) {
                        throw new Exception("Stock insuficiente para '{$prod_info['nombre']}'. Disponible: {$stock_actual}, solicitado: {$cantidad}.");
                    }

                    $precio_unitario = floatval($prod_info['precio']);
                    $subtotal_item = $precio_unitario * $cantidad;
                    $subtotal_acumulado += $subtotal_item;

                    $items_a_insertar[] = [
                        'id_producto' => $id_prod,
                        'cantidad' => $cantidad,
                        'precio_unitario' => $precio_unitario,
                        'subtotal' => $subtotal_item
                    ];
                }
            }

            if (empty($items_a_insertar)) {
                throw new Exception("Las cantidades seleccionadas no son válidas.");
            }

            $iva = $subtotal_acumulado * 0.13;
            $total = $subtotal_acumulado + $iva;

            // Insertar cabecera de cotización / compra
            $stmt_cot = $pdo->prepare("INSERT INTO cotizaciones (cliente, subtotal, iva, total) VALUES (?, ?, ?, ?)");
            $stmt_cot->execute([$cliente, $subtotal_acumulado, $iva, $total]);
            $id_cotizacion = $pdo->lastInsertId();

            // Insertar detalle y descontar stock
            $stmt_det = $pdo->prepare("INSERT INTO detalle_cotizacion (id_cotizacion, id_producto, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmt_stock = $pdo->prepare("UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?");

            foreach ($items_a_insertar as $item) {
                $stmt_det->execute([
                    $id_cotizacion,
                    $item['id_producto'],
                    $item['cantidad'],
                    $item['precio_unitario'],
                    $item['subtotal']
                ]);

                $stmt_stock->execute([
                    $item['cantidad'],
                    $item['id_producto'],
                    $item['cantidad']
                ]);

                if ($stmt_stock->rowCount() === 0) {
                    throw new Exception("No se pudo actualizar el stock de un producto durante la operación.");
                }
            }

            $pdo->commit();

            $stmt_prod->execute();
            $productos = $stmt_prod->fetchAll();

            $mensaje = "¡Operación guardada con el ID #$id_cotizacion! Stock actualizado y total con IVA (13%): $" . number_format($total, 2);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Error al procesar la cotización: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cotizador de Ventas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="bi bi-shop"></i> Sistema de Tienda</a>
            <div class="navbar-nav ms-auto align-items-center">
                <a class="nav-link" href="index.php">Catálogo</a>
                <a class="nav-link active" href="cotizador.php">Cotizador</a>
                <a class="nav-link" href="historial_cotizaciones.php">Historial</a>
                <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin'): ?>
                    <a class="nav-link" href="reporte_metricas.php">Reportes</a>
                <?php endif; ?>
                <span class="navbar-text text-light ms-3 me-2">Hola, <?= htmlspecialchars($_SESSION['nombre'] ?? '') ?></span>
                <a class="btn btn-outline-light btn-sm" href="logout.php"><i class="bi bi-box-arrow-right"></i> Salir</a>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="mb-0">Cotizador de Ventas</h2>
                <p class="text-muted mb-0">Carga rápida por código o nombre · Descuento de stock · IVA 13%</p>
            </div>
            <a href="historial_cotizaciones.php" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-clock-history"></i> Ver Historial
            </a>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-success d-flex justify-content-between align-items-center mt-3">
                <div><?= htmlspecialchars($mensaje) ?></div>
                <?php if (!empty($id_cotizacion)): ?>
                    <a href="factura.php?id=<?= (int)$id_cotizacion ?>" target="_blank" class="btn btn-dark btn-sm ms-3">
                        <i class="bi bi-printer"></i> Ver / Imprimir Factura
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger mt-3"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div id="alerta-rapida" class="alert alert-warning d-none mt-3 mb-0"></div>

        <form method="POST" id="form-cotizacion" class="card shadow-sm p-4 mt-3">
            <div class="mb-3">
                <label class="form-label fw-bold">Nombre del Cliente</label>
                <input type="text" name="cliente" class="form-control" required placeholder="Ej. Juan Pérez">
            </div>

            <!-- Barra de carga rápida -->
            <div class="border rounded bg-light p-3 mt-3">
                <label class="form-label fw-bold mb-2">Agregar producto rápido</label>
                <div class="row g-2 align-items-end">
                    <div class="col-sm-3 col-md-2">
                        <label class="form-label small mb-1">Cantidad</label>
                        <input type="number" id="rapida-cantidad" class="form-control" value="1" min="1">
                    </div>
                    <div class="col-sm-6 col-md-7">
                        <label class="form-label small mb-1">Código o nombre del producto</label>
                        <input type="text" id="rapida-producto" class="form-control" list="lista-productos" placeholder="Ej. BEB-001 o Coca-Cola">
                        <datalist id="lista-productos">
                            <?php foreach ($productos as $p): ?>
                                <?php if ((int)$p['stock'] > 0): ?>
                                    <option value="<?= htmlspecialchars($p['codigo']) ?>" label="<?= htmlspecialchars($p['nombre'] . ' — $' . number_format($p['precio'], 2) . ' (Stock: ' . (int)$p['stock'] . ')') ?>"></option>
                                    <option value="<?= htmlspecialchars($p['nombre']) ?>" label="<?= htmlspecialchars($p['codigo'] . ' — $' . number_format($p['precio'], 2) . ' (Stock: ' . (int)$p['stock'] . ')') ?>"></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-sm-3">
                        <button type="button" id="btn-agregar-rapido" class="btn btn-primary w-100">
                            <i class="bi bi-plus-lg"></i> Agregar
                        </button>
                    </div>
                </div>
            </div>

            <h4 class="mt-4 mb-3">Productos en la Cotización</h4>
            <div class="table-responsive">
                <table class="table table-bordered align-middle" id="tabla-detalle">
                    <thead class="table-dark">
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th class="text-end">Precio Unit.</th>
                            <th style="width: 130px;">Cantidad</th>
                            <th class="text-end">Subtotal</th>
                            <th class="text-center" style="width: 80px;">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="cuerpo-detalle">
                        <tr id="fila-vacia">
                            <td colspan="7" class="text-center text-muted py-3">
                                Usa el campo de arriba para ingresar cantidad y código o nombre del producto.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Resumen en tiempo real -->
            <div class="row justify-content-end mt-2">
                <div class="col-md-5 col-lg-4">
                    <table class="table table-sm mb-0">
                        <tr>
                            <th>Subtotal:</th>
                            <td class="text-end" id="res-subtotal">$0.00</td>
                        </tr>
                        <tr>
                            <th>IVA (13%):</th>
                            <td class="text-end" id="res-iva">$0.00</td>
                        </tr>
                        <tr class="table-dark">
                            <th>Total estimado:</th>
                            <td class="text-end fw-bold" id="res-total">$0.00</td>
                        </tr>
                    </table>
                </div>
            </div>

            <button type="submit" name="procesar_cotizacion" class="btn btn-success btn-lg mt-4">
                <i class="bi bi-calculator"></i> Procesar y Guardar Cotización
            </button>
        </form>
    </div>

    <script>
        const catalogo = <?= json_encode(array_map(function ($p) {
            return [
                'id' => (int)$p['id_producto'],
                'codigo' => (string)$p['codigo'],
                'nombre' => (string)$p['nombre'],
                'categoria' => (string)($p['categoria'] ?? 'Sin categoría'),
                'precio' => (float)$p['precio'],
                'stock' => (int)$p['stock']
            ];
        }, $productos), JSON_UNESCAPED_UNICODE) ?>;

        const inputCantidad = document.getElementById('rapida-cantidad');
        const inputProducto = document.getElementById('rapida-producto');
        const btnAgregar = document.getElementById('btn-agregar-rapido');
        const cuerpoDetalle = document.getElementById('cuerpo-detalle');
        const alertaRapida = document.getElementById('alerta-rapida');
        const formCotizacion = document.getElementById('form-cotizacion');

        function mostrarAlerta(msg) {
            alertaRapida.textContent = msg;
            alertaRapida.classList.remove('d-none');
        }

        function ocultarAlerta() {
            alertaRapida.classList.add('d-none');
            alertaRapida.textContent = '';
        }

        function buscarProducto(texto) {
            const q = texto.trim().toLowerCase();
            if (!q) return null;

            // 1. Coincidencia exacta por código o nombre
            let exacto = catalogo.find(p =>
                p.codigo.toLowerCase() === q || p.nombre.toLowerCase() === q
            );
            if (exacto) return exacto;

            // 2. Coincidencia parcial por código o nombre
            return catalogo.find(p =>
                p.codigo.toLowerCase().includes(q) || p.nombre.toLowerCase().includes(q)
            ) || null;
        }

        function recalcularTotales() {
            let subtotal = 0;
            cuerpoDetalle.querySelectorAll('tr[data-id]').forEach(fila => {
                const precio = parseFloat(fila.dataset.precio);
                const inputCant = fila.querySelector('input[type="number"]');
                const cant = Math.max(0, parseInt(inputCant.value || '0', 10));
                const subFila = precio * cant;
                subtotal += subFila;
                fila.querySelector('.celda-subtotal').textContent = '$' + subFila.toFixed(2);
            });

            const iva = subtotal * 0.13;
            const total = subtotal + iva;

            document.getElementById('res-subtotal').textContent = '$' + subtotal.toFixed(2);
            document.getElementById('res-iva').textContent = '$' + iva.toFixed(2);
            document.getElementById('res-total').textContent = '$' + total.toFixed(2);
        }

        function actualizarEstadoFilaVacia() {
            const tieneFilas = cuerpoDetalle.querySelectorAll('tr[data-id]').length > 0;
            const filaVacia = document.getElementById('fila-vacia');
            if (filaVacia) {
                filaVacia.style.display = tieneFilas ? 'none' : '';
            }
        }

        function agregarProductoRapido() {
            ocultarAlerta();
            const cantidad = parseInt(inputCantidad.value || '0', 10);
            const consulta = inputProducto.value;

            if (isNaN(cantidad) || cantidad <= 0) {
                mostrarAlerta('Ingresa una cantidad mayor a 0.');
                inputCantidad.focus();
                return;
            }

            const prod = buscarProducto(consulta);
            if (!prod) {
                mostrarAlerta('No se encontró ningún producto con "' + consulta + '".');
                inputProducto.focus();
                return;
            }

            if (prod.stock <= 0) {
                mostrarAlerta('El producto "' + prod.nombre + '" no tiene stock disponible.');
                return;
            }

            let filaExistente = cuerpoDetalle.querySelector(`tr[data-id="${prod.id}"]`);
            if (filaExistente) {
                const inputCant = filaExistente.querySelector('input[type="number"]');
                const nuevaCant = parseInt(inputCant.value || '0', 10) + cantidad;
                if (nuevaCant > prod.stock) {
                    mostrarAlerta(`Stock insuficiente para "${prod.nombre}". Máximo disponible: ${prod.stock}.`);
                    return;
                }
                inputCant.value = nuevaCant;
            } else {
                if (cantidad > prod.stock) {
                    mostrarAlerta(`Stock insuficiente para "${prod.nombre}". Máximo disponible: ${prod.stock}.`);
                    return;
                }

                const tr = document.createElement('tr');
                tr.dataset.id = prod.id;
                tr.dataset.precio = prod.precio;
                tr.innerHTML = `
                    <td>${prod.codigo}</td>
                    <td>${prod.nombre}</td>
                    <td>${prod.categoria}</td>
                    <td class="text-end">$${prod.precio.toFixed(2)}</td>
                    <td>
                        <input type="number" name="productos[${prod.id}]" class="form-control cant-item" value="${cantidad}" min="1" max="${prod.stock}" required>
                    </td>
                    <td class="text-end celda-subtotal">$${(prod.precio * cantidad).toFixed(2)}</td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger btn-quitar" title="Quitar">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                `;

                tr.querySelector('.cant-item').addEventListener('input', function () {
                    let val = parseInt(this.value || '0', 10);
                    if (val > prod.stock) {
                        this.value = prod.stock;
                        mostrarAlerta(`Máximo disponible para "${prod.nombre}": ${prod.stock}.`);
                    }
                    recalcularTotales();
                });

                tr.querySelector('.btn-quitar').addEventListener('click', function () {
                    tr.remove();
                    actualizarEstadoFilaVacia();
                    recalcularTotales();
                });

                cuerpoDetalle.appendChild(tr);
            }

            actualizarEstadoFilaVacia();
            recalcularTotales();

            inputProducto.value = '';
            inputCantidad.value = '1';
            inputProducto.focus();
        }

        btnAgregar.addEventListener('click', agregarProductoRapido);

        inputProducto.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                agregarProductoRapido();
            }
        });

        inputCantidad.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                agregarProductoRapido();
            }
        });

        formCotizacion.addEventListener('submit', function (e) {
            const count = cuerpoDetalle.querySelectorAll('tr[data-id]').length;
            if (count === 0) {
                e.preventDefault();
                mostrarAlerta('Agrega al menos un producto antes de guardar la cotización.');
            }
        });
    </script>
</body>
</html>
