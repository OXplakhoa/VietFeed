import { initBootstrapOnDemand, loadBootstrap } from './bootstrap-on-demand';
import { showToast as clip } from './toast';

const t = (key, params = {}) => {
    let str = (window.VF_I18N || {})[key] ?? key;
    for (const [k, v] of Object.entries(params)) {
        str = str.replaceAll(`:${k}`, () => String(v));
    }
    return str;
};

const tChoice = (key, count, params = {}) => {
    const raw = (window.VF_I18N || {})[key] ?? key;
    const parts = raw.split('|');
    let str = parts.length > 1 ? (count === 1 ? parts[0] : parts[1]) : parts[0];
    for (const [k, v] of Object.entries({ count, ...params })) {
        str = str.replaceAll(`:${k}`, () => String(v));
    }
    return str;
};

document.addEventListener('DOMContentLoaded', () => {
    document.body.classList.add('vf-page-ready');
    initDarkMode();
    initMasthead();
    initEditionSwitch();
    initSearchOverlay();
    initMediaFade();
    initBookmarkToggle();
    initBoostToggle();
    initLiveSearch();
    initFadeIn();
    initCommentReplyToggle();
    initVerificationModal();
    initConfirmModal();
    initTicker();
    initStoryLens();
    initBootstrapOnDemand(() => showToast(t('Có lỗi xảy ra, vui lòng thử lại'), 'error'));
    initProCtaSheen();
    initSearchHighlight();
    initReadProgress();
    initBackToTop();
    initInstallableApp();
    initFlashToast();

    if (document.getElementById('infinite-scroll-anchor')) {
        initInfiniteScroll();
    }
    // Parts only a few pages have come as files of their own.
    if (document.getElementById('story-related')) {
        import('./related-stories').then((part) => part.initRelatedStories());
    }
    if (document.querySelector('#study-capture, [data-study-fetching], .vf-study-text[data-lookup-url]')) {
        import('./study-tools').then((part) => {
            part.initStudyCapture();
            part.initStudyFetchPoll();
            part.initStudyLookup();
        });
    }
});

// ── Search: mark the words the index matched inside result titles/summaries.
//    Works on text nodes only (no HTML injection); whole words for Latin
//    scripts, any position for Japanese/Chinese.
function initSearchHighlight() {
    const root = document.querySelector('[data-search-highlight]');
    if (!root) return;
    let terms;
    try { terms = JSON.parse(root.dataset.searchHighlight || '[]'); } catch { return; }
    markTerms(root.querySelectorAll('.article-card-title, .vf-compare a'), terms);
}

function markTerms(elements, rawTerms) {
    const norm = (t) => t.normalize('NFC').toLocaleLowerCase();
    const terms = [...new Set((rawTerms || []).map((t) => norm(String(t)).trim()).filter(Boolean))];
    if (!terms.length) return;
    const cjk = /[\u3040-\u30ff\u3400-\u9fff\uf900-\ufaff]/u;
    const word = /[\p{L}\p{N}]/u;

    const ranges = (text) => {
        const low = norm(text);
        // NFC lower-casing keeps length for the scripts we index; bail out if not.
        if (low.length !== text.length) return [];
        const out = [];
        for (const t of terms) {
            if (!cjk.test(t) && t.length < 2) continue;
            for (let i = low.indexOf(t); i !== -1; i = low.indexOf(t, i + 1)) {
                const end = i + t.length;
                if (!cjk.test(t) && ((i > 0 && word.test(low[i - 1])) || (end < low.length && word.test(low[end])))) continue;
                out.push([i, end]);
            }
        }
        out.sort((x, y) => x[0] - y[0]);
        const merged = [];
        for (const r of out) {
            const last = merged[merged.length - 1];
            if (last && r[0] <= last[1]) last[1] = Math.max(last[1], r[1]);
            else merged.push([...r]);
        }
        return merged;
    };

    elements.forEach((el) => {
        const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach((node) => {
            const text = node.nodeValue;
            const hits = ranges(text);
            if (!hits.length) return;
            const frag = document.createDocumentFragment();
            let at = 0;
            for (const [x, y] of hits) {
                if (x > at) frag.append(text.slice(at, x));
                const mark = document.createElement('mark');
                mark.className = 'vf-hl';
                mark.textContent = text.slice(x, y);
                frag.append(mark);
                at = y;
            }
            if (at < text.length) frag.append(text.slice(at));
            node.replaceWith(frag);
        });
    });
}

// ── Article page: a thin bar showing how far down the page the reader is.
// ── Installable app: service worker, offline notice, install hint ──
function initInstallableApp() {
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    document.documentElement.classList.toggle('vf-standalone', standalone);

    if ('serviceWorker' in navigator && !import.meta.env.DEV) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}), { once: true });
    }

    // Logging out drops the pages kept for offline reading (they show the account).
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !/\/logout$/.test(new URL(form.action, location.href).pathname)) return;
        navigator.serviceWorker?.controller?.postMessage('vf:clear-pages');
        if ('caches' in window) caches.delete('vf-pages').catch(() => {});
    }, true);

    // Connection notice
    const note = document.createElement('div');
    note.className = 'vf-net';
    note.setAttribute('role', 'status');
    note.setAttribute('aria-live', 'polite');
    document.body.append(note);
    let hideTimer;
    const showNet = (online) => {
        clearTimeout(hideTimer);
        note.textContent = online ? t('Đã kết nối lại.') : t('Mất kết nối — bài đã mở gần đây vẫn đọc được.');
        note.classList.toggle('is-offline', !online);
        note.classList.add('is-on');
        if (online) hideTimer = setTimeout(() => note.classList.remove('is-on'), 2200);
    };
    window.addEventListener('offline', () => showNet(false));
    window.addEventListener('online', () => showNet(true));
    if (!navigator.onLine || document.documentElement.dataset.vfCached) showNet(false);

    // Install hint: from the 3rd visit, once per 30 days, never inside the app.
    if (standalone) return;
    const KEY = 'vf-install';
    let state = {};
    try { state = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch {}
    state.visits = (state.visits || 0) + 1;
    try { localStorage.setItem(KEY, JSON.stringify(state)); } catch {}
    if (state.visits < 3 || (state.dismissedAt && Date.now() - state.dismissedAt < 30 * 864e5)) return;

    const ua = navigator.userAgent;
    const iOS = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let deferred = null;

    const show = () => {
        if (document.querySelector('.vf-install')) return;
        const card = document.createElement('div');
        card.className = 'vf-install';
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-label', t('Cài VietFeed'));
        card.innerHTML = `
            <img src="/icons/icon-192.png" alt="" width="44" height="44">
            <div class="vf-install__txt">
                <strong>${t('Cài VietFeed')}</strong>
                <span></span>
            </div>
            <div class="vf-install__act">
                <button type="button" class="vf-install__later">${t('Để sau')}</button>
            </div>`;
        card.querySelector('span').textContent = iOS && !deferred
            ? t('Bấm nút Chia sẻ rồi chọn “Thêm vào MH chính”.')
            : t('Mở nhanh như một ứng dụng, đọc lại bài khi mất mạng.');
        if (deferred) {
            const go = document.createElement('button');
            go.type = 'button';
            go.className = 'vf-install__go';
            go.textContent = t('Cài đặt');
            go.addEventListener('click', async () => {
                deferred.prompt();
                await deferred.userChoice.catch(() => {});
                deferred = null;
                close();
            });
            card.querySelector('.vf-install__act').append(go);
        }
        const close = () => {
            card.classList.remove('is-on');
            setTimeout(() => card.remove(), 400);
        };
        card.querySelector('.vf-install__later').addEventListener('click', () => {
            state.dismissedAt = Date.now();
            try { localStorage.setItem(KEY, JSON.stringify(state)); } catch {}
            close();
        });
        document.body.append(card);
        requestAnimationFrame(() => requestAnimationFrame(() => card.classList.add('is-on')));
    };

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        setTimeout(show, 1500);
    });
    window.addEventListener('appinstalled', () => document.querySelector('.vf-install')?.remove());
    const safari = iOS && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);
    if (safari) setTimeout(show, 2500);
}

