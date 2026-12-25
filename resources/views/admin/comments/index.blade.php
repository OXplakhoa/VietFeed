<x-admin-layout>
    <x-slot name="title">Bình luận — Quản trị VietFeed</x-slot>

    <header class="ad-head"><h1>Bình luận</h1><p>{{ number_format($comments->total(), 0, ',', '.') }} bình luận</p></header>

    <div class="ad-tools">
        <form method="GET" action="{{ route('admin.comments.index') }}" role="search">
            <input type="hidden" name="show" value="{{ request('show') }}">
            <input type="search" name="q" value="{{ request('q') }}" class="ad-input" placeholder="Tìm trong nội dung" aria-label="Tìm trong nội dung bình luận">
        </form>
        <nav class="ad-tabs" aria-label="Lọc bình luận">
            @foreach(['' => 'Tất cả', 'visible' => 'Đang hiện', 'hidden' => 'Đang ẩn'] as $value => $name)
                <a href="{{ route('admin.comments.index', array_filter(['q' => request('q'), 'show' => $value])) }}" @if((string) request('show') === $value) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
        </nav>
        {{-- The checked rows belong to this form through their form attribute. --}}
        <form id="ad-many" method="POST" action="{{ route('admin.comments.visibility') }}" class="ad-row" data-bulk hidden>
            @csrf
            <button class="ad-btn" name="hidden" value="1">Ẩn <span data-n>0</span> bình luận</button>
            <button class="ad-txt" name="hidden" value="0">Hiện lại</button>
        </form>
    </div>

    <table class="ad-list ad-tight">
        <thead><tr>
            <th><input type="checkbox" class="ad-pick" data-all aria-label="Chọn mọi bình luận trên trang này"></th>
            <th>Bình luận</th><th>Người viết</th><th>Bài viết</th><th>Tình trạng</th><th><span class="visually-hidden">Hành động</span></th>
        </tr></thead>
        <tbody>
        @forelse($comments as $c)
            <tr>
                <td><label class="ad-tap"><input type="checkbox" class="ad-pick" name="ids[]" value="{{ $c->id }}" form="ad-many" aria-label="Chọn bình luận của {{ $c->user?->name ?? 'người dùng đã xóa' }}"></label></td>
                <td class="ad-main-cell"><span class="ad-clamp {{ $c->is_hidden ? 'ad-off' : '' }}">{{ $c->body }}</span><small><span class="ad-phone">{{ $c->user?->name ?? 'Người dùng đã xóa' }}, </span>{{ $c->parent_id ? 'trả lời ' : '' }}{{ $c->created_at->locale('vi')->diffForHumans() }}@if($c->is_hidden)<span class="ad-phone">, {{ $c->hidden_by_sanction_id ? 'ẩn do xử phạt' : 'đang ẩn' }}</span>@endif</small></td>
                <td data-l="Người viết">{{ $c->user?->name ?? 'Người dùng đã xóa' }}</td>
                <td data-l="Bài viết" class="ad-where" style="max-width:240px">@if($c->article)<a class="ad-clamp" href="{{ route('articles.show', $c->article->slug) }}" target="_blank">{{ $c->article->title }}</a>@else Đã bị xóa @endif</td>
                <td data-l="Tình trạng"><span class="ad-st {{ $c->is_hidden ? 'is-off' : 'is-ok' }}">{{ $c->is_hidden ? ($c->hidden_by_sanction_id ? 'Ẩn do xử phạt' : 'Đang ẩn') : 'Đang hiện' }}</span></td>
                <td class="ad-acts">
                    @if($c->hidden_by_sanction_id)
                        @can(\App\Authorization\Permissions::MODERATION)<a class="ad-txt" href="{{ route('admin.sanctions.show', $c->hidden_by_sanction_id) }}">Xem mức phạt</a>@endcan
                    @else
                        <form action="{{ route('admin.comments.visibility') }}" method="POST">
                            @csrf <input type="hidden" name="ids[]" value="{{ $c->id }}">
                            <button class="ad-txt" name="hidden" value="{{ $c->is_hidden ? 0 : 1 }}">{{ $c->is_hidden ? 'Hiện lại' : 'Ẩn' }}</button>
                        </form>
                    @endif
                    <form action="{{ route('admin.comments.destroy', $c) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Xóa hẳn bình luận này cùng mọi trả lời của nó? Việc này không hoàn tác được, nếu chưa chắc thì nên ẩn.')">
                        @csrf @method('DELETE')
                        <button class="ad-txt ad-bad">Xóa hẳn</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="ad-none">{{ request('q') || request('show') ? 'Không có bình luận nào khớp.' : 'Chưa có bình luận nào.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $comments->links() }}
</x-admin-layout>
