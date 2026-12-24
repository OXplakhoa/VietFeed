<x-admin-layout>
    <x-slot name="title">{{ Str::limit($article->title, 40) }} — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.articles.index') }}">‹ Bài viết</a>
    <header class="ad-head"><h1>{{ $article->title }}</h1>
        <div class="ad-row ad-end"><a href="{{ route('admin.articles.edit', $article) }}" class="ad-btn ad-go">Sửa</a><a href="{{ route('articles.show', $article->slug) }}" target="_blank" class="ad-btn">Xem trên trang báo</a></div>
    </header>

    <div class="ad-case">
        <div>
            @if($article->image_url)<img class="ad-photo" src="{{ $article->image_url }}" alt="">@endif
            <section><p>{{ $article->description }}</p></section>
            <section><h2>{{ $article->comments->count() }} bình luận</h2>
                <ul class="ad-lines">@forelse($article->comments as $c)
                    <li class="{{ $c->is_hidden ? 'ad-off' : '' }}"><b>{{ $c->user?->name ?? 'Người dùng đã xóa' }}</b> {{ $c->body }}<small>{{ $c->created_at->locale('vi')->diffForHumans() }}{{ $c->is_hidden ? ', đang ẩn' : '' }}</small>
                        @can(\App\Authorization\Permissions::COMMENTS)
                        @unless($c->hidden_by_sanction_id)<form action="{{ route('admin.comments.visibility') }}" method="POST">@csrf<input type="hidden" name="ids[]" value="{{ $c->id }}"><button class="ad-txt" name="hidden" value="{{ $c->is_hidden ? 0 : 1 }}">{{ $c->is_hidden ? 'Hiện lại' : 'Ẩn' }}</button></form>@endunless
                        @endcan</li>
                @empty<li class="ad-mut">Chưa có bình luận.</li>@endforelse</ul>
            </section>
        </div>
        <aside><section><h2>Thông tin</h2>
            <dl class="ad-facts">
                @foreach(['Chủ đề' => $article->category_name, 'Nguồn tin' => $article->source_name, 'Ngày đăng' => $article->published_at?->timezone('Asia/Ho_Chi_Minh')->format('H:i, d/m/Y') ?? '—', 'Boost' => $article->boosts_count, 'Lượt mở bài' => $article->unlocks_count, 'Được lưu' => $article->bookmarks_count] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
            <p class="ad-mut ad-break">Bài gốc: <a href="{{ $article->original_url }}" target="_blank" rel="noopener">{{ Str::limit($article->original_url, 80) }}</a></p>
        </section></aside>
    </div>
</x-admin-layout>
