@extends('layouts.master')
@section('title', 'Add oil field')
@section('css') @include('assets._style') @endsection
@section('content')
@php
    $asset = null;
    $resource = 'oil_fields';
    $kind = 'oil_fields';
    $back = route('oil_fields.index');
@endphp
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory / oil field</div>
<h1>Add oil field</h1>
<p class="mb-0">Connect a new asset to your field directory.</p>
</div>
<a class="abtn" href="{{ $back }}">Back</a>
</div>
@include('assets._messages')
<form class="asset-panel" method="POST" action="{{ route('oil_fields.store') }}">@csrf
@include('assets._form')
<div class="asset-actions mt-4">
<button class="abtn primary" type="submit">
<i class="fe fe-save">
</i> Create oil field</button>
<a class="abtn" href="{{ $back }}">Cancel</a>
</div>
</form>
</div>@endsection