// ── Back to top: shows once the reader is far down and starts scrolling up.
function initBackToTop() {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
    const arrow = '<svg viewBox="0 0 18 18"><path d="M9 15.5V3M3.8 8.2 9 3l5.2 5.2"/></svg>';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'vf-to-top';
    btn.setAttribute('aria-label', t('Lên đầu trang'));
    btn.innerHTML = `<span class="vf-to-top__face" aria-hidden="true"><span class="vf-to-top__arrow">${arrow}${arrow}</span></span>`;
    document.body.append(btn);

    let queued = false;
    const show = () => { queued = false; btn.classList.toggle('is-on', window.scrollY > window.innerHeight); };
    window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(show); } }, { passive: true });

    // Leans towards a mouse that comes near: nothing at the edge of the zone, 5px at most, so it never jumps.
    const ZONE = 74;
    const LEAN = 5;
    window.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse' || !btn.classList.contains('is-on')) return;
        const box = btn.getBoundingClientRect();
        const dx = e.clientX - box.left - box.width / 2;
        const dy = e.clientY - box.top - box.height / 2;
        const far = Math.hypot(dx, dy);
        const pull = far > 0 && far < ZONE ? (LEAN * Math.sin((Math.PI * far) / ZONE)) / far : 0;
        btn.style.setProperty('--gx', `${(dx * pull).toFixed(2)}px`);
        btn.style.setProperty('--gy', `${(dy * pull).toFixed(2)}px`);
    }, { passive: true });

    // Glides up; any scroll input from the reader takes over at once.
    let glide = 0;
    const halt = () => { cancelAnimationFrame(glide); glide = 0; };
    ['wheel', 'touchstart', 'keydown'].forEach((type) => window.addEventListener(type, () => { if (glide) halt(); }, { passive: true }));
    btn.addEventListener('animationend', () => btn.classList.remove('is-going'));
    btn.addEventListener('click', (e) => {
        halt();
        if (!e.detail) document.querySelector('.vf-mast__wordmark')?.focus({ preventScroll: true }); // this button hides at the top
        if (reduce.matches || !e.detail) { window.scrollTo({ top: 0, behavior: 'instant' }); return; }
        btn.classList.add('is-going');
        const from = window.scrollY;
        const start = performance.now();
        const length = Math.min(1300, 650 + from * 0.22);
        const step = (now) => {
            const p = Math.min(1, Math.max(0, (now - start) / length));
            const eased = p < 0.5 ? 8 * p ** 4 : 1 - (-2 * p + 2) ** 4 / 2;
            window.scrollTo({ top: from * (1 - eased), behavior: 'instant' });
            glide = p < 1 ? requestAnimationFrame(step) : 0;
        };
        glide = requestAnimationFrame(step);
    });
}

function initReadProgress() {
    const bar = document.querySelector('.vf-read-progress');
    if (!bar) return;
    let queued = false;
    const update = () => {
        queued = false;
        const max = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.setProperty('--vf-read', max > 0 ? Math.min(1, window.scrollY / max).toFixed(4) : '0');
    };
    const onScroll = () => { if (!queued) { queued = true; requestAnimationFrame(update); } };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    update();
}

// ── Edition switch: slide the underline and dim the page at once,
//    then let the normal form POST + View Transition load the new edition.
function initEditionSwitch() {
    const form = document.querySelector('.vf-edition');
    if (!form) return;
    const opts = [...form.querySelectorAll('.vf-edition__opt')];
    const ind = document.createElement('span');
    ind.className = 'vf-edition__ind';
    ind.setAttribute('aria-hidden', 'true');
    form.appendChild(ind);

    const place = (btn, animate) => {
        if (!btn) return;
        ind.classList.toggle('is-still', !animate);
        ind.style.width = `${btn.offsetWidth - 14}px`;
        ind.style.transform = `translateX(${btn.offsetLeft + 7}px)`;
        ind.classList.add('is-ready');
    };
    const current = () => form.querySelector('.vf-edition__opt.is-on');
    place(current(), false);
    window.addEventListener('resize', () => place(current(), false), { passive: true });
    document.fonts?.ready.then(() => place(current(), false));

    const light = (btn) => opts.forEach((o) => {
        o.classList.toggle('is-on', o === btn);
        o.setAttribute('aria-pressed', o === btn ? 'true' : 'false');
    });
    const shown = current();
    let sent = false;
    form.addEventListener('submit', (e) => {
        const btn = e.submitter;
        if (sent || !btn || btn.classList.contains('is-on')) {
            e.preventDefault();
            return;
        }
        sent = true;
        light(btn);
        place(btn, true);
        form.setAttribute('aria-busy', 'true');
        document.documentElement.classList.add('vf-switching');
    });
    // Back/forward cache restores the old page: undo the pending state.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        sent = false;
        light(shown);
        place(shown, false);
        form.removeAttribute('aria-busy');
        document.documentElement.classList.remove('vf-switching');
    });
}

