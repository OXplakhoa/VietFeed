<x-app-layout>
    <x-slot name="title">{{ __('Học') }} — VietFeed</x-slot>

    @push('styles')
        @vite(['resources/css/newsstand.css'])
    @endpush

    @php
        $hasRandom = collect($papers)->contains(fn (array $paper): bool => $paper['random'] && $paper['readable']);
    @endphp

    <div class="container-xl hoc-head">
        <div>
            <h1>{{ __('Học') }}</h1>
            <p>{{ __('Chọn một tờ báo, đọc ngay ở đây. Gặp từ lạ thì chạm vào để xem nghĩa.') }}</p>
        </div>
        @if($hasRandom)
            <div class="hoc-act">
                <button type="button" class="hoc-btn" data-random><i class="bi bi-shuffle" aria-hidden="true"></i>{{ __('Chọn giúp mình') }}</button>
            </div>
        @endif
    </div>

    @if($papers !== [])
        @include('study.partials.newsstand')
    @endif

    @if($items !== null)
        <div class="container-xl hoc-kept" id="hoc-kept" tabindex="-1">
            @if(session('status'))
                <div class="alert alert-success py-2 px-3 mb-0 mt-4" role="status">{{ session('status') }}</div>
            @endif

            @if($clippings->isNotEmpty())
                <section id="so-cat-bao">
                    <h2>{{ __('Sổ cắt báo') }}</h2>
                    <div class="hoc-clips">
                        @foreach($clippings as $clipping)
                            <article class="hoc-clip">
                                <div>
                                    <blockquote lang="{{ $clipping->lang }}" data-clip="{{ $clipping->id }}" data-marks="{{ json_encode($clipping->marks) }}">{{ $clipping->text }}</blockquote>
                                    <footer>
                                        @if($clipping->source_url)<a href="{{ $clipping->source_url }}" target="_blank" rel="noopener" lang="{{ $clipping->lang }}">{{ $clipping->source_name }}</a>@else<span></span>@endif
                                        <button type="button" class="hoc-link" data-uncut="{{ $clipping->id }}">{{ __('Bỏ') }}</button>
                                    </footer>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    @if($clippings->hasPages())<div class="mt-3">{{ $clippings->links() }}</div>@endif
                </section>
            @endif

            @if($words->isNotEmpty())
                <section>
                    <h2>{{ __('Từ đã lưu') }}</h2>
                    <div class="vf-word-grid">
                        @foreach($words as $word)
                            <article class="vf-study-card vf-word-card">
                                <h4 lang="{{ $word->lang }}">@if($word->lang === 'ja' && $word->reading && $word->reading !== $word->headword)<ruby>{{ $word->headword }}<rt>{{ $word->reading }}</rt></ruby>@else{{ $word->headword }}@endif</h4>
                                @if($word->lang === 'en' && $word->reading)<span class="vf-word-ipa">{{ $word->reading }}</span>@endif
                                @if($word->meaning)<p>{{ $word->meaning }}</p>@endif
                                @if($word->sentence)<p class="vf-word-sentence" lang="{{ $word->lang }}">{{ $word->sentence }}</p>@endif
                                <div class="vf-word-foot">
                                    @if($word->article)<a href="{{ route('articles.show', $word->article->slug) }}">{{ __('Mở bài') }}</a>@endif
                                    <form method="POST" action="{{ route('lookup.words.destroy') }}" data-unsave>
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="lang" value="{{ $word->lang }}">
                                        <input type="hidden" name="headword" value="{{ $word->headword }}">
                                        <button type="submit" aria-label="{{ __('Bỏ lưu từ :word', ['word' => $word->headword]) }}">{{ __('Bỏ lưu') }}</button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    @if($words->hasPages())<div class="mt-3">{{ $words->links() }}</div>@endif
                </section>
            @endif

            <section>
                <div class="hoc-row-head">
                    <h2>{{ __('Bài đang học') }}</h2>
                    <a href="{{ route('study.paste') }}" class="hoc-btn"><i class="bi bi-clipboard-plus" aria-hidden="true"></i>{{ __('Dán bài') }}</a>
                    @include('study.partials.bookmarklet')
                </div>
                <p class="hoc-hint" id="hoc-send-hint" role="status" data-hint="{{ __('Kéo nút này lên thanh dấu trang. Khi đọc một bài báo, bấm nó để gửi bài về đây.') }}" hidden></p>
                @if($items->isNotEmpty())
                    <div class="row g-3">
                        @foreach($items as $item)
                            <div class="col-md-6 col-lg-4">
                                <a href="{{ $item->studyUrl() }}" class="vf-study-card d-flex flex-column h-100 p-3 text-decoration-none" style="color:inherit">
                                    @if($item->status === \App\Models\StudyItem::STATUS_FETCHING)
                                        <span class="badge bg-warning-subtle text-warning-emphasis align-self-start mb-2">{{ __('Đang lấy bài…') }}</span>
                                    @elseif($item->status === \App\Models\StudyItem::STATUS_FAILED)
                                        <span class="badge bg-danger-subtle text-danger-emphasis align-self-start mb-2">{{ __('Chưa lấy được bài') }}</span>
                                    @endif
                                    <h3 class="h6 mb-2" lang="{{ $item->lang }}" style="line-height:1.5">{{ $item->title }}</h3>
                                    <div class="vf-meta mt-auto d-flex flex-wrap align-items-center gap-1" style="font-size:.82rem;color:var(--text-muted)">
                                        @if($item->sourceHost())<span class="vf-pub">{{ $item->sourceHost() }}</span>@endif
                                        @if($item->sourceHost() && $item->updated_at)<span aria-hidden="true">&middot;</span>@endif
                                        @if($item->updated_at)<time datetime="{{ $item->updated_at->toIso8601String() }}">{{ $item->updated_at->diffForHumans() }}</time>@endif
                                    </div>
                                </a>
                            </div>
                        @endforeach
                    </div>
                    @if($items->hasPages())<div class="mt-4">{{ $items->links() }}</div>@endif
                @endif
            </section>
        </div>
    @endif

    @if($papers !== [])
        @push('scripts')
            @vite(['resources/js/newsstand.js'])
        @endpush
    @endif
</x-app-layout>
