{{-- Tab: Vùng nguy hiểm --}}
<section class="vf-p-panel vf-p-panel--danger" aria-labelledby="danger-zone-heading">
    <div class="vf-p-panel__head">
        <div>
            <p class="vf-p-eyebrow">Thao tác nhạy cảm</p>
            <h2 class="vf-p-heading" id="danger-zone-heading">Xóa tài khoản</h2>
        </div>
    </div>

    <p class="vf-p-lead mt-0 mb-3">
        Trước khi tiếp tục, hãy lưu ý những ảnh hưởng sau:
    </p>

    <ul class="vf-p-consequences">
        <li>Tài khoản sẽ bị khóa ngay lập tức và đăng xuất khỏi tất cả thiết bị.</li>
        <li>Dữ liệu cá nhân sẽ được xóa vĩnh viễn sau {{ $recoveryDays }} ngày; trong thời gian chờ, bạn có thể đăng nhập lại bất cứ lúc nào để khôi phục.</li>
        <li>Nếu đang dùng VietFeed Pro, gói sẽ bị hủy ngay lập tức và không tự kích hoạt lại khi khôi phục tài khoản.</li>
        @if($user->isAdmin())
            <li>Tài khoản quản trị viên cần được gỡ quyền quản trị trước khi thực hiện xóa.</li>
        @endif
    </ul>

    <div class="vf-p-actions">
        <button type="button"
                class="vf-p-btn vf-p-btn--danger"
                data-bs-toggle="modal"
                data-bs-target="#deleteModal">
            <i class="bi bi-trash" aria-hidden="true"></i>Xóa tài khoản
        </button>
    </div>
</section>
