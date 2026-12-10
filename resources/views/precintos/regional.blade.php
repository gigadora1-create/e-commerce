@extends('layouts.app')

@section('title', 'Precintos - Regionales')

@push('styles')
@include('precintos._styles')
<style>
    #documentModal .modal-dialog { max-width: 900px; }
    #documentModal .modal-content { max-height: min(720px, calc(100vh - 2rem)); }
    #documentModal .modal-body { overflow: hidden; }
    #documentModal .document-selection-list { max-height: 300px; overflow: auto; border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; }
    #documentModal .document-selection-list table { margin-bottom: 0; }
    #documentModal .document-selection-list th:first-child,
    #documentModal .document-selection-list td:first-child { text-align: center; vertical-align: middle; width: 52px; }
    #documentModal .document-selection-list .form-check { display: flex; justify-content: center; min-height: 1.25rem; margin: 0; padding: 0; }
    #documentModal .document-selection-list .form-check-input { float: none; margin: 0; width: 1.1rem; height: 1.1rem; cursor: pointer; }
    #documentModal .document-selection-list tbody tr { cursor: pointer; }
    #documentModal .document-selection-list tbody tr:hover { background: rgba(193, 18, 31, .08); }
    [data-theme="dark"] #documentModal .document-selection-list,
    body.dark-mode #documentModal .document-selection-list { border-color: #475569; }
    [data-theme="dark"] #documentModal .document-selection-list tbody tr:hover,
    body.dark-mode #documentModal .document-selection-list tbody tr:hover { background: rgba(96, 165, 250, .16); }
