@php
    $captureUrl = route('study.capture');
    $parsedCapture = parse_url($captureUrl);
    $appOrigin = ($parsedCapture['scheme'] ?? 'https').'://'.($parsedCapture['host'] ?? '').(isset($parsedCapture['port']) ? ':'.$parsedCapture['port'] : '');

    $bookmarkletScript = '(function(){'
        .'var o='.json_encode($appOrigin, JSON_UNESCAPED_SLASHES).','
        .'u='.json_encode($captureUrl, JSON_UNESCAPED_SLASHES).';'
        .'var s=(window.getSelection?String(window.getSelection()):"").trim(),p=[];'
        .'if(s.length>200){p=s.split(/\\n+/).map(function(x){return x.trim();}).filter(Boolean);}'
        .'else{var r=document.querySelector("main,article")||document.body;'
        .'p=Array.from(r?r.querySelectorAll("p"):[]).filter(function(el){return !el.closest("nav,footer,aside,header,figure,figcaption");})'
        .'.map(function(el){return (el.innerText||el.textContent||"").replace(/\\s+/g," ").trim();})'
        .'.filter(function(t){return t.length>=15;});'
        .'if(p.length<2&&r){p=(r.innerText||"").split(/\\n+/).map(function(x){return x.trim();}).filter(function(x){return x.length>=15;});}}'
        .'var t=(document.title||"").replace(/\\s*[|｜\\-–—]\\s*NHK.*$/i,"").trim()||location.hostname;'
        .'var w=window.open(u,"_blank");if(!w)return;'
        .'function h(e){if(e.source!==w||e.origin!==o||!e.data||e.data.type!=="vf-study-ready")return;'
        .'window.removeEventListener("message",h);'
        .'w.postMessage({type:"vf-study",title:t,url:location.href,paragraphs:p},o);}'
        .'window.addEventListener("message",h);'
        .'setTimeout(function(){window.removeEventListener("message",h);},30000);'
        .'})();';

    $bookmarkletHref = 'javascript:'.rawurlencode($bookmarkletScript);
@endphp

<div class="vf-study-card p-3 mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <a href="{{ $bookmarkletHref }}"
           class="btn-outline-accent vf-press d-inline-flex align-items-center gap-2"
           style="text-decoration:none;cursor:grab"
           draggable="true"
           title="{{ __('Kéo nút này lên thanh dấu trang') }}">
            <i class="bi bi-bookmark-plus" aria-hidden="true"></i>
            <span>{{ __('Gửi về VietFeed') }}</span>
        </a>
        <p class="mb-0" style="font-size:.9rem;color:var(--text-muted)">
            {{ __('Kéo nút này lên thanh dấu trang để gửi bài từ trang báo về VietFeed; trên điện thoại, hãy dùng mục Dán bài.') }}
        </p>
    </div>
</div>