// ── Dark Mode (CSS-driven sun/moon rotation swap) ──────────────
function initDarkMode() {
    const html = document.documentElement;
    const toggles = [...new Set([
        ...document.querySelectorAll('[data-theme-toggle]'),
        document.getElementById('dark-mode-toggle'),
    ].filter(Boolean))];

    const saved = localStorage.getItem('vf-theme') || 'dark';
    html.setAttribute('data-theme', saved);
    const updateTitles = (theme) => {
        const title = theme === 'dark' ? t('Chuyển sang chế độ sáng') : t('Chuyển sang chế độ tối');
        toggles.forEach(t => { t.title = title; });
        // The browser's own bar takes the colour of the page, whatever season it wears.
        document.getElementById('vf-theme-color')?.setAttribute('content', getComputedStyle(html).getPropertyValue('--bg').trim());
    };
    updateTitles(saved);

    toggles.forEach(toggle => {
        toggle.addEventListener('click', () => {
            const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.classList.add('vf-relight');
            html.setAttribute('data-theme', next);
            localStorage.setItem('vf-theme', next);
            updateTitles(next);
            requestAnimationFrame(() => requestAnimationFrame(() => html.classList.remove('vf-relight')));
        });
    });
}

// ── Masthead hand-off (DESIGN.md › Interaction) ────────────────
// The nameplate scrolls away; once it is gone the compact bar (search · wordmark ·
// account) fades in. The section row never comes back on scroll-up.
function initMasthead() {
    const bar = document.getElementById('vf-bar');
    const sentinel = document.getElementById('vf-mast-sentinel');
    if (!bar || !sentinel || !('IntersectionObserver' in window)) return;

    new IntersectionObserver(([entry]) => {
        const on = !entry.isIntersecting && entry.boundingClientRect.top < 0;
        if (!on && bar.contains(document.activeElement)) document.querySelector('.vf-mast__wordmark')?.focus({ preventScroll: true });
        bar.classList.toggle('is-on', on);
        bar.inert = !on;
    }).observe(sentinel);
}

// ── Search overlay ("/" and Ctrl/Cmd+K open it instantly; keyboard actions are not animated) ──
function initSearchOverlay() {
    const box = document.getElementById('vf-search');
    const input = document.getElementById('live-search-input');
    if (!box || !input) return;
    let returnTo = null;
    let hideTimer;
    // aria-modal: everything behind the overlay is inert while searching (the bar's state belongs to the scroll observer).
    const behind = () => [...document.body.children].filter(el => el !== box && el.tagName !== 'SCRIPT');

    const isMac = /mac/i.test(navigator.userAgentData?.platform || navigator.platform || '');
    if (isMac) {
        document.querySelectorAll('[data-search-kbd]').forEach(el => { el.textContent = '⌘K'; });
    }
    const isEditable = (target) => Boolean(
        target instanceof Element && target.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"], [contenteditable="plaintext-only"]')
    );

    const open = (instant) => {
        clearTimeout(hideTimer);
        returnTo = document.activeElement;
        box.hidden = false;
        box.classList.toggle('is-instant', !!instant);
        void box.offsetWidth; // commit the hidden→shown frame so the fade runs
        box.classList.add('is-open');
        behind().forEach(el => { el.inert = true; });
        input.focus({ preventScroll: true });
        input.select();
        document.documentElement.classList.add('vf-search-open');
    };
    const close = (instant) => {
        box.classList.toggle('is-instant', !!instant);
        box.classList.remove('is-open');
        document.documentElement.classList.remove('vf-search-open');
        behind().forEach(el => { el.inert = el.id === 'vf-bar' && !el.classList.contains('is-on'); });
        const done = () => { box.hidden = true; };
        clearTimeout(hideTimer);
        if (instant || matchMedia('(prefers-reduced-motion: reduce)').matches) done(); else hideTimer = setTimeout(done, 160);
        returnTo?.focus?.({ preventScroll: true });
    };

    document.querySelectorAll('[data-search-open]').forEach(b => b.addEventListener('click', (e) => open(!e.detail)));
    box.querySelector('[data-search-close]')?.addEventListener('click', () => close(false));
    box.addEventListener('click', e => { if (e.target === box) close(false); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !box.hidden) { e.preventDefault(); close(true); return; }
        if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k') {
            if (!box.hidden) { e.preventDefault(); close(true); return; }
            if (isEditable(e.target)) return;
            e.preventDefault();
            open(true);
            return;
        }
        if (e.key === '/' && box.hidden && !e.ctrlKey && !e.metaKey && !e.altKey && !isEditable(e.target)) {
            e.preventDefault();
            open(true);
        }
    });
}

// ── Editorial Image Fade & Error Fallback ──────────────────────
function initMediaFade(root = document) {
    root.querySelectorAll('.vf-media img').forEach((img) => {
        const box = img.parentElement;
        if (!box) return;
        if (img.complete && img.naturalWidth > 0) {
            box.classList.add('is-loaded');
            return;
        }
        // Chromium reports a not-yet-fetched lazy image as complete with no size, so only an eager image is "already broken".
        if (img.complete && img.loading !== 'lazy') {
            box.classList.add('img-err');
            return;
        }
        img.addEventListener('load', () => box.classList.add('is-loaded'), { once: true });
        img.addEventListener('error', () => box.classList.add('img-err'), { once: true });
    });
}

// ── Bookmark Toggle (AJAX) ─────────────────────────────────────
function initBookmarkToggle() {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const saves = new Map(); // article id -> { saved: on the server, wanted: by the reader, busy }

    const paint = (id, added) => {
        document.querySelectorAll(`.bookmark-btn[data-article-id="${id}"]`).forEach((btn) => {
            btn.classList.toggle('active', added);
            btn.setAttribute('aria-pressed', String(added));
            btn.setAttribute('aria-label', added ? t('Bỏ lưu bài viết') : t('Lưu bài viết'));
            if (btn.hasAttribute('title')) btn.title = added ? t('Bỏ lưu') : t('Lưu bài viết');
            const icon = btn.querySelector('.bi');
            if (icon) icon.className = added ? 'bi bi-bookmark-fill' : 'bi bi-bookmark';
            const label = btn.querySelector('.bookmark-label');
            if (label) {
                label.textContent = added
                    ? (btn.dataset.savedLabel || t('Đã lưu bài viết'))
                    : (btn.dataset.unsavedLabel || t('Lưu bài viết'));
            }
            if (btn.classList.contains('vf-save')) {
                btn.classList.remove('is-pop');
                void btn.offsetWidth;
                btn.classList.add('is-pop');
                btn.addEventListener('animationend', () => btn.classList.remove('is-pop'), { once: true });
            }
        });
        // The count turns with the button: it holds the number without this reader and the number with them.
        document.querySelectorAll(`.vf-saves[data-article-id="${id}"]`).forEach((el) => {
            [...el.children].forEach((n, i) => (Boolean(i) === added ? n.removeAttribute('aria-hidden') : n.setAttribute('aria-hidden', 'true')));
        });
    };

    const send = async (id, save, btn) => {
        // Back to what the server has. True when that is not what the reader wants, so they need to be told.
        const undo = () => {
            const missed = save.wanted !== save.saved;
            save.wanted = save.saved;
            paint(id, save.saved);
            return missed;
        };
        save.busy = true;
        try {
            const res = await fetch('/bookmarks/toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ article_id: btn.dataset.articleId }),
            });

            if (res.status === 401) { undo(); window.location.href = '/login'; return; }

            // A banned or closing account is sent to the page that says why.
            if (res.redirected) { undo(); window.location.href = res.url; return; }

            const data = await res.json().catch(() => ({}));
            if (res.status === 403 && data.verify_required) { undo(); showVerifyToast(); return; }
            if (!res.ok || !['added', 'removed'].includes(data.action)) {
                if (undo()) showToast(data.message || t('Có lỗi xảy ra, vui lòng thử lại'), 'error');
                return;
            }

            save.saved = data.action === 'added';
        } catch {
            const wanted = save.wanted;
            if (!undo()) return;
            const photo = btn.closest('article')?.querySelector('.vf-media img, img');
            showToast(wanted ? t('Chưa lưu được bài này.') : t('Chưa bỏ lưu được bài này.'), 'error', {
                image: photo?.currentSrc || photo?.src || null,
                action: { label: t('Thử lại'), run: () => { if (save.saved !== wanted) want(btn, wanted); } },
            });
        } finally {
            save.busy = false;
        }
        // Pressed again while the first request was on its way.
        if (save.wanted !== save.saved) send(id, save, btn);
    };

    const want = (btn, wanted) => {
        const id = CSS.escape(String(btn.dataset.articleId));
        if (!saves.has(id)) saves.set(id, { saved: btn.classList.contains('active'), wanted: null, busy: false });
        const save = saves.get(id);
        save.wanted = wanted;
        paint(id, wanted);
        if (!save.busy) send(id, save, btn);
    };

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.bookmark-btn');
        if (!btn) return;
        e.preventDefault();
        // The button answers at once and is put back if the server refuses.
        if (btn.dataset.articleId) want(btn, !btn.classList.contains('active'));
    });
}

