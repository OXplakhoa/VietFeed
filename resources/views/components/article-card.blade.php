@props(['article', 'bookmarked' => false, 'boosted' => false])

<article class="article-card vf-card">
    <a href="{{ route('articles.show', $article->slug) }}" class="article-card-media-link">
        @if($article->image_url)
            <div class="vf-media article-card-img">
                <img src="{{ $article->image_url }}"
                     alt="{{ $article->title }}"
                     loading="lazy"
                     decoding="async"
                     referrerpolicy="no-referrer">
            </div>
        @else
            <div class="vf-media article-card-img img-err">
                <div class="article-card-img-placeholder" aria-hidden="true">
                    <i class="bi bi-newspaper"></i>
                </div>
            </div>
        @endif
    </a>
    <div class="article-card-body">
        @if($article->category_url)
            <a href="{{ $article->category_url }}" class="article-card-cat">{{ __($article->category_name) }}</a>
        @else
            <span class="article-card-cat">{{ __($article->category_name) }}</span>
        @endif
        <h3 class="article-card-title">
            <a href="{{ route('articles.show', $article->slug) }}"{!! $article->langAttr() !!}><span class="vf-t">{{ $article->title }}</span></a>
        </h3>
        <div class="article-card-meta">
            <div class="article-card-byline vf-meta">
                <span class="vf-pub">{{ $article->publisher_name ?: $article->source_name }}</span>
                @if($article->published_at)
                    <span aria-hidden="true">&#8201;&middot;&#8201;</span><span>{{ $article->published_at->diffForHumans() }}</span>
                @endif
                @if($article->reading_time)
                    <span aria-hidden="true">&#8201;&middot;&#8201;</span><span class="vf-rt">{{ __(':n phút đọc', ['n' => $article->reading_time]) }}</span>
                @endif
            </div>
            <div class="article-card-actions">
                <button type="button"
                        class="boost-btn {{ $boosted ? 'active' : '' }}"
                        data-article-id="{{ $article->id }}"
                        @guest data-login-url="{{ route('login') }}" @endguest
                        aria-pressed="{{ $boosted ? 'true' : 'false' }}"
                        title="{{ $boosted ? __('Bỏ Boost') : __('Boost bài viết') }}">
                    <i class="bi bi-lightning-charge{{ $boosted ? '-fill' : '' }}" aria-hidden="true"></i>
                    <span class="boost-count">{{ $article->boosts_count ?? $article->boosts()->count() }}</span>
                </button>
                <button type="button"
                        class="bookmark-btn {{ $bookmarked ? 'active' : '' }}"
                        data-article-id="{{ $article->id }}"
                        aria-pressed="{{ $bookmarked ? 'true' : 'false' }}"
                        aria-label="{{ $bookmarked ? __('Bỏ lưu bài viết') : __('Lưu bài viết') }}"
                        title="{{ $bookmarked ? __('Bỏ lưu') : __('Lưu bài viết') }}">
                    <i class="bi {{ $bookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' }}" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </div>
</article>
