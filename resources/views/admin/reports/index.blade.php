<x-admin-layout>
    <x-slot name="title">Báo cáo — Quản trị VietFeed</x-slot>
    @php
        $onQueue = request('view') === 'queue';
        $labels = ['pending' => 'Đang chờ', 'actioned' => 'Đã xử lý', 'dismissed' => 'Không vi phạm', 'false_report' => 'Báo cáo sai'];
        $tones = ['pending' => 'bad', 'actioned' => 'ok', 'dismissed' => 'off', 'false_report' => 'off'];
        $reasons = collect(\App\Models\Report::REASONS)->mapWithKeys(fn ($reason) => [$reason => (new \App\Models\Report(['reason' => $reason]))->reasonLabel()]);
    @endphp

    <header class="ad-head"><h1>Báo cáo</h1><p>{{ $pendingCount ? $pendingCount.' bình luận đang chờ xử lý' : 'Không có báo cáo nào đang chờ' }}</p></header>

    <div class="ad-tools">
        <nav class="ad-tabs" aria-label="Lọc báo cáo">
            <a href="{{ route('admin.reports.index') }}" @if(! $onQueue && ! request('status')) aria-current="true" @endif>Mới nhất</a>
            <a href="{{ route('admin.reports.index', ['view' => 'queue']) }}" @if($onQueue) aria-current="true" data-queue-source="{{ $queueSource }}" @endif>Cần xử lý trước</a>
            @foreach($labels as $value => $name)
                <a href="{{ route('admin.reports.index', array_filter(['status' => $value, 'reason' => request('reason'), 'q' => request('q')])) }}" @if(request('status') === $value) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
        </nav>
        @unless($onQueue)
        <form method="GET" action="{{ route('admin.reports.index') }}" class="ad-row" role="search">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <select name="reason" class="form-select" style="width:auto" aria-label="Lý do" onchange="this.form.submit()">
                <option value="">Mọi lý do</option>
                @foreach($reasons as $value => $name)<option value="{{ $value }}" @selected(request('reason') === $value)>{{ $name }}</option>@endforeach
            </select>
            <input type="search" name="q" value="{{ request('q') }}" class="ad-input" style="width:220px" placeholder="Tìm trong bình luận" aria-label="Tìm trong bình luận bị báo cáo">
        </form>
        @endunless
    </div>
    @if($onQueue)<p class="ad-mut">Nhiều người báo cáo và nặng hơn thì đứng trước, cùng mức thì cũ hơn đứng trước.</p>@endif

    <table class="ad-list">
        <thead><tr><th>Bình luận</th><th>Người viết</th><th>Lý do</th><th>Người báo cáo</th><th>Tình trạng</th></tr></thead>
        <tbody>
        @forelse($cases as $case)
            @php $report = $case->latest_report; @endphp
            <tr>
                <td class="ad-main-cell">
                    <a class="ad-clamp" href="{{ route('admin.reports.show', $report) }}">{{ $case->body ?? 'Bình luận không còn nội dung' }}</a>
                    <small>{{ $case->article ? Str::limit($case->article->title, 70) : 'Bài viết không còn tồn tại' }}@if($case->comment_state === 'deleted'), bình luận đã bị xóa @elseif($case->comment_state === 'hidden'), đang bị ẩn @endif</small>
                </td>
                <td data-l="Người viết">{{ $case->author?->name ?? 'Người dùng đã xóa' }}</td>
                <td data-l="Lý do">{{ $report->reasonLabel() }}</td>
                <td data-l="Báo cáo">{{ $case->reports_count }} người<small>{{ $case->reporter?->name ?? 'Người dùng đã xóa' }} báo gần nhất</small></td>
                <td data-l="Tình trạng"><span class="ad-st is-{{ $tones[$case->status] }}">{{ $labels[$case->status] }}</span></td>
            </tr>
        @empty
            <tr><td colspan="5" class="ad-none">{{ request('status') || request('reason') || request('q') ? 'Không tìm thấy báo cáo nào.' : 'Chưa có báo cáo nào.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $cases->links() }}
</x-admin-layout>