// ── Boost Toggle (AJAX) ────────────────────────────────────────
function initBoostToggle() {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.boost-btn');
        if (!btn) return;
        e.preventDefault();

        if (btn.dataset.loginUrl) {
            window.location.href = btn.dataset.loginUrl;
            return;
        }

        const articleId = btn.dataset.articleId;
        if (!articleId || btn.ariaBusy) return;

        btn.ariaBusy = 'true'; // not disabled: that would take the focus away

        try {
            const res = await fetch('/boosts/toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ article_id: articleId }),
            });

            if (res.status === 401) { window.location.href = '/login'; return; }
            if (res.redirected) { window.location.href = res.url; return; }

            const data = await res.json().catch(() => ({}));
            if (!res.ok || !['added', 'removed'].includes(data.action)) {
                showToast(data.message || t('Không thể Boost bài viết lúc này'), 'error');
                return;
            }

            const boosted = data.action === 'added';
            syncBoostButtons(articleId, boosted, data.count);
            showBoostSpark(btn, boosted);
        } catch {
            showToast(t('Có lỗi xảy ra, vui lòng thử lại'), 'error');
        } finally {
            btn.ariaBusy = null;
        }
    });
}

function syncBoostButtons(articleId, active, count) {
    document.querySelectorAll(`.boost-btn[data-article-id="${CSS.escape(String(articleId))}"]`).forEach(btn => {
        btn.classList.toggle('active', active);
        const icon = btn.querySelector('.bi');
        if (icon) icon.className = `bi bi-lightning-charge${active ? '-fill' : ''}`;
        btn.querySelectorAll('.boost-count').forEach(el => { el.textContent = count; });
        const label = [...btn.querySelectorAll('span')].find(el => !el.classList.contains('boost-count'));
        if (label && btn.classList.contains('boost-btn--detail')) label.textContent = active ? 'Boosted' : 'Boost';
    });
}

function showBoostSpark(btn, boosted) {
    btn.classList.remove('boost-zap', 'boost-unzap');
    btn.querySelectorAll('.boost-floater').forEach(el => el.remove());
    void btn.offsetWidth;
    btn.classList.add(boosted ? 'boost-zap' : 'boost-unzap');

    const floater = document.createElement('span');
    floater.className = `boost-floater ${boosted ? 'boost-floater--up' : 'boost-floater--down'}`;
    floater.textContent = boosted ? '+1' : '−1';
    btn.appendChild(floater);
    floater.addEventListener('animationend', () => floater.remove(), { once: true });
}

