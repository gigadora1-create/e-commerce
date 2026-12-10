@extends('layouts.app')

@section('title', 'Precintos - Registrar salida')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Salidas</div>
            <h1 class="h3 mb-2">Registrar salida de precintos</h1>
            <p class="mb-0 opacity-75">Salidas a cliente o placa. Selecciona un empaque para ver sus precintos, o usa seriales y rangos.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#standaloneExitModal">
                <i class="fas fa-sign-out-alt me-1"></i>Abrir formulario
            </button>
            <a href="{{ route('precintos.movements') }}" class="btn btn-outline-light">Volver a salidas</a>
        </div>
    </div>

    @include('precintos._nav')

    <div class="row g-3">
        <div class="col-md-4">
            <div class="precinto-panel h-100 p-3">
                <div class="precinto-panel-title mb-2"><i class="fas fa-box-open text-primary me-1"></i>Por empaque</div>
                <p class="text-muted small mb-0">Elige una caja o bolsa y marca los precintos que salen. El modal consulta los seriales disponibles en la regional correcta.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="precinto-panel h-100 p-3">
                <div class="precinto-panel-title mb-2"><i class="fas fa-barcode text-primary me-1"></i>Lector de codigo</div>
                <p class="text-muted small mb-0">Escanea cada precinto y presiona Enter. Tambien puedes escribir varios seriales separados por coma o espacio.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="precinto-panel h-100 p-3">
                <div class="precinto-panel-title mb-2"><i class="fas fa-arrows-left-right text-primary me-1"></i>Rangos</div>
                <p class="text-muted small mb-0">Usa serial desde/hasta para registrar un bloque completo cuando los precintos son consecutivos.</p>
            </div>
        </div>
    </div>
</div>

@include('precintos._exit_modal', ['modalId' => 'standaloneExitModal', 'autoOpen' => $autoOpenExit ?? true])
@endsection
