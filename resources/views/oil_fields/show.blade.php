@extends('layouts.master')
@section('title', $oilField->name . ' — Oil Field')
@section('css') @include('assets._style') @endsection
@section('content')<div class="assets">
<div class="asset-path">
<a href="{{ route('oil_fields.index') }}">Oil fields</a> / {{ $oilField->name }}</div>
<div class="asset-hero">
<div>
<div class="eyebrow">{{ $oilField->envLabel() }} · {{ $oilField->code }}</div>
<h1>{{ $oilField->name }}</h1>
<span class="asset-badge {{ $oilField->status }}">{{ ucfirst($oilField->status) }}</span>
<div class="asset-meta">
<span>{{ $oilField->location ?: 'Area not specified' }}</span>@if($oilField->latitude !== null && $oilField->longitude !== null)<span>{{ $oilField->latitude }}, {{ $oilField->longitude }}</span>@endif @if($oilField->water_depth_m !== null)<span>Water depth: {{ $oilField->water_depth_m }} m</span>@endif</div>
</div>
<div class="asset-actions">@can('update', $oilField)<a class="abtn" href="{{ route('oil_fields.edit', $oilField) }}">
<i class="fe fe-edit-2">
</i> Edit field</a>@endcan @include('assets._delete', ['asset'=>$oilField, 'resource'=>'oil_fields'])</div>
</div>
@include('assets._messages')
<div class="asset-kpis">@foreach(['Towers / sites'=>$oilField->towers->count(), 'Well strings'=>$oilField->oil_strings_count, 'MPFM tests'=>$oilField->mpfm_tests_count, 'Testing units'=>$oilField->testVessels->count()] as $label=>$value)<div class="asset-kpi">
<span>{{ $label }}</span>
<b>{{ $value }}</b>
<span>In this field</span>
</div>@endforeach</div>
@if($oilField->description)<div class="asset-panel">
<h2 class="mb-3">About this field</h2>
<p class="mb-0" style="white-space:pre-line">{{ $oilField->description }}</p>
</div>@endif
<div class="asset-panel">
<div class="asset-panel-head">
<div>
<h2>Towers &amp; sites</h2>
<small>Manage offshore towers, platforms and onshore wellsites.</small>
</div>@can('create', \App\Models\Tower::class)<a class="abtn primary" href="{{ route('towers.create', ['oil_field_id'=>$oilField->id]) }}">
<i class="fe fe-plus">
</i> Add tower / site</a>@endcan</div>
<div class="asset-table-wrap">
<table class="asset-table">
<thead>
<tr>
<th>Tower / site</th>
<th>Type</th>
<th>Status</th>
<th>Wells</th>
<th>Actions</th>
</tr>
</thead>
<tbody>@forelse($oilField->towers as $tower)<tr>
<td>
<a href="{{ route('towers.show', $tower) }}">{{ $tower->name }}</a>
<small>{{ $tower->code }}</small>
</td>
<td>
<i class="fe {{ $tower->typeIcon() }}">
</i> {{ $tower->typeLabel() }}</td>
<td>
<span class="asset-badge {{ $tower->status }}">{{ ucfirst($tower->status) }}</span>
</td>
<td>{{ $tower->oil_strings_count }}</td>
<td>
<div class="asset-actions">
<a class="abtn" href="{{ route('towers.show', $tower) }}">Open</a>@can('update', $tower)<a class="abtn" href="{{ route('towers.edit', $tower) }}">Edit</a>@endcan @include('assets._delete', ['asset'=>$tower, 'resource'=>'towers'])</div>
</td>
</tr>@empty<tr>
<td colspan="5" class="asset-empty">No towers or sites yet. Add a site to start building this field.</td>
</tr>@endforelse</tbody>
</table>
</div>
</div>
<div class="asset-panel">
<div class="asset-panel-head">
<h2>Testing units</h2>@can('create', \App\Models\TestVessel::class)<a class="abtn" href="{{ route('test_vessels.index') }}">Manage testing units</a>@endcan</div>
<div class="asset-grid">@forelse($oilField->testVessels as $vessel)<div>
<a href="{{ route('test_vessels.show', $vessel) }}">{{ $vessel->name }}</a>
<p>{{ $vessel->code }} · {{ ucfirst($vessel->status) }}</p>@can('update', $oilField) @can('update', $vessel)<form method="POST" action="{{ route('oil_fields.vessels.release', [$oilField, $vessel]) }}" data-confirm="Release this testing unit from the field? Test history is preserved.">@csrf @method('DELETE')<button class="abtn" type="submit">Release unit</button>
</form>@endcan @endcan</div>@empty<p>No testing units assigned to this field.</p>@endforelse</div>
</div>
@can('update', $oilField)
@if($freeVessels->isNotEmpty())<form class="asset-panel" method="POST" action="{{ route('oil_fields.vessels.assign', $oilField) }}">@csrf<label for="test_vessel_id">Assign an available testing unit</label>
<div class="asset-actions">
<select id="test_vessel_id" name="test_vessel_id" required style="max-width:440px">
<option value="">Select testing unit</option>@foreach($freeVessels as $vessel) @can('update', $vessel)<option value="{{ $vessel->id }}">{{ $vessel->name }} · {{ $vessel->code }}</option>@endcan @endforeach</select>
<button class="abtn primary">Assign unit</button>
</div>
</form>@endif
@endcan
</div>@endsection
