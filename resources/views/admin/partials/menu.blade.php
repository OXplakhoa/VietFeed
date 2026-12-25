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
    <button type="button" class="ad-txt" data-theme-toggle>Đổi sáng, tối</button>
    <a class="ad-txt" href="{{ route('home') }}">Về trang báo</a>
    <button type="button" class="ad-txt ad-help" data-ad="help">Phím tắt <kbd>?</kbd></button>
</div>
