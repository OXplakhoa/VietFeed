<x-app-layout>
    <x-slot name="title">{{ __('Nhận bài để học') }} — VietFeed</x-slot>

    <div class="container-xl py-4">
        <div class="mx-auto" style="max-width:46rem">
            <div id="study-capture"
                 data-store-url="{{ route('study.capture.store') }}"
                 data-label-paragraphs="{{ __(':n đoạn văn') }}"
                 data-label-saving="{{ __('Đang lưu…') }}"
                 data-label-save="{{ __('Lưu để học') }}"
                 data-label-empty="{{ __('Không tìm thấy nội dung phù hợp từ trang vừa mở.') }}"
                 data-label-error="{{ __('Không thể lưu bài học lúc này. Vui lòng thử lại.') }}">

                <div class="vf-study-card p-4 text-center" data-capture-waiting>
                    <div class="spinner-border spinner-border-sm mb-3" role="status" aria-hidden="true"></div>
                    <p class="mb-0">{{ __('Đang chờ nội dung từ trang bài viết…') }}</p>
                </div>

                <div class="vf-study-card p-4 text-center" data-capture-no-opener hidden>
                    <p class="mb-3">{{ __('Trang này dùng để nhận bài từ nút “Gửi về VietFeed” trên thanh dấu trang.') }}</p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <a href="{{ route('study.index') }}" class="btn-accent vf-press" style="text-decoration:none">
                            {{ __('Bài đang học') }}
                        </a>
                        <a href="{{ route('study.paste') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                            {{ __('Dán bài') }}
                        </a>
                    </div>
                </div>

                <div class="vf-study-card p-4" data-capture-preview hidden>
                    <p class="mb-1" style="font-size:.85rem;color:var(--text-muted)">{{ __('Xem trước trước khi lưu') }}</p>
                    <h1 class="h4 mb-2" data-capture-title></h1>
                    <div class="vf-meta d-flex flex-wrap gap-2 mb-3" style="font-size:.85rem;color:var(--text-muted)">
                        <span data-capture-host></span>
                        <span data-capture-count></span>
                    </div>

                    <div class="mb-4 ps-3 border-start" style="color:var(--text-muted)" data-capture-excerpt></div>

                    <p class="mb-3" style="font-size:.85rem;color:var(--text-muted)">
                        {{ __('Chưa lưu vào tài khoản của bạn cho đến khi bạn bấm “Lưu để học”.') }}
                    </p>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="btn-accent vf-press" data-capture-save>
                            {{ __('Lưu để học') }}
                        </button>
                        <a href="{{ route('study.index') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                            {{ __('Hủy') }}
                        </a>
                    </div>
                    {{-- Under the buttons, so that an error never moves the button the reader is about to press again. --}}
                    <div class="alert alert-danger py-2 px-3 mb-0 mt-3" role="alert" data-capture-error hidden></div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
