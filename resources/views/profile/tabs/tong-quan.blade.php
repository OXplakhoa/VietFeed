{{-- Tab: Tổng quan --}}
@php
    $tierLabel = match ($allowance['tier'] ?? '') {
        'pro' => 'Đang dùng Pro',
        'admin' => 'Quản trị',
        'verified' => 'Đã xác minh',
        'unverified' => 'Tài khoản miễn phí',
        default => 'Khách',
    };
@endphp

<section class="vf-p-panel" aria-labelledby="overview-allowance-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Gói đọc VietFeed</p>
            <h2 class="vf-p-heading" id="overview-allowance-heading">Lượt mở bài hiện tại</h2>
        </div>
        @if($isPro)
            <span class="vf-p-badge vf-p-badge--ok">Đang dùng Pro</span>
        @else
            <span class="vf-p-badge">{{ $tierLabel }}</span>
        @endif
    </div>

    <div class="vf-p-hero-num">
        @if($allowance['limit'] === -1)
            Không giới hạn lượt mở bài
        @else
            Còn {{ $allowance['remaining'] }} / {{ $allowance['limit'] }} lượt
        @endif
    </div>

    <p class="vf-p-hint mb-0">
        {{ ucfirst($allowance['window']) }} &middot; {{ $allowance['reset_label'] }}
        @if(!empty($allowance['next_unlock_label']))
            &middot; {{ $allowance['next_unlock_label'] }}
        @endif
    </p>

    @if($allowance['limit'] !== -1)
        @php $pctUsed = min(100, (int) round(($allowance['used'] / max(1, $allowance['limit'])) * 100)); @endphp
        <div class="vf-p-meter" aria-hidden="true">
            <div class="vf-p-meter__fill" style="width: {{ $pctUsed }}%"></div>
        </div>
    @endif

    <div class="vf-p-actions mt-3">
        <a href="{{ route('profile.edit', ['tab' => 'goi-pro']) }}" class="vf-p-link">
            Quản lý gói đọc &amp; nâng cấp <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </a>
    </div>
</section>

<section class="vf-p-panel" aria-labelledby="overview-taste-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Gu đọc</p>
            <h2 class="vf-p-heading" id="overview-taste-heading">Gu đọc của bạn</h2>
            <p class="vf-p-lead">
                Tóm tắt những bài viết và chuyên mục bạn lưu, đề xuất nhiều nhất trên VietFeed.
                @if($user->created_at)
                    Tham gia từ {{ $user->created_at->format('d/m/Y') }}.
                @endif
            </p>
        </div>
    </div>

    <div class="vf-p-metrics">
        <div class="vf-p-metric">
            <span class="vf-p-metric__val">{{ number_format($stats['bookmarks']) }}</span>
            <span class="vf-p-metric__label">Bài đã lưu</span>
        </div>
        <div class="vf-p-metric">
            <span class="vf-p-metric__val">{{ number_format($stats['boosts']) }}</span>
            <span class="vf-p-metric__label">Lượt đề xuất</span>
        </div>
        <div class="vf-p-metric">
            <span class="vf-p-metric__val">{{ number_format($stats['comments']) }}</span>
            <span class="vf-p-metric__label">Bình luận</span>
        </div>
    </div>

    <div>
        <h3 class="vf-p-subheading">Chuyên mục quan tâm nhất</h3>
        @if(empty($topCategories))
            <div class="vf-p-empty mt-2">
                <p class="mb-2">Hãy lưu hoặc đề xuất những bài viết bạn yêu thích để VietFeed tổng hợp gu đọc của bạn.</p>
                <a href="{{ route('home') }}" class="vf-p-link">Khám phá trang chủ <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
        @else
            <div class="vf-p-cats-taste">
                @foreach($topCategories as $cat)
                    <div>
                        <div class="vf-p-taste-row__head">
                            @if(!empty($cat['slug']))
                                <a href="{{ route('categories.show', $cat['slug']) }}" class="vf-p-taste-row__name">{{ $cat['name'] }}</a>
                            @else
                                <span class="vf-p-taste-row__name">{{ $cat['name'] }}</span>
                            @endif
                            <span class="vf-p-taste-row__count">{{ $cat['count'] }} lượt</span>
                        </div>
                        <div class="vf-p-taste-bar" aria-hidden="true">
                            <div class="vf-p-taste-bar__fill" style="width: {{ max(12, min(100, (int) $cat['pct'])) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="vf-p-panel" aria-labelledby="overview-history-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Lịch sử đọc</p>
            <h2 class="vf-p-heading" id="overview-history-heading">Đọc gần đây</h2>
        </div>
        @if($readingHistoryEnabled && $readingStreak >= 2)
            <span class="vf-p-streak">Chuỗi đọc: {{ $readingStreak }} ngày liên tiếp</span>
        @endif
    </div>

    @if(!$readingHistoryEnabled)
        <p class="vf-p-history-off">
            Lịch sử đọc đang tạm tắt.
            <a href="{{ route('profile.edit', ['tab' => 'so-thich']) }}" class="vf-p-link vf-p-link--inline">Bật lại trong Sở thích</a>
        </p>
    @elseif($recentReads->isEmpty())
        <div class="vf-p-empty">
            <p class="mb-0">Những bài bạn đọc sẽ hiện ở đây.</p>
        </div>
    @else
        <ul class="vf-p-reads">
            @foreach($recentReads->take(6) as $read)
                @php
                    $readArticle = $read['article'];
                    $readAt = $read['read_at'];
                @endphp
                <li class="vf-p-reads__item">
                    <a href="{{ route('articles.show', $readArticle->slug) }}" class="vf-p-reads__link"{!! $readArticle->langAttr() !!}>
                        <span class="vf-p-reads__title">{{ $readArticle->title }}</span>
                        <span class="vf-p-reads__meta">
                            @if(!empty($readArticle->publisher_name))
                                <span class="vf-p-reads__pub">{{ $readArticle->publisher_name }}</span>
                                <span aria-hidden="true">&middot;</span>
                            @endif
                            <time datetime="{{ $readAt->toIso8601String() }}">{{ $readAt->locale('vi')->diffForHumans() }}</time>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
