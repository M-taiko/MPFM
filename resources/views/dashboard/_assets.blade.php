<div class="sech">
<h2>Field directory</h2>
<span class="ln">
</span>
<a href="{{ route('oil_fields.index') }}">Explore oil fields →</a>
</div>
<div class="row r21">
<div class="card">
<header>
<div>
<h3>Field → Tower / site → Well</h3>
<small>{{ $assetOverview['fields'] }} fields · {{ $assetOverview['towers'] }} towers / sites · {{ $assetOverview['wells'] }} wells</small>
</div>@can('create', \App\Models\OilField::class)<a href="{{ route('oil_fields.create') }}" style="margin-left:auto">+ Add field</a>@endcan</header>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:10px;margin-bottom:18px">@foreach(\App\Models\OilField::ENVIRONMENTS + ['unclassified'=>['Unclassified','#94a3b8']] as $key=>$meta)<a href="{{ route('oil_fields.index', ['environment'=>$key]) }}" style="padding:14px;border:1px solid {{ $meta[1] }}55;border-radius:14px;background:{{ $meta[1] }}12">
<small style="color:{{ $meta[1] }}">{{ $meta[0] }}</small>
<b style="display:block;font-size:25px;color:#fff">{{ $assetOverview['types'][$key] ?? 0 }}</b>
</a>@endforeach</div>
<div class="scroll">
<table>
<thead>
<tr>
<th>Oil field</th>
<th>Environment</th>
<th>Towers / sites</th>
<th>Wells</th>
<th>Status</th>
</tr>
</thead>
<tbody>@forelse($assetOverview['list'] as $field)<tr>
<td>
<a href="{{ route('oil_fields.show', $field) }}">{{ $field->name }}</a>
</td>
<td style="color:{{ $field->envColor() }}">{{ $field->envLabel() }}</td>
<td>{{ $field->towers_count }}</td>
<td>{{ $field->oil_strings_count }}</td>
<td>
<span class="pill {{ $field->status }}">{{ ucfirst($field->status) }}</span>
</td>
</tr>@empty<tr>
<td colspan="5">No fields yet.</td>
</tr>@endforelse</tbody>
</table>
</div>
</div>
<div class="card">
<header>
<div>
<h3>Site types</h3>
<small>{{ $assetOverview['activeWells'] }} active wells across all fields</small>
</div>
</header>
<ul class="list">@forelse($assetOverview['siteTypes'] as $key=>$total)<li>
<span class="tx">
<i class="fe {{ \App\Models\Tower::TYPES[$key][1] ?? 'fe-map-pin' }}">
</i> {{ \App\Models\Tower::TYPES[$key][0] ?? $key }}</span>
<b>{{ $total }}</b>
</li>@empty<li>No towers or sites yet.</li>@endforelse</ul>
</div>
</div>
