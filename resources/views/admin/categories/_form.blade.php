@php $cat = $category ?? null; @endphp
<label class="ad-field">Tên chủ đề<input name="name" id="cat-name" value="{{ old('name', $cat?->name) }}" class="ad-input" placeholder="Công nghệ" required>@error('name')<small class="ad-err">{{ $message }}</small>@enderror</label>
<label class="ad-field">Tên trên địa chỉ web<input name="slug" id="cat-slug" value="{{ old('slug', $cat?->slug) }}" class="ad-input" placeholder="cong-nghe" required @if($cat) data-manual="1" @endif><small>Chữ thường không dấu, số và dấu gạch ngang.</small>@error('slug')<small class="ad-err">{{ $message }}</small>@enderror</label>
<div><input type="hidden" name="is_active" value="0"><label class="ad-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $cat?->is_active ?? true))>Hiện chủ đề và các bài trong đó cho độc giả</label></div>

@push('scripts')
<script>
// Auto-slug from name — only fills if slug is still empty
document.getElementById('cat-name')?.addEventListener('input', function () {
    const slugField = document.getElementById('cat-slug');
    if (slugField && !slugField.dataset.manual) {
        slugField.value = this.value
            .toLowerCase()
            .normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }
});
document.getElementById('cat-slug')?.addEventListener('input', function () {
    this.dataset.manual = '1';
});
</script>
@endpush
