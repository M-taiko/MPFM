@extends('layouts.master')
@section('title','New Well Test')
@section('css') @include('assets._style') @endsection
@section('content')
<div class="assets">
 <div class="asset-hero"><div><div class="eyebrow">Well Testing</div><h1>Request a new test</h1><p>Your testing package and its assigned supervisor, with the well you choose.</p></div><a class="abtn" href="{{ route('well_testing.index') }}">All tests</a></div>
 @include('assets._messages')
 <form method="POST" action="{{ route('well_testing.store') }}" id="package-test-form" data-context-url="{{ route('well_testing.package_context') }}">@csrf
 <section class="asset-panel mb-4"><h2>1. Schedule &amp; testing package</h2><p class="mb-4">The testing unit is the complete equipment package. Its supervisor is selected automatically from the assignment at the scheduled time.</p>
 <div class="asset-form-grid">
 <div><label for="test-date">Scheduled date</label><input id="test-date" name="test_date" type="date" required value="{{ old('test_date',now(config('well_testing.timezone'))->toDateString()) }}"></div>
 <div><label for="test-time">Scheduled time · {{ config('well_testing.timezone') }}</label><input id="test-time" name="test_time" type="time" required value="{{ old('test_time',now(config('well_testing.timezone'))->format('H:i')) }}"></div>
 <div><label for="shift">Shift</label><select id="shift" name="shift" data-no-quick-add="1">@foreach(['morning','afternoon','night'] as $shift)<option @selected(old('shift')===$shift)>{{ $shift }}</option>@endforeach</select></div>
 <div><label for="testing-package">Testing package</label><select id="testing-package" name="equipment_package_id" required disabled data-no-quick-add="1" data-previous="{{ old('equipment_package_id') }}"><option value="">Loading assigned packages…</option></select></div>
 <div><label for="assigned-supervisor">Well Testing supervisor · automatic</label><input id="assigned-supervisor" readonly value="" placeholder="Determined by the package assignment" aria-describedby="package-status"></div>
 <div><label for="package-department">Department</label><input id="package-department" readonly value="Well Testing"></div>
 <div class="full"><p id="package-status" role="status" aria-live="polite">Checking assignments…</p><button type="button" id="retry-packages" class="abtn" hidden>Retry loading packages</button><details id="package-equipment" hidden><summary>Equipment in this package</summary><ul id="equipment-list" class="mt-3"></ul></details></div>
 </div></section>
 <section class="asset-panel mb-4"><h2>2. Choose the well</h2><p class="mb-4">Choose the test location manually. This does not move the package or change its deployment history.</p><div class="asset-form-grid">
 <div><label for="field">Oil field</label><select id="field" name="oil_field_id" required data-no-quick-add="1"><option value="">Select field</option>@foreach($fields as $f)<option value="{{ $f->id }}" @selected(old('oil_field_id')==$f->id)>{{ $f->name }}</option>@endforeach</select></div>
 <div><label for="tower">Tower / site</label><select id="tower" name="tower_id" required data-no-quick-add="1" data-previous="{{ old('tower_id') }}"></select></div>
 <div><label for="well">Well / string</label><select id="well" name="oil_string_id" required data-no-quick-add="1" data-previous="{{ old('oil_string_id') }}"></select></div>
 <div class="full"><label for="test-notes">Instructions <small>(optional)</small></label><textarea id="test-notes" name="notes" maxlength="3000">{{ old('notes') }}</textarea></div>
 </div></section>
 <div class="asset-actions"><button class="abtn primary" id="create-test" disabled>Create &amp; assign test</button><a class="abtn" href="{{ route('well_testing.index') }}">Cancel</a></div>
 <noscript><p>Enable JavaScript to load package assignments and choose a well.</p></noscript>
 </form>
</div>
@php $fieldOptions=$fields->map(fn($f)=>['id'=>$f->id,'towers'=>$f->towers->map(fn($t)=>['id'=>$t->id,'name'=>$t->name,'wells'=>$t->oilStrings->map(fn($w)=>['id'=>$w->id,'name'=>$w->name])])]); @endphp
<script type="application/json" id="test-field-options">@json($fieldOptions)</script>
@endsection
@section('js')<script src="{{ asset('assets/js/package-test-create.js') }}?v=1"></script>@endsection
