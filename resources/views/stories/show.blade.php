<x-app-layout>
    <x-slot name="title">{{ $lens['story']['title'] }} — VietFeed</x-slot>
    <x-slot name="meta">
        <x-share-meta type="article" :title="$lens['story']['title']" :url="\App\Support\ShareMeta::url('stories.show', $lens['story']['id'])"
            :description="$lens['brief']['points'][0]['text'] ?? __('Xem các báo đưa tin thế nào về cùng một sự kiện.')"
            :image="$shareImage" />
    </x-slot>
    <main id="story-lens" class="container-xl py-4" data-poll-url="{{ route('stories.sections', $lens['story']['id']) }}">
        <h1 class="serif mb-4">{{ $lens['story']['title'] }}</h1>
        <section id="story-brief" data-state="{{ $lens['brief']['state'] }}" aria-labelledby="brief-title" class="mb-4">
            <h2 id="brief-title" class="h4">{{ $lens['brief']['kind'] === 'none' ? __('Tóm tắt') : __($lens['brief']['label']) }}</h2>
            @if($lens['brief']['kind'] === 'none')
                <p>{{ __($lens['brief']['label']) }}</p>
            @else
                <ul>
                    @foreach($lens['brief']['points'] as $point)
                        <li>{{ $point['text'] }}
                            @foreach($point['evidence'] as $citation)
                                <a href="#article-{{ $citation['id'] }}">{{ $citation['title'] }}</a>@if(!$loop->last), @endif
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section id="story-evidence" aria-labelledby="evidence-title" class="mb-4">
            <h2 id="evidence-title" class="h4">{{ __('Bài viết từ các nguồn') }}</h2>
            @forelse($lens['evidence'] as $article)
                <article id="article-{{ $article['id'] }}" class="p-3 mb-3 rounded" style="background:var(--surface);border:1px solid var(--border)">
                    <h3 class="h5">@if($article['original_url'])<a href="{{ $article['original_url'] }}" rel="noopener noreferrer">{{ $article['title'] }}</a>@else{{ $article['title'] }}@endif</h3>
                    <p style="color:var(--text-muted)">{{ $article['source']['name'] ?? __('Nguồn chưa xác định') }} · <time datetime="{{ $article['published_at'] }}">{{ app()->getLocale() === 'en' && filled($article['published_at'] ?? null) ? \Carbon\CarbonImmutable::parse($article['published_at'])->timezone('Asia/Ho_Chi_Minh')->format('M j, Y, H:i') : $article['published_at_display'] }}</time></p>
                    <p class="mb-0">{{ $article['excerpt'] }}</p>
                </article>
            @empty
                <p>{{ __('Chưa có bài viết cho sự kiện này.') }}</p>
            @endforelse
        </section>
        @foreach(['timeline' => __('Diễn biến sự kiện'), 'graph' => __('Các nguồn đưa tin')] as $name => $title)
            @php $section = $lens['sections'][$name]; @endphp
            <section data-section="{{ $name }}" data-state="{{ $section['state'] }}" class="p-3 mb-4 rounded" style="background:var(--surface);border:1px solid var(--border)" aria-labelledby="{{ $name }}-title">
                <h2 id="{{ $name }}-title" class="h4">{{ $title }}</h2>
                <p data-section-status role="status" aria-live="polite">{{ ['pending' => __('Đang xử lý'), 'ready' => __('Sẵn sàng'), 'failed' => __('Tạm thời chưa thể tải mục này. Hệ thống sẽ thử lại.')][$section['state']] }} ({{ $section['state'] }})</p>
                <ul data-section-data>
                    @if($section['state'] === 'ready')
                        @forelse($section['data'] as $row)
                            <li>
                                @if($name === 'timeline')
                                    <time datetime="{{ $row['occurred_at'] }}">{{ app()->getLocale() === 'en' && filled($row['occurred_at'] ?? null) ? \Carbon\CarbonImmutable::parse($row['occurred_at'])->timezone('Asia/Ho_Chi_Minh')->format('M j, Y, H:i') : $row['occurred_at_display'] }}</time> · {{ __('Bổ sung bài viết') }} · {{ $row['article_title'] === 'Bài viết chưa có trong danh sách nguồn' ? __('Bài viết chưa có trong danh sách nguồn') : $row['article_title'] }}
                                @else
                                    {{ $row['name'] }} · {{ trans_choice(':count bài viết', $row['article_count'], ['count' => $row['article_count']]) }}
                                @endif
                            </li>
                        @empty
                            <li>{{ __('Chưa có dữ liệu.') }}</li>
                        @endforelse
                    @endif
                </ul>
            </section>
        @endforeach
        <section id="story-related"
            class="p-3 mb-4 rounded vf-related"
            data-related-url="{{ route('stories.related', $lens['story']['id']) }}"
            aria-labelledby="related-stories-title"
            hidden>
            <h2 id="related-stories-title" class="h4 mb-3">{{ __('Câu chuyện liên quan') }}</h2>
            <div class="row g-3 align-items-center">
                <div class="col-12 col-lg-6">
                    <ul class="list-unstyled mb-0 vf-related__list" data-related-list></ul>
                </div>
                <div class="col-12 col-lg-6 d-none d-md-block">
                    <div class="vf-related__diagram" data-related-diagram data-diagram-label="{{ __('Sơ đồ câu chuyện liên quan') }}"></div>
                </div>
            </div>
        </section>
        <noscript><p>{{ __('Bật JavaScript hoặc tải lại trang để xem trạng thái mới nhất.') }}</p></noscript>
    </main>
</x-app-layout>
