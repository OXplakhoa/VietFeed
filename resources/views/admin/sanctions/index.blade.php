<x-admin-layout>
    <x-slot name="title">Xử phạt — Quản trị VietFeed</x-slot>
    @php $appeals = ['pending' => 'Chờ duyệt', 'approved' => 'Đã chấp nhận', 'denied' => 'Bị từ chối']; @endphp

    <header class="ad-head"><h1>Xử phạt</h1>@if($pendingAppealsCount > 0)<p>{{ $pendingAppealsCount }} kháng cáo đang chờ</p>@endif</header>

    <form method="GET" action="{{ route('admin.sanctions.index') }}" class="ad-tools" role="search">
        <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm người, lý do" aria-label="Tìm người, lý do">
        <select name="type" class="form-select" aria-label="Mức phạt" onchange="this.form.submit()">@foreach(['' => 'Mọi mức phạt', 'warning' => 'Cảnh cáo', 'mute' => 'Cấm bình luận', 'temporary_ban' => 'Cấm tạm thời', 'permanent_ban' => 'Cấm vĩnh viễn'] as $value => $name)<option value="{{ $value }}" @selected((string) request('type') === $value)>{{ $name }}</option>@endforeach</select>
        <select name="status" class="form-select" aria-label="Tình trạng" onchange="this.form.submit()">@foreach(['' => 'Mọi tình trạng', 'active' => 'Đang hiệu lực', 'expired' => 'Hết hạn', 'revoked' => 'Đã thu hồi', 'pending_appeal' => 'Đang kháng cáo'] as $value => $name)<option value="{{ $value }}" @selected((string) request('status') === $value)>{{ $name }}</option>@endforeach</select>
    </form>

    <table class="ad-list">
        <thead><tr><th>Người bị phạt</th><th>Mức phạt</th><th>Lý do</th><th>Tình trạng</th><th>Kháng cáo</th></tr></thead>
        <tbody>
        @forelse($sanctions as $sanction)
            <tr>
                <td class="ad-main-cell"><a href="{{ route('admin.sanctions.show', $sanction) }}">{{ $sanction->user?->name ?? 'Người dùng đã xóa' }}</a><small>{{ $sanction->user?->email }}</small></td>
                <td data-l="Mức phạt"><span>{{ $sanction->typeLabel() }}@if($sanction->type !== 'warning')<small>{{ $sanction->durationLabel() }}@if($sanction->expires_at), tới {{ $sanction->expires_at->format('d/m/Y') }}@endif</small>@endif</span></td>
                <td data-l="Lý do" style="max-width:340px"><span class="ad-clamp">{{ $sanction->reason }}</span></td>
                <td data-l="Tình trạng"><span class="ad-st {{ $sanction->isCurrentlyActive() ? 'is-bad' : 'is-off' }}">{{ $sanction->isCurrentlyActive() ? 'Đang hiệu lực' : $sanction->statusLabel() }}</span></td>
                <td data-l="Kháng cáo">{{ $appeals[$sanction->appeal_status] ?? 'Không có' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="ad-none">{{ request('type') || request('status') || request('q') ? 'Không tìm thấy mức phạt nào.' : 'Chưa phạt ai.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $sanctions->links() }}
</x-admin-layout>
