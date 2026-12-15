@php($modalId = $modalId ?? 'precintoExitModal')
<style>
    #{{ $modalId }} .modal-dialog { max-width: 1080px; }
    #{{ $modalId }} .modal-content { max-height: calc(100vh - 2rem); }
    #{{ $modalId }} .modal-body { max-height: calc(100vh - 10rem); overflow-y: auto; }
    #{{ $modalId }} .exit-group-seals-wrap .border { background: var(--bs-tertiary-bg, #f8f9fa) !important; }
    #{{ $modalId }} .exit-group-seals { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; padding: .5rem; }
    #{{ $modalId }} .exit-group-seals .form-check { display: flex; align-items: center; gap: .5rem; padding: .35rem .5rem .35rem 1.75rem; border-radius: .35rem; }
    #{{ $modalId }} .exit-group-seals .form-check:hover { background: rgba(193, 18, 31, .08); }
    #{{ $modalId }} .exit-group-seals .form-check-input { margin-left: -1.25rem; }
    #{{ $modalId }} .exit-combobox-results {
        position: absolute;
        z-index: 1056;
        left: 0;
        right: 0;
        top: calc(100% + .15rem);
        max-height: 240px;
        overflow-y: auto;
        background: var(--bs-body-bg, #fff);
        border: 1px solid var(--bs-border-color, #dee2e6);
        border-radius: .375rem;
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15);
    }
    #{{ $modalId }} .exit-combobox-results .list-group-item { border-left: 0; border-right: 0; cursor: pointer; }
    #{{ $modalId }} .exit-combobox-results .list-group-item:first-child { border-top: 0; }
    #{{ $modalId }} .exit-combobox-results .list-group-item:last-child { border-bottom: 0; }
