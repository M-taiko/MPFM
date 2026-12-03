@extends('layouts.master')
@section('title', 'Department team member')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3">{{ $user->name }}</h1><a class="btn btn-outline-secondary" href="{{ route('departments.users.index',$department) }}">Back to team</a></div>
<div class="card"><div class="card-body"><dl class="row mb-0"><dt class="col-sm-3">Department</dt><dd class="col-sm-9">{{ $department->name }}</dd><dt class="col-sm-3">Email</dt><dd class="col-sm-9">{{ $user->email }}</dd><dt class="col-sm-3">Roles</dt><dd class="col-sm-9">{{ $user->roles->pluck('name')->join(', ') ?: 'No roles assigned' }}</dd></dl></div></div>
@endsection
