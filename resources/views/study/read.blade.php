{{-- The paper picked up from the newsstand, opened to one story. The pen (look-button) is in hand from the start. --}}
@php
    $paragraphs = array_values($text->paragraphs);
    // The big first letter needs a letter to start with and three lines to stand beside.
    $bigLetter = $lang !== 'ja' && preg_match('/^\p{L}/u', $paragraphs[0]) && mb_strlen($paragraphs[0]) >= 180;
    $published = $article->published_at?->timezone('Asia/Ho_Chi_Minh');
    $original = \App\Support\StudyText::normalizeUrl($article->original_url);
@endphp
<x-app-layout :plain="(bool) $article->season_off">
    <x-slot name="title">{{ $article->title }} — {{ __('Học') }} — VietFeed</x-slot>

    @push('styles')
        @vite(['resources/css/newsstand.css', 'resources/css/study-reader.css'])
    @endpush

    <div class="container-xl hoc-open">
        @include('articles.partials.reading-options', ['lang' => $lang])
        <div class="hoc-open-top">
            <a href="{{ route('study.index') }}" class="hoc-back"><i class="bi bi-chevron-left" aria-hidden="true"></i>{{ __('Sạp báo') }}</a>
            <button type="button" class="hoc-aa" data-read-open aria-expanded="false" aria-controls="vf-read" aria-label="{{ __('Tùy chỉnh') }}"><span aria-hidden="true">Aa</span></button>
        </div>

        <div class="hoc-spread">
            <div class="hoc-page">
                <div class="hoc-page-name" lang="{{ preg_match('/\p{Han}/u', $paper['name']) ? 'ja' : 'en' }}">{{ $paper['name'] }}</div>
                <div class="hoc-page-bar">
                    @if($published)<time datetime="{{ $published->toIso8601String() }}">{{ $published->format('d/m/Y') }}</time>@endif
                    @if($article->reading_minutes)<span>{{ __(':n phút đọc', ['n' => $article->reading_minutes]) }}</span>@endif
                </div>
                <div class="hoc-page-cols {{ $lang === 'ja' ? 'is-ja' : '' }}">
                    <article class="vf-article-main">
                        <h1 class="vf-article-title" lang="{{ $lang }}">{{ $article->title }}</h1>
                        <p class="hoc-by">@include('study.partials.credit', ['url' => $original, 'paper' => $paper['name']])</p>
                        <div class="vf-article-body {{ $bigLetter ? 'vf-article-body--cap' : '' }}" lang="{{ $lang }}">
                            @foreach($paragraphs as $paragraph)
                                <p>{{ $paragraph }}</p>
                            @endforeach
                        </div>
                    </article>
                    @if($more !== [])
                        <nav class="hoc-near" aria-label="{{ __('Bài khác trên :paper', ['paper' => $paper['name']]) }}">
                            <ul>
                                @foreach($more as $other)
                                    <li><a href="{{ $other['read'] }}" lang="{{ $lang }}">{{ $other['title'] }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif
                </div>
            </div>

            <aside class="hoc-side-book" id="hoc-side" lang="{{ $lang }}" aria-label="{{ __('Đã giữ từ bài này') }}">
                <div data-clips>
                    @foreach($clippings as $clipping)
                        <article class="hoc-clip"><div><blockquote lang="{{ $clipping->lang }}" data-clip="{{ $clipping->id }}" data-marks="{{ json_encode($clipping->marks) }}">{{ $clipping->text }}</blockquote></div></article>
                    @endforeach
                </div>
                <ul class="hoc-words" data-words>
                    @foreach($words as $word)
                        <li data-word="{{ $word->headword }}"><b lang="{{ $word->lang }}">{{ $word->headword }}</b>@if($word->reading && $word->reading !== $word->headword)<small lang="{{ $word->lang }}">{{ $word->reading }}</small>@endif @if($word->meaning)<p lang="{{ app()->getLocale() }}">{{ $word->meaning }}</p>@endif</li>
                    @endforeach
                </ul>
            </aside>
        </div>
    </div>
    <button type="button" class="hoc-btn hoc-jump" hidden>{{ __('Đã giữ') }} <b></b></button>

    @include('articles.partials.look-button', ['articleLang' => $lang, 'inReader' => true, 'cutAlready' => $clippings->pluck('id', 'text')])

    @push('scripts')
        @vite(['resources/js/study-reader.js'])
    @endpush
</x-app-layout>
