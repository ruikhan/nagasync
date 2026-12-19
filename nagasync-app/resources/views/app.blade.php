@php
    $isStaffOps = auth()->check() && in_array(auth()->user()->role, ['admin', 'city_staff', 'barangay_staff', 'treasury'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="{{ $isStaffOps ? '#0c1122' : '#1B1340' }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="{{ $isStaffOps ? 'black-translucent' : 'default' }}">
        <meta name="apple-mobile-web-app-title" content="{{ $isStaffOps ? 'NagaSync Ops' : 'NagaSync' }}">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Icons & PWA Manifest -->
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
        <link rel="manifest" href="{{ $isStaffOps ? '/manifest-ops.webmanifest' : '/manifest.webmanifest' }}">
        <link rel="preload" as="image" href="/images/nagasync-logo.png">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
