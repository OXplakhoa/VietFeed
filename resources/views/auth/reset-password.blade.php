<x-guest-layout :title="__('Đặt lại mật khẩu')">
    <h1 class="auth-title">{{ __('Nhập mã đặt lại') }}</h1>
    <p class="auth-subtitle mb-4">
        {!! __('Nhập mã 6 số được gửi tới :email và tạo mật khẩu mới. Mã có hiệu lực trong :minutes phút.', ['email' => '<strong>' . e($email) . '</strong>', 'minutes' => $minutes]) !!}
    </p>

    @if (session('status'))
        <div class="alert alert-success mb-3" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="email" value="{{ $email }}" autocomplete="username">

        <div class="mb-3">
            <label for="code" class="form-label">{{ __('Mã 6 số') }}</label>
            <input id="code" type="text" name="code" value=""
                   class="form-control form-control-lg text-center @error('code') is-invalid @enderror"
                   style="letter-spacing: 0.5em; font-variant-numeric: tabular-nums;"
                   inputmode="numeric" autocomplete="one-time-code"
                   placeholder="••••••" required autofocus
                   aria-describedby="code-help">
            @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div id="code-help" class="form-text">{{ __('Kiểm tra cả hộp thư rác nếu chưa thấy email.') }}</div>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">{{ __('Mật khẩu mới') }}</label>
            <div class="pw-wrap">
                <input id="password" type="password" name="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="{{ __('Tối thiểu 8 ký tự') }}" required autocomplete="new-password">
                <button type="button" class="pw-toggle" tabindex="-1" aria-label="{{ __('Hiện/ẩn mật khẩu') }}">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">{{ __('Xác nhận mật khẩu mới') }}</label>
            <div class="pw-wrap">
                <input id="password_confirmation" type="password" name="password_confirmation"
                       class="form-control" placeholder="{{ __('Nhập lại mật khẩu') }}"
                       required autocomplete="new-password">
                <button type="button" class="pw-toggle" tabindex="-1" aria-label="{{ __('Hiện/ẩn mật khẩu') }}">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn btn-accent w-100">{{ __('Đặt lại mật khẩu') }}</button>
    </form>

    <form method="POST" action="{{ route('password.email') }}" class="text-center mt-3">
        @csrf
        <input type="hidden" name="email" value="{{ $email }}">
        <span style="color: var(--text-muted); font-size: 0.875rem;">{{ __('Chưa nhận được mã?') }}</span>
        <button type="submit" id="resend-code" class="btn btn-link auth-link p-0 ms-1 align-baseline"
                data-cooldown="{{ $cooldown }}" @disabled($cooldown > 0)>{{ __('Gửi lại mã') }}</button>
        <span id="resend-timer" style="color: var(--text-muted); font-size: 0.875rem;"></span>
    </form>

    <hr class="auth-divider my-4">

    <p class="text-center mb-0" style="color: var(--text-muted); font-size: 0.875rem;">
        {{ __('Sai email?') }}
        <a href="{{ route('password.request') }}" class="auth-link ms-1">{{ __('Nhập email khác') }}</a>
        <span class="mx-1">·</span>
        <a href="{{ route('login') }}" class="auth-link">{{ __('Đăng nhập') }}</a>
    </p>

    <script>
        (() => {
            const code = document.getElementById('code');
            // Keep only digits so pasted "123 456" or "Mã: 123456" still fits.
            code.addEventListener('input', () => {
                const digits = code.value.replace(/\D/g, '').slice(0, 6);
                if (code.value !== digits) code.value = digits;
            });

            const resend = document.getElementById('resend-code');
            const timer = document.getElementById('resend-timer');
            const timerTemplate = @json(__('(sau :seconds giây)'));
            let left = parseInt(resend.dataset.cooldown, 10) || 0;
            const tick = () => {
                if (left <= 0) {
                    resend.disabled = false;
                    timer.textContent = '';
                    return;
                }
                resend.disabled = true;
                timer.textContent = timerTemplate.replace(':seconds', left);
                left -= 1;
                setTimeout(tick, 1000);
            };
            tick();
        })();
    </script>
</x-guest-layout>
