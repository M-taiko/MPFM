@extends('layouts.master')
@section('title', $tower->name . ' — Tower / Site')
@section('css') @include('assets._style') @endsection
@section('content')<div class="assets">
<div class="asset-path">
<a href="{{ route('oil_fields.index') }}">Oil fields</a> / <a href="{{ route('oil_fields.show', $tower->oilField) }}">{{ $tower->oilField->name }}</a> / {{ $tower->name }}</div>
<div class="asset-hero">
<div>
<div class="eyebrow">{{ $tower->oilField->envLabel() }} · {{ $tower->typeLabel() }}</div>
<h1>{{ $tower->name }}</h1>
<small>{{ $tower->code }}</small> <span class="asset-badge {{ $tower->status }}">{{ ucfirst($tower->status) }}</span>
</div>
<div class="asset-actions">@can('create', \App\Models\OilString::class)<a class="abtn primary" href="{{ route('oil_strings.create', ['tower_id'=>$tower->id]) }}">
<i class="fe fe-plus">
</i> Add well</a>@endcan @can('update', $tower)<a class="abtn" href="{{ route('towers.edit', $tower) }}">Edit site</a>@endcan @include('assets._delete', ['asset'=>$tower, 'resource'=>'towers'])</div>
</div>
@include('assets._messages')
<div class="asset-kpis">@foreach(['Well strings'=>$tower->oilStrings->count(), 'Active wells'=>$tower->oilStrings->where('status','active')->count(), 'MPFM tests'=>$tower->mpfm_tests_count, 'Operational plans'=>$tower->mpfm_operational_plans_count] as $label=>$value)<div class="asset-kpi">
<span>{{ $label }}</span>
<b>{{ $value }}</b>
<span>In this tower / site</span>
</div>@endforeach</div>
@if($tower->description)<div class="asset-panel">
<h2 class="mb-3">Site details</h2>
<p class="mb-0" style="white-space:pre-line">{{ $tower->description }}</p>
</div>@endif
<div class="asset-panel">
<div class="asset-panel-head">
<h2>Wells &amp; strings</h2>
<a href="{{ route('oil_fields.show', $tower->oilField) }}">Back to {{ $tower->oilField->name }} →</a>
</div>
<div class="asset-table-wrap">
<table class="asset-table">
<thead>
<tr>
<th>Well</th>
<th>String</th>
<th>Status</th>
<th>MPFM tests</th>
<th>Last test</th>
<th>Actions</th>
</tr>
</thead>
<tbody>@forelse($tower->oilStrings as $well)<tr>
<td>
<a href="{{ route('oil_strings.show', $well) }}">{{ $well->name }}</a>
<small>{{ $well->code }}</small>
</td>
<td>{{ $well->stringLabel() }}</td>
<td>
<span class="asset-badge {{ $well->status }}">{{ ucfirst($well->status) }}</span>
</td>
<td>{{ $well->mpfm_tests_count }}</td>
<td>{{ $well->last_test_at ? \Illuminate\Support\Carbon::parse($well->last_test_at)->format('d M Y') : 'Not tested' }}</td>
<td>
<div class="asset-actions">
<a class="abtn" href="{{ route('oil_strings.show', $well) }}">Well profile</a>@can('update', $well)<a class="abtn" href="{{ route('oil_strings.edit', $well) }}">Edit</a>@endcan @include('assets._delete', ['asset'=>$well, 'resource'=>'oil_strings'])</div>
</td>
</tr>@empty<tr>
<td colspan="6" class="asset-empty">No wells here yet. Use Add well to create the first well in this site.</td>
</tr>@endforelse</tbody>
</table>
</div>
</div>
</div>@endsection
