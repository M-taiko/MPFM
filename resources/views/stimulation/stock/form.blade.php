@extends('layouts.master')

@section('title', ['receipt' => 'Receive Stock', 'load' => 'Load Onto Package', 'return' => 'Return From Package', 'adjustment' => 'Adjust Stock'][$type])

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    $meta = [
        'receipt' => ['Receive', 'stock', 'Record chemicals arriving at a site from a main company warehouse.', 'fe-download'],
        'load' => ['Load', 'onto a package', 'Move chemicals from a site store on board a package. The oldest expiry goes first.', 'fe-upload'],
        'return' => ['Return', 'from a package', 'Unused chemicals come back to the site store, into the batches they were loaded from.', 'fe-corner-up-left'],
        'adjustment' => ['Adjust', 'stock', 'Correct a batch after a count. The ledger keeps the change and the reason.', 'fe-sliders'],
    ][$type];
    $nowLocal = now('Asia/Dubai')->format('Y-m-d\TH:i');
    $sel = fn ($k) => old($k, $preset[$k] ?? ($k === 'chemical_id' ? ($preset['chemical'] ?? null) : null));
    $chemSel = old('chemical_id', $line?->chemical_id ?? ($preset['chemical'] ?? null));
    $siteSel = old('tower_id', $line?->request?->tower_id ?? ($preset['site'] ?? null));
    $pkgSel = old('equipment_package_id', $line?->request?->equipment_package_id ?? ($preset['package'] ?? null));
    $unitOf = $chemicals->pluck('unit', 'id');
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>{{ $meta[0] }} <em>{{ $meta[1] }}</em></h1>
            <div class="meta"><span>{{ $meta[2] }}</span></div></div></div>
        <div class="actions"><a class="btn2" href="{{ route('stimulation.stock.index') }}"><i class="fe fe-arrow-left"></i> Back</a></div>
    </div>

    @if($errors->any())<div class="err"><b><i class="fe fe-alert-circle"></i> Please fix the following:</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('stimulation.stock.store') }}" style="display:block">
        @csrf <input type="hidden" name="type" value="{{ $type }}">
        <div class="panel" style="margin-top:18px">
            <div class="ph num"><span class="n"><i class="fe {{ $meta[3] }}" style="font-size:15px"></i></span><div><h3 style="font-size:16px;font-weight:800;margin:0">{{ ucfirst($type) }} details</h3><small id="hint">&nbsp;</small></div></div>
            <div class="row">
            @if($type === 'adjustment')
                <div class="f" style="grid-column:1/-1"><label class="lb" for="chemical_lot_id">Batch <b>*</b></label>
                    <select class="fc" id="chemical_lot_id" name="chemical_lot_id" required><option value="">Select a batch…</option>
                        @foreach($lots as $l)<option value="{{ $l->id }}" @selected(old('chemical_lot_id') == $l->id)>{{ $l->chemical->name }} · batch {{ $l->batch_no }} · {{ $l->site?->name }} · {{ rtrim(rtrim(number_format($l->remaining, 3), '0'), '.') }} {{ $l->chemical->unit }}</option>@endforeach
                    </select></div>
                <div class="f"><label class="lb" for="quantity">Change (+ adds, − removes) <b>*</b></label><input class="fc" type="number" step="any" id="quantity" name="quantity" required value="{{ old('quantity') }}" placeholder="e.g. -12.5"></div>
            @else
                <div class="f"><label class="lb" for="chemical_id">Chemical <b>*</b></label>
                    <select class="fc" id="chemical_id" name="chemical_id" required><option value="">Select…</option>@foreach($chemicals as $c)<option value="{{ $c->id }}" data-unit="{{ $c->unit }}" @selected($chemSel == $c->id)>{{ $c->name }} ({{ $c->unit }})</option>@endforeach</select></div>
                @if($type !== 'return')
                <div class="f"><label class="lb" for="tower_id">Site <b>*</b></label>
                    <select class="fc" id="tower_id" name="tower_id" required><option value="">Select…</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected($siteSel == $s->id)>{{ $s->name }}{{ $s->oilField ? ' — '.$s->oilField->name : '' }}</option>@endforeach</select></div>
                @endif
                @if($type !== 'receipt')
                <div class="f"><label class="lb" for="equipment_package_id">Package <b>*</b></label>
                    <select class="fc" id="equipment_package_id" name="equipment_package_id" required><option value="">Select…</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected($pkgSel == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                @endif
                <div class="f"><label class="lb" for="quantity">Quantity <b>*</b> <span id="unitTag" style="color:var(--cyan)"></span></label><input class="fc" type="number" step="any" min="0" id="quantity" name="quantity" required value="{{ old('quantity', $line ? max(0, round($line->quantity - $line->receivedQuantity(), 3)) : '') }}"></div>
            @endif
            @if($type === 'receipt')
                <div class="f"><label class="lb" for="batch_no">Batch no.</label><input class="fc" id="batch_no" name="batch_no" maxlength="80" value="{{ old('batch_no') }}" placeholder="From the delivery note"></div>
                <div class="f"><label class="lb" for="expires_on">Expiry date</label><input class="fc" type="date" id="expires_on" name="expires_on" min="{{ now()->toDateString() }}" value="{{ old('expires_on') }}"></div>
                <div class="f"><label class="lb" for="source_warehouse">Main warehouse</label><input class="fc" id="source_warehouse" name="source_warehouse" maxlength="120" value="{{ old('source_warehouse') }}" placeholder="e.g. Central Store — Abu Dhabi"></div>
                <div class="f"><label class="lb" for="reference_no">Delivery note / waybill</label><input class="fc" id="reference_no" name="reference_no" maxlength="80" value="{{ old('reference_no') }}"></div>
                <div class="f" style="grid-column:1/-1"><label class="lb" for="chemical_request_line_id">Against request</label>
                    <select class="fc" id="chemical_request_line_id" name="chemical_request_line_id"><option value="">— not linked to a request —</option>
                        @foreach($lines as $l)<option value="{{ $l->id }}" data-chemical="{{ $l->chemical_id }}" data-site="{{ $l->request->tower_id }}" @selected(old('chemical_request_line_id', $line?->id) == $l->id)>{{ $l->request->request_no }} · {{ $l->chemical->name }} · {{ rtrim(rtrim(number_format($l->outstanding, 3), '0'), '.') }} {{ $l->chemical->unit }} still due at {{ $l->request->site?->name }}</option>@endforeach
                    </select></div>
            @endif
            @if($type === 'load')
                <div class="f" style="grid-column:1/-1"><label class="lb" for="chemical_lot_id">Specific batch (optional)</label>
                    <select class="fc" id="chemical_lot_id" name="chemical_lot_id"><option value="">Oldest expiry first (recommended)</option>
                        @foreach($lots->reject->isExpired() as $l)<option value="{{ $l->id }}" data-chemical="{{ $l->chemical_id }}" data-site="{{ $l->tower_id }}" @selected(old('chemical_lot_id') == $l->id)>{{ $l->chemical->name }} · {{ $l->batch_no }} · {{ $l->site?->name }} · {{ rtrim(rtrim(number_format($l->remaining, 3), '0'), '.') }} {{ $l->chemical->unit }}{{ $l->expires_on ? ' · exp '.$l->expires_on->format('d M Y') : '' }}</option>@endforeach
                    </select></div>
            @endif
                <div class="f"><label class="lb" for="occurred_at">When <b>*</b></label><input class="fc" type="datetime-local" id="occurred_at" name="occurred_at" required max="{{ $nowLocal }}" value="{{ old('occurred_at', $nowLocal) }}"></div>
            </div>
            <div class="f" style="margin-top:16px"><label class="lb" for="notes">{{ $type === 'adjustment' ? 'Reason' : 'Notes' }} @if($type === 'adjustment')<b>*</b>@endif</label><textarea class="fc" id="notes" name="notes" rows="2" maxlength="2000" @required($type === 'adjustment')>{{ old('notes') }}</textarea></div>
        </div>
        <div class="bar"><span class="hint">Entries cannot be edited later — a mistake is fixed with an adjustment.</span><span class="sp"></span>
            <a class="btn2" href="{{ route('stimulation.stock.index') }}">Cancel</a><button class="btn2 p" type="submit"><i class="fe {{ $meta[3] }}"></i> Record {{ $type }}</button></div>
    </form>
</div>
<script>
(function () {
    var type = @json($type), avail = @json($availability), onboard = @json($onboard), units = @json($unitOf);
    var chem = document.getElementById('chemical_id'), site = document.getElementById('tower_id'), pkg = document.getElementById('equipment_package_id');
    var hint = document.getElementById('hint'), tag = document.getElementById('unitTag'), lot = document.getElementById('chemical_lot_id'), line = document.getElementById('chemical_request_line_id');
    function refresh() {
        var c = chem && chem.value, s = site && site.value, p = pkg && pkg.value, u = c ? (units[c] || '') : '';
        if (tag) tag.textContent = u ? '(' + u + ')' : '';
        var msg = '';
        if (type === 'load' && c && s) { msg = 'Usable at this site: ' + (((avail[c] || {})[s]) || 0) + ' ' + u; }
        if (type === 'return' && c && p) { msg = 'Carried by this package: ' + (((onboard[p] || {})[c]) || 0) + ' ' + u; }
        if (hint && msg) hint.textContent = msg;
        if (type === 'load' && lot) Array.prototype.forEach.call(lot.options, function (o) { if (!o.value) return; o.hidden = !(c && s && o.dataset.chemical === c && o.dataset.site === s); if (o.hidden && o.selected) lot.value = ''; });
    }
    [chem, site, pkg].forEach(function (el) { if (el) el.addEventListener('change', refresh); });
    if (line) line.addEventListener('change', function () { var o = line.options[line.selectedIndex]; if (o && o.dataset.chemical) { chem.value = o.dataset.chemical; site.value = o.dataset.site; refresh(); } });
    refresh();
})();
</script>
@endsection
