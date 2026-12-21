<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Pre-ventas Web (WhatsApp) - Sistema Moda</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="<?= BASE_URL ?>/css/style.css">
    <style>
        @media (min-width: 992px) {
            body { padding-left: 260px; }
            .navbar-mobile { display: none !important; }
        }
        @media (max-width: 991px) {
            body { padding-left: 0; }
            .navbar-mobile { display: flex !important; }
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark navbar-mobile shadow-sm sticky-top">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">Sistema Moda</span>
            <button class="btn btn-primary" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                <i class="bi bi-list"></i>
            </button>
        </div>
    </nav>

    <?php include '../app/views/layouts/sidebar.php'; ?>

    <?php $moneda = $empresa['moneda'] ?? '$'; ?>
    <div class="container-fluid p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h2 class="fw-bold m-0">
                    <i class="bi bi-whatsapp text-success me-2"></i>Pre-ventas Web (WhatsApp)
                </h2>
                <p class="text-muted mb-0 small">Pedidos iniciados desde la tienda en línea pendientes de confirmar como venta o descartar.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= BASE_URL ?>/ventas/historial" class="btn btn-outline-dark">
                    <i class="bi bi-clock-history me-1"></i> Historial de Ventas
                </a>
                <a href="<?= BASE_URL ?>/ventas" class="btn btn-primary">
                    <i class="bi bi-shop me-1"></i> Ir al TPV
                </a>
            </div>
        </div>

        <ul class="nav nav-pills mb-4 gap-2">
            <li class="nav-item">
                <a class="nav-link <?= $estado === 'pendiente' ? 'active' : 'bg-white border text-dark' ?>" href="<?= BASE_URL ?>/preventa/index?estado=pendiente">
                    <i class="bi bi-hourglass-split me-1"></i> Pendientes
                    <?php if ($totalPendientes > 0): ?>
                        <span class="badge bg-warning text-dark ms-1"><?= $totalPendientes ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $estado === 'vendida' ? 'active' : 'bg-white border text-dark' ?>" href="<?= BASE_URL ?>/preventa/index?estado=vendida">
                    <i class="bi bi-check2-circle me-1"></i> Vendidas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $estado === 'descartada' ? 'active' : 'bg-white border text-dark' ?>" href="<?= BASE_URL ?>/preventa/index?estado=descartada">
                    <i class="bi bi-x-circle me-1"></i> No vendidas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $estado === 'todas' ? 'active' : 'bg-white border text-dark' ?>" href="<?= BASE_URL ?>/preventa/index?estado=todas">
                    Todas
                </a>
            </li>
        </ul>

        <?php if (empty($preventas)): ?>
            <div class="card border-0 shadow-sm p-5 text-center">
                <i class="bi bi-inbox text-muted" style="font-size: 3rem;"></i>
                <h5 class="mt-3 fw-bold">No hay pre-ventas en esta vista</h5>
                <p class="text-muted small mb-0">Cuando un cliente pulse "Enviar Pedido por WhatsApp" en la tienda pública, aparecerá aquí automáticamente sin asignar a ningún cliente.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($preventas as $pv): ?>
                    <div class="col-12 col-xl-6" id="card-preventa-<?= (int) $pv['id'] ?>">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <span class="fw-bold fs-5 text-dark"><?= htmlspecialchars($pv['codigo']) ?></span>
                                    <span class="text-muted small ms-2"><i class="bi bi-calendar3"></i> <?= htmlspecialchars($pv['fecha_creacion']) ?></span>
                                </div>
                                <div>
                                    <?php if ($pv['estado'] === 'pendiente'): ?>
                                        <span class="badge bg-warning text-dark">Pendiente de confirmar</span>
                                    <?php elseif ($pv['estado'] === 'vendida'): ?>
                                        <span class="badge bg-success">Venta Hecha (Ticket #<?= str_pad((string) $pv['venta_id'], 6, '0', STR_PAD_LEFT) ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No se vendió</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="card-body">
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Producto / Presentación</th>
                                                <th class="text-center">Cant.</th>
                                                <th class="text-end">Precio</th>
                                                <th class="text-end">Subtotal</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pv['detalles'] as $det): ?>
                                                <tr>
                                                    <td>
                                                        <span class="fw-semibold"><?= htmlspecialchars($det['nombre_item']) ?></span>
                                                        <?php if ((int) $det['es_combo'] === 1): ?>
                                                            <span class="badge bg-info text-dark ms-1">Combo</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center fw-bold"><?= (int) $det['cantidad'] ?></td>
                                                    <td class="text-end"><?= htmlspecialchars($moneda) ?> <?= formatearCOP($det['precio_unitario']) ?></td>
                                                    <td class="text-end fw-semibold"><?= htmlspecialchars($moneda) ?> <?= formatearCOP($det['subtotal']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="d-flex justify-content-between align-items-center bg-light p-2.5 px-3 rounded">
                                    <div>
                                        <?php if (!empty($pv['cliente_nombre'])): ?>
                                            <small class="text-muted">Cliente asignado: <strong class="text-dark"><?= htmlspecialchars($pv['cliente_nombre']) ?></strong></small>
                                        <?php else: ?>
                                            <small class="text-muted"><i class="bi bi-person-dash"></i> Sin cliente asignado</small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="fs-5 fw-bold text-primary">
                                        Total: <?= htmlspecialchars($moneda) ?> <?= formatearCOP($pv['total']) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer bg-white border-top py-3 d-flex justify-content-end gap-2 flex-wrap">
                                <?php if ($pv['estado'] === 'pendiente'): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm"
                                            onclick="descartarPreventa(<?= (int) $pv['id'] ?>, '<?= htmlspecialchars($pv['codigo'], ENT_QUOTES) ?>')">
                                        <i class="bi bi-trash me-1"></i> No se vendió (Quitar)
                                    </button>
                                    <button type="button" class="btn btn-success btn-sm fw-bold px-3"
                                            onclick='abrirModalConcretar(<?= htmlspecialchars(json_encode($pv), ENT_QUOTES, "UTF-8") ?>)'>
                                        <i class="bi bi-check-circle me-1"></i> Venta Hecha (Registrar Venta)
                                    </button>
                                <?php elseif ($pv['estado'] === 'vendida' && !empty($pv['venta_id'])): ?>
                                    <a href="<?= BASE_URL ?>/ventas/imprimir/<?= (int) $pv['venta_id'] ?>" target="_blank" class="btn btn-outline-dark btn-sm">
                                        <i class="bi bi-printer me-1"></i> Ver Ticket de Venta
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal para concretar venta desde pre-venta -->
    <div class="modal fade" id="modalConcretarPreventa" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-cart-check me-2"></i>Confirmar Venta — <span id="pvModalCodigo"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" id="pvModalId">

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-bold mb-0">Cliente</label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="toggleNuevoCliente()">
                                    <i class="bi bi-person-plus"></i> + Nuevo cliente
                                </button>
                            </div>
                            <select id="pvClienteSelect" class="form-select">
                                <?php foreach ($clientes as $cli): ?>
                                    <option value="<?= (int) $cli['id'] ?>">
                                        <?= htmlspecialchars($cli['nombre']) ?><?= !empty($cli['documento']) ? ' (' . htmlspecialchars($cli['documento']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-bold">Forma de Pago</label>
                            <select id="pvFormaPago" class="form-select">
                                <option value="contraentrega">Contraentrega</option>
                                <option value="consignacion">Consignación</option>
                                <option value="efectivo">Efectivo</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="tarjeta">Tarjeta</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-bold">Sucursal</label>
                            <select id="pvSucursalSelect" class="form-select">
                                <?php foreach ($sucursales as $suc): ?>
                                    <option value="<?= (int) $suc['id'] ?>" <?= ((int) ($_SESSION['sucursal_id'] ?? 1) === (int) $suc['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($suc['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div id="boxNuevoCliente" class="border rounded-3 p-3 bg-light mb-3 d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold small text-primary">Datos del Nuevo Cliente</span>
                            <button type="button" class="btn-close btn-sm" onclick="toggleNuevoCliente(false)"></button>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <input type="text" id="pvNuevoNombre" class="form-control form-control-sm" placeholder="Nombre completo *">
                            </div>
                            <div class="col-md-3">
                                <input type="text" id="pvNuevoDoc" class="form-control form-control-sm" placeholder="Cédula / NIT">
                            </div>
                            <div class="col-md-2">
                                <input type="text" id="pvNuevoTel" class="form-control form-control-sm" placeholder="WhatsApp / Tel.">
                            </div>
                            <div class="col-md-3">
                                <input type="text" id="pvNuevoDir" class="form-control form-control-sm" placeholder="Dirección">
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold text-uppercase text-muted small mb-2">Detalle de Productos a Facturar</h6>
                    <div class="table-responsive border rounded mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Producto</th>
                                    <th style="width: 110px;" class="text-center">Cantidad</th>
                                    <th style="width: 140px;" class="text-end">Precio Unit.</th>
                                    <th style="width: 130px;" class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody id="pvModalItemsBody"></tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end align-items-center">
                        <h4 class="fw-bold m-0 text-success">
                            Total Final: <?= htmlspecialchars($moneda) ?> <span id="pvModalTotal">0</span>
                        </h4>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success fw-bold px-4" onclick="confirmarPreventaComoVenta()">
                        <i class="bi bi-check2-all me-1"></i> Guardar Venta en Sistema
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const BASE_URL = '<?= BASE_URL ?>';
        let usandoNuevoCliente = false;

        /**
         * Formatea un monto en formato colombiano sin decimales.
         * @param {number} val Monto numérico.
         * @returns {string}
         */
        function formatCOPAdmin(val) {
            return Math.round(Number(val) || 0).toLocaleString('es-CO');
        }

        /**
         * Alterna el panel de creación rápida de cliente dentro del modal de venta.
         * @param {boolean|undefined} force Estado explícito opcional.
         */
        function toggleNuevoCliente(force) {
            const box = document.getElementById('boxNuevoCliente');
            const select = document.getElementById('pvClienteSelect');
            usandoNuevoCliente = typeof force === 'boolean' ? force : box.classList.contains('d-none');
            box.classList.toggle('d-none', !usandoNuevoCliente);
            select.disabled = usandoNuevoCliente;
        }

        /**
         * Abre el modal de confirmación de venta cargando los ítems de la pre-venta seleccionada.
         * @param {Object} pv Registro de pre-venta con detalles.
         */
        function abrirModalConcretar(pv) {
            document.getElementById('pvModalId').value = pv.id;
            document.getElementById('pvModalCodigo').innerText = pv.codigo;
            toggleNuevoCliente(false);
            ['pvNuevoNombre', 'pvNuevoDoc', 'pvNuevoTel', 'pvNuevoDir'].forEach((id) => {
                document.getElementById(id).value = '';
            });

            const tbody = document.getElementById('pvModalItemsBody');
            tbody.innerHTML = '';

            (pv.detalles || []).forEach((det) => {
                const tr = document.createElement('tr');
                tr.dataset.detalleId = det.id;
                tr.innerHTML = `
                    <td class="fw-semibold">${det.nombre_item}</td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-center fw-bold pv-cant"
                               value="${parseInt(det.cantidad, 10) || 1}" min="1" onchange="recalcularTotalModal()" onkeyup="recalcularTotalModal()">
                    </td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-end pv-precio"
                               value="${parseFloat(det.precio_unitario) || 0}" min="0" step="100" onchange="recalcularTotalModal()" onkeyup="recalcularTotalModal()">
                    </td>
                    <td class="text-end fw-bold pv-sub">${formatCOPAdmin(det.subtotal)}</td>
                `;
                tbody.appendChild(tr);
            });

            recalcularTotalModal();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalConcretarPreventa')).show();
        }

        /**
         * Recalcula los subtotales y el total general del modal al modificar cantidades o precios.
         */
        function recalcularTotalModal() {
            let total = 0;
            document.querySelectorAll('#pvModalItemsBody tr').forEach((tr) => {
                const cant = Math.max(0, parseInt(tr.querySelector('.pv-cant').value, 10) || 0);
                const precio = Math.max(0, parseFloat(tr.querySelector('.pv-precio').value) || 0);
                const sub = cant * precio;
                total += sub;
                tr.querySelector('.pv-sub').innerText = formatCOPAdmin(sub);
            });
            document.getElementById('pvModalTotal').innerText = formatCOPAdmin(total);
        }

        /**
         * Envía la confirmación de venta real al controlador generando venta, ticket, stock y kardex.
         */
        function confirmarPreventaComoVenta() {
            const preventaId = parseInt(document.getElementById('pvModalId').value, 10);
            const clienteId = parseInt(document.getElementById('pvClienteSelect').value, 10) || 1;
            const formaPago = document.getElementById('pvFormaPago').value;
            const sucursalId = parseInt(document.getElementById('pvSucursalSelect').value, 10) || 1;

            const itemsAjustados = {};
            document.querySelectorAll('#pvModalItemsBody tr').forEach((tr) => {
                itemsAjustados[tr.dataset.detalleId] = {
                    cantidad: parseInt(tr.querySelector('.pv-cant').value, 10) || 0,
                    precio: parseFloat(tr.querySelector('.pv-precio').value) || 0
                };
            });

            const body = {
                preventa_id: preventaId,
                cliente_id: clienteId,
                forma_pago: formaPago,
                sucursal_id: sucursalId,
                items_ajustados: itemsAjustados
            };

            if (usandoNuevoCliente) {
                const nombre = document.getElementById('pvNuevoNombre').value.trim();
                if (!nombre) {
                    Swal.fire('Dato requerido', 'Ingresa el nombre del nuevo cliente.', 'warning');
                    return;
                }
                body.nuevo_cliente = {
                    nombre: nombre,
                    documento: document.getElementById('pvNuevoDoc').value.trim(),
                    telefono: document.getElementById('pvNuevoTel').value.trim(),
                    direccion: document.getElementById('pvNuevoDir').value.trim()
                };
            }

            fetch(`${BASE_URL}/preventa/concretar`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            })
            .then((res) => res.json())
            .then((data) => {
                if (!data.status) {
                    Swal.fire('No se pudo registrar', data.message || 'Verifica el stock disponible.', 'error');
                    return;
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalConcretarPreventa')).hide();
                Swal.fire({
                    title: '¡Venta registrada!',
                    text: `Se generó la venta Ticket #${String(data.id_venta).padStart(6, '0')} y se descontó el inventario.`,
                    icon: 'success',
                    showCancelButton: true,
                    confirmButtonText: '🖨️ Imprimir Ticket',
                    cancelButtonText: 'Cerrar'
                }).then((r) => {
                    if (r.isConfirmed) {
                        window.open(`${BASE_URL}/ventas/imprimir/${data.id_venta}`, '_blank', 'width=400,height=600');
                    }
                    window.location.reload();
                });
            })
            .catch(() => Swal.fire('Error', 'Error de comunicación con el servidor.', 'error'));
        }

        /**
         * Marca una pre-venta como descartada ("No se vendió") y la quita de la lista pendiente.
         * @param {number} id ID de la pre-venta.
         * @param {string} codigo Código legible (PV-XXXXXX).
         */
        function descartarPreventa(id, codigo) {
            Swal.fire({
                title: `¿Quitar ${codigo}?`,
                text: 'Se marcará como no vendida y desaparecerá de tus pedidos pendientes.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'Sí, no se vendió',
                cancelButtonText: 'Cancelar'
            }).then((res) => {
                if (!res.isConfirmed) return;

                fetch(`${BASE_URL}/preventa/descartar`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id })
                })
                .then((r) => r.json())
                .then((data) => {
                    if (data.status) {
                        window.location.reload();
                    } else {
                        Swal.fire('Error', data.message || 'No se pudo quitar la pre-venta.', 'error');
                    }
                });
            });
        }
    </script>
</body>
</html>
