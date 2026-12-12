@extends('layouts.master')

@section('title', 'New Supply Request')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php $old = old('lines', [['chemical_id' => '', 'quantity' => '']]); @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>New supply <em>request</em></h1>
            <div class="meta"><span>Ask the main warehouses for chemicals to be delivered to a site. A supervisor approves it.</span></div></div></div>
        <div class="actions"><a class="btn2" href="{{ route('stimulation.requests.index') }}"><i class="fe fe-arrow-left"></i> Back</a></div>
    </div>
    @if($errors->any())<div class="err"><b><i class="fe fe-alert-circle"></i> Please fix the following:</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('stimulation.requests.store') }}" style="display:block">@csrf
        <div class="panel" style="margin-top:18px">
            <div class="ph num"><span class="n">1</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Delivery</h3><small>Where and when</small></div></div>
            <div class="row">
                <div class="f"><label class="lb" for="tower_id">Deliver to site <b>*</b></label><select class="fc" id="tower_id" name="tower_id" required><option value="">Select…</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected(old('tower_id') == $s->id)>{{ $s->name }}{{ $s->oilField ? ' — '.$s->oilField->name : '' }}</option>@endforeach</select></div>
                <div class="f"><label class="lb" for="equipment_package_id">For package</label><select class="fc" id="equipment_package_id" name="equipment_package_id"><option value="">— none —</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected(old('equipment_package_id') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                <div class="f"><label class="lb" for="needed_by">Needed by</label><input class="fc" type="date" id="needed_by" name="needed_by" min="{{ now()->toDateString() }}" value="{{ old('needed_by') }}"></div>
            </div>
        </div>
        <div class="panel" style="margin-top:16px">
            <div class="ph num"><span class="n">2</span><div><h3 style="font-size:16px;font-weight:800;margin:0">Chemicals</h3><small>Quantities are in each chemical's own unit</small></div></div>
            <div id="lines">
                @foreach($old as $i => $row)
                <div class="spec-row" style="grid-template-columns:2fr 1fr auto"><select class="fc" name="lines[{{ $i }}][chemical_id]"><option value="">Select chemical…</option>@foreach($chemicals as $c)<option value="{{ $c->id }}" @selected(($row['chemical_id'] ?? '') == $c->id)>{{ $c->name }} ({{ $c->unit }})</option>@endforeach</select>
                    <input class="fc" type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" placeholder="Quantity" value="{{ $row['quantity'] ?? '' }}"><button type="button" class="btn2" onclick="this.parentNode.remove()">Remove</button></div>
                @endforeach
            </div>
            <button type="button" class="btn2" id="addLine"><i class="fe fe-plus"></i> Add chemical</button>
            <div class="f" style="margin-top:16px"><label class="lb" for="notes">Notes</label><textarea class="fc" id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
        </div>
        <div class="bar"><span class="sp"></span><a class="btn2" href="{{ route('stimulation.requests.index') }}">Cancel</a><button class="btn2 p" type="submit"><i class="fe fe-send"></i> Send for approval</button></div>
    </form>
</div>
<script>
(function () {
    var i = {{ count($old) }}, tpl = document.querySelector('#lines .spec-row');
    document.getElementById('addLine').addEventListener('click', function () {
        var row = tpl.cloneNode(true);
        row.querySelectorAll('select, input').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = ''; });
        i++; document.getElementById('lines').appendChild(row);
    });
})();
</script>
@endsection
