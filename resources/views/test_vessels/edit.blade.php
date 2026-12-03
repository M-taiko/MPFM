@extends('layouts.master')

@section('title', 'Edit Equipment')

@section('content')
    @include('test_vessels._dark_form', ['testVessel' => $testVessel])
@endsection
