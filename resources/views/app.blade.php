<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('security.locales')[app()->getLocale()] ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    @if (file_exists(public_path('fonts/JameelNooriNastaleeq.woff2')))
        <style>@@font-face{font-family:"Jameel Noori Nastaleeq";src:url(/fonts/JameelNooriNastaleeq.woff2) format("woff2");font-display:swap}</style>
    @endif
    @viteReactRefresh
    @vite('resources/js/app.tsx')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
