@extends('layouts.master')

@section('title', $package->name)

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\StimulationEquipment as Eq;
    $verdictChip = ['ready' => ['ok', 'Ready'], 'attention' => ['warn', 'Needs attention'], 'blocked' => ['bad', 'Not ready']][$verdict];
    $ok = collect($checks)->where(1, 'ok')->count();
    $pct = count($checks) ? round($ok / count($checks) * 100) : 0;
    $ringColor = ['ready' => '#34d399', 'attention' => '#fbbf24', 'blocked' => '#f87171'][$verdict];
    $d = fn ($x) => $x ? $x->copy()->setTimezone('Asia/Dubai')->format('d M Y') : '—';
    $jobLabel = \App\Domains\Stimulation\Services\StimulationAccess::LABELS;
    $certChip = ['valid' => ['ok', 'Valid'], 'expiring' => ['warn', 'Due soon'], 'expired' => ['bad', 'Expired'], 'none' => ['pending', 'Not set']];
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation package</div>
                <h1>{{ $package->name }}</h1>
                <div class="meta"><a href="{{ route('stimulation.packages.index') }}">&larr; All packages</a><span>{{ $package->code }}</span><span class="chip {{ $verdictChip[0] }}">{{ $verdictChip[1] }}</span></div>
            </div>
        </div>
        <div class="actions">
            @if($generic)
            <a class="btn2" href="{{ route('packages.show', [$package, 'tab' => 'crew']) }}"><i class="fe fe-users"></i> Manage crew</a>
            <a class="btn2" href="{{ route('packages.show', [$package, 'tab' => 'deployments']) }}"><i class="fe fe-map-pin"></i> Deployments</a>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="sg-g2">
        <div class="panel">
            <div class="ph"><h3><i class="fe fe-check-square"></i> Readiness</h3><span class="sub">{{ $ok }} of {{ count($checks) }} checks passed</span></div>
            <div style="display:flex;gap:22px;align-items:center;flex-wrap:wrap;margin-bottom:16px">
                <svg class="ring" viewBox="0 0 100 100" style="--p:{{ $pct }};--c:{{ $ringColor }}" role="img" aria-label="{{ $pct }} percent ready"><circle class="bg" cx="50" cy="50" r="42"/><circle class="fg" cx="50" cy="50" r="42"/><text x="50" y="50">{{ $pct }}%</text></svg>
                <div><span class="chip {{ $verdictChip[0] }}">{{ $verdictChip[1] }}</span><p class="mini" style="margin-top:8px">{{ ['ready' => 'Every check passes — this package can go to a job.', 'attention' => 'Can work, but review the warnings below.', 'blocked' => 'Fix the red items before assigning this package to a job.'][$verdict] }}</p></div>
            </div>
            <ul class="checks">
                @foreach($checks as [$label, $state, $detail])
                <li class="{{ $state }}"><i class="fe fe-{{ ['ok' => 'check-circle', 'warn' => 'alert-triangle', 'bad' => 'x-circle'][$state] }}"></i><b>{{ $label }}</b><span>{{ $detail }}</span></li>
                @endforeach
            </ul>
        </div>

        <div>
            <div class="panel">
                <div class="ph"><h3><i class="fe fe-users"></i> Active crew</h3><span class="sub">{{ $crew->count() }}</span></div>
                @forelse($crew as $a)
                <div class="crew"><span class="av">{{ collect(preg_split('/\s+/', trim($a->user->name ?? '?')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span>
                    <div><b>{{ $a->user->name ?? '—' }}</b><small>{{ $jobLabel[$a->job] ?? ucfirst($a->job) }} · since {{ $d($a->starts_at) }}</small></div></div>
                @empty
                    <div class="empty">No crew assigned.</div>
                @endforelse
            </div>
            <div class="panel" style="margin-top:16px">
                <div class="ph"><h3><i class="fe fe-map-pin"></i> Site</h3></div>
                @if($deployment)
                    <div class="kv"><div><small>Deployed at</small><b>{{ $deployment->site?->name ?? '—' }}</b></div><div><small>Environment</small><b>{{ ucfirst($deployment->environment) }}</b></div><div><small>Since</small><b>{{ $d($deployment->starts_at) }}</b></div></div>
                @else
                    <div class="empty">Not deployed to a site.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-tool"></i> Equipment in this package</h3><span class="sub">{{ $current->count() }} allocated</span></div>
        @if($current->isEmpty())
            <div class="empty">No equipment allocated yet.</div>
        @else
        <div class="scroll"><table class="t"><thead><tr><th>Equipment</th><th>Serial no.</th><th>Capacity</th><th>Certificate</th><th>Since</th>@if($canManage)<th></th>@endif</tr></thead><tbody>
            @foreach($current as $p)
            @php $e = $p->equipment; $c = $certChip[$e->certState()]; @endphp
            <tr>
                <td><span class="tdot" style="--tc:{{ $e->typeColor() }}"></span><a class="lnk" href="{{ route('stimulation.equipment.show', $e) }}">{{ $e->name }}</a><div class="mini">{{ $e->code }} · {{ $e->typeLabel() }}</div></td>
                <td>{{ $e->serial_number ?: '—' }}</td>
                <td>{{ $e->capacity !== null ? rtrim(rtrim(number_format($e->capacity, 2), '0'), '.').' '.$e->capacity_unit : '—' }}</td>
                <td><span class="chip {{ $c[0] }}">{{ $c[1] }}</span></td>
                <td>{{ $d($p->starts_at) }}</td>
                @if($canManage)<td><form method="POST" action="{{ route('stimulation.packages.equipment.release', [$package, $p]) }}" onsubmit="return confirm('Release this equipment from the package?')">@csrf<button class="linkbtn red" type="submit">Release</button></form></td>@endif
            </tr>
            @endforeach
        </tbody></table></div>
        @endif

        @if($canManage)
        <form method="POST" action="{{ route('stimulation.packages.equipment.attach', $package) }}" class="inline-form" style="margin-top:18px">@csrf
            <div class="f"><label class="lb" for="eq_pick"><i class="fe fe-plus-circle"></i> Add equipment</label>
                <select class="fc" id="eq_pick" name="stimulation_equipment_id" required>
                    <option value="">{{ $available->isEmpty() ? 'No free equipment — register more first' : 'Select free equipment…' }}</option>
                    @foreach($available as $e)<option value="{{ $e->id }}">{{ $e->name }} · {{ $e->code }} · {{ $e->typeLabel() }}</option>@endforeach
                </select></div>
            <button class="btn2 p" type="submit" @disabled($available->isEmpty())><i class="fe fe-plus"></i> Add to package</button>
        </form>
        @endif
    </div>

    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-droplet"></i> Chemicals on board</h3>
            @if($canStock)<span style="display:flex;gap:8px"><a class="lnk" href="{{ route('stimulation.stock.create', ['type' => 'load', 'package' => $package->id]) }}">Load</a><a class="lnk" href="{{ route('stimulation.stock.create', ['type' => 'return', 'package' => $package->id]) }}">Return</a></span>@endif</div>
        @if($onBoard->isEmpty())
            <div class="empty">No chemicals loaded on this package.</div>
        @else
        <div class="scroll"><table class="t"><thead><tr><th>Chemical</th><th>Batch</th><th>Loaded from</th><th>Expires</th><th>On board</th></tr></thead><tbody>
            @foreach($onBoard as $l)
            <tr><td><a class="lnk" href="{{ route('stimulation.chemicals.show', $l->chemical_id) }}">{{ $l->chemical?->name }}</a></td><td>{{ $l->batch_no }}</td><td>{{ $l->site?->name }}</td>
                <td>@if($l->expires_on){{ $l->expires_on->format('d M Y') }} @if($l->isExpired())<span class="chip bad">Expired</span>@endif @else —@endif</td>
                <td><b>{{ rtrim(rtrim(number_format($l->onboard, 3), '0'), '.') }}</b> {{ $l->chemical?->unit }}</td></tr>
            @endforeach
        </tbody></table></div>
        @endif
    </div>

    @php $history = $periods->reject(fn ($p) => $current->contains('id', $p->id)); @endphp
    @if($history->isNotEmpty())
    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-clock"></i> Allocation history</h3></div>
        <div class="scroll"><table class="t"><thead><tr><th>Equipment</th><th>From</th><th>To</th></tr></thead><tbody>
            @foreach($history as $p)<tr><td>{{ $p->equipment?->name ?? '—' }} <span class="mini">{{ $p->equipment?->code }}</span></td><td>{{ $d($p->starts_at) }}</td><td>{{ $p->ends_at ? $d($p->ends_at) : 'Open' }}</td></tr>@endforeach
        </tbody></table></div>
    </div>
    @endif
</div>
@endsection
