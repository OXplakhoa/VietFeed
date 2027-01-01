{{-- The browser tab icon. While a season is on, its own drawing of the mark (DESIGN.md › The mark). --}}
@php $vfIconFile = ($season ?? null) === \App\Content\SiteSeason::TET ? 'favicon-tet.svg' : 'favicon.svg'; @endphp
<link rel="icon" href="{{ asset('favicon.ico') }}?v=vf-1" sizes="32x32">
<link rel="icon" type="image/svg+xml" href="{{ asset($vfIconFile) }}?v=vf-1" sizes="any">
