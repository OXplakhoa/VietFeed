@php
    $isJapanese = $studyItem->lang === 'ja';
    $paragraphCount = count($studyItem->paragraphs ?? []);
    $sourceUrl = $studyItem->source_url ?: \App\Support\StudyText::normalizeUrl($article->original_url);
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

<section id="hoc" class="my-4" style="scroll-margin-top:96px" aria-label="{{ __('Toàn văn để học') }}">
    @if($studyItem->status === \App\Models\StudyItem::STATUS_FETCHING)
        <div class="vf-study-card p-4 text-center" data-study-fetching data-poll-url="{{ route('study.show', $studyItem) }}">
            <div class="spinner-border spinner-border-sm mb-3" role="status" aria-hidden="true"></div>
            <p class="mb-1 fw-medium">{{ __('Đang lấy nội dung bài viết…') }}</p>
            <p class="mb-3" style="font-size:.9rem;color:var(--text-muted)">
                {{ __('Trang sẽ tự làm mới ngay khi sẵn sàng.') }}
            </p>
            <a href="{{ route('study.show', $studyItem) }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                {{ __('Làm mới') }}
            </a>
        </div>
    @elseif($studyItem->status === \App\Models\StudyItem::STATUS_FAILED)
        <div class="vf-study-card p-4">
            <p class="mb-3 fw-medium">{{ __('Không thể tự động lấy nội dung bài viết này.') }}</p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <form method="POST" action="{{ route('study.fromArticle', $article->id) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn-accent vf-press">
                        {{ __('Thử lấy lại') }}
                    </button>
                </form>
                <a href="{{ route('study.paste', array_filter(['url' => $sourceUrl, 'title' => $studyItem->title])) }}"
                   class="btn-outline-accent vf-press" style="text-decoration:none">
                    {{ __('Dán nội dung thủ công') }}
                </a>
                @if($sourceUrl)
                    <a href="{{ $sourceUrl }}" target="_blank" rel="noopener noreferrer"
                       class="btn-outline-accent vf-press" style="text-decoration:none">
                        {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                    </a>
                @endif
                <form method="POST" action="{{ route('study.destroy', $studyItem) }}" class="ms-auto m-0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-link text-danger text-decoration-none px-1">
                        {{ __('Bỏ học bài này') }}
                    </button>
                </form>
            </div>
        </div>
    @elseif($studyItem->needsCaptureFromSource())
        <div class="vf-study-card p-3">
            <p class="mb-3" style="font-size:.94rem">
                {!! __('Bài đầy đủ: mở bài gốc rồi bấm nút <strong>Gửi về VietFeed</strong> trên thanh dấu trang.') !!}
            </p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if($sourceUrl)
                    <a href="{{ $sourceUrl }}" target="_blank" rel="noopener noreferrer"
                       class="btn-outline-accent vf-press" style="text-decoration:none">
                        {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                    </a>
                @endif
                <a href="{{ route('study.index') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                    {{ __('Cài nút Gửi về VietFeed') }}
                </a>
                <form method="POST" action="{{ route('study.destroy', $studyItem) }}" class="ms-auto m-0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-link text-danger text-decoration-none px-1">
                        {{ __('Bỏ học bài này') }}
                    </button>
                </form>
            </div>
        </div>
    @else
        <div class="pt-3 border-top">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1">{{ __('Toàn văn để học') }}</h2>
                    <div class="vf-meta d-flex flex-wrap align-items-center gap-1" style="font-size:.84rem;color:var(--text-muted)">
                        <span>{{ $studyItem->originLabel() }}</span>
                        <span aria-hidden="true">&middot;</span>
                        <span>{{ __(':n đoạn văn', ['n' => $paragraphCount]) }}</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('study.destroy', $studyItem) }}" class="m-0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                        <span>{{ __('Bỏ học bài này') }}</span>
                    </button>
                </form>
            </div>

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
                 lang="{{ $studyItem->lang }}"
                 data-lookup-url="{{ route('study.lookup', $studyItem) }}"
                 data-save-word-url="{{ route('study.words.store', $studyItem) }}"
                 data-study-i18n='@json($lookupLabels)'
                 @if($isJapanese)
                     style="font-family:'Noto Sans JP','Hiragino Kaku Gothic ProN','Yu Gothic',sans-serif;line-height:2;font-size:1.08rem"
                 @else
                     style="line-height:1.85;font-size:1.06rem"
                 @endif>
                @foreach($studyItem->paragraphs ?? [] as $paragraph)
                    <p class="mb-3">{{ $paragraph }}</p>
                @endforeach
            </div>
        </div>
    @endif
</section>
