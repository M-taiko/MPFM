@extends('layouts.master')
@section('title','Validation rule details')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3">{{ $validationRule->rule_name }}</h1><a class="btn btn-outline-secondary" href="{{ route('validation-rules.index') }}">All rules</a></div>
<div class="card"><div class="card-body"><dl><dt>Parameter</dt><dd>{{ $validationRule->parameter }}</dd><dt>Type</dt><dd>{{ $validationRule->rule_type }}</dd><dt>Severity / action</dt><dd>{{ $validationRule->severity }} / {{ $validationRule->auto_action }}</dd><dt>Thresholds</dt><dd><pre class="p-3 bg-body-tertiary rounded">{{ json_encode($validationRule->thresholds,JSON_PRETTY_PRINT) }}</pre></dd></dl><a class="btn btn-primary" href="{{ route('validation-rules.edit',$validationRule) }}">Edit rule</a></div></div>
@endsection
