{{-- Six front pages: an opened hand on a wide screen, a pile to throw through on a phone. Motion: resources/js/newsstand-fan.js. --}}
@php
    // English opens to the left and Japanese to the right, so every nameplate stays in sight.
    [$ja, $en] = collect($papers)->partition(fn (array $paper): bool => $paper['lang'] === 'ja');
    $spread = $en->reverse()->concat($ja)->values();
    $standData = [
        'papers' => array_map(fn (array $paper): array => [...$paper, 'articles' => array_map(fn (array $a): array => [
            'id' => $a['id'], 'title' => $a['title'], 'url' => $a['url'],
            'meta' => implode(' · ', array_filter([$a['category'] ? __($a['category']) : null, $a['date'], $a['minutes'] ? __(':n phút đọc', ['n' => $a['minutes']]) : null])),
        ], $paper['articles'])], $papers),
        'urls' => ['look' => route('lookup.show'), 'word' => route('lookup.words.store'), 'clip' => route('study.clippings.store')],
        'keep' => \App\Study\Keep::for(auth()->user()),
        't' => [
            'open_on' => __('Mở bài trên :paper'), 'open' => __('Mở bài'), 'close' => __('Đóng'), 'lens' => __('Kính VietFeed'),
            'field' => __('Từ hoặc câu'), 'drop' => __('Kéo từ hoặc câu vào đây'), 'paste_here' => __('Dán từ hoặc câu vào đây'),
            'paste' => __('Dán'), 'paste_hint' => __('Nhấn giữ hoặc Ctrl+V để dán'),
            'save' => __('Lưu từ'), 'saved' => __('Đã lưu'), 'cut' => __('Cắt vào sổ'), 'was_cut' => __('Đã cắt vào sổ'), 'undo' => __('Bỏ'), 'back' => __('Quay lại'),
            'mark' => __('Tô'), 'underline' => __('Gạch chân'), 'clean' => __('Xóa nét'),
            'loading' => __('Đang tra nghĩa…'), 'not_found' => __('Từ điển chưa có từ này.'), 'error' => __('Chưa tra được lúc này, thử lại sau ít phút.'),
            'save_error' => __('Chưa lưu được, thử lại sau.'), 'too_long' => __('Câu này dài quá, thử đoạn ngắn hơn nhé.'),
        ],
    ];
@endphp
<section class="hoc-stand" aria-label="{{ __('Sạp báo') }}">
    <div class="hoc-fan" id="hoc-fan">
        <div class="hoc-stage">
            @foreach($spread as $paper)
                <button type="button" class="hoc-sheet" data-paper="{{ $paper['key'] }}" aria-label="{{ $paper['name'] }}" lang="{{ $paper['lang'] }}">
                    <span class="hoc-lift"></span>
                    @include('study.partials.front-page')
                </button>
            @endforeach
        </div>
    </div>
    <p class="hoc-nth" aria-live="polite"></p>
</section>

<dialog class="hoc-paper" id="hoc-paper" aria-label="{{ __('Chọn bài báo') }}">
    <div class="hoc-top">
        <div class="hoc-seg" role="group" aria-label="{{ __('Ngôn ngữ') }}">
            @foreach(['ja' => __('Tiếng Nhật'), 'en' => __('Tiếng Anh')] as $lang => $label)
                @if(${$lang}->isNotEmpty())<button type="button" data-lang="{{ $lang }}">{{ $label }}</button>@endif
            @endforeach
        </div>
        <button type="button" class="hoc-x" data-close aria-label="{{ __('Đóng') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="hoc-tabs"></div>
    <div class="hoc-name"></div>
    <ul class="hoc-rows"></ul>
    <div class="hoc-go" hidden><a class="hoc-btn is-main" target="_blank" rel="noopener"></a></div>
</dialog>
<div class="hoc-panel" id="hoc-panel" role="dialog" aria-label="{{ __('Kính VietFeed') }}" tabindex="-1" hidden></div>
<script type="application/json" id="hoc-data">{!! json_encode($standData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
