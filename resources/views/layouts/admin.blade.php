<!DOCTYPE html>
<html lang="vi">
<head>
    <script>
        (function () {
            document.documentElement.classList.add('js');
            try { document.documentElement.setAttribute('data-theme', localStorage.getItem('vf-theme') || 'dark'); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'dark'); }
        })();
    </script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Quản trị VietFeed' }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=laravel-2">
    @include('layouts.partials.pwa-head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600..800;1,500..600&family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;1,400&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/css/admin.css'])
    @stack('styles')
</head>
<body class="ad" data-find="{{ route('admin.find') }}">
<a class="ad-skip" href="#ad-main">Tới nội dung chính</a>

<header class="ad-bar">
    <a class="ad-logo" href="{{ route('admin.dashboard') }}">Viet<b>Feed</b></a>
    <button type="button" data-ad="find" aria-label="Tìm nhanh"><x-admin-icon name="find" /></button>
    <button type="button" data-ad="menu" aria-label="Mở menu"><x-admin-icon name="menu" /></button>
</header>

<nav class="ad-nav" aria-label="Quản trị">
    <a class="ad-logo" href="{{ route('admin.dashboard') }}" aria-label="VietFeed, trang quản trị">Viet<b>Feed</b></a>
    <button type="button" class="ad-find" data-ad="find"><x-admin-icon name="find" /><span>Tìm nhanh</span><kbd>Ctrl K</kbd></button>
    @include('admin.partials.menu')
</nav>

<main class="ad-main" id="ad-main" tabindex="-1">
    @if(session('error') || $errors->any())
        <p class="ad-alert" role="alert">{{ session('error') ?? $errors->first() }}</p>
    @endif
    {{ $slot }}
</main>

@if(session('success'))
    <p id="ad-flash" hidden @if(session('undo')) data-undo="{{ json_encode(session('undo')) }}" @endif>{{ session('success') }}</p>
@endif
<div id="toast-container"></div>

<dialog class="ad-dialog ad-drawer" id="ad-menu" aria-label="Menu quản trị"><nav class="ad-nav">@include('admin.partials.menu')</nav></dialog>

<dialog class="ad-dialog ad-finder" id="ad-finder" aria-label="Tìm nhanh">
    <input type="search" placeholder="Tìm trang, người, nguồn tin, bài viết" autocomplete="off" aria-controls="ad-hits" aria-label="Tìm trang, người, nguồn tin, bài viết">
    <ul id="ad-hits"></ul>
</dialog>

<dialog class="ad-dialog ad-keys" id="ad-keys" aria-labelledby="ad-keys-title">
    <h2 id="ad-keys-title">Phím tắt</h2>
    <dl class="ad-facts">
        @foreach(collect($menu)->flatten(1)->whereNotNull('key')->sortBy('key') as $item)
            <div><dt>{{ $item['label'] }}</dt><dd><kbd>Alt {{ $item['key'] }}</kbd></dd></div>
        @endforeach
        @foreach(['Tìm trang, người, bài viết' => 'Ctrl K', 'Việc sau, việc trước' => 'J, K', 'Chọn quyết định' => '1 đến 7', 'Xác nhận quyết định' => 'Ctrl Enter', 'Hoàn tác' => 'Z', 'Mở bảng này' => '?'] as $what => $key)
            <div><dt>{{ $what }}</dt><dd><kbd>{{ $key }}</kbd></dd></div>
        @endforeach
    </dl>
    <form method="dialog"><button class="ad-btn">Đóng</button></form>
</dialog>

{{-- Shared question before something is deleted (vfConfirmForm in app.js) --}}
<div id="vf-confirm-backdrop" class="vf-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="vf-confirm-title">
    <div class="vf-modal">
        <button id="vf-confirm-close" class="vf-modal-close" aria-label="Đóng">&times;</button>
        <span id="vf-confirm-icon" class="vf-modal-icon"></span>
        <h2 id="vf-confirm-title" class="vf-modal-title">Xác nhận xóa</h2>
        <p id="vf-confirm-message" class="vf-confirm-body"></p>
        <div class="vf-confirm-actions">
            <button id="vf-confirm-btn" type="button">Xóa</button>
            <button id="vf-cancel-btn" type="button">Hủy</button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@vite(['resources/js/app.js', 'resources/js/admin.js'])
@stack('scripts')
</body>
</html>
