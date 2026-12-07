<x-app-layout>
    <x-slot name="title">{{ $article->title }} — VietFeed</x-slot>

    <div class="container-xl py-4">
        <div class="row g-4">
            {{-- Article Main --}}
            <div class="col-lg-8">

                {{-- Breadcrumb --}}
                <nav aria-label="breadcrumb" class="mb-3">
                    <ol class="breadcrumb" style="font-size:.8rem;background:none;padding:0;margin:0">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}" style="color:var(--text-muted)">Trang chủ</a></li>
                        <li class="breadcrumb-item">
                            <a href="{{ route('categories.show', $article->category->slug) }}" style="color:var(--text-muted)">
                                {{ $article->category->name }}
                            </a>
                        </li>
                        <li class="breadcrumb-item active" style="color:var(--text-muted)" aria-current="page">
                            Bài viết
                        </li>
                    </ol>
                </nav>

                {{-- Category + Title --}}
                <a href="{{ route('categories.show', $article->category->slug) }}" class="category-badge mb-2 d-inline-block">
                    {{ $article->category->name }}
                </a>
                <h1 class="serif mb-3" style="font-size:clamp(1.5rem,4vw,2.2rem);font-weight:700;line-height:1.3;color:var(--text)"{!! $article->langAttr() !!}>
                    {{ $article->title }}
                </h1>

                {{-- Meta --}}
                <div class="d-flex flex-wrap align-items-center gap-3 mb-4"
                     style="font-size:.85rem;color:var(--text-muted)">
                    <span><i class="bi bi-newspaper me-1"></i>{{ $article->source->name }}</span>
                    @if($article->published_at)
                    <span><i class="bi bi-clock me-1"></i>{{ $article->published_at->format('d/m/Y H:i') }}</span>
                    @endif
                    @if($article->reading_time)
                    <span><i class="bi bi-book me-1"></i>{{ $article->reading_time }}&nbsp;phút đọc</span>
                    @endif
                    <span><i class="bi bi-bookmark me-1"></i>{{ $article->bookmarks_count }} lượt lưu</span>
                    <span><i class="bi bi-lightning-charge me-1"></i><span class="boost-count">{{ $article->boosts_count }}</span> Boost</span>
                    @if(isset($readingPassAllowance) && $readingPassAllowance['limit'] !== -1)
                    <span style="color:var(--accent)"><i class="bi bi-ticket-perforated me-1"></i>{{ $readingPassAllowance['remaining'] }}/{{ $readingPassAllowance['limit'] }} lượt còn lại</span>
                    @endif
                </div>

                {{-- Hero Image --}}
                @if($article->image_url)
                <img src="{{ $article->image_url }}" alt="{{ $article->title }}"
                     class="article-detail-img mb-4">
                @endif

                {{-- Description --}}
                @if($article->description)
                <div class="article-detail-body mb-4"{!! $article->langAttr() !!}>
                    {!! nl2br(e($article->description)) !!}
                </div>
                @endif

                @if($canAccessArticle)
                {{-- CTA + Actions --}}
                <div class="d-flex flex-wrap align-items-center gap-3 mb-4 p-3"
                     style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
                    <a href="{{ $article->original_url }}" target="_blank" rel="noopener"
                       class="btn-accent" style="text-decoration:none">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Đọc bài đầy đủ
                    </a>

                    <button class="boost-btn boost-btn--detail {{ $isBoosted ? 'active' : '' }}"
                            data-article-id="{{ $article->id }}"
                            @guest data-login-url="{{ route('login') }}" @endguest>
                        <i class="bi bi-lightning-charge{{ $isBoosted ? '-fill' : '' }}"></i>
                        <span>{{ $isBoosted ? 'Boosted' : 'Boost' }}</span>
                        <span class="boost-count">{{ $article->boosts_count }}</span>
                    </button>

                    @auth
                    <button class="bookmark-btn {{ $isBookmarked ? 'active' : '' }}"
                            data-article-id="{{ $article->id }}">
                        <i class="bi {{ $isBookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' }}"></i>
                        <span>{{ $isBookmarked ? 'Đã lưu' : 'Lưu bài' }}</span>
                    </button>
                    @endauth

                    {{-- Share Buttons --}}
                    <div class="ms-auto d-flex gap-2">
                        <button onclick="copyLink()" class="bookmark-btn" title="Sao chép liên kết">
                            <i class="bi bi-link-45deg"></i>
                        </button>
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode(url()->current()) }}"
                           target="_blank" rel="noopener"
                           class="bookmark-btn" title="Chia sẻ Facebook">
                            <i class="bi bi-facebook"></i>
                        </a>
                        <a href="https://twitter.com/intent/tweet?url={{ urlencode(url()->current()) }}&text={{ urlencode($article->title) }}"
                           target="_blank" rel="noopener"
                           class="bookmark-btn" title="Chia sẻ Twitter/X">
                            <i class="bi bi-twitter-x"></i>
                        </a>
                    </div>
                </div>
                @else
                <div class="mb-4 p-4 position-relative overflow-hidden"
                     style="background:linear-gradient(135deg, rgba(230,57,70,.12), var(--surface));border:1px solid rgba(230,57,70,.28);border-radius:18px">
                    <div style="position:absolute;inset:auto -40px -70px auto;font-family:'Playfair Display',serif;font-size:9rem;line-height:1;color:rgba(230,57,70,.08);pointer-events:none">PASS</div>
                    <div class="d-flex align-items-center gap-2 mb-2" style="color:var(--accent);font-weight:700">
                        <i class="bi bi-ticket-perforated-fill"></i>
                        Gói đọc VietFeed đã hết lượt
                    </div>
                    <h2 class="serif mb-2" style="color:var(--text);font-size:1.35rem">Bạn đã dùng hết lượt mở bài trong Gói đọc hiện tại.</h2>
                    <p class="mb-3" style="color:var(--text-muted);font-size:.92rem;max-width:620px">
                        Tạo tài khoản, xác minh email hoặc nâng cấp Pro để tiếp tục dùng trải nghiệm đọc đầy đủ trong VietFeed.
                    </p>
                    <div class="mb-3" style="font-size:.86rem;color:var(--text-secondary)">
                        <strong style="color:var(--text)">{{ $readingPassAllowance['window'] }}</strong>
                        @if($readingPassAllowance['next_unlock_label'])
                            · {{ $readingPassAllowance['next_unlock_label'] }}
                        @else
                            · {{ $readingPassAllowance['reset_label'] }}
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @guest
                        <a href="{{ route('register') }}" class="btn-accent" style="text-decoration:none">
                            Tạo tài khoản để có 8 lượt/ngày
                        </a>
                        <a href="{{ route('login') }}" class="btn-outline-accent" style="text-decoration:none">
                            Đăng nhập
                        </a>
                        @else
                            @if(!auth()->user()->hasVerifiedEmail())
                            <a href="{{ route('verification.notice') }}" class="btn-accent" style="text-decoration:none">
                                Xác minh email để có 15 lượt/5 giờ
                            </a>
                            @else
                            <form method="POST" action="{{ route('billing.checkout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="btn-accent">
                                    Nâng cấp Pro không giới hạn
                                </button>
                            </form>
                            <a href="{{ route('pricing') }}" class="btn-outline-accent" style="text-decoration:none">
                                Xem bảng giá
                            </a>
                            @endif
                        @endguest
                    </div>
                </div>
                @endif

                @if($canAccessArticle)
                {{-- Comments --}}
                <div class="mb-5">
                    <div class="section-header">
                        <h2>Bình luận ({{ $article->comments->count() }})</h2>
                    </div>

                    @auth
                        @php $sanction = $blockingSanction; @endphp
                        @if($sanction === null)
                        <div class="mb-4 p-3" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
                            <form action="{{ route('comments.store', $article->slug) }}" method="POST">
                                @csrf
                                <div class="mb-2" style="font-size:.85rem;color:var(--text-muted)">
                                    Bình luận với tư cách <strong style="color:var(--text)">{{ auth()->user()->name }}</strong>
                                </div>
                                <textarea name="body" class="vf-textarea mb-2" rows="3"
                                          placeholder="Viết bình luận của bạn…" required>{{ old('body') }}</textarea>
                                <button type="submit" class="btn-accent">
                                    <i class="bi bi-send me-1"></i>Đăng bình luận
                                </button>
                            </form>
                        </div>
                        @else
                        <div class="mb-4 p-4" style="background:linear-gradient(135deg, rgba(230,57,70,.10), var(--surface));border:1px solid rgba(230,57,70,.25);border-radius:12px">
                            <div class="d-flex align-items-center gap-2 mb-2" style="color:var(--accent);font-weight:600">
                                <i class="bi bi-mic-mute"></i>
                                {{ $sanction->typeLabel() }}
                            </div>
                            <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:0">
                                {{ $sanction->reason }}
                                @if($sanction->expires_at)
                                    <br><span style="color:var(--text)">Hết hạn: {{ $sanction->expires_at->format('d/m/Y H:i') }}</span>
                                @endif
                            </p>
                        </div>
                        @endif
                    @else
                    <div class="mb-4 p-3 text-center"
                         style="background:var(--surface);border:1px solid var(--border);border-radius:12px;color:var(--text-muted)">
                        <a href="{{ route('login') }}" style="color:var(--accent)">Đăng nhập</a> để bình luận.
                    </div>
                    @endauth

                    @forelse($article->comments as $comment)
                        <x-comment :comment="$comment" :article="$article" :viewer-can-comment="$viewerCanComment" :viewer-can-report="$viewerCanReport" />
                    @empty
                    <div class="text-center py-4" style="color:var(--text-muted);font-size:.9rem">
                        Chưa có bình luận nào. Hãy là người đầu tiên!
                    </div>
                    @endforelse
                </div>
                @endif
            </div>

            {{-- Related Articles Sidebar --}}
            <div class="col-lg-4">
                <div class="sidebar-sticky">
                @if($related->isNotEmpty())
                    @php
                        $featuredRelated = $related->take(3);
                        $compactRelated = $related->slice(3);
                    @endphp
                    <div class="trending-sidebar">
                        <div class="sidebar-title">Bài viết liên quan</div>

                        <div class="related-featured-list">
                            @foreach($featuredRelated as $r)
                            <a href="{{ route('articles.show', $r->slug) }}" class="related-featured-item text-decoration-none">
                                <div class="related-featured-thumb">
                                    @if($r->image_url)
                                        <img src="{{ $r->image_url }}" alt="{{ $r->title }}">
                                    @else
                                        <div class="related-featured-thumb-placeholder"><i class="bi bi-newspaper"></i></div>
                                    @endif
                                </div>
                                <div class="related-featured-body">
                                    <div class="category-badge mb-1">{{ $r->category?->name }}</div>
                                    <div class="related-featured-title">{{ $r->title }}</div>
                                    <div class="related-featured-meta">
                                        {{ $r->source?->name }}
                                        @if($r->published_at)
                                            &middot; {{ $r->published_at->diffForHumans() }}
                                        @endif
                                    </div>
                                </div>
                            </a>
                            @endforeach
                        </div>

                        @if($compactRelated->isNotEmpty())
                        <div class="related-compact-list">
                            @foreach($compactRelated as $r)
                            <a href="{{ route('articles.show', $r->slug) }}" class="related-compact-item text-decoration-none">
                                <span class="related-compact-index">{{ str_pad($loop->iteration + 3, 2, '0', STR_PAD_LEFT) }}</span>
                                <div>
                                    <div class="related-compact-title">{{ $r->title }}</div>
                                    <div class="related-compact-meta">
                                        {{ $r->source?->name }}
                                        @if($r->published_at)
                                            &middot; {{ $r->published_at->diffForHumans() }}
                                        @endif
                                    </div>
                                </div>
                            </a>
                            @endforeach
                        </div>
                        @endif
                    </div>
                @endif

                <div class="trending-sidebar">
                    <div class="sidebar-title">Nguồn bài viết</div>
                    <a href="{{ $article->source->url }}" target="_blank" rel="noopener"
                       style="color:var(--text);text-decoration:none;font-size:.875rem">
                        <i class="bi bi-newspaper me-2" style="color:var(--accent)"></i>
                        {{ $article->source->name }}
                    </a>
                </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function copyLink() {
            navigator.clipboard.writeText(window.location.href)
                .then(() => showToast('Đã sao chép liên kết!', 'success'))
                .catch(() => showToast('Không thể sao chép', 'error'));
        }
    </script>
    @endpush
</x-app-layout>
