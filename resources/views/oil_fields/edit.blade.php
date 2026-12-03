@extends('layouts.master')
@section('title', 'Edit oil field')
@section('css') @include('assets._style') @endsection
@section('content')
@php
    $asset = $oilField;
    $resource = 'oil_fields';
    $kind = 'oil_fields';
    $back = route('oil_fields.show', $asset);
@endphp
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory / oil field</div>
<h1>Edit oil field</h1>
<p class="mb-0">Update the identity and operating status of this asset.</p>
</div>
<a class="abtn" href="{{ $back }}">Back</a>
</div>
@include('assets._messages')
<form class="asset-panel" method="POST" action="{{ route('oil_fields.update', $asset) }}">@csrf @method('PUT')
@include('assets._form')
<div class="asset-actions mt-4">
<button class="abtn primary" type="submit">
<i class="fe fe-save">
</i> Save changes</button>
<a class="abtn" href="{{ $back }}">Cancel</a>
</div>
</form>
</div>@endsection
