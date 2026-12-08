<x-guest-layout :title="__('Xác nhận mật khẩu')">
    <h1 class="auth-title">{{ __('Xác nhận danh tính') }}</h1>
    <p class="auth-subtitle mb-4">{{ __('Đây là khu vực bảo mật. Vui lòng xác nhận mật khẩu trước khi tiếp tục.') }}</p>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div class="mb-4">
            <label for="password" class="form-label">{{ __('Mật khẩu') }}</label>
            <div class="pw-wrap">
                <input id="password" type="password" name="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="••••••••" required autocomplete="current-password">
                <button type="button" class="pw-toggle" tabindex="-1" aria-label="{{ __('Hiện/ẩn mật khẩu') }}">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-accent w-100">{{ __('Xác nhận') }}</button>
    </form>
</x-guest-layout>
