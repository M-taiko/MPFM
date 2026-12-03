@extends('layouts.master')
@section('title','Operations health')
@section('css') @include('assets._style') @endsection
@section('content')<div class="assets"><div class="asset-hero"><div><div class="eyebrow">Administration</div><h1>Operations health</h1><p>Queue failures and stale imports need investigation. Worker processes and scheduler must be supervised.</p></div></div><section class="asset-panel"><table class="asset-table"><tbody>@foreach($data as $key=>$value)<tr><th>{{ str_replace('_',' ',$key) }}</th><td>{{ is_bool($value)?($value?'Healthy':'Unavailable'):($value??'Not available') }}</td></tr>@endforeach</tbody></table></section></div>@endsection
