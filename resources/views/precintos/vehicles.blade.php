@extends('layouts.app')

@section('title', 'Precintos - Placas y vehiculos')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Catalogos</div>
            <h1 class="h3 mb-2">Placas y vehiculos</h1>
            <p class="mb-0 opacity-75">Catalogo usado para registrar salidas de precintos por placa.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('precintos.vehicles.template') }}" class="btn btn-outline-light">
                <i class="fas fa-download me-1"></i>Descargar plantilla
            </a>
            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#vehicleImportModal">
                <i class="fas fa-file-import me-1"></i>Importar vehiculos
            </button>
            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#vehicleCreateModal">
                <i class="fas fa-plus me-1"></i>Nuevo vehiculo
            </button>
        </div>
    </div>
    @include('precintos._nav')

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif
    @if($errors->has('vehicle_import'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ $errors->first('vehicle_import') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    <form method="GET" action="{{ route('precintos.vehicles') }}" class="card shadow-sm mb-3">
        <div class="card-body row g-2 align-items-end">
            <div class="col-md-8">
                <label class="form-label small text-muted mb-1" for="vehicleSearch">Buscar</label>
                <input id="vehicleSearch" type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Placa, conductor, documento, cliente o regional">
            </div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="fas fa-search me-1"></i>Buscar</button></div>
            <div class="col-md-2 d-grid"><a class="btn btn-outline-secondary" href="{{ route('precintos.vehicles') }}"><i class="fas fa-eraser me-1"></i>Limpiar</a></div>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Vehiculos registrados</strong>
            <small class="text-muted">{{ number_format($vehicles->total()) }} registros</small>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-sm mb-0 align-middle">
                <thead class="thead-dark">
                    <tr><th>Placa</th><th>Conductor</th><th>Documento</th><th>Telefono</th><th>Tipologia</th><th>Cliente</th><th>Regional</th><th>Estado</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                @forelse($vehicles as $vehicle)
                    <tr>
                        <td class="font-monospace fw-semibold">{{ $vehicle->plate }}</td>
                        <td>{{ $vehicle->driver ?: '-' }}</td>
                        <td>{{ $vehicle->document_number ?: '-' }}</td>
                        <td>{{ $vehicle->phone ?: '-' }}</td>
                        <td>{{ $vehicle->typology ?: '-' }}</td>
                        <td>{{ $vehicle->customer?->name ?: '-' }}</td>
                        <td>{{ $vehicle->city?->city_name ?: '-' }}</td>
                        <td><span class="badge bg-{{ strtoupper($vehicle->status ?: 'ACTIVO') === 'ACTIVO' ? 'success' : 'secondary' }}">{{ $vehicle->status ?: 'ACTIVO' }}</span></td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary edit-vehicle" data-bs-toggle="modal" data-bs-target="#vehicleEditModal"
                                data-action="{{ route('precintos.vehicles.update', $vehicle) }}"
                                data-plate="{{ $vehicle->plate }}" data-driver="{{ $vehicle->driver }}" data-document="{{ $vehicle->document_number }}"
                                data-phone="{{ $vehicle->phone }}" data-typology="{{ $vehicle->typology }}" data-status="{{ $vehicle->status }}"
                                data-customer="{{ $vehicle->customer_id }}" data-city="{{ $vehicle->city_id }}"><i class="fas fa-edit"></i></button>
                            <form method="POST" action="{{ route('precintos.vehicles.destroy', $vehicle) }}" class="d-inline" data-swal-confirm>
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-swal-title="Eliminar vehiculo" data-swal-text="Si tiene movimientos, el sistema impedira el borrado." data-swal-confirm-text="Si, eliminar"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No hay vehiculos registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($vehicles->hasPages())<div class="card-footer">{{ $vehicles->links('vendor.pagination.bootstrap-4') }}</div>@endif
    </div>
</div>

<div class="modal fade precinto-modal" id="vehicleImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('precintos.vehicles.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Importar vehiculos</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Carga un archivo XLSX, XLS, CSV o TXT. Solo la placa es obligatoria y debe tener formato ABC123.</p>
                    <label class="vehicle-dropzone w-100" for="vehicleImportFile" id="vehicleDropzone">
                        <i class="fas fa-cloud-upload-alt fa-2x mb-2"></i>
                        <strong>Arrastra el archivo aqui</strong>
                        <span class="small text-muted">o haz clic para seleccionarlo</span>
                        <span class="small fw-semibold" id="vehicleFileName">Ningun archivo seleccionado</span>
                    </label>
                    <input type="file" name="file" id="vehicleImportFile" class="d-none" accept=".xlsx,.xls,.csv,.txt" required>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="vehicleImportDryRun">
                        <label class="form-check-label" for="vehicleImportDryRun">Solo validar, sin guardar cambios</label>
                    </div>
                    <div class="alert alert-info small mt-3 mb-0">
                        Columnas: <code>PLACA</code>, <code>CONDUCTOR</code>, <code>DOCUMENTO</code>, <code>TELEFONO</code>, <code>TIPOLOGIA</code>, <code>ESTADO</code>, <code>CLIENTE</code> y <code>REGIONAL</code>.
                        <strong>Cliente y regional son opcionales</strong>: si vienen se asocian por nombre o ID, y si no existen el vehiculo se guarda sin ese dato.
                        El estado es opcional y los vehiculos nuevos siempre quedan <strong>ACTIVO</strong>.
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <a href="{{ route('precintos.vehicles.template') }}" class="btn btn-outline-success"><i class="fas fa-download me-1"></i>Descargar plantilla</a>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-upload me-1"></i>Cargar archivo</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade precinto-modal" id="vehicleCreateModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('precintos.vehicles.store') }}">@csrf<div class="modal-header"><h5 class="modal-title">Nuevo vehiculo</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body">@include('precintos._vehicle_fields')</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div></form></div></div></div>
<div class="modal fade precinto-modal" id="vehicleEditModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="POST" id="vehicleEditForm">@csrf @method('PUT')<div class="modal-header"><h5 class="modal-title">Editar vehiculo</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body">@include('precintos._vehicle_fields', ['editing' => true])</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar cambios</button></div></form></div></div></div>
@endsection

@push('scripts')
<style>
    .vehicle-dropzone { border: 2px dashed var(--bs-primary); border-radius: .75rem; padding: 2rem; text-align: center; cursor: pointer; display: flex; flex-direction: column; gap: .35rem; color: var(--bs-primary); background: rgba(var(--bs-primary-rgb), .06); }
    .vehicle-dropzone.is-dragging, .vehicle-dropzone:hover { background: rgba(var(--bs-primary-rgb), .14); }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const dropzone = document.getElementById('vehicleDropzone');
    const fileInput = document.getElementById('vehicleImportFile');
    const fileName = document.getElementById('vehicleFileName');
    const showFile = (file) => { if (file) fileName.textContent = file.name; };
    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach(eventName => dropzone.addEventListener(eventName, event => { event.preventDefault(); dropzone.classList.add('is-dragging'); }));
        ['dragleave', 'drop'].forEach(eventName => dropzone.addEventListener(eventName, event => { event.preventDefault(); dropzone.classList.remove('is-dragging'); }));
        dropzone.addEventListener('drop', event => { const file = event.dataTransfer.files[0]; if (file) { fileInput.files = event.dataTransfer.files; showFile(file); } });
        fileInput.addEventListener('change', () => showFile(fileInput.files[0]));
    }
    document.querySelectorAll('.edit-vehicle').forEach(button => button.addEventListener('click', () => {
        const form = document.getElementById('vehicleEditForm');
        form.action = button.dataset.action;
        Object.entries({plate: 'plate', driver: 'driver', document: 'document_number', phone: 'phone', typology: 'typology', status: 'status', customer: 'customer_id', city: 'city_id'}).forEach(([key, field]) => {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) input.value = button.dataset[key] || '';
        });
    }));
});
</script>
@endpush
