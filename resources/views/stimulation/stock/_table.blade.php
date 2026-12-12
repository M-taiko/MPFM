@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0'; $hideChemical = $hideChemical ?? false; @endphp
@if($movements->isEmpty())
    <div class="empty">No movements.</div>
@else
<div class="scroll"><table class="t"><thead><tr><th>When</th><th>Type</th>@unless($hideChemical)<th>Chemical</th>@endunless<th>Batch</th><th>Site</th><th>Package</th><th>Quantity</th><th>Reference</th><th>By</th></tr></thead><tbody>
    @foreach($movements as $m)
    @php $sign = $m->type === 'adjustment' ? ($m->site_delta >= 0 ? '+' : '−') : (in_array($m->type, ['receipt', 'return'], true) ? '+' : '−'); @endphp
    <tr>
        <td>{{ $m->occurred_at->copy()->setTimezone('Asia/Dubai')->format('d M Y H:i') }}</td>
        <td><span class="chip {{ \App\Domains\Stimulation\Models\ChemicalMovement::TYPES[$m->type][1] ?? 'pending' }}">{{ $m->typeLabel() }}</span></td>
        @unless($hideChemical)<td><a class="lnk" href="{{ route('stimulation.chemicals.show', $m->chemical_id) }}">{{ $m->chemical?->name }}</a></td>@endunless
        <td>{{ $m->lot?->batch_no }}</td>
        <td>{{ $m->site?->name }}</td>
        <td>@if($m->package)<a class="lnk" href="{{ route('stimulation.packages.show', $m->package) }}">{{ $m->package->name }}</a>@else —@endif</td>
        <td><b>{{ $sign }}{{ $q($m->quantity) }}</b> {{ $m->chemical?->unit }}</td>
        <td>{{ $m->reference_no ?: '—' }}@if($m->notes)<div class="mini">{{ \Illuminate\Support\Str::limit($m->notes, 60) }}</div>@endif</td>
        <td>{{ $m->recorder?->name }}</td>
    </tr>
    @endforeach
</tbody></table></div>
@endif
