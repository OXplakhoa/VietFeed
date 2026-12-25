<x-admin-layout>
    <x-slot name="title">Tài khoản — Quản trị VietFeed</x-slot>
    @php $link = fn (array $change) => route('admin.users.index', array_filter([...['q' => request('q'), 'plan' => request('plan'), 'synthetic' => $synthetic ? 1 : null], ...$change])); @endphp

    <header class="ad-head"><h1>Tài khoản</h1><p>{{ number_format($users->total(), 0, ',', '.') }} người</p></header>

    <div class="ad-tools">
        <form method="GET" action="{{ route('admin.users.index') }}" role="search">
            @if($synthetic)<input type="hidden" name="synthetic" value="1">@endif
            <input type="hidden" name="plan" value="{{ request('plan') }}">
            <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm theo tên hoặc email" aria-label="Tìm theo tên hoặc email">
        </form>
        <nav class="ad-tabs" aria-label="Lọc tài khoản">
            <a href="{{ $link(['plan' => null, 'synthetic' => null]) }}" @if(request('plan') !== 'pro' && ! $synthetic) aria-current="true" @endif>Tất cả</a>
            <a href="{{ $link(['plan' => 'pro', 'synthetic' => null]) }}" @if(request('plan') === 'pro' && ! $synthetic) aria-current="true" @endif>Đang dùng Pro</a>
            <a href="{{ $link(['plan' => null, 'synthetic' => 1]) }}" @if($synthetic) aria-current="true" @endif>Tài khoản mẫu</a>
        </nav>
    </div>

    <table class="ad-list">
        <thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Gói đọc</th><th>Hoạt động</th><th>Tham gia</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
        <tbody>
        @forelse($users as $u)
            @php $pass = $u->reading_pass_allowance; @endphp
            <tr>
                <td class="ad-main-cell">{{ $u->name }}@if($u->is(auth()->user())) <span class="ad-mut">(bạn)</span>@endif<small>{{ $u->email }}@if(! $u->hasVerifiedEmail()), chưa xác minh @endif</small></td>
                <td data-l="Vai trò">{{ $u->isSuperAdmin() ? 'Quản trị toàn quyền' : ($u->isAdmin() ? 'Quản trị' : 'Người đọc') }}</td>
                <td data-l="Gói đọc"><span>{{ $u->isPro() ? 'Pro' : 'Miễn phí' }}<small>{{ $pass['limit'] === -1 ? 'Không giới hạn' : 'Đã mở '.$pass['used'].' trên '.$pass['limit'].' bài '.($u->hasVerifiedEmail() ? 'trong 5 giờ' : 'hôm nay') }}@if($u->stripeCustomerUrl()), <a href="{{ $u->stripeCustomerUrl() }}" target="_blank" rel="noopener">xem trên Stripe</a>@endif</small></span></td>
                <td data-l="Hoạt động">{{ $u->comments_count }} bình luận, {{ $u->bookmarks_count }} bài lưu</td>
                <td data-l="Tham gia">{{ $u->created_at->format('d/m/Y') }}</td>
                <td class="ad-acts">
                    @can(\App\Authorization\Permissions::MANAGE_USER, $u)
                    <a class="ad-txt" href="{{ route('admin.users.edit', $u) }}">Sửa</a>
                    <form action="{{ route('admin.users.destroy', $u) }}" method="POST" onsubmit="vfConfirmForm(event, this, @js('Tài khoản '.$u->name.' sẽ bị khóa ngay và xóa vĩnh viễn sau '.\App\Accounts\AccountLifecycle::recoveryDays().' ngày. Trong thời gian đó chỉ quản trị viên khôi phục được.'))">@csrf @method('DELETE')<button class="ad-txt ad-bad">Xóa</button></form>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="ad-none">Không tìm thấy tài khoản nào.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $users->links() }}
</x-admin-layout>
