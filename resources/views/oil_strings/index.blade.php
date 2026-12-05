@extends('layouts.master')
@section('title', 'Well strings')
@section('css') @include('assets._style') @endsection
@section('content')
@php $isSite = false; $resource = 'oil_strings'; @endphp
<div class="assets">
<div class="asset-path">
<a href="{{ route('oil_fields.index') }}">Oil fields</a> / Well strings</div>
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory</div>
<h1>Well strings</h1>
<p class="mb-0">Browse and manage assets across your oil fields.</p>
</div>@can('create', \App\Models\OilString::class)<a class="abtn primary" href="{{ route('oil_strings.create') }}">+ {{ $isSite ? 'Add tower / site' : 'Add well' }}</a>@endcan</div>
@include('assets._messages')
<form class="asset-panel asset-filter" method="GET">
<div>
<label for="q">Search</label>
<input id="q" name="q" value="{{ request('q') }}" placeholder="Name or code">
</div>
<div>
<label for="oil_field_id">Oil field</label>
<select id="oil_field_id" name="oil_field_id[]" multiple data-multi-filter="1">
<option value="" @selected(\App\Support\MultiFilters::selected(request('oil_field_id',null),""))>All fields</option>@foreach($oilFields as $field)<option value="{{ $field->id }}"  @selected(\App\Support\MultiFilters::selected(request('oil_field_id',null),$field->id))>{{ $field->name }}</option>@endforeach</select>
</div>
<div>
<label for="status">Status</label>
<select id="status" name="status[]" multiple data-multi-filter="1">
<option value="" @selected(\App\Support\MultiFilters::selected(request('status',null),""))>All statuses</option>@foreach(['active','maintenance','inactive'] as $status)<option value="{{ $status }}"  @selected(\App\Support\MultiFilters::selected(request('status',null),$status))>{{ ucfirst($status) }}</option>@endforeach</select>
</div>
<div class="asset-actions">
<button class="abtn primary">Filter</button>
<a class="abtn" href="{{ route($resource.'.index') }}">Reset</a>
</div>
</form>
<div class="asset-panel">
<div class="asset-panel-head">
<h2>Well strings</h2>
<small>{{ $assets->total() }} matching assets</small>
</div>
<div class="asset-table-wrap">
<table class="asset-table">
<thead>
<tr>
<th>Name</th>
<th>Oil field</th>
<th>{{ $isSite ? 'Site type' : 'Tower / site' }}</th>
<th>{{ $isSite ? 'Wells' : 'Tests' }}</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>
<tbody>@forelse($assets as $asset)<tr>
<td>
<a href="{{ route($resource.'.show', $asset) }}">{{ $asset->name }}</a>
<small>{{ $asset->code }}@unless($isSite) · {{ $asset->stringLabel() }}@endunless</small>
</td>
<td>@php $field = $isSite ? $asset->oilField : $asset->tower->oilField; @endphp<a href="{{ route('oil_fields.show', $field) }}">{{ $field->name }}</a>
</td>
<td>{{ $isSite ? $asset->typeLabel() : $asset->tower->name }}</td>
<td>{{ $isSite ? $asset->oil_strings_count : $asset->mpfm_tests_count }}</td>
<td>
<span class="asset-badge {{ $asset->status }}">{{ ucfirst($asset->status) }}</span>
</td>
<td>
<div class="asset-actions">
<a class="abtn" href="{{ route($resource.'.show', $asset) }}">Open</a>@can('update', $asset)<a class="abtn" href="{{ route($resource.'.edit', $asset) }}">Edit</a>@endcan @include('assets._delete')</div>
</td>
</tr>@empty<tr>
<td colspan="6" class="asset-empty">No matching assets.</td>
</tr>@endforelse</tbody>
</table>
</div>{{ $assets->links('pagination::bootstrap-4') }}</div>
</div>@endsection
