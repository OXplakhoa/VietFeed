<x-app-layout>
    <x-slot name="title">Hồ sơ — VietFeed</x-slot>

    <div class="container-xl vf-profile-wrap">
        {{-- Editorial Profile Masthead --}}
        <header class="vf-profile-head">
            <div class="vf-profile-head__identity">
                <div class="vf-p-monogram" aria-hidden="true">
                    {{ $initials }}
                    @if($isPro)
                        <span class="vf-p-monogram__pro"></span>
                    @endif
                </div>
                <div class="vf-profile-head__text">
                    <p class="vf-p-eyebrow">Hồ sơ độc giả</p>
                    <h1 class="vf-profile-head__name">{{ $user->name }}</h1>
                    <p class="vf-profile-head__meta">
                        <span>{{ $user->email }}</span>
                        @if($user->created_at)
                            <span aria-hidden="true">&middot;</span>
                            <span>Tham gia từ {{ $user->created_at->format('d/m/Y') }}</span>
                        @endif
                        @if($isPro)
                            <span class="vf-pro-badge vf-pro-badge--inline"><i class="bi bi-gem"></i> Pro</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="vf-profile-head__actions">
                <a href="{{ route('bookmarks.index') }}" class="vf-p-btn vf-p-btn--outline vf-p-btn--sm">
                    <i class="bi bi-bookmark" aria-hidden="true"></i>Bài đã lưu
                </a>
            </div>
        </header>

        {{-- Unverified Email Notice (shown across all profile views so verification is always one tap away) --}}
        @if($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !$user->hasVerifiedEmail())
        <section class="vf-p-banner" aria-label="Xác minh email">
            <div class="vf-p-banner__icon" aria-hidden="true">
                <i class="bi bi-envelope-check"></i>
            </div>
            <div class="vf-p-banner__body">
                <h2 class="vf-p-banner__title">Xác minh email để mở đủ quyền</h2>
                <p class="vf-p-banner__desc">
                    Xác minh <strong>{{ $user->email }}</strong> để bình luận, lưu chuyên mục yêu thích và có thêm lượt mở bài mỗi 5 giờ.
                </p>

                @if(session('status') === 'verification-link-sent')
                <div class="vf-p-alert vf-p-alert--ok" role="status">
                    <i class="bi bi-check-circle" aria-hidden="true"></i>
                    <span>Đã gửi email xác minh. Hãy kiểm tra hộp thư của bạn.</span>
                </div>
                @endif

                <form action="{{ route('verification.send') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="vf-p-btn vf-p-btn--primary">
                        <i class="bi bi-send" aria-hidden="true"></i>Gửi email xác minh
                    </button>
                </form>
            </div>
        </section>
        @endif

        {{-- Active Sanction Notice (surfaces outside the Hoạt động tab when an active sanction exists) --}}
        @php $activeSanction = $activeTab !== 'hoat-dong' ? $user->activeSanction() : null; @endphp
        @if($activeSanction)
        <section class="vf-p-banner" aria-label="Thông báo xử lý tài khoản">
            <div class="vf-p-banner__icon" aria-hidden="true">
                <i class="bi bi-shield-exclamation"></i>
            </div>
            <div class="vf-p-banner__body">
                <h2 class="vf-p-banner__title">{{ $activeSanction->typeLabel() }}</h2>
                <p class="vf-p-banner__desc mb-2">{{ $activeSanction->reason }}</p>
                @if($activeSanction->expires_at)
                    <p class="vf-p-item-meta mb-2">Hết hạn: {{ $activeSanction->expires_at->format('d/m/Y H:i') }} ({{ $activeSanction->expires_at->diffForHumans() }})</p>
                @endif
                <a href="{{ route('profile.edit', ['tab' => 'hoat-dong']) }}" class="vf-p-link">
                    Xem lịch sử xử lý và kháng cáo <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </section>
        @endif

        {{-- Two-Column Editorial Shell --}}
        <div class="vf-profile-grid">
            <nav class="vf-profile-rail" aria-label="Mục hồ sơ">
                @foreach($tabs as $key => $label)
                    <a href="{{ route('profile.edit', ['tab' => $key]) }}"
                       class="vf-profile-tab {{ $activeTab === $key ? 'is-active' : '' }} {{ $key === 'nguy-hiem' ? 'is-danger' : '' }}"
                       @if($activeTab === $key) aria-current="page" @endif>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="vf-profile-main">
                @include('profile.tabs.' . $activeTab)
            </div>
        </div>
    </div>

    {{-- Delete Confirmation Modal (always rendered so validation re-open works from any tab) --}}
    <div class="modal fade vf-p-modal" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title vf-p-modal__title" id="deleteModalTitle">{{ __('Xác nhận xóa tài khoản') }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Đóng') }}"></button>
                </div>
                <form method="POST" action="{{ route('profile.destroy') }}">
                    @csrf @method('DELETE')
                    <div class="modal-body">
                        @if($hasPassword)
                        <p class="vf-p-lead mt-0 mb-3">
                            {{ __('Tài khoản sẽ bị khóa ngay và có thể khôi phục trong :days ngày. Vui lòng nhập mật khẩu để xác nhận.', ['days' => $recoveryDays]) }}
                        </p>
                        <div class="vf-p-field">
                            <label for="delete-account-password" class="vf-p-label">{{ __('Mật khẩu hiện tại') }}</label>
                            <input type="password"
                                   id="delete-account-password"
                                   name="password"
                                   class="vf-p-input"
                                   placeholder="{{ __('Nhập mật khẩu hiện tại') }}"
                                   autocomplete="current-password"
                                   required>
                            @error('password', 'userDeletion')
                            <div class="vf-p-error">{{ $message }}</div>
                            @enderror
                        </div>
                        @else
                        <p class="vf-p-lead mt-0 mb-3">
                            {{ __('Tài khoản sẽ bị khóa ngay và có thể khôi phục trong :days ngày. Để xác nhận, hãy nhập mã gồm 6 số được gửi đến :email.', ['days' => $recoveryDays, 'email' => $user->email]) }}
                        </p>
                        @if(session('status') === 'deletion-code-sent')
                        <div class="vf-p-alert vf-p-alert--ok" role="status">
                            <i class="bi bi-check-circle" aria-hidden="true"></i>
                            <span>{{ __('Đã gửi mã xác nhận. Hãy kiểm tra hộp thư của bạn.') }}</span>
                        </div>
                        @endif
                        {{-- Belongs to the form below: Enter in the code field must submit the deletion, not send another code. --}}
                        <button type="submit" form="deletion-code-form" class="vf-p-btn vf-p-btn--outline vf-p-btn--sm mb-3">
                            {{ session('status') === 'deletion-code-sent' ? __('Gửi lại mã') : __('Gửi mã xác nhận') }}
                        </button>
                        <div class="vf-p-field">
                            <label for="delete-account-code" class="vf-p-label">{{ __('Mã xác nhận gồm 6 số') }}</label>
                            <input type="text"
                                   id="delete-account-code"
                                   name="code"
                                   class="vf-p-input vf-p-input--code"
                                   inputmode="numeric"
                                   maxlength="12"
                                   autocomplete="one-time-code"
                                   placeholder="000000"
                                   data-vf-code-input
                                   @error('code', 'userDeletion') aria-invalid="true" aria-describedby="delete-account-code-error" @enderror
                                   required>
                            @error('code', 'userDeletion')
                            <div class="vf-p-error" id="delete-account-code-error">{{ $message }}</div>
                            @enderror
                        </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="vf-p-btn vf-p-btn--outline" data-bs-dismiss="modal">{{ __('Hủy') }}</button>
                        <button type="submit" class="vf-p-btn vf-p-btn--primary">{{ __('Xóa tài khoản') }}</button>
                    </div>
                </form>
                @unless($hasPassword)
                <form method="POST" action="{{ route('profile.deletion-code') }}" id="deletion-code-form">
                    @csrf
                </form>
                @endunless
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const activeTab = document.querySelector('.vf-profile-rail .vf-profile-tab.is-active');
            if (activeTab && window.innerWidth < 992) {
                activeTab.scrollIntoView({ behavior: 'auto', block: 'nearest', inline: 'center' });
            }

            document.querySelectorAll('[data-vf-code-input]').forEach((input) => {
                input.addEventListener('input', () => {
                    const digits = input.value.replace(/\D/g, '').slice(0, 6);
                    if (input.value !== digits) {
                        input.value = digits;
                    }
                });
            });
        });
    </script>
    @endpush

    @if($errors->userDeletion->isNotEmpty() || session('status') === 'deletion-code-sent')
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('deleteModal');
            modal.addEventListener('shown.bs.modal', () => modal.querySelector('.modal-body input').focus(), { once: true });
            window.vfBootstrap().then(({ Modal }) => Modal.getOrCreateInstance(modal).show());
        });
    </script>
    @endpush
    @endif
</x-app-layout>
