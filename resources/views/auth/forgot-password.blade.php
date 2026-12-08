<x-guest-layout :title="__('Quên mật khẩu')">
    <h1 class="auth-title">{{ __('Quên mật khẩu?') }}</h1>
    <p class="auth-subtitle mb-4">{{ __('Nhập email của bạn — chúng tôi sẽ gửi mã 6 số để đặt lại mật khẩu.') }}</p>

    @if (session('status'))
        <div class="alert alert-success mb-3">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label">{{ __('Email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email', session('password_reset.email')) }}"
                   class="form-control @error('email') is-invalid @enderror"
                   placeholder="you@example.com" required autofocus autocomplete="email">
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-accent w-100">{{ __('Gửi mã đặt lại') }}</button>

        <hr class="auth-divider my-4">

        <p class="text-center mb-0" style="color: var(--text-muted); font-size: 0.875rem;">
            {{ __('Nhớ ra mật khẩu rồi?') }}
            <a href="{{ route('login') }}" class="auth-link ms-1">{{ __('Đăng nhập') }}</a>
        </p>
    </form>
</x-guest-layout>
