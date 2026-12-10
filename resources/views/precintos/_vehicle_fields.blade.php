<div class="row g-3">
    <div class="col-md-4"><label class="form-label">Placa <span class="text-danger">*</span></label><input name="plate" class="form-control" maxlength="20" required placeholder="ABC123"></div>
    <div class="col-md-8"><label class="form-label">Conductor</label><input name="driver" class="form-control" maxlength="150"></div>
    <div class="col-md-4"><label class="form-label">Documento</label><input name="document_number" class="form-control" maxlength="30"></div>
    <div class="col-md-4"><label class="form-label">Telefono</label><input name="phone" class="form-control" maxlength="30"></div>
    <div class="col-md-4"><label class="form-label">Tipologia</label><input name="typology" class="form-control" maxlength="100"></div>
    <div class="col-md-4"><label class="form-label">Estado</label><select name="status" class="form-select"><option value="ACTIVO">Activo</option><option value="INACTIVO">Inactivo</option></select></div>
    <div class="col-md-4"><label class="form-label">Cliente</label><select name="customer_id" class="form-select"><option value="">Sin cliente</option>@foreach($customers as $customer)<option value="{{ $customer->customer_id }}">{{ $customer->name }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label">Regional</label><select name="city_id" class="form-select"><option value="">Sin regional</option>@foreach($cities as $city)<option value="{{ $city->city_id }}">{{ $city->city_name }}</option>@endforeach</select></div>
</div>
