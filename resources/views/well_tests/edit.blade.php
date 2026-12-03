@extends('layouts.master')
@section('title', 'Edit archived test details')
@section('content')
<h1 class="h3 mb-4">Edit archived test details</h1>
<form method="POST" action="{{ route('well_tests.update',$wellTest) }}" class="card">@csrf @method('PUT')<div class="card-body">
<p class="text-body-secondary">Update the test metadata. Source readings remain attached to the original log.</p>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="row g-3">@foreach(['client'=>'Client','field'=>'Field','well'=>'Well','operator'=>'Operator','test_type'=>'Test type','wellhead_tower'=>'Tower / site','wellhead_string'=>'Well string','choke_size'=>'Choke size'] as $key=>$label)<div class="col-md-6"><label class="form-label" for="archive-{{ $key }}">{{ $label }}</label><input id="archive-{{ $key }}" class="form-control" name="{{ $key }}" value="{{ old($key,$wellTest->$key) }}" @required(in_array($key,['client','field','well','operator']))></div>@endforeach
<div class="col-md-6"><label class="form-label" for="archive-date">Test date</label><input class="form-control" id="archive-date" type="date" name="test_date" value="{{ old('test_date',$wellTest->test_date?->format('Y-m-d')) }}" required></div></div>
<div class="d-flex gap-2 mt-4"><button class="btn btn-primary">Save details</button><a class="btn btn-outline-secondary" href="{{ route('well_tests.show',$wellTest) }}">Cancel</a></div></div></form>
@endsection
