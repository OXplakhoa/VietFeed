<x-admin-layout>
    <x-slot name="title">Bài viết — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Bài viết</h1><p>{{ number_format($articles->total(), 0, ',', '.') }} bài</p></header>

    <form method="GET" action="{{ route('admin.articles.index') }}" class="ad-tools" role="search">
        <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm trong tiêu đề, mô tả" aria-label="Tìm trong tiêu đề, mô tả">
        <select name="category" class="form-select" aria-label="Chủ đề"><option value="">Mọi chủ đề</option>@foreach($categories as $cat)<option value="{{ $cat->slug }}" @selected(request('category') == $cat->slug)>{{ $cat->name }}</option>@endforeach</select>
        <select name="source" class="form-select" aria-label="Nguồn tin"><option value="">Mọi nguồn tin</option>@foreach($sources as $src)<option value="{{ $src->id }}" @selected(request('source') == $src->id)>{{ $src->name }}</option>@endforeach</select>
        <select name="sort" class="form-select" aria-label="Sắp xếp">@foreach(['' => 'Mới nhất', 'boosts' => 'Boost nhiều nhất', 'bookmarks' => 'Lưu nhiều nhất'] as $value => $name)<option value="{{ $value }}" @selected((string) request('sort') === $value)>{{ $name }}</option>@endforeach</select>
        <label class="ad-row">Từ <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control" style="width:auto"></label>
        <label class="ad-row">đến <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control" style="width:auto"></label>
        <button class="ad-btn">Lọc</button>
        @if(array_filter(request()->only(['q', 'category', 'source', 'date_from', 'date_to', 'sort'])))<a class="ad-txt" href="{{ route('admin.articles.index') }}">Xóa bộ lọc</a>@endif
    </form>
    {{-- The checked rows belong to this form through their form attribute. --}}
    <form id="ad-many" method="POST" action="{{ route('admin.articles.bulk-destroy') }}" class="ad-tools" data-bulk hidden onsubmit="vfConfirmForm(event, this, 'Các bài đã chọn sẽ bị xóa vĩnh viễn.')">
        @csrf
        <button class="ad-btn">Xóa <span data-n>0</span> bài đã chọn</button>
    </form>

    <table class="ad-list">
        <thead><tr><th><input type="checkbox" class="ad-pick" data-all aria-label="Chọn mọi bài trên trang này"></th><th>Bài viết</th><th>Chủ đề</th><th>Nguồn tin</th><th>Độc giả</th><th>Ngày đăng</th><th><span class="visually-hidden">Hành động</span></th></tr></thead>
        <tbody>
        @forelse($articles as $a)
            <tr>
                <td><input type="checkbox" class="ad-pick" name="ids[]" value="{{ $a->id }}" form="ad-many" aria-label="Chọn bài {{ $a->title }}"></td>
                <td class="ad-main-cell"><a class="ad-clamp" href="{{ route('admin.articles.show', $a) }}">{{ $a->title }}</a></td>
                <td data-l="Chủ đề">{{ $a->category_name }}</td>
                <td data-l="Nguồn tin">{{ $a->source_name }}</td>
                <td data-l="Độc giả"><span class="text-nowrap">{{ $a->boosts_count }} Boost, {{ $a->bookmarks_count }} lưu</span></td>
                <td data-l="Ngày đăng">{{ $a->published_at?->format('d/m/Y') ?? 'Không rõ' }}</td>
                <td class="ad-acts">
                    <a class="ad-txt" href="{{ route('admin.articles.edit', $a) }}">Sửa</a>
                    <form action="{{ route('admin.articles.destroy', $a) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Bài viết này sẽ bị xóa vĩnh viễn.')">@csrf @method('DELETE')<button class="ad-txt ad-bad">Xóa</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="ad-none">Không tìm thấy bài viết nào.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $articles->links() }}
</x-admin-layout>
