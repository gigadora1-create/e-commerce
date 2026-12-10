@extends('layouts.app')

@section('title', 'Precintos - Compras')

@push('styles')
@include('precintos._styles')
<style>
    #purchaseQrSerials { min-height: 150px; resize: vertical; }
    #purchaseQrModal .modal-body > p.text-muted.small { display: none; }
    #purchaseQrModal .modal-body > .form-text { display: none; }
</style>
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Entradas</div>
            <h1 class="h3 mb-2">Compras e inventario inicial</h1>
            <p class="mb-0 opacity-75">Entradas de precintos por rango de seriales. La regional principal es la unica que compra.</p>
        </div>
        @can('precintos.registrar')
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#purchaseQrModal">
                    <i class="fas fa-qrcode me-1"></i>Generar QR
                </button>
                <a href="{{ route('precintos.purchases.create') }}" class="btn btn-light"><i class="fas fa-plus me-1"></i>Registrar compra</a>
            </div>
        @endcan
    </div>
    @include('precintos._nav')


    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('precintos.purchases') }}" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Producto</label>
                    <select name="product_id" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>{{ $product->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Regional</label>
                    <select name="city_id" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach($cities as $city)
                            <option value="{{ $city->city_id }}" @selected((string) ($filters['city_id'] ?? '') === (string) $city->city_id)>{{ $city->city_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Desde</label>
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Hasta</label>
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-fill" type="submit"><i class="fas fa-filter me-1"></i>Filtrar</button>
                    <a class="btn btn-outline-secondary btn-sm flex-fill" href="{{ route('precintos.purchases') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Compras registradas</h6>
            <small class="text-muted">{{ number_format($purchases->total()) }} registros</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm mb-0 align-middle">
                    <thead class="thead-dark">
                        <tr>
                            <th>Fecha</th>
                            <th>Producto</th>
                            <th>Regional</th>
                            <th>Tipo</th>
                            <th class="text-end">Cantidad</th>
                            <th>Rango de seriales</th>
                            <th>Persona</th>
                                <th>Bloqueos</th>
                            <th>Estado / agrupaciones</th>
                            <th>Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($purchases as $purchase)
                            <tr>
                                <td>{{ $purchase->date?->format('d/m/Y') }}</td>
                                <td class="font-monospace">{{ $purchase->product?->code }}</td>
                                <td>{{ $purchase->city?->city_name }}</td>
                                <td>{{ $purchase->type_label }}</td>
                                <td class="text-end">{{ number_format($purchase->quantity) }}</td>
                                <td class="font-monospace">
                                    {{ $purchase->serial_from ?: '-' }}
                                    @if($purchase->serial_to) &rarr; {{ $purchase->serial_to }} @endif
                                </td>
                                <td>{{ $purchase->person ?: '-' }}</td>
                                    <td>{{ $purchase->audit ? 'Inicial' : '-' }}</td>
                                <td class="small">
                                    <span class="badge bg-{{ $purchase->status === 'CERRADA' ? 'success' : 'warning' }}">{{ $purchase->status ?: 'ABIERTA' }}</span>
                                    <div>{{ $purchase->groups->count() }} agrupacion(es)</div>
                                    @can('precintos.registrar')
                                        @if($purchase->status !== 'CERRADA')
                                            <form method="POST" action="{{ route('precintos.purchases.close', $purchase) }}" class="mt-1">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-success" type="submit">Cerrar compra</button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                                <td class="small">{{ $purchase->notes ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">Sin compras registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($purchases->hasPages())
            <div class="card-footer">{{ $purchases->links('vendor.pagination.bootstrap-4') }}</div>
        @endif
    </div>
</div>

<div class="modal fade" id="purchaseQrModal" tabindex="-1" aria-labelledby="purchaseQrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purchaseQrModalLabel"><i class="fas fa-qrcode me-2"></i>Generar etiquetas QR</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="POST" action="{{ route('precintos.purchases.qr') }}" id="purchaseQrForm">
                @csrf
                <div class="modal-body">
                    <p class="text-muted small">Se generara una etiqueta por cada linea (4 etiquetas por hoja en cuadricula de 2x2). Repita el codigo si necesita varias copias del mismo empaque.</p>
                    <label class="form-label" for="purchaseQrSerials">Texto o codigo para el QR</label>
                    <div class="small text-muted mb-2">Ingrese cualquier texto o codigo. Use una linea, coma o punto y coma por cada QR.</div>
                    <textarea class="form-control" id="purchaseQrSerials" name="serials" placeholder="Ejemplo: CJ-001&#10;CJ-001&#10;CJ-001&#10;CJ-001&#10;También puede pegar un serial por línea." required></textarea>
                    <div class="form-text mb-3">Ingrese los codigos separados por coma, punto y coma o salto de línea. Cada linea genera una etiqueta.</div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="mode" value="combined" id="qrModeCombined" checked>
                        <label class="form-check-label" for="qrModeCombined">Un PDF consolidado</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="mode" value="individual" id="qrModeIndividual">
                        <label class="form-check-label" for="qrModeIndividual">Un PDF por empaque (descarga ZIP)</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-file-pdf me-1"></i>Generar</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('purchaseQrModal');
    modal?.addEventListener('shown.bs.modal', () => document.getElementById('purchaseQrSerials')?.focus());
});
</script>
@endpush
