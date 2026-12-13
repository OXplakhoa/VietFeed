<x-app-layout>
    <x-slot name="title">{{ $item->title }} — VietFeed</x-slot>

    @php
        $isJapanese = $item->lang === 'ja';
        $sourceHost = $item->sourceHost();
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
                    <div class="vf-card p-4 text-center" data-study-fetching data-poll-url="{{ route('study.show', $item) }}">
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
                    <div class="vf-card p-4">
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
                        <div class="vf-card p-3 mb-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                            <p class="mb-0" style="font-size:.92rem">
                                {!! __('Bài đầy đủ: mở bài gốc rồi bấm nút <strong>Gửi về VietFeed</strong> trên thanh dấu trang.') !!}
                            </p>
                            <a href="{{ $item->source_url }}" target="_blank" rel="noopener noreferrer"
                               class="btn-outline-accent vf-press flex-shrink-0" style="text-decoration:none">
                                {{ __('Mở bài gốc') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    @endif

                    <div class="vf-article-body"
                         lang="{{ $item->lang }}"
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
