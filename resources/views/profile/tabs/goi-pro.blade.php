{{-- Tab: Gói Pro & thanh toán --}}
@php
    $tierKey = $allowance['tier'] ?? '';
    $tierLabel = match ($tierKey) {
        'pro' => 'Pro',
        'admin' => 'Quản trị',
        'verified' => 'Đã xác minh',
        'unverified' => 'Tài khoản miễn phí',
        default => 'Khách',
    };
@endphp

<section class="vf-p-panel" aria-labelledby="pro-allowance-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Gói đọc VietFeed</p>
            <h2 class="vf-p-heading" id="pro-allowance-heading">Trạng thái lượt mở bài</h2>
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
</section>

<section class="vf-p-panel" aria-labelledby="pro-billing-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Thành viên</p>
            <h2 class="vf-p-heading" id="pro-billing-heading">VietFeed Pro &amp; thanh toán</h2>
            <p class="vf-p-lead">
                @if($isPro)
                    Bạn đang sử dụng VietFeed Pro với quyền đọc không giới hạn. Có thể thay đổi phương thức thanh toán hoặc hủy gia hạn bất cứ lúc nào.
                @else
                    Đọc không giới hạn mọi bài viết trên VietFeed và hủy gia hạn bất cứ lúc nào.
                @endif
            </p>
        </div>
    </div>

    @if($paymentFailed)
        <div class="vf-p-alert vf-p-alert--warn" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span>Thanh toán gia hạn chưa thành công — hãy cập nhật phương thức thanh toán để tiếp tục dùng Pro.</span>
        </div>
    @elseif($cancelsAt)
        <div class="vf-p-alert vf-p-alert--warn" role="status">
            <i class="bi bi-calendar-x" aria-hidden="true"></i>
            <span>VietFeed Pro vẫn có hiệu lực đến hết ngày {{ $cancelsAt->format('d/m/Y') }} — đã tắt tự động gia hạn.</span>
        </div>
    @endif

    <div class="vf-p-actions">
        @if(($isPro || $paymentFailed) && $user->hasVerifiedEmail())
            <a href="{{ route('billing.portal') }}" class="vf-p-btn vf-p-btn--primary">
                <i class="bi bi-credit-card" aria-hidden="true"></i>Quản lý thanh toán
            </a>
        @elseif($user->hasVerifiedEmail())
            <form method="POST" action="{{ route('billing.checkout') }}" class="m-0">
                @csrf
                <button type="submit" class="vf-p-btn vf-p-btn--primary">Nâng cấp Pro</button>
            </form>
        @else
            <a href="{{ route('verification.notice') }}" class="vf-p-btn vf-p-btn--primary">
                Xác minh email để nâng cấp
            </a>
        @endif

        <a href="{{ route('pricing') }}" class="vf-p-btn vf-p-btn--outline">Xem bảng giá</a>
        <a href="{{ route('profile.reading-pass') }}" class="vf-p-btn vf-p-btn--ghost">Xem trang Gói đọc</a>
    </div>
</section>

<section class="vf-p-panel" aria-labelledby="pro-tiers-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">So sánh quyền lợi</p>
            <h2 class="vf-p-heading" id="pro-tiers-heading">Các hạng gói đọc</h2>
        </div>
    </div>

    <div class="vf-p-tiers">
        @foreach([
            ['key' => 'guest', 'name' => 'Khách', 'limit' => '5 lượt/ngày', 'note' => 'Tự động làm mới vào lúc nửa đêm theo giờ Việt Nam.'],
            ['key' => 'unverified', 'name' => 'Tài khoản', 'limit' => '8 lượt/ngày', 'note' => 'Đăng ký tài khoản miễn phí để lưu lượt mở bài theo tài khoản.'],
            ['key' => 'verified', 'name' => 'Đã xác minh', 'limit' => '15 lượt/5 giờ', 'note' => 'Lượt đọc tự động hồi lại theo chu kỳ 5 giờ sau khi xác minh email.'],
            ['key' => 'pro', 'name' => 'Pro', 'limit' => 'Không giới hạn', 'note' => 'Đọc thoải mái mọi bài viết; chủ động quản lý hoặc hủy bất cứ lúc nào.'],
        ] as $tier)
            <div class="vf-p-tier {{ $tierKey === $tier['key'] ? 'is-current' : '' }}">
                <div class="vf-p-tier__head">
                    <span class="vf-p-tier__name">{{ $tier['name'] }}</span>
                    <span class="vf-p-tier__limit">{{ $tier['limit'] }}</span>
                </div>
                <p class="vf-p-hint mb-0">{{ $tier['note'] }}</p>
            </div>
        @endforeach
    </div>
</section>
