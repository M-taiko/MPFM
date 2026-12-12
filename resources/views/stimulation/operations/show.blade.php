@extends('layouts.master')

@section('title', $op->operation_no)

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php
    use App\Domains\Stimulation\Models\StimulationOperation as Op;
    $q = fn ($v, $d = 1) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, $d), '0'), '.');
    $dub = fn ($x, $f = 'd M Y H:i') => $x ? $x->copy()->setTimezone('Asia/Dubai')->format($f) : '—';
    $nowLocal = now('Asia/Dubai')->format('Y-m-d\TH:i');
    $steps = [['planned', 'Planned', $dub($op->created_at, 'd M'), $op->creator?->name], ['in_progress', 'Running', $dub($op->started_at), $op->starter?->name], ['completed', 'Awaiting approval', $dub($op->ended_at), $op->completer?->name], ['approved', 'Approved', $dub($op->approved_at), $op->approver?->name]];
    $rank = ['planned' => 0, 'in_progress' => 1, 'completed' => 2, 'approved' => 3, 'cancelled' => -1][$op->status];
    $limit = $op->max_treating_pressure_psi;
@endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> {{ $op->typeLabel() }}</div>
            <h1>{{ $op->operation_no }}</h1>
            <div class="meta"><a href="{{ route('stimulation.operations.index') }}">&larr; All jobs</a><span class="chip {{ $op->statusChip() }}">{{ $op->statusLabel() }}</span>
                <span>{{ $op->well?->name }} @if($op->well?->tower)· {{ $op->well->tower->name }}@endif</span>
                <a href="{{ route('stimulation.packages.show', $op->package) }}">{{ $op->package?->name }}</a></div></div></div>
        <div class="actions">
            @if(in_array($op->status, ['planned', 'in_progress'], true) && $canOperate)<a class="btn2" href="{{ route('stimulation.operations.edit', $op) }}"><i class="fe fe-edit-2"></i> Edit plan</a>@endif
            @if($op->status === 'planned' && $canOperate)
            <form method="POST" action="{{ route('stimulation.operations.start', $op) }}" class="inline-form" style="gap:8px">@csrf
                <input class="fc" type="datetime-local" name="started_at" max="{{ $nowLocal }}" value="{{ $nowLocal }}" style="height:40px;width:auto;border-radius:12px" aria-label="Start time">
                <button class="btn2 p" type="submit"><i class="fe fe-play"></i> Start job</button></form>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($op->return_note && $op->status === 'in_progress')<div class="msg warn" style="margin-top:16px"><i class="fe fe-corner-up-left"></i><span><b>Sent back by the supervisor ({{ $dub($op->returned_at) }}):</b> {{ $op->return_note }}</span></div>@endif
    @if($op->status === 'cancelled')<div class="msg bad" style="margin-top:16px"><i class="fe fe-x-circle"></i><span><b>Cancelled:</b> {{ $op->cancel_reason }}</span></div>@endif
    @if($stats['over_limit'] > 0)<div class="msg bad" style="margin-top:16px"><i class="fe fe-alert-triangle"></i><span>Treating pressure went above the {{ number_format($limit) }} psi limit in <b>{{ $stats['over_limit'] }}</b> reading(s) — peak <b>{{ number_format($stats['max_pressure']) }} psi</b> at {{ $dub($stats['max_pressure_at'], 'H:i') }}.</span></div>@endif

    @if($op->status !== 'cancelled')
    <div class="steps" style="margin-top:18px">@foreach($steps as $i => [$k, $label, $when, $who])
        <div class="step {{ $rank > $i ? 'done' : ($rank === $i ? 'cur' : '') }}"><span class="dot"></span><b>{{ $label }}</b><small>{{ $rank >= $i ? $when : '' }}{{ $rank >= $i && $who ? ' · '.$who : '' }}</small></div>
    @endforeach</div>
    @endif

    <div class="kpis">
        <div class="kpi" style="--c:#22d3ee"><div class="ic"><i class="fe fe-droplet"></i></div><div class="l">Pumped</div><div class="v">{{ $q($stats['volume']) }}</div><div class="u">bbl @if($chart['totalPlanned'] > 0)of {{ $q($chart['totalPlanned']) }} planned @endif</div></div>
        <div class="kpi" style="--c:{{ $stats['over_limit'] ? '#f87171' : '#fbbf24' }}"><div class="ic"><i class="fe fe-gauge"></i></div><div class="l">Max pressure</div><div class="v">{{ $stats['max_pressure'] !== null ? number_format($stats['max_pressure']) : '—' }}</div><div class="u">psi @if($limit)· limit {{ number_format($limit) }}@endif</div></div>
        <div class="kpi" style="--c:#34d399"><div class="ic"><i class="fe fe-activity"></i></div><div class="l">Average rate</div><div class="v">{{ $q($stats['avg_rate'], 2) }}</div><div class="u">bpm @if($stats['max_rate'])· max {{ $q($stats['max_rate'], 1) }}@endif</div></div>
        <div class="kpi" style="--c:#a78bfa"><div class="ic"><i class="fe fe-clock"></i></div><div class="l">Pumping time</div><div class="v">{{ floor($stats['minutes'] / 60) }}h {{ str_pad((string) round(fmod($stats['minutes'], 60)), 2, '0', STR_PAD_LEFT) }}</div><div class="u">{{ $stats['count'] }} readings</div></div>
    </div>

    @php $editable = in_array($op->status, ['planned', 'in_progress'], true); @endphp
    @if($editable && ($canOperate || $canRecord))
    <div class="panel" style="margin-top:18px" id="actions">
        <div class="ph"><h3><i class="fe fe-zap"></i> Actions</h3><span class="sub">{{ $op->isRunning() ? 'the job is running' : 'start the job to record pumping data' }}</span></div>
        <div class="actions" style="justify-content:flex-start">
            @if($canOperate)<button type="button" class="btn2 p" data-open="#add-stage"><i class="fe fe-plus"></i> Add stage</button>@endif
            @if($op->isRunning() && $canRecord)
                <button type="button" class="btn2 p" data-goto="#entry-reading"><i class="fe fe-edit-3"></i> Record a reading</button>
                <button type="button" class="btn2" data-goto="#entry-paste"><i class="fe fe-clipboard"></i> Paste readings</button>
                <button type="button" class="btn2" data-goto="#chem-use"><i class="fe fe-droplet"></i> Chemicals used</button>
                @if($canOperate)<button type="button" class="btn2" data-goto="#finish"><i class="fe fe-flag"></i> Finish the job</button>@endif
            @else
                <button type="button" class="btn2" disabled title="Start the job first"><i class="fe fe-edit-3"></i> Record a reading</button>
                <button type="button" class="btn2" disabled title="Start the job first"><i class="fe fe-clipboard"></i> Paste readings</button>
            @endif
        </div>
    </div>
    @endif

    @include('stimulation.operations._replay')

    <div class="panel" style="margin-top:18px" id="stages">
        <div class="ph"><h3><i class="fe fe-layers"></i> Stages</h3><span style="display:flex;gap:10px;align-items:center"><span class="sub">planned against what was pumped</span>@if($editable && $canOperate)<button type="button" class="btn2" data-open="#add-stage"><i class="fe fe-plus"></i> Add stage</button>@endif</span></div>
        <div class="scroll"><table class="t"><thead><tr><th>#</th><th>Stage</th><th>Fluid</th><th>Planned</th><th>Pumped</th><th style="min-width:150px">Progress</th><th>Max psi</th><th>Avg rate</th><th>Time</th></tr></thead><tbody>
            @foreach($stats['stages'] as $i => $s)
            @php $st = $s['stage']; $pct = $s['pct']; @endphp
            <tr><td>{{ $i + 1 }}</td>
                <td><span class="tdot" style="--tc:{{ $st->color() }}"></span><b>{{ $st->name }}</b><div class="mini">{{ $st->typeLabel() }}</div>@if($editable)<div class="rowact">
