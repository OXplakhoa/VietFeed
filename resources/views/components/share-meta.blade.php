{{-- Link preview, description and canonical address of a public page. Put it in the layout's `meta` slot. --}}
@props([
    'title',
    'url',
    'description' => null,
    'image' => null,
    'type' => 'website',
    'locale' => null,
    'publishedAt' => null,
])
@php
    use App\Support\ShareMeta;

    $shareDescription = ShareMeta::description($description, __('Tin tức Việt Nam và thế giới, biên tập gọn gàng.'));
    $shareImage = ShareMeta::image($image);
@endphp
<meta name="description" content="{{ $shareDescription }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:site_name" content="VietFeed">
<meta property="og:type" content="{{ $type }}">
<meta property="og:locale" content="{{ $locale ?? ShareMeta::locale() }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $shareDescription }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $shareImage }}">
@if (ShareMeta::isDefaultImage($shareImage))
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@endif
@if ($publishedAt)
<meta property="article:published_time" content="{{ $publishedAt->toIso8601String() }}">
@endif
<meta name="twitter:card" content="summary_large_image">
