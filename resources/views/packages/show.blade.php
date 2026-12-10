@extends('layouts.master')
@section('title','Package workspace')
@section('css') @include('packages._style') @endsection
@section('content')
<div class="assets"><header class="asset-hero"><div><div class="eyebrow">{{$package->department->name}} / {{$package->code}}</div><h1>{{$package->name}}</h1><p>Equipment, people and deployment history in one workspace.</p></div><a class="abtn" href="{{route('packages.index')}}">All packages</a></header>@include('packages._nav') @include('assets._messages')
<nav class="pkg-nav" aria-label="Package sections">@foreach(['overview'=>'Overview','crew'=>'Crew','equipment'=>'Equipment','deployments'=>'Deployments','attendance'=>'Workdays','requests'=>'Approvals','settings'=>'Settings'] as $key=>$label)@if($key!=='settings'||$admin)<a class="{{$tab===$key?'active':''}}" href="{{route('packages.show',[$package,'tab'=>$key])}}" @if($tab===$key) aria-current="page" @endif>{{$label}}</a>@endif @endforeach</nav>
@if($tab==='overview')
<div class="pkg-grid"><div class="pkg-stat"><span>Current crew</span><strong>{{$activeCrew->count()}}</strong></div><div class="pkg-stat"><span>Pending crew requests</span><strong>{{$pendingCount}}</strong></div><div class="pkg-stat"><span>Approved workdays</span><strong>{{number_format($totals->sum('days'),2)}}</strong></div></div>
<section class="asset-panel mt-4"><h2>Current team</h2><div class="pkg-grid">@forelse($activeCrew as $a)<article class="pkg-card"><span class="pkg-label">{{ucwords(str_replace('_',' ',$a->job))}}</span><strong>{{$a->user->name}}</strong><p class="pkg-sub mt-2">Since {{$a->starts_at->timezone('Asia/Dubai')->format('d M Y')}}</p></article>@empty<p>No active crew. An administrator can assign a supervisor and crew from the Crew tab.</p>@endforelse</div>@if($team && !$team->archived_at && app(\App\Services\CoordinationAccess::class)->enter(auth()->user()))<div class="pkg-actions"><a class="abtn" href="{{route('coordination.index',['tab'=>'tasks','department'=>$package->department->code])}}">Coordinate tasks</a></div>@endif</section>
<section class="asset-panel"><h2>Department workspace</h2>@php
$module=config('modules.'.$package->department->code);
@endphp
@if($module && \Illuminate\Support\Facades\Route::has($module['route']))<a class="abtn primary" href="{{route($module['route'])}}">Open {{$module['name']}}</a>@endif<p class="pkg-sub mt-3">Task participation still follows the department and work permissions assigned to each person.</p></section>
@elseif($tab==='crew') @include('packages.crew')
@elseif($tab==='equipment') @include('packages.equipment')
@elseif($tab==='deployments') @include('packages.deployments')
@elseif($tab==='attendance') @include('packages.attendance')
@elseif($tab==='requests') @include('packages.requests')
@elseif($tab==='settings' && $admin) @include('packages.settings')
@endif</div>
@endsection
