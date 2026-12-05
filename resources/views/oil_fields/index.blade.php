@extends('layouts.master')
@section('title', 'Oil Fields')
@section('css') @include('assets._style') @endsection
@section('content')
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Asset directory</div>
<h1>Oil fields</h1>
<p class="mb-0">One connected directory for fields, towers, onshore sites and well strings.</p>
</div>
<div class="asset-actions">@can('create', \App\Models\OilField::class)<a class="abtn primary" href="{{ route('oil_fields.create') }}">
<i class="fe fe-plus">
</i> Add oil field</a>@endcan</div>
</div>
@include('assets._messages')
<div class="asset-kpis">@foreach(['fields'=>'Oil fields','towers'=>'Towers / sites','wells'=>'Well strings','activeWells'=>'Active wells'] as $key=>$label)<div class="asset-kpi">
<span>{{ $label }}</span>
<b>{{ number_format($overview[$key]) }}</b>
<span>{{ $key === 'fields' ? 'Across all environments' : 'In the field directory' }}</span>
</div>@endforeach</div>
<form method="GET" class="asset-panel asset-filter" action="{{ route('oil_fields.index') }}">
<div>
<label for="q">Search fields</label>
<input id="q" name="q" value="{{ request('q') }}" placeholder="Field name or code">
</div>
<div>
<label for="environment">Environment</label>
<select id="environment" name="environment[]" multiple data-multi-filter="1">
<option value="" @selected(\App\Support\MultiFilters::selected(request('environment',null),""))>All environments</option>@foreach(\App\Models\OilField::ENVIRONMENTS as $key=>$meta)<option value="{{ $key }}"  @selected(\App\Support\MultiFilters::selected(request('environment',null),$key))>{{ $meta[0] }} ({{ $overview['types'][$key] ?? 0 }})</option>@endforeach<option value="unclassified"  @selected(\App\Support\MultiFilters::selected(request('environment',null),"unclassified"))>Unclassified</option>
</select>
</div>
<div>
<label for="status">Status</label>
<select id="status" name="status[]" multiple data-multi-filter="1">
<option value="" @selected(\App\Support\MultiFilters::selected(request('status',null),""))>All statuses</option>@foreach(['active','maintenance','inactive'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select>
</div>
<div class="asset-actions">
<button class="abtn primary">Filter</button>
<a class="abtn" href="{{ route('oil_fields.index') }}">Reset</a>
</div>
</form>
<div class="asset-panel-head">
<h2>Field directory</h2>
<small>{{ $fields->total() }} matching fields</small>
</div>
<div class="asset-grid">@forelse($fields as $field)<article class="asset-card" style="--accent:{{ $field->envColor() }}">
<div class="asset-panel-head">
<span style="color:{{ $field->envColor() }}">
<i class="fe {{ $field->envIcon() }}">
</i> {{ $field->envLabel() }}</span>
<span class="asset-badge {{ $field->status }}">{{ ucfirst($field->status) }}</span>
</div>
<h3>
<a href="{{ route('oil_fields.show', $field) }}">{{ $field->name }}</a>
</h3>
<small>{{ $field->code }} · {{ $field->location ?: 'Area not specified' }}</small>
<div class="asset-card-stats">
<div>
<b>{{ $field->towers_count }}</b>
<small>Towers / sites</small>
</div>
<div>
<b>{{ $field->oil_strings_count }}</b>
<small>Wells</small>
</div>
<div>
<b>{{ $field->test_vessels_count }}</b>
<small>Testing units</small>
</div>
</div>
<div class="asset-actions">
<a class="abtn" href="{{ route('oil_fields.show', $field) }}">Explore field <i class="fe fe-arrow-right">
</i>
</a>@can('update', $field)<a class="abtn" href="{{ route('oil_fields.edit', $field) }}">Edit</a>@endcan</div>
</article>@empty<div class="asset-panel full asset-empty">No fields match these filters. Reset the filters or add your first field.</div>@endforelse</div>
{{ $fields->links('pagination::bootstrap-4') }}
</div>@endsection
