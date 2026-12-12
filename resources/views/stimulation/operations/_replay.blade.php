{{-- Animated treatment replay: pressure/rate chart with stage bands, gauges, and a wellbore showing the fluid moving down and out into the formation.
     Everything is drawn from the pumping readings the crew recorded. Plain SVG + JS, no libraries. --}}
<div class="panel replay" id="replay" style="margin-top:18px">
    <div class="ph"><h3><i class="fe fe-play-circle"></i> Treatment replay</h3><span class="sub" id="rpClock">—</span></div>

    @if(count($chart['readings']) < 2)
        <div class="empty">The replay appears once at least two pumping readings are recorded.</div>
    @else
    <div class="rp-controls">
        <button type="button" class="btn2 p" id="rpPlay" aria-label="Play or pause"><i class="fe fe-play"></i> <span>Play</span></button>
        <button type="button" class="btn2" id="rpRestart" aria-label="Restart"><i class="fe fe-rotate-ccw"></i></button>
        <input type="range" id="rpScrub" min="0" max="1000" value="0" aria-label="Replay position">
        <select class="fc" id="rpSpeed" aria-label="Speed" data-native-select="1" style="width:84px;flex:none"><option value="0.5">0.5×</option><option value="1" selected>1×</option><option value="2">2×</option><option value="4">4×</option></select>
    </div>

    <div class="rp-grid">
        <div class="rp-left">
            <svg id="rpChart" viewBox="0 0 900 360" role="img" aria-label="Treating pressure and rate against time">
                <defs>
                    <linearGradient id="rpVol" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3b82f6" stop-opacity=".35"/><stop offset="1" stop-color="#3b82f6" stop-opacity="0"/></linearGradient>
                    <clipPath id="rpClip"><rect id="rpClipRect" x="0" y="-40" width="0" height="400"/></clipPath>
                    <filter id="rpGlow" x="-5%" y="-5%" width="110%" height="110%"><feGaussianBlur stdDeviation="2.2" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                </defs>
                <g id="rpGrid"></g><g id="rpBands"></g>
                <g clip-path="url(#rpClip)"><path id="rpVolArea" fill="url(#rpVol)"/><path id="rpRate" fill="none" stroke="#fbbf24" stroke-width="2.4" stroke-linejoin="round" filter="url(#rpGlow)"/><path id="rpPress" fill="none" stroke="#22d3ee" stroke-width="2.8" stroke-linejoin="round" filter="url(#rpGlow)"/></g>
                <g id="rpLimit"></g>
                <g id="rpHead"><line id="rpHeadLine" y1="0" y2="290" stroke="#fff" stroke-opacity=".55" stroke-dasharray="4 4"/><circle id="rpDotP" r="5" fill="#22d3ee" stroke="#04111f" stroke-width="2"/><circle id="rpDotR" r="5" fill="#fbbf24" stroke="#04111f" stroke-width="2"/></g>
                <g id="rpAxes"></g>
            </svg>
            <div class="rp-gauges" style="grid-template-columns:repeat(2,minmax(0,300px));margin-bottom:6px">
                <div class="gauge"><svg viewBox="0 0 160 100" id="gP"></svg><small>Treating pressure</small></div>
                <div class="gauge"><svg viewBox="0 0 160 100" id="gR"></svg><small>Pump rate</small></div>
            </div>
            <div class="rp-legend"><span><i style="background:#22d3ee"></i> Treating pressure (psi)</span><span><i style="background:#fbbf24"></i> Rate (bpm)</span><span><i style="background:#3b82f6;opacity:.6"></i> Cumulative volume</span><span class="lim"><i style="background:#f87171"></i> Pressure limit</span><span id="rpStageLegend"></span></div>
        </div>

        <div class="rp-right">
            <div class="rp-read">
                <div><small>Pressure</small><b id="rdP">—</b><em>psi</em></div>
                <div><small>Rate</small><b id="rdR">—</b><em>bpm</em></div>
                <div><small>Pumped</small><b id="rdV">—</b><em>bbl</em></div>
            </div>
            <div class="rp-stage"><span id="rdStageDot"></span><b id="rdStage">—</b><span id="rdWarn" class="chip bad" style="display:none">Over limit</span></div>
            <div class="rp-well">
                <svg id="rpWell" viewBox="0 0 260 420" role="img" aria-label="Wellbore with the fluid being pumped">
                    <defs>
                        <linearGradient id="rwRock" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b1730"/><stop offset="1" stop-color="#14233f"/></linearGradient>
                        <pattern id="rwHatch" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(35)"><line x1="0" y1="0" x2="0" y2="8" stroke="#1e3a66" stroke-width="1" opacity=".55"/></pattern>
                        <clipPath id="rwTube"><rect x="116" y="46" width="28" height="280"/></clipPath>
                    </defs>
                    <rect x="0" y="40" width="260" height="380" fill="url(#rwRock)"/><rect x="0" y="40" width="260" height="380" fill="url(#rwHatch)"/>
                    <rect x="0" y="296" width="260" height="62" fill="#3b82f6" opacity=".10"/><line x1="0" y1="296" x2="260" y2="296" stroke="#3b82f6" stroke-opacity=".35" stroke-dasharray="3 5"/><line x1="0" y1="358" x2="260" y2="358" stroke="#3b82f6" stroke-opacity=".35" stroke-dasharray="3 5"/>
                    <text x="8" y="292" class="rw-t">Pay zone</text>
                    <g id="rwBloom"><ellipse id="rwBL" cx="104" cy="327" rx="6" ry="10" fill="#22d3ee" opacity="0"/><ellipse id="rwBR" cx="156" cy="327" rx="6" ry="10" fill="#22d3ee" opacity="0"/></g>
                    <rect x="104" y="40" width="52" height="300" rx="3" fill="#0a1220" stroke="#64748b" stroke-width="3"/>
                    <rect x="116" y="46" width="28" height="280" fill="#060d1a" stroke="#94a3b8" stroke-width="2"/>
                    <g clip-path="url(#rwTube)"><g id="rwFluid"></g><line id="rwFlow" x1="130" y1="46" x2="130" y2="326" stroke="#fff" stroke-opacity=".55" stroke-width="2.4" stroke-dasharray="3 12"/></g>
                    <g stroke="#fbbf24" stroke-width="3" stroke-linecap="round"><line x1="100" y1="318" x2="110" y2="318"/><line x1="100" y1="327" x2="110" y2="327"/><line x1="100" y1="336" x2="110" y2="336"/><line x1="150" y1="318" x2="160" y2="318"/><line x1="150" y1="327" x2="160" y2="327"/><line x1="150" y1="336" x2="160" y2="336"/></g>
                    <rect x="108" y="28" width="44" height="12" rx="3" fill="#475569"/><rect x="123" y="14" width="14" height="16" rx="2" fill="#64748b"/>
                    <text x="130" y="10" class="rw-t" text-anchor="middle">Wellhead</text>
                    <text x="130" y="372" class="rw-t" text-anchor="middle" fill="#fbbf24">Perforations</text>
                    <text x="130" y="392" class="rw-t" text-anchor="middle" id="rwInterval"></text>
                </svg>
            </div>
