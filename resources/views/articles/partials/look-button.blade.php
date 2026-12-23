{{-- Highlight to look up: hidden until resources/js/highlight-lookup.js is ready. --}}
@php
    $lookLabels = [
        'title' => __('Nghĩa của từ'), 'close' => __('Đóng'), 'other' => __('Nghĩa'), 'more' => __('Xem thêm nghĩa'), 'whole' => __('Cả câu'),
        'save' => __('Lưu từ'), 'saved' => __('Đã lưu'), 'save_error' => __('Chưa lưu được từ lúc này, thử lại sau.'),
        'pro_hint' => __('Lưu từ để ôn lại cần gói Pro.'), 'pro_link' => __('Xem gói Pro'),
        'loading' => __('Đang tra nghĩa…'), 'error' => __('Chưa tra được lúc này, thử lại sau ít phút.'),
        'too_fast' => __('Bạn thao tác hơi nhanh, thử lại sau ít giây nhé.'), 'not_found' => __('Từ điển chưa có từ này.'),
        'translating' => __('Đang dịch…'), 'download' => __('Tải bộ dịch'), 'downloading' => __('Đang tải bộ dịch… :percent%'),
        'download_hint' => __('Lần đầu cần tải bộ dịch về trình duyệt. Sau đó dịch được ngay.'),
        'no_translation' => __('Trình duyệt này chưa dịch được cả câu. Chrome hoặc Edge bản mới dịch được.'),
    ];
@endphp
<button type="button" class="vf-look-btn" hidden aria-pressed="false" aria-label="{{ __('Tra từ') }}"
        data-look data-look-lang="{{ $articleLang }}" data-article-id="{{ $article->id }}" data-pro="{{ $viewerIsPro ? 1 : 0 }}"
        data-look-url="{{ route('lookup.show') }}" data-save-url="{{ route('lookup.words.store') }}" data-pricing-url="{{ route('pricing') }}"
        data-i18n="{{ json_encode($lookLabels, JSON_UNESCAPED_UNICODE) }}">
    <svg viewBox="0 0 32 32" aria-hidden="true"><path class="ln" d="M7 28.5h18" stroke="#F2C94C" stroke-width="4" stroke-linecap="round"/><g class="pen"><path d="M12 3.5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2V16h-8z" fill="currentColor"/><path d="M12 16h8l-1.6 4.4h-4.8z" fill="currentColor" opacity=".55"/><path d="M13.6 20.4h4.8v3l-4.8 3z" fill="#F2C94C"/><path class="cap" d="M11.2 14.5h9.6v11a2.4 2.4 0 0 1-2.4 2.4h-4.8a2.4 2.4 0 0 1-2.4-2.4z" fill="#F2C94C"/></g></svg>
</button>
