{{-- Tab: Tài khoản & bảo mật --}}

{{-- 1. Email & đổi email --}}
<section class="vf-p-panel" aria-labelledby="security-email-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Liên hệ &amp; đăng nhập</p>
            <h2 class="vf-p-heading" id="security-email-heading">Địa chỉ email</h2>
        </div>
        @if($googleLinked)
            <span class="vf-p-badge"><i class="bi bi-google" aria-hidden="true"></i>Đã liên kết Google</span>
        @endif
    </div>

    <div class="vf-p-kv mb-3">
        <div>
            <div class="vf-p-hint">Email hiện tại</div>
            <div class="vf-p-kv__val">{{ $user->email }}</div>
        </div>
        @if($user->hasVerifiedEmail())
            <span class="vf-p-badge vf-p-badge--ok">Đã xác minh</span>
        @else
            <span class="vf-p-badge vf-p-badge--warn">Chưa xác minh</span>
        @endif
    </div>

    @if(session('status') === 'email-old-code-sent')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã gửi mã xác nhận gồm 6 số đến email hiện tại của bạn.</span>
        </div>
    @elseif(session('status') === 'email-changed')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã cập nhật địa chỉ email mới thành công.</span>
        </div>
    @elseif(session('status') === 'email-change-cancelled')
        <div class="vf-p-alert vf-p-alert--info" role="status">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Đã hủy yêu cầu đổi email.</span>
        </div>
    @endif

    @if($errors->emailChange->isNotEmpty() && !$errors->emailChange->hasAny(['current_password', 'old_code', 'email', 'code']))
        <div class="vf-p-alert vf-p-alert--danger" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span>{{ $errors->emailChange->first() }}</span>
        </div>
    @endif

    @if($emailChange['stage'] === 'confirm_new')
        <div class="vf-p-alert vf-p-alert--info" role="status">
            <i class="bi bi-envelope" aria-hidden="true"></i>
            <span>
                Chúng tôi đã gửi mã xác nhận gồm 6 số đến <strong>{{ $emailChange['new_email'] }}</strong>
                (có hiệu lực trong {{ $emailChange['minutes'] }} phút).
            </span>
        </div>

        <form method="POST" action="{{ route('profile.email.confirm') }}" class="vf-p-form-grid">
            @csrf
            <div class="vf-p-field">
                <label for="email-confirm-code" class="vf-p-label">Mã xác nhận gồm 6 số</label>
                <input type="text"
                       id="email-confirm-code"
                       name="code"
                       class="vf-p-input vf-p-input--code"
                       inputmode="numeric"
                       maxlength="12"
                       autocomplete="one-time-code"
                       placeholder="000000"
                       data-vf-code-input
                       required>
                @error('code', 'emailChange')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary">Xác nhận đổi email</button>
            </div>
        </form>

        <form method="POST" action="{{ route('profile.email.cancel') }}" class="mt-2">
            @csrf
            <button type="submit" class="vf-p-btn vf-p-btn--ghost">Hủy yêu cầu đổi email</button>
        </form>
    @elseif(!$hasPassword && $emailChange['stage'] === null)
        <p class="vf-p-lead mt-0 mb-3">
            Vì tài khoản đăng nhập bằng Google, bước đầu tiên là xác nhận bạn đang sử dụng email hiện tại bằng mã xác nhận gồm 6 số.
        </p>

        <form method="POST" action="{{ route('profile.email.old-code') }}">
            @csrf
            <button type="submit" class="vf-p-btn vf-p-btn--primary">
                Gửi mã xác nhận gồm 6 số đến email hiện tại
            </button>
        </form>
    @elseif(!$hasPassword && $emailChange['stage'] === 'verify_old')
        <p class="vf-p-lead mt-0 mb-3">
            Nhập mã xác nhận gồm 6 số vừa gửi đến <strong>{{ $user->email }}</strong> cùng địa chỉ email mới bạn muốn đổi.
        </p>

        <form method="POST" action="{{ route('profile.email.request') }}" class="vf-p-form-grid">
            @csrf
            <div class="vf-p-field">
                <label for="email-old-code" class="vf-p-label">Mã xác nhận gửi về email hiện tại</label>
                <input type="text"
                       id="email-old-code"
                       name="old_code"
                       class="vf-p-input vf-p-input--code"
                       inputmode="numeric"
                       maxlength="12"
                       autocomplete="one-time-code"
                       placeholder="000000"
                       data-vf-code-input
                       required>
                @error('old_code', 'emailChange')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-field">
                <label for="new-email-google" class="vf-p-label">Email mới</label>
                <input type="email"
                       id="new-email-google"
                       name="email"
                       class="vf-p-input"
                       value="{{ old('email') }}"
                       autocomplete="email"
                       placeholder="tenban@example.com"
                       required>
                @error('email', 'emailChange')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary">Tiếp tục đổi email</button>
            </div>
        </form>

        <div class="vf-p-actions mt-2">
            <form method="POST" action="{{ route('profile.email.old-code') }}" class="m-0">
                @csrf
                <button type="submit" class="vf-p-btn vf-p-btn--outline vf-p-btn--sm">Gửi lại mã</button>
            </form>
            <form method="POST" action="{{ route('profile.email.cancel') }}" class="m-0">
                @csrf
                <button type="submit" class="vf-p-btn vf-p-btn--ghost vf-p-btn--sm">Hủy</button>
            </form>
            @if($emailChange['cooldown'] > 0)
                <span class="vf-p-hint">Có thể gửi lại sau {{ $emailChange['cooldown'] }} giây.</span>
            @endif
        </div>
    @else
        <p class="vf-p-lead mt-0 mb-3">
            Nhập mật khẩu hiện tại và email mới. Chúng tôi sẽ gửi mã xác nhận gồm 6 số đến địa chỉ mới để hoàn tất.
        </p>

        <form method="POST" action="{{ route('profile.email.request') }}" class="vf-p-form-grid">
            @csrf
            <div class="vf-p-field">
                <label for="email-change-password" class="vf-p-label">Mật khẩu hiện tại</label>
                <input type="password"
                       id="email-change-password"
                       name="current_password"
                       class="vf-p-input"
                       autocomplete="current-password"
                       required>
                @error('current_password', 'emailChange')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-field">
                <label for="new-email-address" class="vf-p-label">Email mới</label>
                <input type="email"
                       id="new-email-address"
                       name="email"
                       class="vf-p-input"
                       value="{{ old('email') }}"
                       autocomplete="email"
                       placeholder="tenban@example.com"
                       required>
                @error('email', 'emailChange')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary">Gửi mã xác nhận gồm 6 số</button>
            </div>
        </form>
    @endif
