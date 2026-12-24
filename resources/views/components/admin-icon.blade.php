@props(['name'])
@php
$paths = [
    'today' => 'M4 6h16M4 12h10M4 18h7M16 17l2 2 4-5', 'figures' => 'M5 20V10M12 20V4M19 20v-7', 'reports' => 'M5 21V4h12l-2 4 2 4H5',
    'sanctions' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM9 12h6', 'comments' => 'M4 5h16v11H10l-5 4v-4H4z',
    'articles' => 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5', 'stories' => 'M6 5v14M6 7h12M6 12h9M6 17h12',
    'sources' => 'M5 19h.01M5 12a7 7 0 0 1 7 7M5 5a14 14 0 0 1 14 14', 'topics' => 'M4 4h8l8 8-8 8-8-8zM8 8h.01',
    'users' => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M3 20c0-4 2.5-6 6-6s6 2 6 6M16 4.500a3.5 3.5 0 0 1 0 6M18 14.500c2 .8 3 2.6 3 5.5',
    'processing' => 'M20 11a8 8 0 1 0-2 6M20 5v6h-6', 'data' => 'M4 7c0-4 16-4 16 0v10c0 4-16 4-16 0zM4 7c0 4 16 4 16 0M4 12c0 4 16 4 16 0',
    'log' => 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18', 'find' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M16 16l5 5', 'menu' => 'M4 7h16M4 12h16M4 17h16',
];
@endphp
<svg class="ad-i" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $paths[$name] }}"/></svg>
