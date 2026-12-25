<x-admin-layout>
    <x-slot name="title">Nguồn tin — Quản trị VietFeed</x-slot>
    @php $states = ['healthy' => ['Ổn định', 'ok'], 'warning' => ['Cần để ý', 'slow'], 'failed' => ['Lỗi', 'bad'], 'stale' => ['Lâu không có tin', 'slow'], 'critical' => ['Lỗi nhiều lần', 'bad'], 'disabled' => ['Đang tắt', 'off'], 'never_fetched' => ['Chưa lấy lần nào', 'off']]; @endphp

    <header class="ad-head"><h1>Nguồn tin</h1><p>{{ $sources->total() }} nguồn</p><a class="ad-btn ad-go ad-end" href="{{ route('admin.sources.create') }}">Thêm nguồn</a></header>
    @include('admin.sources.tabs')

    <form method="GET" action="{{ route('admin.sources.index') }}" class="ad-tools" role="search">
        <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm nguồn tin" aria-label="Tìm nguồn tin">
        <select name="sort" class="form-select" aria-label="Sắp xếp" onchange="this.form.submit()">@foreach(['name' => 'Theo tên', 'articles_count' => 'Theo số bài', 'last_fetched_at' => 'Theo lần lấy tin'] as $value => $name)<option value="{{ $value }}" @selected(request('sort', 'name') === $value)>{{ $name }}</option>@endforeach</select>
        <select name="dir" class="form-select" aria-label="Thứ tự" onchange="this.form.submit()">@foreach(['asc' => 'Tăng dần', 'desc' => 'Giảm dần'] as $value => $name)<option value="{{ $value }}" @selected(request('dir', 'asc') === $value)>{{ $name }}</option>@endforeach</select>
    </form>

    <table class="ad-list">
        <thead><tr><th>Nguồn tin</th><th>Chủ đề</th><th>Bài viết</th><th>Tình trạng</th><th>Lấy tin lần cuối</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
        <tbody>
        @forelse($sources as $src)
            <tr>
                <td class="ad-main-cell"><a href="{{ route('admin.sources.show', $src) }}">{{ $src->name }}</a><small>{{ Str::limit($src->feed_url, 60) }}</small></td>
                <td data-l="Chủ đề">{{ $src->category->name ?? 'Chưa có' }}</td>
                <td data-l="Bài viết">{{ number_format($src->articles_count, 0, ',', '.') }}</td>
                <td data-l="Tình trạng"><span class="ad-st is-{{ ($states[$src->health_status] ?? ['', 'off'])[1] }}">{{ ($states[$src->health_status] ?? ['Không rõ'])[0] }}</span></td>
                <td data-l="Lần cuối">{{ $src->last_fetched_at ? $src->last_fetched_at->locale('vi')->diffForHumans() : 'Chưa lấy' }}</td>
                <td class="ad-acts">
                    <a class="ad-txt" href="{{ route('admin.sources.edit', $src) }}">Sửa</a>
                    <form action="{{ route('admin.sources.toggle-active', $src) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $src->is_active ? 0 : 1 }}"><button class="ad-txt">{{ $src->is_active ? 'Tắt' : 'Bật' }}</button></form>
                    <form action="{{ route('admin.sources.destroy', $src) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Nguồn tin sẽ bị xóa. Các bài đã lấy vẫn được giữ.')">@csrf @method('DELETE')<button class="ad-txt ad-bad">Xóa</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="ad-none">Không có nguồn tin nào.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $sources->links() }}
</x-admin-layout>
