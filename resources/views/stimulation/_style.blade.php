@include('wireline._style')
<style>
.ofp .tile { background:transparent; padding:0; box-shadow:none; border-radius:0; margin-bottom:0; }
.ofp .chip { white-space:nowrap; }
.ofp .sg-g2 > .panel + .panel, .ofp .sg-g3 > .panel + .panel { margin-top:0; }
.ofp .sg-g2 { display:grid; grid-template-columns:1.5fr 1fr; gap:18px; margin-top:18px; }
.ofp .sg-g3 { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:18px; margin-top:18px; }
@media (max-width:1100px) { .ofp .sg-g2 { grid-template-columns:1fr; } }
.ofp .pk-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:16px; margin-top:18px; }
.ofp .pk { position:relative; display:block; padding:20px; border-radius:20px; border:1px solid var(--line); background:linear-gradient(160deg,rgba(255,255,255,.06),rgba(255,255,255,.02)); color:var(--ink); transition:transform .3s var(--ease), border-color .3s, box-shadow .3s; }
.ofp .pk:hover { transform:translateY(-4px); border-color:var(--cyan); box-shadow:0 14px 40px rgba(34,211,238,.12); }
.ofp .pk h3 { font:800 17px 'Space Grotesk',sans-serif; margin:10px 0 2px; }
.ofp .pk .code { font:600 12px 'Space Grotesk',sans-serif; color:var(--sub); letter-spacing:.06em; }
.ofp .pk dl { margin:14px 0 0; display:grid; gap:7px; font-size:12.5px; }
.ofp .pk dl div { display:flex; justify-content:space-between; gap:10px; color:var(--sub); }
.ofp .pk dl dd { margin:0; color:#fff; font-weight:600; text-align:right; }
.ofp .ring { --p:0; --c:var(--cyan); width:92px; height:92px; flex:none; }
.ofp .ring circle { fill:none; stroke-width:9; stroke-linecap:round; }
.ofp .ring .bg { stroke:rgba(255,255,255,.08); }
.ofp .ring .fg { stroke:var(--c); stroke-dasharray:264; stroke-dashoffset:264; transform:rotate(-90deg); transform-origin:50% 50%; animation:sgRing 1.4s var(--ease) .2s forwards; filter:drop-shadow(0 0 6px var(--c)); }
@keyframes sgRing { to { stroke-dashoffset:calc(264 - 264 * var(--p) / 100); } }
.ofp .ring text { fill:#fff; font:800 20px 'Space Grotesk',sans-serif; text-anchor:middle; dominant-baseline:central; }
.ofp .bars { display:grid; gap:12px; }
.ofp .bars .b { display:grid; grid-template-columns:150px 1fr 34px; gap:12px; align-items:center; font-size:12.5px; color:var(--sub); }
.ofp .bars .track { height:10px; border-radius:10px; background:rgba(255,255,255,.07); overflow:hidden; }
.ofp .bars .fill { height:100%; width:0; border-radius:10px; background:var(--tc); box-shadow:0 0 14px var(--tc); animation:sgBar 1.1s var(--ease) .15s forwards; }
@keyframes sgBar { to { width:var(--w); } }
.ofp .checks { list-style:none; margin:0; padding:0; display:grid; gap:10px; }
.ofp .checks li { display:grid; grid-template-columns:22px 1fr auto; gap:10px; align-items:center; padding:11px 14px; border-radius:14px; border:1px solid var(--line); background:var(--glass); font-size:13px; }
.ofp .checks li b { font-weight:700; } .ofp .checks li span { color:var(--sub); font-size:12.5px; text-align:right; }
.ofp .checks li.ok i { color:var(--green); } .ofp .checks li.warn i { color:var(--amber); } .ofp .checks li.bad i { color:var(--red); }
.ofp .checks li.bad { border-color:rgba(248,113,113,.35); } .ofp .checks li.warn { border-color:rgba(251,191,36,.3); }
.ofp .crew { display:flex; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid var(--line); }
.ofp .crew:last-child { border:0; }
.ofp .crew .av { width:38px; height:38px; border-radius:50%; display:grid; place-items:center; font:800 13px 'Space Grotesk',sans-serif; background:var(--grad); color:#04111f; flex:none; }
.ofp .crew b { display:block; font-size:13.5px; } .ofp .crew small { color:var(--sub); font-size:11.5px; }
.ofp .rowact { display:flex; flex-wrap:wrap; align-items:center; gap:4px 14px; margin-top:5px; }
.ofp .rowact form { display:inline; margin:0; }
.ofp tr.edit-row > td { background:rgba(34,211,238,.05); padding:16px 18px; }
.ofp .inline-form { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; }
.ofp .inline-form .f { flex:1; min-width:170px; }
.ofp .linkbtn { background:none; border:0; color:var(--cyan); font-weight:700; font-size:12.5px; cursor:pointer; padding:0; }
.ofp .linkbtn:hover { text-decoration:underline; }
.ofp .linkbtn.red { color:var(--red); }
.ofp details.newpk > summary { list-style:none; cursor:pointer; }
.ofp details.newpk > summary::-webkit-details-marker { display:none; }
.ofp .spec-row { display:grid; grid-template-columns:1fr 1.4fr auto; gap:10px; margin-bottom:10px; }
@media (prefers-reduced-motion:reduce) { .ofp .ring .fg, .ofp .bars .fill { animation-duration:.01s; } }
</style>
