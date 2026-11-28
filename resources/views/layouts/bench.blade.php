<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @fluxAppearance
    <meta name="theme-color" content="#f7f8fa" x-data :content="$flux.dark ? '#15171b' : '#f7f8fa'">
    <title>BenchLab · Coding benchmarks</title>
    <link rel="icon" href="{{ asset('benchlab.svg') }}" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bench-body">
    {{ $slot }}
    @fluxScripts
</body>
</html>
