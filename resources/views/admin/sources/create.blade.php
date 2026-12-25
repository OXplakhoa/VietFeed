<x-admin-layout>
    <x-slot name="title">Thêm nguồn tin — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.sources.index') }}">‹ Nguồn tin</a>
    <header class="ad-head"><h1>Thêm nguồn tin</h1></header>

    <form action="{{ route('admin.sources.store') }}" method="POST" class="ad-form ad-plain">
        @csrf
        @include('admin.sources._form')
        <div class="ad-row"><button class="ad-btn ad-go">Thêm nguồn tin</button><a class="ad-more" href="{{ route('admin.sources.index') }}">Hủy</a></div>
    </form>
</x-admin-layout>
