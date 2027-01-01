<x-admin-layout>
    <x-slot name="title">Sửa bài viết — Quản trị VietFeed</x-slot>

    <a class="ad-back" href="{{ route('admin.articles.show', $article) }}">‹ {{ Str::limit($article->title, 60) }}</a>
    <header class="ad-head"><h1>Sửa bài viết</h1></header>

    <form action="{{ route('admin.articles.update', $article) }}" method="POST" class="ad-form ad-plain">
        @csrf @method('PUT')
        <label class="ad-field">Tiêu đề<input name="title" value="{{ old('title', $article->title) }}" class="ad-input" required>@error('title')<small class="ad-err">{{ $message }}</small>@enderror</label>
        <label class="ad-field">Mô tả<textarea name="description" rows="5" class="ad-input">{{ old('description', $article->description) }}</textarea>@error('description')<small class="ad-err">{{ $message }}</small>@enderror</label>
        <label class="ad-field">Địa chỉ ảnh<input type="url" name="image_url" value="{{ old('image_url', $article->image_url) }}" class="ad-input">@error('image_url')<small class="ad-err">{{ $message }}</small>@enderror</label>
        @if($article->image_url)<img class="ad-photo" src="{{ $article->image_url }}" alt="Ảnh đang dùng">@endif
        <div class="ad-cols">
            <label class="ad-field">Chủ đề<select name="category_id" class="form-select">@unless($article->category_id)<option value="">{{ $article->category_name }}</option>@endunless @foreach($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id', $article->category_id) == $cat->id)>{{ $cat->name }}</option>@endforeach</select>@error('category_id')<small class="ad-err">{{ $message }}</small>@enderror</label>
            <label class="ad-field">Nguồn tin<select name="source_id" class="form-select">@unless($article->source_id)<option value="">{{ $article->source_name }}</option>@endunless @foreach($sources as $src)<option value="{{ $src->id }}" @selected(old('source_id', $article->source_id) == $src->id)>{{ $src->name }}</option>@endforeach</select>@error('source_id')<small class="ad-err">{{ $message }}</small>@enderror</label>
        </div>
        <label class="ad-field">Ngày đăng<input type="datetime-local" name="published_at" value="{{ old('published_at', $article->published_at?->format('Y-m-d\TH:i')) }}" class="ad-input">@error('published_at')<small class="ad-err">{{ $message }}</small>@enderror</label>
        <div><input type="hidden" name="season_off" value="0"><label class="ad-check"><input type="checkbox" name="season_off" value="1" @checked(old('season_off', $article->season_off))>Không trang trí theo mùa ở bài này (dành cho tin buồn)</label></div>
        <div class="ad-row"><button class="ad-btn ad-go">Lưu thay đổi</button><a class="ad-more" href="{{ route('admin.articles.index') }}">Hủy</a><button class="ad-txt ad-bad ad-end" form="ad-delete">Xóa bài viết</button></div>
    </form>
    <form id="ad-delete" action="{{ route('admin.articles.destroy', $article) }}" method="POST" onsubmit="vfConfirmForm(event, this, 'Bài viết này sẽ bị xóa vĩnh viễn.')">@csrf @method('DELETE')</form>
</x-admin-layout>
