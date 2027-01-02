@php
    $vfLocale = app()->getLocale();
    $vfNow = now('Asia/Ho_Chi_Minh')->locale($vfLocale);
    $vfFolio = match ($vfLocale) {
        'vi' => mb_convert_case($vfNow->isoFormat('dddd'), MB_CASE_TITLE, 'UTF-8').', '.$vfNow->isoFormat('D [tháng] M, YYYY'),
        'ja' => $vfNow->isoFormat('YYYY年M月D日(ddd)'),
        default => $vfNow->isoFormat('dddd, MMMM D, YYYY'),
    };
    $vfUser = auth()->user();
    $vfInitials = $vfUser
        ? collect(preg_split('/\s+/u', trim($vfUser->name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(-2)->implode('')
        : '';
    $vfIcon = [
        'search' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>',
        'user' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c1.3-3.6 4.2-5.4 7.5-5.4s6.2 1.8 7.5 5.4"/></svg>',
    ];
@endphp

{{-- ── Masthead: the paper's nameplate. Scrolls away; the compact bar takes over. ── --}}
<header class="vf-mast" id="vf-mast">
    <div class="container-xl">
        <div class="vf-mast__row">
            <div class="vf-mast__ear vf-mast__ear--left">
                <button type="button" class="vf-icon-btn" data-search-open aria-label="{{ __('Tìm kiếm') }}" aria-keyshortcuts="Control+K Meta+K /">{!! $vfIcon['search'] !!}</button>
            </div>

            {{-- One ticker element: left ear on desktop, its own quiet line on phones --}}
            <div id="vf-ticker" class="vf-ticker"
                 data-ticker="{{ json_encode($ticker ?? ['usd' => null, 'sjc' => null]) }}">
                @include('layouts.partials.ticker-pills')
            </div>

            <a class="vf-wordmark vf-mast__wordmark" href="{{ route('home') }}" aria-label="{{ __('VietFeed, trang chủ') }}">
                Viet<span>Feed</span>
            </a>

            <div class="vf-mast__ear vf-mast__ear--right">
                <button type="button" class="vf-icon-btn vf-search-btn vf-only-lg" data-search-open aria-label="{{ __('Tìm kiếm') }}" aria-keyshortcuts="Control+K Meta+K /">{!! $vfIcon['search'] !!}<kbd class="vf-kbd" data-search-kbd aria-hidden="true">Ctrl K</kbd></button>
                <a href="{{ route('pricing') }}" class="vf-mast__pro vf-only-lg">Pro</a>
                <button id="dark-mode-toggle" type="button" class="vf-theme-toggle" data-theme-toggle aria-label="{{ __('Chế độ tối/sáng') }}">
                    <i class="bi bi-sun-fill icon sun" aria-hidden="true"></i>
                    <i class="bi bi-moon-fill icon moon" aria-hidden="true"></i>
                </button>
                @auth
                    @include('layouts.partials.account-menu', ['initials' => $vfInitials])
                @else
                    <a href="{{ route('login') }}" class="vf-mast__login vf-only-lg">{{ __('Đăng nhập') }}</a>
                    <a href="{{ route('login') }}" class="vf-icon-btn vf-hide-lg" aria-label="{{ __('Đăng nhập') }}">{!! $vfIcon['user'] !!}</a>
                @endauth
            </div>
        </div>

        @if(($vfCover ?? false) || ($vfInside ?? false))
            <div class="gp gp-band" lang="vi">
                <div class="gp-art" aria-hidden="true"></div>
                <p class="gp-issue"><span>Giai phẩm Xuân <b>Đinh Mùi</b></span></p>
            </div>
        @endif

        @php $vfEdition = $currentEdition ?? \App\Content\Edition::VIET_NAM; @endphp
        <div class="vf-mast__folio">
            <span>{{ $vfFolio }}</span>
            <span class="vf-mast__dot" aria-hidden="true">·</span>
            <form method="POST" action="{{ route('edition.switch') }}" class="vf-edition" aria-label="{{ __('Chọn ấn bản') }}">
                @csrf
                <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                <span class="vf-edition__label">{{ __('Ấn bản') }}</span>
                @foreach(\App\Content\Edition::LABELS as $vfKey => $vfLabel)
                    <button type="submit" name="edition" value="{{ $vfKey }}"
                            class="vf-edition__opt {{ $vfEdition === $vfKey ? 'is-on' : '' }}"
                            aria-pressed="{{ $vfEdition === $vfKey ? 'true' : 'false' }}">{{ __($vfLabel) }}</button>
                @endforeach
            </form>
        </div>
        <span class="vf-mast__sentinel" id="vf-mast-sentinel" aria-hidden="true"></span>

        @unless(request()->routeIs('admin.*'))
        <nav class="vf-sections" aria-label="{{ __('Chuyên mục') }}">
            <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'is-active' : '' }}"
               @if(request()->routeIs('home')) aria-current="page" @endif>{{ __('Trang chủ') }}</a>
            <a href="{{ route('study.index') }}" class="{{ request()->routeIs('study.*') ? 'is-active' : '' }}"
               @if(request()->routeIs('study.*')) aria-current="page" @endif>{{ __('Học') }}</a>
            @foreach($navigationCategories as $cat)
                @php $vfOn = request()->is('categories/'.$cat->slug); @endphp
                <a href="{{ route('categories.show', $cat->slug) }}" class="{{ $vfOn ? 'is-active' : '' }}"
                   @if($vfOn) aria-current="page" @endif>{{ __($cat->name) }}</a>
            @endforeach
        </nav>
        @endunless
    </div>
</header>

{{-- ── Compact bar: search · wordmark · controls. Never the section row (DESIGN.md › Interaction). ── --}}
<div class="vf-bar" id="vf-bar" inert>
    <div class="container-xl vf-bar__row">
        <button type="button" class="vf-icon-btn vf-search-btn" data-search-open aria-label="{{ __('Tìm kiếm') }}" aria-keyshortcuts="Control+K Meta+K /">{!! $vfIcon['search'] !!}<kbd class="vf-kbd" data-search-kbd aria-hidden="true">Ctrl K</kbd></button>
        <a class="vf-wordmark vf-bar__wordmark" href="{{ route('home') }}" aria-label="{{ __('VietFeed, trang chủ') }}">Viet<span>Feed</span></a>
        <div class="vf-bar__actions">
            <button type="button" class="vf-theme-toggle" data-theme-toggle aria-label="{{ __('Chế độ tối/sáng') }}">
                <i class="bi bi-sun-fill icon sun" aria-hidden="true"></i>
                <i class="bi bi-moon-fill icon moon" aria-hidden="true"></i>
            </button>
            <a href="{{ route('pricing') }}" class="vf-bar__pro">Pro</a>
            @auth
                <a href="{{ route('profile.edit') }}" class="vf-avatar" aria-label="{{ __('Tài khoản của bạn') }}">{{ $vfInitials }}</a>
            @else
                <a href="{{ route('login') }}" class="vf-icon-btn" aria-label="{{ __('Đăng nhập') }}">{!! $vfIcon['user'] !!}</a>
            @endauth
        </div>
    </div>
</div>

{{-- ── Search overlay (keeps the live-search ids used by app.js) ── --}}
<div class="vf-search" id="vf-search" role="dialog" aria-modal="true" aria-label="{{ __('Tìm kiếm') }}" hidden>
    <div class="vf-search__panel container-xl">
        <div class="position-relative">
            <form action="{{ route('search') }}" method="GET" class="vf-search__form" autocomplete="off" role="search">
                {!! $vfIcon['search'] !!}
                <input id="live-search-input" type="text" inputmode="search" enterkeyhint="search" name="q"
                       placeholder="{{ __('Tìm bài viết, chủ đề, tờ báo…') }}" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off"
                       aria-label="{{ __('Tìm kiếm') }}">
                <button type="button" class="vf-search__close" data-search-close aria-label="{{ __('Đóng tìm kiếm') }}">{{ __('Đóng') }}</button>
            </form>
            <div id="live-search-results" style="display:none"></div>
        </div>
    </div>
</div>
