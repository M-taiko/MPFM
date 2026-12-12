@extends('layouts.master')
@section('title', 'Request #'.$tvTestRequest->id.' — Well Testing')
@section('css')
@include('assets._style')
<style>
.request-page{max-width:1600px;margin:auto}.request-page .rq-hero{position:relative;overflow:hidden;padding:32px;background:radial-gradient(ellipse at 90% 0,rgba(44,179,190,.16),transparent 55%),linear-gradient(120deg,#122e43,#142136);border-radius:22px;border:1px solid #2d465d;margin-bottom:22px}.request-page .rq-top{display:flex;justify-content:space-between;align-items:center;gap:22px;flex-wrap:wrap}.request-page .rq-mark{width:55px;height:55px;display:grid;place-items:center;border:1px solid #367076;background:#153d4b;border-radius:16px;font-size:24px;color:#70e2de}.request-page .rq-title{display:flex;align-items:center;gap:17px}.request-page h1{font-size:32px;margin:5px 0 0;letter-spacing:-.6px}.request-page .rq-sub{margin:14px 0 0;line-height:1.8}.request-page .rq-meta{display:flex;gap:24px;flex-wrap:wrap;border-top:1px solid #2b4156;margin-top:24px;padding-top:20px;color:#c1d2e6;font-size:13px}.request-page .rq-meta i{color:#6fd8db;margin-right:7px}.request-page .rq-status{display:inline-flex;align-items:center;gap:7px;padding:6px 10px;border-radius:30px;font-size:11px;white-space:nowrap;background:#28384e;color:#bbcde2}.request-page .rq-status:before{content:'';width:6px;height:6px;border-radius:50%;background:currentColor}.request-page .rq-status.in_progress{color:#f6cd72;background:#433a26}.request-page .rq-status.submitted{color:#91bfff;background:#203b60}.request-page .rq-status.approved,.request-page .rq-status.completed{color:#79e4be;background:#1a403b}.request-page .rq-status.rejected{color:#fda1ac;background:#452b39}.request-page .rq-status.open{color:#79dce6;background:#1d3e4c}.request-page .rq-layout>main,.request-page .rq-sidebar{min-width:0}.request-page .rq-layout{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:22px;align-items:start}.request-page .rq-kpi{display:flex;justify-content:space-between;gap:10px}.request-page .rq-kpi>i{display:grid;place-items:center;width:37px;height:37px;border-radius:12px;background:#203b50;color:#6bd8da}.request-page .rq-kpi b{font-variant-numeric:tabular-nums}.request-page .asset-panel{padding:24px}.request-page .rq-filters{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}.request-page .rq-filters input{flex:1;min-width:170px}.request-page .rq-filters select{width:180px}.request-page .asset-table th{font-size:10px;letter-spacing:.1em}.request-page .asset-table td{padding:20px 12px}.request-page .asset-table .asset-actions{flex-wrap:wrap;min-width:150px}.request-page .asset-table .abtn{padding:7px 10px;font-size:12px}.request-page .rq-well{font-weight:650;color:#edf5ff;font-size:14px}.request-page .rq-operator{display:flex;align-items:center;gap:9px}.request-page .rq-avatar{display:grid;place-items:center;border-radius:50%;width:30px;height:30px;background:#263e56;color:#a9d9eb;font-size:11px}.request-page .rq-bar{height:7px;background:#25364c;border-radius:7px;overflow:hidden;margin:18px 0}.request-page .rq-bar span{display:block;height:100%;background:linear-gradient(90deg,#3bb7c7,#71e0b5);border-radius:7px}.request-page .rq-breakdown{display:grid;gap:15px}.request-page .rq-breakdown>div{display:flex;align-items:center;justify-content:space-between;font-size:12px;color:#aebfd4}.request-page .rq-info{margin:0;display:grid;gap:18px}.request-page .rq-info dt{font-size:10px;letter-spacing:.09em;text-transform:uppercase;color:#8fa4be;margin-bottom:5px}.request-page .rq-info dd{margin:0;font-size:13px;line-height:1.6;overflow-wrap:anywhere}.request-page .rq-live{border-color:#32616b;background:linear-gradient(140deg,#183b4a,#142336)}.request-page .rq-live p{font-size:12px;line-height:1.9;margin:12px 0 18px}.request-page .rq-live .abtn{width:100%}.request-page .rq-review{margin-top:10px;white-space:normal}.request-page .rq-review summary{color:#fda1ac;cursor:pointer;font-size:12px}.request-page .rq-review form{padding-top:10px;min-width:200px}.request-page .rq-review textarea{min-height:80px}.request-page .rq-note{white-space:pre-wrap;font-size:13px;line-height:1.8;margin:0}.request-page .rq-footer{border-top:1px solid #293950;margin-top:18px;padding-top:14px;color:#8fa4be;font-size:11px;display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}.request-page [hidden]{display:none!important}@media(max-width:1100px){.request-page .asset-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:1200px){.request-page .rq-layout{grid-template-columns:minmax(0,1fr)}.request-page .rq-sidebar{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}.request-page .rq-sidebar .asset-panel{margin-bottom:0}}@media(max-width:620px){.request-page .rq-hero{padding:22px}.request-page h1{font-size:26px}.request-page .rq-mark{display:none}.request-page .rq-sidebar{grid-template-columns:1fr}.request-page .rq-meta{gap:12px}.request-page .asset-panel{padding:16px}.request-page .rq-filters select{width:100%}}
</style>
@endsection
@section('content')
@php
    $wells = $tvTestRequest->wells;
    $total = $wells->count();
    $approved = $wells->where('status', 'approved')->count();
    $active = $wells->where('status', 'in_progress')->count();
    $submitted = $wells->where('status', 'submitted')->count();
    $progress = $total ? round($approved / $total * 100) : 0;
    $labels = ['pending'=>'Not started', 'in_progress'=>'In progress', 'submitted'=>'Awaiting review', 'approved'=>'Approved', 'rejected'=>'Needs revision', 'open'=>'Open', 'completed'=>'Completed', 'cancelled'=>'Cancelled'];
    $reviewer = auth()->user()->hasRole(['job_officer','surveillance_supervisor','admin']);
    $timezone = config('well_testing.timezone', 'Asia/Dubai');
@endphp
<div class="assets request-page">
    <nav class="asset-path" aria-label="Breadcrumb"><a href="{{ route('tv_test_requests.index') }}">Well testing</a> / Request #{{ $tvTestRequest->id }}</nav>
    <header class="rq-hero">
        <div class="rq-top">
            <div class="rq-title"><span class="rq-mark"><i class="fe fe-clipboard"></i></span><div><div class="eyebrow">Test request · #{{ $tvTestRequest->id }}</div><h1>{{ $tvTestRequest->testing_unit_name }}</h1></div></div>
            <div class="asset-actions"><span class="rq-status {{ $tvTestRequest->status }}">{{ $labels[$tvTestRequest->status] ?? ucfirst($tvTestRequest->status) }}</span><a class="abtn primary" href="{{ route('tv_test_requests.live', $tvTestRequest) }}"><i class="fe fe-activity"></i> Live readings <i class="fe fe-arrow-up-right"></i></a></div>
        </div>
        <p class="rq-sub">{{ $tvTestRequest->oilField?->name ?? 'Field not assigned' }} <span aria-hidden="true"> / </span> {{ $tvTestRequest->tower?->name ?? 'Site not assigned' }} — test progress, operators and final reports.</p>
        <div class="rq-meta"><span><i class="fe fe-calendar"></i>{{ $tvTestRequest->test_date?->format('d M Y') ?? 'Not scheduled' }}</span><span><i class="fe fe-clock"></i>{{ ucfirst($tvTestRequest->shift) }} shift</span><span><i class="fe fe-user"></i>Requested by {{ $tvTestRequest->requestedBy?->name ?? 'Unknown' }}</span><span><i class="fe fe-target"></i>{{ $total }} scheduled {{ \Illuminate\Support\Str::plural('well', $total) }}</span></div>
    </header>
    @include('assets._messages')
    <div class="asset-kpis">
        @foreach([['Scheduled wells',$total,'Full request scope','fe-target'],['In progress',$active,'Currently being tested','fe-activity'],['Awaiting review',$submitted,'Reports ready for review','fe-file-text'],['Saved readings',$wells->sum('readings_count'),'Open Live readings to monitor','fe-bar-chart-2']] as [$label,$value,$hint,$icon])
        <div class="asset-kpi rq-kpi"><div><span>{{ $label }}</span><b>{{ number_format($value) }}</b><span>{{ $hint }}</span></div><i class="fe {{ $icon }}"></i></div>
        @endforeach
    </div>
    <div class="rq-layout">
        <main>
            <section class="asset-panel">
                <div class="asset-panel-head"><div><div class="eyebrow mb-2">Testing workflow</div><h2>Wells &amp; reports</h2></div><span class="live-count" id="well-count">{{ $total }} wells</span></div>
                <div class="rq-filters"><label for="well-search" class="visually-hidden">Search wells or operators</label><input id="well-search" type="search" placeholder="Search wells or operators…"><label for="well-status" class="visually-hidden">Filter well status</label><select multiple data-multi-filter="1" id="well-status"><option value="">All statuses</option>@foreach(['pending','in_progress','submitted','approved','rejected'] as $status)<option value="{{ $status }}">{{ $labels[$status] }}</option>@endforeach</select></div>
                <div class="asset-table-wrap">
                    <table class="asset-table" id="request-wells"><thead><tr><th>Well / string</th><th>Status</th><th>Operator</th><th>Readings</th><th>Actions</th></tr></thead><tbody>
                    @foreach($wells as $well)
                        @php $report=$well->testVesselTest; $operator=$well->startedBy; @endphp
                        <tr data-well-row data-status="{{ $well->status }}" data-search="{{ mb_strtolower(($well->oilString?->name ?? '').' '.($well->oilString?->code ?? '').' '.($operator?->name ?? '')) }}">
                            <td><a class="rq-well" href="{{ route('well_testing.show',$well) }}">{{ $well->oilString?->name ?? 'Archived well' }}</a><small>{{ $well->oilString?->code ?? '—' }}</small></td>
                            <td><span class="rq-status {{ $well->status }}">{{ $labels[$well->status] ?? ucfirst($well->status) }}</span>@if($report?->reviewedBy)<small>Reviewed by {{ $report->reviewedBy->name }}</small>@endif</td>
                            <td><div class="rq-operator"><span class="rq-avatar">{{ $operator ? mb_strtoupper(mb_substr($operator->name,0,1)) : '—' }}</span><div>{{ $operator?->name ?? 'Not started' }}<small>{{ $well->started_at?->timezone($timezone)->format('d M · H:i') ?? 'Waiting for first reading' }}</small></div></div></td>
                            <td><strong>{{ number_format($well->readings_count) }}</strong><small>saved readings</small></td>
                            <td>
                                <div class="asset-actions">
                                    <a class="abtn" href="{{ route('tv_test_requests.live', ['tvTestRequest'=>$tvTestRequest->id, 'well'=>$well->id]) }}"><i class="fe fe-activity"></i>@can('recordReadings', $tvTestRequest){{ in_array($well->status,['pending','in_progress','rejected']) && in_array($tvTestRequest->status,['open','in_progress']) ? 'Enter readings' : 'Readings' }}@else Readings @endcan</a>
                                    @if($report)
                                        @can('view', $report)<a class="abtn" href="{{ route('tv_tests.show', $report) }}"><i class="fe fe-file-text"></i> Report</a>@endcan
                                        @if($well->status === 'approved')@can('view', $report)<a class="abtn" href="{{ route('tv_tests.compare', ['tv_test_id'=>$report->id]) }}">Compare MPFM</a>@endcan @endif
                                        @if($well->status === 'submitted' && $reviewer && (int) $report->user_id !== (int) auth()->id())
                                            <form method="POST" action="{{ route('tv_tests.approve',$report) }}" data-confirm="Approve this final test report?">@csrf<button class="abtn primary" type="submit"><i class="fe fe-check"></i> Approve</button></form>
                                        @elseif($well->status === 'submitted' && $reviewer)
                                            <span class="abtn" title="Reports need an independent reviewer: sign in with a different account to approve this one."><i class="fe fe-lock"></i> Awaiting another reviewer</span>
                                        @endif
                                    @else
                                        @if(in_array($well->status,['pending','in_progress','rejected']) && in_array($tvTestRequest->status,['open','in_progress']))
                                            @can('create', \App\Models\TestVesselTest::class)<a class="abtn" href="{{ route('tv_tests.create', ['test_vessel_id'=>$tvTestRequest->test_vessel_id,'oil_field_id'=>$tvTestRequest->oil_field_id,'tower_id'=>$tvTestRequest->tower_id,'oil_string_id'=>$well->oil_string_id,'tv_test_request_well_id'=>$well->id]) }}">Prepare report</a>@endcan
                                        @endif
                                    @endif
                                </div>
                                @if($report && $well->status === 'submitted' && $reviewer)
                                    <details class="rq-review"><summary>Reject with feedback</summary><form action="{{ route('tv_tests.reject',$report) }}" method="POST">@csrf<label for="review-{{ $well->id }}">Reason for rejection</label><textarea id="review-{{ $well->id }}" name="review_notes" required maxlength="1000" rows="3" placeholder="Explain what needs to be corrected…">{{ old('review_notes') }}</textarea><button type="submit" class="abtn danger mt-2">Reject report</button></form></details>
                                @endif
                                @if($well->status === 'rejected' && $report?->review_notes)<details class="rq-review"><summary>Review feedback</summary><p class="rq-note mt-2">{{ $report->review_notes }}</p></details>@endif
                            </td>
                        </tr>
                    @endforeach
                    <tr id="no-wells" @if($total) hidden @endif><td colspan="5" class="asset-empty">{{ $total ? 'No wells match your search.' : 'No wells have been added to this request.' }}</td></tr>
                    </tbody></table>
                </div>
                <div class="rq-footer"><span>Measurement entry and live updates are available in Live readings.</span><span>Times shown in {{ $timezone }}</span></div>
            </section>
            @if($tvTestRequest->notes)<section class="asset-panel"><div class="asset-panel-head"><h2><i class="fe fe-align-left me-2"></i> Request notes</h2></div><p class="rq-note">{{ $tvTestRequest->notes }}</p></section>@endif
        </main>
        <aside class="rq-sidebar">
            <section class="asset-panel"><div class="asset-panel-head"><h2>Approval progress</h2><strong style="color:#79e4be">{{ $progress }}%</strong></div><small>{{ $approved }} of {{ $total }} well reports approved</small><div class="rq-bar" role="progressbar" aria-label="Approved well reports" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ $progress }}%"></span></div><div class="rq-breakdown">@foreach(['pending','in_progress','submitted','approved','rejected'] as $status)<div><span class="rq-status {{ $status }}">{{ $labels[$status] }}</span><strong>{{ $wells->where('status',$status)->count() }}</strong></div>@endforeach</div></section>
            <section class="asset-panel rq-live"><div class="eyebrow mb-2">Connected operations</div><h2>Follow the test live</h2><p>See each saved reading as it arrives. Office teams and DSL can follow the same test while the operator keeps working.</p><a class="abtn primary" href="{{ route('tv_test_requests.live',$tvTestRequest) }}"><i class="fe fe-activity"></i> Open live monitor <i class="fe fe-arrow-right"></i></a></section>
            <section class="asset-panel"><h2 class="mb-4">Request information</h2><dl class="rq-info"><div><dt>Testing unit</dt><dd>{{ $tvTestRequest->testing_unit_name }}</dd></div><div><dt>Oil field / site</dt><dd>{{ $tvTestRequest->oilField?->name ?? '—' }}<br>{{ $tvTestRequest->tower?->name ?? '—' }}</dd></div><div><dt>Created</dt><dd>{{ $tvTestRequest->created_at?->timezone($timezone)->format('d M Y · H:i') }}</dd></div><div><dt>Request owner</dt><dd>{{ $tvTestRequest->requestedBy?->name ?? 'Unknown' }}</dd></div></dl></section>
        </aside>
    </div>
    <a class="abtn" href="{{ route('tv_test_requests.index') }}"><i class="fe fe-arrow-left"></i> All test requests</a>
</div>
@endsection
@section('js')
<script>
(function(){
    const search=document.getElementById('well-search'), status=document.getElementById('well-status'), rows=Array.from(document.querySelectorAll('[data-well-row]'));
    function filter(){const term=search.value.trim().toLocaleLowerCase();const selected=[...status.selectedOptions].map(o=>o.value).filter(Boolean);let visible=0;rows.forEach(row=>{const match=(!selected.length||selected.includes(row.dataset.status))&&(!term||row.dataset.search.includes(term));row.hidden=!match;if(match)visible++;});document.getElementById('no-wells').hidden=visible>0;document.getElementById('well-count').textContent=visible+' of '+rows.length+' wells';}
    search.addEventListener('input',filter);status.addEventListener('change',filter);
})();
</script>
@endsection
