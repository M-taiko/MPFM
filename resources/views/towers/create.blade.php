@extends('layouts.master')
@section('title', 'Add tower / site')
@section('css') @include('assets._style') @endsection
@section('content')
@php
    $asset = null;
    $resource = 'towers';
    $kind = 'towers';
    $back = request('oil_field_id') ? route('oil_fields.show', request('oil_field_id')) : route('oil_fields.index');
@endphp
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory / tower / site</div>
<h1>Add tower / site</h1>
<p class="mb-0">Connect a new asset to your field directory.</p>
</div>
<a class="abtn" href="{{ $back }}">Back</a>
</div>
@include('assets._messages')
<form class="asset-panel" method="POST" action="{{ route('towers.store') }}">@csrf
@include('assets._form')
<div class="asset-actions mt-4">
<button class="abtn primary" type="submit">
<i class="fe fe-save">
</i> Create tower / site</button>
<a class="abtn" href="{{ $back }}">Cancel</a>
</div>
</form>
</div>@endsection
