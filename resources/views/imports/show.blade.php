@extends('layouts.master')
@section('title','Log processing')
@section('content')
<div class="assets"><section class="asset-panel"><h1>Processing your log</h1><p>{{ $import->filename }}</p><p id="import-status" role="status">{{ ucfirst($import->status) }}</p><p>Analysis runs in the background. You can leave this page and return later.</p><a class="abtn" href="{{ route('upload.form') }}">Upload another log</a><form method="POST" action="{{ route('imports.retry',$import) }}" id="retry-import" @if($import->status !== 'failed') hidden @endif>@csrf<button class="abtn">Retry processing</button></form></section></div>
@endsection
@section('css') @include('assets._style') @endsection
@section('js')
<script>
(()=>{let stopped=false;const label=document.getElementById('import-status');async function poll(){if(stopped)return;try{const r=await fetch(@json(route('imports.status',$import)),{headers:{Accept:'application/json'},cache:'no-store'});if([401,403,410].includes(r.status)){stopped=true;label.textContent='Session or upload expired. Sign in again or upload a fresh file.';return;}if(!r.ok)throw Error();const d=await r.json();label.textContent=d.error||d.status;if(d.preview_url){window.AppFullscreen?window.AppFullscreen.navigate(d.preview_url):location.assign(d.preview_url);return;}if(d.status==='failed'){document.getElementById('retry-import').hidden=false;return;}}catch(e){label.textContent='Connection interrupted. Retrying…';}setTimeout(poll,3000);}poll();})();
</script>
@endsection