</div>
    </div>
    @endif
</div>

@if(count($chart['readings']) >= 2)
<style>
.ofp .replay .rp-controls { display:flex; gap:10px; align-items:center; margin-bottom:14px; flex-wrap:wrap; }
.ofp .replay #rpScrub { flex:1; min-width:160px; accent-color:#22d3ee; }
.ofp .replay #rpSpeed { width:84px; height:40px; border-radius:12px; font-size:13px; }
.ofp .rp-grid { display:grid; grid-template-columns:1.7fr 1fr; gap:18px; }
@media (max-width:1100px) { .ofp .rp-grid { grid-template-columns:1fr; } }
.ofp #rpChart { width:100%; height:auto; display:block; background:rgba(2,8,20,.5); border-radius:16px; border:1px solid var(--line); }
.ofp #rpChart text { fill:#8da4bf; font:600 11px 'Inter',sans-serif; } .ofp #rpChart .axt { fill:#9fb0cf; }
.ofp .rp-legend { display:flex; flex-wrap:wrap; gap:14px; margin-top:10px; font-size:12px; color:var(--sub); }
.ofp .rp-legend i { display:inline-block; width:14px; height:4px; border-radius:2px; margin-right:6px; vertical-align:middle; }
.ofp .rp-legend .stg { display:inline-flex; align-items:center; gap:5px; margin-left:6px; } .ofp .rp-legend .stg s { width:10px; height:10px; border-radius:3px; display:inline-block; }
.ofp .rp-read { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
.ofp .rp-read div { padding:10px 12px; border-radius:14px; background:var(--glass); border:1px solid var(--line); text-align:center; }
.ofp .rp-read small { display:block; font-size:10px; letter-spacing:.1em; text-transform:uppercase; color:var(--mute); font-weight:700; }
.ofp .rp-read b { display:block; font:800 22px 'Space Grotesk',sans-serif; color:#fff; font-variant-numeric:tabular-nums; } .ofp .rp-read em { font-style:normal; font-size:11px; color:var(--sub); }
.ofp .rp-stage { display:flex; align-items:center; gap:10px; margin:12px 0; padding:9px 14px; border-radius:14px; border:1px solid var(--line); background:var(--glass); font-size:13px; }
.ofp .rp-stage #rdStageDot { width:12px; height:12px; border-radius:50%; background:#64748b; box-shadow:0 0 12px currentColor; transition:background .3s; } .ofp .rp-stage .chip { margin-left:auto; animation:rpBlink .8s infinite; }
@keyframes rpBlink { 50% { opacity:.35; } }
.ofp .rp-well svg { width:100%; max-width:260px; height:auto; display:block; margin:0 auto; border-radius:16px; border:1px solid var(--line); background:#060d1a; }
.ofp .rw-t { fill:#8da4bf; font:600 10px 'Inter',sans-serif; }
.ofp #rwFlow { animation:rwFlow .9s linear infinite; } @keyframes rwFlow { to { stroke-dashoffset:-30; } }
.ofp .rp-gauges { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:12px; }
.ofp .gauge { padding:8px 8px 10px; border-radius:14px; border:1px solid var(--line); background:var(--glass); text-align:center; }
.ofp .gauge svg { width:100%; height:auto; display:block; } .ofp .gauge small { font-size:10.5px; color:var(--sub); letter-spacing:.06em; text-transform:uppercase; font-weight:700; }
.ofp .gauge .gt { fill:#8da4bf; font:600 8px 'Inter',sans-serif; text-anchor:middle; } .ofp .gauge .gv { fill:#fff; font:800 15px 'Space Grotesk',sans-serif; text-anchor:middle; }
@media (prefers-reduced-motion:reduce) { .ofp #rwFlow, .ofp .rp-stage .chip { animation:none; } }
</style>
<script>
(function () {
    var D = @json($chart), R = D.readings, NS = 'http://www.w3.org/2000/svg';
    var W = 788, H = 290, L = 56, T = 34;
    var tmax = R[R.length - 1].t || 1, vmax = Math.max(1, R[R.length - 1].v);
    var pPeak = Math.max.apply(null, R.map(function (r) { return r.p; })), rPeak = Math.max.apply(null, R.map(function (r) { return r.r; }));
    var pmax = Math.ceil(Math.max(1000, pPeak * 1.1, (D.limit || 0) * 1.08) / 500) * 500;
    var rraw = Math.max(1, rPeak * 1.2, (D.designRate || 0) * 1.1), rmax = rraw < 10 ? Math.ceil(rraw) : Math.ceil(rraw / 5) * 5;
    var stageById = {}; D.stages.forEach(function (s) { stageById[s.id] = s; });
    var $ = function (id) { return document.getElementById(id); };
    function el(tag, attrs, parent) { var e = document.createElementNS(NS, tag); for (var k in attrs) e.setAttribute(k, attrs[k]); if (parent) parent.appendChild(e); return e; }
    var X = function (t) { return L + t / tmax * W; }, YP = function (p) { return T + H - p / pmax * H; }, YR = function (r) { return T + H - r / rmax * H; }, YV = function (v) { return T + H - v / vmax * H * 0.4; };

    // ── static chart furniture ──
    var grid = $('rpGrid'), axes = $('rpAxes'), bands = $('rpBands');
    for (var i = 0; i <= 5; i++) {
        var y = T + H - H * i / 5; el('line', { x1: L, x2: L + W, y1: y, y2: y, stroke: 'rgba(96,165,250,.14)' }, grid);
        el('text', { x: L - 8, y: y + 4, 'text-anchor': 'end', class: 'axt', fill: '#22d3ee' }, axes).textContent = Math.round(pmax * i / 5);
        el('text', { x: L + W + 8, y: y + 4, class: 'axt' }, axes).textContent = (rmax * i / 5).toFixed(rmax < 10 ? 1 : 0);
    }
    var step = Math.max(1, Math.ceil(tmax / 8 / 5) * 5);
    for (var m = 0; m <= tmax; m += step) { el('line', { x1: X(m), x2: X(m), y1: T + H, y2: T + H + 5, stroke: '#64748b' }, axes); el('text', { x: X(m), y: T + H + 18, 'text-anchor': 'middle', class: 'axt' }, axes).textContent = m + ' min'; }
    el('text', { x: L - 8, y: T - 12, 'text-anchor': 'end', fill: '#22d3ee', style: 'fill:#22d3ee' }, axes).textContent = 'psi';
    el('text', { x: L + W + 8, y: T - 12, style: 'fill:#fbbf24' }, axes).textContent = 'bpm';
    if (D.limit) {
        var ly = YP(D.limit); el('line', { x1: L, x2: L + W, y1: ly, y2: ly, stroke: '#f87171', 'stroke-dasharray': '6 5', 'stroke-width': 1.5 }, $('rpLimit'));
        el('text', { x: L + 6, y: ly - 6, style: 'fill:#f87171' }, $('rpLimit')).textContent = 'Limit ' + D.limit + ' psi';
    }
    // stage bands (each runs from its first reading to the start of the next stage)
    var spans = [], cur = null;
    R.forEach(function (r, i) { if (!cur || cur.s !== r.s) { if (cur) cur.end = r.t; cur = { s: r.s, start: i ? R[i - 1].t : r.t, end: r.t }; spans.push(cur); } else cur.end = r.t; });
    spans.forEach(function (sp) {
        var st = stageById[sp.s], c = st ? st.color : '#475569';
        el('rect', { x: X(sp.start), y: T, width: Math.max(1, X(sp.end) - X(sp.start)), height: H, fill: c, opacity: .13 }, bands);
        el('line', { x1: X(sp.start), x2: X(sp.start), y1: T, y2: T + H, stroke: c, 'stroke-opacity': .5 }, bands);
        if (st && X(sp.end) - X(sp.start) > 46) el('text', { x: X(sp.start) + 6, y: T + 14, style: 'fill:' + c }, bands).textContent = st.name.length > 16 ? st.name.slice(0, 15) + '…' : st.name;
    });
    var seen = {}; $('rpStageLegend').innerHTML = D.stages.filter(function (s) { return spans.some(function (p) { return p.s === s.id; }); }).map(function (s) { return '<span class="stg"><s style="background:' + s.color + '"></s>' + s.name.replace(/</g, '&lt;') + '</span>'; }).join('');
    $('rpPress').setAttribute('d', R.map(function (r, i) { return (i ? 'L' : 'M') + X(r.t).toFixed(1) + ' ' + YP(r.p).toFixed(1); }).join(' '));
    $('rpRate').setAttribute('d', R.map(function (r, i) { return (i ? 'L' : 'M') + X(r.t).toFixed(1) + ' ' + YR(r.r).toFixed(1); }).join(' '));
    $('rpVolArea').setAttribute('d', R.map(function (r, i) { return (i ? 'L' : 'M') + X(r.t).toFixed(1) + ' ' + YV(r.v).toFixed(1); }).join(' ') + ' L' + X(tmax) + ' ' + (T + H) + ' L' + X(0) + ' ' + (T + H) + ' Z');
    $('rpClipRect').setAttribute('x', 0); $('rpHeadLine').setAttribute('y1', T); $('rpHeadLine').setAttribute('y2', T + H);

    // ── gauges ──
    function gauge(svgId, max, redFrom) {
        var s = $(svgId), cx = 80, cy = 82, r = 58;
        function pt(f, rad) { var a = Math.PI * (1 - f); return [cx + rad * Math.cos(a), cy - rad * Math.sin(a)]; }
        function arc(f0, f1, color, w) { var a = pt(f0, r), b = pt(f1, r); el('path', { d: 'M' + a[0] + ' ' + a[1] + ' A' + r + ' ' + r + ' 0 0 1 ' + b[0] + ' ' + b[1], fill: 'none', stroke: color, 'stroke-width': w, 'stroke-linecap': 'round' }, s); }
        arc(0, 1, 'rgba(255,255,255,.1)', 9);
        if (redFrom && redFrom < 1) arc(redFrom, 1, 'rgba(248,113,113,.55)', 9);
        for (var i = 0; i <= 4; i++) { var a = pt(i / 4, r + 11); el('text', { x: a[0], y: a[1] + 3, class: 'gt' }, s).textContent = Math.round(max * i / 4); }
        var needle = el('line', { x1: cx, y1: cy, x2: cx - r + 8, y2: cy, stroke: '#fff', 'stroke-width': 3, 'stroke-linecap': 'round' }, s);
        el('circle', { cx: cx, cy: cy, r: 5, fill: '#fff' }, s);
        var val = el('text', { x: cx, y: cy + 16, class: 'gv' }, s);
        return function (v) { var f = Math.max(0, Math.min(1, v / max)); needle.setAttribute('transform', 'rotate(' + (f * 180) + ' ' + cx + ' ' + cy + ')'); needle.setAttribute('stroke', redFrom && f > redFrom ? '#f87171' : '#fff'); val.textContent = Math.round(v * 10) / 10; };
    }
    var setGP = gauge('gP', pmax, D.limit ? D.limit / pmax : 0), setGR = gauge('gR', rmax, 0);

    // ── wellbore ──
    var disp = D.displacement || Math.max(10, Math.min(vmax * 0.25, (D.totalPlanned || vmax) * 0.2)), TUBE_TOP = 46, TUBE_H = 280;
    if (D.interval && D.interval.top != null) $('rwInterval').textContent = D.interval.top + '–' + D.interval.bottom + ' m MD';
    // cumulative volume range of each stage (from the readings)
    var stageRange = {}; R.forEach(function (r, i) { var k = r.s || 0, before = i ? R[i - 1].v : 0; if (!stageRange[k]) stageRange[k] = { a: before, b: r.v }; stageRange[k].b = r.v; });
    var order = Object.keys(stageRange).map(function (k) { return { id: +k, a: stageRange[k].a, b: stageRange[k].b }; }).sort(function (x, y) { return x.a - y.a; });
    var fluid = $('rwFluid');
    function drawFluid(v) {
        fluid.innerHTML = ''; var lo = Math.max(0, v - disp);
        // The newest fluid is at the top of the tubing, the oldest at the front. A volume q sits (v − q) / disp of the way down.
        order.forEach(function (o) {
            var a = Math.max(o.a, lo), b = Math.min(o.b, v); if (b <= a) return;
            var yTop = TUBE_TOP + (v - b) / disp * TUBE_H, yBottom = TUBE_TOP + (v - a) / disp * TUBE_H;
            var st = stageById[o.id]; el('rect', { x: 116, y: yTop, width: 28, height: Math.max(0.5, yBottom - yTop), fill: st ? st.color : '#64748b', opacity: .92 }, fluid);
        });
    }

    // ── playback ──
    var pos = 0, playing = false, last = 0, speed = 1, DUR = Math.min(26, Math.max(9, tmax / 8)), reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function at(t) {
        var lo = 0, hi = R.length - 1; if (t <= R[0].t) return { p: R[0].p, r: R[0].r, v: R[0].v, s: R[0].s, clock: R[0].clock };
        if (t >= R[hi].t) return { p: R[hi].p, r: R[hi].r, v: R[hi].v, s: R[hi].s, clock: R[hi].clock };
        while (hi - lo > 1) { var mid = (lo + hi) >> 1; if (R[mid].t <= t) lo = mid; else hi = mid; }
        var a = R[lo], b = R[hi], f = (t - a.t) / ((b.t - a.t) || 1);
        return { p: a.p + (b.p - a.p) * f, r: a.r + (b.r - a.r) * f, v: a.v + (b.v - a.v) * f, s: b.s != null ? b.s : a.s, clock: a.clock };
    }
    function render() {
        var c = at(pos), x = X(pos);
        $('rpClipRect').setAttribute('width', Math.max(0, x)); $('rpHeadLine').setAttribute('x1', x); $('rpHeadLine').setAttribute('x2', x);
        $('rpDotP').setAttribute('cx', x); $('rpDotP').setAttribute('cy', YP(c.p)); $('rpDotR').setAttribute('cx', x); $('rpDotR').setAttribute('cy', YR(c.r));
        $('rdP').textContent = Math.round(c.p).toLocaleString(); $('rdR').textContent = c.r.toFixed(1); $('rdV').textContent = c.v.toFixed(1);
        var st = stageById[c.s]; $('rdStage').textContent = st ? st.name : 'No stage'; $('rdStageDot').style.background = st ? st.color : '#64748b'; $('rdStageDot').style.color = st ? st.color : '#64748b';
        var over = D.limit && c.p > D.limit; $('rdWarn').style.display = over ? '' : 'none';
        $('rpClock').textContent = 'T+' + pos.toFixed(0) + ' min · ' + c.clock + ' · ' + c.v.toFixed(0) + ' bbl pumped';
        $('rpScrub').value = Math.round(pos / tmax * 1000);
        setGP(c.p); setGR(c.r); drawFluid(c.v);
        var frac = Math.max(0, Math.min(1, (c.v - disp) / Math.max(1, vmax - disp))), col = st ? st.color : '#22d3ee', inj = c.v > disp && c.r > 0.05;
        ['rwBL', 'rwBR'].forEach(function (id) { var e = $(id); e.setAttribute('rx', 6 + frac * 62); e.setAttribute('ry', 10 + frac * 26); e.setAttribute('fill', col); e.setAttribute('opacity', c.v > disp ? 0.18 + 0.32 * Math.min(1, c.r / (rmax * 0.8)) : 0); });
        $('rwFlow').style.animationDuration = (c.r > 0.05 ? Math.max(0.25, 2.4 / (1 + c.r)) : 99) + 's'; $('rwFlow').style.opacity = c.r > 0.05 ? 1 : .15;
    }
    function frame(ts) {
        if (!playing) return; var dt = (ts - last) / 1000; last = ts;
        pos += dt * (tmax / DUR) * speed; if (pos >= tmax) { pos = tmax; playing = false; setBtn(); }
        render(); if (playing) requestAnimationFrame(frame);
    }
    function setBtn() { var b = $('rpPlay'); b.querySelector('i').className = 'fe ' + (playing ? 'fe-pause' : 'fe-play'); b.querySelector('span').textContent = playing ? 'Pause' : (pos >= tmax ? 'Replay' : 'Play'); }
    function play() { if (pos >= tmax) pos = 0; playing = true; last = performance.now(); setBtn(); requestAnimationFrame(frame); }
    $('rpPlay').addEventListener('click', function () { if (playing) { playing = false; setBtn(); } else play(); });
    $('rpRestart').addEventListener('click', function () { pos = 0; render(); play(); });
    $('rpScrub').addEventListener('input', function (e) { pos = e.target.value / 1000 * tmax; playing = false; setBtn(); render(); });
    $('rpSpeed').addEventListener('change', function (e) { speed = parseFloat(e.target.value) || 1; });
    pos = reduce ? tmax : 0; render(); setBtn(); if (!reduce) setTimeout(play, 500);
})();
</script>
@endif
