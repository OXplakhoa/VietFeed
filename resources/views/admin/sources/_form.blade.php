@php $src = $source ?? null; @endphp
@foreach([
    ['name', 'Tên nguồn tin', 'text', 'VnExpress, Công nghệ', true], ['url', 'Trang báo', 'url', 'https://vnexpress.net', true],
    ['feed_url', 'Địa chỉ RSS để lấy tin', 'url', 'https://vnexpress.net/rss/cong-nghe.rss', true], ['logo_url', 'Địa chỉ logo (không bắt buộc)', 'url', 'https://', false],
] as [$field, $label, $type, $example, $required])
    <label class="ad-field">{{ $label }}<input type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $src?->$field) }}" class="ad-input" placeholder="{{ $example }}" @required($required)>@error($field)<small class="ad-err">{{ $message }}</small>@enderror</label>
@endforeach
<div class="ad-cols">
    <label class="ad-field">Chủ đề<select name="category_id" class="form-select" required><option value="">Chọn chủ đề</option>@foreach($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id', $src?->category_id) == $cat->id)>{{ $cat->name }}</option>@endforeach</select>@error('category_id')<small class="ad-err">{{ $message }}</small>@enderror</label>
    <label class="ad-field">Độ uy tín<select name="prestige" class="form-select">@foreach([5 => 'Rất cao, như VnExpress, Tuổi Trẻ', 4 => 'Cao, như Thanh Niên, Dân Trí', 3 => 'Trung bình', 2 => 'Thấp', 1 => 'Rất thấp'] as $value => $label)<option value="{{ $value }}" @selected(old('prestige', $src?->prestige ?? 3) == $value)>{{ $label }}</option>@endforeach</select></label>
</div>
<div><input type="hidden" name="is_active" value="0"><label class="ad-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $src?->is_active ?? true))>Bật nguồn tin và tự lấy bài mới</label></div>
