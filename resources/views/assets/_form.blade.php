<div class="asset-form-grid">
@if($kind === 'towers')<div class="full">
<label for="oil_field_id">Oil field *</label>
<select id="oil_field_id" name="oil_field_id" required>
<option value="">Select field</option>@foreach($oilFields as $field)<option value="{{ $field->id }}" @selected(old('oil_field_id', $asset?->oil_field_id ?? request('oil_field_id')) == $field->id)>{{ $field->name }} · {{ $field->envLabel() }}</option>@endforeach</select>
</div>@endif
@if($kind === 'oil_strings')<div class="full">
<label for="tower_id">Tower / site *</label>
<select id="tower_id" name="tower_id" required>
<option value="">Select tower / site</option>@foreach($towers as $tower)<option value="{{ $tower->id }}" @selected(old('tower_id', $asset?->tower_id ?? request('tower_id')) == $tower->id)>{{ $tower->oilField?->name }} / {{ $tower->name }} · {{ $tower->typeLabel() }}</option>@endforeach</select>
</div>@endif
<div>
<label for="name">Name *</label>
<input id="name" name="name" maxlength="255" value="{{ old('name', $asset?->name) }}" required autofocus>
</div>
<div>
<label for="code">Unique code *</label>
<input id="code" name="code" maxlength="255" value="{{ old('code', $asset?->code) }}" required>
</div>
@if($kind === 'oil_fields')
<div>
<label for="environment">Environment</label>
<select id="environment" name="environment">
<option value="">Unclassified</option>@foreach(\App\Models\OilField::ENVIRONMENTS as $key=>$meta)<option value="{{ $key }}" @selected(old('environment', $asset?->environment) === $key)>{{ $meta[0] }}</option>@endforeach</select>
</div>
<div>
<label for="location">Area / location note</label>
<input id="location" name="location" maxlength="255" value="{{ old('location', $asset?->location) }}">
</div>
<div>
<label for="latitude">Latitude</label>
<input id="latitude" name="latitude" type="number" min="-90" max="90" step="0.000001" value="{{ old('latitude', $asset?->latitude) }}">
</div>
<div>
<label for="longitude">Longitude</label>
<input id="longitude" name="longitude" type="number" min="-180" max="180" step="0.000001" value="{{ old('longitude', $asset?->longitude) }}">
</div>
<div id="depth-field">
<label for="water_depth_m">Water depth (m)</label>
<input id="water_depth_m" name="water_depth_m" type="number" min="0" max="5000" step="0.1" value="{{ old('water_depth_m', $asset?->water_depth_m) }}">
<small>Applies to offshore and shallow-water fields.</small>
</div>
@endif
@if($kind === 'towers')<div>
<label for="tower_type">Site type *</label>
<select id="tower_type" name="tower_type" required>@foreach(\App\Models\Tower::TYPES as $key=>$meta)<option value="{{ $key }}" @selected(old('tower_type', $asset?->tower_type ?? 'wellhead_tower') === $key)>{{ $meta[0] }}</option>@endforeach</select>
</div>@endif
@if($kind === 'oil_strings')<div>
<label for="string_number">String number</label>
<input id="string_number" name="string_number" type="number" min="1" max="99" value="{{ old('string_number', $asset?->string_number) }}">
<small>Optional number from 1 to 99.</small>
</div>@endif
<div>
<label for="status">Status *</label>
<select id="status" name="status" required>@foreach(['active','maintenance','inactive'] as $status)<option value="{{ $status }}" @selected(old('status', $asset?->status ?? 'active') === $status)>{{ ucfirst($status) }}</option>@endforeach</select>
</div>
<div class="full">
<label for="description">Description</label>
<textarea id="description" name="description" rows="4">{{ old('description', $asset?->description) }}</textarea>
</div>
</div>
@if($kind === 'oil_fields')<script>document.addEventListener('DOMContentLoaded',function(){const env=document.getElementById('environment'),box=document.getElementById('depth-field'),input=document.getElementById('water_depth_m');function update(){const water=['offshore','nearshore'].includes(env.value);box.hidden=!water;input.disabled=!water;}env.addEventListener('change',update);update();});</script>@endif
