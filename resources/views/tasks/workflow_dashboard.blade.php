@extends('layouts.master')
@section('title','Task workflow')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3">Task workflow</h1><a class="btn btn-primary" href="{{ route('tasks.index') }}">View tasks</a></div>
<div class="row g-3">@foreach($statistics as $state=>$count)<div class="col-6 col-md-4 col-xl-3"><div class="card"><div class="card-body"><div class="text-body-secondary">{{ ucwords(str_replace('_',' ',$state)) }}</div><div class="fs-3 fw-bold">{{ $count }}</div></div></div></div>@endforeach</div>
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Pending your review</h2></div><div class="card-body">@forelse($pendingTasks as $task)<a class="d-block p-2 border-bottom" href="{{ route('tasks.show',$task) }}">Task #{{ $task->id }} · {{ $task->well_full_name ?? $task->well ?? 'View task' }}</a>@empty<p class="text-body-secondary mb-0">No tasks awaiting your review.</p>@endforelse</div></div>
@endsection
