@extends('layouts.master')

@section('title', $chemical ? 'Edit Chemical' : 'Add Chemical')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\Chemical as Chem;
    $edit = (bool) $chemical;
    $val = fn ($k, $d = '') => old($k, $edit ? ($chemical->{$k} ?? $d) : $d);
    $locked = $edit && $chemical->movements()->exists();
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>{{ $edit ? 'Edit' : 'Add' }} <em>chemical</em></h1>
            <div class="meta"><span>One fixed unit per chemical — every quantity in the system uses it.</span></div></div></div>
        <div class="actions"><a class="btn2" href="{{ $edit ? route('stimulation.chemicals.show', $chemical) : route('stimulation.chemicals.index') }}"><i class="fe fe-arrow-left"></i> Back</a></div>
    </div>

    @if($errors->any())<div class="err"><b><i class="fe fe-alert-circle"></i> Please fix the following:</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" style="display:block" action="{{ $edit ? route('stimulation.chemicals.update', $chemical) : route('stimulation.chemicals.store') }}">
        @csrf @if($edit) @method('PUT') @endif
        <div class="panel" style="margin-top:18px">
            <div class="ph num"><span class="n">1</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Identity</h3><small>What it is</small></div></div>
            <div class="f"><label class="lb"><i class="fe fe-droplet"></i> Category <b>*</b></label>
                <div class="tile">@foreach(Chem::CATEGORIES as $k => $c)<input type="radio" name="category" id="c_{{ $k }}" value="{{ $k }}" @checked($val('category', 'acid') === $k)><label for="c_{{ $k }}" style="--tc:{{ $c[1] }}">{{ $c[0] }}</label>@endforeach</div></div>
            <div class="row" style="margin-top:16px">
                <div class="f"><label class="lb" for="code"><i class="fe fe-hash"></i> Code <b>*</b></label><input class="fc" id="code" name="code" required maxlength="60" value="{{ $val('code') }}" placeholder="e.g. CHM-HCL15">@error('code')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="name"><i class="fe fe-type"></i> Name <b>*</b></label><input class="fc" id="name" name="name" required maxlength="160" value="{{ $val('name') }}" placeholder="e.g. Hydrochloric acid 15%">@error('name')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="concentration">Concentration / grade</label><input class="fc" id="concentration" name="concentration" maxlength="80" value="{{ $val('concentration') }}" placeholder="e.g. 15% HCl"></div>
                <div class="f"><label class="lb" for="hazard_class">Hazard class</label><input class="fc" id="hazard_class" name="hazard_class" maxlength="80" value="{{ $val('hazard_class') }}" placeholder="e.g. Corrosive, class 8"></div>
            </div>
        </div>
        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">2</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Measure &amp; stock rules</h3><small>Unit cannot change after stock has moved</small></div></div>
            <div class="row">
                <div class="f"><label class="lb" for="unit">Unit <b>*</b></label><select class="fc" id="unit" name="unit" @disabled($locked)>@foreach(Chem::UNITS as $u)<option value="{{ $u }}" @selected($val('unit', 'gal') === $u)>{{ $u }}</option>@endforeach</select>@if($locked)<input type="hidden" name="unit" value="{{ $chemical->unit }}">@endif @error('unit')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="density_sg">Density (SG)</label><input class="fc" type="number" step="any" min="0" id="density_sg" name="density_sg" value="{{ $val('density_sg') }}"></div>
                <div class="f"><label class="lb" for="reorder_level"><i class="fe fe-alert-triangle"></i> Reorder level (per site)</label><input class="fc" type="number" step="any" min="0" id="reorder_level" name="reorder_level" value="{{ $val('reorder_level') }}" placeholder="Alert when usable stock falls below">@error('reorder_level')<span class="em">{{ $message }}</span>@enderror</div>
                <div class="f"><label class="lb" for="is_active">Status</label><select class="fc" id="is_active" name="is_active"><option value="1" @selected($val('is_active', true))>Active</option><option value="0" @selected(! $val('is_active', true))>Inactive</option></select></div>
            </div>
            <div class="f" style="margin-top:16px"><label class="lb" for="storage_notes"><i class="fe fe-file-text"></i> Storage &amp; handling notes</label><textarea class="fc" id="storage_notes" name="storage_notes" rows="3" maxlength="2000">{{ $val('storage_notes') }}</textarea></div>
        </div>
        <div class="bar"><span class="hint">Fields marked * are required.</span><span class="sp"></span>
            <a class="btn2" href="{{ $edit ? route('stimulation.chemicals.show', $chemical) : route('stimulation.chemicals.index') }}">Cancel</a>
            <button class="btn2 p" type="submit"><i class="fe fe-save"></i> {{ $edit ? 'Save changes' : 'Add chemical' }}</button></div>
    </form>
</div>
@endsection
