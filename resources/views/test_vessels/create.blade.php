@extends('layouts.master')

@section('title', 'Add Equipment')

@section('content')
    @include('test_vessels._dark_form', ['testVessel' => null])
@endsection
