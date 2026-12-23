<x-app-layout>
    <x-slot name="title">{{ $item->title }} — VietFeed</x-slot>

    @php
        $isJapanese = $item->lang === 'ja';
        $sourceHost = $item->sourceHost();
        $savedWords = $studyWords ?? collect();
        $lookupLabels = [
            'title' => __('Tra nghĩa'),
            'close' => __('Đóng'),
            'loading' => __('Đang tra nghĩa…'),
            'too_long' => __('Chọn đoạn ngắn hơn (tối đa 400 ký tự).'),
            'save' => __('Lưu từ'),
            'saving' => __('Đang lưu…'),
            'saved' => __('Đã lưu'),
            'estimate' => __('Ước lượng: :level'),
            'grammar' => __('Ngữ pháp'),
            'error' => __('Chưa tra được lúc này, thử lại sau ít phút.'),
            'save_error' => __('Chưa lưu được từ lúc này, thử lại sau.'),
            'translate_source' => __('Dịch ngay trên trình duyệt của bạn.'),
            'translate_download' => __('Tải bộ dịch'),
            'translate_download_hint' => __('Lần đầu cần tải bộ dịch về trình duyệt. Sau đó dịch được ngay.'),
            'translate_downloading' => __('Đang tải bộ dịch… :percent%'),
            'translate_unsupported' => __('Chưa dịch được đoạn này trên trình duyệt của bạn. Hãy dùng Chrome hoặc Edge bản mới, hoặc chọn từng từ để tra.'),
            'source' => __('Nguồn: :source'),
            'pick_meaning' => __('Chạm vào nghĩa bạn muốn lưu.'),
            'english_only' => __('Từ này chưa có nghĩa tiếng Việt.'),
        ];
    @endphp

    <div class="container-xl py-4">
        <div class="mx-auto" style="max-width:46rem">
            <div class="mb-3">
                <a href="{{ route('study.index') }}" class="text-decoration-none" style="color:var(--text-muted);font-size:.9rem">
                    &larr; {{ __('Bài đang học') }}
                </a>
            </div>

            <article>
                <header class="pb-3 mb-4 border-bottom">
                    <h1 class="vf-article-title mb-3" lang="{{ $item->lang }}">{{ $item->title }}</h1>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="vf-meta d-flex flex-wrap align-items-center gap-2" style="font-size:.88rem;color:var(--text-muted)">
                            @if($sourceHost)
                                <span class="vf-pub">{{ $sourceHost }}</span>
                                <span aria-hidden="true">&middot;</span>
                            @endif
                            <span>{{ $item->originLabel() }}</span>
                            @if($item->source_url)
                                <span aria-hidden="true">&middot;</span>
                                <a href="{{ $item->source_url }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                                    {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                </a>
                            @endif
                        </div>

                        <form method="POST" action="{{ route('study.destroy', $item) }}" class="m-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                <span>{{ __('Xóa') }}</span>
                            </button>
                        </form>
                    </div>
                </header>

                @if($item->status === \App\Models\StudyItem::STATUS_FETCHING)
                    <div class="vf-study-card p-4 text-center" data-study-fetching data-poll-url="{{ route('study.show', $item) }}">
                        <div class="spinner-border spinner-border-sm mb-3" role="status" aria-hidden="true"></div>
                        <p class="mb-1 fw-medium">{{ __('Đang lấy nội dung bài viết…') }}</p>
                        <p class="mb-3" style="font-size:.9rem;color:var(--text-muted)">
                            {{ __('Trang sẽ tự làm mới ngay khi sẵn sàng.') }}
                        </p>
                        <a href="{{ route('study.show', $item) }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                            {{ __('Làm mới') }}
                        </a>
                    </div>
                @elseif($item->status === \App\Models\StudyItem::STATUS_FAILED)
                    <div class="vf-study-card p-4">
                        <p class="mb-3 fw-medium">{{ __('Không thể tự động lấy nội dung bài viết này.') }}</p>
                        <div class="d-flex flex-wrap gap-2">
                            @if($item->article_id)
                                <form method="POST" action="{{ route('study.fromArticle', $item->article_id) }}" class="m-0">
                                    @csrf
                                    <button type="submit" class="btn-accent vf-press">
                                        {{ __('Thử lấy lại') }}
                                    </button>
                                </form>
                            @endif
                            <a href="{{ route('study.paste', array_filter(['url' => $item->source_url, 'title' => $item->title])) }}"
                               class="btn-outline-accent vf-press" style="text-decoration:none">
                                {{ __('Dán nội dung thủ công') }}
                            </a>
                            @if($item->source_url)
                                <a href="{{ $item->source_url }}" target="_blank" rel="noopener noreferrer"
                                   class="btn-outline-accent vf-press" style="text-decoration:none">
                                    {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                @else
                    @if($item->needsCaptureFromSource())
                        <div class="vf-study-card p-3 mb-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                            <p class="mb-0" style="font-size:.92rem">
                                {!! __('Bài đầy đủ: mở bài gốc rồi bấm nút <strong>Gửi về VietFeed</strong> trên thanh dấu trang.') !!}
                            </p>
                            <a href="{{ $item->source_url }}" target="_blank" rel="noopener noreferrer"
                               class="btn-outline-accent vf-press flex-shrink-0" style="text-decoration:none">
                                {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    @endif

                    <div class="mb-3" data-study-words @if($savedWords->isEmpty()) hidden @endif>
                        <div class="small mb-1" style="color:var(--text-muted)"
                             data-study-words-heading
                             data-label-template="{{ __('Từ đã lưu (:n)') }}">
                            {{ __('Từ đã lưu (:n)', ['n' => $savedWords->count()]) }}
                        </div>
                        <div class="d-flex flex-wrap gap-1" data-study-words-list>
                            @foreach($savedWords as $word)
                                <span class="vf-study-card d-inline-flex align-items-baseline gap-1 px-2 py-1 rounded-pill"
                                      data-study-word="{{ $word->headword }}"
                                      title="{{ trim(($word->reading ? $word->reading.' — ' : '').($word->meaning ?? '')) }}"
                                      style="font-size:.82rem;line-height:1.3">
                                    <span class="fw-medium">{{ $word->headword }}</span>@if($word->meaning)<span style="color:var(--text-muted)">· {{ \Illuminate\Support\Str::limit($word->meaning, 36) }}</span>@endif
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="vf-study-text vf-article-body"
                         lang="{{ $item->lang }}"
                         data-lookup-url="{{ route('study.lookup', $item) }}"
                         data-save-word-url="{{ route('study.words.store', $item) }}"
                         data-study-i18n='@json($lookupLabels)'
                         @if($isJapanese)
                             style="font-family:'Noto Sans JP','Hiragino Kaku Gothic ProN','Yu Gothic',sans-serif;line-height:2;font-size:1.08rem"
                         @else
                             style="line-height:1.85;font-size:1.06rem"
                         @endif>
                        @foreach($item->paragraphs ?? [] as $paragraph)
                            <p class="mb-3">{{ $paragraph }}</p>
                        @endforeach
                    </div>
                @endif
            </article>
        </div>
    </div>
</x-app-layout>
