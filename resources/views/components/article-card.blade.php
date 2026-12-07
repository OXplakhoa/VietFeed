@props(['article', 'bookmarked' => false, 'boosted' => false])

<div class="article-card">
    <a href="{{ route('articles.show', $article->slug) }}" class="text-decoration-none">
        <div class="article-card-img">
            @if($article->image_url)
                <img src="{{ $article->image_url }}" alt="{{ $article->title }}" loading="lazy" decoding="async">
            @else
                <div class="article-card-img-placeholder">
                    <i class="bi bi-newspaper"></i>
                </div>
            @endif
        </div>
    </a>
    <div class="article-card-body">
        @if($article->category_url)
        <a href="{{ $article->category_url }}" class="category-badge">
            {{ $article->category_name }}
        </a>
        @else
        <span class="category-badge">{{ $article->category_name }}</span>
        @endif
        <h3 class="article-card-title">
            <a href="{{ route('articles.show', $article->slug) }}"{!! $article->langAttr() !!}>{{ $article->title }}</a>
        </h3>
        <div class="article-card-meta">
            <span>{{ $article->publisher_name ?: $article->source_name }}</span>
            @if($article->published_at)
                <span class="sep">{{ $article->published_at->diffForHumans() }}</span>
            @endif
            @if($article->reading_time)
                <span class="sep">{{ $article->reading_time }}&nbsp;phút đọc</span>
            @endif
            <button class="boost-btn {{ $boosted ? 'active' : '' }}"
                    data-article-id="{{ $article->id }}"
                    @guest data-login-url="{{ route('login') }}" @endguest
                    title="{{ $boosted ? 'Bỏ Boost' : 'Boost bài viết' }}">
                <i class="bi bi-lightning-charge{{ $boosted ? '-fill' : '' }}"></i>
                <span class="boost-count">{{ $article->boosts_count ?? $article->boosts()->count() }}</span>
            </button>
            @auth
            <button class="bookmark-btn ms-auto {{ $bookmarked ? 'active' : '' }}"
                    data-article-id="{{ $article->id }}"
                    aria-pressed="{{ $bookmarked ? 'true' : 'false' }}"
                    title="{{ $bookmarked ? 'Bỏ lưu' : 'Lưu bài viết' }}">
                <i class="bi {{ $bookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' }}"></i>
            </button>
            @endauth
        </div>
    </div>
</div>
