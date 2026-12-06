<x-app-layout>
    <x-slot name="title">Hồ sơ — VietFeed</x-slot>

    <div class="container py-4" style="max-width:720px">
        <div class="section-header mb-4">
            <h2>Hồ sơ của bạn</h2>
        </div>

        {{-- Profile Info --}}
        <div class="mb-4 p-4" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
            <h5 class="serif mb-3" style="color:var(--text)">Thông tin tài khoản</h5>
            <form method="POST" action="{{ route('profile.update') }}">
                @csrf @method('PATCH')
                <div class="mb-3">
                    <label for="name" class="vf-label">Tên hiển thị</label>
                    <input type="text" id="name" name="name"
                           class="vf-form-control" value="{{ old('name', $user->name) }}" required>
                </div>
                <div class="mb-3">
                    <label for="email" class="vf-label">Email</label>
                    <input type="email" id="email" name="email"
                           class="vf-form-control" value="{{ old('email', $user->email) }}" required>
                    @if($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !$user->hasVerifiedEmail())
                    <div style="font-size:.8rem;color:var(--accent);margin-top:.35rem">
                        Email chưa xác minh. Bạn có thể gửi lại liên kết xác minh ở khung bên dưới.
                    </div>
                    @endif
                </div>
                <button type="submit" class="btn-accent">Lưu thay đổi</button>
                @if(session('status') === 'profile-updated')
                <span style="font-size:.8rem;color:#22c55e;margin-left:1rem">Đã cập nhật!</span>
                @endif
            </form>
        </div>

        @if($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !$user->hasVerifiedEmail())
        {{-- Email Verification --}}
        <div class="mb-4 p-4 position-relative overflow-hidden" style="background:linear-gradient(135deg, rgba(230,57,70,.10), var(--surface));border:1px solid rgba(230,57,70,.28);border-radius:14px">
            <div style="position:absolute;right:-18px;bottom:-48px;font-family:'Playfair Display',serif;font-size:6rem;color:rgba(230,57,70,.07);line-height:1;pointer-events:none">MAIL</div>
            <div class="d-flex align-items-start gap-3 position-relative" style="z-index:1">
                <div style="width:44px;height:44px;border-radius:14px;background:rgba(230,57,70,.12);border:1px solid rgba(230,57,70,.25);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--accent)">
                    <i class="bi bi-envelope-check" style="font-size:1.25rem"></i>
                </div>
                <div class="flex-fill">
                    <h5 class="serif mb-1" style="color:var(--text)">Xác minh email để mở đủ quyền</h5>
                    <p class="mb-3" style="font-size:.88rem;color:var(--text-muted);line-height:1.65">
                        Xác minh <strong style="color:var(--text)">{{ $user->email }}</strong> để bình luận, lưu trải nghiệm cá nhân và nhận 15 lượt đọc mỗi 5 giờ.
                    </p>

                    @if(session('status') === 'verification-link-sent')
                    <div class="mb-3" style="font-size:.84rem;color:#22c55e;background:rgba(34,197,94,.10);border:1px solid rgba(34,197,94,.24);border-radius:10px;padding:.55rem .7rem">
                        <i class="bi bi-check-circle me-1"></i>Đã gửi email xác minh. Hãy kiểm tra Mailpit/hộp thư của bạn.
                    </div>
                    @endif

                    <form action="{{ route('verification.send') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="btn-accent">
                            <i class="bi bi-send me-1"></i>Gửi email xác minh
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @endif

        {{-- Change Password --}}
        <div class="mb-4 p-4" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
            <h5 class="serif mb-3" style="color:var(--text)">Đổi mật khẩu</h5>
            <form method="POST" action="{{ route('password.update') }}">
                @csrf @method('PUT')
                <div class="mb-3">
                    <label for="current_password" class="vf-label">Mật khẩu hiện tại</label>
                    <input type="password" id="current_password" name="current_password" class="vf-form-control">
                    @error('current_password', 'updatePassword')
                    <div style="font-size:.8rem;color:var(--accent);margin-top:.3rem">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-3">
                    <label for="password" class="vf-label">Mật khẩu mới</label>
                    <input type="password" id="password" name="password" class="vf-form-control">
                </div>
                <div class="mb-3">
                    <label for="password_confirmation" class="vf-label">Xác nhận mật khẩu mới</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="vf-form-control">
                    @error('password', 'updatePassword')
                    <div style="font-size:.8rem;color:var(--accent);margin-top:.3rem">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="btn-accent">Đổi mật khẩu</button>
                @if(session('status') === 'password-updated')
                <span style="font-size:.8rem;color:#22c55e;margin-left:1rem">Đã cập nhật!</span>
                @endif
            </form>
        </div>

        {{-- Reading Pass --}}
        <div class="mb-4 p-4" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
            <h5 class="serif mb-1" style="color:var(--text)">Gói đọc VietFeed</h5>
            <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                Xem số lượt mở bài còn lại, trạng thái Pro và thanh toán Stripe.
                @if($user->isPro())
                <span class="vf-pro-badge vf-pro-badge--inline"><i class="bi bi-gem"></i> PRO</span>
                @endif
            </p>
            <a href="{{ route('profile.reading-pass') }}" class="btn-outline-accent" style="text-decoration:none">
                <i class="bi bi-ticket-perforated me-1"></i>Xem Gói đọc
            </a>
        </div>

        {{-- Favourite Categories --}}
        <div class="mb-4 p-4" style="background:var(--surface);border:1px solid var(--border);border-radius:12px">
            <h5 class="serif mb-1" style="color:var(--text)">Chủ đề yêu thích</h5>
            <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                Feed trang chủ sẽ ưu tiên hiển thị bài viết từ các chủ đề này.
            </p>
            <a href="{{ route('onboarding.interests') }}" class="btn-outline-accent" style="text-decoration:none">
                <i class="bi bi-sliders me-1"></i>Chỉnh sửa sở thích
            </a>
        </div>

        {{-- Sanctions --}}
        @include('profile._sanctions')

        {{-- Delete Account --}}
        <div class="p-4" style="background:var(--surface);border:1px solid rgba(230,57,70,.25);border-radius:12px">
            <h5 class="serif mb-2" style="color:var(--accent)">Xóa tài khoản</h5>
            <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                Tài khoản sẽ bị khóa ngay và dữ liệu bị xóa vĩnh viễn sau {{ \App\Accounts\AccountLifecycle::recoveryDays() }} ngày. Trong thời gian này bạn có thể đăng nhập lại để khôi phục tài khoản. Gói Pro (nếu có) sẽ bị hủy ngay và không được kích hoạt lại khi khôi phục.
                Quản trị viên cần gỡ quyền quản trị trước khi xóa.
            </p>
            <button type="button" class="btn btn-sm"
                    style="background:rgba(230,57,70,.1);color:var(--accent);border:1px solid rgba(230,57,70,.3);border-radius:8px"
                    data-bs-toggle="modal" data-bs-target="#deleteModal">
                <i class="bi bi-trash me-1"></i>Xóa tài khoản
            </button>
        </div>
    </div>

    {{-- Delete Confirmation Modal --}}
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background:var(--surface);border:1px solid var(--border);border-radius:14px">
                <div class="modal-header" style="border-bottom:1px solid var(--border)">
                    <h5 class="modal-title serif" style="color:var(--text)">Xác nhận xóa tài khoản</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="{{ route('profile.destroy') }}">
                    @csrf @method('DELETE')
                    <div class="modal-body">
                        <p style="color:var(--text-muted);font-size:.9rem;margin-bottom:1rem">
                            Tài khoản sẽ bị khóa ngay và có thể khôi phục trong {{ \App\Accounts\AccountLifecycle::recoveryDays() }} ngày. Vui lòng nhập mật khẩu để xác nhận.
                        </p>
                        <input type="password" name="password" class="vf-form-control"
                               placeholder="Mật khẩu hiện tại" required>
                        @error('password', 'userDeletion')
                        <div style="font-size:.8rem;color:var(--accent);margin-top:.3rem">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border)">
                        <button type="button" class="btn-outline-accent" data-bs-dismiss="modal" style="text-decoration:none">Hủy</button>
                        <button type="submit"
                                style="background:var(--accent);color:#fff;border:none;border-radius:8px;padding:.5rem 1.2rem;font-size:.875rem">
                            Xóa tài khoản
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @if($errors->userDeletion->isNotEmpty())
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).show();
        });
    </script>
    @endpush
    @endif
</x-app-layout>