// ── Live Search ────────────────────────────────────────────────
function initLiveSearch() {
    const input = document.getElementById('live-search-input');
    const container = document.getElementById('live-search-results');
    if (!input || !container) return;

    let timer;

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) { container.innerHTML = ''; container.style.display = 'none'; return; }

        showSearchSkeleton(container);

        timer = setTimeout(async () => {
            try {
                const res = await fetch(`/api/live-search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (input.value.trim() !== q) return; // a newer query is on its way
                if (!res.ok) throw new Error();
                renderSearchResults(container, await res.json(), q);
                let terms = [];
                try { terms = JSON.parse(decodeURIComponent(res.headers.get('X-Search-Terms') || '%5B%5D')); } catch { /* no highlight */ }
                markTerms(container.querySelectorAll('.ls-title'), terms);
            } catch {
                if (input.value.trim() === q) container.innerHTML = `<div class="p-3 text-center" style="color:var(--text-muted);font-size:.85rem">${escHtml(t('Có lỗi xảy ra, vui lòng thử lại'))}</div>`;
            }
        }, 300);
    });

    document.addEventListener('click', (e) => {
        if (!input.closest('.position-relative').contains(e.target)) {
            container.style.display = 'none';
        }
    });
}

function showSearchSkeleton(container) {
    container.style.display = 'block';
    container.innerHTML = Array(4).fill(`
        <div class="live-search-item" aria-hidden="true">
            <div class="ls-placeholder skeleton"></div>
            <div class="ls-text">
                <div class="ls-title"><i class="sk-line skeleton"></i><i class="sk-line skeleton d-sm-none" style="width:60%"></i></div>
                <div class="ls-meta"><i class="sk-line skeleton" style="width:45%"></i></div>
            </div>
        </div>`).join('');
}

function renderSearchResults(container, results, q) {
    if (!results.length) {
        container.innerHTML = `<div class="p-3 text-center" style="color:var(--text-muted);font-size:.85rem">${t('Không có kết quả cho ":query"', { query: `<strong>${escHtml(q)}</strong>` })}</div>`;
        container.style.display = 'block';
        return;
    }
    container.innerHTML = results.map(r => `
        <a href="${escHtml(r.url)}" class="live-search-item">
            ${r.image
                ? `<img src="${escHtml(r.image)}" alt="">`
                : `<div class="ls-placeholder"><i class="bi bi-newspaper"></i></div>`}
            <div class="ls-text">
                <div class="ls-title">${escHtml(r.title)}</div>
                <div class="ls-meta">${r.category ? escHtml(r.category) + ' · ' : ''}${r.date ? escHtml(r.date) : ''}</div>
            </div>
        </a>`).join('')
        + `<a href="/search?q=${encodeURIComponent(q)}" class="ls-see-all">${escHtml(t('Xem tất cả kết quả →'))}</a>`;
    // A thumbnail that fails to load becomes the same placeholder as "no image".
    container.querySelectorAll('.live-search-item img').forEach((img) => {
        img.addEventListener('error', () => {
            const ph = document.createElement('div');
            ph.className = 'ls-placeholder';
            ph.innerHTML = '<i class="bi bi-newspaper"></i>';
            img.replaceWith(ph);
        }, { once: true });
    });
    container.style.display = 'block';
}

function escHtml(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Infinite Scroll (/moi-nhat) ────────────────────────────────
function initInfiniteScroll() {
    const anchor = document.getElementById('infinite-scroll-anchor');
    const grid   = document.getElementById('articles-grid');
    if (!anchor || !grid) return;

    let statusEl = document.getElementById('infinite-scroll-status');
    if (!statusEl) {
        statusEl = document.createElement('div');
        statusEl.id = 'infinite-scroll-status';
        statusEl.className = 'vf-scroll-status';
        statusEl.setAttribute('aria-live', 'polite');
        statusEl.hidden = true;
        anchor.after(statusEl);
    }

    let page    = parseInt(anchor.dataset.nextPage || '2', 10);
    let hasMore = anchor.dataset.hasMore === 'true';
    let loading = false;
    let failed  = false;

    // Back from an article should land the reader where they were, with the
    // pages they already scrolled through — not on a fresh page 1.
    const feedKey = 'vf-feed:' + location.pathname + location.search;
    const chunks  = [];
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(feedKey) || 'null'); } catch {}
    const cameBack = performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
    if (!cameBack || !saved || Date.now() - saved.at > 30 * 60 * 1000) saved = null;
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    if (saved) {
        const tmp = document.createElement('div');
        tmp.innerHTML = (saved.chunks || []).join('');
        grid.append(...tmp.children);
        chunks.push(...(saved.chunks || []));
        initMediaFade(grid);
        page    = saved.page;
        hasMore = saved.hasMore;
        anchor.dataset.hasMore  = hasMore;
        anchor.dataset.nextPage = page;
        const y = saved.y || 0;
        requestAnimationFrame(() => window.scrollTo(0, y));
        window.addEventListener('load', () => { if (Math.abs(window.scrollY - y) > 40) window.scrollTo(0, y); }, { once: true });
    }
    try { sessionStorage.removeItem(feedKey); } catch {}
    window.addEventListener('pagehide', () => {
        try {
            sessionStorage.setItem(feedKey, JSON.stringify({ chunks, page, hasMore, y: Math.round(window.scrollY), at: Date.now() }));
        } catch {}
    });

    const showRetry = () => {
        failed = true;
        statusEl.hidden = false;
        statusEl.innerHTML = '';
        const msg = document.createElement('span');
        msg.textContent = t('Không thể tải thêm tin lúc này.');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'vf-retry-btn';
        btn.textContent = t('Thử lại');
        btn.addEventListener('click', () => {
            failed = false;
            statusEl.hidden = true;
            statusEl.innerHTML = '';
            loadNextPage();
        });
        statusEl.append(msg, btn);
    };

    const loadNextPage = async () => {
        if (loading || !hasMore || failed) return;
        loading = true;
        statusEl.hidden = true;
        statusEl.innerHTML = '';

        const count = window.matchMedia('(min-width: 992px)').matches ? 6 : 3;
        const skeletons = appendSkeletons(grid, count);

        try {
            const res = await fetch(`/api/articles?page=${page}${anchor.dataset.query || ''}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                skeletons.forEach(s => s.remove());
                showRetry();
                return;
            }
            const data = await res.json();
            skeletons.forEach(s => s.remove());

            const tmp = document.createElement('div');
            tmp.innerHTML = data.html;
            chunks.push(data.html);
            [...tmp.children].forEach((card) => {
                grid.appendChild(card);
            });
            initMediaFade(grid);

            hasMore = Boolean(data.hasMore);
            page    = data.nextPage;
            anchor.dataset.hasMore  = hasMore;
            anchor.dataset.nextPage = page;
            if (!hasMore) observer.disconnect();
        } catch {
            skeletons.forEach(s => s.remove());
            showRetry();
        } finally {
            loading = false;
        }
    };

    const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) loadNextPage();
    }, { rootMargin: '300px' });

    if (hasMore) observer.observe(anchor);
}

function appendSkeletons(grid, count) {
    return Array.from({ length: count }, () => {
        const el = document.createElement('div');
        el.className = 'col-sm-6 col-lg-4 mb-1';
        // The real card's own classes, so the placeholder is always the size of what replaces it.
        el.innerHTML = `
            <div class="article-card vf-card is-loading" aria-hidden="true">
                <div class="article-card-media-link"><div class="article-card-img skeleton"></div></div>
                <div class="article-card-body">
                    <span class="article-card-cat"><i class="sk-line skeleton" style="width:72px"></i></span>
                    <div class="article-card-title"><i class="sk-line skeleton"></i><i class="sk-line skeleton"></i><i class="sk-line skeleton" style="width:55%"></i></div>
                    <div class="article-card-meta">
                        <div class="article-card-byline"><i class="sk-line skeleton" style="width:70%"></i></div>
                        <div class="article-card-actions"><span class="boost-btn"><i class="bi bi-lightning-charge"></i><span class="boost-count">0</span></span><span class="bookmark-btn"><i class="bi bi-bookmark"></i></span></div>
                    </div>
                </div>
            </div>`;
        grid.appendChild(el);
        return el;
    });
}

// ── Fade-in on Scroll ──────────────────────────────────────────
function initFadeIn() {
    const els = document.querySelectorAll('.fade-in');
    if (!els.length) return;
    const obs = new IntersectionObserver(entries => {
        entries.forEach(e => { if (e.isIntersecting) e.target.classList.add('visible'); });
    }, { threshold: 0.08 });
    els.forEach(el => obs.observe(el));
}

// ── Reply, edit and appeal forms ───────────────────────────────────────
function initCommentReplyToggle() {
    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-toggle-form]');
        const target = btn && document.getElementById(btn.dataset.toggleForm);
        if (!target) return;
        target.hidden = !target.hidden;
        if (!target.hidden) { target.querySelector('textarea')?.focus(); return; }
        // Closed: back to what opened it, or to the menu that holds it.
        const opener = [...document.querySelectorAll(`[data-toggle-form="${CSS.escape(target.id)}"]`)].find((el) => !target.contains(el));
        (opener?.closest('.dropdown')?.querySelector('[data-bs-toggle]') ?? opener)?.focus();
    });
}

