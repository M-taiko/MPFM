@extends('errors.layout')
@php
    // Show the reason when the code gave one on purpose (e.g. "An independent reviewer must review this report.");
    // Laravel's own generic wording is replaced by the friendly default.
    $why = trim((string) (isset($exception) ? $exception->getMessage() : ''));
    $generic = $why === '' || stripos($why, 'unauthorized') !== false || strcasecmp($why, 'forbidden') === 0;
@endphp
@section('code','403')
@section('heading','Access is restricted')
@section('message', $generic ? 'Your account does not have permission for this action. Contact your supervisor if you need access.' : $why)
