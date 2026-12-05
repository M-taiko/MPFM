<!DOCTYPE html>
<html lang="{{ str_replace('_','-',app()->getLocale()) }}" data-bs-theme="dark" dir="{{ config('app.ui_rtl', false) ? 'rtl' : 'ltr' }}">
<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <meta name="csrf-token" content="{{ csrf_token() }}">
 @include('layouts.head')
</head>
<body id="top" class="main-body app sidebar-mini dark-theme">
 <a class="skip-link" href="#main-content">Skip to content</a>
 @include('layouts.loader')
 @include('layouts.main-sidebar')
 <div class="main-content app-content">
  @include('layouts.main-header')
  <main id="main-content" class="container-fluid mt-4" tabindex="-1">
   @yield('page-header')
   @yield('content')
  </main>
  @include('layouts.footer')
 </div>
 @include('layouts.workspace-help')
 @include('layouts.confirm-dialog')
 @include('layouts.quick-options')
 @include('layouts.footer-scripts')
 @yield('scripts')
 @stack('scripts')
</body>
</html>
