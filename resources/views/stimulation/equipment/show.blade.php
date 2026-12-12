@extends('layouts.master')

@section('title', $equipment->name)

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    $certChip = ['valid' => ['ok', 'Valid'], 'expiring' => ['warn', 'Due soon'], 'expired' => ['bad', 'Expired'], 'none' => ['pending', 'Not set']];
    $c = $certChip[$equipment->certState()];
    $d = fn ($x) => $x ? $x->format('d M Y') : '—';
    $n = fn ($v, $u = '') => $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').($u ? ' '.$u : '');
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> {{ $equipment->typeLabel() }}</div>
                <h1>{{ $equipment->name }}</h1>
                <div class="meta"><a href="{{ route('stimulation.equipment.index') }}">&larr; Equipment register</a><span>{{ $equipment->code }}</span>
                    <span class="chip {{ ['active' => 'ok', 'maintenance' => 'warn', 'out_of_service' => 'bad'][$equipment->status] ?? 'pending' }}">{{ $equipment->statusLabel() }}</span>
                    <span class="chip {{ $c[0] }}">Certificate: {{ $c[1] }}</span></div>
            </div>
        </div>
        <div class="actions">
            @if($canManage)<a class="btn2 p" href="{{ route('stimulation.equipment.edit', $equipment) }}"><i class="fe fe-edit-2"></i> Edit</a>@endif
            @if($canDelete)
            <form method="POST" action="{{ route('stimulation.equipment.destroy', $equipment) }}" onsubmit="return confirm('Remove this equipment from the register? Its allocation history is kept.')">@csrf @method('DELETE')<button class="btn2" type="submit"><i class="fe fe-trash-2"></i> Remove</button></form>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-info"></i> Specification</h3></div>
            <div class="kv">
                <div><small>Serial number</small><b>{{ $equipment->serial_number ?: '—' }}</b></div>
                <div><small>Manufacturer</small><b>{{ $equipment->manufacturer ?: '—' }}</b></div>
                <div><small>Model</small><b>{{ $equipment->equipment_model ?: '—' }}</b></div>
                <div><small>Year built</small><b>{{ $equipment->year_built ?: '—' }}</b></div>
                <div><small>Capacity</small><b>{{ $n($equipment->capacity, $equipment->capacity_unit) }}</b></div>
                <div><small>Max pressure</small><b>{{ $equipment->max_pressure_psi ? number_format($equipment->max_pressure_psi).' psi' : '—' }}</b></div>
                <div><small>Max rate</small><b>{{ $n($equipment->max_rate_bpm, 'bpm') }}</b></div>
                <div><small>Rated HHP</small><b>{{ $equipment->rated_hhp ? number_format($equipment->rated_hhp) : '—' }}</b></div>
                @foreach($equipment->specs ?? [] as $k => $v)<div><small>{{ $k }}</small><b>{{ $v ?: '—' }}</b></div>@endforeach
            </div>
            @if($equipment->notes)<p class="mini" style="margin-top:14px;white-space:pre-line">{{ $equipment->notes }}</p>@endif
        </div>
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-award"></i> Certification</h3></div>
            <div class="kv">
                <div><small>Certificate no.</small><b>{{ $equipment->certificate_no ?: '—' }}</b></div>
                <div><small>Expires</small><b>{{ $d($equipment->certificate_expires_on) }}</b></div>
                <div><small>Last inspection</small><b>{{ $d($equipment->last_inspection_on) }}</b></div>
                <div><small>Next inspection</small><b>{{ $d($equipment->next_inspection_on) }}</b></div>
            </div>
            <div class="ph" style="margin-top:22px"><h3><i class="fe fe-package"></i> Current package</h3></div>
            @if($current?->package)
                <a class="lnk" href="{{ route('stimulation.packages.show', $current->package) }}">{{ $current->package->name }}</a> <span class="mini">since {{ $d($current->starts_at) }}</span>
            @else
                <span class="mini">Not allocated to any package.</span>
            @endif
        </div>
    </div>

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-clock"></i> Allocation history</h3></div>
        @if($equipment->periods->isEmpty())
            <div class="empty">Never allocated to a package.</div>
        @else
        <div class="scroll"><table class="t"><thead><tr><th>Package</th><th>From</th><th>To</th></tr></thead><tbody>
            @foreach($equipment->periods as $p)
            <tr><td>@if($p->package)<a class="lnk" href="{{ route('stimulation.packages.show', $p->package) }}">{{ $p->package->name }}</a>@else —@endif</td><td>{{ $d($p->starts_at) }}</td><td>{{ $p->ends_at ? $d($p->ends_at) : 'Open' }}</td></tr>
            @endforeach
        </tbody></table></div>
        @endif
    </div>
</div>
@endsection
