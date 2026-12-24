<x-app-layout>
    <x-slot name="title">{{ $article->title }} — VietFeed</x-slot>
    <x-slot name="meta">
        <x-share-meta type="article" :title="$article->title" :url="\App\Support\ShareMeta::url('articles.show', $article->slug)"
            :description="$article->description ?: __('Đọc bài từ :publisher trên VietFeed.', ['publisher' => $article->publisher_name])"
            :image="$article->image_url" :locale="\App\Support\ShareMeta::locale($article)" :published-at="$article->published_at" />
    </x-slot>

    @php
        $vnToday = now('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $vfDateTimeFormat = match (app()->getLocale()) {
            'en' => 'M j, Y, H:i',
            'ja' => 'Y年n月j日 H:i',
            default => 'd/m/Y H:i',
        };
        $vfShortDateFormat = match (app()->getLocale()) {
            'en' => 'M j',
            'ja' => 'n月j日',
            default => 'd/m',
        };
        $showingStudyFullText = $canAccessArticle
            && isset($studyItem)
            && $studyItem !== null
            && $studyItem->status === \App\Models\StudyItem::STATUS_READY
            && ! $studyItem->needsCaptureFromSource()
            && ! empty($studyItem->paragraphs);
        $showingArticleFullText = $canAccessArticle
            && ! $showingStudyFullText
            && isset($articleText)
            && $articleText !== null
            && $articleText->isReady();
    @endphp

    <div class="container-xl py-4">
        <div class="vf-article-layout">
            <div class="vf-read-progress" aria-hidden="true"><span></span></div>
            @include('articles.partials.reading-options', ['lang' => $showingStudyFullText ? $studyItem->lang : $articleLang])
            {{-- 1. Main Article Column --}}
            <article class="vf-article-main">
                {{-- Breadcrumb --}}
                <nav aria-label="breadcrumb" class="vf-breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">{{ __('Trang chủ') }}</a></li>
                        @if($article->category)
                            <li class="breadcrumb-item">
                                <a href="{{ route('categories.show', $article->category->slug) }}">
                                    {{ __($article->category->name) }}
                                </a>
                            </li>
                        @endif
                        <li class="breadcrumb-item active" aria-current="page">{{ __('Bài viết') }}</li>
                    </ol>
                </nav>

                {{-- Category + H1 --}}
                @if($article->category)
                    <a href="{{ route('categories.show', $article->category->slug) }}" class="vf-article-kicker">
                        {{ __($article->category->name) }}
                    </a>
                @endif
                <h1 class="vf-article-title"{!! $article->langAttr() !!}>
                    {{ $article->title }}
                </h1>

                {{-- Meta --}}
                <div class="vf-article-meta vf-meta">
                    <span class="vf-pub">{{ $article->publisher_name ?: $article->source_name }}</span>
                    @if($article->published_at)
                        <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                        <time datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->format($vfDateTimeFormat) }}</time>
                    @endif
                    @if($article->reading_time)
                        <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                        <span class="vf-rt">{{ __(':n phút đọc', ['n' => $article->reading_time]) }}</span>
                    @endif
                    <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                    {{-- Both numbers are there, so the count can turn the moment the reader saves. --}}
                    @php $vfSaves = max(0, $article->bookmarks_count - ($isBookmarked ? 1 : 0)); @endphp
                    <span class="vf-saves" data-article-id="{{ $article->id }}">
                        @foreach([$vfSaves, $vfSaves + 1] as $n)
                            <span @if($n === $vfSaves ? $isBookmarked : ! $isBookmarked) aria-hidden="true" @endif>{{ trans_choice(':n lượt lưu', $n, ['n' => $n]) }}</span>
                        @endforeach
                    </span>
                    <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                    <span><span class="boost-count">{{ $article->boosts_count }}</span> Boost</span>
                    @if(isset($readingPassAllowance) && $readingPassAllowance['limit'] !== -1)
                        <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                        <span class="vf-article-meta__pass">{{ trans_choice(':remaining/:limit lượt còn lại', $readingPassAllowance['remaining'], ['remaining' => $readingPassAllowance['remaining'], 'limit' => $readingPassAllowance['limit']]) }}</span>
                    @endif
                    <div class="vf-article-quick">
                        <button type="button" class="vf-article-quick__aa" data-read-open aria-expanded="false" aria-controls="vf-read" aria-label="{{ __('Tùy chỉnh') }}"><span aria-hidden="true">Aa</span></button>
                        <button type="button" class="vf-article-quick__wide" data-read-switch="wide" role="switch" aria-checked="false" title="{{ __('Đọc tập trung') }} (F)" aria-label="{{ __('Đọc tập trung') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="vf-wide-out" d="M9 7 4 12l5 5M15 7l5 5-5 5M4.500 12h15"/><path class="vf-wide-in" d="M4 7l5 5-5 5M20 7l-5 5 5 5M2.500 12H9M15 12h6.500"/></svg></button>
                        <button type="button"
                                class="bookmark-btn {{ $isBookmarked ? 'active' : '' }}"
                                data-article-id="{{ $article->id }}"
                                title="{{ $isBookmarked ? __('Bỏ lưu') : __('Lưu bài viết') }}"
                                aria-pressed="{{ $isBookmarked ? 'true' : 'false' }}"
                                aria-label="{{ $isBookmarked ? __('Bỏ lưu bài viết') : __('Lưu bài viết') }}">
                            <svg class="vf-mark" viewBox="0 0 24 24" aria-hidden="true"><path class="vf-mark__ink" d="M6.500 4h11v16l-5.500-4-5.500 4z"/><path class="vf-mark__line" d="M6.500 4h11v16l-5.500-4-5.500 4z"/><path class="vf-mark__pencil" pathLength="1" d="M12 16l-5.500 4V4h11v16L12 16"/><path class="vf-mark__check" pathLength="1" d="M9.200 10.200l2.100 2.100 3.700-4.100"/></svg>
                        </button>
                        @if($canAccessArticle)
                            <button type="button" data-share-open aria-haspopup="dialog" title="{{ __('Chia sẻ') }}" aria-label="{{ __('Chia sẻ') }}"><i class="bi bi-share" aria-hidden="true"></i></button>
                        @endif
                    </div>
                </div>

                {{-- Hero Image --}}
                @if($article->image_url)
                    <figure class="vf-article-figure">
                        <div class="vf-media vf-article-hero-media">
                            <img src="{{ $article->image_url }}"
                                 alt="{{ $article->title }}"
                                 fetchpriority="high"
                                 decoding="async"
                                 referrerpolicy="no-referrer">
                        </div>
                        @if($article->publisher_name)
                            <figcaption class="vf-credit">{{ __('Ảnh: :publisher', ['publisher' => $article->publisher_name]) }}</figcaption>
                        @endif
                    </figure>
                @endif

                {{-- Full Text or Description --}}
                @if($showingArticleFullText)
                    @php
                        $vfParagraphs = array_values($articleText->paragraphs);
                        // The big first letter needs a letter to start with and three lines to stand beside.
                        $vfBigLetter = $articleLang !== 'ja' && preg_match('/^\p{L}/u', $vfParagraphs[0]) && mb_strlen($vfParagraphs[0]) >= 180;
                    @endphp
                    <div class="vf-article-body {{ $vfBigLetter ? 'vf-article-body--cap' : '' }}" lang="{{ $articleLang ?? 'vi' }}">
                        @foreach($articleLang === 'vi' ? \App\Support\KeyPhrases::mark($vfParagraphs) : array_map('e', $vfParagraphs) as $paragraph)
                            <p>{!! $paragraph !!}</p>
                        @endforeach
                    </div>
                    <p class="vf-article-source">
                        <a href="{{ $article->original_url }}" target="_blank" rel="noopener">
                            {{ __('Nguồn: :source', ['source' => $article->publisher_name ?: $article->source_name]) }}
                        </a>
                    </p>
                @elseif($article->description && ! $showingStudyFullText)
                    <div class="vf-article-body"{!! $article->langAttr() !!}>
                        {!! nl2br(e($article->description)) !!}
                    </div>
                @endif

                {{-- Study Panel --}}
                @if($canAccessArticle && isset($studyItem) && $studyItem !== null)
                    @include('study.partials.article-panel', ['studyItem' => $studyItem, 'article' => $article])
                @endif

                @if($canAccessArticle)
                    {{-- CTA + Actions --}}
                    <div class="vf-article-actions">
                        <a href="{{ $article->original_url }}" target="_blank" rel="noopener"
                           class="btn-accent vf-press vf-article-read-btn">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            <span>{{ __('Đọc bài đầy đủ') }}</span>
                        </a>

                        <button type="button"
                                class="boost-btn boost-btn--detail {{ $isBoosted ? 'active' : '' }}"
                                data-article-id="{{ $article->id }}"
                                @guest data-login-url="{{ route('login') }}" @endguest>
                            <i class="bi bi-lightning-charge{{ $isBoosted ? '-fill' : '' }}" aria-hidden="true"></i>
                            <span>{{ $isBoosted ? 'Boosted' : 'Boost' }}</span>
                            <span class="boost-count">{{ $article->boosts_count }}</span>
                        </button>

                        @auth
                            <button type="button"
                                    class="bookmark-btn vf-article-action-btn {{ $isBookmarked ? 'active' : '' }}"
                                    data-article-id="{{ $article->id }}"
                                    data-saved-label="{{ __('Đã lưu') }}"
                                    data-unsaved-label="{{ __('Lưu bài') }}"
                                    aria-pressed="{{ $isBookmarked ? 'true' : 'false' }}"
                                    aria-label="{{ $isBookmarked ? __('Bỏ lưu bài viết') : __('Lưu bài viết') }}">
                                <i class="bi {{ $isBookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' }}" aria-hidden="true"></i>
                                <span class="bookmark-label">{{ $isBookmarked ? __('Đã lưu') : __('Lưu bài') }}</span>
                            </button>

                            @if($viewerIsPro)
                                @if(isset($studyItem) && $studyItem !== null)
                                    <a href="#hoc" class="vf-article-action-btn active" style="text-decoration:none">
                                        <i class="bi bi-journal-check" aria-hidden="true"></i>
                                        <span>{{ __('Đang học') }}</span>
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('study.fromArticle', $article->id) }}" class="d-inline m-0">
                                        @csrf
                                        <button type="submit" class="vf-article-action-btn">
                                            <i class="bi bi-journal-text" aria-hidden="true"></i>
                                            <span>{{ __('Học bài này') }}</span>
                                        </button>
                                    </form>
                                @endif
                            @else
                                <a href="{{ route('study.index') }}" class="vf-article-action-btn" style="text-decoration:none">
                                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                                    <span>{{ __('Học bài này') }}</span>
                                    <span class="badge bg-secondary-subtle text-body-emphasis ms-1" style="font-size:.68rem;font-weight:600">Pro</span>
                                </a>
                            @endif
                        @endauth

                        {{-- Share Buttons --}}
                        <div class="vf-article-share">
                            <x-share-panel :title="$article->title" :url="\App\Support\ShareMeta::url('articles.show', $article->slug)"
                                :image="$article->image_url" :title-lang="$articleLang ?? null" />
                        </div>
                    </div>

                    {{-- Depth: key points, other papers, about this paper --}}
                    @if(!empty($storyPoints))
                        <section class="vf-deep vf-deep--points" aria-labelledby="vf-deep-points-h">
                            <h2 class="vf-deep__h" id="vf-deep-points-h">{{ __('Điểm chính của sự kiện') }}</h2>
                            <ol class="vf-deep__points">
                                @foreach($storyPoints as $point)
                                    <li>
                                        <span>{{ $point['text'] }}</span>
                                        @foreach(array_slice((array) ($point['evidence'] ?? []), 0, 2) as $cite)
                                            @if(filled($cite['title'] ?? null))
                                                <span class="vf-deep__cite">{{ __('Nguồn: :title', ['title' => \Illuminate\Support\Str::limit($cite['title'], 70)]) }}</span>
                                            @endif
                                        @endforeach
                                    </li>
                                @endforeach
                            </ol>
                            <a href="{{ route('stories.show', $story->id) }}" class="vf-deep__more">{{ __('Xem toàn cảnh sự kiện') }} &rarr;</a>
                        </section>
                    @endif

                    @if($coverage->isNotEmpty())
                        <section class="vf-deep" aria-labelledby="vf-deep-cov-h">
                            <h2 class="vf-deep__h" id="vf-deep-cov-h">{{ __('Các báo khác đưa tin') }}</h2>
                            <ul class="vf-deep__cov">
                                @foreach($coverage as $c)
                                    <li>
                                        <a href="{{ route('articles.show', $c->slug) }}" class="vf-deep__cov-item vf-card">
                                            <span class="vf-deep__pub">{{ $c->source?->publisher }}</span>
                                            <span class="vf-deep__title"{!! $c->langAttr() !!}>{{ $c->title }}</span>
                                            @if($c->published_at)<span class="vf-deep__time">{{ $c->published_at->diffForHumans() }}</span>@endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if($sourceBox)
                        <section class="vf-deep vf-deep--source" aria-labelledby="vf-deep-src-h">
                            <div>
                                <p class="vf-deep__eyebrow" id="vf-deep-src-h">{{ __('Về nguồn này') }}</p>
                                <p class="vf-deep__srcname">{{ $sourceBox['publisher'] }}</p>
                                <p class="vf-deep__srcmeta">{{ trans_choice(':n bài trong 7 ngày qua', $sourceBox['week_count'], ['n' => $sourceBox['week_count']]) }}</p>
                            </div>
                            @auth
                                @if(auth()->user()->hasVerifiedEmail())
                                    <form method="POST" action="{{ route('profile.publishers') }}" class="vf-deep__srcform">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="merge" value="1">
                                        @foreach(['primary' => __('Ưu tiên'), 'extra' => __('Đọc thêm'), 'hidden' => __('Ẩn nguồn này')] as $lvl => $label)
                                            @php $on = $sourceBox['level'] === $lvl; @endphp
                                            <button type="submit" name="publishers[{{ $sourceBox['publisher'] }}]" value="{{ $on ? '' : $lvl }}"
                                                    class="vf-deep__chip {{ $on ? 'is-on' : '' }} vf-deep__chip--{{ $lvl }}" aria-pressed="{{ $on ? 'true' : 'false' }}">
                                                @if($on)<i class="bi bi-check2" aria-hidden="true"></i>@endif{{ $label }}
                                            </button>
                                        @endforeach
                                    </form>
                                @endif
                            @else
                                <a href="{{ route('login') }}" class="vf-deep__chip">{{ __('Đăng nhập để chọn nguồn yêu thích') }}</a>
                            @endauth
                        </section>
                        @if(session('status') === 'publishers-updated')
                            <p class="vf-deep__saved" role="status">{{ __('Đã cập nhật nguồn báo của bạn.') }}</p>
                        @endif
                    @endif
                @else
                    {{-- Reading Pass Lock Card --}}
                    <div class="vf-lock-card">
                        <div class="vf-lock-card__eyebrow">
                            <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                            <span>{{ __('Gói đọc VietFeed đã hết lượt') }}</span>
                        </div>
                        <h2 class="vf-lock-card__title">{{ __('Bạn đã dùng hết lượt mở bài trong Gói đọc hiện tại.') }}</h2>
                        <p class="vf-lock-card__desc">
                            {{ __('Tạo tài khoản, xác minh email hoặc nâng cấp Pro để tiếp tục dùng trải nghiệm đọc đầy đủ trong VietFeed.') }}
                        </p>
                        <div class="vf-lock-card__meta">
                            <strong>{{ $readingPassAllowance['window'] }}</strong>
                            @if($readingPassAllowance['next_unlock_label'])
                                <span>&#8201;&middot;&#8201;{{ $readingPassAllowance['next_unlock_label'] }}</span>
                            @else
                                <span>&#8201;&middot;&#8201;{{ $readingPassAllowance['reset_label'] }}</span>
                            @endif
                        </div>
                        <div class="vf-lock-card__actions">
                            @guest
                                <a href="{{ route('register') }}" class="btn-accent vf-press">
                                    {{ __('Tạo tài khoản để có 8 lượt/ngày') }}
                                </a>
                                <a href="{{ route('login') }}" class="btn-outline-accent vf-press">
                                    {{ __('Đăng nhập') }}
                                </a>
                            @else
                                @if(!auth()->user()->hasVerifiedEmail())
                                    <a href="{{ route('verification.notice') }}" class="btn-accent vf-press">
                                        {{ __('Xác minh email để có 15 lượt/5 giờ') }}
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('billing.checkout') }}" class="m-0">
                                        @csrf
                                        <button type="submit" class="btn-accent vf-press">
                                            {{ __('Nâng cấp Pro không giới hạn') }}
                                        </button>
                                    </form>
                                    <a href="{{ route('pricing') }}" class="btn-outline-accent vf-press">
                                        {{ __('Xem bảng giá') }}
                                    </a>
                                @endif
                            @endguest
                        </div>
                    </div>
                @endif
            </article>

            {{-- 2. Right Sidebar (below article & before comments on mobile; sticky right rail on desktop) --}}
            <aside class="vf-article-side" aria-label="{{ __('Đọc thêm') }}">
                @if($story && $storySiblings->count() >= 2)
                    <section class="vf-side-block" aria-labelledby="vf-side-story-h">
                        <h2 id="vf-side-story-h" class="vf-side-heading">{{ __('Trong câu chuyện này') }}</h2>
                        <ul class="vf-side-story__list">
                            @foreach($storySiblings->take(5) as $sib)
                                @php
                                    $sibAt = $sib->published_at?->copy()->timezone('Asia/Ho_Chi_Minh');
                                    $sibTime = $sibAt
                                        ? $sibAt->format($sibAt->format('Y-m-d') === $vnToday ? 'H:i' : $vfShortDateFormat)
                                        : '';
                                @endphp
                                <li class="vf-side-story__item">
                                    <div class="vf-side-story__meta vf-meta">
                                        @if($sibTime !== '')
                                            <time datetime="{{ $sibAt->toIso8601String() }}">{{ $sibTime }}</time>
                                            <span aria-hidden="true">&#8201;&middot;&#8201;</span>
                                        @endif
                                        <span class="vf-pub">{{ $sib->publisher_name ?: $sib->source_name }}</span>
                                    </div>
                                    <a href="{{ route('articles.show', $sib->slug) }}" class="vf-side-story__link"{!! $sib->langAttr() !!}><span class="vf-t">{{ $sib->title }}</span></a>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('stories.show', $story->id) }}" class="vf-side-story__all">{{ __('Xem toàn bộ câu chuyện →') }}</a>
                    </section>
                @endif

                @php
                    $siblingIds = $storySiblings->map(fn ($s) => (string) $s->id)->all();
                    $coverageIds = $coverage->map(fn ($c) => (string) $c->id)->all();
                    $readNext = $related->reject(fn ($r) => in_array((string) $r->id, $siblingIds, true) || in_array((string) $r->id, $coverageIds, true))->take(3);
                @endphp
                @if($readNext->isNotEmpty())
                    <section class="vf-side-block" aria-labelledby="vf-side-next-h">
                        <h2 id="vf-side-next-h" class="vf-side-heading">{{ __('Đọc tiếp') }}</h2>
                        <div class="vf-side-next__list">
                            @foreach($readNext as $r)
                                <a href="{{ route('articles.show', $r->slug) }}" class="vf-side-next__item vf-card">
                                    @if($r->image_url)
                                        <div class="vf-media vf-side-next__thumb">
                                            <img src="{{ $r->image_url }}"
                                                 alt="{{ $r->title }}"
                                                 loading="lazy"
                                                 decoding="async"
                                                 referrerpolicy="no-referrer">
                                        </div>
                                    @else
                                        <div class="vf-media vf-side-next__thumb img-err">
                                            <div class="vf-media__placeholder" aria-hidden="true">
                                                <i class="bi bi-newspaper"></i>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="vf-side-next__body">
                                        <h3 class="vf-side-next__title"{!! $r->langAttr() !!}><span class="vf-t">{{ $r->title }}</span></h3>
                                        <span class="vf-meta vf-side-next__meta">
                                            <span class="vf-pub">{{ $r->publisher_name ?: $r->source_name }}</span>
                                            @if($r->published_at)
                                                <span aria-hidden="true">&#8201;&middot;&#8201;</span><span>{{ $r->published_at->diffForHumans() }}</span>
                                            @endif
                                        </span>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            </aside>

            {{-- 3. Comments Section --}}
            @if($canAccessArticle)
                <section class="vf-article-comments" id="binh-luan" aria-label="{{ __('Bình luận') }}">
                    <div class="section-header">
                        <h2>{{ __('Bình luận (:n)', ['n' => $article->comments->count()]) }}</h2>
                    </div>

                    @auth
                        @php $sanction = $blockingSanction; @endphp
                        @if($sanction === null)
                            <div class="vf-comment-composer">
                                <form action="{{ route('comments.store', $article->slug) }}" method="POST">
                                    @csrf
                                    <div class="vf-comment-composer__as">
                                        {!! __('Bình luận với tư cách <strong>:name</strong>', ['name' => e(auth()->user()->name)]) !!}
                                    </div>
                                    <textarea name="body" class="vf-textarea mb-2" rows="3"
                                              placeholder="{{ __('Viết bình luận của bạn…') }}" required>{{ old('body') }}</textarea>
                                    <button type="submit" class="btn-accent vf-press">
                                        <i class="bi bi-send" aria-hidden="true"></i>
                                        <span>{{ __('Đăng bình luận') }}</span>
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="vf-comment-sanction">
                                <div class="vf-comment-sanction__title">
                                    <i class="bi bi-mic-mute" aria-hidden="true"></i>
                                    <span>{{ __($sanction->typeLabel()) }}</span>
                                </div>
                                <p class="vf-comment-sanction__reason">
                                    {{ $sanction->reason }}
                                    @if($sanction->expires_at)
                                        <br><span class="vf-comment-sanction__exp">{{ __('Hết hạn: :date', ['date' => $sanction->expires_at->format($vfDateTimeFormat)]) }}</span>
                                    @endif
                                </p>
                            </div>
                        @endif
                    @else
                        <div class="vf-comment-guest">
                            {!! __('<a href=":url">Đăng nhập</a> để bình luận.', ['url' => route('login')]) !!}
                        </div>
                    @endauth

                    @forelse($article->comments as $comment)
                        <x-comment :comment="$comment" :article="$article" :viewer-can-comment="$viewerCanComment" :viewer-can-report="$viewerCanReport" />
                    @empty
                        <div class="vf-comment-empty">
                            {{ __('Chưa có bình luận nào. Hãy là người đầu tiên!') }}
                        </div>
                    @endforelse
                </section>
            @endif
        </div>
    </div>


    @if(in_array($articleLang, ['en', 'ja'], true))
        @include('articles.partials.look-button')
    @endif
</x-app-layout>
