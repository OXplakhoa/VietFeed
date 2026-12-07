@props(['article'])

<a href="{{ route('articles.show', $article->slug) }}" class="article-hero d-block text-decoration-none">
    <div class="article-hero-img-wrap">
        @if($article->image_url)
            <img src="{{ $article->image_url }}" alt="{{ $article->title }}" class="hero-img" fetchpriority="high" decoding="async">
        @else
            <div class="article-hero-placeholder"><i class="bi bi-newspaper"></i></div>
        @endif
    </div>
    <div class="article-hero-body">
        <span class="category-badge mb-2 d-inline-block">{{ $article->category_name }}</span>
        <div class="article-hero-title"{!! $article->langAttr() !!}>{{ $article->title }}</div>
        <div class="article-hero-meta mt-2">
            {{ $article->publisher_name ?: $article->source_name }}
            @if($article->published_at)
                &middot; {{ $article->published_at->diffForHumans() }}
            @endif
            @if($article->reading_time)
                &middot; {{ $article->reading_time }}&nbsp;phút đọc
            @endif
        </div>
    </div>
</a>
