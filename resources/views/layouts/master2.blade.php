<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
	<head>
		<meta charset="UTF-8">
		<meta name='viewport' content='width=device-width, initial-scale=1.0'>
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		@include('layouts.head')
	</head>
	
	<body class="main-body dark-theme">
		<!-- Loader -->
		@include('layouts.loader')
		<!-- /Loader -->
		@yield('content')		
		@include('layouts.footer-scripts')	
	</body>
</html>