</section>

{{-- 2. Đổi mật khẩu --}}
<section class="vf-p-panel" aria-labelledby="security-password-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Bảo mật</p>
            <h2 class="vf-p-heading" id="security-password-heading">Mật khẩu</h2>
        </div>
    </div>

    @if($hasPassword)
        @if(session('status') === 'password-updated')
            <div class="vf-p-alert vf-p-alert--ok" role="status">
                <i class="bi bi-check-circle" aria-hidden="true"></i>
                <span>Đã cập nhật mật khẩu mới.</span>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="vf-p-form-grid">
            @csrf @method('PUT')

            <div class="vf-p-field">
                <label for="current_password" class="vf-p-label">Mật khẩu hiện tại</label>
                <input type="password"
                       id="current_password"
                       name="current_password"
                       class="vf-p-input"
                       autocomplete="current-password"
                       required>
                @error('current_password', 'updatePassword')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-field">
                <label for="password" class="vf-p-label">Mật khẩu mới</label>
                <input type="password"
                       id="password"
                       name="password"
                       class="vf-p-input"
                       autocomplete="new-password"
                       required>
            </div>

            <div class="vf-p-field">
                <label for="password_confirmation" class="vf-p-label">Xác nhận mật khẩu mới</label>
                <input type="password"
                       id="password_confirmation"
                       name="password_confirmation"
                       class="vf-p-input"
                       autocomplete="new-password"
                       required>
                @error('password', 'updatePassword')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="vf-p-actions">
                <button type="submit" class="vf-p-btn vf-p-btn--primary">Đổi mật khẩu</button>
            </div>
        </form>
    @else
        <p class="vf-p-lead mt-0 mb-0">
            Tài khoản này đang đăng nhập qua Google và chưa thiết lập mật khẩu riêng.
        </p>
    @endif
</section>

{{-- 3. Thiết bị đang đăng nhập --}}
<section class="vf-p-panel" aria-labelledby="security-devices-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Truy cập tài khoản</p>
            <h2 class="vf-p-heading" id="security-devices-heading">Thiết bị đang đăng nhập</h2>
            <p class="vf-p-lead">Kiểm tra các trình duyệt và thiết bị đã truy cập tài khoản gần đây.</p>
        </div>
    </div>

    @if(session('status') === 'other-devices-logged-out')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã đăng xuất khỏi tất cả các thiết bị khác.</span>
        </div>
    @endif

    @if($errors->otherDevices->isNotEmpty())
        <div class="vf-p-alert vf-p-alert--danger" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span>{{ $errors->otherDevices->first() }}</span>
        </div>
    @endif

    @if(empty($devices))
        <div class="vf-p-empty mb-3">
            Chưa ghi nhận thiết bị nào khác ngoài thiết bị hiện tại.
        </div>
    @else
        <div class="vf-p-list mb-4">
            @foreach($devices as $device)
                <div class="vf-p-list-item">
                    <div class="vf-p-item-head mb-1">
                        <span class="vf-p-item-title">{{ $device['device'] }}</span>
                        @if($device['is_current'])
                            <span class="vf-p-badge vf-p-badge--ok">Thiết bị này</span>
                        @endif
                    </div>
                    <div class="vf-p-item-meta">
                        @if(!empty($device['ip_prefix']))
                            Địa chỉ mạng {{ $device['ip_prefix'] }} &middot;
                        @endif
                        Hoạt động {{ \Carbon\Carbon::createFromTimestamp($device['last_seen'])->locale('vi')->diffForHumans() }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('profile.devices.logout-others') }}" class="vf-p-form-grid">
        @csrf
        @if($hasPassword)
            <div class="vf-p-field">
                <label for="logout-others-password" class="vf-p-label">Xác nhận mật khẩu để đăng xuất nơi khác</label>
                <input type="password"
                       id="logout-others-password"
                       name="current_password"
                       class="vf-p-input"
                       placeholder="Mật khẩu hiện tại"
                       autocomplete="current-password"
                       required>
                @error('current_password', 'otherDevices')
                    <div class="vf-p-error">{{ $message }}</div>
                @enderror
            </div>
        @endif

        <div class="vf-p-actions">
            <button type="submit" class="vf-p-btn vf-p-btn--outline">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>Đăng xuất các thiết bị khác
            </button>
        </div>
    </form>
</section>
