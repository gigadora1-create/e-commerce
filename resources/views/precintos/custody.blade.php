@extends('layouts.app')

@section('title', 'Precintos - Inventario de bodega')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Bodega principal</div>
            <h1 class="h3 mb-2">Inventario de bodega</h1>
            <p class="mb-0 opacity-75">Empaques disponibles, detalle de precintos y control de movimientos regionales.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('precintos.ver')
                <a href="{{ route('precintos.custody.manual') }}" class="btn btn-outline-light">
                    <i class="fas fa-file-pdf me-1"></i>Control precintos
                </a>
                <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#inventoryExportModal">
                    <i class="fas fa-file-csv me-1"></i>Exportar inventario
                </button>
            @endcan
            @if($canSeeAll)
                @can('precintos.administrar')
                    <button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#damageModal">
                        <i class="fas fa-triangle-exclamation me-1"></i>Reportar daño
                    </button>
                @endcan
                <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#custodyExitModal">
                    <i class="fas fa-sign-out-alt me-1"></i>Registrar salida
                </button>
            @endif
        </div>
    </div>
    @include('precintos._nav')

    <form method="GET" action="{{ route('precintos.custody') }}" class="card shadow mb-3">
        <div class="card-body row g-2 align-items-end">
            <div class="col-md-5"><label class="form-label small text-muted mb-1">Buscar empaque o codigo</label><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="CJ-001, BS-002 o codigo de precinto"></div>
            <div class="col-md-4"><label class="form-label small text-muted mb-1">Regional</label><select name="city_id" class="form-select"><option value="">Todas</option>@foreach($cities as $city)<option value="{{ $city->city_id }}" @selected((string) ($filters['city_id'] ?? '') === (string) $city->city_id)>{{ $city->city_name }}</option>@endforeach</select></div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary flex-fill" type="submit"><i class="fas fa-filter me-1"></i>Filtrar</button>
                <a class="btn btn-outline-secondary flex-fill" href="{{ route('precintos.custody') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a>
            </div>
        </div>
    </form>

    <div class="card shadow mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Empaques en bodega</strong>
            <div class="d-flex align-items-center gap-2">
                <small class="text-muted">{{ number_format($groups->total()) }} empaques</small>
                @can('precintos.administrar')
                    <button type="button" class="btn btn-sm btn-primary open-bulk-transfer" disabled>
                        <i class="fas fa-truck me-1"></i>Mover seleccionados
                    </button>
                @endcan
            </div>
        </div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-bordered table-striped table-sm mb-0 align-middle">
            <thead class="thead-dark"><tr>@can('precintos.administrar')<th class="text-center"><input type="checkbox" class="form-check-input select-all-groups" aria-label="Seleccionar todos los empaques visibles"></th>@endcan<th>Compra</th><th>Producto</th><th>Embalaje</th><th>Presentacion interna</th><th>Regional</th><th class="text-end">Disponibles</th><th>Detalle / movimiento</th></tr></thead>
            <tbody>
            @forelse($groups as $group)
                <tr>
                    @can('precintos.administrar')<td class="text-center"><input type="checkbox" class="form-check-input custody-group-check" value="{{ $group->id }}" data-origin="{{ $group->purchase?->city?->city_name }}" data-label="{{ $group->code }}" aria-label="Seleccionar {{ $group->code }}"></td>@endcan
                    <td>#{{ $group->purchase_id }}</td>
                    <td>{{ $group->purchase?->product?->code }} - {{ $group->purchase?->product?->description }}</td>
                    <td><span class="badge bg-info">{{ $group->type_label }}</span></td>
                    <td class="font-monospace">{{ $group->code }}</td>
                    <td>{{ $group->purchase?->city?->city_name }}</td>
                    <td class="text-end">{{ number_format($group->available_quantity) }}</td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-primary show-group" data-bs-toggle="modal" data-bs-target="#groupDetailModal" data-label="{{ $group->code }}" data-type="{{ $group->type_label }}" data-seals='@json($group->seals->map(fn ($seal) => ["serial" => $seal->serial, "status" => $seal->status]))'>Ver precintos</button>
                        @can('precintos.administrar')
                            <button type="button" class="btn btn-sm btn-primary open-transfer" data-group="{{ $group->id }}" data-origin="{{ $group->purchase?->city?->city_name }}" data-label="{{ $group->code }}">Mover empaque</button>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">No hay empaques disponibles en bodega.</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
        @if($groups->hasPages())<div class="card-footer">{{ $groups->links('vendor.pagination.bootstrap-4') }}</div>@endif
    </div>

    <div class="card shadow mb-4">
        <div class="card-header d-flex justify-content-between align-items-center"><strong>Movimientos de regionales</strong><small class="text-muted">{{ number_format($regionalMovements->total()) }} registros</small></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-bordered table-striped table-sm mb-0 align-middle">
            <thead class="thead-dark"><tr><th>Traslado</th><th>Recepcion</th><th>Salida</th><th>Empaque</th><th>Precinto</th><th>Origen</th><th>Destino / Regional</th><th>Cliente / Placa</th><th>Estado</th><th>Documento</th></tr></thead>
            <tbody>
            @forelse($regionalMovements as $movement)
                <tr>
                    <td>{{ $movement->transfer?->date?->format('d/m/Y') ?: '-' }}</td>
                    <td>{{ $movement->received_at?->format('d/m/Y') ?: '-' }}<br><small class="text-muted">{{ $movement->received_by?->name ?: '' }}</small></td>
                    <td>{{ $movement->exit?->date?->format('d/m/Y') ?: '-' }}</td>
                    <td class="font-monospace">{{ $movement->precinto?->purchaseGroup?->code ?: '-' }}</td>
                    <td class="font-monospace">{{ $movement->precinto?->serial }}</td>
                    <td>{{ $movement->origin_city?->city_name }}</td>
                    <td>{{ $movement->destination_city?->city_name }}</td>
                    <td>{{ $movement->customer?->name ?: ($movement->vehicle_plate ?: '-') }}</td>
                    <td><span class="badge bg-{{ $movement->status === 'Salida completa' ? 'success' : ($movement->status === 'Falta documento' ? 'danger' : ($movement->status === 'Dado de baja por daño' ? 'danger' : 'warning')) }}">{{ $movement->status }}</span><small class="d-block text-muted mt-1">{{ $movement->history }}</small></td>
                    <td>
                        @if(($movement->acta_pdf_file_path || $movement->acta_file_path) && $movement->acta_movement)
                            <a href="{{ route('precintos.acta.download', ['movement' => $movement->acta_movement]) }}" download="{{ $movement->acta_file_name ?: ($movement->acta_pdf_file_name ?: 'acta_entrega_precintos.docx') }}">Descargar acta</a>
                        @endif
                        @if($movement->support_file_path && $movement->exit)<a class="d-block" href="{{ route('precintos.support.download', $movement->exit) }}" target="_blank" rel="noopener">Ver soporte</a>@endif
                        @if(!$movement->acta_pdf_file_path && !$movement->acta_file_path && !$movement->support_file_path)-@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-4">No hay movimientos regionales.</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
        @if($regionalMovements->hasPages())<div class="card-footer">{{ $regionalMovements->links('vendor.pagination.bootstrap-4') }}</div>@endif
    </div>
