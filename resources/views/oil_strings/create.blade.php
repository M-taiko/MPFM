@extends('layouts.master')
@section('title', 'Add well')
@section('css') @include('assets._style') @endsection
@section('content')
@php
    $asset = null;
    $resource = 'oil_strings';
    $kind = 'oil_strings';
    $back = request('tower_id') ? route('towers.show', request('tower_id')) : route('oil_strings.index');
@endphp
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory / well</div>
<h1>Add well</h1>
<p class="mb-0">Connect a new asset to your field directory.</p>
</div>
<a class="abtn" href="{{ $back }}">Back</a>
</div>
@include('assets._messages')
<form class="asset-panel" method="POST" action="{{ route('oil_strings.store') }}">@csrf
@include('assets._form')
<div class="asset-actions mt-4">
<button class="abtn primary" type="submit">
<i class="fe fe-save">
</i> Create well</button>
<a class="abtn" href="{{ $back }}">Cancel</a>
</div>
</form>
</div>@endsection
