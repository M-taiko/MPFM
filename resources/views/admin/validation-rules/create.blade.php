@extends('layouts.master')
@section('title','Add validation rule')
@section('content')
<h1 class="h3 mb-4">Add validation rule</h1>
<form class="card" method="POST" action="{{ route('validation-rules.store') }}">@csrf <div class="card-body">
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="row g-3">
@foreach(['rule_name'=>'Rule name','parameter'=>'Measurement parameter'] as $key=>$label)<div class="col-md-6"><label class="form-label" for="rule-{{ $key }}">{{ $label }}</label><input id="rule-{{ $key }}" name="{{ $key }}" class="form-control" value="{{ old($key,'') }}" required></div>@endforeach
@foreach(['rule_type'=>['range','percentage_change','trend','anomaly'],'severity'=>['minor','major','critical'],'auto_action'=>['warn','info','block']] as $key=>$values)<div class="col-md-4"><label class="form-label" for="rule-{{ $key }}">{{ ucwords(str_replace('_',' ',$key)) }}</label><select id="rule-{{ $key }}" class="form-select" name="{{ $key }}" required>@foreach($values as $value)<option value="{{ $value }}" @selected(old($key,'')==$value)>{{ ucwords(str_replace('_',' ',$value)) }}</option>@endforeach</select></div>@endforeach
@foreach(['oil_field_id'=>['Field',$oilFields],'tower_id'=>['Tower / site',$towers],'oil_string_id'=>['Well',$strings]] as $key=>$options)<div class="col-md-4"><label class="form-label" for="rule-{{ $key }}">{{ $options[0] }}</label><select id="rule-{{ $key }}" class="form-select" name="{{ $key }}"><option value="">All</option>@foreach($options[1] as $item)<option value="{{ $item->id }}" @selected(old($key,'')==$item->id)>{{ $item->name }}</option>@endforeach</select></div>@endforeach
<div class="col-12"><label for="rule-thresholds" class="form-label">Threshold configuration (JSON)</label><textarea id="rule-thresholds" class="form-control font-monospace" rows="5" name="thresholds" required aria-describedby="rule-threshold-help">{{ old('thresholds','{"min":0,"max":100}') }}</textarea><div id="rule-threshold-help" class="form-text">For a range rule use min and max in the parameter's source units. A percentage_change rule uses max_increase_percent, max_decrease_percent and lookback_days.</div></div>
<div class="col-12"><input type="hidden" name="is_active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" id="rule-active" name="is_active" value="1" @checked(old('is_active',true))><label class="form-check-label" for="rule-active">Active rule</label></div></div>
</div><div class="d-flex gap-2 mt-4"><button class="btn btn-primary">Save rule</button><a class="btn btn-outline-secondary" href="{{ route('validation-rules.index') }}">Cancel</a></div></div></form>
@endsection
