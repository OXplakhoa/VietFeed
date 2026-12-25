<x-admin-layout>
    <x-slot name="title">Thêm chủ đề — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.categories.index') }}">‹ Chủ đề</a>
    <header class="ad-head"><h1>Thêm chủ đề</h1></header>

    <form action="{{ route('admin.categories.store') }}" method="POST" class="ad-form ad-plain">
        @csrf
        @include('admin.categories._form')
        <div class="ad-row"><button class="ad-btn ad-go">Thêm chủ đề</button><a class="ad-more" href="{{ route('admin.categories.index') }}">Hủy</a></div>
    </form>
</x-admin-layout>
