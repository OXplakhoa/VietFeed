{{-- The fonts live in resources/fonts (see scripts/fonts/build.py). What the first screen is set in starts loading
     before the style sheet asks for it; rarer letters and weights come only when a page uses them. --}}
@php
    $vfCoreFonts = ['playfair-display-600-800-core', 'be-vietnam-pro-400-core', 'be-vietnam-pro-600-core'];
    if (app()->getLocale() === 'vi') {
        array_push($vfCoreFonts, 'playfair-display-600-800-vietnamese', 'be-vietnam-pro-400-vietnamese');
    }
@endphp
@foreach ($vfCoreFonts as $vfFont)
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset("resources/fonts/$vfFont.woff2") }}">
@endforeach
@if ($japanese ?? app()->getLocale() === 'ja')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+JP:wght@600;700&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
@endif
