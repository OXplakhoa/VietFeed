<x-admin-layout>
    <x-slot name="title">Sửa chủ đề — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.categories.index') }}">‹ Chủ đề</a>
    <header class="ad-head"><h1>{{ $category->name }}</h1></header>

    <form action="{{ route('admin.categories.update', $category) }}" method="POST" class="ad-form ad-plain">
        @csrf @method('PUT')
        @include('admin.categories._form')
        <div class="ad-row"><button class="ad-btn ad-go">Lưu thay đổi</button><a class="ad-more" href="{{ route('admin.categories.index') }}">Hủy</a>@if($category->articles_count == 0 && $category->sources_count == 0)<button class="ad-txt ad-bad ad-end" form="ad-delete">Xóa chủ đề</button>@endif</div>
    </form>
    <form id="ad-delete" action="{{ route('admin.categories.destroy', $category) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Chủ đề này sẽ bị xóa vĩnh viễn.')">@csrf @method('DELETE')</form>
</x-admin-layout>
