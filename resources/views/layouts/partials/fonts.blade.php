{{-- The fonts live in resources/fonts (see scripts/fonts/build.py). Only the headline and body faces start loading before
     the style sheet asks for them: each further one held the first text back by about 50 ms on a slow phone. --}}
@foreach (['playfair-display-600-800-core', 'be-vietnam-pro-400-core'] as $vfFont)
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset("resources/fonts/$vfFont.woff2") }}">
@endforeach
@if ($japanese ?? app()->getLocale() === 'ja')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+JP:wght@600;700&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
@endif
