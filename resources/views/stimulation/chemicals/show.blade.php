@extends('layouts.master')

@section('title', $chemical->name)

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0';
    $d = fn ($x) => $x ? $x->format('d M Y') : '—';
    $maxSite = max(1, $bySite->max('usable') ?? 1, ($chemical->reorder_level ?? 0) * 1.5);
    $usableTotal = $bySite->sum('usable');
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> {{ $chemical->categoryLabel() }}</div>
            <h1>{{ $chemical->name }}</h1>
            <div class="meta"><a href="{{ route('stimulation.chemicals.index') }}">&larr; Chemicals</a><span>{{ $chemical->code }}</span>@if(! $chemical->is_active)<span class="chip pending">Inactive</span>@endif</div></div></div>
        <div class="actions">
            @if($canRecord && $chemical->is_active)<a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'receipt', 'chemical' => $chemical->id]) }}"><i class="fe fe-download"></i> Receive</a><a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'load', 'chemical' => $chemical->id]) }}"><i class="fe fe-upload"></i> Load on package</a>@endif
            @if($canManage)<a class="btn2 p" href="{{ route('stimulation.chemicals.edit', $chemical) }}"><i class="fe fe-edit-2"></i> Edit</a>@endif
            @if($canDelete)<form method="POST" action="{{ route('stimulation.chemicals.destroy', $chemical) }}" onsubmit="return confirm('Remove this chemical from the catalogue?')">@csrf @method('DELETE')<button class="btn2" type="submit"><i class="fe fe-trash-2"></i> Remove</button></form>@endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="kpis">
        <div class="kpi" style="--c:{{ $chemical->categoryColor() }}"><div class="ic"><i class="fe fe-droplet"></i></div><div class="l">Usable at sites</div><div class="v">{{ $q($usableTotal) }}</div><div class="u">{{ $chemical->unit }}</div></div>
        <div class="kpi" style="--c:#f87171"><div class="ic"><i class="fe fe-clock"></i></div><div class="l">Expired in stock</div><div class="v">{{ $q($bySite->sum('expired')) }}</div><div class="u">{{ $chemical->unit }}</div></div>
        <div class="kpi" style="--c:#22d3ee"><div class="ic"><i class="fe fe-package"></i></div><div class="l">On board packages</div><div class="v">{{ $q($onBoard->sum('qty')) }}</div><div class="u">{{ $chemical->unit }}</div></div>
        <div class="kpi" style="--c:#fbbf24"><div class="ic"><i class="fe fe-alert-triangle"></i></div><div class="l">Reorder level</div><div class="v">{{ $chemical->reorder_level !== null ? $q($chemical->reorder_level) : '—' }}</div><div class="u">per site</div></div>
    </div>

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-map-pin"></i> Stock by site</h3></div>
            @if($bySite->isEmpty())<div class="empty">No stock at any site.</div>@else
            <div class="bars">
                @foreach($bySite as $row)
                @php $low = $chemical->reorder_level !== null && $row['usable'] < $chemical->reorder_level; @endphp
                <div class="b"><span>{{ $row['site']?->name ?? '—' }}</span>
                    <div class="track"><div class="fill" style="--tc:{{ $low ? '#f87171' : $chemical->categoryColor() }};--w:{{ round(min(100, $row['usable'] / $maxSite * 100)) }}%"></div></div>
                    <b style="width:auto;white-space:nowrap">{{ $q($row['usable']) }}</b></div>
                @endforeach
            </div>
            @endif
        </div>
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-info"></i> Details</h3></div>
            <div class="kv">
                <div><small>Unit</small><b>{{ $chemical->unit }}</b></div>
                <div><small>Concentration</small><b>{{ $chemical->concentration ?: '—' }}</b></div>
                <div><small>Density (SG)</small><b>{{ $chemical->density_sg ?? '—' }}</b></div>
                <div><small>Hazard</small><b>{{ $chemical->hazard_class ?: '—' }}</b></div>
            </div>
            @if($chemical->storage_notes)<p class="mini" style="margin-top:12px;white-space:pre-line">{{ $chemical->storage_notes }}</p>@endif
        </div>
    </div>

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-layers"></i> Batches in stock</h3><span class="sub">oldest expiry is loaded first</span></div>
            @if($lots->isEmpty())<div class="empty">Nothing in stock.</div>@else
            <div class="scroll"><table class="t"><thead><tr><th>Batch</th><th>Site</th><th>Expires</th><th>Remaining</th></tr></thead><tbody>
                @foreach($lots as $l)
                <tr><td>{{ $l->batch_no }}</td><td>{{ $l->site?->name }}</td>
                    <td>@if($l->expires_on){{ $d($l->expires_on) }} @if($l->isExpired())<span class="chip bad">Expired</span>@elseif($l->expires_on->lte(now()->addDays(60)))<span class="chip warn">Soon</span>@endif @else —@endif</td>
                    <td><b>{{ $q($l->remaining) }}</b> {{ $chemical->unit }}</td></tr>
                @endforeach
            </tbody></table></div>@endif
        </div>
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-package"></i> On board packages</h3></div>
            @if($onBoard->isEmpty())<div class="empty">Not loaded on any package.</div>@else
            <ul class="list">@foreach($onBoard as $o)<li><i class="fe fe-package"></i><span><a class="lnk" href="{{ route('stimulation.packages.show', $o->package) }}">{{ $o->package?->name }}</a> — <b>{{ $q($o->qty) }}</b> {{ $chemical->unit }}</span></li>@endforeach</ul>@endif
        </div>
    </div>

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-repeat"></i> Movement history</h3></div>
        @include('stimulation.stock._table', ['movements' => $movements, 'hideChemical' => true])
        <div class="pg">{{ $movements->links('pagination::bootstrap-4') }}</div>
    </div>
</div>
@endsection
