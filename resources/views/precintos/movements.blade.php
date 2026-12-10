@extends('layouts.app')

@section('title', 'Precintos - Salidas')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Control operativo</div>
            <h1 class="h3 mb-2">Salidas de precintos</h1>
            <p class="mb-0 opacity-75">Entregas a cliente o placa de todas las regionales. Cada fila corresponde a un precinto.</p>
        </div>
        @can('precintos.registrar')
            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#precintoExitModal">
                <i class="fas fa-sign-out-alt me-1"></i>Registrar salida
            </button>
        @endcan
    </div>

    @include('precintos._nav')

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('precintos.movements') }}" class="row g-2 align-items-end">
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
                    <label class="form-label small text-muted mb-1">Rol</label>
                    <select name="role" class="form-select form-select-sm">
                        <option value="">Cliente y placa</option>
                        @foreach(['CLIENTE' => 'Cliente', 'PLACA' => 'Placa'] as $role => $roleLabel)
                            <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ $roleLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Soporte</label>
                    <select name="support" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="PENDIENTE" @selected(($filters['support'] ?? '') === 'PENDIENTE')>Pendiente</option>
                        <option value="COMPLETO" @selected(($filters['support'] ?? '') === 'COMPLETO')>Completo</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Buscar</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Serial, placa, cliente">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-fill" type="submit"><i class="fas fa-filter me-1"></i>Filtrar</button>
                    <a class="btn btn-outline-secondary btn-sm flex-fill" href="{{ route('precintos.movements') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Salidas a cliente y placa</h6>
            <small class="text-muted">{{ number_format($movements->total()) }} registros</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm mb-0 align-middle">
                    <thead class="thead-dark">
                        <tr>
                            <th>Fecha</th>
                            <th>Regional</th>
                            <th>Producto</th>
                            <th>Codigo de precinto</th>
                            <th>Embalaje</th>
                            <th>Solicitante</th>
                            <th>Rol</th>
                            <th>Cliente / Placa</th>
                            <th>Soporte</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($movements as $movement)
                            <tr>
                                <td>{{ $movement->date?->format('d/m/Y') }}</td>
                                <td>{{ $movement->originCity?->city_name ?: '-' }}</td>
                                <td class="font-monospace">{{ $movement->precinto?->product?->code }}</td>
                                <td class="font-monospace">{{ $movement->precinto?->serial }}</td>
                                <td>{{ $movement->precinto?->package?->name ?: '-' }}</td>
                                <td>{{ $movement->requester_name ?: $movement->requester?->name ?: '-' }}</td>
                                <td><span class="badge bg-secondary">{{ $movement->role_label }}</span></td>
                                <td>{{ $movement->customer?->name ?: ($movement->vehicle_plate ?: '-') }}</td>
                                <td>
                                    @if($movement->acta_pdf_file_path || $movement->acta_file_path)
                                        <a href="{{ route('precintos.acta.download', ['movement' => $movement]) }}" download="{{ $movement->acta_file_name ?: ($movement->acta_pdf_file_name ?: 'acta_entrega_precintos.docx') }}" class="d-block small">Descargar acta</a>
                                    @endif
                                    <span class="badge bg-{{ $movement->support_returned ? 'success' : 'warning' }}">
                                        {{ $movement->support_returned ? 'Completo' : 'Pendiente' }}
                                    </span>
                                    @if($movement->support_file_path)
                                        <a href="{{ route('precintos.support.download', $movement) }}" target="_blank" rel="noopener" class="d-block small">Ver soporte</a>
                                    @endif
                                </td>
                                <td>{{ $movement->state }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">Sin salidas registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($movements->hasPages())
            <div class="card-footer">{{ $movements->links('vendor.pagination.bootstrap-4') }}</div>
        @endif
    </div>
</div>

@if(auth()->user()?->isSuperAdmin() || auth()->user()?->can('precintos.registrar') || auth()->user()?->can('precintos.administrar'))
    @include('precintos._exit_modal', ['modalId' => 'precintoExitModal'])
@endif
@endsection
