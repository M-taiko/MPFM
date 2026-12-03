@extends('layouts.master')
@section('title', 'Edit tower / site')
@section('css') @include('assets._style') @endsection
@section('content')
@php
    $asset = $tower;
    $resource = 'towers';
    $kind = 'towers';
    $back = route('towers.show', $asset);
@endphp
<div class="assets">
<div class="asset-hero">
<div>
<div class="eyebrow">Field directory / tower / site</div>
<h1>Edit tower / site</h1>
<p class="mb-0">Update the identity and operating status of this asset.</p>
</div>
<a class="abtn" href="{{ $back }}">Back</a>
</div>
@include('assets._messages')
<form class="asset-panel" method="POST" action="{{ route('towers.update', $asset) }}">@csrf @method('PUT')
@include('assets._form')
<div class="asset-actions mt-4">
<button class="abtn primary" type="submit">
<i class="fe fe-save">
</i> Save changes</button>
<a class="abtn" href="{{ $back }}">Cancel</a>
</div>
</form>
</div>@endsection
