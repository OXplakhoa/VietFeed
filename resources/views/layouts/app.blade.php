<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    {{-- Apply theme BEFORE any CSS loads to prevent FOUC (flash of dark on light pages, or vice versa) --}}
    <script>
        (function () {
            document.documentElement.classList.add('js');
            try {
                var t = localStorage.getItem('vf-theme') || 'dark';
                document.documentElement.setAttribute('data-theme', t);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name', 'VietFeed') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=laravel-2">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}?v=laravel-2" sizes="32x32">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600..800;1,500..600&family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;1,400&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    @vite(['resources/css/app.css'])
    @stack('styles')

    {{-- Hover/touch prefetch for plain pages. Article pages are excluded: opening one
         spends a reading-pass view, so it must only happen on a real click. --}}
    <script type="speculationrules">
    {"prefetch":[{"where":{"and":[
        {"href_matches":"/*"},
        {"not":{"href_matches":["/articles/*","/api/*","/logout","/an-ban","/billing/*","/admin/*","/stripe/*","/auth/*","/email/*","/account/*","/stories/*","/verify-email/*","/reset-password/*","/dashboard"]}},
        {"not":{"selector_matches":"[data-no-prefetch], [rel~=nofollow]"}}
    ]},"eagerness":"moderate"}]}
    </script>
</head>
<body>

@include('layouts.partials.masthead')

{{-- Ticker Popover (position:fixed singleton, populated & repositioned by JS) --}}
<div id="vf-ticker-popover" class="vf-ticker-popover" role="dialog" aria-hidden="true">
    <button class="vf-ticker-popover__close" aria-label="Đóng">&times;</button>
    <div class="vf-ticker-popover__header">
        <span class="vf-ticker-popover__title"></span>
        <span class="vf-ticker-popover__badge"></span>
    </div>
    <div class="vf-ticker-popover__values"></div>
    <svg class="vf-ticker-popover__chart" viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true">
        <path class="vf-ticker-spark__static" d="" fill="none" stroke-width="1.5" pathLength="100"/>
        <path class="vf-ticker-spark__sweep"  d="" fill="none" stroke-width="2" pathLength="100"/>
        <circle class="vf-ticker-spark__dot" r="3" cx="300" cy="40"/>
    </svg>
    <div class="vf-ticker-popover__meta"></div>
</div>

{{-- Flash Messages --}}
@if(session('success'))
<div class="container-xl mt-3">
    <div class="alert alert-dismissible d-flex align-items-center gap-2 mb-0"
         style="background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.3);color:#22c55e;border-radius:10px"
         role="alert">
        <i class="bi bi-check-circle-fill"></i>
        <span>{{ session('success') }}</span>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" style="opacity:.6"></button>
    </div>
</div>
@endif
@if(session('error'))
<div class="container-xl mt-3">
    <div class="alert alert-dismissible d-flex align-items-center gap-2 mb-0"
         style="background:rgba(230,57,70,.12);border:1px solid rgba(230,57,70,.3);color:var(--accent);border-radius:10px"
         role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span>{{ session('error') }}</span>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" style="opacity:.6"></button>
    </div>
</div>
@endif
@if($errors->any())
<div class="container-xl mt-3">
    <div class="alert alert-dismissible d-flex align-items-center gap-2 mb-0"
         style="background:rgba(230,57,70,.12);border:1px solid rgba(230,57,70,.3);color:var(--accent);border-radius:10px"
         role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span>{{ $errors->first() }}</span>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" style="opacity:.6"></button>
    </div>
</div>
@endif

{{-- Toast Container --}}
<div id="toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999"></div>

@if(session('show_verify_banner'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const el = document.createElement('div');
        el.className = 'vf-toast toast show info';
        el.setAttribute('role', 'alert');
        el.innerHTML = `
            <div class="toast-header">
                <i class="bi bi-envelope-check-fill me-2"></i>
                <strong class="me-auto">VietFeed</strong>
                <button type="button" class="btn-close btn-close-white" onclick="this.closest('.toast').remove()"></button>
            </div>
            <div class="toast-body">
                Xác minh email để sử dụng đầy đủ tính năng.
                <a href="#" onclick="event.preventDefault();openVerifyModal();this.closest('.toast').remove()"
                   style="color:var(--accent);text-decoration:underline;margin-left:4px">Kiểm tra hộp thư →</a>
            </div>`;
        document.getElementById('toast-container')?.appendChild(el);
        setTimeout(() => el.remove(), 10000);
    });
</script>
@endif

@if(session('verify_email_required'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof openVerifyModal === 'function') openVerifyModal();
    });
</script>
@endif

{{-- Confirm Modal (shared across all admin delete/bulk actions) --}}
<div id="vf-confirm-backdrop" class="vf-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="vf-confirm-title">
    <div class="vf-modal">
        <button id="vf-confirm-close" class="vf-modal-close" aria-label="Đóng">&times;</button>
        <span id="vf-confirm-icon" class="vf-modal-icon">🗑️</span>
        <h2 id="vf-confirm-title" class="vf-modal-title">Xác nhận xóa</h2>
        <p id="vf-confirm-message" class="vf-confirm-body"></p>
        <div class="vf-confirm-actions">
            <button id="vf-confirm-btn" type="button">Xóa</button>
            <button id="vf-cancel-btn" type="button">Hủy</button>
        </div>
    </div>
</div>

@auth
@if(!auth()->user()->hasVerifiedEmail())
{{-- Verification Modal --}}
<div id="verify-modal-backdrop" class="vf-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="verify-modal-title">
    <div class="vf-modal">
        <button id="verify-modal-close" class="vf-modal-close" aria-label="Đóng">&times;</button>
        <span class="vf-modal-icon">📧</span>
        <h2 id="verify-modal-title" class="vf-modal-title">Xác minh email</h2>
        <p class="vf-modal-email">Chúng tôi đã gửi link xác minh đến<br><strong>{{ auth()->user()->email }}</strong></p>
        <button id="verify-resend-btn" type="button">Gửi lại email xác minh</button>
        <p class="vf-modal-hint">Không nhận được ? Kiểm tra thư mục spam hoặc nhấn gửi lại.</p>
    </div>
</div>
@endif
@endauth

{{-- Main Content --}}
<main id="vf-main">{{ $slot }}</main>

{{-- Footer --}}
<footer class="vf-footer" id="vf-footer">
    <div class="container-xl vf-foot">
        <div>
            <p class="vf-wordmark vf-foot__wm">Viet<span>Feed</span></p>
            <p>Nội dung thuộc về các tờ báo gốc; mỗi bài viết đều dẫn trực tiếp về trang của tờ báo.</p>
        </div>
        <div>
            <h3>Chuyên mục</h3>
            <ul class="vf-foot-cats">
                @foreach($navigationCategories ?? [] as $cat)
                    <li><a href="{{ route('categories.show', $cat->slug) }}">{{ $cat->name }}</a></li>
                @endforeach
            </ul>
        </div>
        <div>
            <h3>VietFeed</h3>
            <ul class="vf-foot-list">
                <li><a href="{{ route('latest') }}">Tin mới nhất</a></li>
                <li><a href="{{ route('pricing') }}">VietFeed Pro</a></li>
                <li><a href="{{ route('terms') }}">Điều khoản</a></li>
                <li><a href="{{ route('privacy') }}">Quyền riêng tư</a></li>
            </ul>
        </div>
        <div>
            <h3>Các tờ báo</h3>
            <ul class="vf-foot-list">
                @php
                    $vfPapers = ($currentEdition ?? null) === \App\Content\Edition::QUOC_TE
                        ? ['https://www.bbc.com' => 'BBC', 'https://www.theguardian.com' => 'The Guardian', 'https://www.nytimes.com' => 'The New York Times']
                        : ['https://vnexpress.net' => 'VnExpress', 'https://tuoitre.vn' => 'Tuổi Trẻ', 'https://thanhnien.vn' => 'Thanh Niên', 'https://dantri.com.vn' => 'Dân Trí', 'https://vietnamnet.vn' => 'VietNamNet'];
                @endphp
                @foreach($vfPapers as $vfHref => $vfPaper)
                    <li><a href="{{ $vfHref }}" target="_blank" rel="noopener noreferrer">{{ $vfPaper }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
    <div class="container-xl vf-foot-legal">
        <span>&copy; {{ date('Y') }} OXplakhoa &middot; Mã nguồn mở theo giấy phép MIT</span>
        <a href="https://github.com/OXplakhoa/VietFeed" target="_blank" rel="noopener noreferrer">GitHub</a>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@vite(['resources/js/app.js'])
@stack('scripts')
</body>
</html>
