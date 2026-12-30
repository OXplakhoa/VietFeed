{{-- Who wrote the text, and the way to it. $text: ArticleText, $url: the article's own address, $paper: its publisher's name, $lang --}}
@php
    $credit = fn (string $words, string $key, string $name): string => __($words, [$key => '<span lang="'.e($lang).'">'.e($name).'</span>']);
@endphp
@if($text->author)<strong lang="{{ $lang }}">{{ $text->author }}</strong><br>@endif
@if($text->translator){!! $credit('Người dịch: :name', 'name', $text->translator) !!}<br>@endif
@if($text->original_url ?: $url)<a href="{{ $text->original_url ?: $url }}" target="_blank" rel="noopener">{!! $credit('Bài gốc trên :paper', 'paper', $paper) !!}</a>@endif
@if($text->original_url && $url) · <a href="{{ $url }}" target="_blank" rel="noopener">{{ __('Bản dịch') }}</a>@endif
@if($text->license) · @if($text->license_url)<a href="{{ $text->license_url }}" target="_blank" rel="noopener license">{{ $text->license }}</a>@else{{ $text->license }}@endif{{ $text->changed ? __(', đã lược ảnh và định dạng') : '' }}@endif
