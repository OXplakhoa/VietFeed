<x-app-layout>
    <x-slot name="title">{{ __('Quyền riêng tư — VietFeed') }}</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="__('Quyền riêng tư — VietFeed')" :url="\App\Support\ShareMeta::url('privacy')"
            :description="__('VietFeed chỉ lưu những thông tin thực sự cần thiết cho tài khoản và việc đọc báo của bạn.')" />
    </x-slot>

    @if (app()->getLocale() === 'en')
        @include('legal.en.privacy')
    @elseif (app()->getLocale() === 'ja')
        @include('legal.ja.privacy')
    @else
        <div class="container-xl">
            <div class="vf-prose-layout">
                <article class="vf-prose">
                    <h1>Quyền riêng tư</h1>
                    <p class="vf-prose__lead">VietFeed chỉ lưu những thông tin thực sự cần thiết để vận hành tài khoản và trải nghiệm đọc báo của bạn.</p>

                    <h2 id="thong-tin-luu">1. Thông tin chúng tôi lưu khi bạn có tài khoản</h2>
                    <p>Khi bạn đăng ký và sử dụng tài khoản VietFeed, chúng tôi lưu: địa chỉ email, tên hiển thị, danh sách bài viết đã lưu, các bình luận bạn đăng, những chuyên mục bạn chọn quan tâm, cùng trạng thái lượt đọc và gói Pro của bạn. Nếu bạn chỉ ghé đọc mà không đăng nhập, VietFeed không yêu cầu thông tin cá nhân nào.</p>

                    <h2 id="lich-su-doc">2. Lịch sử đọc</h2>
                    <p>Khi bạn đăng nhập và bật tính năng này, VietFeed chỉ ghi lại bài viết bạn đã mở và thời điểm đọc bài đó. Chúng tôi không ghi lịch sử đọc khi bạn đọc báo mà chưa đăng nhập. Thông tin này chỉ phục vụ trải nghiệm của riêng bạn: hiển thị mục Đọc gần đây, tính chuỗi đọc, lập tổng kết năm đọc báo và gợi ý những bài viết phù hợp với sở thích của bạn.</p>
                    <p>Bạn có thể tạm tắt việc ghi nhận bài mới hoặc xóa toàn bộ lịch sử đọc bất kỳ lúc nào trong phần <strong>Hồ sơ › Sở thích</strong>. Khi bạn tạm tắt, VietFeed ngừng ghi thêm bài mới mà không xóa lịch sử đã lưu trước đó. Khi tài khoản VietFeed của bạn bị xóa, toàn bộ lịch sử đọc gắn với tài khoản cũng sẽ được xóa bỏ.</p>

                    <h2 id="ben-thu-ba">3. Email và thanh toán qua bên thứ ba</h2>
                    <p>Các thư xác minh tài khoản, đặt lại mật khẩu và thông báo tài khoản được gửi qua dịch vụ gửi thư Brevo — chúng tôi chỉ chuyển địa chỉ email và nội dung thư cần gửi. Khi bạn nâng cấp lên gói Pro, toàn bộ quy trình thanh toán do Stripe xử lý trực tiếp; số thẻ ngân hàng của bạn không bao giờ đi qua hay lưu trên máy chủ của VietFeed.</p>

                    <h2 id="quyen-kiem-soat">4. Quyền kiểm soát và xóa tài khoản</h2>
                    <p>Bạn có thể xem, cập nhật thông tin cá nhân hoặc chọn xóa tài khoản ngay tại trang Hồ sơ (sau khi đăng nhập). Khi tài khoản bị xóa, thông tin cá nhân gắn với tài khoản đó sẽ được gỡ bỏ theo quy trình xóa tài khoản của VietFeed.</p>

                    <h2 id="lien-he">5. Liên hệ</h2>
                    <p>VietFeed là dự án mã nguồn mở phát hành theo giấy phép MIT. Nếu có câu hỏi về dữ liệu cá nhân hoặc quyền riêng tư, bạn có thể gửi phản hồi trực tiếp qua trang <a href="https://github.com/OXplakhoa/VietFeed" target="_blank" rel="noopener noreferrer">GitHub</a> của dự án.</p>
                </article>

                <aside class="vf-prose-toc" aria-label="Mục lục">
                    <p class="vf-prose-toc__title">Mục lục</p>
                    <ol class="vf-prose-toc__list">
                        <li><a href="#thong-tin-luu">1. Thông tin chúng tôi lưu khi bạn có tài khoản</a></li>
                        <li><a href="#lich-su-doc">2. Lịch sử đọc</a></li>
                        <li><a href="#ben-thu-ba">3. Email và thanh toán qua bên thứ ba</a></li>
                        <li><a href="#quyen-kiem-soat">4. Quyền kiểm soát và xóa tài khoản</a></li>
                        <li><a href="#lien-he">5. Liên hệ</a></li>
                    </ol>
                </aside>
            </div>
        </div>
    @endif
</x-app-layout>
