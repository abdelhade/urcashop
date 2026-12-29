<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @if (! request()->routeIs('central.welcome'))
            {{-- Apply the saved (or system) theme before first paint to avoid a light flash. --}}
            <script>
                (function () {
                    try {
                        var t = localStorage.getItem('theme');
                        if (!t) t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                        if (t === 'dark') document.documentElement.classList.add('dark');
                    } catch (e) {}
                })();
            </script>
        @endif

        @php $favicon = \App\Models\StoreSetting::faviconUrl(); @endphp
        @if ($favicon)
            <link rel="icon" href="{{ $favicon }}">
            <link rel="apple-touch-icon" href="{{ $favicon }}">
        @else
            <link rel="icon" type="image/jpeg" href="/images/logo.jpg">
            <link rel="apple-touch-icon" href="/images/logo.jpg">
        @endif

        <title inertia>{{ config('app.name', 'UrcaShop') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=cairo:400,500,600,700,800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="bg-k-50 font-sans text-k-900 antialiased selection:bg-c-600 selection:text-white">
        @inertia
    </body>
</html>
