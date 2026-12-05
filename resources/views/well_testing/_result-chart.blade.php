@php
 $points=$stepSources->concat($simSources)->filter(fn($s)=>$s['choke']!==null && $results->number($s['values'][$metric]??null)!==null)->values();
 $xs=$points->pluck('choke')->map(fn($v)=>(float)$v);$minX=$xs->min()??0;$maxX=$xs->max()??1;$span=max(1,$maxX-$minX);
 $ref=$normalized?$results->number($normalized[$metric]??null):null;
 $maxY=max(1,(float)($points->map(fn($s)=>(float)$s['values'][$metric])->max()??0),(float)($ref??0))*1.15;
 $cx=fn($x)=>58+550*((float)$x-$minX)/$span;$cy=fn($y)=>177-135*(float)$y/$maxY;
@endphp
<figure class="result-chart"><figcaption>{{ $metrics[$metric][0] }} · {{ $metrics[$metric][1] }}</figcaption>@if($points->isEmpty())<p>No plotted points on this page.</p>@else<svg viewBox="0 0 680 220" role="img" aria-label="{{ $metrics[$metric][0] }} by choke opening, measured circles and simulated squares"><title>{{ $metrics[$metric][0] }} per opening</title><path d="M48 25 V177 H635" fill="none" stroke="#69829c"/>@foreach([0,.5,1] as $tick)<text x="43" y="{{ $cy($maxY*$tick)+4 }}" text-anchor="end" fill="#a9bfd4" font-size="11">{{ number_format($maxY*$tick,1) }}</text>@endforeach
@if($ref!==null)<path d="M48 {{ $cy($ref) }} H635" fill="none" stroke="#f7c76c" stroke-dasharray="6 5"/><text x="630" y="{{ max(18,$cy($ref)-7) }}" text-anchor="end" fill="#f7c76c" font-size="11">MPFM {{ $fmt($ref) }}</text>@endif
@foreach($points as $p)@if($p['kind']==='simulation')<rect x="{{ $cx($p['choke'])-5 }}" y="{{ $cy($p['values'][$metric])-5 }}" width="10" height="10" fill="#c6a0ff"><title>{{ $p['label'] }} · SIMULATED · {{ $fmt($p['values'][$metric]) }}</title></rect>@else<circle cx="{{ $cx($p['choke']) }}" cy="{{ $cy($p['values'][$metric]) }}" r="5" fill="#54dfd4"><title>{{ $p['label'] }} · MEASURED · {{ $fmt($p['values'][$metric]) }}</title></circle>@endif @endforeach
@foreach($xs->unique() as $x)<text x="{{ $cx($x) }}" y="198" text-anchor="middle" fill="#a9bfd4" font-size="11">{{ $fmt($x,1) }}/64</text>@endforeach</svg>@endif</figure>
