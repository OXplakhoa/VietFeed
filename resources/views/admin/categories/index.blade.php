<x-admin-layout>
    <x-slot name="title">Chủ đề — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Chủ đề</h1><p>{{ $categories->total() }} chủ đề</p><a class="ad-btn ad-go ad-end" href="{{ route('admin.categories.create') }}">Thêm chủ đề</a></header>

    <form method="GET" action="{{ route('admin.categories.index') }}" class="ad-tools" role="search">
        <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm chủ đề" aria-label="Tìm chủ đề">
        <select name="status" class="form-select" aria-label="Tình trạng" onchange="this.form.submit()">@foreach(['' => 'Mọi tình trạng', 'active' => 'Đang hiện', 'inactive' => 'Đã tắt'] as $value => $name)<option value="{{ $value }}" @selected((string) request('status') === $value)>{{ $name }}</option>@endforeach</select>
        <select name="sort" class="form-select" aria-label="Sắp xếp" onchange="this.form.submit()">@foreach(['name' => 'Theo tên', 'articles_count' => 'Theo số bài'] as $value => $name)<option value="{{ $value }}" @selected(request('sort', 'name') === $value)>{{ $name }}</option>@endforeach</select>
        <select name="dir" class="form-select" aria-label="Thứ tự" onchange="this.form.submit()">@foreach(['asc' => 'Tăng dần', 'desc' => 'Giảm dần'] as $value => $name)<option value="{{ $value }}" @selected(request('dir', 'asc') === $value)>{{ $name }}</option>@endforeach</select>
    </form>

    <table class="ad-list">
        <thead><tr><th>Chủ đề</th><th>Bài viết</th><th>Nguồn tin</th><th>Tình trạng</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
        <tbody>
        @forelse($categories as $cat)
            <tr>
                <td class="ad-main-cell">{{ $cat->name }}<small>/{{ $cat->slug }}</small></td>
                <td data-l="Bài viết">{{ number_format($cat->articles_count, 0, ',', '.') }}</td>
                <td data-l="Nguồn tin">{{ $cat->sources_count }}</td>
                <td data-l="Tình trạng"><span class="ad-st {{ $cat->is_active ? 'is-ok' : 'is-off' }}">{{ $cat->is_active ? 'Đang hiện' : 'Đã tắt' }}</span></td>
                <td class="ad-acts">
                    <a class="ad-txt" href="{{ route('admin.categories.edit', $cat) }}">Sửa</a>
                    <form action="{{ route('admin.categories.toggle-active', $cat) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $cat->is_active ? 0 : 1 }}"><button class="ad-txt">{{ $cat->is_active ? 'Tắt' : 'Bật' }}</button></form>
                    <form action="{{ route('admin.categories.destroy', $cat) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Chủ đề này sẽ bị xóa vĩnh viễn.')">@csrf @method('DELETE')<button class="ad-txt ad-bad">Xóa</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="ad-none">Không có chủ đề nào.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $categories->links() }}
</x-admin-layout>
