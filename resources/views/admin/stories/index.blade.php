<x-admin-layout>
    <x-slot name="title">Tóm tắt Story — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Tóm tắt Story</h1><p>50 Story mới nhất</p></header>

    <table class="ad-list">
        <thead><tr><th>Story</th><th>Bài viết</th><th>Bản tóm tắt</th><th>Đang hiện cho độc giả</th></tr></thead>
        <tbody>
        @forelse($stories as $story)
            <tr>
                <td class="ad-main-cell"><a href="{{ route('admin.stories.show', $story['id']) }}">{{ $story['title'] }}</a><small>Phiên bản {{ $story['version'] }}</small></td>
                <td data-l="Bài viết">{{ $story['articles'] }}</td>
                <td data-l="Bản tóm tắt">{{ $story['state_label'] }}</td><td data-l="Đang hiện">{{ $story['published'] }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="ad-none">Chưa có Story.</td></tr>
        @endforelse
        </tbody>
    </table>
</x-admin-layout>
