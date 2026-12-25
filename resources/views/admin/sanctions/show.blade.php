<x-admin-layout>
    <x-slot name="title">Xử phạt — Quản trị VietFeed</x-slot>
    @php $name = $sanction->user?->name ?? 'Người dùng đã xóa'; @endphp

    <a class="ad-back" href="{{ route('admin.sanctions.index') }}">‹ Xử phạt</a>
    <header class="ad-head"><h1>{{ $sanction->typeLabel() }}: {{ $name }}</h1><p>{{ $sanction->isCurrentlyActive() ? 'Đang hiệu lực' : $sanction->statusLabel() }}</p></header>

    <div class="ad-case">
        <div>
            @if($sanction->orphaned_from_case)<p class="ad-alert" role="alert">Mức phạt này được áp dụng chậm, khi vụ việc đã quyết định theo cách khác. Hãy xem lại và thu hồi nếu cần.</p>@endif
            <section><h2>Lý do</h2><p>{{ $sanction->reason }}</p></section>
            <dl class="ad-facts mb-4">
                <div><dt>Người bị phạt</dt><dd>{{ $name }}@if($sanction->user), {{ $sanction->user->email }}@endif</dd></div>
                <div><dt>Người quyết định</dt><dd>{{ $sanction->admin?->name ?? 'Người dùng đã xóa' }}</dd></div>
                <div><dt>Áp dụng lúc</dt><dd>{{ $sanction->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}</dd></div>
                @if($sanction->type !== 'warning')<div><dt>Thời hạn</dt><dd>{{ $sanction->durationLabel() }}@if($sanction->expires_at), tới {{ $sanction->expires_at->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}@endif</dd></div>@endif
                @if($sanction->revoked_at)<div><dt>Đã thu hồi</dt><dd>{{ $sanction->revoked_via === 'appeal' ? 'Do kháng cáo được chấp nhận' : 'Quản trị viên thu hồi' }}, {{ $sanction->revoker?->name ?? 'người dùng đã xóa' }}, {{ $sanction->revoked_at->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}</dd></div>@endif
                @if($sanction->revoke_note)<div><dt>Ghi chú thu hồi</dt><dd>{{ $sanction->revoke_note }}</dd></div>@endif
            </dl>
            @if($report)
            <section><h2>Bình luận vi phạm</h2>
                <blockquote>{{ $report->comment_body }}</blockquote>
                <p class="ad-ctx">{{ ['visible' => 'Đang hiển thị', 'hidden' => 'Đang bị ẩn', 'deleted' => 'Bình luận đã bị xóa'][$commentState] }}. @if($article)Trong bài <a href="{{ route('articles.show', $article->slug) }}" target="_blank">{{ $article->title }}</a>@else Bài viết không còn tồn tại @endif
                    @if($sanction->report)<br><a href="{{ route('admin.reports.show', $sanction->report) }}">Xem báo cáo: {{ Str::lcfirst($sanction->report->reasonLabel()) }}</a>@endif</p>
            </section>
            @endif
        </div>
        <aside>
            <section><h2>Kháng cáo</h2>
                <p class="ad-mut">{{ ['none' => 'Người này chưa gửi kháng cáo.', 'pending' => 'Chờ duyệt', 'approved' => 'Đã chấp nhận, mức phạt đã được thu hồi.', 'denied' => 'Bị từ chối'][$sanction->appeal_status] ?? '' }}</p>
                @if($sanction->appeal_message)<p>“{{ $sanction->appeal_message }}”</p>@endif
                @if($sanction->appeal_decision_note)<p class="ad-mut">Ghi chú: {{ $sanction->appeal_decision_note }}</p>@endif
                @if($sanction->appeal_status === 'pending')
                <form action="{{ route('admin.sanctions.update', $sanction) }}" method="POST" class="ad-form" id="appeal-decision">
                    @csrf @method('PUT')
                    <label class="ad-field">Ghi chú (không bắt buộc)<input type="text" name="note" maxlength="2000" class="ad-input"></label>
                    <div class="ad-row"><button name="appeal_status" value="approved" class="ad-btn ad-go">Gỡ mức phạt</button><button name="appeal_status" value="denied" class="ad-btn">Giữ mức phạt</button></div>
                </form>
                @endif
            </section>
            @if(! $sanction->revoked_at && $sanction->is_active)
            <section><h2>Thu hồi</h2>
                <form action="{{ route('admin.sanctions.revoke', $sanction) }}" method="POST" class="ad-form" onsubmit="vfConfirmForm(event, this, 'Thu hồi mức phạt này? Bình luận bị ẩn cùng nó sẽ hiện lại, lịch sử vẫn được giữ.', 'Thu hồi mức phạt', 'Thu hồi')">
                    @csrf
                    <label class="ad-field">Ghi chú (không bắt buộc)<input type="text" name="note" maxlength="2000" class="ad-input"></label>
                    <div><button class="ad-btn">Thu hồi mức phạt</button></div>
                </form>
            </section>
            @endif
        </aside>
        <div>
            @include('admin.partials.moderation-timeline', ['timeline' => $timeline])
        </div>
    </div>
</x-admin-layout>
