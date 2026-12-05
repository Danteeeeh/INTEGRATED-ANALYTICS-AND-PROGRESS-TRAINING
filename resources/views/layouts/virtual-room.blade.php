<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"/>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Virtual Classroom') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}"/>
    @vite('resources/css/bundle.css')
    @stack('styles')
</head>
<body class="vc-meet-body">
    @yield('content')
    @stack('scripts')
</body>
</html>