// ── Toast System ───────────────────────────────────────────────
/** Only for what the page cannot answer itself: results after a reload, failures, a step the reader must take. */
function showToast(message, type = 'success', { action = null, image = null, duration = type === 'error' ? 8000 : 5000 } = {}) {
    clip(message, { type, action, image, duration, closeLabel: t('Đóng') });
}

function initFlashToast() {
    const flash = document.getElementById('vf-flash');
    if (!flash) return;
    const message = flash.textContent.trim();
    // Long enough to read; what the reader must not miss stays until they close it.
    showToast(message, 'success', { duration: 'stays' in flash.dataset ? Infinity : Math.max(5000, message.length * 80) });
}

window.showToast = showToast;
window.vfBootstrap = loadBootstrap;

// ── A box over the page: focus goes in, cannot leave, and comes back to where it was ──
const _boxes = new Map();

function enterBox(box, first) {
    if (_boxes.has(box)) return;
    const behind = [...document.body.children].filter((el) => el !== box && !el.inert && el.tagName !== 'SCRIPT' && el.id !== 'toast-container');
    _boxes.set(box, { behind, from: document.activeElement });
    box.classList.add('open');
    behind.forEach((el) => { el.inert = true; });
    first?.focus();
}

function leaveBox(box) {
    const was = _boxes.get(box);
    if (!was) return;
    _boxes.delete(box);
    box.classList.remove('open');
    was.behind.forEach((el) => { el.inert = false; });
    if (was.from?.isConnected) was.from.focus({ preventScroll: true });
}

// ── Email Verification Modal ───────────────────────────────────
function initVerificationModal() {
    const backdrop = document.getElementById('verify-modal-backdrop');
    if (!backdrop) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const btn  = document.getElementById('verify-resend-btn');

    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeVerifyModal();
    });

    document.getElementById('verify-modal-close')?.addEventListener('click', closeVerifyModal);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeVerifyModal(); });

    btn?.addEventListener('click', async () => {
        if (btn.classList.contains('sent') || btn.ariaBusy) return;
        btn.ariaBusy = 'true';
        btn.textContent = t('Đang gửi…');
        try {
            const res = await fetch('/email/verification-notification', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            });
            if (!res.ok) throw new Error();
            btn.textContent = t('✓ Đã gửi! Kiểm tra hộp thư');
            btn.classList.add('sent');
            btn.ariaBusy = null;
            setTimeout(() => closeVerifyModal(), 4000);
        } catch {
            btn.ariaBusy = null;
            btn.textContent = t('Gửi lại email xác minh');
            showToast(t('Có lỗi xảy ra, vui lòng thử lại'), 'error');
        }
    });
}

function openVerifyModal() {
    const backdrop = document.getElementById('verify-modal-backdrop');
    if (backdrop) enterBox(backdrop, document.getElementById('verify-resend-btn'));
}

function closeVerifyModal() {
    const backdrop = document.getElementById('verify-modal-backdrop');
    if (backdrop) leaveBox(backdrop);
}

function showVerifyToast(message = t('Xác minh email để sử dụng tính năng này.'), label = t('Xác minh ngay →'), duration = 8000) {
    showToast(message, 'info', { action: { label, run: openVerifyModal }, duration });
}

window.showVerifyToast = showVerifyToast;
window.openVerifyModal = openVerifyModal;

// ── Confirm Modal ──────────────────────────────────────────────
let _confirmCallback = null;

function initConfirmModal() {
    const backdrop = document.getElementById('vf-confirm-backdrop');
    if (!backdrop) return;

    document.getElementById('vf-confirm-close')?.addEventListener('click', closeConfirmModal);
    document.getElementById('vf-cancel-btn')?.addEventListener('click', closeConfirmModal);

    document.getElementById('vf-confirm-btn')?.addEventListener('click', () => {
        const cb = _confirmCallback;
        closeConfirmModal();
        if (typeof cb === 'function') cb();
    });

    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeConfirmModal();
    });

    document.addEventListener('keydown', (e) => {
        if (!backdrop.classList.contains('open')) return;
        // Enter is left to the browser: it presses the button in focus, which is "Hủy" at first.
        if (e.key === 'Escape') closeConfirmModal();
    });
}

function vfConfirm({ title, message, confirmText, icon, onConfirm }) {
    const backdrop = document.getElementById('vf-confirm-backdrop');
    if (!backdrop) { if (typeof onConfirm === 'function') onConfirm(); return; }

    document.getElementById('vf-confirm-icon').textContent    = icon        || '🗑️';
    document.getElementById('vf-confirm-title').textContent   = title       || t('Xác nhận xóa');
    document.getElementById('vf-confirm-message').textContent = message     || t('Bạn có chắc muốn thực hiện hành động này?');
    document.getElementById('vf-confirm-btn').textContent     = confirmText || t('Xóa');
    _confirmCallback = onConfirm;
    enterBox(backdrop, document.getElementById('vf-cancel-btn'));
}

function closeConfirmModal() {
    const backdrop = document.getElementById('vf-confirm-backdrop');
    if (backdrop) leaveBox(backdrop);
    _confirmCallback = null;
}

function vfConfirmForm(event, formOrEl, message, title, confirmText, icon) {
    event.preventDefault();
    const form = (formOrEl && formOrEl.tagName === 'FORM') ? formOrEl : formOrEl?.closest('form');
    vfConfirm({ title, message, confirmText, icon, onConfirm: () => form?.submit() });
}

window.vfConfirm     = vfConfirm;
window.vfConfirmForm = vfConfirmForm;

// ── Financial Ticker ──────────────────────────────────────────
let _tickerOpenMetric = null;
let _tickerData = {};

function initTicker() {
    const container = document.getElementById('vf-ticker');
    if (!container) return;

    try {
        const raw = container.dataset.ticker;
        if (raw) _tickerData = JSON.parse(raw);
    } catch (_) {}

    renderTicker(_tickerData);

    // The page usually carries fresh data; fetch once now only when it came without any (cold cache).
    if (!_tickerData?.usd && !_tickerData?.sjc) _pollTicker();
    // Then poll every 60s only while the tab is visible.
    setInterval(() => { if (!document.hidden) _pollTicker(); }, 60_000);

    document.querySelectorAll('.vf-ticker-pill').forEach(pill => {
        pill.addEventListener('click', (e) => _toggleTickerPopover(pill, !e.detail));
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.vf-ticker-pill') && !e.target.closest('#vf-ticker-popover')) {
            _closeTickerPopover();
        }
    });

    const popover = document.getElementById('vf-ticker-popover');
    popover?.querySelector('.vf-ticker-popover__close')?.addEventListener('click', _closeTickerPopover);
    popover?.addEventListener('keydown', e => {
        if (e.key === 'Tab') _closeTickerPopover(); // its only control is the ×: Tab goes on from the price it belongs to
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && _tickerOpenMetric) _closeTickerPopover(); });
}

