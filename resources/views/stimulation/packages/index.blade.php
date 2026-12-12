@extends('layouts.master')

@section('title', 'Stimulation Packages')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php $verdictChip = ['ready' => ['ok', 'Ready'], 'attention' => ['warn', 'Needs attention'], 'blocked' => ['bad', 'Not ready']]; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation Department</div>
                <h1>Stimulation <em>packages</em></h1>
                <div class="meta"><a href="{{ route('stimulation.dashboard') }}">&larr; Stimulation dashboard</a><span>A package is a spread of equipment with its crew, deployed to a site.</span></div>
            </div>
        </div>
        <div class="actions"><a class="btn2" href="{{ route('stimulation.equipment.index') }}"><i class="fe fe-tool"></i> Equipment</a></div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($canAdminister)
    <details class="panel newpk" style="margin-top:18px" @if($errors->any()) open @endif>
        <summary class="btn2 p"><i class="fe fe-plus"></i> New package</summary>
        <form method="POST" action="{{ route('stimulation.packages.store') }}" style="display:block;margin-top:16px">@csrf
            <div class="row">
                <div class="f"><label class="lb" for="pk_name">Name <b>*</b></label><input class="fc" id="pk_name" name="name" required maxlength="160" value="{{ old('name') }}" placeholder="e.g. Acid spread 1"></div>
                <div class="f"><label class="lb" for="pk_code">Code <b>*</b></label><input class="fc" id="pk_code" name="code" required maxlength="60" value="{{ old('code') }}" placeholder="e.g. STM-PKG-01"></div>
            </div>
            <div class="f" style="margin-top:14px"><label class="lb" for="pk_notes">Notes</label><textarea class="fc" id="pk_notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
            <div class="bar"><span class="hint">Equipment, crew and deployment are added from the package page.</span><span class="sp"></span><button class="btn2 p" type="submit"><i class="fe fe-save"></i> Create package</button></div>
        </form>
    </details>
    @endif

    @if($packages->isEmpty())
        <div class="panel" style="margin-top:18px"><div class="empty">No stimulation package yet.</div></div>
    @else
    <div class="pk-grid">
        @foreach($packages as $p)
        @php $v = $verdictChip[$p->verdict]; $dep = $p->deployments->first(); @endphp
        <a class="pk" href="{{ route('stimulation.packages.show', $p) }}">
            <span class="chip {{ $v[0] }}">{{ $v[1] }}</span>
            <h3>{{ $p->name }}</h3>
            <div class="code">{{ $p->code }}</div>
            <dl>
                <div><dt>Supervisor</dt><dd>{{ $p->supervisorName ?? '—' }}</dd></div>
                <div><dt>Equipment</dt><dd>{{ $p->equipmentCount }} item(s)</dd></div>
                <div><dt>Site</dt><dd>{{ $dep?->site?->name ?? 'Not deployed' }}</dd></div>
                <div><dt>Status</dt><dd>{{ ucfirst($p->status) }}</dd></div>
            </dl>
        </a>
        @endforeach
    </div>
    @endif
</div>
@endsection
