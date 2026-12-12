@extends('layouts.master')

@section('title', 'Supply Requests')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php use App\Domains\Stimulation\Models\ChemicalRequest as Req; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>Supply <em>requests</em></h1>
            <div class="meta"><a href="{{ route('stimulation.chemicals.index') }}">&larr; Chemicals &amp; stock</a><span>Requests to the company's main warehouses</span>@if($pending)<span class="chip warn">{{ $pending }} awaiting approval</span>@endif</div></div></div>
        <div class="actions">@if($canRequest)<a class="btn2 p" href="{{ route('stimulation.requests.create') }}"><i class="fe fe-plus"></i> New request</a>@endif</div>
    </div>
    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif

    <form method="GET" class="panel" style="margin-top:18px;display:block"><div class="flt">
        <div class="f"><label class="lb">Status</label><select class="fc" name="status"><option value="">All</option>@foreach(Req::STATUSES as $k => $s)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $s[0] }}</option>@endforeach</select></div>
        <div class="f"><label class="lb">Site</label><select class="fc" name="site"><option value="">All</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected(request('site') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <button class="btn2 p" type="submit"><i class="fe fe-filter"></i> Filter</button><a class="btn2" href="{{ route('stimulation.requests.index') }}">Reset</a></div></form>

    <div class="panel" style="margin-top:16px">
        @if($requests->isEmpty())<div class="empty">No requests.</div>@else
        <div class="scroll"><table class="t"><thead><tr><th>Request</th><th>Site</th><th>Package</th><th>Items</th><th>Needed by</th><th>Requested by</th><th>Status</th><th></th></tr></thead><tbody>
            @foreach($requests as $r)
            <tr><td><b>{{ $r->request_no }}</b><div class="mini">{{ $r->created_at->format('d M Y') }}</div></td><td>{{ $r->site?->name }}</td><td>{{ $r->package?->name ?? '—' }}</td><td>{{ $r->lines->count() }}</td>
                <td>{{ $r->needed_by?->format('d M Y') ?? '—' }}</td><td>{{ $r->requester?->name }}</td><td><span class="chip {{ $r->statusChip() }}">{{ $r->statusLabel() }}</span></td>
                <td><a class="lnk" href="{{ route('stimulation.requests.show', $r) }}">Open</a></td></tr>
            @endforeach
        </tbody></table></div>
        <div class="pg">{{ $requests->links('pagination::bootstrap-4') }}</div>@endif
    </div>
</div>
@endsection
