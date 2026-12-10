@extends('layouts.app')

@section('title', 'Precintos - Registrar compra')

@push('styles')
@include('precintos._styles')
@endpush

@section('contents')
<div class="container-fluid mt-4 precinto-page">
    <div class="precinto-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase opacity-75 mb-1">Entradas</div>
            <h1 class="h3 mb-2">Registrar compra de precintos</h1>
            <p class="mb-0 opacity-75">Registra cada precinto dentro de su caja o bolsa y finaliza cada empaque antes de continuar.</p>
        </div>
        <a href="{{ route('precintos.purchases') }}" class="btn btn-outline-light btn-sm">Volver</a>
    </div>

    @include('precintos._nav')

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="POST" action="{{ route('precintos.purchases.store') }}" id="purchaseForm">
                @csrf
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Producto</label>
                        <select name="product_id" id="productId" class="form-select" required>
                            <option value="">Seleccione</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" data-packaging="{{ $product->packaging_type }}" @selected(old('product_id') == $product->id)>
                                    {{ $product->code }} - {{ $product->description }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Embalaje</label>
                        <select id="packagingType" class="form-select" disabled>
                            <option value="">Seleccione</option>
                            <option value="CAJA" @selected(old('packaging_type') === 'CAJA')>Caja</option>
                            <option value="BOLSA" @selected(old('packaging_type') === 'BOLSA')>Bolsa</option>
                        </select>
                        <input type="hidden" name="packaging_type" id="packagingTypeValue" value="{{ old('packaging_type') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fecha</label>
                        <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Regional de ingreso</label>
                        <input type="text" name="city_id" value="{{ old('city_id', $mainCity->city_name) }}" class="form-control" readonly required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Persona que ingresa</label>
                        <input type="text" name="person" value="{{ old('person', auth()->user()?->name) }}" class="form-control" readonly required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Total ingresado</label>
                        <div class="input-group">
                            <input type="text" id="purchaseTotal" class="form-control text-end fw-bold" value="0" readonly>
                            <span class="input-group-text">precintos</span>
                        </div>
                    </div>
                </div>

                <hr class="my-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <h5 class="mb-1">Empaque activo: <span id="activeGroupCode">{{ $nextCodes['CAJA'] }}</span></h5>
                        <small class="text-muted">Escanea o escribe un código y presiona Enter para agregarlo al empaque.</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary" id="activeGroupCount">0 precintos</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#createPurchaseQrModal" id="generateActiveQr"><i class="fas fa-qrcode me-1"></i>Generar QR</button>
                    </div>
                </div>
                <div class="input-group mb-2">
                    <input type="text" id="barcodeInput" class="form-control font-monospace" autocomplete="off" placeholder="Código del precinto">
                    <button type="button" id="addBarcode" class="btn btn-outline-primary">Agregar código</button>
                </div>
                <div class="input-group mb-2">
                    <input type="text" id="manualRange" class="form-control font-monospace" placeholder="Ingreso manual: 1001,1005 o 1001,1002,1003">
                    <button type="button" id="addRange" class="btn btn-outline-secondary">Agregar rango</button>
                </div>
                <small class="text-muted d-block mb-2">Con dos valores se genera el rango inicial-final. Con tres o más valores se agregan como códigos consecutivos independientes.</small>
                <textarea id="activeSerials" rows="3" class="form-control font-monospace" placeholder="Los códigos agregados al empaque aparecerán aquí" readonly></textarea>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <small class="text-muted">El sistema evita códigos repetidos dentro de la compra.</small>
                    <button type="button" id="finishGroup" class="btn btn-success">Finalizar empaque</button>
                </div>

                <div class="mt-4">
                    <h6>Empaques finalizados</h6>
                    <div id="finishedGroups" class="list-group"></div>
                    <div id="groupsFields"></div>
                </div>

                <div class="mt-4">
                    <label class="form-label">Observaciones</label>
                    <textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                </div>
                <input type="hidden" name="type" value="COMPRA">
                <input type="hidden" name="finalize" value="1">
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary" id="savePurchase" disabled>Finalizar ingreso de compra</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="createPurchaseQrModal" tabindex="-1" aria-labelledby="createPurchaseQrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createPurchaseQrModalLabel"><i class="fas fa-qrcode me-2"></i>QR del empaque</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="POST" action="{{ route('precintos.purchases.qr') }}">
                @csrf
                <div class="modal-body">
                    <label class="form-label" for="createPurchaseQrText">Codigo o texto del empaque</label>
                    <textarea class="form-control" id="createPurchaseQrText" name="serials" rows="5" required></textarea>
                    <div class="form-text">Se precargan 4 copias del empaque activo para llenar la hoja (2 filas de 2). Cada linea genera una etiqueta; ajuste o borre lineas si necesita menos.</div>
                    <input type="hidden" name="mode" value="combined">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-file-pdf me-1"></i>Generar PDF</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('purchaseForm');
    const type = document.getElementById('packagingType');
    const typeValue = document.getElementById('packagingTypeValue');
    const product = document.getElementById('productId');
    const barcode = document.getElementById('barcodeInput');
    const manualRange = document.getElementById('manualRange');
    const activeSerials = document.getElementById('activeSerials');
    const activeCode = document.getElementById('activeGroupCode');
    const activeCount = document.getElementById('activeGroupCount');
    const total = document.getElementById('purchaseTotal');
    const finished = document.getElementById('finishedGroups');
    const fields = document.getElementById('groupsFields');
    const save = document.getElementById('savePurchase');
    const qrText = document.getElementById('createPurchaseQrText');
    const nextCodes = @json($nextCodes);
    let groupIndex = 0;
    let nextNumber = { CAJA: parseInt(nextCodes.CAJA.replace(/\D/g, ''), 10), BOLSA: parseInt(nextCodes.BOLSA.replace(/\D/g, ''), 10) };
    const serialSet = new Set();

    function prefix() { return type.value === 'BOLSA' ? 'BS-' : 'CJ-'; }
    function code() { return prefix() + String(nextNumber[type.value] || 1).padStart(3, '0'); }
    function currentList() { return activeSerials.value.split(/[\s,;]+/).map(v => v.trim()).filter(Boolean); }
    function refresh() {
        const count = currentList().length;
        activeCount.textContent = count + ' precintos';
        total.value = serialSet.size + count;
        save.disabled = serialSet.size < 1 && count < 1;
    }
    function setActiveCode() { activeCode.textContent = code(); }
    function addBarcode() {
        const value = barcode.value.trim();
        if (!value) return;
        if (serialSet.has(value) || currentList().includes(value)) {
            barcode.value = '';
            return;
        }
        activeSerials.value = activeSerials.value ? activeSerials.value + '\n' + value : value;
        barcode.value = '';
        refresh();
        barcode.focus();
    }
    function addValues(values) {
        values.map(value => value.trim()).filter(Boolean).forEach(value => {
            if (!serialSet.has(value) && !currentList().includes(value)) {
                activeSerials.value = activeSerials.value ? activeSerials.value + '\n' + value : value;
            }
        });
        refresh();
    }
    function addRange() {
        const raw = manualRange.value.trim();
        if (!raw) return;
        const parts = raw.split(/[;,\s]+/).filter(Boolean);
        if (parts.length === 2 && /^\D*\d+$/.test(parts[0]) && /^\D*\d+$/.test(parts[1])) {
            const firstDigits = parts[0].match(/\d+$/)[0];
            const lastDigits = parts[1].match(/\d+$/)[0];
            const prefix = parts[0].slice(0, -firstDigits.length);
            const start = parseInt(firstDigits, 10);
            const end = parseInt(lastDigits, 10);
            const width = firstDigits.length;
            const values = [];
            for (let number = Math.min(start, end); number <= Math.max(start, end); number++) values.push(prefix + String(number).padStart(width, '0'));
            addValues(values);
        } else {
            addValues(parts);
        }
        manualRange.value = '';
    }
    function finishGroup() {
        const serials = currentList();
        if (!serials.length) return;
        const groupCode = code();
        serials.forEach(serial => serialSet.add(serial));
        fields.insertAdjacentHTML('beforeend', `<input type="hidden" name="groups[${groupIndex}][code]" value="${groupCode}"><input type="hidden" name="groups[${groupIndex}][type]" value="${type.value}"><input type="hidden" name="groups[${groupIndex}][serials]" value="${serials.join('\n')}">`);
        finished.insertAdjacentHTML('beforeend', `<div class="list-group-item d-flex justify-content-between"><span><strong>${groupCode}</strong> · ${type.options[type.selectedIndex].text}</span><span>${serials.length} precintos</span></div>`);
        groupIndex++;
        nextNumber[type.value] = (nextNumber[type.value] || 1) + 1;
        activeSerials.value = '';
        setActiveCode();
        refresh();
    }
    function syncPackaging() {
        const selected = product.selectedOptions[0];
        const packaging = selected?.dataset.packaging || '';
        type.value = packaging;
        typeValue.value = packaging;
        type.disabled = packaging === '';
        setActiveCode();
    }
    product.addEventListener('change', function () {
        syncPackaging();
    });
    document.getElementById('addBarcode').addEventListener('click', addBarcode);
    document.getElementById('addRange').addEventListener('click', addRange);
    manualRange.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addRange(); } });
    barcode.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addBarcode(); } });
    document.getElementById('finishGroup').addEventListener('click', finishGroup);
    document.getElementById('createPurchaseQrModal').addEventListener('show.bs.modal', function () {
        // Se precargan cuatro copias del empaque activo para llenar la hoja
        // con la cuadricula de 2x2.
        qrText.value = Array(4).fill(code()).join('\n');
    });
    form.addEventListener('submit', function (event) {
        if (currentList().length) finishGroup();
        if (!fields.querySelector('input[name$="[serials]"]')) event.preventDefault();
    });
    if (!type.value) type.value = 'CAJA';
    syncPackaging();
    setActiveCode();
    refresh();
});
</script>
@endpush
