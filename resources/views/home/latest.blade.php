<x-app-layout>
    <x-slot name="title">{{ $isPersonalized ? __('Dành cho bạn') : __('Tin mới nhất') }} — VietFeed</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="__('Tin mới nhất')" :url="\App\Support\ShareMeta::url('latest', page: $articles->currentPage())"
            :description="__('Toàn bộ tin mới nhất từ các tờ báo, xếp theo thời gian phát hành.')" />
    </x-slot>

    <div class="container-xl py-4">
        <header class="vf-latest-head">
            <div>
                <h1>{{ $isPersonalized ? __('Dành cho bạn') : __('Tin mới nhất') }}</h1>
                <p class="vf-latest-head__sub">
                    @if($isPersonalized)
                        {{ __('Tin mới nhất từ các chuyên mục bạn quan tâm.') }}
                    @else
                        {{ __('Toàn bộ tin mới nhất từ các tờ báo, xếp theo thời gian phát hành.') }}
                    @endif
                </p>
            </div>
            @auth
                @if(!$isPersonalized)
                    <a href="{{ route('onboarding.interests') }}" class="vf-latest-head__action">
                        {{ __('Chọn chuyên mục quan tâm') }}
                    </a>
                @endif
            @endauth
        </header>

        @auth
            <nav class="vf-latest-filter" aria-label="{{ __('Nguồn báo') }}">
                @if($hasFavoritePublishers)
                    <a href="{{ route('latest') }}" class="vf-latest-filter__opt {{ $onlyMine ? '' : 'is-on' }}"
                       @unless($onlyMine) aria-current="page" @endunless>{{ __('Tất cả nguồn') }}</a>
                    <a href="{{ route('latest', ['mine' => 1]) }}" class="vf-latest-filter__opt {{ $onlyMine ? 'is-on' : '' }}"
                       @if($onlyMine) aria-current="page" @endif>{{ __('Nguồn của tôi') }}</a>
                @endif
                <a href="{{ route('profile.edit', ['tab' => 'so-thich']) }}#publishers-heading" class="vf-latest-filter__edit">
                    {{ $hasFavoritePublishers ? __('Sửa nguồn báo') : __('Chọn tờ báo bạn tin đọc') }}
                </a>
            </nav>
        @endauth

        @if($articles->isEmpty())
            <div class="vf-latest-empty">
                <p class="mb-2">{{ __('Chưa có bài viết nào trong chuyên mục đã chọn.') }}</p>
                @auth
                    <a href="{{ route('onboarding.interests') }}">{{ __('Chọn chuyên mục quan tâm') }}</a>
                @endauth
            </div>
        @else
            <div class="row g-3 vf-latest-grid" id="articles-grid">
                @foreach($articles as $article)
                    <div class="col-sm-6 col-lg-4 mb-1">
                        <x-article-card
                            :article="$article"
                            :bookmarked="in_array((string) $article->id, $bookmarkedIds, true)"
                            :boosted="in_array((string) $article->id, $boostedIds, true)" />
                    </div>
                @endforeach
            </div>

            <div id="infinite-scroll-anchor"
                 data-has-more="{{ $articles->hasMorePages() ? 'true' : 'false' }}"
                 data-next-page="{{ $articles->currentPage() + 1 }}"
                 data-query="{{ $onlyMine ? '&mine=1' : '' }}"
                 style="height:20px">
            </div>
            <div id="infinite-scroll-status" class="vf-scroll-status" aria-live="polite" hidden></div>
        @endif
    </div>
</x-app-layout>
