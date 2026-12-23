<x-app-layout>
    <x-slot name="title">{{ __('Điều khoản sử dụng — VietFeed') }}</x-slot>
    <x-slot name="meta">
        <x-share-meta :title="__('Điều khoản sử dụng — VietFeed')" :url="\App\Support\ShareMeta::url('terms')"
            :description="__('Những nguyên tắc ngắn gọn khi đọc tin và dùng tài khoản trên VietFeed.')" />
    </x-slot>

    @if (app()->getLocale() === 'en')
        @include('legal.en.terms')
    @elseif (app()->getLocale() === 'ja')
        @include('legal.ja.terms')
    @else
        <div class="container-xl">
            <div class="vf-prose-layout">
                <article class="vf-prose">
                    <h1>Điều khoản sử dụng</h1>
                    <p class="vf-prose__lead">Những nguyên tắc ngắn gọn và minh bạch khi bạn đọc tin và sử dụng tài khoản trên VietFeed.</p>

                    <h2 id="ban-quyen">1. Bản quyền nội dung thuộc về các tờ báo gốc</h2>
                    <p>VietFeed tổng hợp tiêu đề, ảnh đại diện và đoạn tóm tắt ngắn từ các tờ báo điện tử để giúp bạn theo dõi tin tức thuận tiện hơn. Toàn bộ bản quyền bài viết thuộc về cơ quan báo chí gốc. Mỗi bài trên VietFeed đều có liên kết trực tiếp đưa bạn tới bài viết đầy đủ tại trang của tờ báo phát hành.</p>

                    <h2 id="tai-khoan">2. Tài khoản và bình luận</h2>
                    <p>Bạn có thể đọc tin mà không cần đăng nhập. Khi tạo tài khoản để lưu bài, chọn chuyên mục quan tâm hoặc tham gia bình luận, vui lòng dùng thông tin trung thực và giữ thảo luận văn minh, tôn trọng người khác. VietFeed có quyền ẩn bình luận vi phạm pháp luật, xúc phạm cá nhân hoặc gây nhiễu, cũng như hạn chế tài khoản tái phạm.</p>

                    <h2 id="goi-pro">3. Gói VietFeed Pro và thanh toán</h2>
                    <p>Gói Pro mang lại quyền đọc không giới hạn lượt mở bài và xem phần tóm tắt so sánh giữa các tờ báo. Mọi giao dịch thanh toán được xử lý trực tiếp bởi Stripe; VietFeed không tiếp nhận hay lưu số thẻ của bạn. Bạn có thể quản lý hoặc hủy gia hạn gói Pro bất cứ lúc nào từ trang hồ sơ cá nhân.</p>

                    <h2 id="thay-doi">4. Thay đổi và chấm dứt sử dụng</h2>
                    <p>Bạn có thể xóa tài khoản của mình bất cứ lúc nào ngay trong trang Hồ sơ. VietFeed có thể cập nhật điều khoản này khi bổ sung tính năng mới và sẽ đăng bản mới nhất tại trang này.</p>
                </article>

                <aside class="vf-prose-toc" aria-label="Mục lục">
                    <p class="vf-prose-toc__title">Mục lục</p>
                    <ol class="vf-prose-toc__list">
                        <li><a href="#ban-quyen">1. Bản quyền nội dung thuộc về các tờ báo gốc</a></li>
                        <li><a href="#tai-khoan">2. Tài khoản và bình luận</a></li>
                        <li><a href="#goi-pro">3. Gói VietFeed Pro và thanh toán</a></li>
                        <li><a href="#thay-doi">4. Thay đổi và chấm dứt sử dụng</a></li>
                    </ol>
                </aside>
            </div>
        </div>
    @endif
</x-app-layout>