</div>

<div class="modal fade precinto-modal" id="inventoryExportModal" tabindex="-1" aria-labelledby="inventoryExportModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="GET" action="{{ route('precintos.custody.export') }}" id="inventoryExportForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="inventoryExportModalTitle"><i class="fas fa-file-csv me-2"></i>Exportar inventario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Genera un CSV con un registro por precinto e incluye producto, empaque, regional, estado y el cliente/placa del ultimo movimiento. Selecciona los filtros que necesites.</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="exportCity">Regional</label>
                            <select name="city_id" id="exportCity" class="form-select">
                                <option value="">Todas</option>
                                @foreach($cities as $city)
                                    <option value="{{ $city->city_id }}" @selected((string) ($filters['city_id'] ?? '') === (string) $city->city_id)>{{ $city->city_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="exportCustomer">Cliente</label>
                            <select name="customer_id" id="exportCustomer" class="form-select">
                                <option value="">Todos</option>
                                @foreach($exportCustomers as $customer)
                                    <option value="{{ $customer->customer_id }}">{{ $customer->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="exportProduct">Producto</label>
                            <select name="product_id" id="exportProduct" class="form-select">
                                <option value="">Todos</option>
                                @foreach($exportProducts as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }} - {{ $product->description }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="exportGroup">Empaque</label>
                            <select name="purchase_group_id" id="exportGroup" class="form-select">
                                <option value="">Todos</option>
                                @foreach($exportGroups as $group)
                                    <option value="{{ $group->id }}" data-product="{{ $group->purchase?->product_id }}">{{ $group->code }} - {{ $group->type_label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="exportStatus">Estado</label>
                            <select name="status" id="exportStatus" class="form-select">
                                <option value="">Todos</option>
                                <option value="DISPONIBLE">Disponible</option>
                                <option value="EN_REGIONAL">En regional</option>
                                <option value="DESPACHADO">Despachado</option>
                                <option value="DANADO">Dado de baja por daño</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <div class="form-check mt-4">
                                <input class="form-check-input" type="checkbox" name="only_available" value="1" id="exportOnlyAvailable">
                                <label class="form-check-label" for="exportOnlyAvailable">Solo precintos disponibles (DISPONIBLE y EN_REGIONAL)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary me-auto" id="exportClearFilters"><i class="fas fa-eraser me-1"></i>Limpiar filtros</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-download me-1"></i>Descargar CSV</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="groupDetailModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Precintos del empaque <span id="groupDetailLabel"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body"><div id="groupDetailList" class="list-group"></div></div></div></div></div>
@can('precintos.administrar')
<div class="modal fade" id="damageModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="{{ route('precintos.custody.damage') }}">@csrf<div class="modal-header"><h5 class="modal-title"><i class="fas fa-triangle-exclamation me-2"></i>Dar de baja por daño</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body"><p class="small text-muted">Ingrese uno o varios precintos dañados. Sepárelos por coma, punto y coma o salto de línea.</p><label class="form-label" for="damageSerials">Precintos dañados</label><textarea name="serials" id="damageSerials" class="form-control font-monospace" rows="5" required></textarea><label class="form-label mt-3" for="damageReason">Motivo</label><input type="text" name="reason" id="damageReason" class="form-control" maxlength="150" required placeholder="Dañado en traslado, recepción o manipulación"></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-warning">Confirmar baja</button></div></form></div></div></div>
<div class="modal fade" id="transferModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="{{ route('precintos.custody.transfer') }}">@csrf<div class="modal-header"><h5 class="modal-title">Mover empaque(s) <span id="transferLabel"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body"><div id="transferGroupIds"></div><input type="hidden" name="origin_city_id" id="transferOrigin"><input type="hidden" name="date" value="{{ now()->toDateString() }}"><p class="small text-muted">Se trasladaran todos los precintos disponibles de los empaques seleccionados.</p><label class="form-label">Regional destino</label><select name="destination_city_id" class="form-select" required><option value="">Seleccione</option>@foreach($cities as $city)<option value="{{ $city->city_name }}">{{ $city->city_name }}</option>@endforeach</select><label class="form-label mt-3">Solicitante <span class="text-danger">*</span></label><input type="text" name="requester_name" class="form-control" maxlength="150" required placeholder="Nombre de quien solicita el traslado"><label class="form-label mt-3">Observaciones</label><textarea name="notes" class="form-control" rows="2"></textarea></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Confirmar traslado</button></div></form></div></div></div>
@endcan
@if($canSeeAll)
    @include('precintos._exit_modal', ['modalId' => 'custodyExitModal'])
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.show-group').forEach(button => button.addEventListener('click', function () {
        document.getElementById('groupDetailLabel').textContent = this.dataset.label;
        const list = document.getElementById('groupDetailList'); list.innerHTML = '';
        JSON.parse(this.dataset.seals).forEach(seal => list.insertAdjacentHTML('beforeend', `<div class="list-group-item d-flex justify-content-between"><span class="font-monospace">${seal.serial}</span><span class="badge bg-${seal.status === 'DISPONIBLE' ? 'success' : 'secondary'}">${seal.status}</span></div>`));
    }));
    const transfer = document.getElementById('transferModal');
    const transferIds = document.getElementById('transferGroupIds');
    const transferOrigin = document.getElementById('transferOrigin');
    const transferLabel = document.getElementById('transferLabel');
    const groupChecks = Array.from(document.querySelectorAll('.custody-group-check'));
    const bulkTransfer = document.querySelector('.open-bulk-transfer');
    const selectAllGroups = document.querySelector('.select-all-groups');
    function selectedGroups() { return groupChecks.filter(check => check.checked); }
    function openTransfer(checks) {
        if (!transfer || !checks.length) return;
        transferIds.innerHTML = '';
        checks.forEach(check => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'group_ids[]'; input.value = check.value;
            transferIds.appendChild(input);
        });
        const origins = [...new Set(checks.map(check => check.dataset.origin).filter(Boolean))];
        transferOrigin.value = origins[0] || '';
        transferLabel.textContent = checks.map(check => check.dataset.label).join(', ');
        bootstrap.Modal.getOrCreateInstance(transfer).show();
    }
    if (transfer && typeof bootstrap !== 'undefined') {
        document.querySelectorAll('.open-transfer').forEach(button => button.addEventListener('click', function () {
            openTransfer([{ value: this.dataset.group, dataset: { origin: this.dataset.origin, label: this.dataset.label } }]);
        }));
        bulkTransfer?.addEventListener('click', () => openTransfer(selectedGroups()));
        const updateSelection = () => {
            if (bulkTransfer) bulkTransfer.disabled = selectedGroups().length === 0;
            if (selectAllGroups) selectAllGroups.checked = groupChecks.length > 0 && selectedGroups().length === groupChecks.length;
        };
        groupChecks.forEach(check => check.addEventListener('change', updateSelection));
        selectAllGroups?.addEventListener('change', function () { groupChecks.forEach(check => { check.checked = this.checked; }); updateSelection(); });
    }

    const exportProduct = document.getElementById('exportProduct');
    const exportGroup = document.getElementById('exportGroup');
    if (exportProduct && exportGroup) {
        exportProduct.addEventListener('change', function () {
            const productId = exportProduct.value;
            Array.from(exportGroup.options).forEach(option => {
                if (!option.value) return;
                option.hidden = productId !== '' && option.dataset.product !== productId;
            });
            if (exportGroup.selectedOptions[0]?.hidden) exportGroup.value = '';
        });
    }

    const exportClear = document.getElementById('exportClearFilters');
    if (exportClear) {
        exportClear.addEventListener('click', function () {
            document.querySelectorAll('#inventoryExportForm select').forEach(select => { select.value = ''; });
            const onlyAvailable = document.getElementById('exportOnlyAvailable');
            if (onlyAvailable) onlyAvailable.checked = false;
            Array.from(exportGroup.options).forEach(option => { option.hidden = false; });
        });
    }
});
</script>
@endpush