async function _pollTicker() {
    try {
        const res  = await fetch('/api/ticker', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) return;
        const data = await res.json();
        _flashTickerChanges(_tickerData, data);
        _tickerData = data;
        renderTicker(data);
        // Refresh open popover if any
        if (_tickerOpenMetric) {
            const pill = document.querySelector(`.vf-ticker-pill[data-metric="${_tickerOpenMetric}"]`);
            if (pill) _populatePopover(pill, data);
        }
    } catch (e) {
        console.warn('[Ticker] poll failed', e);
    }
}

function renderTicker(data) {
    _renderPill('usd', data?.usd);
    _renderPill('sjc', data?.sjc);
}

const _flat = (d) => Math.abs(d.delta_pct ?? 0) < 0.005;
// Arrow and colour say what the number beside them says; only a flat day takes them from the week's line.
const _tickerUp = (d) => (_flat(d) ? d.trend === 'up' : d.delta_pct > 0);

function _renderPill(metric, d) {
    const pill = document.querySelector(`.vf-ticker-pill[data-metric="${metric}"]`);
    if (!pill) return;

    const valueEl   = pill.querySelector('.vf-ticker-pill__value');
    const deltaWrap = pill.querySelector('.vf-ticker-pill__delta');
    const deltaSpan = pill.querySelector('.vf-ticker-delta-text');
    const rawVal    = metric === 'usd' ? d?.value : d?.sell;

    if (!d || !rawVal) {
        pill.style.display = '';
        pill.classList.add('is-loading');
        if (valueEl) valueEl.innerHTML = '<span class="vf-ticker-sk" aria-hidden="true"></span>';
        deltaWrap?.setAttribute('hidden', '');
        if (deltaSpan) deltaSpan.textContent = '';
        return;
    }

    pill.style.display = '';
    pill.classList.remove('is-loading');

    const color = _tickerUp(d) ? '#22c55e' : 'var(--accent)';
    pill.style.setProperty('--spark-color', color);

    const arrowIcon = pill.querySelector('.vf-ticker-arrow');
    const hideDelta = _flat(d);

    if (valueEl)   valueEl.textContent   = metric === 'usd' ? _fmtVND(d.value) : _fmtGold(d.sell);
    // Hide what's weak: a flat day shows no "+0.00%" (DESIGN.md › Copy).
    if (deltaSpan) deltaSpan.textContent = hideDelta ? '' : ((d.delta_pct >= 0 ? '+' : '') + (d.delta_pct ?? 0).toFixed(2) + '%');
    deltaWrap?.toggleAttribute('hidden', hideDelta);
    if (arrowIcon) arrowIcon.className   = `vf-ticker-arrow bi bi-arrow-${_tickerUp(d) ? 'up' : 'down'}-short`;

    _drawSparkline(pill.querySelector('.vf-ticker-spark'), d.history, 48, 20, 2.5);

    const dot = pill.querySelector('.vf-ticker-spark__dot');
    if (dot) dot.style.opacity = d.stale ? '0.25' : '';
}

function _drawSparkline(svg, history, W, H, pad) {
    if (!svg || !history || history.length < 2) return;

    const lo  = Math.min(...history);
    const hi  = Math.max(...history);
    const rng = hi - lo || 1;

    const pts = history.map((v, i) => [
        pad + (i / (history.length - 1)) * (W - 2 * pad),
        H - pad - ((v - lo) / rng) * (H - 2 * pad),
    ]);

    const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join('');

    svg.querySelector('.vf-ticker-spark__static')?.setAttribute('d', d);
    svg.querySelector('.vf-ticker-spark__sweep')?.setAttribute('d', d);

    const last = pts[pts.length - 1];
    const dot  = svg.querySelector('.vf-ticker-spark__dot');
    if (dot) { dot.setAttribute('cx', last[0].toFixed(1)); dot.setAttribute('cy', last[1].toFixed(1)); }
}

function _toggleTickerPopover(pill, byKey = false) {
    const metric  = pill.dataset.metric;
    const popover = document.getElementById('vf-ticker-popover');
    if (!popover || !_tickerData?.[metric]) return;

    if (_tickerOpenMetric === metric && popover.classList.contains('open')) {
        _closeTickerPopover();
        return;
    }

    _tickerOpenMetric = metric;
    _markTickerPills();
    _populatePopover(pill, _tickerData);

    // Position below the pill (fixed coords from viewport)
    const rect  = pill.getBoundingClientRect();
    const popW  = 272;
    const vw    = window.innerWidth;
    let   left  = rect.left;
    if (left + popW > vw - 12) left = vw - popW - 12;

    popover.style.top  = `${rect.bottom + 8}px`;
    popover.style.left = `${left}px`;
    popover.style.display = 'block';
    popover.setAttribute('aria-hidden', 'false');
    if (!byKey) { requestAnimationFrame(() => popover.classList.add('open')); return; }
    popover.classList.add('open');
    popover.querySelector('.vf-ticker-popover__close').focus({ preventScroll: true });
}

function _markTickerPills() {
    document.querySelectorAll('.vf-ticker-pill').forEach((pill) => pill.setAttribute('aria-expanded', String(pill.dataset.metric === _tickerOpenMetric)));
}

function _populatePopover(pill, data) {
    const metric  = pill.dataset.metric;
    const d       = data?.[metric];
    const popover = document.getElementById('vf-ticker-popover');
    if (!popover || !d) return;

    const color = _tickerUp(d) ? '#22c55e' : 'var(--accent)';
    popover.style.setProperty('--spark-color', color);

    popover.querySelector('.vf-ticker-popover__title').textContent =
        metric === 'usd' ? t('Tỷ giá USD / VND') : t('Vàng SJC 9999');

    popover.querySelector('.vf-ticker-popover__badge').innerHTML =
        d.stale ? `<span class="vf-ticker-stale-tag">${escHtml(t('Dữ liệu cũ'))}</span>` : '';

    const valuesEl  = popover.querySelector('.vf-ticker-popover__values');
    const hideDelta = _flat(d);
    const sign      = d.delta_pct >= 0 ? '+' : '';
    const pctStr    = `${sign}${(d.delta_pct ?? 0).toFixed(4)}%`;
    const deltaRow  = hideDelta ? '' : `
            <div class="vf-ticker-pop-row">
                <span class="vf-ticker-pop-label">${escHtml(t('Thay đổi'))}</span>
                <span class="vf-ticker-pop-delta" style="color:${color}">${pctStr}</span>
            </div>`;

    if (metric === 'usd') {
        valuesEl.innerHTML = `
            <div class="vf-ticker-pop-row">
                <span class="vf-ticker-pop-label">1 USD</span>
                <span class="vf-ticker-pop-val">${_fmtVND(d.value)}</span>
            </div>${deltaRow}`;
    } else {
        valuesEl.innerHTML = `
            <div class="vf-ticker-pop-row">
                <span class="vf-ticker-pop-label">${escHtml(t('Mua vào'))}</span>
                <span class="vf-ticker-pop-val">${_fmtGoldFull(d.buy)}</span>
            </div>
            <div class="vf-ticker-pop-row">
                <span class="vf-ticker-pop-label">${escHtml(t('Bán ra'))}</span>
                <span class="vf-ticker-pop-val">${_fmtGoldFull(d.sell)}</span>
            </div>${deltaRow}`;
    }

    _drawSparkline(popover.querySelector('.vf-ticker-popover__chart'), d.history, 300, 80, 4);

    popover.querySelector('.vf-ticker-popover__meta').innerHTML =
        `<span class="vf-ticker-pop-updated">${escHtml(t('Cập nhật: :time', { time: _timeAgo(d.updated_at) }))}</span>` +
        `<span class="vf-ticker-pop-source">${escHtml(t('Nguồn: :source', { source: d.source }))}</span>`;
}

