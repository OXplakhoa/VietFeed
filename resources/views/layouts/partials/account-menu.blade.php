@php($viewerIsPro = auth()->user()->isPro())
<div class="dropdown vf-user-dropdown">
    <button class="vf-avatar" type="button" data-bs-toggle="dropdown" aria-expanded="false"
            aria-label="{{ __('Tài khoản của :name', ['name' => auth()->user()->name]) }}">
        {{ $initials }}
        @if($viewerIsPro)<span class="vf-avatar__pro" aria-hidden="true"></span>@endif
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li class="px-3 pt-2 pb-1">
            <div class="vf-acct-name">{{ auth()->user()->name }}@if($viewerIsPro) <span class="vf-pro-badge vf-pro-badge--nav">PRO</span>@endif</div>
        </li>
        <li class="px-3 py-2" style="min-width:250px">
            <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.08em">{{ __('Gói đọc VietFeed') }}</div>
            <div class="d-flex align-items-center justify-content-between mt-1" style="font-size:.82rem;color:var(--text)">
                @if($navbarReadingPass['limit'] === -1)
                    <strong>{{ __('Không giới hạn') }}</strong>
                @else
                    <strong>{{ trans_choice(':used/:limit lượt', $navbarReadingPass['limit'], ['used' => $navbarReadingPass['used'], 'limit' => $navbarReadingPass['limit']]) }}</strong>
                    <span style="color:var(--text-muted)">{{ __(':count còn lại', ['count' => $navbarReadingPass['remaining']]) }}</span>
                @endif
            </div>
            @if($navbarReadingPass['limit'] !== -1)
            <div class="mt-2" style="height:5px;background:var(--surface-alt);border-radius:999px;overflow:hidden">
                <div style="width:{{ min(100, ($navbarReadingPass['used'] / max(1, $navbarReadingPass['limit'])) * 100) }}%;height:100%;background:var(--accent);border-radius:999px"></div>
            </div>
            @endif
        </li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="{{ route('profile.reading-pass') }}">
            <i class="bi bi-ticket-perforated me-2"></i>{{ __('Gói đọc') }}</a></li>
        <li><a class="dropdown-item" href="{{ route('pricing') }}">
            <i class="bi bi-stars me-2"></i>VietFeed Pro</a></li>
        @if(auth()->user()->stripe_customer_id)
        <li><a class="dropdown-item" href="{{ route('billing.portal') }}">
            <i class="bi bi-credit-card me-2"></i>{{ __('Thanh toán') }}</a></li>
        @endif
        <li><a class="dropdown-item" href="{{ route('profile.edit') }}">
            @if(auth()->user()->hasVerifiedEmail())
            <i class="bi bi-check-circle me-2"></i>{{ __('Đã xác minh') }}
            @else
            <i class="bi bi-exclamation-circle me-2"></i>{{ __('Chưa xác minh') }}
            @endif
        </a></li>
        <li><a class="dropdown-item" href="{{ route('profile.edit') }}">
            <i class="bi bi-person me-2"></i>{{ __('Hồ sơ') }}</a></li>
        <li><a class="dropdown-item" href="{{ route('bookmarks.index') }}">
            <i class="bi bi-bookmark me-2"></i>{{ __('Bài đã lưu') }}</a></li>
        @if($viewerIsPro)
        <li><a class="dropdown-item" href="{{ route('study.index') }}">
            <i class="bi bi-journal-text me-2"></i>{{ __('Bài đang học') }}</a></li>
        @endif
        <li><a class="dropdown-item" href="{{ route('onboarding.interests') }}">
            <i class="bi bi-heart me-2"></i>{{ __('Sở thích') }}</a></li>
        @if(auth()->user()->isAdmin())
        <li><a class="dropdown-item" href="{{ route('admin.dashboard') }}">
            <i class="bi bi-speedometer2 me-2"></i>{{ __('Quản trị') }}</a></li>
        @endif
        <li><hr class="dropdown-divider"></li>
        <li>
            <form action="{{ route('logout') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="dropdown-item text-danger">
                    <i class="bi bi-box-arrow-right me-2"></i>{{ __('Đăng xuất') }}
                </button>
            </form>
        </li>
    </ul>
</div>
