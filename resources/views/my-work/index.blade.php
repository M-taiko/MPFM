@extends('layouts.master')
@section('title','My work today')
@section('css')<link rel="stylesheet" href="{{ asset('assets/css/my-work.css') }}?v={{ filemtime(public_path('assets/css/my-work.css')) }}">@endsection
@section('content')
<div class="d-flex align-items-center gap-2 mb-2 small text-body-secondary" role="status" aria-live="polite" id="my-work-live-status"><i class="fe fe-refresh-cw text-info" aria-hidden="true"></i><span data-live-message>Auto-updating · checks every 10 seconds</span></div>
<div id="my-work-live" data-version="{{ $workVersion }}" data-fingerprint="{{ $workFingerprint }}">{!! $workHtml !!}</div>
@endsection
