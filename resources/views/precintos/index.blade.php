@extends('layouts.app')

@section('title', 'Precintos - Dashboard')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Control operativo</div>
            <h1 class="h3 mb-2">Dashboard de precintos</h1>
            <p class="mb-0 opacity-75">Existencias actuales, movimientos regionales y pendientes de control documental.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('precintos.registrar')
                <button type="button" class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#precintoExitModal"><i class="fas fa-sign-out-alt me-1"></i>Nueva salida</button>
                <a href="{{ route('precintos.purchases.create') }}" class="btn btn-light"><i class="fas fa-plus me-1"></i>Registrar compra</a>
            @endcan
        </div>
    </div>

    @include('precintos._nav')

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['label' => 'Stock disponible', 'value' => $metrics['total_seals_available'], 'note' => 'Precintos en bodega o regional', 'color' => '#c1121f', 'icon' => 'fa-boxes-stacked'],
                ['label' => 'En bodega', 'value' => $metrics['total_warehouse_stock'], 'note' => 'Disponibles para traslado', 'color' => '#9d0208', 'icon' => 'fa-warehouse'],
                ['label' => 'En regionales', 'value' => $metrics['total_regional_stock'], 'note' => 'Stock físico regional', 'color' => '#6a040f', 'icon' => 'fa-location-dot'],
                ['label' => 'Pendientes de recibo', 'value' => $metrics['total_pending_regional'], 'note' => 'Traslados aún sin auditoría', 'color' => '#d97706', 'icon' => 'fa-truck-ramp-box'],
                ['label' => 'Salidas registradas', 'value' => $metrics['total_delivered'], 'note' => 'Cliente o placa', 'color' => '#a4161a', 'icon' => 'fa-arrow-right-from-bracket'],
                ['label' => 'Falta documento', 'value' => $metrics['total_pending_support'], 'note' => 'Salidas sin soporte', 'color' => '#dc2626', 'icon' => 'fa-file-circle-exclamation'],
            ];
        @endphp
        @foreach($cards as $card)
            <div class="col-6 col-xl-2">
                <div class="card shadow-sm h-100 precinto-kpi" style="--kpi-color: {{ $card['color'] }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2"><div class="kpi-label">{{ $card['label'] }}</div><i class="fas {{ $card['icon'] }}" style="color: {{ $card['color'] }}"></i></div>
                        <div class="kpi-value">{{ number_format($card['value']) }}</div>
                        <div class="kpi-note mt-1">{{ $card['note'] }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <div class="precinto-panel shadow-sm h-100 p-3">
                <div class="d-flex justify-content-between align-items-center mb-3"><div><div class="precinto-panel-title">Balance por regional</div><small class="text-muted">Stock actual frente a salidas y traslados enviados.</small></div><span class="precinto-status available"><i class="fas fa-circle"></i>Actual</span></div>
                <div style="height: 250px"><canvas id="precintosRegionalChart" aria-label="Balance de precintos por regional"></canvas></div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="precinto-panel shadow-sm h-100 p-3">
                <div class="precinto-panel-title mb-3">Lectura del tablero</div>
                <div class="small text-muted mb-3">El stock disponible se toma del estado actual de cada precinto. No se duplica por cada movimiento histórico.</div>
                <div class="d-flex align-items-center gap-2 mb-3"><span class="precinto-status available">Disponible actual</span><span class="small text-muted">Puede ser usado o trasladado.</span></div>
                <div class="d-flex align-items-center gap-2 mb-3"><span class="precinto-status pending">Pendiente de recibo</span><span class="small text-muted">Salió de bodega, falta auditoría regional.</span></div>
                <div class="d-flex align-items-center gap-2"><span class="precinto-status support">Falta documento</span><span class="small text-muted">La salida existe, pero no tiene soporte asociado.</span></div>
            </div>
        </div>
    </div>

    <div class="precinto-panel shadow-sm mb-4 p-3">
        <form method="GET" action="{{ route('precintos.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label small text-muted mb-1" for="stock-product">Producto</label><select id="stock-product" name="product_id" class="form-select form-select-sm"><option value="">Todos</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>{{ $product->code }} - {{ $product->description }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label small text-muted mb-1" for="stock-city">Regional</label><select id="stock-city" name="city_id" class="form-select form-select-sm"><option value="">Todas</option>@foreach($cities as $city)<option value="{{ $city->city_id }}" @selected((string) ($filters['city_id'] ?? '') === (string) $city->city_id)>{{ $city->city_name }}</option>@endforeach</select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-filter me-1"></i>Filtrar</button></div>
            <div class="col-md-2 d-grid"><a class="btn btn-outline-secondary btn-sm" href="{{ route('precintos.index') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a></div>
        </form>
    </div>

    <div class="precinto-panel shadow-sm mb-4 overflow-hidden">
        <div class="p-3 border-bottom"><div class="precinto-panel-title">Detalle por regional y tipo de empaque</div><small class="text-muted">Inicial corresponde a compras; ingresos corresponde a traslados recibidos.</small></div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead><tr><th>Regional / categoría</th><th class="text-end">Inicial</th><th class="text-end">Ingresos</th><th class="text-end">Salidas</th><th class="text-end">Traslados</th><th class="text-end">Stock actual</th><th class="text-end">Pend. recibo</th><th class="text-end">Falta soporte</th></tr></thead>
                <tbody>
                    @php $groupedRows = $rows->getCollection()->groupBy('city_name'); @endphp
                    @forelse($groupedRows as $cityName => $cityRows)
                        <tr class="regional-row"><td colspan="8"><i class="fas fa-location-dot me-2"></i>{{ $cityName }} <span class="text-muted fw-normal ms-2">{{ number_format($cityRows->sum('seals_available')) }} disponibles</span></td></tr>
                        @foreach($cityRows as $row)
                            <tr><td><span class="fw-semibold">{{ $row->category }}</span></td><td class="text-end">{{ number_format($row->purchases) }}</td><td class="text-end">{{ number_format($row->entries) }}</td><td class="text-end">{{ number_format($row->outbound) }}</td><td class="text-end">{{ number_format($row->transfers_out) }}</td><td class="text-end fw-bold">{{ number_format($row->seals_available) }}</td><td class="text-end">{{ number_format($row->pending_regional) }}</td><td class="text-end">{{ number_format($row->pending_support) }}</td></tr>
                        @endforeach
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Sin datos para los filtros seleccionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div class="p-3">{{ $rows->links('vendor.pagination.bootstrap-4') }}</div>@endif
    </div>
</div>

@if(auth()->user()?->isSuperAdmin() || auth()->user()?->can('precintos.registrar') || auth()->user()?->can('precintos.administrar'))
    @include('precintos._exit_modal', ['modalId' => 'precintoExitModal'])
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('precintosRegionalChart');
    if (!canvas || typeof Chart === 'undefined') return;
    const summary = @json($regionalSummary);
    const dark = document.documentElement.classList.contains('dark-mode');
    new Chart(canvas, { type: 'bar', data: { labels: summary.map(item => item.name), datasets: [
        { label: 'Stock actual', data: summary.map(item => item.available), backgroundColor: '#c1121f', borderRadius: 5 },
        { label: 'Salidas', data: summary.map(item => item.outbound), backgroundColor: '#6a040f', borderRadius: 5 },
        { label: 'Pendientes de recibo', data: summary.map(item => item.pending_receipt), backgroundColor: '#d97706', borderRadius: 5 }
    ] }, options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: {
        x: { ticks: { color: dark ? '#d7e0eb' : '#475569' }, grid: { display: false } },
        y: { beginAtZero: true, ticks: { color: dark ? '#d7e0eb' : '#475569' }, grid: { color: dark ? '#344254' : '#e2e8f0' } }
    }, plugins: { legend: { labels: { color: dark ? '#f1f5f9' : '#172033' } } } } });
});
</script>
@endpush