@if($canOperate)<button type="button" class="linkbtn" data-edit="#stage-edit-{{ $st->id }}">Edit</button>@endif
                    @if($op->isRunning() && $canRecord)<button type="button" class="linkbtn" data-stage="{{ $st->id }}" title="Record the next reading for this stage">Record</button>@endif
                    @if($canOperate && $s['actual'] === null && count($stats['stages']) > 1)<form method="POST" action="{{ route('stimulation.operations.stages.destroy', [$op, $st]) }}" style="display:inline" onsubmit="return confirm('Remove this stage?')">@csrf @method('DELETE')<button class="linkbtn red" type="submit">Remove</button></form>@endif
</div>@endif</td>
                <td>{{ $st->fluid ?: ($st->chemical?->name ?? '—') }}</td>
                <td>{{ $s['planned'] !== null ? $q($s['planned']).' bbl' : '—' }}</td>
                <td>{{ $s['actual'] !== null ? $q($s['actual']).' bbl' : '—' }}</td>
                <td>@if($pct !== null)<div class="bars"><div class="b" style="grid-template-columns:1fr 44px"><div class="track"><div class="fill" style="--tc:{{ $pct > 110 ? '#fbbf24' : ($pct >= 90 ? '#34d399' : '#22d3ee') }};--w:{{ min(100, $pct) }}%"></div></div><b>{{ $pct }}%</b></div></div>@else<span class="mini">—</span>@endif</td>
                <td>{{ $s['max_pressure'] !== null ? number_format($s['max_pressure']) : '—' }}</td>
                <td>{{ $q($s['avg_rate'], 2) }}</td>
                <td>{{ $s['start'] ? $dub($s['start'], 'H:i').' – '.$dub($s['end'], 'H:i') : '—' }}</td>
                </tr>
            @if($editable && $canOperate)
            <tr class="edit-row" id="stage-edit-{{ $st->id }}" hidden><td colspan="9">
                <form method="POST" action="{{ route('stimulation.operations.stages.update', [$op, $st]) }}" style="display:block">@csrf @method('PUT')
                    <div class="row">
                        <div class="f"><label class="lb">Stage name</label><input class="fc" name="name" required maxlength="120" value="{{ $st->name }}"></div>
                        <div class="f"><label class="lb">Type</label><select class="fc" name="stage_type">@foreach(Op::STAGE_TYPES as $k => $t)<option value="{{ $k }}" @selected($st->stage_type === $k)>{{ $t[0] }}</option>@endforeach</select></div>
                        <div class="f"><label class="lb">Fluid</label><input class="fc" name="fluid" maxlength="160" value="{{ $st->fluid }}"></div>
                        <div class="f"><label class="lb">Chemical</label><select class="fc" name="chemical_id"><option value="">—</option>@foreach($chemicals as $c)<option value="{{ $c->id }}" @selected($st->chemical_id == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                        <div class="f"><label class="lb">Planned volume (bbl)</label><input class="fc" type="number" step="any" min="0" name="planned_volume_bbl" value="{{ $st->planned_volume_bbl }}"></div>
                        <div class="f"><label class="lb">Planned rate (bpm)</label><input class="fc" type="number" step="any" min="0" name="planned_rate_bpm" value="{{ $st->planned_rate_bpm }}"></div>
                        <div class="f"><label class="lb">Max pressure (psi)</label><input class="fc" type="number" min="0" name="planned_max_pressure_psi" value="{{ $st->planned_max_pressure_psi }}"></div>
                    </div>
                    <div class="bar" style="margin-top:12px"><span class="hint">Pumping data already recorded stays on this stage.</span><span class="sp"></span><button type="button" class="btn2" data-edit="#stage-edit-{{ $st->id }}">Cancel</button><button class="btn2 p" type="submit"><i class="fe fe-save"></i> Save stage</button></div>
                </form></td></tr>
            @endif
            @endforeach
        </tbody></table></div>

        @if($editable && $canOperate)
        <details class="ev-form" id="add-stage" style="margin-top:16px" @if($errors->has('name') || $errors->has('stage_type')) open @endif><summary class="btn2"><i class="fe fe-plus"></i> Add a stage to this job</summary>
        <form method="POST" action="{{ route('stimulation.operations.stages.store', $op) }}" style="display:block;margin-top:14px">@csrf
            <div class="row">
                <div class="f"><label class="lb" for="ns_name">Stage name <b>*</b></label><input class="fc" id="ns_name" name="name" required maxlength="120" value="{{ old('name') }}" placeholder="e.g. Extra diverter"></div>
                <div class="f"><label class="lb" for="ns_type">Type <b>*</b></label><select class="fc" id="ns_type" name="stage_type">@foreach(Op::STAGE_TYPES as $k => $t)<option value="{{ $k }}" @selected(old('stage_type') === $k)>{{ $t[0] }}</option>@endforeach</select></div>
                <div class="f"><label class="lb" for="ns_fluid">Fluid</label><input class="fc" id="ns_fluid" name="fluid" maxlength="160" value="{{ old('fluid') }}" placeholder="e.g. 15% HCl"></div>
                <div class="f"><label class="lb" for="ns_chem">Chemical</label><select class="fc" id="ns_chem" name="chemical_id"><option value="">—</option>@foreach($chemicals as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                <div class="f"><label class="lb" for="ns_vol">Planned volume (bbl)</label><input class="fc" type="number" step="any" min="0" id="ns_vol" name="planned_volume_bbl" value="{{ old('planned_volume_bbl') }}"></div>
                <div class="f"><label class="lb" for="ns_rate">Planned rate (bpm)</label><input class="fc" type="number" step="any" min="0" id="ns_rate" name="planned_rate_bpm" value="{{ old('planned_rate_bpm') }}"></div>
                <div class="f"><label class="lb" for="ns_p">Max pressure (psi)</label><input class="fc" type="number" min="0" id="ns_p" name="planned_max_pressure_psi" value="{{ old('planned_max_pressure_psi') }}"></div>
            </div>
            <div class="bar" style="margin-top:14px"><span class="hint">The stage is added at the end. Pumping data already recorded is not touched.</span><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-plus"></i> Add stage</button></div>
        </form></details>
        @endif
        @if($op->objective || $op->formation || $op->interval_top_m !== null)
        <div class="kv" style="margin-top:14px">
            @if($op->formation)<div><small>Formation</small><b>{{ $op->formation }}</b></div>@endif
            @if($op->interval_top_m !== null)<div><small>Interval (m MD)</small><b>{{ $q($op->interval_top_m) }} – {{ $q($op->interval_bottom_m) }}</b></div>@endif
            @if($op->design_rate_bpm)<div><small>Design rate</small><b>{{ $q($op->design_rate_bpm) }} bpm</b></div>@endif
        </div>
        @if($op->objective)<p class="mini" style="margin-top:10px;white-space:pre-line"><b>Objective:</b> {{ $op->objective }}</p>@endif
        @endif
    </div>

    @if($op->isRunning() && $canRecord)
    <div class="sg-g3">
        <div class="panel" id="entry-reading">
            <div class="ph"><h3><i class="fe fe-edit-3"></i> Record a reading</h3></div>
            <form method="POST" action="{{ route('stimulation.operations.readings.store', $op) }}" style="display:block">@csrf
                <div class="row">
                    <div class="f"><label class="lb" for="rd_at">Time <b>*</b></label><input class="fc" type="datetime-local" id="rd_at" name="recorded_at" required max="{{ $nowLocal }}" value="{{ $nowLocal }}"></div>
                    <div class="f"><label class="lb" for="rd_p">Treating pressure (psi) <b>*</b></label><input class="fc" type="number" step="any" min="0" id="rd_p" name="treating_pressure_psi" required></div>
                    <div class="f"><label class="lb" for="rd_r">Rate (bpm) <b>*</b></label><input class="fc" type="number" step="any" min="0" id="rd_r" name="rate_bpm" required></div>
                    <div class="f"><label class="lb" for="rd_v">Cumulative volume (bbl)</label><input class="fc" type="number" step="any" min="0" id="rd_v" name="cumulative_volume_bbl" placeholder="Auto from rate if empty"></div>
                    <div class="f"><label class="lb" for="rd_s">Stage</label><select class="fc" id="rd_s" name="stimulation_stage_id"><option value="">Same as last reading</option>@foreach($op->stages as $s)<option value="{{ $s->id }}">{{ $s->seq }}. {{ $s->name }}</option>@endforeach</select></div>
                    <div class="f"><label class="lb" for="rd_a">Annulus pressure (psi)</label><input class="fc" type="number" step="any" min="0" id="rd_a" name="annulus_pressure_psi"></div>
                </div>
                <div class="bar" style="margin-top:14px"><span class="hint">Readings go in time order.</span><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-plus"></i> Add reading</button></div>
            </form>
        </div>
        <div class="panel" id="entry-paste">
            <div class="ph"><h3><i class="fe fe-clipboard"></i> Paste several readings</h3></div>
            <form method="POST" action="{{ route('stimulation.operations.readings.import', $op) }}" style="display:block">@csrf
                <div class="f"><label class="lb" for="paste">One reading per line: time, pressure, rate [, volume]</label>
                    <textarea class="fc" id="paste" name="paste" rows="6" required placeholder="10:05, 2150, 3.5&#10;10:08, 2210, 3.6&#10;10:11, 2240, 3.6, 31.4"></textarea></div>
                <div class="f" style="margin-top:12px"><label class="lb" for="paste_s">Stage for all pasted lines</label><select class="fc" id="paste_s" name="stimulation_stage_id"><option value="">Same as last reading</option>@foreach($op->stages as $s)<option value="{{ $s->id }}">{{ $s->seq }}. {{ $s->name }}</option>@endforeach</select></div>
                <div class="bar" style="margin-top:14px"><span class="hint">Times are Dubai time. One bad line rejects the paste.</span><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-upload"></i> Import</button></div>
            </form>
        </div>
    </div>
    @endif

    @if($readings->isNotEmpty())
    <div class="panel" style="margin-top:18px">
        <div class="ph"><h3><i class="fe fe-list"></i> Pumping record</h3><span class="sub">latest {{ $readings->count() }} of {{ $stats['count'] }}</span></div>
        <div class="scroll"><table class="t"><thead><tr><th>Time</th><th>Stage</th><th>Pressure</th><th>Rate</th><th>Cumulative</th><th>By</th></tr></thead><tbody>
            @foreach($readings as $r)
            <tr><td>{{ $dub($r->recorded_at) }}@if($op->isRunning())<div class="rowact">@if($canRecord && ($r->recorded_by === auth()->id() || $canOperate))<button type="button" class="linkbtn" data-edit="#rd-edit-{{ $r->id }}">Edit</button> <form method="POST" action="{{ route('stimulation.operations.readings.destroy', [$op, $r]) }}" style="display:inline" onsubmit="return confirm('Remove this reading?')">@csrf @method('DELETE')<button class="linkbtn red" type="submit">Remove</button></form>@endif</div>@endif</td><td>{{ $r->stage?->name ?? '—' }}</td>
                <td @if($limit && $r->treating_pressure_psi > $limit) style="color:var(--red);font-weight:700" @endif>{{ number_format($r->treating_pressure_psi) }} psi</td>
                <td>{{ $q($r->rate_bpm, 2) }} bpm</td><td>{{ $q($r->cumulative_volume_bbl, 1) }} bbl</td><td>{{ $r->recorder?->name }}</td>
            </tr>
            @if($op->isRunning() && $canRecord && ($r->recorded_by === auth()->id() || $canOperate))
            <tr class="edit-row" id="rd-edit-{{ $r->id }}" hidden><td colspan="6">
                <form method="POST" action="{{ route('stimulation.operations.readings.update', [$op, $r]) }}" style="display:block">@csrf @method('PUT')
                    <div class="row">
                        <div class="f"><label class="lb">Time</label><input class="fc" type="datetime-local" name="recorded_at" required max="{{ $nowLocal }}" value="{{ $r->recorded_at->copy()->setTimezone('Asia/Dubai')->format('Y-m-d\TH:i') }}"></div>
                        <div class="f"><label class="lb">Treating pressure (psi)</label><input class="fc" type="number" step="any" min="0" name="treating_pressure_psi" required value="{{ $r->treating_pressure_psi }}"></div>
                        <div class="f"><label class="lb">Rate (bpm)</label><input class="fc" type="number" step="any" min="0" name="rate_bpm" required value="{{ $r->rate_bpm }}"></div>
                        <div class="f"><label class="lb">Cumulative volume (bbl)</label><input class="fc" type="number" step="any" min="0" name="cumulative_volume_bbl" value="{{ $r->cumulative_volume_bbl }}"></div>
                        <div class="f"><label class="lb">Stage</label><select class="fc" name="stimulation_stage_id"><option value="">— none —</option>@foreach($op->stages as $s)<option value="{{ $s->id }}" @selected($r->stimulation_stage_id === $s->id)>{{ $s->seq }}. {{ $s->name }}</option>@endforeach</select></div>
                        <div class="f"><label class="lb">Annulus pressure (psi)</label><input class="fc" type="number" step="any" min="0" name="annulus_pressure_psi" value="{{ $r->annulus_pressure_psi }}"></div>
                    </div>
                    <div class="bar" style="margin-top:12px"><span class="hint">The time and volume must stay between the readings before and after.</span><span class="sp"></span><button type="button" class="btn2" data-edit="#rd-edit-{{ $r->id }}">Cancel</button><button class="btn2 p" type="submit"><i class="fe fe-save"></i> Save reading</button></div>
                </form></td></tr>
            @endif
            @endforeach
        </tbody></table></div>
    </div>
    @endif

    <div class="panel" style="margin-top:18px" id="chem-use">
        <div class="ph"><h3><i class="fe fe-droplet"></i> Chemicals used</h3><span class="sub">taken from what {{ $op->package?->name }} carries</span></div>
        @if($consumed->isEmpty())<div class="empty">No chemicals recorded as used.</div>@else
        <div class="scroll"><table class="t"><thead><tr><th>Chemical</th><th>Batch</th><th>Quantity</th><th>When</th></tr></thead><tbody>
            @foreach($consumed as $m)<tr><td><a class="lnk" href="{{ route('stimulation.chemicals.show', $m->chemical_id) }}">{{ $m->chemical?->name }}</a></td><td>{{ $m->lot?->batch_no }}</td><td><b>{{ $q($m->quantity, 3) }}</b> {{ $m->chemical?->unit }}</td><td>{{ $dub($m->occurred_at) }}</td></tr>@endforeach
        </tbody></table></div>@endif
        @if($op->isRunning() && $canRecord)
        <form method="POST" action="{{ route('stimulation.operations.consume', $op) }}" class="inline-form" style="margin-top:16px">@csrf
            <div class="f"><label class="lb" for="cs_c">Chemical used</label>
                <select class="fc" id="cs_c" name="chemical_id" required><option value="">{{ $onBoard->isEmpty() ? 'Nothing on board — load chemicals onto the package first' : 'Select…' }}</option>
                    @foreach($onBoard->groupBy('chemical_id') as $cid => $lots)<option value="{{ $cid }}">{{ $lots->first()->chemical?->name }} — {{ $q($lots->sum('onboard'), 3) }} {{ $lots->first()->chemical?->unit }} on board</option>@endforeach</select></div>
            <div class="f"><label class="lb" for="cs_q">Quantity</label><input class="fc" type="number" step="any" min="0" id="cs_q" name="quantity" required></div>
            <div class="f"><label class="lb" for="cs_n">Note</label><input class="fc" id="cs_n" name="notes" maxlength="500"></div>
            <button class="btn2 p" type="submit" @disabled($onBoard->isEmpty())><i class="fe fe-check"></i> Record use</button>
        </form>
        <p class="mini" style="margin-top:8px">Unused chemicals are returned from the <a class="lnk" href="{{ route('stimulation.stock.create', ['type' => 'return', 'package' => $op->equipment_package_id]) }}">package return</a> screen once the job is done.</p>
        @endif
    </div>

    @if($op->isRunning() && $canOperate)
    <div class="panel" style="margin-top:18px" id="finish">
        <div class="ph"><h3><i class="fe fe-flag"></i> Finish the job</h3></div>
        <form method="POST" action="{{ route('stimulation.operations.complete', $op) }}" style="display:block">@csrf
            <div class="f"><label class="lb" for="summary">Job summary for the supervisor</label><textarea class="fc" id="summary" name="summary" rows="3" maxlength="4000" placeholder="What was done, problems met, anything the supervisor should check">{{ old('summary', $op->summary) }}</textarea></div>
            <div class="bar" style="margin-top:14px"><span class="hint">Completing sends the job to the supervisor for approval. Pumping data then stops.</span><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-check-circle"></i> Complete job</button></div>
        </form>
    </div>
    @endif

    @if($op->summary && $op->status !== 'in_progress')<div class="panel" style="margin-top:18px"><div class="ph"><h3><i class="fe fe-file-text"></i> Operator's summary</h3></div><p class="mini" style="white-space:pre-line;font-size:13px">{{ $op->summary }}</p></div>@endif

    @if($op->status === 'completed' && $canApprove)
    <div class="panel" style="margin-top:18px;border-color:rgba(251,191,36,.45)">
        <div class="ph"><h3><i class="fe fe-check-square"></i> Supervisor approval</h3></div>
        <form method="POST" action="{{ route('stimulation.operations.approval', $op) }}" class="inline-form">@csrf
            <div class="f" style="flex:3"><label class="lb" for="ap_n">Note (required when sending back)</label><input class="fc" id="ap_n" name="note" maxlength="2000"></div>
            <button class="btn2 p" name="decision" value="approve" type="submit"><i class="fe fe-check"></i> Approve job</button>
            <button class="btn2" name="decision" value="return" type="submit"><i class="fe fe-corner-up-left"></i> Send back</button>
        </form>
    </div>
    @elseif($op->status === 'approved')<div class="msg ok" style="margin-top:18px"><i class="fe fe-check-circle"></i><span>Approved by <b>{{ $op->approver?->name }}</b> on {{ $dub($op->approved_at) }}.@if($op->approval_note) “{{ $op->approval_note }}”@endif</span></div>@endif

    @if($op->isFinished())
    <div class="panel" style="margin-top:18px" id="locked">
        <div class="ph"><h3><i class="fe fe-lock"></i> This job is {{ $op->status === 'approved' ? 'approved and locked' : 'completed and waiting for approval' }}</h3></div>
        <p class="mini" style="font-size:13px">Stages, pumping readings and chemicals can no longer be added or edited. @if($op->status === 'completed')The supervisor can approve it or send it back to the operator.@else A supervisor can reopen it if a correction is needed.@endif</p>
        @if($op->status === 'approved' && $canApprove)
        <form method="POST" action="{{ route('stimulation.operations.reopen', $op) }}" class="inline-form" style="margin-top:12px">@csrf
            <div class="f" style="flex:3"><label class="lb" for="ro_n">Reason for reopening <b>*</b></label><input class="fc" id="ro_n" name="return_note" required maxlength="2000" placeholder="e.g. Wrong volume entered for stage 2"></div>
            <button class="btn2 p" type="submit" onclick="return confirm('Reopen this approved job for correction?')"><i class="fe fe-unlock"></i> Reopen for correction</button>
        </form>
        @endif
    </div>
    @endif

    @if($op->isFinished())@include('stimulation.operations._evaluation')@endif

    @if(in_array($op->status, ['planned', 'in_progress'], true) && $canOperate)
    <details class="panel" style="margin-top:18px"><summary class="linkbtn red">Cancel this job…</summary>
        <form method="POST" action="{{ route('stimulation.operations.cancel', $op) }}" class="inline-form" style="margin-top:12px">@csrf
            <div class="f" style="flex:3"><label class="lb" for="cx">Reason <b>*</b></label><input class="fc" id="cx" name="cancel_reason" required maxlength="1000"></div>
            <button class="btn2" type="submit" onclick="return confirm('Cancel this job?')"><i class="fe fe-x"></i> Cancel job</button></form>
    </details>
    @endif
</div>
<script>
(function () {
    function go(el) { if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
    document.querySelectorAll('[data-open]').forEach(function (b) { b.addEventListener('click', function () { var d = document.querySelector(b.dataset.open); if (d) { d.open = true; go(d); var i = d.querySelector('input:not([type=hidden])'); if (i) setTimeout(function () { i.focus(); }, 400); } }); });
    document.querySelectorAll('[data-edit]').forEach(function (b) { b.addEventListener('click', function () { var r = document.querySelector(b.dataset.edit); if (r) { r.hidden = !r.hidden; if (!r.hidden) go(r); } }); });
    document.querySelectorAll('[data-goto]').forEach(function (b) { b.addEventListener('click', function () { var t = document.querySelector(b.dataset.goto); go(t); var i = t && t.querySelector('input:not([type=hidden]),textarea'); if (i) setTimeout(function () { i.focus(); }, 450); }); });
    document.querySelectorAll('[data-stage]').forEach(function (b) { b.addEventListener('click', function () {
        var sel = document.getElementById('rd_s'); if (sel) { sel.value = b.dataset.stage; sel.dispatchEvent(new Event('change', { bubbles: true })); }
        go(document.getElementById('entry-reading')); var i = document.getElementById('rd_p'); if (i) setTimeout(function () { i.focus(); }, 450);
    }); });
})();
</script>
@endsection
