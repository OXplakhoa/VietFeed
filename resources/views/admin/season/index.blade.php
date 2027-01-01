<x-admin-layout>
    <x-slot name="title">Giao diện mùa — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Giao diện mùa</h1><p>Chọn diện mạo của trang báo cho mọi độc giả.</p></header>

    <form method="POST" action="{{ route('admin.season.update') }}" class="ad-form ad-plain">
        @csrf @method('PUT')
        <fieldset><legend>Trang báo đang dùng: {{ \App\Content\SiteSeason::LABELS[$saved] }}</legend>
            <div class="ad-opts">
            @foreach(\App\Content\SiteSeason::LABELS as $value => $label)
                <label><input type="radio" name="season" value="{{ $value }}" @checked($saved === $value)><span>{{ $label }}</span></label>
            @endforeach
            </div>
        </fieldset>
        <div class="ad-row">
            <button class="ad-btn ad-go">Lưu</button>
            <a class="ad-txt" href="{{ route('home', ['season' => \App\Content\SiteSeason::TET]) }}" target="_blank" rel="noopener">Xem thử Tết</a>
        </div>
        <p class="ad-small mb-0">Xem thử mở ở thẻ mới và chỉ mình bạn thấy. Gặp tin buồn, mở Sửa bài viết để tắt trang trí riêng cho bài đó.</p>
    </form>
</x-admin-layout>
