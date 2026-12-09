<?php
require_once 'includes/seguridad.php';
exigir_login();
require_once 'config/conexion.php';

$mensaje = '';
$error = '';
$id_cotizacion = null;

$productos = [];
$clientes = [];

try {
    $stmt_prod = $pdo->query("SELECT p.id_producto, p.codigo, p.nombre, p.precio, p.stock, p.stock_minimo, c.nombre AS categoria
                              FROM productos p
                              LEFT JOIN categorias c ON p.id_categoria = c.id_categoria
                              WHERE p.activo = 1
                              ORDER BY p.nombre ASC");
    $productos = $stmt_prod->fetchAll();

    $stmt_cli = $pdo->query("SELECT id_contacto, nombre, telefono
                             FROM contactos
                             WHERE tipo = 'cliente' AND activo = 1
                             ORDER BY nombre ASC");
    $clientes = $stmt_cli->fetchAll();
} catch (Throwable $e) {
    $error = 'No se pudieron cargar los datos iniciales del cotizador.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['procesar_cotizacion'])) {
    verificar_csrf();

    $id_contacto = (int)($_POST['id_contacto'] ?? 0);
    $cliente = trim($_POST['cliente'] ?? '');
    $productos_seleccionados = $_POST['productos'] ?? [];

    // Si eligió un cliente del catálogo y no escribió nombre manual, tomar el nombre del contacto
    if ($cliente === '' && $id_contacto > 0) {
        foreach ($clientes as $cli) {
            if ((int)$cli['id_contacto'] === $id_contacto) {
                $cliente = (string)$cli['nombre'];
                break;
            }
        }
    }

    if ($cliente === '') {
        $error = 'El nombre del cliente es obligatorio (o selecciona un cliente registrado).';
    } elseif (!is_array($productos_seleccionados) || empty($productos_seleccionados)) {
        $error = 'Debe agregar al menos un producto con cantidad mayor a cero.';
    } else {
        try {
            $pdo->beginTransaction();

            $subtotal_acumulado = 0.0;
            $unidades_totales = 0;
            $items_a_insertar = [];

            foreach ($productos_seleccionados as $id_prod => $cantidad) {
                $id_prod = (int)$id_prod;
                $cantidad = (int)$cantidad;

                if ($cantidad > 0) {
                    $stmt_p = $pdo->prepare("SELECT nombre, precio, stock FROM productos WHERE id_producto = ? AND activo = 1 FOR UPDATE");
                    $stmt_p->execute([$id_prod]);
                    $prod_info = $stmt_p->fetch();

                    if (!$prod_info) {
                        throw new Exception('Uno de los productos seleccionados no existe o está inactivo.');
                    }

                    $stock_actual = (int)$prod_info['stock'];
                    if ($cantidad > $stock_actual) {
                        throw new Exception("Stock insuficiente para '{$prod_info['nombre']}'. Disponible: {$stock_actual}, solicitado: {$cantidad}.");
                    }

                    $precio_unitario = (float)$prod_info['precio'];
                    $subtotal_item = round($precio_unitario * $cantidad, 2);
                    $subtotal_acumulado = round($subtotal_acumulado + $subtotal_item, 2);
                    $unidades_totales += $cantidad;

                    $items_a_insertar[] = [
                        'id_producto' => $id_prod,
                        'nombre' => (string)$prod_info['nombre'],
                        'cantidad' => $cantidad,
                        'precio_unitario' => $precio_unitario,
                        'subtotal' => $subtotal_item
                    ];
                }
            }

            if (empty($items_a_insertar)) {
                throw new Exception('Las cantidades seleccionadas no son válidas.');
            }

            // Regla de descuento por volumen: 5% si subtotal >= $25.00 o unidades totales >= 10
            $aplica_descuento = ($subtotal_acumulado >= 25.00) || ($unidades_totales >= 10);
            $descuento = $aplica_descuento ? round($subtotal_acumulado * 0.05, 2) : 0.00;
            $base_imponible = round(max(0.0, $subtotal_acumulado - $descuento), 2);
            $iva = round($base_imponible * 0.13, 2);
            $total = round($base_imponible + $iva, 2);

            $contactoVal = $id_contacto > 0 ? $id_contacto : null;

            $stmt_cot = $pdo->prepare("INSERT INTO cotizaciones (id_contacto, cliente, subtotal, descuento, iva, total)
                                     VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_cot->execute([$contactoVal, $cliente, $subtotal_acumulado, $descuento, $iva, $total]);
            $id_cotizacion = (int)$pdo->lastInsertId();

            $stmt_det = $pdo->prepare("INSERT INTO detalle_cotizacion (id_cotizacion, id_producto, cantidad, precio_unitario, subtotal)
                                     VALUES (?, ?, ?, ?, ?)");
            $stmt_stock = $pdo->prepare("UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?");
            $stmt_mov = $pdo->prepare("INSERT INTO movimientos_inventario (id_producto, id_usuario, tipo, cantidad, motivo)
                                    VALUES (?, ?, 'salida', ?, ?)");

            $id_usuario = (int)$_SESSION['id_usuario'];
            $motivo_venta = "Venta / Cotización #{$id_cotizacion} - Cliente: {$cliente}";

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
                    throw new Exception("No se pudo actualizar el stock de '{$item['nombre']}'.");
                }

                $stmt_mov->execute([
                    $item['id_producto'],
                    $id_usuario,
                    $item['cantidad'],
                    $motivo_venta
                ]);
            }

            $pdo->commit();

            // Refrescar productos para mostrar stock actualizado
            $stmt_prod->execute();
            $productos = $stmt_prod->fetchAll();

            $mensaje = "Operación #{$id_cotizacion} guardada. Descuento: $" . number_format($descuento, 2) .
                       " | IVA (13%): $" . number_format($iva, 2) .
                       " | Total: $" . number_format($total, 2);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cotizador de Ventas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="mb-0">Cotizador de Ventas</h2>
                <p class="text-muted mb-0">Carga rápida · Descuento por volumen (5% desde $25 o 10+ und.) · IVA 13%</p>
            </div>
            <a href="historial_cotizaciones.php" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-clock-history"></i> Ver Historial
            </a>
        </div>

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-success d-flex justify-content-between align-items-center mt-3">
                <div><?= e($mensaje) ?></div>
                <?php if (!empty($id_cotizacion)): ?>
                    <a href="factura.php?id=<?= (int)$id_cotizacion ?>" target="_blank" class="btn btn-dark btn-sm ms-3">
                        <i class="bi bi-printer"></i> Ver / Imprimir Factura
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger mt-3"><?= e($error) ?></div>
        <?php endif; ?>

        <div id="alerta-rapida" class="alert alert-warning d-none mt-3 mb-0"></div>

        <form method="POST" id="form-cotizacion" class="card shadow-sm p-4 mt-3">
            <?= csrf_campo() ?>

            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label fw-bold">Cliente registrado (opcional)</label>
                    <select name="id_contacto" id="select-cliente" class="form-select">
                        <option value="0">-- Cliente ocasional / escribir manual --</option>
                        <?php foreach ($clientes as $cli): ?>
                            <option value="<?= (int)$cli['id_contacto'] ?>" data-nombre="<?= e($cli['nombre']) ?>">
                                <?= e($cli['nombre']) ?><?= !empty($cli['telefono']) ? ' (' . e($cli['telefono']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-7">
                    <label class="form-label fw-bold">Nombre del Cliente *</label>
                    <input type="text" name="cliente" id="input-cliente" class="form-control" required placeholder="Ej. Juan Pérez">
                </div>
            </div>

            <!-- Barra de carga rápida -->
            <div class="border rounded bg-light p-3 mt-4">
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
                                    <option value="<?= e($p['codigo']) ?>" label="<?= e($p['nombre'] . ' — $' . number_format((float)$p['precio'], 2) . ' (Stock: ' . (int)$p['stock'] . ')') ?>"></option>
                                    <option value="<?= e($p['nombre']) ?>" label="<?= e($p['codigo'] . ' — $' . number_format((float)$p['precio'], 2) . ' (Stock: ' . (int)$p['stock'] . ')') ?>"></option>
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
                <div class="col-md-6 col-lg-5">
                    <table class="table table-sm mb-0">
                        <tr>
                            <th>Subtotal:</th>
                            <td class="text-end" id="res-subtotal">$0.00</td>
                        </tr>
                        <tr>
                            <th>Descuento volumen (5%):</th>
                            <td class="text-end text-success" id="res-descuento">-$0.00</td>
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
                    <small class="text-muted d-block mt-1">
                        * Aplica 5% de descuento si el subtotal es &ge; $25.00 o el total de unidades es &ge; 10.
                    </small>
                </div>
            </div>

            <button type="submit" name="procesar_cotizacion" class="btn btn-success btn-lg mt-4">
                <i class="bi bi-calculator"></i> Procesar y Guardar Cotización
            </button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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

        const selectCliente = document.getElementById('select-cliente');
        const inputCliente = document.getElementById('input-cliente');
        const inputCantidad = document.getElementById('rapida-cantidad');
        const inputProducto = document.getElementById('rapida-producto');
        const btnAgregar = document.getElementById('btn-agregar-rapido');
        const cuerpoDetalle = document.getElementById('cuerpo-detalle');
        const alertaRapida = document.getElementById('alerta-rapida');
        const formCotizacion = document.getElementById('form-cotizacion');

        selectCliente.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.nombre) {
                inputCliente.value = opt.dataset.nombre;
            }
        });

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

            let exacto = catalogo.find(p =>
                p.codigo.toLowerCase() === q || p.nombre.toLowerCase() === q
            );
            if (exacto) return exacto;

            return catalogo.find(p =>
                p.codigo.toLowerCase().includes(q) || p.nombre.toLowerCase().includes(q)
            ) || null;
        }

        function recalcularTotales() {
            let subtotal = 0;
            let unidades = 0;

            cuerpoDetalle.querySelectorAll('tr[data-id]').forEach(fila => {
                const precio = parseFloat(fila.dataset.precio);
                const inputCant = fila.querySelector('input[type="number"]');
                const cant = Math.max(0, parseInt(inputCant.value || '0', 10));
                const subFila = precio * cant;
                subtotal += subFila;
                unidades += cant;
                fila.querySelector('.celda-subtotal').textContent = '$' + subFila.toFixed(2);
            });

            const aplicaDesc = (subtotal >= 25.00) || (unidades >= 10);
            const descuento = aplicaDesc ? subtotal * 0.05 : 0.0;
            const baseImponible = Math.max(0, subtotal - descuento);
            const iva = baseImponible * 0.13;
            const total = baseImponible + iva;

            document.getElementById('res-subtotal').textContent = '$' + subtotal.toFixed(2);
            document.getElementById('res-descuento').textContent = '-$' + descuento.toFixed(2);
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
