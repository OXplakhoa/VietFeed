<x-app-layout>
    <x-slot name="title">{{ $q ? __('Tìm kiếm: :q', ['q' => $q]) : __('Tìm kiếm') }} — VietFeed</x-slot>

    <div class="container-xl py-4" data-search-highlight='@json($highlight ?? [])'>
        {{-- Search Form --}}
        <div class="mb-4">
            <form action="{{ route('search') }}" method="GET" class="vf-search-form d-flex"
                  style="max-width:600px" autocomplete="off">
                <input type="text" name="q" class="form-control"
                       placeholder="{{ __('Tìm kiếm bài viết…') }}" aria-label="{{ __('Tìm kiếm') }}"
                       value="{{ $q }}" @unless($q) autofocus @endunless>
                @if($compare)<input type="hidden" name="compare" value="1">@endif
                <button type="submit" class="btn px-4" aria-label="{{ __('Tìm kiếm') }}">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </button>
            </form>
        </div>

        @if($q && $compare)
        <div class="section-header">
            <h2>{{ __('So sánh kết quả cho ":q"', ['q' => $q]) }}</h2>
        </div>
        <div class="row g-3 vf-compare">
            @foreach($columns as $method => $col)
            <div class="{{ count($columns) === 2 ? 'col-md-6' : 'col-md-4' }}" data-ranker="{{ $method }}">
                <div class="d-flex align-items-baseline gap-2 mb-2">
                    <h3 class="h6 mb-0">{{ $rankers[$method] }}</h3>
                    <span style="font-size:.8rem;color:var(--text-muted)">{{ $col['took_ms'] }} ms</span>
                    @if($col['fallback'])
                    <span class="badge text-bg-warning">{{ __('dịch vụ không phản hồi') }}</span>
                    @endif
                </div>
                @if($col['articles']->isEmpty())
                <p style="color:var(--text-muted);font-size:.85rem">{{ __('Không có kết quả.') }}</p>
                @else
                <ol class="list-unstyled mb-0">
                    @foreach($col['articles'] as $i => $article)
                    <li class="py-2" style="border-bottom:1px solid var(--border-color, rgba(0,0,0,.08))">
                        <div class="d-flex gap-2">
                            <span style="color:var(--text-muted);min-width:1.4rem">{{ $i + 1 }}.</span>
                            <div>
                                <a href="{{ route('articles.show', $article->slug) }}" class="text-decoration-none">{{ $article->title }}</a>
                                <div style="font-size:.75rem;color:var(--text-muted)">
                                    {{ $article->source?->name }}
                                    @if(isset($col['scores'][$article->id]))
                                    · {{ __('điểm :score', ['score' => number_format($col['scores'][$article->id], 3)]) }}
                                    @else
                                    · {{ $article->published_at?->format(app()->getLocale() === 'en' ? 'M j, Y' : 'd/m/Y') }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    </li>
                    @endforeach
                </ol>
                @endif
            </div>
            @endforeach
        </div>

        @elseif($q)
        <div class="section-header">
            <h2>{{ __('Kết quả cho ":q"', ['q' => $q]) }}</h2>
        </div>

        @if($articles->isEmpty())
        <div class="text-center py-5" style="color:var(--text-muted)">
            <i class="bi bi-search" style="font-size:2.5rem;display:block;margin-bottom:1rem"></i>
            <p>{!! __('Không tìm thấy kết quả nào cho "<strong>:q</strong>".', ['q' => e($q)]) !!}</p>
            <a href="{{ route('home') }}" style="color:var(--accent)">{{ __('← Quay về trang chủ') }}</a>
        </div>
        @else
        <div class="row g-3">
            @foreach($articles as $article)
            <div class="col-sm-6 col-lg-4 mb-1 fade-in">
                <x-article-card
                    :article="$article"
                    :bookmarked="in_array($article->id, $bookmarkedIds)"
                    :boosted="in_array($article->id, $boostedIds)" />
            </div>
            @endforeach
        </div>
        <div class="d-flex justify-content-center mt-4">
            {{ $articles->links() }}
        </div>
        @endif

        @else
        <div class="text-center py-5" style="color:var(--text-muted)">
            <i class="bi bi-search" style="font-size:2.5rem;display:block;margin-bottom:1rem"></i>
            <p>{{ __('Nhập từ khoá để tìm kiếm bài viết.') }}</p>
        </div>
        @endif
    </div>
</x-app-layout>
