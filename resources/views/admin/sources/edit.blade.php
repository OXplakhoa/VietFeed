<x-admin-layout>
    <x-slot name="title">Sửa nguồn tin — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.sources.index') }}">‹ Nguồn tin</a>
    <header class="ad-head"><h1>{{ $source->name }}</h1></header>

    <form action="{{ route('admin.sources.update', $source) }}" method="POST" class="ad-form ad-plain">
        @csrf @method('PUT')
        @include('admin.sources._form')
        <div class="ad-row"><button class="ad-btn ad-go">Lưu thay đổi</button><a class="ad-more" href="{{ route('admin.sources.index') }}">Hủy</a><button class="ad-txt ad-bad ad-end" form="ad-delete">Xóa nguồn tin</button></div>
    </form>
    <form id="ad-delete" action="{{ route('admin.sources.destroy', $source) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Nguồn tin sẽ bị xóa. Các bài đã lấy vẫn được giữ.')">@csrf @method('DELETE')</form>
</x-admin-layout>
