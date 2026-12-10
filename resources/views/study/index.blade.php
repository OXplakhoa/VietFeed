<x-app-layout>
    <x-slot name="title">{{ __('Bài đang học') }} — VietFeed</x-slot>

    <div class="container-xl py-4">
        <div class="section-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h2>{{ __('Bài đang học') }}</h2>
            <a href="{{ route('study.paste') }}" class="btn-accent vf-press" style="text-decoration:none">
                <i class="bi bi-clipboard-plus me-1" aria-hidden="true"></i>{{ __('Dán bài') }}
            </a>
        </div>

        @if(session('status'))
            <div class="alert alert-success py-2 px-3 mb-3" role="status">
                {{ session('status') }}
            </div>
        @endif

        @include('study.partials.bookmarklet')

        @if($items->isEmpty())
            <div class="text-center py-5" style="color:var(--text-muted)">
                <i class="bi bi-journal-text" style="font-size:3rem;display:block;margin-bottom:1rem" aria-hidden="true"></i>
                <p class="mb-2">{{ __('Bạn chưa có bài học nào.') }}</p>
                <p class="mb-4" style="max-width:34rem;margin-inline:auto">
                    {{ __('Mở một bài báo trên VietFeed rồi bấm “Học bài này”, hoặc dán văn bản tiếng Nhật / tiếng Anh để bắt đầu.') }}
                </p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a href="{{ route('study.paste') }}" class="btn-accent vf-press" style="text-decoration:none">
                        <i class="bi bi-clipboard-plus me-1" aria-hidden="true"></i>{{ __('Dán bài') }}
                    </a>
                    <a href="{{ route('home') }}" class="btn-outline-accent vf-press" style="text-decoration:none">
                        <i class="bi bi-house me-1" aria-hidden="true"></i>{{ __('Khám phá tin tức') }}
                    </a>
                </div>
            </div>
        @else
            <div class="row g-3">
                @foreach($items as $item)
                    <div class="col-md-6 col-lg-4 fade-in">
                        <a href="{{ route('study.show', $item) }}" class="vf-card d-flex flex-column h-100 p-3 text-decoration-none" style="color:inherit">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <span class="badge bg-secondary-subtle text-body-emphasis text-uppercase">{{ $item->lang }}</span>
                                @if($item->status === \App\Models\StudyItem::STATUS_FETCHING)
                                    <span class="badge bg-warning-subtle text-warning-emphasis">{{ __('Đang lấy bài…') }}</span>
                                @elseif($item->status === \App\Models\StudyItem::STATUS_FAILED)
                                    <span class="badge bg-danger-subtle text-danger-emphasis">{{ __('Chưa lấy được bài') }}</span>
                                @endif
                            </div>

                            <h3 class="h6 mb-2" lang="{{ $item->lang }}" style="line-height:1.5">
                                {{ $item->title }}
                            </h3>

                            <div class="vf-meta mt-auto pt-2 d-flex flex-wrap align-items-center gap-1" style="font-size:.82rem;color:var(--text-muted)">
                                @if($item->sourceHost())
                                    <span class="vf-pub">{{ $item->sourceHost() }}</span>
                                    <span aria-hidden="true">&middot;</span>
                                @endif
                                <span>{{ $item->originLabel() }}</span>
                                @if($item->status === \App\Models\StudyItem::STATUS_READY)
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ __(':n đoạn văn', ['n' => count($item->paragraphs ?? [])]) }}</span>
                                @endif
                                @if($item->updated_at)
                                    <span aria-hidden="true">&middot;</span>
                                    <time datetime="{{ $item->updated_at->toIso8601String() }}">{{ $item->updated_at->diffForHumans() }}</time>
                                @endif
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>

            @if($items->hasPages())
                <div class="mt-4">
                    {{ $items->links() }}
                </div>
            @endif
        @endif
    </div>
</x-app-layout>
