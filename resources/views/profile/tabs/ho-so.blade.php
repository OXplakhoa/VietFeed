{{-- Tab: Hồ sơ --}}
<section class="vf-p-panel" aria-labelledby="profile-info-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Thông tin cá nhân</p>
            <h2 class="vf-p-heading" id="profile-info-heading">Hồ sơ hiển thị</h2>
            <p class="vf-p-lead">Tên hiển thị xuất hiện cạnh các bình luận của bạn trên VietFeed.</p>
        </div>
    </div>

    @if(session('status') === 'profile-updated')
        <div class="vf-p-alert vf-p-alert--ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span>Đã cập nhật thông tin hồ sơ.</span>
        </div>
    @endif

    <div class="vf-p-avatar-row">
        <div class="vf-p-monogram vf-p-monogram--lg" aria-hidden="true">
            {{ $initials }}
            @if($isPro)
                <span class="vf-p-monogram__pro"></span>
            @endif
        </div>
        <div class="min-w-0">
            <div class="vf-p-subheading mb-1">Ảnh đại diện chữ cái đầu</div>
            <p class="vf-p-hint mb-0">
                Biểu tượng được tạo tự động từ tên hiển thị của bạn trên toàn bộ VietFeed.
            </p>
        </div>
    </div>

    <form method="POST" action="{{ route('profile.update') }}" class="vf-p-form-grid">
        @csrf @method('PATCH')
        <input type="hidden" name="_tab" value="ho-so">

        <div class="vf-p-field">
            <label for="name" class="vf-p-label">Tên hiển thị</label>
            <input type="text"
                   id="name"
                   name="name"
                   class="vf-p-input"
                   value="{{ old('name', $user->name) }}"
                   autocomplete="name"
                   required>
            @error('name')
                <div class="vf-p-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="vf-p-field">
            <span class="vf-p-label">Địa chỉ email</span>
            <div class="vf-p-kv">
                <span class="vf-p-kv__val">{{ $user->email }}</span>
                @if($user->hasVerifiedEmail())
                    <span class="vf-p-badge vf-p-badge--ok">Đã xác minh</span>
                @else
                    <span class="vf-p-badge vf-p-badge--warn">Chưa xác minh</span>
                @endif
            </div>
            <span class="vf-p-hint">
                Muốn đổi sang địa chỉ khác?
                <a href="{{ route('profile.edit', ['tab' => 'bao-mat']) }}" class="vf-p-link" style="min-height:auto">
                    Đổi tại mục Tài khoản &amp; bảo mật
                </a>
            </span>
        </div>

        <div class="vf-p-actions">
            <button type="submit" class="vf-p-btn vf-p-btn--primary">Lưu thay đổi</button>
        </div>
    </form>
</section>
