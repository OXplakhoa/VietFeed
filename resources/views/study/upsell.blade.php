<x-app-layout>
    <x-slot name="title">{{ __('Học ngoại ngữ từ tin tức') }} — VietFeed</x-slot>

    <div class="container-xl py-5">
        <div class="mx-auto" style="max-width:38rem">
            <div class="vf-lock-card">
                <div class="vf-lock-card__eyebrow">
                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                    <span>VietFeed Pro</span>
                </div>
                <h1 class="vf-lock-card__title">{{ __('Học ngoại ngữ từ tin tức') }}</h1>
                <p class="vf-lock-card__desc mb-2">
                    {{ __('Chế độ Học bài dành cho thành viên VietFeed Pro.') }}
                </p>
                <p class="vf-lock-card__desc">
                    {{ __('Lưu toàn văn bài báo tiếng Nhật và tiếng Anh vào không gian đọc sạch sẽ để luyện đọc mỗi ngày.') }}
                </p>
                <div class="vf-lock-card__actions">
                    <form method="POST" action="{{ route('billing.checkout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn-accent vf-press">
                            {{ __('Nâng cấp lên Pro') }}
                        </button>
                    </form>
                    <a href="{{ route('pricing') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                        {{ __('Xem bảng giá') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
