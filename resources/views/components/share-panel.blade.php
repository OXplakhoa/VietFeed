{{-- "Chia sẻ" button and the panel it opens: how the link will look, copy the address, or send it on. --}}
@props(['title', 'url', 'image' => null, 'titleLang' => null])
@php
    $targets = [
        ['facebook', 'Facebook', 'https://www.facebook.com/sharer/sharer.php?'.http_build_query(['u' => $url])],
        ['twitter-x', 'X', 'https://x.com/intent/post?'.http_build_query(['url' => $url, 'text' => $title])],
        ['envelope', 'Email', 'mailto:?'.http_build_query(['subject' => $title, 'body' => $title."\n".$url], '', '&', PHP_QUERY_RFC3986)],
    ];
@endphp
<button type="button" class="vf-share-btn" data-share-open aria-haspopup="dialog">
    <i class="bi bi-share" aria-hidden="true"></i>
    <span>{{ __('Chia sẻ') }}</span>
</button>

@push('scripts')
<dialog class="vf-share" id="vf-share" aria-labelledby="vf-share-h" data-title="{{ $title }}" data-url="{{ $url }}">
    <div class="vf-share__box">
        <header class="vf-share__head">
            <h2 id="vf-share-h">{{ __('Chia sẻ bài viết') }}</h2>
            <button type="button" class="vf-share__x" data-share-close aria-label="{{ __('Đóng') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="vf-share__card">
            <img src="{{ \App\Support\ShareMeta::image($image) }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                 onerror="this.onerror=null;this.src='{{ \App\Support\ShareMeta::DEFAULT_IMAGE }}'">
            <div>
                <span>{{ parse_url($url, PHP_URL_HOST) }}</span>
                <p @if($titleLang) lang="{{ $titleLang }}" @endif>{{ $title }}</p>
            </div>
        </div>
        <div class="vf-share__link">
            <input type="text" readonly value="{{ $url }}" aria-label="{{ __('Liên kết bài viết') }}">
            <button type="button" data-share-copy data-failed="{{ __('Không thể sao chép') }}">
                <span>{{ __('Sao chép') }}</span>
                <span><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('Đã sao chép') }}</span>
            </button>
            <span class="visually-hidden" role="status" data-done="{{ __('Đã sao chép liên kết!') }}"></span>
        </div>
        <div class="vf-share__to">
            @foreach($targets as [$icon, $name, $href])
                <a href="{{ $href }}" @if($icon !== 'envelope') target="_blank" rel="noopener" data-share-window @endif>
                    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i><span>{{ $name }}</span>
                </a>
            @endforeach
            <button type="button" data-share-more hidden><i class="bi bi-three-dots" aria-hidden="true"></i><span>{{ __('Khác…') }}</span></button>
        </div>
    </div>
</dialog>
@endpush