</style>
<div class="modal fade precinto-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('precintos.exits.store') }}" id="{{ $modalId }}Form" data-seals-url="{{ url('/precintos/grupos') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $modalId }}Title"><i class="fas fa-sign-out-alt me-2"></i>Registrar salida de precintos</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Producto <span class="text-danger">*</span></label>
                            <select name="product_id" class="form-select exit-product" required>
                                <option value="">Seleccione</option>
                                @foreach($exitProducts as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }} - {{ $product->description }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Empaque (opcional)</label>
                            <div class="input-group input-group-sm mb-1">
                                <input type="text" class="form-control exit-group-search" placeholder="Buscar empaque por codigo...">
                                <button type="button" class="btn btn-outline-secondary exit-group-clear" title="Limpiar busqueda"><i class="fas fa-eraser me-1"></i>Limpiar</button>
                            </div>
                            <select name="purchase_group_id" class="form-select exit-group">
                                <option value="">Sin empaque</option>
                                @foreach($exitGroups as $group)
                                    <option value="{{ $group->id }}"
                                            data-product="{{ $group->purchase?->product_id }}"
                                            data-origin="{{ $group->current_city_name ?? $group->purchase?->city?->city_name }}"
                                            data-code="{{ $group->code }}">
                                        {{ $group->code }} - {{ $group->type_label }} - {{ $group->current_city_name ?: 'Sin regional' }} ({{ $group->available_quantity }} disponibles)
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rol de salida <span class="text-danger">*</span></label>
                            <select name="role" class="form-select exit-role" required>
                                <option value="CLIENTE">Cliente</option>
                                <option value="PLACA">Placa / vehiculo</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Regional origen <span class="text-danger">*</span></label>
                            @if($exitCanSeeAll)
                                <select name="origin_city_id" class="form-select exit-origin" required>
                                    @foreach($exitCities as $city)
                                        <option value="{{ $city->city_name }}" @selected((int) $city->city_id === (int) ($exitDefaultCityId ?? 0))>{{ $city->city_name }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="hidden" name="origin_city_id" value="{{ $exitCities->firstWhere('city_id', $exitOriginCityId)?->city_name }}">
                                <input class="form-control" value="{{ $exitCities->firstWhere('city_id', $exitOriginCityId)?->city_name ?: 'Sin regional asignada' }}" readonly>
                            @endif
                        </div>
                        <div class="col-md-4 exit-client">
                            <label class="form-label" for="{{ $modalId }}CustomerSearch">Cliente</label>
                            <div class="exit-combobox position-relative">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control exit-client-search" id="{{ $modalId }}CustomerSearch" placeholder="Escribe para buscar cliente..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $modalId }}CustomerResults">
                                    <button type="button" class="btn btn-outline-secondary exit-client-clear" title="Limpiar cliente"><i class="fas fa-eraser me-1"></i>Limpiar</button>
                                </div>
                                <input type="hidden" name="customer_id" class="exit-client-value" value="{{ old('customer_id') }}">
                                <div class="list-group exit-combobox-results d-none exit-client-results" id="{{ $modalId }}CustomerResults" role="listbox"></div>
                                <div class="invalid-feedback exit-client-feedback d-none">Selecciona un cliente de la lista.</div>
                            </div>
                        </div>
                        <div class="col-md-4 exit-plate d-none">
                            <label class="form-label" for="{{ $modalId }}VehicleSearch">Placa / vehiculo</label>
                            <div class="exit-combobox position-relative">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control exit-vehicle-search" id="{{ $modalId }}VehicleSearch" placeholder="Escribe para buscar placa o conductor..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $modalId }}VehicleResults">
                                    <button type="button" class="btn btn-outline-secondary exit-vehicle-clear" title="Limpiar placa"><i class="fas fa-eraser me-1"></i>Limpiar</button>
                                </div>
                                <input type="hidden" name="vehicle_plate" class="exit-vehicle-value" value="{{ old('vehicle_plate') }}">
                                <div class="list-group exit-combobox-results d-none exit-vehicle-results" id="{{ $modalId }}VehicleResults" role="listbox"></div>
                                <div class="invalid-feedback exit-vehicle-feedback d-none">Selecciona una placa de la lista.</div>
                            </div>
                        </div>

                        <div class="col-12 d-none exit-group-seals-wrap">
                            <div class="border rounded p-2 bg-light-subtle">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="small"><i class="fas fa-box-open me-1"></i>Precintos dentro del empaque</strong>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-secondary exit-group-count">0</span>
                                        <button type="button" class="btn btn-sm btn-outline-primary exit-add-all">Agregar todos</button>
                                    </div>
                                </div>
                                <div class="exit-group-seals" style="max-height: 190px; overflow: auto;"></div>
                                <div class="small text-muted mt-1">Marca los precintos individuales que salen; se agregaran a la lista de seriales.</div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Solicitante</label>
                            <input type="text" name="requester_name" list="{{ $modalId }}Requesters" class="form-control">
                            <datalist id="{{ $modalId }}Requesters">@foreach($exitRequesters as $requester)<option value="{{ $requester->name }}"></option>@endforeach</datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Autorizado por</label>
                            <input type="text" name="authorized_by" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Fecha <span class="text-danger">*</span></label>
                            <input type="date" name="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" required>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Lectura de codigo de barras</label>
                            <div class="input-group">
                                <input type="text" class="form-control font-monospace exit-barcode" autocomplete="off" placeholder="Escanea y presiona Enter">
                                <button type="button" class="btn btn-outline-primary exit-add-barcode">Agregar</button>
                            </div>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="support_returned" value="1"><label class="form-check-label">Soporte devuelto</label></div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Seriales leidos</label>
                            <textarea name="serials" class="form-control font-monospace exit-serials" rows="3" placeholder="Los codigos agregados apareceran aqui"></textarea>
                        </div>
                        <div class="col-md-2"><label class="form-label">Serial desde</label><input type="text" name="serial_from" class="form-control"></div>
                        <div class="col-md-2"><label class="form-label">Serial hasta</label><input type="text" name="serial_to" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Ruta origen</label><input type="text" name="route_origin" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Ruta destino</label><input type="text" name="route_destination" class="form-control"></div>
                        <div class="col-12"><label class="form-label">Observaciones</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
                    </div>
                    <div class="alert alert-info mt-3 mb-0 small">Puedes registrar seriales individualmente con el lector, seleccionarlos del empaque o usar un rango. Si un serial no esta disponible, no se registra la operacion.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Registrar salida</button></div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById(@json($modalId));
    if (!modal) return;
    const form = modal.querySelector('form');
    const role = modal.querySelector('.exit-role');
    const product = modal.querySelector('.exit-product');
    const groups = modal.querySelector('.exit-group');
    const groupSearch = modal.querySelector('.exit-group-search');
    const client = modal.querySelector('.exit-client');
    const plate = modal.querySelector('.exit-plate');
    const customerSearch = modal.querySelector('.exit-client-search');
    const customerClear = modal.querySelector('.exit-client-clear');
    const customerValue = modal.querySelector('.exit-client-value');
    const customerResults = modal.querySelector('.exit-client-results');
    const customerFeedback = modal.querySelector('.exit-client-feedback');
    const vehicleSearch = modal.querySelector('.exit-vehicle-search');
    const vehicleClear = modal.querySelector('.exit-vehicle-clear');
    const vehicleValue = modal.querySelector('.exit-vehicle-value');
    const vehicleResults = modal.querySelector('.exit-vehicle-results');
    const vehicleFeedback = modal.querySelector('.exit-vehicle-feedback');
    const originSelect = modal.querySelector('.exit-origin');
    const originHidden = modal.querySelector('input[type="hidden"][name="origin_city_id"]');
    const customerOptions = @json($exitCustomers->map(fn ($customer) => ['value' => (string) $customer->customer_id, 'label' => $customer->name])->values());
    const vehicleOptions = @json($exitVehicles->map(fn ($vehicle) => ['value' => $vehicle->plate, 'label' => $vehicle->plate . ' - ' . ($vehicle->driver ?: 'sin conductor')])->values());
    const barcode = modal.querySelector('.exit-barcode');
    const serials = modal.querySelector('.exit-serials');
    const sealsWrap = modal.querySelector('.exit-group-seals-wrap');
    const sealsList = modal.querySelector('.exit-group-seals');
    const sealsCount = modal.querySelector('.exit-group-count');
    const addAll = modal.querySelector('.exit-add-all');
    const baseUrl = form.dataset.sealsUrl;

    let trackedSerials = new Set();
    let requestToken = 0;

    function currentOrigin() {
        return originSelect ? originSelect.value : (originHidden ? originHidden.value : '');
    }

    function serialValues() {
        return serials.value.split(/[\s,;]+/).filter(Boolean);
    }

    function writeSerials(values) {
        serials.value = Array.from(new Set(values)).join('\n');
    }

    function addSerial(value) {
        const values = serialValues();
        if (!values.includes(value)) {
            values.push(value);
            writeSerials(values);
        }
        trackedSerials.add(value);
    }

    function removeSerial(value) {
        writeSerials(serialValues().filter(item => item !== value));
        trackedSerials.delete(value);
    }

    function clearTrackedSerials() {
        const values = serialValues().filter(item => !trackedSerials.has(item));
        writeSerials(values);
        trackedSerials = new Set();
    }

    function normalizeSearchText(value) {
        return (value || '').toString().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    }

    function createCombobox({ input, hidden, clearButton, results, feedback, options, emptyText }) {
        const wrapper = input.closest('.exit-combobox');
        let visibleOptions = [];
        let activeIndex = -1;
        let skipNextFocusRender = false;

        function close() {
            results.classList.add('d-none');
            input.setAttribute('aria-expanded', 'false');
            activeIndex = -1;
        }

        function clearInvalid() {
            input.classList.remove('is-invalid');
            feedback?.classList.add('d-none');
        }

        function setInvalid(message) {
            input.classList.add('is-invalid');
            if (feedback) {
                if (message) feedback.textContent = message;
                feedback.classList.remove('d-none');
            }
        }

        function selectOption(option) {
            if (!option) return;
            hidden.value = option.value;
            input.value = option.label;
            clearInvalid();
            close();
        }

        function updateActive(delta) {
            const buttons = Array.from(results.querySelectorAll('.exit-combobox-option'));
            if (!buttons.length) return;
            if (activeIndex === -1) {
                activeIndex = delta > 0 ? 0 : buttons.length - 1;
            } else {
                activeIndex = (activeIndex + delta + buttons.length) % buttons.length;
            }
            buttons.forEach((button, index) => {
                const isActive = index === activeIndex;
                button.classList.toggle('active', isActive);
                button.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            buttons[activeIndex].scrollIntoView({ block: 'nearest' });
        }

        function render(term) {
            results.innerHTML = '';
            activeIndex = -1;
            const normalizedTerm = normalizeSearchText(term);
            const matches = normalizedTerm === ''
                ? options
                : options.filter(option => normalizeSearchText(option.label).includes(normalizedTerm)
                    || normalizeSearchText(option.value).includes(normalizedTerm));
            visibleOptions = matches.slice(0, 50);

            if (!matches.length) {
                const empty = document.createElement('div');
                empty.className = 'list-group-item small text-muted';
                empty.textContent = emptyText;
                results.appendChild(empty);
            } else {
                visibleOptions.forEach((option) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action exit-combobox-option';
                    button.setAttribute('role', 'option');
                    if (option.value === hidden.value) button.classList.add('active');
                    button.dataset.value = option.value;
                    button.textContent = option.label;
                    button.addEventListener('mousedown', event => event.preventDefault());
                    button.addEventListener('click', () => selectOption(option));
                    results.appendChild(button);
                });

                if (matches.length > visibleOptions.length) {
                    const more = document.createElement('div');
                    more.className = 'list-group-item small text-muted';
                    more.textContent = `Mostrando ${visibleOptions.length} de ${matches.length} resultados. Escribe mas para filtrar.`;
                    results.appendChild(more);
                }
            }

            results.classList.remove('d-none');
            input.setAttribute('aria-expanded', 'true');
        }

        function openCurrentResults() {
            const selected = options.find(option => option.value === hidden.value);
            if (selected && input.value === selected.label) {
                render('');
            } else {
                render(input.value);
            }
        }

        input.addEventListener('focus', () => {
            if (skipNextFocusRender) return;
            openCurrentResults();
        });

        input.addEventListener('click', () => {
            if (results.classList.contains('d-none')) openCurrentResults();
        });

        input.addEventListener('input', () => {
            hidden.value = '';
            clearInvalid();
            render(input.value);
        });

        input.addEventListener('blur', () => {
            setTimeout(() => {
                if (!results.contains(document.activeElement)) close();
            }, 0);
        });

        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (results.classList.contains('d-none')) render(input.value);
                else updateActive(1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (results.classList.contains('d-none')) render(input.value);
                else updateActive(-1);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (!results.classList.contains('d-none')) {
                    const buttons = results.querySelectorAll('.exit-combobox-option');
                    if (activeIndex >= 0 && visibleOptions[activeIndex]) {
                        selectOption(visibleOptions[activeIndex]);
                    } else if (buttons.length > 0) {
                        selectOption(visibleOptions[0]);
                    }
                }
            } else if (event.key === 'Escape' && !results.classList.contains('d-none')) {
                event.stopPropagation();
                close();
            }
        });

        clearButton?.addEventListener('click', () => {
            input.value = '';
            hidden.value = '';
            clearInvalid();
            close();
            skipNextFocusRender = true;
            input.focus();
            skipNextFocusRender = false;
        });

        document.addEventListener('click', event => {
            if (!wrapper.contains(event.target)) close();
        });

        if (hidden.value) {
            const selected = options.find(option => option.value === hidden.value);
            if (selected) input.value = selected.label;
        }

        return { close, setInvalid, clearInvalid };
    }

    const customerCombo = createCombobox({
        input: customerSearch,
        hidden: customerValue,
        clearButton: customerClear,
        results: customerResults,
        feedback: customerFeedback,
        options: customerOptions,
        emptyText: 'No se encontraron clientes con ese texto.',
    });

    const vehicleCombo = createCombobox({
        input: vehicleSearch,
        hidden: vehicleValue,
        clearButton: vehicleClear,
        results: vehicleResults,
        feedback: vehicleFeedback,
        options: vehicleOptions,
        emptyText: 'No se encontraron placas o conductores con ese texto.',
    });

    function toggleRole() {
        const value = role.value;
        client.classList.toggle('d-none', value !== 'CLIENTE' && value !== 'PLACA');
        plate.classList.toggle('d-none', value !== 'PLACA');
        customerSearch.required = value === 'CLIENTE';
        vehicleSearch.required = value === 'PLACA';
        customerCombo.close();
        vehicleCombo.close();
        customerCombo.clearInvalid();
        vehicleCombo.clearInvalid();
    }

    function filterGroups() {
        const productId = product.value;
        const term = (groupSearch?.value || '').toLowerCase();
        const origin = currentOrigin().toLowerCase();
        Array.from(groups.options).forEach(option => {
            if (!option.value) return;
            const matchesProduct = productId === '' || option.dataset.product === productId;
            const matchesTerm = term === '' || option.textContent.toLowerCase().includes(term);
            const matchesOrigin = origin === '' || option.dataset.origin?.toLowerCase() === origin;
            option.hidden = !(matchesProduct && matchesTerm && matchesOrigin);
        });
        if (groups.selectedOptions[0]?.hidden) groups.value = '';
    }

    function addBarcode() {
        const value = barcode.value.trim();
        if (!value) return;
        addSerial(value);
        barcode.value = '';
        barcode.focus();
    }

    function renderSeals(data) {
        sealsList.innerHTML = '';
        const seals = data.seals || [];
        sealsCount.textContent = seals.length;
        sealsWrap.classList.toggle('d-none', groups.value === '');

        if (!seals.length) {
            sealsList.innerHTML = '<div class="text-muted small py-2">No hay precintos disponibles en este empaque para la regional y el rol seleccionados.</div>';
            return;
        }

        seals.forEach(seal => {
            const id = 'seal-' + @json($modalId) + '-' + seal.id;
            const wrapper = document.createElement('div');
            wrapper.className = 'form-check';
            wrapper.innerHTML = `
                <input class="form-check-input exit-seal-check" type="checkbox" value="${seal.serial}" id="${id}">
                <label class="form-check-label font-monospace" for="${id}">${seal.serial}</label>
                <span class="badge bg-light text-dark ms-1">${seal.status}</span>
            `;
            const checkbox = wrapper.querySelector('input');
            checkbox.checked = serialValues().includes(seal.serial);
            if (checkbox.checked) trackedSerials.add(seal.serial);
            checkbox.addEventListener('change', function () {
                this.checked ? addSerial(this.value) : removeSerial(this.value);
            });
            sealsList.appendChild(wrapper);
        });
    }

    function loadSeals() {
        if (!groups.value) {
            sealsWrap.classList.add('d-none');
            sealsList.innerHTML = '';
            sealsCount.textContent = '0';
            return;
        }

        const token = ++requestToken;
        const url = new URL(baseUrl + '/' + groups.value + '/precintos');
        url.searchParams.set('role', role.value);
        if (currentOrigin()) url.searchParams.set('origin_city_id', currentOrigin());

        fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
            .then(response => response.ok ? response.json() : Promise.reject(response))
            .then(data => { if (token === requestToken) renderSeals(data); })
            .catch(() => {
                if (token !== requestToken) return;
                sealsWrap.classList.remove('d-none');
                sealsList.innerHTML = '<div class="text-danger small py-2">No se pudieron cargar los precintos del empaque.</div>';
                sealsCount.textContent = '0';
            });
    }

    function onGroupChange() {
        clearTrackedSerials();
        const selected = groups.selectedOptions[0];
        if (selected && selected.dataset.product) {
            product.value = selected.dataset.product;
        }
        if (originSelect && selected && selected.dataset.origin) {
            const match = Array.from(originSelect.options).find(option => option.value === selected.dataset.origin);
            if (match) originSelect.value = match.value;
        }
        filterGroups();
        loadSeals();
    }

    role.addEventListener('change', function () {
        clearTrackedSerials();
        toggleRole();
        loadSeals();
    });
    product.addEventListener('change', filterGroups);
    groupSearch?.addEventListener('input', filterGroups);
    modal.querySelector('.exit-group-clear')?.addEventListener('click', function () {
        if (groupSearch) groupSearch.value = '';
        filterGroups();
    });
    groups.addEventListener('change', onGroupChange);
    originSelect?.addEventListener('change', function () {
        clearTrackedSerials();
        filterGroups();
        loadSeals();
    });
    barcode.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); addBarcode(); } });
    modal.querySelector('.exit-add-barcode').addEventListener('click', addBarcode);
    addAll?.addEventListener('click', function () {
        sealsList.querySelectorAll('.exit-seal-check').forEach(checkbox => {
            if (!checkbox.checked) {
                checkbox.checked = true;
                addSerial(checkbox.value);
            }
        });
    });
    form.addEventListener('submit', event => {
        let firstInvalid = null;
        if (role.value === 'CLIENTE' && !customerValue.value) {
            customerCombo.setInvalid('Selecciona un cliente de la lista.');
            firstInvalid = firstInvalid || customerSearch;
        }
        if (role.value === 'PLACA' && !vehicleValue.value) {
            vehicleCombo.setInvalid('Selecciona una placa de la lista.');
            firstInvalid = firstInvalid || vehicleSearch;
        }
        if (firstInvalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            firstInvalid.focus();
        }
    });
    toggleRole();
    filterGroups();
    if (groups.value) loadSeals();
});
@if($autoOpen ?? false)
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById(@json($modalId));
    if (modal && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
});
@endif
</script>
@endpush
