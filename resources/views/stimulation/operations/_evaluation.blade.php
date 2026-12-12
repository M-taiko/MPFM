{{-- Result of the job: production before / after (from well tests or typed), skin and PI, outcome. --}}
@php
    use App\Domains\Stimulation\Models\StimulationOperation as Op;
    $gain = $op->oilGainPct();
    $suggest = $op->suggestedOutcome();
    $maxRate = max(1, $op->pre_oil_rate ?? 0, $op->post_oil_rate ?? 0);
    $ev = fn ($k) => old($k, $op->{$k});
    $f = fn ($v, $d = 1) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, $d), '0'), '.');
    $hasEval = $op->pre_oil_rate !== null || $op->post_oil_rate !== null || $op->outcome;
@endphp
<div class="panel" style="margin-top:18px" id="evaluation">
    <div class="ph"><h3><i class="fe fe-trending-up"></i> Evaluation — did it work?</h3>
        @if($op->outcome)<span class="chip {{ Op::OUTCOMES[$op->outcome][1] }}">{{ Op::OUTCOMES[$op->outcome][0] }}</span>@endif</div>

    @if($hasEval && $op->pre_oil_rate !== null && $op->post_oil_rate !== null)
    <div class="ev-grid">
        <div class="ev-bars">
            @foreach([['Before', $op->pre_oil_rate, '#64748b'], ['After', $op->post_oil_rate, $gain !== null && $gain >= 0 ? '#34d399' : '#f87171']] as [$label, $val, $col])
            <div class="evb"><span>{{ $label }}</span><div class="track"><div class="fill" style="--tc:{{ $col }};--w:{{ round($val / $maxRate * 100) }}%"></div></div><b>{{ $f($val, 1) }} <small>bbl/d</small></b></div>
            @endforeach
        </div>
        <div class="ev-gain" style="--c:{{ $gain !== null && $gain >= 0 ? '#34d399' : '#f87171' }}"><small>Net oil gain</small><b>{{ $gain !== null ? ($gain > 0 ? '+' : '').$gain.'%' : '—' }}</b>
            <em>{{ $gain !== null ? ($gain >= 0 ? '+' : '').$f($op->post_oil_rate - $op->pre_oil_rate, 1).' bbl/d' : '' }}</em></div>
        <div class="kv">
            <div><small>Water cut</small><b>{{ $f($op->pre_water_cut) }}% → {{ $f($op->post_water_cut) }}%</b></div>
            <div><small>Gas rate</small><b>{{ $f($op->pre_gas_rate, 2) }} → {{ $f($op->post_gas_rate, 2) }}</b></div>
            <div><small>Skin</small><b>{{ $f($op->skin_before) }} → {{ $f($op->skin_after) }}</b></div>
            <div><small>Productivity index</small><b>{{ $f($op->pi_before, 3) }} → {{ $f($op->pi_after, 3) }}</b></div>
        </div>
    </div>
    @if($op->post_water_cut !== null && $op->pre_water_cut !== null && $op->post_water_cut - $op->pre_water_cut > 10)<div class="msg warn" style="margin-top:12px"><i class="fe fe-alert-triangle"></i><span>Water cut rose by {{ $f($op->post_water_cut - $op->pre_water_cut) }} points — check for water breakthrough.</span></div>@endif
    @if($op->evaluation_notes)<p class="mini" style="margin-top:12px;white-space:pre-line">{{ $op->evaluation_notes }}</p>@endif
    @elseif(! $canApprove)<div class="empty">Not evaluated yet. The supervisor adds the before / after results once the post-job well test is available.</div>@endif

    @if($canApprove)
    <details class="ev-form" @if(! $hasEval) open @endif style="margin-top:16px"><summary class="btn2">{{ $hasEval ? 'Edit evaluation' : 'Add evaluation' }}</summary>
    <form method="POST" action="{{ route('stimulation.operations.evaluation', $op) }}" style="display:block;margin-top:16px">@csrf
        <div class="row">
            <div class="f"><label class="lb" for="pre_ref">Well test before the job</label><select class="fc" id="pre_ref" name="pre_ref"><option value="">— type the rates below —</option>@foreach($preTests as $t)<option value="{{ $t['ref'] }}" @selected(old('pre_ref', $op->pre_ref) === $t['ref'])>{{ $t['date']->format('d M Y') }} · {{ $t['label'] }} · {{ $t['oil'] }} bbl/d</option>@endforeach</select></div>
            <div class="f"><label class="lb" for="post_ref">Well test after the job</label><select class="fc" id="post_ref" name="post_ref"><option value="">— type the rates below —</option>@foreach($postTests as $t)<option value="{{ $t['ref'] }}" @selected(old('post_ref', $op->post_ref) === $t['ref'])>{{ $t['date']->format('d M Y') }} · {{ $t['label'] }} · {{ $t['oil'] }} bbl/d</option>@endforeach</select></div>
        </div>
        <p class="mini" style="margin:10px 0">Choosing a test copies its rates. Leave the test empty to type the rates yourself.</p>
        <div class="row">
            <div class="f"><label class="lb">Oil before (bbl/d)</label><input class="fc" type="number" step="any" min="0" name="pre_oil_rate" value="{{ $ev('pre_oil_rate') }}"></div>
            <div class="f"><label class="lb">Oil after (bbl/d)</label><input class="fc" type="number" step="any" min="0" name="post_oil_rate" value="{{ $ev('post_oil_rate') }}"></div>
            <div class="f"><label class="lb">Water cut before (%)</label><input class="fc" type="number" step="any" min="0" max="100" name="pre_water_cut" value="{{ $ev('pre_water_cut') }}"></div>
            <div class="f"><label class="lb">Water cut after (%)</label><input class="fc" type="number" step="any" min="0" max="100" name="post_water_cut" value="{{ $ev('post_water_cut') }}"></div>
            <div class="f"><label class="lb">Gas before</label><input class="fc" type="number" step="any" min="0" name="pre_gas_rate" value="{{ $ev('pre_gas_rate') }}"></div>
            <div class="f"><label class="lb">Gas after</label><input class="fc" type="number" step="any" min="0" name="post_gas_rate" value="{{ $ev('post_gas_rate') }}"></div>
            <div class="f"><label class="lb">Skin before</label><input class="fc" type="number" step="any" name="skin_before" value="{{ $ev('skin_before') }}"></div>
            <div class="f"><label class="lb">Skin after</label><input class="fc" type="number" step="any" name="skin_after" value="{{ $ev('skin_after') }}"></div>
            <div class="f"><label class="lb">PI before</label><input class="fc" type="number" step="any" min="0" name="pi_before" value="{{ $ev('pi_before') }}"></div>
            <div class="f"><label class="lb">PI after</label><input class="fc" type="number" step="any" min="0" name="pi_after" value="{{ $ev('pi_after') }}"></div>
            <div class="f"><label class="lb">Outcome @if($suggest)<span style="color:var(--cyan)">(suggested: {{ Op::OUTCOMES[$suggest][0] }})</span>@endif</label>
                <select class="fc" name="outcome"><option value="">Use the suggestion</option>@foreach(Op::OUTCOMES as $k => $o)<option value="{{ $k }}" @selected(old('outcome', $op->outcome) === $k)>{{ $o[0] }}</option>@endforeach</select></div>
        </div>
        <div class="f" style="margin-top:14px"><label class="lb">Engineer's notes</label><textarea class="fc" name="evaluation_notes" rows="3" maxlength="4000">{{ $ev('evaluation_notes') }}</textarea></div>
        <p class="mini" style="margin-top:8px">Suggestion rule: oil gain ≥ {{ Op::SUCCESS_GAIN_PCT }}% successful, {{ Op::PARTIAL_GAIN_PCT }}–{{ Op::SUCCESS_GAIN_PCT }}% partial, below {{ Op::PARTIAL_GAIN_PCT }}% unsuccessful.</p>
        <div class="bar"><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-save"></i> Save evaluation</button></div>
    </form></details>
    @endif
