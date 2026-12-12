@extends('layouts.master')

@section('title', 'Chemicals')

@section('css')
@include('stimulation._style')
@endsection

@section('content')
@php use App\Domains\Stimulation\Models\Chemical as Chem; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0'; @endphp
<div class="ofp" id="ofp">
    <div class="bgl"><div class="orb o1"></div><div class="orb o2"></div></div>

    <div class="hero">
        <div class="who">
            <span class="lg"></span>
            <div>
                <div class="eyebrow"><i></i> Stimulation Department</div>
                <h1>Chemicals &amp; <em>stock</em></h1>
                <div class="meta"><a href="{{ route('stimulation.dashboard') }}">&larr; Stimulation dashboard</a><span>{{ $chemicals->count() }} chemicals</span></div>
            </div>
        </div>
        <div class="actions">
            <a class="btn2" href="{{ route('stimulation.stock.index') }}"><i class="fe fe-repeat"></i> Movements</a>
            <a class="btn2" href="{{ route('stimulation.requests.index') }}"><i class="fe fe-inbox"></i> Requests</a>
            @if($canRecord)<a class="btn2" href="{{ route('stimulation.stock.create', ['type' => 'receipt']) }}"><i class="fe fe-download"></i> Receive stock</a>@endif
            @if($canManage)<a class="btn2 p" href="{{ route('stimulation.chemicals.create') }}"><i class="fe fe-plus"></i> Add chemical</a>@endif
        </div>
    </div>

    @if(session('success'))<div class="msg ok flash"><i class="fe fe-check-circle"></i><span>{{ session('success') }}</span></div>@endif
    @if($errors->any())<div class="err"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="GET" class="panel" style="margin-top:18px;display:block">
        <div class="flt">
            <div class="f"><label class="lb">Search</label><input class="fc" name="q" value="{{ request('q') }}" placeholder="Name or code" maxlength="100"></div>
            <div class="f"><label class="lb">Category</label><select class="fc" name="category"><option value="">All</option>@foreach(Chem::CATEGORIES as $k => $c)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $c[0] }}</option>@endforeach</select></div>
            <div class="f"><label class="lb">Stock</label><select class="fc" name="state"><option value="">Any</option>@foreach(['ok' => 'In stock', 'low' => 'Low stock', 'expiring' => 'Expiring / expired lots', 'empty' => 'No usable stock'] as $k => $l)<option value="{{ $k }}" @selected(request('state') === $k)>{{ $l }}</option>@endforeach</select></div>
            <button class="btn2 p" type="submit"><i class="fe fe-filter"></i> Filter</button>
            <a class="btn2" href="{{ route('stimulation.chemicals.index') }}">Reset</a>
        </div>
    </form>

    <div class="panel" style="margin-top:16px">
        @if($chemicals->isEmpty())
            <div class="empty">No chemicals match.</div>
        @else
        <div class="scroll"><table class="t"><thead><tr><th>Chemical</th><th>Category</th><th>Usable stock</th><th>Reorder at</th><th>Status</th><th></th></tr></thead><tbody>
            @foreach($chemicals as $c)
            <tr>
                <td><span class="tdot" style="--tc:{{ $c->categoryColor() }}"></span><b>{{ $c->name }}</b><div class="mini">{{ $c->code }}{{ $c->concentration ? ' · '.$c->concentration : '' }}</div></td>
                <td>{{ $c->categoryLabel() }}</td>
                <td><b>{{ $q($c->stock['usable']) }}</b> {{ $c->unit }}@if($c->stock['expired'] > 0)<div class="mini" style="color:var(--red)">+ {{ $q($c->stock['expired']) }} expired</div>@endif</td>
                <td>{{ $c->reorder_level !== null ? $q($c->reorder_level).' '.$c->unit : '—' }}</td>
                <td>@if(! $c->is_active)<span class="chip pending">Inactive</span>@elseif($c->low)<span class="chip bad">Low stock</span>@elseif($c->expiring)<span class="chip warn">Lot expiring</span>@elseif($c->stock['usable'] <= 0)<span class="chip pending">No stock</span>@else<span class="chip ok">In stock</span>@endif</td>
                <td><a class="lnk" href="{{ route('stimulation.chemicals.show', $c) }}">Open</a></td>
            </tr>
            @endforeach
        </tbody></table></div>
        @endif
    </div>
</div>
@endsection
