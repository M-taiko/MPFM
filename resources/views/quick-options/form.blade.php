<form id="quick-option-form" action="{{ $action }}" method="POST" data-quick-kind="{{ $kind }}" data-quick-context="{{ json_encode($context) }}">
@csrf
@foreach($context as $key=>$value)@if(!collect($fields)->contains('name',$key))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
@endforeach
<div class="alert alert-danger" data-quick-errors role="alert" hidden></div>
@if($kind==='supervisor')<p class="text-body-secondary">Choose existing accounts, or fill the new account fields below. This appoints supervisors only in the selected department.</p>@endif
@if(in_array($kind,['account','user']))<p class="text-body-secondary">The account starts without global roles. Team permissions are applied when you add the person to a team.</p>@endif
<div class="row g-3">
@foreach($fields as $field)
@php($fieldId='quick-'.$kind.'-'.$field['name'])
<div class="{{ $field['type']==='textarea'?'col-12':'col-md-6' }}">
<label class="form-label" for="{{ $fieldId }}">{{ $field['label'] }}@if($field['required']) <span class="text-info" aria-hidden="true">*</span>@endif</label>
@if($field['type']==='select')
<select class="form-select" id="{{ $fieldId }}" name="{{ $field['name'] }}{{ $field['multiple']?'[]':'' }}" @if($field['multiple']) multiple @endif @required($field['required']) @if($field['entity']) data-quick-kind="{{ $field['entity'] }}" data-remote-options="1" @endif>
@if(!$field['multiple'])<option value="">Choose…</option>@endif
@foreach($field['choices']??[] as $value=>$label)<option value="{{ $value }}" @selected(($field['name']==='status'&&$value==='active')||($field['name']==='capabilities'&&in_array($value,['view','record'])))>{{ is_array($label)?$label[0]:$label }}</option>@endforeach
</select>
@elseif($field['type']==='textarea')<textarea id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control" rows="3" maxlength="3000"></textarea>
@else<input id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control" type="{{ $field['type'] }}" @required($field['required']) @if($field['type']==='number') step="any" @endif @if($field['type']==='password') minlength="12" autocomplete="new-password" @else maxlength="255" @endif>
@endif
</div>@endforeach
</div>
<div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-outline-secondary" data-quick-cancel>Cancel</button><button class="btn btn-primary" type="submit">Save & select</button></div>
</form>
