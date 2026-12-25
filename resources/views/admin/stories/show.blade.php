<x-admin-layout>
    <x-slot name="title">{{ $story->title }} — Tóm tắt Story</x-slot>
    @php
        $statuses = ['queued' => 'Đang chờ', 'generating' => 'Đang tạo', 'ready' => 'Chờ duyệt', 'candidate' => 'Chờ duyệt', 'accepted' => 'Đã duyệt', 'rejected' => 'Đã từ chối', 'published' => 'Đang hiện', 'superseded' => 'Đã có bản mới hơn', 'failed' => 'Tạo thất bại'];
        $kinds = ['ai' => 'AI viết', 'extractive' => 'Trích từ nguồn'];
    @endphp

    <a class="ad-back" href="{{ route('admin.stories.index') }}">‹ Tóm tắt Story</a>
    <header class="ad-head"><h1>{{ $story->title }}</h1><p>Phiên bản {{ $story->version ?? 0 }}, <a href="{{ route('stories.show', $story->id) }}">xem trang cho độc giả</a></p></header>

    <div class="ad-case">
        <div>
            <section aria-labelledby="candidate-title">
                <h2 id="candidate-title">Bản nháp AI</h2>
                <p class="ad-mut">{{ $stateLabel }}.
                    @if($points || $state === 'ready') Mọi ý đều dẫn đúng bài nguồn.
                    @elseif($expired) Quá hạn xử lý, có thể viết lại.
                    @elseif($state === 'failed') Không tạo được bản tóm tắt, có thể viết lại.<small class="d-block" title="{{ $brief['error_category'] ?? '' }} {{ $brief['validation_reason'] ?? '' }}">{{ \App\Admin\Words::briefError($brief['error_category'] ?? null) }}.</small>
                    @endif</p>
                @if($points)
                <ol class="ad-points">@foreach($points as $point)<li>{{ $point['text'] }}<small>@foreach($point['evidence'] as $citation)<a href="#article-{{ $citation['id'] }}">{{ $citation['title'] }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</small></li>@endforeach</ol>
                @endif
            </section>
        </div>
        <aside>
            @if($points)
            <section><h2>Quyết định</h2>
                <form method="POST" action="{{ route('admin.stories.accept', $story->id) }}" class="ad-form">
                    @csrf
                    <input type="hidden" name="candidate_id" value="{{ $candidate['_id'] }}"><input type="hidden" name="story_version" value="{{ $candidate['story_version'] }}">
                    <label class="ad-field">Ghi chú (không bắt buộc)<textarea name="note" class="ad-input" rows="2" maxlength="500">{{ old('note') }}</textarea></label>
                    <div class="ad-row"><button class="ad-btn ad-go">Đăng tóm tắt</button><button class="ad-btn" formaction="{{ route('admin.stories.reject', $story->id) }}">Từ chối</button></div>
                </form>
            </section>
            @endif
            <section><form method="POST" action="{{ route('admin.stories.retry', $story->id) }}">@csrf<button class="{{ $points ? 'ad-txt' : 'ad-btn' }}">Viết lại</button></form></section>
        </aside>
        <div>
            <section aria-labelledby="evidence-title">
                <h2 id="evidence-title">Bài viết từ các nguồn</h2>
                <ul class="ad-lines">@forelse($evidence as $article)
                    <li id="article-{{ $article['id'] }}"><b>{{ $article['title'] }}</b><small>{{ $article['source']['name'] ?? 'Chưa rõ nguồn' }}@if($article['published_at']), {{ \Carbon\CarbonImmutable::parse($article['published_at'])->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}@endif</small>{{ $article['excerpt'] }}</li>
                @empty<li class="ad-mut">Chưa có bài viết cho sự kiện này.</li>@endforelse</ul>
            </section>
        </div>
    </div>

    <section aria-labelledby="history-title">
        <h2 id="history-title" class="mb-2">Các bản tóm tắt trước đây</h2>
        <table class="ad-list">
            <thead><tr><th>Bản tóm tắt</th><th>Tình trạng</th><th>Tạo lúc</th><th>Người duyệt</th></tr></thead>
            <tbody>
            @forelse($history as $output)
                <tr>
                    <td class="ad-main-cell">{{ $kinds[$output['kind']] ?? $output['kind'] }}, phiên bản {{ $output['story_version'] }}<small>{{ $output['provider'] ?? '' }} {{ $output['model'] }}</small></td>
                    <td data-l="Tình trạng"><span>{{ $statuses[$output['status']] ?? $output['status'] }}@if($output['error_category'] ?? null)<small title="{{ $output['error_category'] }} {{ $output['validation_reason'] ?? '' }}">{{ \App\Admin\Words::briefError($output['error_category']) }}</small>@endif</span></td>
                    <td data-l="Tạo lúc">{{ \Carbon\CarbonImmutable::instance($output['created_at']->toDateTimeImmutable())->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}</td>
                    <td data-l="Người duyệt">@if($output['reviewed_at'])<span>{{ \App\Models\User::find($output['reviewed_by'])?->name ?? 'Người dùng đã xóa' }}<small>{{ \Carbon\CarbonImmutable::instance($output['reviewed_at']->toDateTimeImmutable())->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}@if($output['review_note']): {{ $output['review_note'] }}@endif</small></span>@else Chưa duyệt @endif</td>
                </tr>
            @empty<tr><td colspan="4" class="ad-none">Chưa có bản nào.</td></tr>@endforelse
            </tbody>
        </table>
    </section>
</x-admin-layout>
