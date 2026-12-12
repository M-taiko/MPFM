@extends('layouts.master')

@section('title', 'Stimulation')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\StimulationEquipment as Eq;
    $verdictChip = ['ready' => ['ok', 'Ready'], 'attention' => ['warn', 'Needs attention'], 'blocked' => ['bad', 'Not ready']];
    $score = fn ($checks) => count($checks) ? round(collect($checks)->where(1, 'ok')->count() / count($checks) * 100) : 0;
    $max = max(1, $byType->max() ?? 1);
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation Department</div>
                <h1>Stimulation <em>operations</em></h1>
                <div class="meta"><span>Acidizing, fracturing, nitrogen and coiled-tubing spreads.</span>@if($level)<span class="chip info">{{ app(\App\Domains\Stimulation\Services\StimulationAccess::class)->label($level) }}</span>@endif</div>
            </div>
        </div>
        <div class="actions">
            <a class="btn2" href="{{ route('stimulation.packages.index') }}"><i class="fe fe-package"></i> Packages</a>
            <a class="btn2" href="{{ route('stimulation.equipment.index') }}"><i class="fe fe-tool"></i> Equipment</a>
            @if($canManage)<a class="btn2 p" href="{{ route('stimulation.equipment.create') }}"><i class="fe fe-plus"></i> Register equipment</a>@endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif

    <div class="kpis">
        <div class="kpi" style="--c:#fbbf24"><div class="ic"><i class="fe fe-tool"></i></div><div class="l">Equipment</div><div class="v" data-count="{{ $stats['equipment'] }}">{{ $stats['equipment'] }}</div><div class="u">{{ $stats['active'] }} active</div></div>
        <div class="kpi" style="--c:#22d3ee"><div class="ic"><i class="fe fe-package"></i></div><div class="l">Packages</div><div class="v" data-count="{{ $stats['packages'] }}">{{ $stats['packages'] }}</div><div class="u">{{ $stats['ready'] }} ready to deploy</div></div>
        <div class="kpi" style="--c:#34d399"><div class="ic"><i class="fe fe-map-pin"></i></div><div class="l">Deployed</div><div class="v" data-count="{{ $stats['deployed'] }}">{{ $stats['deployed'] }}</div><div class="u">on a site right now</div></div>
        <div class="kpi" style="--c:#a78bfa"><div class="ic"><i class="fe fe-settings"></i></div><div class="l">Out of work</div><div class="v" data-count="{{ $stats['maintenance'] + $stats['out'] }}">{{ $stats['maintenance'] + $stats['out'] }}</div><div class="u">{{ $stats['maintenance'] }} maintenance · {{ $stats['out'] }} out of service</div></div>
        <div class="kpi" style="--c:#f87171"><div class="ic"><i class="fe fe-alert-triangle"></i></div><div class="l">Certificates due</div><div class="v" data-count="{{ $stats['alerts'] }}">{{ $stats['alerts'] }}</div><div class="u">expired or within 30 days</div></div>
    </div>

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-package"></i> Package readiness</h3><a class="lnk" href="{{ route('stimulation.packages.index') }}">All packages</a></div>
            @if($packages->isEmpty())
                <div class="empty">No stimulation package yet.@if($canAdminister) <a class="lnk" href="{{ route('stimulation.packages.index') }}">Create the first one</a>.@endif</div>
            @else
            <div class="scroll"><table class="t"><thead><tr><th>Package</th><th>Readiness</th><th>Checks</th><th>Site</th><th></th></tr></thead><tbody>
                @foreach($packages as $p)
                @php $v = $verdictChip[$p->verdict]; $d = $p->deployments->first(); @endphp
                <tr>
                    <td><b>{{ $p->name }}</b><div class="mini">{{ $p->code }}</div></td>
                    <td><span class="chip {{ $v[0] }}">{{ $v[1] }}</span></td>
                    <td>{{ collect($p->checks)->where(1, 'ok')->count() }} / {{ count($p->checks) }}</td>
                    <td>{{ $d?->site?->name ?? '—' }}</td>
                    <td><a class="lnk" href="{{ route('stimulation.packages.show', $p) }}">Open</a></td>
                </tr>
                @endforeach
            </tbody></table></div>
            @endif
        </div>

        <div class="panel">
            <div class="ph"><h3><i class="fe fe-alert-triangle"></i> Certificates &amp; inspections</h3><span class="sub">{{ $stats['alerts'] }} due</span></div>
            @if($alerts->isEmpty())
                <div class="msg ok"><i class="fe fe-check-circle"></i><span>All certificates and inspections are current.</span></div>
            @else
            <ul class="list q">
                @foreach($alerts as $e)
                @php $due = collect(array_filter([$e->certificate_expires_on, $e->next_inspection_on]))->min(); @endphp
                <li class="{{ $e->certState() === 'expired' ? 'bad' : 'warn' }}"><i class="fe fe-{{ $e->certState() === 'expired' ? 'x-circle' : 'clock' }}"></i>
                    <span><a class="lnk" href="{{ route('stimulation.equipment.show', $e) }}">{{ $e->name }}</a> — {{ $e->certState() === 'expired' ? 'expired' : 'due' }} {{ $due->format('d M Y') }}</span></li>
                @endforeach
            </ul>
            @endif
        </div>
    </div>

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-activity"></i> Jobs in the field</h3><span style="display:flex;gap:10px;align-items:center">@if($jobs['awaiting'] && $canApprove)<span class="chip warn">{{ $jobs['awaiting'] }} to approve</span>@endif<a class="lnk" href="{{ route('stimulation.operations.index') }}">All jobs</a></span></div>
        <div class="kv" style="margin-bottom:14px">
            <div><small>Running now</small><b>{{ $jobs['running'] }}</b></div><div><small>Awaiting approval</small><b>{{ $jobs['awaiting'] }}</b></div>
            <div><small>Finished this month</small><b>{{ $jobs['month'] }}</b></div><div><small>Successful (evaluated)</small><b>{{ $jobs['success'] }} / {{ $jobs['evaluated'] }}</b></div>
        </div>
        @if($activeJobs->isEmpty())<div class="empty">No job is running or waiting for approval.</div>@else
        <div class="scroll"><table class="t"><thead><tr><th>Job</th><th>Well</th><th>Type</th><th>Package</th><th>Status</th><th></th></tr></thead><tbody>
            @foreach($activeJobs as $o)<tr><td><b>{{ $o->operation_no }}</b></td><td>{{ $o->well?->name }}</td><td><span class="tdot" style="--tc:{{ $o->typeColor() }}"></span>{{ $o->typeLabel() }}</td><td>{{ $o->package?->name }}</td><td><span class="chip {{ $o->statusChip() }}">{{ $o->statusLabel() }}</span></td><td><a class="lnk" href="{{ route('stimulation.operations.show', $o) }}">Open</a></td></tr>@endforeach
        </tbody></table></div>@endif
    </div>

    <div class="kpis" style="margin-top:18px">
        <div class="kpi" style="--c:#34d399"><div class="ic"><i class="fe fe-droplet"></i></div><div class="l">Chemicals</div><div class="v" data-count="{{ $chem['count'] }}">{{ $chem['count'] }}</div><div class="u"><a class="lnk" href="{{ route('stimulation.chemicals.index') }}">open catalogue</a></div></div>
        <div class="kpi" style="--c:#f87171"><div class="ic"><i class="fe fe-trending-down"></i></div><div class="l">Low stock</div><div class="v" data-count="{{ $chem['low'] }}">{{ $chem['low'] }}</div><div class="u">below reorder level at a site</div></div>
        <div class="kpi" style="--c:#fbbf24"><div class="ic"><i class="fe fe-clock"></i></div><div class="l">Batches expiring</div><div class="v" data-count="{{ $chem['expiring'] }}">{{ $chem['expiring'] }}</div><div class="u">expired or within 60 days</div></div>
        <div class="kpi" style="--c:#60a5fa"><div class="ic"><i class="fe fe-inbox"></i></div><div class="l">Open requests</div><div class="v" data-count="{{ $chem['open'] }}">{{ $chem['open'] }}</div><div class="u">@if($chem['pending'] && $canApprove)<a class="lnk" href="{{ route('stimulation.requests.index', ['status' => 'requested']) }}">{{ $chem['pending'] }} to approve</a>@else supply from main warehouses @endif</div></div>
    </div>

    @if($lowStock->isNotEmpty() || $expiringLots->isNotEmpty())
    <div class="sg-g3">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-trending-down"></i> Low stock</h3><span class="sub">{{ $chem['low'] }}</span></div>
            @if($lowStock->isEmpty())<div class="msg ok"><i class="fe fe-check-circle"></i><span>Every chemical is above its reorder level.</span></div>@else
            <ul class="list q">@foreach($lowStock as $row)<li class="bad"><i class="fe fe-alert-circle"></i><span><a class="lnk" href="{{ route('stimulation.chemicals.show', $row['chemical']) }}">{{ $row['chemical']->name }}</a> at {{ $row['site']?->name }}: <b>{{ rtrim(rtrim(number_format($row['usable'], 3), '0'), '.') ?: '0' }}</b> / {{ rtrim(rtrim(number_format($row['chemical']->reorder_level, 3), '0'), '.') }} {{ $row['chemical']->unit }}</span></li>@endforeach</ul>@endif
        </div>
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-clock"></i> Batches expiring</h3><span class="sub">{{ $chem['expiring'] }}</span></div>
            @if($expiringLots->isEmpty())<div class="msg ok"><i class="fe fe-check-circle"></i><span>No batch is close to its expiry.</span></div>@else
            <ul class="list q">@foreach($expiringLots as $lot)<li class="{{ $lot->isExpired() ? 'bad' : 'warn' }}"><i class="fe fe-{{ $lot->isExpired() ? 'x-circle' : 'clock' }}"></i><span><a class="lnk" href="{{ route('stimulation.chemicals.show', $lot->chemical_id) }}">{{ $lot->chemical?->name }}</a> · {{ $lot->batch_no }} at {{ $lot->site?->name }} — {{ $lot->isExpired() ? 'expired' : 'expires' }} {{ $lot->expires_on->format('d M Y') }}</span></li>@endforeach</ul>@endif
        </div>
    </div>
    @endif

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-bar-chart-2"></i> Equipment by type</h3><span class="sub">{{ $stats['equipment'] }} registered</span></div>
        @if($byType->isEmpty())
            <div class="empty">No equipment registered yet.</div>
        @else
        <div class="bars">
            @foreach($byType as $type => $n)
            <div class="b"><span><span class="tdot" style="--tc:{{ Eq::TYPES[$type][2] ?? '#94a3b8' }}"></span>{{ Eq::TYPES[$type][0] ?? $type }}</span>
                <div class="track"><div class="fill" style="--tc:{{ Eq::TYPES[$type][2] ?? '#94a3b8' }};--w:{{ round($n / $max * 100) }}%"></div></div><b>{{ $n }}</b></div>
            @endforeach
        </div>
        @endif
    </div>
</div>
<script>
document.querySelectorAll('.kpi .v[data-count]').forEach(function (el) {
    var end = parseInt(el.dataset.count, 10) || 0, t0 = null;
    if (end < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    (function step(ts) { t0 = t0 || ts; var p = Math.min(1, (ts - t0) / 900); el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(step); })(performance.now());
});
</script>
@endsection