</div>
<style>
.ofp .ev-grid { display:grid; grid-template-columns:1.4fr .7fr 1.3fr; gap:18px; align-items:center; }
@media (max-width:1100px) { .ofp .ev-grid { grid-template-columns:1fr; } }
.ofp .evb { display:grid; grid-template-columns:60px 1fr 120px; gap:12px; align-items:center; margin-bottom:12px; font-size:13px; color:var(--sub); }
.ofp .evb .track { height:16px; border-radius:10px; background:rgba(255,255,255,.07); overflow:hidden; } .ofp .evb .fill { height:100%; width:0; border-radius:10px; background:var(--tc); box-shadow:0 0 16px var(--tc); animation:sgBar 1.3s var(--ease) .2s forwards; }
.ofp .evb b { color:#fff; font:700 15px 'Space Grotesk',sans-serif; } .ofp .evb small { color:var(--mute); font-size:10px; }
.ofp .ev-gain { text-align:center; padding:16px; border-radius:20px; border:1px solid var(--c); background:color-mix(in srgb, var(--c) 10%, transparent); box-shadow:0 0 30px color-mix(in srgb, var(--c) 25%, transparent); }
.ofp .ev-gain small { display:block; font-size:10px; letter-spacing:.12em; text-transform:uppercase; color:var(--sub); font-weight:700; } .ofp .ev-gain b { display:block; font:900 38px 'Space Grotesk',sans-serif; color:var(--c); } .ofp .ev-gain em { font-style:normal; color:var(--sub); font-size:12px; }
.ofp details.ev-form > summary { list-style:none; cursor:pointer; display:inline-flex; } .ofp details.ev-form > summary::-webkit-details-marker { display:none; }
</style>
