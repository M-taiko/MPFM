@extends('layouts.master')

@section('title', 'Stimulation Equipment')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php use App\Domains\Stimulation\Models\StimulationEquipment as Eq; $certChip = ['valid' => ['ok', 'Valid'], 'expiring' => ['warn', 'Due soon'], 'expired' => ['bad', 'Expired'], 'none' => ['pending', 'Not set']]; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation Department</div>
                <h1>Equipment <em>register</em></h1>
                <div class="meta"><a href="{{ route('stimulation.dashboard') }}">&larr; Stimulation dashboard</a><span>{{ $items->total() }} items</span></div>
            </div>
        </div>
        <div class="actions">@if($canManage)<a class="btn2 p" href="{{ route('stimulation.equipment.create') }}"><i class="fe fe-plus"></i> Register equipment</a>@endif</div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="GET" class="panel" style="margin-top:18px;display:block">
        <div class="flt">
            <div class="f"><label class="lb">Search</label><input class="fc" name="q" value="{{ request('q') }}" placeholder="Name, code, serial, maker" maxlength="100"></div>
            <div class="f"><label class="lb">Type</label><select class="fc" name="type"><option value="">All types</option>@foreach(Eq::TYPES as $k => $t)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $t[0] }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Status</label><select class="fc" name="status"><option value="">Any</option>@foreach(Eq::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Certificate</label><select class="fc" name="cert"><option value="">Any</option>@foreach($certChip as $k => $c)<option value="{{ $k }}" @selected(request('cert') === $k)>{{ $c[1] }}</option>@endforeach</select></div>
            <button class="btn2 p" type="submit"><i class="fe fe-filter"></i> Filter</button>
            <a class="btn2" href="{{ route('stimulation.equipment.index') }}">Reset</a>
        </div>
    </form>

    <div class="panel" style="margin-top:16px">
        @if($items->isEmpty())
            <div class="empty">No equipment matches.</div>
        @else
        <div class="scroll"><table class="t"><thead><tr><th>Equipment</th><th>Serial no.</th><th>Capacity</th><th>Max pressure</th><th>Certificate</th><th>Status</th><th>Package</th><th></th></tr></thead><tbody>
            @foreach($items as $e)
            @php $c = $certChip[$e->certState()]; $cur = $currentPackages[$e->id] ?? null; @endphp
            <tr>
                <td><span class="tdot" style="--tc:{{ $e->typeColor() }}"></span><b>{{ $e->name }}</b><div class="mini">{{ $e->code }} · {{ $e->typeLabel() }}</div></td>
                <td>{{ $e->serial_number ?: '—' }}<div class="mini">{{ trim($e->manufacturer.' '.$e->equipment_model) ?: '' }}</div></td>
                <td>{{ $e->capacity !== null ? rtrim(rtrim(number_format($e->capacity, 2), '0'), '.').' '.$e->capacity_unit : '—' }}</td>
                <td>{{ $e->max_pressure_psi ? number_format($e->max_pressure_psi).' psi' : '—' }}</td>
                <td><span class="chip {{ $c[0] }}">{{ $c[1] }}</span></td>
                <td><span class="chip {{ ['active' => 'ok', 'maintenance' => 'warn', 'out_of_service' => 'bad'][$e->status] ?? 'pending' }}">{{ $e->statusLabel() }}</span></td>
                <td>@if($cur?->package)<a class="lnk" href="{{ route('stimulation.packages.show', $cur->package) }}">{{ $cur->package->name }}</a>@else<span class="mini">Unallocated</span>@endif</td>
                <td><a class="lnk" href="{{ route('stimulation.equipment.show', $e) }}">Open</a></td>
            </tr>
            @endforeach
        </tbody></table></div>
        <div class="pg">{{ $items->links('pagination::bootstrap-4') }}</div>
        @endif
    </div>
</div>
@endsection
