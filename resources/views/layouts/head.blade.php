@include('layouts.loader-styles')
@php $themeDir = config('app.ui_rtl', false) ? 'css-rtl' : 'css'; $bootstrapCss=config('app.ui_rtl',false)?'bootstrap.rtl.min.css':'bootstrap.min.css'; @endphp
<title>@yield('title', config('app.name','PetroSight'))</title>
<link rel="icon" href="{{ asset('assets/img/brand/favicon.svg') }}" type="image/svg+xml">
<link href="{{ asset('assets/plugins/bootstrap/css/'.$bootstrapCss) }}?v={{ filemtime(public_path('assets/plugins/bootstrap/css/'.$bootstrapCss)) }}" rel="stylesheet">
<link href="{{ asset('assets/css/icons.css') }}" rel="stylesheet">
<link href="{{ asset('assets/plugins/mscrollbar/jquery.mCustomScrollbar.css') }}" rel="stylesheet">
<link href="{{ asset('assets/'.$themeDir.'/sidemenu.css') }}" rel="stylesheet">
<link href="{{ asset('assets/'.$themeDir.'/style.css') }}?v={{ filemtime(public_path('assets/'.$themeDir.'/style.css')) }}" rel="stylesheet">
<link href="{{ asset('assets/'.$themeDir.'/style-dark.css') }}" rel="stylesheet">
<link href="{{ asset('assets/'.$themeDir.'/skin-modes.css') }}" rel="stylesheet">
<link href="{{ asset('assets/css/ofshell.css') }}?v={{ filemtime(public_path('assets/css/ofshell.css')) }}" rel="stylesheet">
@yield('css')
@stack('styles')
<link href="{{ asset('assets/css/app-ux.css') }}?v={{ filemtime(public_path('assets/css/app-ux.css')) }}" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="{{ asset('assets/css/smart-selects.css') }}?v={{ filemtime(public_path('assets/css/smart-selects.css')) }}">
