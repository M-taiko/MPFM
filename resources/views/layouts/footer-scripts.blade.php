<!-- Back-to-top -->
<a href="#top" id="back-to-top"><i class="las la-angle-double-up"></i></a>
<!-- JQuery min js -->
<script src="{{URL::asset('assets/plugins/jquery/jquery.min.js')}}?v={{ filemtime(public_path('assets/plugins/jquery/jquery.min.js')) }}"></script>
<!-- Bootstrap Bundle js -->
<script src="{{URL::asset('assets/plugins/bootstrap/js/bootstrap.bundle.min.js')}}?v={{ filemtime(public_path('assets/plugins/bootstrap/js/bootstrap.bundle.min.js')) }}"></script>
<script src="{{ asset('assets/js/app-ui.js') }}?v={{ filemtime(public_path('assets/js/app-ui.js')) }}"></script>
<!-- Ionicons js -->
<script src="{{URL::asset('assets/plugins/ionicons/ionicons.js')}}"></script>
<!-- Moment js -->
<script src="{{URL::asset('assets/plugins/moment/moment.js')}}?v={{ filemtime(public_path('assets/plugins/moment/moment.js')) }}"></script>

<!-- Rating js-->
<script src="{{URL::asset('assets/plugins/rating/jquery.rating-stars.js')}}"></script>
<script src="{{URL::asset('assets/plugins/rating/jquery.barrating.js')}}"></script>

<!--Internal  Perfect-scrollbar js -->
<script src="{{URL::asset('assets/plugins/perfect-scrollbar/perfect-scrollbar.min.js')}}"></script>
<script src="{{URL::asset('assets/plugins/perfect-scrollbar/p-scroll.js')}}?v={{ filemtime(public_path('assets/plugins/perfect-scrollbar/p-scroll.js')) }}"></script>
<!--Internal Sparkline js -->
<script src="{{URL::asset('assets/plugins/jquery-sparkline/jquery.sparkline.min.js')}}"></script>
<!-- Custom Scroll bar Js-->
<script src="{{URL::asset('assets/plugins/mscrollbar/jquery.mCustomScrollbar.concat.min.js')}}"></script>
<!-- right-sidebar js -->


<!-- Eva-icons js -->
<script src="{{URL::asset('assets/js/eva-icons.min.js')}}"></script>
@yield('js')
<!-- Sticky js -->
<script src="{{URL::asset('assets/js/sticky.js')}}"></script>
<!--select search box-->
<script src="{{ asset('assets/vendor/select2.min.js') }}"></script>
<!-- Persistent fullscreen navigation; independent of page-specific scripts -->
<script src="{{ asset('assets/js/app-fullscreen.js') }}?v={{ filemtime(public_path('assets/js/app-fullscreen.js')) }}"></script>
<!-- custom js -->
<script src="{{URL::asset('assets/js/custom.js')}}?v={{ filemtime(public_path('assets/js/custom.js')) }}"></script><!-- Left-menu js-->
<script src="{{URL::asset('assets/plugins/side-menu/sidemenu.js')}}?v={{ filemtime(public_path('assets/plugins/side-menu/sidemenu.js')) }}"></script>

<script>
    $(document).ready(function() {
    window.AppUI?.enhance(document);
});
</script>
@stack('datatable')

<script src="{{ asset('assets/js/workspace-live.js') }}?v={{ filemtime(public_path('assets/js/workspace-live.js')) }}" defer></script>

<script src="{{ asset('assets/js/smart-selects.js') }}?v={{ filemtime(public_path('assets/js/smart-selects.js')) }}" defer></script>
