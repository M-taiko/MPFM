@extends('layouts.master')

@section('title', 'Stimulation Operations')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php use App\Domains\Stimulation\Models\StimulationOperation as Op; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>Stimulation <em>operations</em></h1>
            <div class="meta"><a href="{{ route('stimulation.dashboard') }}">&larr; Stimulation dashboard</a><span>{{ $ops->total() }} jobs</span>@if($awaiting)<span class="chip warn">{{ $awaiting }} awaiting approval</span>@endif</div></div></div>
        <div class="actions">@if($canOperate)<a class="btn2 p" href="{{ route('stimulation.operations.create') }}"><i class="fe fe-plus"></i> New job</a>@endif</div>
    </div>
    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif

    <form method="GET" class="panel" style="margin-top:18px;display:block"><div class="flt">
        <div class="f"><label class="lb">Job no.</label><input class="fc" name="q" value="{{ request('q') }}" maxlength="60" placeholder="STO-2026-"></div>
        <div class="f"><label class="lb">Status</label><select class="fc" name="status"><option value="">All</option>@foreach(Op::STATUSES as $k => $s)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $s[0] }}</option>@endforeach</select></div>
        <div class="f"><label class="lb">Type</label><select class="fc" name="type"><option value="">All</option>@foreach(Op::TYPES as $k => $t)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $t[0] }}</option>@endforeach</select></div>
        <div class="f"><label class="lb">Package</label><select class="fc" name="package"><option value="">All</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected(request('package') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
        <div class="f"><label class="lb">Well</label><select class="fc" name="well"><option value="">All</option>@foreach($wells as $w)<option value="{{ $w->id }}" @selected(request('well') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        <button class="btn2 p" type="submit"><i class="fe fe-filter"></i> Filter</button><a class="btn2" href="{{ route('stimulation.operations.index') }}">Reset</a></div></form>

    <div class="panel" style="margin-top:16px">
        @if($canOperate)<div class="ph"><h3><i class="fe fe-activity"></i> Jobs</h3><a class="btn2 p" href="{{ route('stimulation.operations.create') }}"><i class="fe fe-plus"></i> New job</a></div>@endif
        @if($ops->isEmpty())<div class="empty">No jobs match.@if($canOperate) <a class="lnk" href="{{ route('stimulation.operations.create') }}">Start a new job</a>.@endif</div>@else
        <div class="scroll"><table class="t"><thead><tr><th>Job</th><th>Well</th><th>Type</th><th>Package</th><th>Date</th><th>Status</th><th>Result</th><th></th></tr></thead><tbody>
            @foreach($ops as $o)
            <tr>
                <td><b>{{ $o->operation_no }}</b></td>
                <td>{{ $o->well?->name }}<div class="mini">{{ $o->well?->tower?->name }}</div></td>
                <td><span class="tdot" style="--tc:{{ $o->typeColor() }}"></span>{{ $o->typeLabel() }}</td>
                <td>{{ $o->package?->name }}</td>
                <td>{{ ($o->started_at ?? $o->planned_date)?->copy()->setTimezone('Asia/Dubai')->format('d M Y') ?? '—' }}</td>
                <td><span class="chip {{ $o->statusChip() }}">{{ $o->statusLabel() }}</span></td>
                <td>@if($o->outcome)<span class="chip {{ Op::OUTCOMES[$o->outcome][1] }}">{{ Op::OUTCOMES[$o->outcome][0] }}</span>@if($o->oilGainPct() !== null)<div class="mini">{{ $o->oilGainPct() > 0 ? '+' : '' }}{{ $o->oilGainPct() }}% oil</div>@endif @else<span class="mini">—</span>@endif</td>
                <td><a class="lnk" href="{{ route('stimulation.operations.show', $o) }}">Open</a></td>
            </tr>
            @endforeach
        </tbody></table></div>
        <div class="pg">{{ $ops->links('pagination::bootstrap-4') }}</div>@endif
    </div>
</div>
@endsection
