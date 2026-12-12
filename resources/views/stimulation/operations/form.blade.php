@extends('layouts.master')

@section('title', $op ? 'Edit Job '.$op->operation_no : 'New Stimulation Job')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\StimulationOperation as Op;
    $edit = (bool) $op;
    $val = fn ($k, $d = '') => old($k, $edit ? ($op->{$k} ?? $d) : ($preset[$k] ?? $d));
    $typeSel = old('operation_type', $edit ? $op->operation_type : ($preset['type'] ?? 'matrix_acidizing'));
    $wellSel = old('oil_string_id', $edit ? $op->oil_string_id : ($preset['well'] ?? ''));
    $pkgSel = old('equipment_package_id', $edit ? $op->equipment_package_id : ($preset['package'] ?? ''));
    $locked = $edit && $op->readings()->exists();
    $rows = old('stages') ?? ($edit ? $op->stages->map(fn ($s) => $s->only(['id', 'name', 'stage_type', 'fluid', 'chemical_id', 'planned_volume_bbl', 'planned_rate_bpm', 'planned_max_pressure_psi']))->all() : collect(Op::TYPES[$typeSel][4])->map(fn ($s) => ['name' => $s[0], 'stage_type' => $s[1]])->all());
    $templates = collect(Op::TYPES)->map(fn ($t) => collect($t[4])->map(fn ($s) => ['name' => $s[0], 'stage_type' => $s[1]])->all());
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>{{ $edit ? 'Edit' : 'New' }} <em>{{ $edit ? $op->operation_no : 'job' }}</em></h1>
            <div class="meta"><span>Plan the job, then start it when pumping begins — no approval is needed to run it. The supervisor approves the finished job.</span></div></div></div>
        <div class="actions"><a class="btn2" href="{{ $edit ? route('stimulation.operations.show', $op) : route('stimulation.operations.index') }}"><i class="fe fe-arrow-left"></i> Back</a></div>
    </div>

    @if($errors->any())<div class="err"><b><i class="fe fe-alert-circle"></i> Please fix the following:</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" style="display:block" action="{{ $edit ? route('stimulation.operations.update', $op) : route('stimulation.operations.store') }}">
        @csrf @if($edit) @method('PUT') @endif

        <div class="panel" style="margin-top:18px">
            <div class="ph num"><span class="n">1</span><div><h3 style="font-size:16px;font-weight:800;margin:0">The job</h3><small>What, where and with which package</small></div></div>
            <div class="f"><label class="lb"><i class="fe fe-tool"></i> Type of operation <b>*</b></label>
                <div class="tile">@foreach(Op::TYPES as $k => $t)<input type="radio" name="operation_type" id="ty_{{ $k }}" value="{{ $k }}" @checked($typeSel === $k)><label for="ty_{{ $k }}" style="--tc:{{ $t[2] }}"><i class="fe {{ $t[1] }}"></i> {{ $t[0] }}</label>@endforeach</div></div>
            <div class="row" style="margin-top:16px">
                <div class="f"><label class="lb" for="oil_string_id"><i class="fe fe-droplet"></i> Well <b>*</b></label>
                    <select class="fc" id="oil_string_id" name="oil_string_id" required @disabled($locked)><option value="">Select well…</option>@foreach($wells as $w)<option value="{{ $w->id }}" @selected($wellSel == $w->id)>{{ $w->name }}{{ $w->tower?->oilField ? ' — '.$w->tower->oilField->name : '' }}</option>@endforeach</select>@if($locked)<input type="hidden" name="oil_string_id" value="{{ $op->oil_string_id }}">@endif</div>
                <div class="f"><label class="lb" for="equipment_package_id"><i class="fe fe-package"></i> Package <b>*</b></label>
                    <select class="fc" id="equipment_package_id" name="equipment_package_id" required @disabled($locked)><option value="">Select package…</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected($pkgSel == $p->id)>{{ $p->name }}{{ $p->status !== 'available' ? ' ('.$p->status.')' : '' }}</option>@endforeach</select>@if($locked)<input type="hidden" name="equipment_package_id" value="{{ $op->equipment_package_id }}">@endif</div>
                <div class="f"><label class="lb" for="planned_date"><i class="fe fe-calendar"></i> Planned date</label><input class="fc" type="date" id="planned_date" name="planned_date" value="{{ old('planned_date', $edit ? $op->planned_date?->format('Y-m-d') : now()->format('Y-m-d')) }}"></div>
                <div class="f"><label class="lb" for="formation">Formation / reservoir</label><input class="fc" id="formation" name="formation" maxlength="120" value="{{ $val('formation') }}"></div>
            </div>
            <div class="f" style="margin-top:16px"><label class="lb" for="objective"><i class="fe fe-target"></i> Objective</label><textarea class="fc" id="objective" name="objective" rows="2" maxlength="2000" placeholder="e.g. Remove near-wellbore damage after a workover">{{ $val('objective') }}</textarea></div>
        </div>

        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">2</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Design limits</h3><small>Used for the pressure alerts and the wellbore animation</small></div></div>
            <div class="row">
                <div class="f"><label class="lb" for="interval_top_m">Interval top (m MD)</label><input class="fc" type="number" step="any" min="0" id="interval_top_m" name="interval_top_m" value="{{ $val('interval_top_m') }}"></div>
                <div class="f"><label class="lb" for="interval_bottom_m">Interval bottom (m MD)</label><input class="fc" type="number" step="any" min="0" id="interval_bottom_m" name="interval_bottom_m" value="{{ $val('interval_bottom_m') }}">@error('interval_bottom_m')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="max_treating_pressure_psi"><i class="fe fe-alert-triangle"></i> Max treating pressure (psi)</label><input class="fc" type="number" min="0" id="max_treating_pressure_psi" name="max_treating_pressure_psi" value="{{ $val('max_treating_pressure_psi') }}"></div>
                <div class="f"><label class="lb" for="design_rate_bpm">Design rate (bpm)</label><input class="fc" type="number" step="any" min="0" id="design_rate_bpm" name="design_rate_bpm" value="{{ $val('design_rate_bpm') }}"></div>
                <div class="f"><label class="lb" for="displacement_volume_bbl">Volume to reach the interval (bbl)</label><input class="fc" type="number" step="any" min="0" id="displacement_volume_bbl" name="displacement_volume_bbl" value="{{ $val('displacement_volume_bbl') }}" placeholder="Tubing / casing volume"></div>
            </div>
        </div>

        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">3</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Stages</h3><small>The fluids pumped, in order. Change the type above to load its usual stages.</small></div></div>
            @error('stages')<span class="em">{{ $message }}</span>@enderror
            <div id="stages">
                @foreach($rows as $i => $s)
                <div class="stage-row" data-i="{{ $i }}">
                    <input type="hidden" name="stages[{{ $i }}][id]" value="{{ $s['id'] ?? '' }}">
                    <input class="fc" name="stages[{{ $i }}][name]" maxlength="120" placeholder="Stage name" value="{{ $s['name'] ?? '' }}">
                    <select class="fc" name="stages[{{ $i }}][stage_type]">@foreach(Op::STAGE_TYPES as $k => $t)<option value="{{ $k }}" @selected(($s['stage_type'] ?? 'other') === $k)>{{ $t[0] }}</option>@endforeach</select>
                    <input class="fc" name="stages[{{ $i }}][fluid]" maxlength="160" placeholder="Fluid (e.g. 15% HCl)" value="{{ $s['fluid'] ?? '' }}">
                    <select class="fc" name="stages[{{ $i }}][chemical_id]"><option value="">Chemical…</option>@foreach($chemicals as $c)<option value="{{ $c->id }}" @selected(($s['chemical_id'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select>
                    <input class="fc" type="number" step="any" min="0" name="stages[{{ $i }}][planned_volume_bbl]" placeholder="Volume bbl" value="{{ $s['planned_volume_bbl'] ?? '' }}">
                    <input class="fc" type="number" step="any" min="0" name="stages[{{ $i }}][planned_rate_bpm]" placeholder="Rate bpm" value="{{ $s['planned_rate_bpm'] ?? '' }}">
                    <input class="fc" type="number" min="0" name="stages[{{ $i }}][planned_max_pressure_psi]" placeholder="Max psi" value="{{ $s['planned_max_pressure_psi'] ?? '' }}">
                    <button type="button" class="btn2 rm" title="Remove stage">&times;</button>
                </div>
                @endforeach
            </div>
            <button type="button" class="btn2" id="addStage"><i class="fe fe-plus"></i> Add stage</button>
        </div>

        <div class="bar"><span class="hint">@if($edit)Editing the plan does not touch recorded pumping data.@else"Save &amp; start now" begins the job immediately.@endif</span><span class="sp"></span>
            <a class="btn2" href="{{ $edit ? route('stimulation.operations.show', $op) : route('stimulation.operations.index') }}">Cancel</a>
            <button class="btn2" type="submit"><i class="fe fe-save"></i> {{ $edit ? 'Save changes' : 'Save plan' }}</button>
            @unless($edit)<button class="btn2 p" type="submit" name="start_now" value="1"><i class="fe fe-play"></i> Save &amp; start now</button>@endunless</div>
    </form>
</div>
<style>
.ofp .stage-row { display:grid; grid-template-columns:1.3fr 1fr 1.2fr 1.1fr .7fr .6fr .6fr auto; gap:8px; margin-bottom:10px; align-items:center; }
.ofp .stage-row .fc { height:40px; font-size:13px; border-radius:12px; padding:0 10px; }
.ofp .stage-row select.fc { padding-right:26px; }
@media (max-width:1200px) { .ofp .stage-row { grid-template-columns:1fr 1fr; } }
</style>
<script>
(function () {
    var templates = @json($templates), edit = @json($edit), box = document.getElementById('stages'), touched = edit;
    var types = @json(collect(Op::STAGE_TYPES)->map(fn ($t) => $t[0])), chems = @json($chemicals->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values());
    function row(i, s) {
        var d = document.createElement('div'); d.className = 'stage-row'; d.dataset.i = i; s = s || {};
        var topts = Object.keys(types).map(function (k) { return '<option value="' + k + '"' + (s.stage_type === k ? ' selected' : '') + '>' + types[k] + '</option>'; }).join('');
        var copts = '<option value="">Chemical…</option>' + chems.map(function (c) { return '<option value="' + c.id + '">' + c.name.replace(/</g, '&lt;') + '</option>'; }).join('');
        d.innerHTML = '<input type="hidden" name="stages[' + i + '][id]" value=""><input class="fc" name="stages[' + i + '][name]" maxlength="120" placeholder="Stage name" value="' + (s.name || '').replace(/"/g, '&quot;') + '">' +
            '<select class="fc" name="stages[' + i + '][stage_type]">' + topts + '</select><input class="fc" name="stages[' + i + '][fluid]" maxlength="160" placeholder="Fluid (e.g. 15% HCl)">' +
            '<select class="fc" name="stages[' + i + '][chemical_id]">' + copts + '</select><input class="fc" type="number" step="any" min="0" name="stages[' + i + '][planned_volume_bbl]" placeholder="Volume bbl">' +
            '<input class="fc" type="number" step="any" min="0" name="stages[' + i + '][planned_rate_bpm]" placeholder="Rate bpm"><input class="fc" type="number" min="0" name="stages[' + i + '][planned_max_pressure_psi]" placeholder="Max psi">' +
            '<button type="button" class="btn2 rm" title="Remove stage">&times;</button>';
        return d;
    }
    var next = box.children.length + 100;
    box.addEventListener('input', function () { touched = true; });
    box.addEventListener('click', function (e) { if (e.target.closest('.rm')) { e.target.closest('.stage-row').remove(); touched = true; } });
    document.getElementById('addStage').addEventListener('click', function () { box.appendChild(row(next++)); touched = true; });
    document.querySelectorAll('input[name=operation_type]').forEach(function (r) {
        r.addEventListener('change', function () {
            if (touched && !confirm('Replace the stages below with the usual stages for this type?')) return;
            box.innerHTML = ''; (templates[r.value] || []).forEach(function (s) { box.appendChild(row(next++, s)); }); touched = false;
        });
    });
})();
</script>
@endsection
