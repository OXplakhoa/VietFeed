<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0B0B0F">
    <title>{{ __('Đang offline') }} — VietFeed</title>
    <link rel="icon" href="/icons/icon-192.png">
    <style>
        :root { color-scheme: dark; --bg:#0B0B0F; --text:#E8E8EC; --muted:#9a9aa6; --line:#24242c; --accent:#E63946; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; background:var(--bg); color:var(--text); font:16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif;
               padding: calc(32px + env(safe-area-inset-top)) 22px calc(32px + env(safe-area-inset-bottom)); }
        main { max-width: 560px; margin: 0 auto; }
        .brand { font: 800 30px/1 Georgia, "Times New Roman", serif; letter-spacing:-.02em; }
        .brand b { color: var(--accent); font-weight: inherit; }
        h1 { font: 700 26px/1.2 Georgia, serif; margin: 36px 0 8px; }
        p { color: var(--muted); margin: 0 0 20px; }
        button { font: inherit; color: var(--text); background: transparent; border:1px solid var(--line); border-radius:999px; padding:10px 18px; }
        h2 { font-size: 12px; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); margin: 34px 0 6px; }
        ul { list-style:none; padding:0; margin:0; }
        li a { display:block; padding:14px 0; border-bottom:1px solid var(--line); color:var(--text); text-decoration:none; font-weight:600; }
        li small { display:block; color:var(--muted); font-weight:400; margin-top:2px; }
    </style>
</head>
<body>
<main>
    <div class="brand">Viet<b>Feed</b></div>
    <h1>{{ __('Bạn đang offline') }}</h1>
    <p>{{ __('Kiểm tra kết nối mạng rồi thử lại. Những bài bạn mở gần đây vẫn đọc lại được.') }}</p>
    <button type="button" onclick="location.reload()">{{ __('Thử lại') }}</button>
    <section id="recent" hidden>
        <h2>{{ __('Đọc lại khi offline') }}</h2>
        <ul></ul>
    </section>
</main>
<script>
(async () => {
    if (!('caches' in window)) return;
    const res = await caches.match('/__vf-recent.json');
    const list = res ? await res.json().catch(() => []) : [];
    if (!list.length) return;
    const ul = document.querySelector('#recent ul');
    const decode = (s) => { const t = document.createElement('textarea'); t.innerHTML = s; return t.value; };
    for (const item of list) {
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.href = item.url;
        a.textContent = decode(item.title);
        const small = document.createElement('small');
        small.textContent = new Date(item.at).toLocaleString(document.documentElement.lang);
        a.append(small);
        li.append(a);
        ul.append(li);
    }
    document.getElementById('recent').hidden = false;
})();
</script>
</body>
</html>