</style>
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="text-uppercase small opacity-75 fw-semibold mb-1">Control operativo</div>
            <h1 class="h3 mb-2">Inventario y salidas regionales</h1>
            <p class="mb-0 opacity-75">Movimientos de tu regional: ingresos, disponibles y salidas con su documento de soporte.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()?->isSuperAdmin() || auth()->user()?->can('precintos.registrar') || auth()->user()?->can('precintos.salida_regional') || auth()->user()?->can('precintos.administrar'))
                <button type="button" class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#documentModal">
                    <i class="fas fa-file-arrow-up me-1"></i>Cargar documento
                </button>
                @if($pendingRegionalReceipts->isNotEmpty())
                    <button type="button" class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#regionalReceiptModal">
                        <i class="fas fa-inbox me-1"></i>Auditar ingresos ({{ $pendingRegionalReceipts->count() }})
                    </button>
                @endif
                <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#regionalExitModal">
                    <i class="fas fa-sign-out-alt me-1"></i>Registrar salida
                </button>
            @endif
        </div>
    </div>
    @include('precintos._nav')

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl">
            <div class="card precinto-kpi shadow-sm h-100" style="--kpi-color:#c1121f">
                <div class="card-body"><div class="d-flex justify-content-between"><span class="text-muted small">Ingresos</span><i class="fas fa-arrow-down kpi-icon"></i></div><div class="kpi-value fw-bold mt-3">{{ number_format($metrics['incoming']) }}</div><div class="text-muted small mt-2">Traslados recibidos</div></div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="card precinto-kpi shadow-sm h-100" style="--kpi-color:#f59e0b">
                <div class="card-body"><div class="d-flex justify-content-between"><span class="text-muted small">Pendientes de entrega</span><i class="fas fa-inbox kpi-icon"></i></div><div class="kpi-value fw-bold mt-3">{{ number_format($metrics['pending_receipt']) }}</div><div class="text-muted small mt-2">En regional sin salida</div></div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="card precinto-kpi shadow-sm h-100" style="--kpi-color:#9d0208">
                <div class="card-body"><div class="d-flex justify-content-between"><span class="text-muted small">Disponibles</span><i class="fas fa-boxes-stacked kpi-icon"></i></div><div class="kpi-value fw-bold mt-3">{{ number_format($metrics['available']) }}</div><div class="text-muted small mt-2">En la regional</div></div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="card precinto-kpi shadow-sm h-100" style="--kpi-color:#6a040f">
                <div class="card-body"><div class="d-flex justify-content-between"><span class="text-muted small">Salidas</span><i class="fas fa-truck kpi-icon"></i></div><div class="kpi-value fw-bold mt-3">{{ number_format($metrics['exits']) }}</div><div class="text-muted small mt-2">Entregas registradas</div></div>
            </div>
        </div>
        <div class="col-6 col-xl">
            <div class="card precinto-kpi shadow-sm h-100" style="--kpi-color:#dc3545">
                <div class="card-body"><div class="d-flex justify-content-between"><span class="text-muted small">Falta documento</span><i class="fas fa-file-circle-exclamation kpi-icon"></i></div><div class="kpi-value fw-bold mt-3">{{ number_format($metrics['missing_documents']) }}</div><div class="text-muted small mt-2">Requieren soporte</div></div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('precintos.regional') }}" class="card shadow mb-3">
        <div class="card-body row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small text-muted mb-1">Buscar empaque o codigo de precinto</label>
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="CJ-001, BS-002 o codigo">
            </div>
            @if($canSeeAll)
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Regional</label>
                    <select name="city_id" class="form-select">
                        <option value="">Todas</option>
                        @foreach($cities as $city)<option value="{{ $city->city_id }}" @selected((string) ($filters['city_id'] ?? '') === (string) $city->city_id)>{{ $city->city_name }}</option>@endforeach
                    </select>
                </div>
            @else
                <div class="col-md-4"><label class="form-label small text-muted mb-1">Regional asignada</label><input class="form-control" value="{{ $cities->firstWhere('city_id', $userCityId)?->city_name ?: 'Sin regional asignada' }}" readonly></div>
            @endif
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary flex-fill" type="submit"><i class="fas fa-filter me-1"></i>Filtrar</button>
                <a class="btn btn-outline-secondary flex-fill" href="{{ route('precintos.regional') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a>
            </div>
        </div>
    </form>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Movimientos de la regional</h6>
            <small class="text-muted">{{ number_format($regionalTrace->total()) }} trazas</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm mb-0 align-middle">
                    <thead class="thead-dark">
                        <tr>
                            <th>Traslado</th>
                            <th>Recepcion</th>
                            <th>Salida</th>
                            <th>Empaque</th>
                            <th>Codigo de precinto</th>
                            <th>Origen</th>
                            <th>Destino</th>
                            <th>Cliente / Placa</th>
                            <th>Estado</th>
                            <th>Documento</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($regionalTrace as $movement)
                            @php
                                $stateClass = match ($movement->status) {
                                    'Salida completa' => 'success',
                                    'Falta documento' => 'danger',
                                    'Recibido en regional' => 'info',
                                    default => 'warning',
                                };
                            @endphp
                            <tr>
                                <td>{{ $movement->transfer?->date?->format('d/m/Y') ?: '-' }}</td>
                                <td>{{ $movement->received_at?->format('d/m/Y') ?: '-' }}<br><small class="text-muted">{{ $movement->received_by?->name ?: '' }}</small></td>
                                <td>{{ $movement->exit?->date?->format('d/m/Y') ?: '-' }}</td>
                                <td class="font-monospace">{{ $movement->precinto?->purchaseGroup?->code ?: '-' }}</td>
                                <td class="font-monospace">{{ $movement->precinto?->serial }}</td>
                                <td>{{ $movement->origin_city?->city_name ?: '-' }}</td>
                                <td>{{ $movement->destination_city?->city_name ?: '-' }}</td>
                                <td>{{ $movement->customer?->name ?: ($movement->vehicle_plate ?: '-') }}</td>
                                <td><span class="badge bg-{{ $stateClass }}">{{ $movement->status }}</span></td>
                                <td>
                                    @if(($movement->acta_pdf_file_path || $movement->acta_file_path) && $movement->acta_movement)
                                        <a href="{{ route('precintos.acta.download', ['movement' => $movement->acta_movement]) }}"
                                           download="{{ $movement->acta_file_name ?: ($movement->acta_pdf_file_name ?: 'acta_entrega_precintos.docx') }}"
                                           class="d-block">Descargar acta</a>
                                    @endif
                                    @if($movement->support_file_path && $movement->exit)
                                        <a href="{{ route('precintos.support.download', $movement->exit) }}" target="_blank" rel="noopener">Ver documento</a>
                                    @elseif(!$movement->acta_pdf_file_path && !$movement->acta_file_path)
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">No hay movimientos para la regional seleccionada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($regionalTrace->hasPages())
            <div class="card-footer">{{ $regionalTrace->links('vendor.pagination.bootstrap-4') }}</div>
        @endif
    </div>

    {{-- Modal: cargar documento y agrupar salidas --}}
    <div class="modal fade precinto-modal" id="documentModal" tabindex="-1" aria-labelledby="documentModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('precintos.support') }}" enctype="multipart/form-data" id="documentForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="documentModalTitle"><i class="fas fa-file-arrow-up me-2"></i>Cargar documento de salida</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-2">Selecciona las salidas que cubre el documento. Todas compartiran el mismo archivo; si el documento es de un solo precinto, marca solo esa salida.</p>
                        <div class="document-selection-list">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>
                                            <div class="form-check">
                                                <input type="checkbox" id="docCheckAll" class="form-check-input" aria-label="Seleccionar todas las salidas">
                                            </div>
                                        </th>
                                        <th>Fecha</th>
                                        <th>Empaque</th>
                                        <th>Codigo de precinto</th>
                                        <th>Cliente / Placa</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($supportMovements as $supportMovement)
                                        <tr data-document-row>
                                            <td>
                                                <div class="form-check">
                                                    <input type="checkbox" name="movement_ids[]" value="{{ $supportMovement->id }}" class="form-check-input doc-check" id="doc-movement-{{ $supportMovement->id }}" aria-label="Seleccionar salida del {{ $supportMovement->date?->format('d/m/Y') }} - precinto {{ $supportMovement->precinto?->serial }}">
                                                </div>
                                            </td>
                                            <td>{{ $supportMovement->date?->format('d/m/Y') }}</td>
                                            <td class="font-monospace">{{ $supportMovement->precinto?->purchaseGroup?->code ?: '-' }}</td>
                                            <td class="font-monospace">{{ $supportMovement->precinto?->serial }}</td>
                                            <td>{{ $supportMovement->customer?->name ?: ($supportMovement->vehicle_plate ?: '-') }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-3">No hay salidas pendientes de documento.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-7">
                                <label class="form-label">Documento <span class="text-danger">*</span></label>
                                <input type="file" name="support_file" class="form-control" accept=".pdf,.xlsx,.xls,.csv,.jpg,.jpeg,.png,.webp,.doc,.docx" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Fecha del documento</label>
                                <input type="date" name="support_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" @disabled($supportMovements->isEmpty())>Asociar documento</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade precinto-modal" id="regionalReceiptModal" tabindex="-1" aria-labelledby="regionalReceiptModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('precintos.regional.receive') }}" id="regionalReceiptForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="regionalReceiptModalTitle"><i class="fas fa-clipboard-check me-2"></i>Auditar ingreso de precintos</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">Confirma la recepción física de los traslados enviados a esta regional. Esta fecha quedará asociada al usuario que realiza la auditoría.</p>
                        <div class="table-responsive border rounded" style="max-height: 320px; overflow:auto;">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th><input type="checkbox" id="receiptCheckAll" aria-label="Seleccionar todos"></th><th>Fecha envío</th><th>Empaque</th><th>Precinto</th><th>Origen</th><th>Destino</th></tr></thead>
                                <tbody>
                                @foreach($pendingRegionalReceipts as $receipt)
                                    <tr>
                                        <td><input type="checkbox" name="movement_ids[]" value="{{ $receipt->id }}" class="receipt-check" aria-label="Recibir precinto {{ $receipt->precinto?->serial }}"></td>
                                        <td>{{ $receipt->date?->format('d/m/Y') }}</td>
                                        <td class="font-monospace">{{ $receipt->precinto?->purchaseGroup?->code ?: '-' }}</td>
                                        <td class="font-monospace">{{ $receipt->precinto?->serial }}</td>
                                        <td>{{ $receipt->originCity?->city_name }}</td>
                                        <td>{{ $receipt->destinationCity?->city_name }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3">
                            <label class="form-label" for="received_date">Fecha de recepción <span class="text-danger">*</span></label>
                            <input type="date" name="received_date" id="received_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Confirmar recepción</button></div>
                </form>
            </div>
        </div>
    </div>

    @if(auth()->user()?->isSuperAdmin() || auth()->user()?->can('precintos.registrar') || auth()->user()?->can('precintos.salida_regional') || auth()->user()?->can('precintos.administrar'))
        @include('precintos._exit_modal', ['modalId' => 'regionalExitModal'])
    @endif
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const all = document.getElementById('docCheckAll');
        const checks = () => Array.from(document.querySelectorAll('.doc-check'));

        all?.addEventListener('change', function () {
            checks().forEach(checkbox => checkbox.checked = all.checked);
        });

        document.querySelectorAll('[data-document-row]').forEach(row => {
            row.addEventListener('click', function (event) {
                if (event.target.closest('input, a, button, label')) return;
                const checkbox = row.querySelector('.doc-check');
                if (checkbox) checkbox.checked = !checkbox.checked;
            });
        });

        document.getElementById('documentForm')?.addEventListener('submit', function (event) {
            if (!checks().some(checkbox => checkbox.checked)) {
                event.preventDefault();
                window.AppAlerts?.notify({
                    icon: 'warning',
                    title: 'Selecciona una salida',
                    text: 'Debes seleccionar al menos una salida para asociar el documento.',
                });
            }
        });

        const receiptAll = document.getElementById('receiptCheckAll');
        const receiptChecks = () => Array.from(document.querySelectorAll('.receipt-check'));
        receiptAll?.addEventListener('change', () => receiptChecks().forEach(check => check.checked = receiptAll.checked));
        document.getElementById('regionalReceiptForm')?.addEventListener('submit', function (event) {
            if (!receiptChecks().some(check => check.checked)) {
                event.preventDefault();
                window.AppAlerts?.notify({ icon: 'warning', title: 'Selecciona un ingreso', text: 'Debes seleccionar al menos un traslado para auditar.' });
            }
        });
    });
</script>
@endpush
