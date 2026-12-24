{{-- Decision history of one case, read from the Cassandra audit projection. --}}
@php
    $eventLabels = [
        'REPORTED' => 'Báo cáo mới', 'CASE_DISMISSED' => 'Bác bỏ', 'CASE_FALSE_REPORT' => 'Báo cáo sai',
        'CASE_ACTIONED' => 'Xử lý báo cáo', 'CASE_REOPENED' => 'Hoàn tác, mở lại báo cáo',
        'SANCTION_ISSUED' => 'Áp dụng biện pháp xử lý', 'COMMENT_HIDDEN' => 'Ẩn bình luận', 'COMMENT_UNHIDDEN' => 'Hiện lại bình luận',
        'APPEAL_SUBMITTED' => 'Gửi kháng cáo', 'APPEAL_APPROVED' => 'Chấp nhận kháng cáo', 'APPEAL_DENIED' => 'Từ chối kháng cáo',
        'SANCTION_REVOKED' => 'Thu hồi biện pháp xử lý',
    ];
@endphp
<section id="moderation-timeline" data-audit-state="{{ $timeline['state'] }}">
    <h2>Lịch sử quyết định</h2>
    @if($timeline['state'] === 'pending')
        <p class="ad-mut">Các quyết định đã được lưu, phần lịch sử đang chờ đồng bộ và sẽ hiện ở đây sau ít phút.</p>
    @else
        <ul class="ad-lines">
            @forelse($timeline['events'] as $event)
                <li @if(! empty($event['comment'])) data-comment="{{ $event['comment'] }}" @endif>{{ $eventLabels[$event['type']] ?? $event['type'] }}@if(! empty($event['note'])): {{ $event['note'] }}@endif
                    <small>{{ \Carbon\CarbonImmutable::parse($event['occurred_at'])->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}, {{ $event['actor_name'] ?? 'Người dùng đã xóa' }}</small></li>
            @empty
                <li class="ad-mut">Chưa có quyết định nào.</li>
            @endforelse
        </ul>
        @if($timeline['state'] === 'partial')<p class="ad-mut">Còn {{ $timeline['expected'] - count($timeline['events']) }} mục đang chờ đồng bộ.</p>@endif
    @endif
</section>
