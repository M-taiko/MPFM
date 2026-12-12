@extends('layouts.master')

@section('title', $req->request_no)

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0';
    $receivable = in_array($req->status, \App\Domains\Stimulation\Models\ChemicalRequest::RECEIVABLE, true);
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Supply request</div>
            <h1>{{ $req->request_no }}</h1>
            <div class="meta"><a href="{{ route('stimulation.requests.index') }}">&larr; All requests</a><span class="chip {{ $req->statusChip() }}">{{ $req->statusLabel() }}</span><span>for {{ $req->site?->name }}</span></div></div></div>
        <div class="actions">
            @if($receivable && $canRecord)<a class="btn2 p" href="{{ route('stimulation.stock.create', ['type' => 'receipt', 'site' => $req->tower_id]) }}"><i class="fe fe-download"></i> Record delivery</a>@endif
            @if($req->status === 'partially_received' && $canApprove)<form method="POST" action="{{ route('stimulation.requests.close', $req) }}" onsubmit="return confirm('Accept the delivered quantities as final?')">@csrf<button class="btn2" type="submit"><i class="fe fe-check"></i> Close short</button></form>@endif
            @if(in_array($req->status, ['requested', 'approved'], true) && $canCancel)<form method="POST" action="{{ route('stimulation.requests.cancel', $req) }}" onsubmit="return confirm('Cancel this request?')">@csrf<button class="btn2" type="submit"><i class="fe fe-x"></i> Cancel request</button></form>@endif
        </div>
    </div>
    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-list"></i> Items</h3></div>
            <div class="scroll"><table class="t"><thead><tr><th>Chemical</th><th>Requested</th><th>Received</th><th>Progress</th></tr></thead><tbody>
                @foreach($req->lines as $l)
                @php $got = $l->receivedQuantity(); $pct = $l->quantity > 0 ? min(100, round($got / $l->quantity * 100)) : 0; @endphp
                <tr><td><a class="lnk" href="{{ route('stimulation.chemicals.show', $l->chemical_id) }}">{{ $l->chemical?->name }}</a></td>
                    <td>{{ $q($l->quantity) }} {{ $l->chemical?->unit }}</td><td>{{ $q($got) }} {{ $l->chemical?->unit }}</td>
                    <td style="min-width:140px"><div class="bars"><div class="b" style="grid-template-columns:1fr 38px"><div class="track"><div class="fill" style="--tc:{{ $pct >= 100 ? '#34d399' : '#22d3ee' }};--w:{{ $pct }}%"></div></div><b>{{ $pct }}%</b></div></div></td></tr>
                @endforeach
            </tbody></table></div>
        </div>
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-info"></i> Request</h3></div>
            <div class="kv">
                <div><small>Requested by</small><b>{{ $req->requester?->name }}</b></div>
                <div><small>On</small><b>{{ $req->created_at->format('d M Y') }}</b></div>
                <div><small>Needed by</small><b>{{ $req->needed_by?->format('d M Y') ?? '—' }}</b></div>
                <div><small>For package</small><b>{{ $req->package?->name ?? '—' }}</b></div>
                @if($req->decider)<div><small>{{ $req->status === 'rejected' ? 'Rejected by' : 'Approved by' }}</small><b>{{ $req->decider->name }}</b></div>@endif
            </div>
            @if($req->notes)<p class="mini" style="margin-top:12px;white-space:pre-line">{{ $req->notes }}</p>@endif
            @if($req->decision_note)<div class="msg warn" style="margin-top:12px"><i class="fe fe-message-square"></i><span>{{ $req->decision_note }}</span></div>@endif
        </div>
    </div>

    @if($req->status === 'requested' && $canApprove)
    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-check-square"></i> Decision</h3></div>
        <form method="POST" action="{{ route('stimulation.requests.decision', $req) }}" class="inline-form">@csrf
            <div class="f" style="flex:3"><label class="lb" for="decision_note">Note (required when rejecting)</label><input class="fc" id="decision_note" name="decision_note" maxlength="1000"></div>
            <button class="btn2 p" name="decision" value="approve" type="submit"><i class="fe fe-check"></i> Approve</button>
            <button class="btn2" name="decision" value="reject" type="submit"><i class="fe fe-x"></i> Reject</button>
        </form>
    </div>
    @endif

    @php $receipts = $req->lines->flatMap->receipts; @endphp
    @if($receipts->isNotEmpty())
    <div class="panel" style="margin-top:18px"><div class="ph"><h3><i class="fe fe-truck"></i> Deliveries</h3></div>
        <div class="scroll"><table class="t"><thead><tr><th>When</th><th>Chemical</th><th>Batch</th><th>Quantity</th><th>Note ref.</th></tr></thead><tbody>
            @foreach($receipts->sortByDesc('occurred_at') as $m)<tr><td>{{ $m->occurred_at->copy()->setTimezone('Asia/Dubai')->format('d M Y H:i') }}</td><td>{{ $m->chemical?->name }}</td><td>{{ $m->lot?->batch_no }}</td><td>{{ $q($m->quantity) }} {{ $m->chemical?->unit }}</td><td>{{ $m->reference_no ?: '—' }}</td></tr>@endforeach
        </tbody></table></div></div>
    @endif
</div>
@endsection
