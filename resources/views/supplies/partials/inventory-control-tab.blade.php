<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <div class="supplies-section-title"><i class="fas fa-chart-pie"></i> Control de inventario</div>
                <p class="text-muted mb-0">Consolidado de existencias, ingresos, salidas y trazabilidad operativa.</p>
            </div>
            <a class="btn btn-outline-success"
                href="{{ route('supplies.inventory-control.export', request()->only([
                    'control_from', 'control_to', 'control_product_id', 'control_client_id',
                    'control_movement_type', 'control_status'
                ])) }}">
                <i class="fas fa-file-excel me-1"></i> Descargar Excel
            </a>
        </div>

        <form method="GET" action="{{ route('supplies.index') }}" class="row g-3 align-items-end mb-4">
            <input type="hidden" name="tab" value="control">
            <div class="col-12 col-md-2">
                <label class="form-label" for="control_from">Desde</label>
                <input class="form-control" id="control_from" type="date" name="control_from"
                    value="{{ $controlFilters['from_input'] }}">
            </div>
            <div class="col-12 col-md-2">
                <label class="form-label" for="control_to">Hasta</label>
                <input class="form-control" id="control_to" type="date" name="control_to"
                    value="{{ $controlFilters['to_input'] }}">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="control_product_search">Producto</label>
                <div class="inventory-search-select" data-searchable-filter>
                    <input class="form-control" id="control_product_search" type="search"
                        placeholder="Escriba SKU o nombre" autocomplete="off" data-searchable-input>
                    <input type="hidden" name="control_product_id" value="{{ $controlFilters['product_id'] }}" data-searchable-value>
                    <div class="inventory-search-results" data-searchable-results></div>
                </div>
            </div>
            <div class="col-12 col-md-2">
                <label class="form-label" for="control_client_search">Cliente</label>
                <div class="inventory-search-select" data-searchable-filter>
                    <input class="form-control" id="control_client_search" type="search"
                        placeholder="Escriba para buscar" autocomplete="off" data-searchable-input>
                    <input type="hidden" name="control_client_id" value="{{ $controlFilters['client_id'] }}" data-searchable-value>
                    <div class="inventory-search-results" data-searchable-results></div>
                </div>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="control_movement_type">Tipo de movimiento</label>
                <select class="form-select" id="control_movement_type" name="control_movement_type">
                    <option value="">Todos los movimientos</option>
                    <option value="receipt_audit" @selected($controlFilters['movement_type'] === 'receipt_audit')>Ingreso por recibido</option>
                    <option value="close_issue_request" @selected($controlFilters['movement_type'] === 'close_issue_request')>Salida entregada</option>
                    <option value="release_issue_reservation" @selected($controlFilters['movement_type'] === 'release_issue_reservation')>Liberacion de reserva</option>
                    <option value="delete_issue_request" @selected($controlFilters['movement_type'] === 'delete_issue_request')>Reversion de salida</option>
                    <option value="restore_deleted_issue_request" @selected($controlFilters['movement_type'] === 'restore_deleted_issue_request')>Restauracion de salida</option>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="control_status">Estado</label>
                <select class="form-select" id="control_status" name="control_status">
                    <option value="">Todos los estados</option>
                    <option value="requested" @selected($controlFilters['status'] === 'requested')>Pendiente</option>
                    <option value="audited_partial" @selected($controlFilters['status'] === 'audited_partial')>Recibida con faltantes</option>
                    <option value="audited_complete" @selected($controlFilters['status'] === 'audited_complete')>Recibida</option>
                    <option value="closed" @selected($controlFilters['status'] === 'closed')>Cerrada</option>
                    <option value="ready" @selected($controlFilters['status'] === 'ready')>Lista para recoger</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-1"></i> Aplicar filtros</button>
                <a class="btn btn-outline-secondary" href="{{ route('supplies.index', ['tab' => 'control']) }}">Limpiar</a>
            </div>
        </form>

        <div class="row g-3 mb-4">
            <div class="col-6 col-lg"><div class="supplies-kpi"><div class="supplies-kpi-label">Productos</div><div class="supplies-kpi-value">{{ $inventoryControl['summary']['products'] }}</div></div></div>
            <div class="col-6 col-lg"><div class="supplies-kpi"><div class="supplies-kpi-label">Entradas</div><div class="supplies-kpi-value text-success">{{ $inventoryControl['summary']['entries'] }}</div></div></div>
            <div class="col-6 col-lg"><div class="supplies-kpi"><div class="supplies-kpi-label">Salidas</div><div class="supplies-kpi-value text-danger">{{ $inventoryControl['summary']['exits'] }}</div></div></div>
            <div class="col-6 col-lg"><div class="supplies-kpi"><div class="supplies-kpi-label">Disponible</div><div class="supplies-kpi-value">{{ $inventoryControl['summary']['available'] }}</div></div></div>
            <div class="col-6 col-lg"><div class="supplies-kpi"><div class="supplies-kpi-label">En alistamiento</div><div class="supplies-kpi-value">{{ $inventoryControl['summary']['reserved'] }}</div></div></div>
        </div>

        <h6 class="mb-3">Existencias por producto</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm align-middle" id="inventoryControlProductsTable">
                <thead><tr><th>SKU</th><th>Producto</th><th>Entradas</th><th>Salidas</th><th>Fisico</th><th>En alistamiento</th><th>Disponible</th></tr></thead>
                <tbody>
                    @forelse ($inventoryControl['products'] as $product)
                        <tr>
                            <td class="fw-semibold">{{ $product['catalog_number'] }}</td>
                            <td>{{ $product['name'] }}</td>
                            <td class="text-success">{{ $product['entries'] }}</td>
                            <td class="text-danger">{{ $product['exits'] }}</td>
                            <td>{{ $product['stock_on_hand'] }}</td>
                            <td>{{ $product['reserved_stock'] }}</td>
                            <td class="fw-semibold">{{ $product['available_stock'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">No hay productos para los filtros seleccionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-6">
                <h6 class="mb-3">Salidas por cliente</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle" id="inventoryControlClientsTable">
                        <thead><tr><th>Cliente</th><th>Unidades salidas</th><th>Movimientos</th></tr></thead>
                        <tbody>
                            @forelse ($inventoryControl['clients'] as $client)
                                <tr><td>{{ $client['client_name'] }}</td><td>{{ $client['exits'] }}</td><td>{{ $client['movements'] }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No hay salidas por cliente.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-12 col-xl-6">
                <h6 class="mb-3">Salidas por usuario responsable</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle" id="inventoryControlUsersTable">
                        <thead><tr><th>Usuario</th><th>Unidades salidas</th><th>Movimientos</th></tr></thead>
                        <tbody>
                            @forelse ($inventoryControl['users'] as $user)
                                <tr><td>{{ $user['user_name'] }}</td><td>{{ $user['exits'] }}</td><td>{{ $user['movements'] }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No hay salidas por usuario.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <h6 class="mb-3">Trazabilidad de movimientos</h6>
        <div class="table-responsive">
            <table class="table table-sm align-middle" id="inventoryControlMovementsTable">
                <thead><tr><th>Fecha</th><th>Movimiento</th><th>Producto</th><th>Cliente</th><th>Cantidad</th><th>Stock posterior</th><th>Usuario</th></tr></thead>
                <tbody>
                    @forelse ($inventoryControl['movements'] as $movement)
                        <tr>
                            <td>{{ $movement['movement_at'] }}</td>
                            <td>{{ $movement['movement_type_label'] }}</td>
                            <td>{{ $movement['catalog_number'] }} - {{ $movement['product_name'] }}</td>
                            <td>{{ $movement['client_name'] }}</td>
                            <td class="{{ $movement['quantity'] < 0 ? 'text-danger' : 'text-success' }}">{{ $movement['quantity'] }}</td>
                            <td>{{ $movement['stock_on_hand_after'] }}</td>
                            <td>{{ $movement['user_name'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">No hay movimientos para los filtros seleccionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .inventory-search-select { position: relative; }
    .inventory-search-results {
        display: none;
        position: absolute;
        z-index: 1060;
        inset: calc(100% + 0.25rem) 0 auto;
        max-height: 260px;
        overflow-y: auto;
        padding: 0.35rem;
        background: var(--sup-card, #fff);
        border: 1px solid var(--sup-border, #d8dee8);
        border-radius: 0.55rem;
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.18);
    }
    .inventory-search-results.is-visible { display: block; }
    .inventory-search-option {
        display: block;
        width: 100%;
        padding: 0.55rem 0.65rem;
        border: 0;
        border-radius: 0.4rem;
        background: transparent;
        color: var(--sup-text, #20242b);
        text-align: left;
    }
    .inventory-search-option:hover { background: var(--sup-soft, #f1f3f5); }
</style>

<script>
    (() => {
        const options = {
            product: @json($catalogProductOptions),
            client: @json($catalogClientOptions),
        };

        document.querySelectorAll('[data-searchable-filter]').forEach((filter, index) => {
            const input = filter.querySelector('[data-searchable-input]');
            const value = filter.querySelector('[data-searchable-value]');
            const results = filter.querySelector('[data-searchable-results]');
            const source = index === 0 ? options.product : options.client;

            const render = () => {
                const term = input.value.trim().toLowerCase();
                const matches = source.filter((option) => !term || option.search.includes(term)).slice(0, 12);
                results.innerHTML = '';
                const all = document.createElement('button');
                all.type = 'button';
                all.className = 'inventory-search-option';
                all.textContent = term ? 'Limpiar seleccion' : 'Todos';
                all.dataset.value = '';
                results.appendChild(all);
                matches.forEach((option) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'inventory-search-option';
                    button.textContent = option.label;
                    button.dataset.value = option.id;
                    results.appendChild(button);
                });
                results.classList.add('is-visible');
            };

            input.addEventListener('focus', render);
            input.addEventListener('input', () => {
                value.value = '';
                render();
            });
            results.addEventListener('click', (event) => {
                const option = event.target.closest('[data-value]');
                if (!option) return;
                value.value = option.dataset.value;
                input.value = option.dataset.value ? option.textContent : '';
                results.classList.remove('is-visible');
            });
            document.addEventListener('click', (event) => {
                if (!filter.contains(event.target)) results.classList.remove('is-visible');
            });

            const selected = source.find((option) => String(option.id) === String(value.value));
            if (selected) input.value = selected.label;
        });
    })();
</script>
