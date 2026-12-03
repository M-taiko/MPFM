<!DOCTYPE html>
<html data-bs-theme="dark" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.loader-styles')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Oil Field Management System') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Bootstrap 5 and the shared dark theme -->
    <link href="{{ asset('assets/plugins/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/style.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/skin-modes.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/icons.css') }}" rel="stylesheet">

    <!-- Fevicon -->
    <link rel="icon" href="{{ asset('assets/img/brand/favicon.svg') }}" type="image/svg+xml"/>

    <style>
        .auth-background {
            background: #081321;
            min-height: 100vh;
            display: flex;
            align-items: center;
        }
    </style>
<link href="{{ asset('assets/css/app-ux.css') }}" rel="stylesheet"></head>
<body class="app sidebar-mini dark-theme">
    <!-- Loader -->
    @include('layouts.loader')
    <!-- /Loader -->

    <!-- Page -->
    <div class="page">
        <div class="page-main">
            <!-- App Header -->

            <!-- /App Header -->

            <!-- Main Content -->
            <div class=" app-content mt-0">
                <div class="auth-background">
                    <div class="container">
                        @if(session('success'))
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <span class="alert-inner--icon"><i class="fe fe-check-circle"></i></span>
                                <span class="alert-inner--text"><strong>Success!</strong> {{ session('success') }}</span>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close">
                                    <span aria-hidden="true">×</span>
                                </button>
                            </div>
                        @endif

                        @if(session('error'))
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <span class="alert-inner--icon"><i class="fe fe-alert-triangle"></i></span>
                                <span class="alert-inner--text"><strong>Error!</strong> {{ session('error') }}</span>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close">
                                    <span aria-hidden="true">×</span>
                                </button>
                            </div>
                        @endif

                        @yield('content')
                    </div>
                </div>
            </div>
            <!-- /Main Content -->

            <!-- Footer -->
            <footer class="footer">
                <div class="container">
                    <div class="row align-items-center flex-row-reverse">
                        <div class="col-md-12 col-sm-12 text-center">
                            Copyright © {{ date('Y') }} Oil Field Management System. All rights reserved.
                        </div>
                    </div>
                </div>
            </footer>
            <!-- /Footer -->
        </div>
    </div>
    <!-- /Page -->

    <!-- Back to Top -->
    <a href="#top" id="back-to-top"><i class="fa fa-angle-up"></i></a>

    <!-- Scripts -->
    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    
    <script src="{{ asset('assets/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

    <script src="{{ asset('assets/js/app-ui.js') }}?v={{ filemtime(public_path('assets/js/app-ui.js')) }}"></script>
    @yield('scripts')
</body>
</html>
