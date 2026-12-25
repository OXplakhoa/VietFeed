<x-admin-layout>
    <x-slot name="title">Báo cáo — Quản trị VietFeed</x-slot>
    @php
        $stateLabel = ['visible' => 'Đang hiển thị', 'hidden' => 'Đang bị ẩn', 'deleted' => 'Bình luận đã bị xóa'][$commentState];
        $authorName = $author?->name ?? 'Người dùng đã xóa';
        $labels = ['pending' => 'Đang chờ', 'actioned' => 'Đã xử lý', 'dismissed' => 'Không vi phạm', 'false_report' => 'Báo cáo sai'];
    @endphp

    <a class="ad-back" href="{{ route('admin.reports.index') }}">‹ Báo cáo</a>
    <header class="ad-head"><h1>Bình luận của {{ $authorName }}</h1><p>{{ $stateLabel }}, {{ $pendingReport ? $pendingCount.' báo cáo đang chờ' : Str::lcfirst($labels[$report->status]) }}</p></header>

    <div class="ad-case">
        <div>
            <blockquote>{{ $report->comment_body }}</blockquote>
            <p class="ad-ctx">Nội dung lúc bị báo cáo, trong bài @if($article)<a href="{{ route('articles.show', $article->slug) }}" target="_blank">{{ $article->title }}</a>@else đã xóa. Bài viết không còn tồn tại @endif</p>

            <section><h2>Ai báo cáo</h2>
                <ul class="ad-lines">@foreach($reports as $r)
                    <li><b>{{ $r->reporter?->name ?? 'Người dùng đã xóa' }}</b> {{ Str::lcfirst($r->reasonLabel()) }}@if($r->description): “{{ $r->description }}”@endif
                        <small>{{ $r->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}. {{ $labels[$r->status] }}@if($r->decided_at), {{ $r->admin?->name ?? 'người đã rời nhóm' }} quyết định lúc {{ $r->decided_at->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}@endif @if($r->decision_note)<br>Ghi chú: {{ $r->decision_note }}@endif</small></li>
                @endforeach</ul>
            </section>

            <section><h2>{{ $authorName }} từng bị phạt</h2>
                <ul class="ad-lines">@forelse($history as $h)
                    <li><a href="{{ route('admin.sanctions.show', $h) }}">{{ $h->typeLabel() }}</a>: {{ $h->reason }}<small>{{ $h->created_at->format('d/m/Y') }}, {{ Str::lcfirst($h->statusLabel()) }}</small></li>
                @empty<li class="ad-mut">Chưa từng bị phạt</li>@endforelse</ul>
            </section>

            @include('admin.partials.moderation-timeline', ['timeline' => $timeline])
        </div>

        <aside>
            @if($orphaned->isNotEmpty())
            <section id="orphaned-sanctions" class="ad-alert" role="alert">
                Có mức phạt được áp dụng chậm, khi vụ này đã quyết định theo cách khác. Hãy xem lại và thu hồi nếu cần.
                @foreach($orphaned as $o)<br><a href="{{ route('admin.sanctions.show', $o) }}">{{ $o->typeLabel() }}: {{ $o->reason }}</a>@endforeach
            </section>
            @endif
            @if($pendingReport)
                @include('admin.partials.decide', ['report' => $pendingReport, 'gone' => $commentState === 'deleted', 'why' => $pendingReport->reasonLabel().($article ? ': bình luận trong bài “'.$article->title.'”.' : '.')])
            @else
                <section><h2>Kết quả</h2>
                    <p>{{ $resolution ? $resolution->typeLabel().': '.$resolution->reason : ($report->status === 'actioned' ? 'Đã ẩn bình luận, không phạt người viết.' : $labels[$report->status].'.') }}</p>
                    @if($resolution)<p class="ad-mut">{{ $resolution->statusLabel() }}. {{ $resolution->appealStatusLabel() }}@if($resolution->appeal_decision_note). Ghi chú: {{ $resolution->appeal_decision_note }}@endif<br><a href="{{ route('admin.sanctions.show', $resolution) }}">Xem mức phạt</a></p>@endif
                    @if($lastDecision && (! $resolution || $resolution->appeal_status === 'none'))
                    <form method="POST" action="{{ route('admin.reports.undo', $report) }}">@csrf<input type="hidden" name="decision" value="{{ $lastDecision }}"><button class="ad-btn">Hoàn tác, mở lại báo cáo</button></form>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</x-admin-layout>
