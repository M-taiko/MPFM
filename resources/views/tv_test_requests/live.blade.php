@extends('layouts.master')
@section('title', 'Live Well Test — Request #'.$tvTestRequest->id)
@section('css')
@include('assets._style')
<style>
.live-panel .live-editor input{min-width:125px}.live-panel .live-editor input[type=datetime-local]{min-width:220px}.live-panel .live-editor th{white-space:normal;min-width:120px}.live-panel .live-editor td{padding:7px}.live-panel .live-status{display:inline-flex;gap:8px;align-items:center;color:#69e3be}.live-panel .live-status::before{content:'';width:9px;height:9px;background:currentColor;border-radius:50%}.live-panel .live-status.offline{color:#fbbf24}.live-panel fieldset{border:0;padding:0;min-width:0}.live-panel [hidden]{display:none!important}.live-panel .live-help{font-size:12px;line-height:1.7;color:#a9bcd5}.live-panel .reading-new{animation:reading-flash 2s ease-out}.live-panel .live-number{font-variant-numeric:tabular-nums}.live-panel .live-error{border-left:3px solid #fda4af}.live-panel .live-editor input:invalid{border-color:#fda4af}.live-panel .live-history td{white-space:nowrap}.live-panel .live-history td:last-child{white-space:pre-wrap;min-width:180px;max-width:280px;overflow-wrap:anywhere}.live-panel .live-count{font-size:12px;color:#9cacc3}.live-panel .live-wellbar{display:flex;gap:10px;flex-wrap:wrap}.live-panel .live-wellbar span{background:#1b3047;padding:8px 12px;border-radius:9px;font-size:12px}@keyframes reading-flash{from{background:#21544b}to{background:transparent}}@media(prefers-reduced-motion:reduce){.live-panel .reading-new{animation:none}}
</style>
@endsection
@section('content')
<div class="assets live-panel" id="live-app">
    <div class="asset-path"><a href="{{ route('tv_test_requests.index') }}">Well test requests</a> / Request #{{ $tvTestRequest->id }}</div>
    <div class="asset-hero">
        <div><div class="eyebrow">Well testing · live operations</div><h1>{{ $tvTestRequest->testVessel?->name }} / {{ $tvTestRequest->tower?->name }}</h1><p>{{ $tvTestRequest->oilField?->name }} · {{ $tvTestRequest->test_date->format('d M Y') }} · {{ ucfirst($tvTestRequest->shift) }}</p><span id="connection-status" class="live-status offline" role="status" aria-live="polite">Connecting…</span></div>
        <div class="asset-actions"><a class="abtn" href="{{ route('tv_test_requests.show', $tvTestRequest) }}">Request details &amp; final reports</a><a class="abtn" href="{{ route('tv_test_requests.index') }}">All requests</a></div>
    </div>
    <div class="asset-kpis">
        <div class="asset-kpi"><span>Saved readings</span><b id="total-readings">—</b><span>Across this request</span></div>
        <div class="asset-kpi"><span>Scheduled wells</span><b>{{ $tvTestRequest->wells->count() }}</b><span>Follow each well below</span></div>
        <div class="asset-kpi"><span>Request status</span><b id="request-status" style="font-size:22px">{{ ucfirst($tvTestRequest->status) }}</b><span>Updates automatically</span></div>
        <div class="asset-kpi"><span>Last synchronized</span><b id="last-sync" style="font-size:22px">—</b><span>{{ config('well_testing.timezone') }} · every 3–5 seconds</span></div>
    </div>
    <div class="asset-panel"><div class="live-wellbar" id="well-statuses"></div><p class="live-help mb-0 mt-3">Readings appear after Save, including readings awaiting final review. Live readings do not replace the approved final report. Measurement times below use {{ config('well_testing.timezone') }}.</p></div>
    @can('recordReadings', $tvTestRequest)
    <section class="asset-panel" id="entry-panel">
        <div class="asset-panel-head"><div><h2>Record well readings</h2><small>Enter one or several readings, or paste cells copied from Excel.</small></div><span id="draft-count" class="live-count">1 unsaved row</span></div>
        <div id="save-message" role="status" aria-live="polite" hidden></div>
        <fieldset id="entry-fields">
            <label for="entry-step">Choke step (optional)</label><select id="entry-step" class="mb-3"><option value="">No choke step</option></select>
            <div class="asset-form-grid mb-4"><div><label for="entry-well">Well *</label><select id="entry-well">@foreach($tvTestRequest->wells as $well)<option value="{{ $well->id }}" @selected(request('well') == $well->id)>{{ $well->oilString?->name ?? 'Archived well' }}</option>@endforeach</select></div><div class="live-help">All rows in a save belong to the selected well. Saved batches are permanent audit records; check the well, time and units before saving.</div></div>
            <details class="asset-panel" style="background:#102035"><summary style="cursor:pointer;color:#69d9ed">Paste from Excel</summary>
                <p class="live-help mt-3">Copy cells and paste below. Columns in this order: <b>recorded_at, oil_rate, gas_rate, water_cut, pressure, temperature, gor, notes, api_gravity, bsw, gas_sg, water_sg</b>. A matching header row is optional. GOR, notes and the fluid property columns are optional. Use a decimal point. Dates: YYYY-MM-DD HH:mm or DD/MM/YYYY HH:mm (day first).</p>
                <label for="excel-paste">Excel cells (tab-separated)</label><textarea id="excel-paste" rows="5" spellcheck="false" placeholder="Paste copied cells here — no file upload"></textarea>
                <div class="asset-actions mt-3"><button type="button" class="abtn" id="preview-paste">Preview pasted rows</button><button type="button" class="abtn" id="copy-headers">Copy column headers</button><small>Drafts are saved on this device for 24 hours. Use your own device and sign out when finished. Preview appends to your unsaved rows. Maximum 500 rows per save.</small></div>
            </details>
            <div class="asset-table-wrap"><table class="asset-table live-editor"><thead><tr><th>Recorded at *</th><th>Oil rate *<br>B/D</th><th>Gas rate *<br>MMscf/d</th><th>Water cut *<br>%</th><th>Pressure *<br>psia</th><th>Temperature *<br>°F</th><th>GOR<br>scf/STB</th><th>Notes</th><th>API gravity</th><th>BS&amp;W %</th><th>Gas SG</th><th>Water SG</th><th></th></tr></thead><tbody id="draft-rows"></tbody></table></div>
            <div class="asset-actions mt-3"><button type="button" id="add-row" class="abtn">+ Add reading</button><button type="button" id="clear-rows" class="abtn">Clear unsaved rows</button></div>
        </fieldset>
        <div class="asset-actions mt-4"><button type="button" id="save-readings" class="abtn primary">Save readings</button><small id="save-help">Visible to authorized office users as soon as saved.</small></div>
    </section>
    @else
    <div class="asset-panel"><h2>Office monitoring</h2><p class="mb-0 mt-2">Read-only access. Saved readings arrive automatically while operators continue entering data.</p></div>
    @endcan
    @can('create', \App\Models\TestVesselTest::class)
    <details class="asset-panel"><summary style="cursor:pointer;color:#69d9ed">Final test reports</summary><p class="live-help mt-3">When measurements are complete, prepare the final report for review. Saved readings remain in the live history.</p><div class="asset-actions">
    @foreach($tvTestRequest->wells as $well)
        @if($well->test_vessel_test_id)<a class="abtn" href="{{ route('tv_tests.show', $well->test_vessel_test_id) }}">{{ $well->oilString?->name }} · View report</a>
        @elseif(in_array($tvTestRequest->status, ['open', 'in_progress']) && in_array($well->status, ['pending', 'in_progress', 'rejected']))<a class="abtn" href="{{ route('tv_tests.create', ['test_vessel_id'=>$tvTestRequest->test_vessel_id, 'oil_field_id'=>$tvTestRequest->oil_field_id, 'tower_id'=>$tvTestRequest->tower_id, 'oil_string_id'=>$well->oil_string_id, 'tv_test_request_well_id'=>$well->id]) }}">{{ $well->oilString?->name }} · Prepare report</a>@endif
    @endforeach</div></details>
    @endcan
    <section class="asset-panel">
        <div class="asset-panel-head"><div><h2>Saved readings</h2><small id="history-description">Latest readings first · measurement time and save time are shown separately</small></div><div class="asset-actions"><label for="filter-well" class="mb-0">Well</label><select multiple data-multi-filter="1" id="filter-well" style="width:auto;max-width:260px"><option value="">All wells</option>@foreach($tvTestRequest->wells as $well)<option value="{{ $well->id }}">{{ $well->oilString?->name ?? 'Archived well' }}</option>@endforeach</select><button type="button" id="refresh-feed" class="abtn">Refresh now</button></div></div>
        <div id="feed-error" class="asset-error" hidden role="alert"></div>
        <div class="asset-table-wrap"><table class="asset-table live-history"><thead><tr><th>Reading / well</th><th>Measured at</th><th>Oil B/D</th><th>Gas MMscf/d</th><th>WC %</th><th>Pressure psia</th><th>Temp °F</th><th>GOR scf/STB</th><th>API</th><th>BS&amp;W %</th><th>Gas SG</th><th>Water SG</th><th>Operator / saved</th><th>Notes</th></tr></thead><tbody id="saved-rows"><tr><td colspan="14" class="asset-empty">Loading saved readings…</td></tr></tbody></table></div>
        <button type="button" id="load-earlier" class="abtn mt-3" hidden>Load earlier readings</button>
    </section>
</div>
@endsection
@section('js')
<script src="{{ asset('assets/js/well-test-drafts.js') }}"></script>
<script src="{{ asset('assets/js/well-test-paste.js') }}"></script>
<script src="{{ asset('assets/js/well-test-live.js') }}?v={{ filemtime(public_path('assets/js/well-test-live.js')) }}"></script>
<script>
@php $wellOptions=$tvTestRequest->wells->map(fn($w) => ['id'=>$w->id,'name'=>$w->oilString?->name ?? 'Archived well','status'=>$w->status,'can_record'=>app(\App\Services\OperationsAccess::class)->execute(auth()->user(),$w)])->values(); $stepOptions=$tvTestRequest->wells->flatMap(fn($w)=>$w->chokeSteps->map(fn($s)=>['id'=>$s->id,'well_id'=>$w->id,'label'=>$s->label,'choke_64ths'=>$s->choke_64ths,'ended_at'=>$s->ended_at]))->values(); @endphp
window.WellTestLive.mount({
    userId: @json(auth()->id()), requestId: @json($tvTestRequest->id),
    feedUrl: @json(route('tv_test_requests.readings', $tvTestRequest)),
    storeBase: @json(url('tv-test-requests/'.$tvTestRequest->id.'/wells')),
    csrf: @json(csrf_token()), timezone: @json(config('well_testing.timezone')),
    wells: @json($wellOptions),
    steps: @json($stepOptions),
    canRecord: @json(auth()->user()->can('recordReadings', $tvTestRequest))
});
</script>
@endsection
