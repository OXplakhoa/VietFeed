@foreach($menu as $group => $items)
    @if($group)<h2>{{ $group }}</h2>@endif
    @foreach($items as $item)
        <a href="{{ $item['url'] }}" @if($item['current']) aria-current="page" @endif @if($item['key']) data-alt="{{ $item['key'] }}" aria-keyshortcuts="Alt+{{ $item['key'] }}" @endif>
            <x-admin-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
            <span class="ad-n" data-count="{{ $item['of'] }}" @if(! $item['count']) hidden @endif>{{ $item['count'] }}</span>
            @if($item['key'])<kbd>Alt {{ $item['key'] }}</kbd>@endif
        </a>
    @endforeach
@endforeach
<div class="ad-foot">
    <button type="button" class="ad-ic" data-theme-toggle aria-label="Đổi sáng, tối"><x-admin-icon name="sun" /><x-admin-icon name="moon" /></button>
    <a class="ad-ic" href="{{ route('home') }}" aria-label="Về trang báo" title="Về trang báo"><x-admin-icon name="back" /></a>
    <button type="button" class="ad-ic ad-help" data-ad="help" aria-label="Phím tắt" aria-keyshortcuts="?" title="Phím tắt (?)"><x-admin-icon name="keys" /></button>
</div>
