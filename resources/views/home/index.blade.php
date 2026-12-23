<x-app-layout>
    <x-slot name="title">{{ __('Trang chủ') }} — VietFeed</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="'VietFeed — '.__('Đọc tin Việt theo gu của bạn.')" :url="\App\Support\ShareMeta::url('home')"
            :description="__('Tin tức Việt Nam và thế giới, biên tập gọn gàng.')" />
    </x-slot>

    @php
        $vfHang = static fn (?string $title): string => preg_match('/^\s*[“"‘]/u', (string) $title) ? ' vf-hang' : '';
        $vfArrow = '<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>';
    @endphp

    @if($lead === null)
        <div class="container-xl py-4">
            <x-welcome-banner />
        </div>
    @else
        <div class="vf-home-main">
            {{-- 1. Trang nhất: 7 / 5 asymmetric broadsheet --}}
            <div class="container-xl">
                <section class="vf-front {{ $sideArticles->isEmpty() ? 'vf-front--single' : '' }}" aria-label="{{ __('Trang nhất') }}">
                    <article class="vf-lead">
                        <a href="{{ route('articles.show', $lead->slug) }}" class="vf-card">
                            @if($lead->image_url)
                                <div class="vf-media">
                                    <img src="{{ $lead->image_url }}"
                                         alt="{{ $lead->title }}"
                                         fetchpriority="high"
                                         decoding="async"
                                         referrerpolicy="no-referrer">
                                </div>
                                @if($lead->publisher_name)
                                    <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $lead->publisher_name]) }}</p>
                                @endif
                            @else
                                <div class="vf-media img-err"></div>
                            @endif
                            <h2 class="{{ trim($vfHang($lead->title)) }}"><span class="vf-t"{!! $lead->langAttr() !!}>{{ $lead->title }}</span></h2>
                        </a>
                        @if(filled($lead->description))
                            <p class="vf-lead__dek"{!! $lead->langAttr() !!}>{{ $lead->description }}</p>
                        @endif
                        <div class="vf-lead__foot">
                            <span class="vf-meta">
                                @if($lead->category)<a href="{{ route('categories.show', $lead->category->slug) }}" class="vf-meta__tag">{{ __($lead->category->name) }}</a>@endif
                                @if($lead->publisher_name)@if($lead->category)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-pub">{{ $lead->publisher_name }}</span>@endif
                                @if($lead->published_at)@if($lead->category || $lead->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $lead->published_at->diffForHumans() }}</span>@endif
                                @if($lead->reading_time)@if($lead->category || $lead->publisher_name || $lead->published_at)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $lead->reading_time]) }}</span>@endif
                            </span>
                            @php $leadSaved = in_array((string) $lead->id, $bookmarkedIds, true); @endphp
                            <button type="button"
                                    class="vf-save vf-press bookmark-btn {{ $leadSaved ? 'active' : '' }}"
                                    data-article-id="{{ $lead->id }}"
                                    aria-pressed="{{ $leadSaved ? 'true' : 'false' }}"
                                    aria-label="{{ $leadSaved ? __('Bỏ lưu bài viết') : __('Lưu bài viết') }}">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M6 3h12v18l-6-4.5L6 21z"/></svg>
                            </button>
                        </div>
                        @php
                            $vfLeadCompanions = isset($leadCompanions) ? collect($leadCompanions) : collect();
                            $vfLeadCompanionsLabel = (isset($leadCompanionsLabel) && is_string($leadCompanionsLabel) && $leadCompanionsLabel !== '')
                                ? $leadCompanionsLabel
                                : __('Cùng sự kiện');
                        @endphp
                        @if($vfLeadCompanions->isNotEmpty())
                            <div class="vf-lead-comp" aria-label="{{ $vfLeadCompanionsLabel }}">
                                <p class="vf-lead-comp__label">{{ $vfLeadCompanionsLabel }}</p>
                                <ul class="vf-lead-comp__list">
                                    @foreach($vfLeadCompanions->take(3) as $companion)
                                        <li>
                                            <a href="{{ route('articles.show', $companion->slug) }}" class="vf-lead-comp__link vf-card">
                                                <span class="vf-lead-comp__title"><span class="vf-t"{!! $companion->langAttr() !!}>{{ $companion->title }}</span></span>
                                                <span class="vf-meta vf-lead-comp__meta">
                                                    @if($companion->publisher_name)<span class="vf-pub">{{ $companion->publisher_name }}</span>@endif
                                                    @if($companion->published_at)@if($companion->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $companion->published_at->diffForHumans() }}</span>@endif
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </article>

                    @if($sideArticles->isNotEmpty())
                        <aside class="vf-side" aria-label="{{ $sideHeading }}">
                            <h2>{{ $sideHeading }}</h2>
                            @php $sideLead = $sideArticles->first(); @endphp
                            <a href="{{ route('articles.show', $sideLead->slug) }}" class="vf-side-lead vf-card">
                                @if($sideLead->image_url)
                                    <div class="vf-media">
                                        <img src="{{ $sideLead->image_url }}"
                                             alt="{{ $sideLead->title }}"
                                             loading="lazy"
                                             decoding="async"
                                             referrerpolicy="no-referrer">
                                    </div>
                                    @if($sideLead->publisher_name)
                                        <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $sideLead->publisher_name]) }}</p>
                                    @endif
                                @else
                                    <div class="vf-media img-err"></div>
                                @endif
                                <h3 class="{{ trim($vfHang($sideLead->title)) }}"><span class="vf-t"{!! $sideLead->langAttr() !!}>{{ $sideLead->title }}</span></h3>
                                @if(filled($sideLead->description))
                                    <p{!! $sideLead->langAttr() !!}>{{ $sideLead->description }}</p>
                                @endif
                                <span class="vf-meta">
                                    @if($sideLead->category)<span class="vf-meta__tag">{{ __($sideLead->category->name) }}</span>@endif
                                    @if($sideLead->publisher_name)@if($sideLead->category)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-pub">{{ $sideLead->publisher_name }}</span>@endif
                                    @if($sideLead->published_at)@if($sideLead->category || $sideLead->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $sideLead->published_at->diffForHumans() }}</span>@endif
                                    @if($sideLead->reading_time)@if($sideLead->category || $sideLead->publisher_name || $sideLead->published_at)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $sideLead->reading_time]) }}</span>@endif
                                </span>
                            </a>

                            @foreach($sideArticles->slice(1) as $item)
                                <a href="{{ route('articles.show', $item->slug) }}" class="vf-si vf-card">
                                    <div>
                                        <h3 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h3>
                                        <span class="vf-meta">
                                            @if($item->category)<span class="vf-meta__tag">{{ __($item->category->name) }}</span>@endif
                                            @if($item->publisher_name)@if($item->category)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                            @if($item->published_at)@if($item->category || $item->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                            @if($item->reading_time)@if($item->category || $item->publisher_name || $item->published_at)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                        </span>
                                    </div>
                                    @if($item->image_url)
                                        <div class="vf-media">
                                            <img src="{{ $item->image_url }}"
                                                 alt="{{ $item->title }}"
                                                 loading="lazy"
                                                 decoding="async"
                                                 referrerpolicy="no-referrer">
                                        </div>
                                    @else
                                        <div class="vf-media img-err"></div>
                                    @endif
                                </a>
                            @endforeach
                        </aside>
                    @endif
                </section>
            </div>

            {{-- 2. Một buổi sáng, nhiều góc nhìn --}}
            @if($morningItems->count() >= 2)
                <section class="vf-morning-band" aria-labelledby="vf-morning-h">
                    <div class="container-xl">
                        <div class="vf-morning-head">
                            <h2 id="vf-morning-h">{{ __('Một buổi sáng, nhiều góc nhìn') }}</h2>
                            @php $vfMorningEdition = app(\App\Content\Edition::class); @endphp
                            <p>{{ match (true) {
                                $vfMorningEdition->isInternational() => __('Cùng một ngày qua góc nhìn của những tờ báo quốc tế.'),
                                $vfMorningEdition->isJapan() => __('Cùng một ngày qua góc nhìn của những tờ báo Nhật Bản.'),
                                default => __('Cùng một ngày mới qua góc nhìn của những tờ báo lớn trong nước.'),
                            } }}</p>
                        </div>
                        <ul class="vf-morning-grid" style="--vf-morning-cols: {{ min(5, $morningItems->count()) }}">
                            @foreach($morningItems->take(5) as $row)
                                @php $mArticle = $row['article']; @endphp
                                <li class="vf-morning-item">
                                    <a href="{{ route('articles.show', $mArticle->slug) }}" class="vf-card">
                                        <span class="vf-morning-pub">{{ $row['publisher'] }}</span>
                                        <h3 class="{{ trim($vfHang($mArticle->title)) }}"><span class="vf-t"{!! $mArticle->langAttr() !!}>{{ $mArticle->title }}</span></h3>
                                        <span class="vf-meta">
                                            @if($mArticle->category)<span>{{ __($mArticle->category->name) }}</span>@endif
                                            @if($mArticle->published_at)@if($mArticle->category)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $mArticle->published_at->diffForHumans() }}</span>@endif
                                            @if($mArticle->reading_time)@if($mArticle->category || $mArticle->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $mArticle->reading_time]) }}</span>@endif
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            {{-- 3. StoryLens dark band --}}
            @if($storyLens !== null && count($storyLens['items'] ?? []) >= 2)
                @php
                    $pubs = array_values(array_filter($storyLens['publishers'] ?? []));
                    $pubLine = match (count($pubs)) {
                        0 => '',
                        1 => $pubs[0],
                        2 => $pubs[0].' & '.$pubs[1],
                        default => implode(', ', array_slice($pubs, 0, -1)).' & '.end($pubs),
                    };
                @endphp
                <section class="vf-story-band" aria-labelledby="vf-story-h">
                    <div class="container-xl vf-story">
                        <div>
                            <h2 id="vf-story-h" class="{{ trim($vfHang($storyLens['title'])) }}">
                                <a href="{{ route('stories.show', $storyLens['id']) }}">{{ $storyLens['title'] }}</a>
                            </h2>
                            @if($pubLine !== '')
                                <p class="vf-story__meta">StoryLens &#8201;&middot;&#8201; {{ $pubLine }}</p>
                            @endif
                            <p class="vf-story__sub">{{ __('Theo dõi một sự kiện qua nhiều tờ báo, theo thứ tự thời gian, để nắm trọn mạch câu chuyện thay vì ghép từng tin rời rạc.') }}</p>
                            <div class="vf-brief">
                                <h3>
                                    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                                    {{ __('Tóm tắt so sánh các báo') }}
                                </h3>
                                <p>
                                    @if($isPro)
                                        {{ __('Xem mỗi tờ báo đưa cùng một sự kiện ra sao, đâu là điểm thống nhất và góc nhìn khác biệt.') }}
                                    @else
                                        {{ __('Xem mỗi tờ báo đưa cùng một sự kiện ra sao, đâu là điểm thống nhất và góc nhìn khác biệt. Dành cho thành viên Pro.') }}
                                    @endif
                                </p>
                                @if($isPro)
                                    <a href="{{ route('stories.show', $storyLens['id']) }}" class="vf-btn-light vf-press">
                                        {{ __('Xem tóm tắt so sánh') }} {!! $vfArrow !!}
                                    </a>
                                @else
                                    <a href="{{ route('pricing') }}" class="vf-btn-light vf-press">
                                        {{ __('Mở khóa với Pro') }} {!! $vfArrow !!}
                                    </a>
                                @endif
                            </div>
                        </div>

                        <ol class="vf-tl" aria-label="{{ __('Diễn biến câu chuyện') }}">
                            @foreach(array_slice($storyLens['items'], 0, 5) as $idx => $step)
                                @php $stepArticle = $step['article']; @endphp
                                @php $stepPub = $stepArticle->publisher_name ?: ($step['source'] ?? ''); @endphp
                                <li>
                                    <a href="{{ route('articles.show', $stepArticle->slug) }}">
                                        <span class="vf-tl__step">
                                            <b>{{ $step['time'] ?: str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</b>
                                            @if($stepPub !== '')
                                                <span class="vf-tl__pub">{{ $stepPub }}</span>
                                            @endif
                                        </span>
                                        <h3 class="{{ trim($vfHang($step['title'])) }}">{{ $step['title'] }}</h3>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>
            @endif

            <div class="container-xl">
                {{-- 4. Đang được quan tâm (Trending spread) --}}
                @if($trending->isNotEmpty())
                    <section class="vf-sec-72" aria-labelledby="vf-trending-h">
                        <div class="vf-sh vf-sh--major">
                            <h2 id="vf-trending-h">{{ __('Đang được quan tâm') }}</h2>
                            <a href="{{ route('latest') }}" class="vf-more-link">{{ __('Tin mới nhất') }} {!! $vfArrow !!}</a>
                        </div>

                        <div class="vf-feature-wrap">
                            @php $trendLead = $trending->first(); @endphp
                            <article class="vf-feature-main vf-card">
                                <div>
                                    <a href="{{ route('articles.show', $trendLead->slug) }}">
                                        @if($trendLead->image_url)
                                            <div class="vf-media">
                                                <img src="{{ $trendLead->image_url }}"
                                                     alt="{{ $trendLead->title }}"
                                                     loading="lazy"
                                                     decoding="async"
                                                     referrerpolicy="no-referrer">
                                            </div>
                                        @else
                                            <div class="vf-media img-err"></div>
                                        @endif
                                    </a>
                                    @if($trendLead->image_url && $trendLead->publisher_name)
                                        <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $trendLead->publisher_name]) }}</p>
                                    @endif
                                </div>
                                <div class="vf-feature-body">
                                    <a href="{{ route('articles.show', $trendLead->slug) }}">
                                        <h3 class="{{ trim($vfHang($trendLead->title)) }}"><span class="vf-t"{!! $trendLead->langAttr() !!}>{{ $trendLead->title }}</span></h3>
                                    </a>
                                    @if(filled($trendLead->description))
                                        <p class="vf-dek"{!! $trendLead->langAttr() !!}>{{ $trendLead->description }}</p>
                                    @endif
                                    <div class="vf-feature-foot">
                                        <span class="vf-meta">
                                            @if($trendLead->category)<a href="{{ route('categories.show', $trendLead->category->slug) }}" class="vf-meta__tag">{{ __($trendLead->category->name) }}</a>@endif
                                            @if($trendLead->publisher_name)@if($trendLead->category)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-pub">{{ $trendLead->publisher_name }}</span>@endif
                                            @if($trendLead->published_at)@if($trendLead->category || $trendLead->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $trendLead->published_at->diffForHumans() }}</span>@endif
                                            @if($trendLead->reading_time)@if($trendLead->category || $trendLead->publisher_name || $trendLead->published_at)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $trendLead->reading_time]) }}</span>@endif
                                        </span>
                                        @php $trendSaved = in_array((string) $trendLead->id, $bookmarkedIds, true); @endphp
                                        <button type="button"
                                                class="vf-save vf-press bookmark-btn {{ $trendSaved ? 'active' : '' }}"
                                                data-article-id="{{ $trendLead->id }}"
                                                aria-pressed="{{ $trendSaved ? 'true' : 'false' }}"
                                                aria-label="{{ $trendSaved ? __('Bỏ lưu bài viết') : __('Lưu bài viết') }}">
                                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M6 3h12v18l-6-4.5L6 21z"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </article>

                            @if($trending->count() > 1)
                                <div class="vf-feature-pair">
                                    @foreach($trending->slice(1)->values() as $idx => $item)
                                        <article class="vf-fp-item vf-card">
                                            <div>
                                                <span class="vf-rank">{{ str_pad((string) ($idx + 2), 2, '0', STR_PAD_LEFT) }}</span>
                                                <a href="{{ route('articles.show', $item->slug) }}">
                                                    <h4 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h4>
                                                </a>
                                                @if(filled($item->description))
                                                    <p{!! $item->langAttr() !!}>{{ $item->description }}</p>
                                                @endif
                                                <span class="vf-meta">
                                                    @if($item->category)<a href="{{ route('categories.show', $item->category->slug) }}" class="vf-meta__tag">{{ __($item->category->name) }}</a>@endif
                                                    @if($item->publisher_name)@if($item->category)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                                    @if($item->published_at)@if($item->category || $item->publisher_name)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                                    @if($item->reading_time)@if($item->category || $item->publisher_name || $item->published_at)<span class="vf-meta__sep" aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                                </span>
                                            </div>
                                            <div>
                                                <a href="{{ route('articles.show', $item->slug) }}">
                                                    @if($item->image_url)
                                                        <div class="vf-media">
                                                            <img src="{{ $item->image_url }}"
                                                                 alt="{{ $item->title }}"
                                                                 loading="lazy"
                                                                 decoding="async"
                                                                 referrerpolicy="no-referrer">
                                                        </div>
                                                    @else
                                                        <div class="vf-media img-err"></div>
                                                    @endif
                                                </a>
                                                @if($item->image_url && $item->publisher_name)
                                                    <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $item->publisher_name]) }}</p>
                                                @endif
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </section>
                @endif

                {{-- 5. Active Category Rows (cycled: mosaic -> split -> ruled) --}}
                @foreach($categoryRows as $row)
                    @php
                        $cat = $row['category'];
                        $variant = $loop->index % 3;
                        $items = $row['articles']->take($variant === 0 ? 6 : 4)->values();
                    @endphp
                    @continue($items->isEmpty())

                    <section class="{{ $variant === 0 ? 'vf-sec-72' : 'vf-sec-40' }}" aria-labelledby="vf-cat-{{ $cat->slug }}">
                        <div class="vf-sh {{ $variant === 0 ? 'vf-sh--major' : 'vf-sh--desk' }}">
                            <h2 id="vf-cat-{{ $cat->slug }}">{{ __($cat->name) }}</h2>
                            <a href="{{ route('categories.show', $cat->slug) }}" class="vf-more-link">{{ __('Xem thêm') }} {!! $vfArrow !!}</a>
                        </div>

                        @if($variant === 0)
                            @php $cLead = $items->first(); @endphp
                            <div class="vf-cat-mosaic {{ $items->count() === 1 ? 'vf-cat-mosaic--single' : '' }}">
                                <article class="vf-cat-mosaic__lead vf-card">
                                    <a href="{{ route('articles.show', $cLead->slug) }}">
                                        @if($cLead->image_url)
                                            <div class="vf-media">
                                                <img src="{{ $cLead->image_url }}"
                                                     alt="{{ $cLead->title }}"
                                                     loading="lazy"
                                                     decoding="async"
                                                     referrerpolicy="no-referrer">
                                            </div>
                                            @if($cLead->publisher_name)
                                                <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $cLead->publisher_name]) }}</p>
                                            @endif
                                        @else
                                            <div class="vf-media img-err"></div>
                                        @endif
                                        <h3 class="{{ trim($vfHang($cLead->title)) }}"><span class="vf-t"{!! $cLead->langAttr() !!}>{{ $cLead->title }}</span></h3>
                                        @if(filled($cLead->description))
                                            <p{!! $cLead->langAttr() !!}>{{ $cLead->description }}</p>
                                        @endif
                                        <span class="vf-meta">
                                            @if($cLead->publisher_name)<span class="vf-pub">{{ $cLead->publisher_name }}</span>@endif
                                            @if($cLead->published_at)@if($cLead->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $cLead->published_at->diffForHumans() }}</span>@endif
                                            @if($cLead->reading_time)@if($cLead->publisher_name || $cLead->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $cLead->reading_time]) }}</span>@endif
                                        </span>
                                    </a>
                                </article>

                                @if($items->count() > 1)
                                    <div class="vf-cat-mosaic__list">
                                        @foreach($items->slice(1)->values() as $sideIdx => $item)
                                            @php $textOnly = $sideIdx >= 3; @endphp
                                            <a href="{{ route('articles.show', $item->slug) }}" class="vf-si {{ $textOnly ? 'vf-si--text ' : '' }}vf-card">
                                                <div>
                                                    <h3 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h3>
                                                    <span class="vf-meta">
                                                        @if($item->publisher_name)<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                                        @if($item->published_at)@if($item->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                                        @if($item->reading_time)@if($item->publisher_name || $item->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                                    </span>
                                                </div>
                                                @unless($textOnly)
                                                    @if($item->image_url)
                                                        <div class="vf-media">
                                                            <img src="{{ $item->image_url }}"
                                                                 alt="{{ $item->title }}"
                                                                 loading="lazy"
                                                                 decoding="async"
                                                                 referrerpolicy="no-referrer">
                                                        </div>
                                                    @else
                                                        <div class="vf-media img-err"></div>
                                                    @endif
                                                @endunless
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @elseif($variant === 1)
                            @php $cLead = $items->first(); @endphp
                            <div class="vf-cat-split">
                                <article class="vf-cat-split__lead vf-card">
                                    <div>
                                        <a href="{{ route('articles.show', $cLead->slug) }}">
                                            @if($cLead->image_url)
                                                <div class="vf-media">
                                                    <img src="{{ $cLead->image_url }}"
                                                         alt="{{ $cLead->title }}"
                                                         loading="lazy"
                                                         decoding="async"
                                                         referrerpolicy="no-referrer">
                                                </div>
                                            @else
                                                <div class="vf-media img-err"></div>
                                            @endif
                                        </a>
                                        @if($cLead->image_url && $cLead->publisher_name)
                                            <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $cLead->publisher_name]) }}</p>
                                        @endif
                                    </div>
                                    <div>
                                        <a href="{{ route('articles.show', $cLead->slug) }}">
                                            <h3 class="{{ trim($vfHang($cLead->title)) }}"><span class="vf-t"{!! $cLead->langAttr() !!}>{{ $cLead->title }}</span></h3>
                                        </a>
                                        @if(filled($cLead->description))
                                            <p{!! $cLead->langAttr() !!}>{{ $cLead->description }}</p>
                                        @endif
                                        <span class="vf-meta">
                                            @if($cLead->publisher_name)<span class="vf-pub">{{ $cLead->publisher_name }}</span>@endif
                                            @if($cLead->published_at)@if($cLead->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $cLead->published_at->diffForHumans() }}</span>@endif
                                            @if($cLead->reading_time)@if($cLead->publisher_name || $cLead->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $cLead->reading_time]) }}</span>@endif
                                        </span>
                                    </div>
                                </article>

                                @if($items->count() > 1)
                                    @php $stripItems = $items->slice(1); @endphp
                                    <ul class="vf-cat-split__strip" style="--vf-strip-cols: {{ $stripItems->count() }}">
                                        @foreach($stripItems as $item)
                                            <li>
                                                <a href="{{ route('articles.show', $item->slug) }}" class="vf-card">
                                                    <h4 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h4>
                                                    <span class="vf-meta">
                                                        @if($item->publisher_name)<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                                        @if($item->published_at)@if($item->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                                        @if($item->reading_time)@if($item->publisher_name || $item->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @else
                            <div class="vf-cat-ruled">
                                @foreach($items as $item)
                                    @if($loop->first)
                                        <div class="vf-cat-ruled__lead vf-card">
                                            <a href="{{ route('articles.show', $item->slug) }}">
                                                @if($item->image_url)
                                                    <div class="vf-media">
                                                        <img src="{{ $item->image_url }}"
                                                             alt="{{ $item->title }}"
                                                             loading="lazy"
                                                             decoding="async"
                                                             referrerpolicy="no-referrer">
                                                    </div>
                                                    @if($item->publisher_name)
                                                        <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $item->publisher_name]) }}</p>
                                                    @endif
                                                @else
                                                    <div class="vf-media img-err"></div>
                                                @endif
                                                <h3 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h3>
                                                <span class="vf-meta">
                                                    @if($item->publisher_name)<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                                    @if($item->published_at)@if($item->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                                    @if($item->reading_time)@if($item->publisher_name || $item->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                                </span>
                                            </a>
                                        </div>
                                    @else
                                        <article class="vf-cat-ruled__item vf-card">
                                            <a href="{{ route('articles.show', $item->slug) }}">
                                                @if($item->image_url)
                                                    <div class="vf-media">
                                                        <img src="{{ $item->image_url }}"
                                                             alt="{{ $item->title }}"
                                                             loading="lazy"
                                                             decoding="async"
                                                             referrerpolicy="no-referrer">
                                                    </div>
                                                    @if($item->publisher_name)
                                                        <p class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $item->publisher_name]) }}</p>
                                                    @endif
                                                @else
                                                    <div class="vf-media img-err"></div>
                                                @endif
                                                <h3 class="{{ trim($vfHang($item->title)) }}"><span class="vf-t"{!! $item->langAttr() !!}>{{ $item->title }}</span></h3>
                                                <span class="vf-meta">
                                                    @if($item->publisher_name)<span class="vf-pub">{{ $item->publisher_name }}</span>@endif
                                                    @if($item->published_at)@if($item->publisher_name)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span>{{ $item->published_at->diffForHumans() }}</span>@endif
                                                    @if($item->reading_time)@if($item->publisher_name || $item->published_at)<span aria-hidden="true">&#8201;&middot;&#8201;</span>@endif<span class="vf-rt">{{ __(':n phút đọc', ['n' => $item->reading_time]) }}</span>@endif
                                                </span>
                                            </a>
                                        </article>
                                    @endif
                                @endforeach
                            </div>
                            <a href="{{ route('categories.show', $cat->slug) }}" class="vf-cat-ruled__more">
                                <span>{{ __('Xem thêm :category', ['category' => __($cat->name)]) }}</span>
                                {!! $vfArrow !!}
                            </a>
                        @endif
                    </section>
                @endforeach

                {{-- 6. Pro CTA (#pro) — omitted when user is Pro --}}
                @unless($isPro)
                    <section class="vf-pro" id="pro" aria-labelledby="vf-pro-h">
                        <div>
                            <h2 id="vf-pro-h">{!! __('Đọc không đếm lượt, <em>đọc trọn câu chuyện.</em>') !!}</h2>
                            <p class="vf-pro__lede">{{ __('Đọc không giới hạn, không quảng cáo làm phiền, theo nhịp của riêng bạn.') }}</p>
                            <div class="vf-price">
                                <b>49.000 ₫</b>
                                <span class="vf-meta">{{ __('/tháng · hủy bất cứ lúc nào') }}</span>
                            </div>
                            <a href="{{ route('pricing') }}" class="vf-btn vf-press">
                                <span>{{ __('Nâng cấp lên Pro') }}</span>
                                <span class="vf-btn__arrow" aria-hidden="true"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg></span>
                            </a>
                        </div>
                        <ul class="vf-perks">
                            <li>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9a3 3 0 0 0 0 6v3a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-3a3 3 0 0 0 0-6V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z"/><path d="M13 5v2M13 11v2M13 17v2"/></svg>
                                <div>
                                    <h3>{{ __('Mở bài không giới hạn') }}</h3>
                                    <p>{{ __('Đọc bao nhiêu tùy thích, không phải chờ sang tháng.') }}</p>
                                </div>
                            </li>
                            <li>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h12v14H6a2 2 0 0 1-2-2z"/><path d="M16 9h4v8a2 2 0 0 1-2 2h-2"/><path d="M8 9h4M8 13h4"/></svg>
                                <div>
                                    <h3>{{ __('Tóm tắt so sánh các báo') }}</h3>
                                    <p>{{ __('Xem mỗi tờ báo đưa cùng một sự kiện ra sao.') }}</p>
                                </div>
                            </li>
                            <li>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
                                <div>
                                    <h3>{{ __('Thanh toán an toàn') }}</h3>
                                    <p>{{ __('Quản lý hoặc hủy gói chỉ với vài lần chạm.') }}</p>
                                </div>
                            </li>
                        </ul>
                    </section>
                @endunless

                {{-- 7. Quiet ending link --}}
                <section class="vf-latest" aria-label="{{ __('Tin mới nhất') }}">
                    <p>{{ __('Còn nhiều tin hơn những gì một trang báo chứa được.') }}</p>
                    <a href="{{ route('latest') }}" class="vf-cta vf-press">
                        <span>{{ __('Xem tất cả tin mới nhất') }}</span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                    </a>
                </section>
            </div>
        </div>
    @endif
</x-app-layout>
