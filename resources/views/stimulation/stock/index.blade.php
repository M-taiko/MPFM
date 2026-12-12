@extends('layouts.master')

@section('title', 'Stock Movements')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php use App\Domains\Stimulation\Models\ChemicalMovement as Mv; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>
    <div class="hero">
        <div class="who"><span class="lg"></span><div>
            <div class="eyebrow"><i></i> Stimulation Department</div>
            <h1>Stock <em>movements</em></h1>
            <div class="meta"><a href="{{ route('stimulation.chemicals.index') }}">&larr; Chemicals &amp; stock</a><span>{{ $movements->total() }} records — the ledger is never edited, only added to</span></div></div></div>
        <div class="actions">
            @if($canRecord)
            <a class="btn2 p" href="{{ route('stimulation.stock.create', ['type' => 'receipt']) }}"><i class="fe fe-download"></i> Receive</a>
            <a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'load']) }}"><i class="fe fe-upload"></i> Load</a>
            <a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'return']) }}"><i class="fe fe-corner-up-left"></i> Return</a>
            @endif
            @if($canAdjust)<a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'adjustment']) }}"><i class="fe fe-sliders"></i> Adjust</a>@endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif

    <form method="GET" class="panel" style="margin-top:18px;display:block">
        <div class="flt">
            <div class="f"><label class="lb">Chemical</label><select class="fc" name="chemical"><option value="">All</option>@foreach($chemicals as $c)<option value="{{ $c->id }}" @selected(request('chemical') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Site</label><select class="fc" name="site"><option value="">All</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected(request('site') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Package</label><select class="fc" name="package"><option value="">All</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected(request('package') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Type</label><select class="fc" name="type"><option value="">All</option>@foreach(Mv::TYPES as $k => $t)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $t[0] }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">From</label><input class="fc" type="date" name="from" value="{{ request('from') }}"></div>
            <div class="f"><label class="lb">To</label><input class="fc" type="date" name="to" value="{{ request('to') }}"></div>
            <button class="btn2 p" type="submit"><i class="fe fe-filter"></i> Filter</button><a class="btn2" href="{{ route('stimulation.stock.index') }}">Reset</a>
        </div>
    </form>

    <div class="panel" style="margin-top:16px">
        @include('stimulation.stock._table', ['movements' => $movements])
        <div class="pg">{{ $movements->links('pagination::bootstrap-4') }}</div>
    </div>
</div>
@endsection
