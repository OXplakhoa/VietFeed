<x-app-layout>
    <x-slot name="title">{{ __($category->name) }} — VietFeed</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="__($category->name)" :url="\App\Support\ShareMeta::url('categories.show', $category->slug, $articles->currentPage())"
            :description="__('Tin :category mới nhất từ nhiều tờ báo, chọn lọc trên VietFeed.', ['category' => __($category->name)])" />
    </x-slot>

    <div class="container-xl py-4">
        <div class="section-header">
            <h2>{{ __($category->name) }}</h2>
            <span style="font-size:.85rem;color:var(--text-muted);margin-left:auto">
                {{ trans_choice(':count bài viết', $articles->total(), ['count' => $articles->total()]) }}
            </span>
        </div>

        @if($articles->isEmpty())
        <div class="text-center py-5" style="color:var(--text-muted)">
            <i class="bi bi-inbox" style="font-size:2.5rem;display:block;margin-bottom:1rem"></i>
            <p>{{ __('Chưa có bài viết trong chủ đề này.') }}</p>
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
    </div>
</x-app-layout>
