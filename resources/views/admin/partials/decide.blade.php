{{-- Decision on a reported comment. $report: a pending Report; $article: where the comment is, or null; $gone: the comment was deleted, so there is nothing to hide. --}}
@php
    // "Khác" says nothing to the author, so the admin writes the reason.
    $why = $report->reason === 'other' ? '' : $report->reasonLabel().($article ? ': bình luận trong bài “'.$article->title.'”.' : '.');
@endphp
<form class="ad-form" method="POST" action="{{ route('admin.reports.update', $report) }}" data-decide>
    @csrf @method('PUT')
    <fieldset class="ad-opts">
        <legend>Quyết định</legend>
        @foreach([
            'dismissed' => ['Không vi phạm', 'Bỏ qua báo cáo'], 'false_report' => ['Báo cáo sai', 'Đánh dấu báo cáo sai'], 'hide' => ['Chỉ ẩn bình luận', 'Ẩn bình luận'],
            'warning' => ['Cảnh cáo', 'Cảnh cáo người viết'], 'mute' => ['Cấm bình luận', 'Cấm bình luận'], 'temporary_ban' => ['Cấm tạm thời', 'Cấm tạm thời'], 'permanent_ban' => ['Cấm vĩnh viễn', 'Cấm vĩnh viễn'],
        ] as $value => [$label, $press])
            @continue($gone && $value === 'hide')
            <label><input type="radio" name="status" value="{{ $value }}" data-press="{{ $press }}" @if($value === 'permanent_ban') data-sure="Bấm lần nữa để cấm vĩnh viễn" @endif required><span>{{ $label }}</span><kbd>{{ $loop->iteration }}</kbd></label>
        @endforeach
    </fieldset>
    <fieldset class="ad-days" data-for="mute temporary_ban">
        <legend>Trong bao lâu</legend>
        @foreach([3, 7, 14, 30] as $days)
            <label><input type="radio" name="duration_days" value="{{ $days }}" @checked($days === 7)><span>{{ $days }} ngày</span></label>
        @endforeach
    </fieldset>
    <label class="ad-field" data-for="warning mute temporary_ban permanent_ban">Lý do gửi cho người viết
        <textarea class="ad-input" name="reason" rows="2" maxlength="2000" required placeholder="Viết cho người đọc hiểu họ sai ở đâu">{{ $why }}</textarea>
    </label>
    @unless($gone)<label class="ad-check" data-for="warning mute temporary_ban permanent_ban"><input type="checkbox" name="hide_comment" value="1" checked>Ẩn bình luận này</label>@endunless
    <div class="ad-row"><button class="ad-btn ad-go" data-main>Xác nhận</button><kbd>Ctrl Enter</kbd></div>
</form>
