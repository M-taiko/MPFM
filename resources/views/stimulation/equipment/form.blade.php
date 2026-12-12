@extends('layouts.master')

@section('title', $equipment ? 'Edit Stimulation Equipment' : 'Register Stimulation Equipment')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\StimulationEquipment as Eq;
    $edit = (bool) $equipment;
    $val = fn ($k, $d = '') => old($k, $edit ? ($equipment->{$k} ?? $d) : $d);
    $date = fn ($k) => old($k, $edit && $equipment->{$k} ? $equipment->{$k}->format('Y-m-d') : '');
    $typeSel = $val('equipment_type', 'pump_unit');
    $specs = old('spec_keys') ? collect(old('spec_keys'))->map(fn ($k, $i) => [$k, old('spec_values')[$i] ?? ''])->all() : ($edit ? collect($equipment->specs ?? [])->map(fn ($v, $k) => [$k, $v])->values()->all() : []);
    if (! $specs) { $specs = [['', '']]; }
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation Department</div>
                <h1>{{ $edit ? 'Edit' : 'Register' }} <em>equipment</em></h1>
                <div class="meta"><span>Identity, ratings and certification of one piece of stimulation equipment.</span></div>
            </div>
        </div>
        <div class="actions"><a class="btn2" href="{{ $edit ? route('stimulation.equipment.show', $equipment) : route('stimulation.equipment.index') }}"><i class="fe fe-arrow-left"></i> Back</a></div>
    </div>

    @if($errors->any())
        <div class="err"><b><i class="fe fe-alert-circle"></i> Please fix the following:</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" style="display:block" action="{{ $edit ? route('stimulation.equipment.update', $equipment) : route('stimulation.equipment.store') }}">
        @csrf
        @if($edit) @method('PUT') @endif

        <div class="panel" style="margin-top:18px">
            <div class="ph num"><span class="n">1</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Identity</h3><small>What it is</small></div></div>
            <div class="f"><label class="lb"><i class="fe fe-tool"></i> Equipment type <b>*</b></label>
                <div class="tile">@foreach(Eq::TYPES as $k => $t)<input type="radio" name="equipment_type" id="t_{{ $k }}" value="{{ $k }}" @checked($typeSel === $k)><label for="t_{{ $k }}" style="--tc:{{ $t[2] }}"><i class="fe {{ $t[1] }}"></i> {{ $t[0] }}</label>@endforeach</div>
                @error('equipment_type')<span class="em">{{ $message }}</span>@enderror</div>
            <div class="row" style="margin-top:16px">
                <div class="f"><label class="lb" for="code"><i class="fe fe-hash"></i> Asset code <b>*</b></label><input class="fc" id="code" name="code" required maxlength="60" value="{{ $val('code') }}" placeholder="e.g. STM-PU-01">@error('code')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="name"><i class="fe fe-type"></i> Name <b>*</b></label><input class="fc" id="name" name="name" required maxlength="160" value="{{ $val('name') }}" placeholder="e.g. Pumping unit 1">@error('name')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="serial_number"><i class="fe fe-key"></i> Serial number</label><input class="fc" id="serial_number" name="serial_number" maxlength="120" value="{{ $val('serial_number') }}">@error('serial_number')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="manufacturer"><i class="fe fe-briefcase"></i> Manufacturer</label><input class="fc" id="manufacturer" name="manufacturer" maxlength="120" value="{{ $val('manufacturer') }}"></div>
                <div class="f"><label class="lb" for="equipment_model"><i class="fe fe-box"></i> Model</label><input class="fc" id="equipment_model" name="equipment_model" maxlength="120" value="{{ $val('equipment_model') }}"></div>
                <div class="f"><label class="lb" for="year_built"><i class="fe fe-calendar"></i> Year built</label><input class="fc" type="number" id="year_built" name="year_built" min="1950" max="{{ date('Y') + 1 }}" value="{{ $val('year_built') }}">@error('year_built')<span class="em">{{ $message }}</span>@enderror</div>
            </div>
        </div>

        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">2</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Capacity &amp; ratings</h3><small>Leave blank what does not apply</small></div></div>
            <div class="row">
                <div class="f"><label class="lb" for="capacity"><i class="fe fe-database"></i> Capacity</label><input class="fc" type="number" step="any" min="0" id="capacity" name="capacity" value="{{ $val('capacity') }}">@error('capacity')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="capacity_unit">Capacity unit</label><select class="fc" id="capacity_unit" name="capacity_unit"><option value="">—</option>@foreach(Eq::CAPACITY_UNITS as $u)<option value="{{ $u }}" @selected($val('capacity_unit') === $u)>{{ $u }}</option>@endforeach</select></div>
                <div class="f"><label class="lb" for="max_pressure_psi"><i class="fe fe-gauge"></i> Max working pressure (psi)</label><input class="fc" type="number" min="0" id="max_pressure_psi" name="max_pressure_psi" value="{{ $val('max_pressure_psi') }}">@error('max_pressure_psi')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="max_rate_bpm"><i class="fe fe-activity"></i> Max rate (bpm)</label><input class="fc" type="number" step="any" min="0" id="max_rate_bpm" name="max_rate_bpm" value="{{ $val('max_rate_bpm') }}"></div>
                <div class="f"><label class="lb" for="rated_hhp"><i class="fe fe-zap"></i> Rated HHP</label><input class="fc" type="number" min="0" id="rated_hhp" name="rated_hhp" value="{{ $val('rated_hhp') }}"></div>
            </div>
            <div class="f" style="margin-top:16px"><label class="lb"><i class="fe fe-list"></i> Other specifications</label>
                <div id="specs">@foreach($specs as [$k, $v])<div class="spec-row"><input class="fc" name="spec_keys[]" placeholder="e.g. Plunger size" maxlength="60" value="{{ $k }}"><input class="fc" name="spec_values[]" placeholder="e.g. 3.5 in" maxlength="160" value="{{ $v }}"><button type="button" class="btn2" onclick="this.parentNode.remove()">Remove</button></div>@endforeach</div>
                <button type="button" class="btn2" id="addSpec"><i class="fe fe-plus"></i> Add specification</button></div>
        </div>

        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">3</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Certification &amp; status</h3><small>Drives the readiness checks of its package</small></div></div>
            <div class="row">
                <div class="f"><label class="lb" for="certificate_no"><i class="fe fe-award"></i> Certificate no.</label><input class="fc" id="certificate_no" name="certificate_no" maxlength="80" value="{{ $val('certificate_no') }}"></div>
                <div class="f"><label class="lb" for="certificate_expires_on"><i class="fe fe-calendar"></i> Certificate expires</label><input class="fc" type="date" id="certificate_expires_on" name="certificate_expires_on" value="{{ $date('certificate_expires_on') }}"></div>
                <div class="f"><label class="lb" for="last_inspection_on">Last inspection</label><input class="fc" type="date" id="last_inspection_on" name="last_inspection_on" value="{{ $date('last_inspection_on') }}"></div>
                <div class="f"><label class="lb" for="next_inspection_on">Next inspection due</label><input class="fc" type="date" id="next_inspection_on" name="next_inspection_on" value="{{ $date('next_inspection_on') }}"></div>
                <div class="f"><label class="lb" for="status"><i class="fe fe-flag"></i> Status <b>*</b></label><select class="fc" id="status" name="status">@foreach(Eq::STATUSES as $k => $l)<option value="{{ $k }}" @selected($val('status', 'active') === $k)>{{ $l }}</option>@endforeach</select></div>
            </div>
            <div class="f" style="margin-top:16px"><label class="lb" for="notes"><i class="fe fe-file-text"></i> Notes</label><textarea class="fc" id="notes" name="notes" rows="3" maxlength="3000">{{ $val('notes') }}</textarea></div>
        </div>

        <div class="bar"><span class="hint">Fields marked * are required.</span><span class="sp"></span>
            <a class="btn2" href="{{ $edit ? route('stimulation.equipment.show', $equipment) : route('stimulation.equipment.index') }}">Cancel</a>
            <button class="btn2 p" type="submit"><i class="fe fe-save"></i> {{ $edit ? 'Save changes' : 'Register equipment' }}</button></div>
    </form>
</div>
<script>
document.getElementById('addSpec').addEventListener('click', function () {
    var row = document.createElement('div'); row.className = 'spec-row';
    row.innerHTML = '<input class="fc" name="spec_keys[]" maxlength="60" placeholder="Specification"><input class="fc" name="spec_values[]" maxlength="160" placeholder="Value"><button type="button" class="btn2" onclick="this.parentNode.remove()">Remove</button>';
    document.getElementById('specs').appendChild(row);
});
</script>
@endsection
