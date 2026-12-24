<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'e-CV')</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
    <style>[x-cloak] { display: none !important; }</style>
    @stack('head')
</head>
<body class="@yield('body_class', 'bg-gray-100')">
    @include('layouts.nav')

    <div class="container mx-auto px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg bg-green-100 text-green-800 px-4 py-3">{{ session('status') }}</div>
        @endif
        @if (session('erreur'))
            <div class="mb-6 rounded-lg bg-red-100 text-red-800 px-4 py-3">{{ session('erreur') }}</div>
        @endif

        @yield('content')
    </div>

    <footer class="container mx-auto px-4 pb-8 text-sm @hasSection('verre') text-slate-500 @else text-gray-500 @endif">
        e-CV · Techné, Ouagadougou ·
        <a href="{{ route('donnees') }}" class="hover:underline">Données personnelles</a>
    </footer>
</body>
</html>
