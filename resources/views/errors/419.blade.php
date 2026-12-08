<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale() ?: 'vi') }}">
<head>
    <script>
        (function () {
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
    <title>{{ __('419 — Phiên làm việc hết hạn') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=laravel-2">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}?v=laravel-2" sizes="32x32">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Be+Vietnam+Pro:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root,
        [data-theme="dark"] {
            --bg: #0B0B0F;
            --surface: #141418;
            --border: #2A2A32;
            --text: #E8E8EC;
            --text-muted: #8888A0;
            --accent: #E63946;
            --accent-hover: #FF4D5A;
        }
        [data-theme="light"] {
            --bg: #F5F5F0;
            --surface: #FFFFFF;
            --border: #E0E0D8;
            --text: #1A1A1F;
            --text-muted: #6B6B78;
            --accent: #D62839;
            --accent-hover: #E63946;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            background: var(--bg);
            color: var(--text);
            font-family: 'Be Vietnam Pro', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 24px 16px;
        }
        .err-wrap {
            max-width: 460px;
            width: 100%;
        }
        .err-code {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: clamp(4.5rem, 18vw, 7rem);
            font-weight: 700;
            color: var(--accent);
            line-height: 1;
            font-variant-numeric: lining-nums;
            margin-bottom: .5rem;
        }
        .err-title {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: clamp(1.5rem, 4.5vw, 1.9rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
            font-variant-numeric: lining-nums;
            margin: 0 0 .75rem;
        }
        .err-desc {
            color: var(--text-muted);
            font-size: .97rem;
            line-height: 1.65;
            margin: 0 0 2rem;
            text-wrap: pretty;
        }
        .err-home {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            background: var(--accent);
            color: #fff;
            border-radius: 8px;
            padding: .65rem 1.5rem;
            text-decoration: none;
            font-size: .92rem;
            font-weight: 500;
            transition: background-color 180ms cubic-bezier(0.16, 1, 0.3, 1), transform 180ms cubic-bezier(0.16, 1, 0.3, 1);
        }
        @media (hover: hover) and (pointer: fine) {
            .err-home:hover {
                background: var(--accent-hover);
                transform: translateY(-1px);
            }
        }
        .err-home:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 3px;
        }
        @media (prefers-reduced-motion: reduce) {
            .err-home {
                transition: background-color 150ms cubic-bezier(0.16, 1, 0.3, 1);
            }
            .err-home:hover {
                transform: none;
            }
        }
    </style>
</head>
<body>
    <main class="err-wrap">
        <div class="err-code">419</div>
        <h1 class="err-title">{{ __('Phiên làm việc hết hạn') }}</h1>
        <p class="err-desc">{{ __('Phiên làm việc của bạn đã hết hạn. Vui lòng làm mới trang và thử lại.') }}</p>
        <a href="/" class="err-home">{{ __('← Quay về trang chủ') }}</a>
    </main>
</body>
</html>
