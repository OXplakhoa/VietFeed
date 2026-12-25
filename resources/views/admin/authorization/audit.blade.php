<x-admin-layout>
    <x-slot name="title">Nhật ký phân quyền — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Nhật ký phân quyền</h1><p>30 ngày qua</p></header>
    @if($events === null)
        <p class="ad-alert" role="status">Nhật ký phân quyền hiện không khả dụng.</p>
    @else
    <table class="ad-list">
        <thead><tr><th>Tài khoản</th><th>Thay đổi</th><th>Người thực hiện</th><th>Lý do</th><th>Lúc</th></tr></thead>
        <tbody>
        @forelse($events as $event)
            <tr>
                <td class="ad-main-cell" title="{{ $event['target_id'] }}">{{ $people[$event['target_id']] }}</td>
                <td data-l="Thay đổi"><span>@forelse($event['changes'] as $change){{ $change }}@if(! $loop->last)<br>@endif @empty Không thay đổi @endforelse</span></td>
                <td data-l="Người làm" title="{{ $event['actor_id'] }}">{{ $people[$event['actor_id']] }}</td>
                <td data-l="Lý do">{{ $event['reason'] }}</td>
                <td data-l="Lúc" class="text-nowrap">{{ \Carbon\CarbonImmutable::parse($event['occurred_at'])->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') }}</td>
            </tr>
        @empty<tr><td colspan="5" class="ad-none">Không có thay đổi quyền nào.</td></tr>@endforelse
        </tbody>
    </table>
    @endif
</x-admin-layout>