function _closeTickerPopover() {
    const popover = document.getElementById('vf-ticker-popover');
    if (!popover || !_tickerOpenMetric) return;
    if (popover.contains(document.activeElement)) document.querySelector(`.vf-ticker-pill[data-metric="${_tickerOpenMetric}"]`)?.focus({ preventScroll: true });
    popover.classList.remove('open');
    popover.setAttribute('aria-hidden', 'true');
    _tickerOpenMetric = null;
    _markTickerPills();
    popover.addEventListener('transitionend', () => {
        if (!popover.classList.contains('open')) popover.style.display = 'none';
    }, { once: true });
}

function _flashTickerChanges(prev, next) {
    ['usd', 'sjc'].forEach(metric => {
        const p = prev?.[metric];
        const n = next?.[metric];
        if (!p || !n) return;

        const changed = metric === 'usd' ? p.value !== n.value : p.sell !== n.sell;
        if (!changed) return;

        const valueEl = document.querySelector(`.vf-ticker-pill[data-metric="${metric}"] .vf-ticker-pill__value`);
        if (!valueEl) return;
        valueEl.style.opacity = '0';
        setTimeout(() => { valueEl.style.opacity = ''; }, 300);
    });
}

const _numLocale = () => (document.documentElement.lang || '').startsWith('en') ? 'en-US' : 'vi-VN';

function _fmtVND(v) {
    if (!v) return '';
    return new Intl.NumberFormat(_numLocale()).format(v) + ' ₫';
}
function _fmtGold(v) {
    if (!v) return '';
    return t(':value tr', { value: (v / 1_000_000).toFixed(1) });
}
function _fmtGoldFull(v) {
    if (!v) return '';
    return new Intl.NumberFormat(_numLocale()).format(v) + ' ₫';
}
function _timeAgo(iso) {
    if (!iso) return t('vừa xong');
    const diff = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    if (diff < 60)    return t('vừa xong');
    if (diff < 3600)  return tChoice(':count phút trước', Math.floor(diff / 60));
    if (diff < 86400) return tChoice(':count giờ trước', Math.floor(diff / 3600));
    return tChoice(':count ngày trước', Math.floor(diff / 86400));
}

// StoryLens owns a single timer/request and never replaces canonical evidence.
function initStoryLens() {
    const root = document.getElementById('story-lens');
    if (!root) return;
    const names = ['timeline', 'graph'];
    const elements = Object.fromEntries(names.map(name => [name, root.querySelector(`[data-section="${name}"]`)]));
    const labels = {
        pending: t('Đang xử lý'),
        ready: t('Sẵn sàng'),
        failed: t('Tạm thời chưa thể tải mục này. Hệ thống sẽ thử lại.'),
    };
    let timer;
    let request;
    let stopped = names.every(name => elements[name].dataset.state === 'ready');
    const delay = () => names.some(name => elements[name].dataset.state === 'failed') ? 10000 : 2000;
    function schedule(ms = delay()) {
        clearTimeout(timer);
        if (!stopped && !document.hidden) timer = setTimeout(poll, ms);
    }
    async function poll() {
        if (stopped || document.hidden || request) return;
        const controller = new AbortController();
        request = controller;
        // A hung request also backs off rather than blocking recovery indefinitely.
        const timeout = setTimeout(() => controller.abort(), 8000);
        let next = delay();
        try {
            const response = await fetch(root.dataset.pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', signal: controller.signal,
            });
            if (!response.ok) throw new Error('Unavailable');
            const data = await response.json();
            // Validate and prepare both sections before changing the last good render.
            const updates = names.map(name => {
                const section = data.sections?.[name];
                if (!section || !Object.hasOwn(labels, section.state) || !Array.isArray(section.data)) throw new Error('Invalid response');
                const fields = name === 'timeline'
                    ? ['event_id', 'occurred_at', 'occurred_at_display', 'article_title']
                    : ['uuid', 'name'];
                const count = name === 'timeline' ? 'aggregate_version' : 'article_count';
                if (!section.data.every(row => row && !Array.isArray(row) && typeof row === 'object'
                    && fields.every(field => typeof row[field] === 'string')
                    && Number.isSafeInteger(row[count]) && row[count] >= 0)) throw new Error('Invalid row');
                const items = section.state === 'ready' ? section.data.map(row => {
                    const item = document.createElement('li');
                    if (name === 'timeline') {
                        const time = document.createElement('time');
                        time.dateTime = row.occurred_at;
                        time.textContent = row.occurred_at_display;
                        item.append(time, ` · ${t('Bổ sung bài viết')} · ${row.article_title}`);
                    } else {
                        item.textContent = `${row.name} · ${tChoice(':count bài viết', row.article_count)}`;
                    }
                    return item;
                }) : [];
                if (section.state === 'ready' && !items.length) {
                    const item = document.createElement('li');
                    item.textContent = t('Chưa có dữ liệu.');
                    items.push(item);
                }
                return { name, section, items };
            });
            if (document.hidden) return;
            updates.forEach(({ name, section, items }) => {
                const element = elements[name];
                element.dataset.state = section.state;
                element.querySelector('[data-section-status]').textContent = labels[section.state];
                element.querySelector('[data-section-data]').replaceChildren(...items);
            });
            stopped = names.every(name => elements[name].dataset.state === 'ready');
            next = delay();
        } catch {
            next = 10000;
        } finally {
            clearTimeout(timeout);
            request = null;
            schedule(next);
        }
    }
    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) request?.abort();
        else schedule();
    });
    schedule();
}

// ── Pro CTA Sheen (one-shot reveal on scroll) ──────────────────
function initProCtaSheen() {
    const btns = document.querySelectorAll('.vf-pro a.vf-btn');
    if (!btns.length || matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return;

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-seen');
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.3 });

    btns.forEach((btn) => observer.observe(btn));
}
