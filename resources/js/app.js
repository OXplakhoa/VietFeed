import { initArticleReading } from './article-reading';
import { initBronzeDrum } from './bronze-drum';
import { initHighlightLookup } from './highlight-lookup';
import { initRelatedStories } from './related-stories';
import { initSharePanel } from './share-panel';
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
    initRelatedStories();
    initProCtaSheen();
    initSearchHighlight();
    initReadProgress();
    initBackToTop();
    initInstallableApp();
    initStudyCapture();
    initStudyFetchPoll();
    initStudyLookup();
    initHighlightLookup();
    initSharePanel();
    initFlashToast();
    initArticleReading();
    initBronzeDrum();

    if (document.getElementById('infinite-scroll-anchor')) {
        initInfiniteScroll();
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
    btn.addEventListener('click', () => {
        halt();
        if (reduce.matches) { window.scrollTo({ top: 0, behavior: 'instant' }); return; }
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

    let sent = false;
    form.addEventListener('submit', (e) => {
        const btn = e.submitter;
        if (sent || !btn || btn.classList.contains('is-on')) {
            e.preventDefault();
            return;
        }
        sent = true;
        opts.forEach((o) => {
            o.classList.toggle('is-on', o === btn);
            o.setAttribute('aria-pressed', o === btn ? 'true' : 'false');
        });
        place(btn, true);
        form.setAttribute('aria-busy', 'true');
        document.documentElement.classList.add('vf-switching');
    });
    // Back/forward cache restores the old page: undo the pending state.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        sent = false;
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

    document.querySelectorAll('[data-search-open]').forEach(b => b.addEventListener('click', () => open(false)));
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
        if (!articleId || btn.disabled) return;

        btn.disabled = true;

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

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                showToast(data.message || t('Không thể Boost bài viết lúc này'), 'error');
                return;
            }

            const boosted = data.action === 'added';
            syncBoostButtons(articleId, boosted, data.count);
            showBoostSpark(btn, boosted);
        } catch {
            showToast(t('Có lỗi xảy ra, vui lòng thử lại'), 'error');
        } finally {
            btn.disabled = false;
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
                renderSearchResults(container, await res.json(), q);
                let terms = [];
                try { terms = JSON.parse(decodeURIComponent(res.headers.get('X-Search-Terms') || '%5B%5D')); } catch { /* no highlight */ }
                markTerms(container.querySelectorAll('.ls-title'), terms);
            } catch { container.style.display = 'none'; }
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

// ── Comment Reply Toggle ───────────────────────────────────────
function initCommentReplyToggle() {
    document.addEventListener('click', e => {
        const btn = e.target.closest('.reply-toggle-btn');
        if (!btn) return;
        const target = document.getElementById(btn.dataset.target);
        if (target) {
            target.classList.toggle('d-none');
            target.querySelector('textarea')?.focus();
        }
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

    btn?.addEventListener('click', async () => {
        if (btn.classList.contains('sent')) return;
        btn.disabled = true;
        btn.textContent = t('Đang gửi…');
        try {
            await fetch('/email/verification-notification', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            });
            btn.textContent = t('✓ Đã gửi! Kiểm tra hộp thư');
            btn.classList.add('sent');
            setTimeout(() => closeVerifyModal(), 4000);
        } catch {
            btn.disabled = false;
            btn.textContent = t('Gửi lại email xác minh');
        }
    });
}

function openVerifyModal() {
    const backdrop = document.getElementById('verify-modal-backdrop');
    if (backdrop) backdrop.classList.add('open');
}

function closeVerifyModal() {
    const backdrop = document.getElementById('verify-modal-backdrop');
    if (backdrop) backdrop.classList.remove('open');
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
    backdrop.classList.add('open');
    setTimeout(() => document.getElementById('vf-cancel-btn')?.focus(), 50);
}

function closeConfirmModal() {
    document.getElementById('vf-confirm-backdrop')?.classList.remove('open');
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
        pill.addEventListener('click', () => _toggleTickerPopover(pill));
        pill.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                _toggleTickerPopover(pill);
            }
        });
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.vf-ticker-pill') && !e.target.closest('#vf-ticker-popover')) {
            _closeTickerPopover();
        }
    });

    document.getElementById('vf-ticker-popover')
        ?.querySelector('.vf-ticker-popover__close')
        ?.addEventListener('click', _closeTickerPopover);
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

    const color = d.trend === 'up' ? '#22c55e' : 'var(--accent)';
    pill.style.setProperty('--spark-color', color);

    const arrowIcon = pill.querySelector('.vf-ticker-arrow');
    const hideDelta = Math.abs(d.delta_pct ?? 0) < 0.005;

    if (valueEl)   valueEl.textContent   = metric === 'usd' ? _fmtVND(d.value) : _fmtGold(d.sell);
    // Hide what's weak: a flat day shows no "+0.00%" (DESIGN.md › Copy).
    if (deltaSpan) deltaSpan.textContent = hideDelta ? '' : ((d.delta_pct >= 0 ? '+' : '') + (d.delta_pct ?? 0).toFixed(2) + '%');
    deltaWrap?.toggleAttribute('hidden', hideDelta);
    if (arrowIcon) arrowIcon.className   = `vf-ticker-arrow bi bi-arrow-${d.trend === 'up' ? 'up' : 'down'}-short`;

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

function _toggleTickerPopover(pill) {
    const metric  = pill.dataset.metric;
    const popover = document.getElementById('vf-ticker-popover');
    if (!popover || !_tickerData?.[metric]) return;

    if (_tickerOpenMetric === metric && popover.classList.contains('open')) {
        _closeTickerPopover();
        return;
    }

    _tickerOpenMetric = metric;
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
    requestAnimationFrame(() => popover.classList.add('open'));
}

function _populatePopover(pill, data) {
    const metric  = pill.dataset.metric;
    const d       = data?.[metric];
    const popover = document.getElementById('vf-ticker-popover');
    if (!popover || !d) return;

    const color = d.trend === 'up' ? '#22c55e' : 'var(--accent)';
    popover.style.setProperty('--spark-color', color);

    popover.querySelector('.vf-ticker-popover__title').textContent =
        metric === 'usd' ? t('Tỷ giá USD / VND') : t('Vàng SJC 9999');

    popover.querySelector('.vf-ticker-popover__badge').innerHTML =
        d.stale ? `<span class="vf-ticker-stale-tag">${escHtml(t('Dữ liệu cũ'))}</span>` : '';

    const valuesEl  = popover.querySelector('.vf-ticker-popover__values');
    const hideDelta = Math.abs(d.delta_pct ?? 0) < 0.005;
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
    if (!popover) return;
    popover.classList.remove('open');
    popover.setAttribute('aria-hidden', 'true');
    _tickerOpenMetric = null;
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

// ── Study Mode: bookmarklet receiver (/hoc/nhan) ───────────────
function initStudyCapture() {
    const root = document.getElementById('study-capture');
    if (!root) return;

    const waitingEl = root.querySelector('[data-capture-waiting]');
    const noOpenerEl = root.querySelector('[data-capture-no-opener]');
    const previewEl = root.querySelector('[data-capture-preview]');
    const titleEl = root.querySelector('[data-capture-title]');
    const hostEl = root.querySelector('[data-capture-host]');
    const countEl = root.querySelector('[data-capture-count]');
    const excerptEl = root.querySelector('[data-capture-excerpt]');
    const saveBtn = root.querySelector('[data-capture-save]');
    const errorEl = root.querySelector('[data-capture-error]');

    if (!window.opener) {
        if (waitingEl) waitingEl.hidden = true;
        if (noOpenerEl) noOpenerEl.hidden = false;
        return;
    }

    let captured = null;
    let saving = false;

    const showError = (message) => {
        if (!errorEl) return;
        errorEl.textContent = message;
        errorEl.hidden = false;
    };

    window.addEventListener('message', (e) => {
        if (e.source !== window.opener) return;
        if (!e.data || typeof e.data !== 'object' || e.data.type !== 'vf-study') return;

        const title = typeof e.data.title === 'string' ? e.data.title.trim() : '';
        const url = typeof e.data.url === 'string' ? e.data.url.trim() : '';
        const paragraphs = Array.isArray(e.data.paragraphs)
            ? e.data.paragraphs.filter((p) => typeof p === 'string' && p.trim() !== '').map((p) => p.trim())
            : [];

        if (waitingEl) waitingEl.hidden = true;
        if (previewEl) previewEl.hidden = false;

        if (!paragraphs.length) {
            if (saveBtn) saveBtn.disabled = true;
            showError(root.dataset.labelEmpty || t('Không tìm thấy nội dung phù hợp từ trang vừa mở.'));
            return;
        }

        captured = { title: title || url, url, paragraphs };

        if (titleEl) titleEl.textContent = captured.title;
        if (hostEl) {
            try {
                hostEl.textContent = url ? new URL(url).hostname.replace(/^www\./, '') : '';
            } catch {
                hostEl.textContent = '';
            }
        }
        if (countEl) {
            const tpl = root.dataset.labelParagraphs || ':n đoạn văn';
            countEl.textContent = tpl.replace(':n', String(paragraphs.length));
        }
        if (excerptEl) {
            excerptEl.replaceChildren(...paragraphs.slice(0, 3).map((text) => {
                const p = document.createElement('p');
                p.className = 'mb-2';
                p.textContent = text;
                return p;
            }));
        }
        if (errorEl) errorEl.hidden = true;
        if (saveBtn) saveBtn.disabled = false;
    });

    const signalReady = () => {
        if (captured || !window.opener) return;
        try { window.opener.postMessage({ type: 'vf-study-ready' }, '*'); } catch {}
    };
    signalReady();
    setTimeout(signalReady, 300);

    saveBtn?.addEventListener('click', async () => {
        if (!captured || saving) return;
        saving = true;
        saveBtn.disabled = true;
        saveBtn.textContent = root.dataset.labelSaving || t('Đang lưu…');
        if (errorEl) errorEl.hidden = true;

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

        try {
            const res = await fetch(root.dataset.storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(captured),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.url) {
                throw new Error(data.message || root.dataset.labelError || t('Không thể lưu bài học lúc này. Vui lòng thử lại.'));
            }
            window.location.href = data.url;
        } catch (err) {
            saving = false;
            saveBtn.disabled = false;
            saveBtn.textContent = root.dataset.labelSave || t('Lưu để học');
            showError(err instanceof Error && err.message ? err.message : (root.dataset.labelError || t('Không thể lưu bài học lúc này. Vui lòng thử lại.')));
        }
    });
}

// ── Study Mode: poll/refresh while fetching article text ───────
function initStudyFetchPoll() {
    const el = document.querySelector('[data-study-fetching]');
    if (!el) return;

    const pollUrl = el.dataset.pollUrl || window.location.href;
    let timer;
    let request;
    let attempts = 0;
    let stopped = false;

    const schedule = (ms = 2000) => {
        clearTimeout(timer);
        if (!stopped && !document.hidden && attempts < 30) {
            timer = setTimeout(poll, ms);
        }
    };

    const poll = async () => {
        if (stopped || document.hidden || request) return;
        attempts += 1;
        const controller = new AbortController();
        request = controller;
        const timeout = setTimeout(() => controller.abort(), 8000);

        try {
            const res = await fetch(pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!res.ok) throw new Error('Unavailable');
            const data = await res.json();
            if (data.status && data.status !== 'fetching') {
                stopped = true;
                window.location.reload();
                return;
            }
        } catch {
            // Keep polling until max attempts or user refreshes.
        } finally {
            clearTimeout(timeout);
            request = null;
            schedule();
        }
    };

    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) request?.abort();
        else schedule(1000);
    });

    schedule();
}

// ── Study Mode: inline word/sentence lookup popover ────────────
function initStudyLookup() {
    const container = document.querySelector('.vf-study-text[data-lookup-url]');
    if (!container) return;

    const lookupUrl = container.dataset.lookupUrl;
    const saveUrl = container.dataset.saveWordUrl || '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let labels = {};
    try { labels = JSON.parse(container.dataset.studyI18n || '{}'); } catch {}
    const msg = (k, fallback) => labels[k] || t(fallback);

    const pop = document.createElement('div');
    pop.className = 'vf-study-card shadow-lg p-3';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', msg('title', 'Tra nghĩa'));
    pop.hidden = true;
    pop.style.cssText = 'position:fixed;z-index:1060;max-height:70vh;overflow-y:auto;color:inherit;';

    const head = document.createElement('div');
    head.className = 'd-flex align-items-center justify-content-between gap-2 mb-2';
    const titleEl = document.createElement('div');
    titleEl.className = 'small fw-semibold text-truncate';
    titleEl.style.color = 'var(--text-muted)';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-sm p-0 border-0 bg-transparent ms-auto';
    closeBtn.style.cssText = 'color:var(--text-muted);line-height:1;font-size:1.1rem;';
    closeBtn.setAttribute('aria-label', msg('close', 'Đóng'));
    closeBtn.textContent = '×';
    head.append(titleEl, closeBtn);

    const body = document.createElement('div');
    body.setAttribute('aria-live', 'polite');
    pop.append(head, body);
    document.body.append(pop);

    let activeRect = null;
    let openScrollY = 0;
    let lastKey = '';
    let controller = null;
    let debounceTimer = null;

    const close = () => {
        controller?.abort();
        controller = null;
        pop.hidden = true;
        lastKey = '';
        activeRect = null;
    };

    const position = (rect) => {
        const pad = 12;
        const popW = Math.min(340, window.innerWidth - pad * 2);
        pop.style.width = `${popW}px`;
        pop.hidden = false;
        const popH = pop.offsetHeight || 120;
        let left = rect.left + rect.width / 2 - popW / 2;
        left = Math.max(pad, Math.min(left, window.innerWidth - popW - pad));
        let top = rect.bottom + 8;
        if (top + popH > window.innerHeight - pad && rect.top - popH - 8 >= pad) {
            top = rect.top - popH - 8;
        } else {
            top = Math.max(pad, Math.min(top, window.innerHeight - popH - pad));
        }
        pop.style.left = `${Math.round(left)}px`;
        pop.style.top = `${Math.round(top)}px`;
    };

    const showNote = (text, isError = false) => {
        const p = document.createElement('p');
        p.className = isError ? 'mb-0 small text-danger' : 'mb-0 small';
        p.textContent = text;
        body.replaceChildren(p);
        if (activeRect) position(activeRect);
    };

    const showLoading = () => {
        const wrap = document.createElement('div');
        wrap.className = 'd-flex align-items-center gap-2 small';
        wrap.style.color = 'var(--text-muted)';
        const spin = document.createElement('span');
        spin.className = 'spinner-border spinner-border-sm';
        spin.setAttribute('aria-hidden', 'true');
        const txt = document.createElement('span');
        txt.textContent = msg('loading', 'Đang tra nghĩa…');
        wrap.append(spin, txt);
        body.replaceChildren(wrap);
    };

    const upsertChip = (word) => {
        const wrap = document.querySelector('[data-study-words]');
        const list = wrap?.querySelector('[data-study-words-list]');
        const heading = wrap?.querySelector('[data-study-words-heading]');
        if (!wrap || !list || !word?.headword) return;

        wrap.hidden = false;
        const existing = [...list.children].find((el) => el.dataset.studyWord === word.headword);
        const chip = existing || document.createElement('span');
        chip.className = 'vf-study-card d-inline-flex align-items-baseline gap-1 px-2 py-1 rounded-pill';
        chip.dataset.studyWord = word.headword;
        chip.style.cssText = 'font-size:.82rem;line-height:1.3;';
        chip.title = [word.reading, word.meaning].filter(Boolean).join(' — ');

        const hw = document.createElement('span');
        hw.className = 'fw-medium';
        hw.textContent = word.headword;
        chip.replaceChildren(hw);
        if (word.meaning) {
            const m = document.createElement('span');
            m.style.color = 'var(--text-muted)';
            const short = word.meaning.length > 36 ? `${word.meaning.slice(0, 36)}…` : word.meaning;
            m.textContent = `· ${short}`;
            chip.append(m);
        }
        if (!existing) list.prepend(chip);
        if (heading) {
            const tpl = heading.dataset.labelTemplate || 'Từ đã lưu (:n)';
            heading.textContent = tpl.replace(':n', String(list.children.length));
        }
    };

    const mutedLine = (text) => {
        const p = document.createElement('p');
        p.className = 'mb-1 small';
        p.style.color = 'var(--text-muted)';
        p.textContent = text;
        return p;
    };

    // Chrome and Edge ship an on-device translator: free, and the text never leaves the reader's machine.
    const translateInBrowser = async (text, sourceLanguage, targetLanguage, signal) => {
        const pair = { sourceLanguage, targetLanguage };
        const unsupported = () => showNote(msg('translate_unsupported', 'Chưa dịch được đoạn này trên trình duyệt của bạn.'));
        const run = async (onProgress) => {
            const translator = await window.Translator.create({
                ...pair,
                monitor: (m) => m.addEventListener('downloadprogress', (e) => onProgress?.(Math.round(e.loaded * 100))),
            });
            try {
                const translation = await translator.translate(text);
                if (signal.aborted) return;
                renderResult({ mode: 'sentence', translation }, '');
                body.append(mutedLine(msg('translate_source', 'Dịch ngay trên trình duyệt của bạn.')));
            } finally {
                translator.destroy?.();
            }
        };

        if (!('Translator' in window)) return unsupported();
        try {
            const state = await window.Translator.availability(pair);
            if (signal.aborted) return;
            if (state === 'unavailable') return unsupported();
            if (state === 'available') return await run();

            // Downloading needs a click, and the reader should know why there is a wait.
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vf-btn btn-outline-accent btn-sm mt-1';
            btn.textContent = msg('translate_download', 'Tải bộ dịch');
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                const progress = (percent) => {
                    btn.textContent = msg('translate_downloading', 'Đang tải bộ dịch… :percent%').replace(':percent', String(percent));
                };
                progress(0);
                try {
                    await run(progress);
                } catch {
                    if (!signal.aborted) unsupported();
                }
            });
            body.replaceChildren(mutedLine(msg('translate_download_hint', 'Lần đầu cần tải bộ dịch về trình duyệt.')), btn);
            if (activeRect) position(activeRect);
        } catch {
            if (!signal.aborted) unsupported();
        }
    };

    const renderResult = (data, sentence) => {
        const frag = document.createDocumentFragment();
        let picked = null;
        let pickedReading = null;
        if (data.mode === 'word') {
            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-baseline gap-2 mb-2';
            const hw = document.createElement('strong');
            hw.textContent = data.headword || '';
            top.append(hw);
            if (data.reading) {
                const rd = document.createElement('span');
                rd.className = 'small';
                rd.style.color = 'var(--text-muted)';
                rd.textContent = data.reading;
                top.append(rd);
            }
            frag.append(top);

            const groups = Array.isArray(data.entries) ? data.entries : [{ part_of_speech: data.part_of_speech, meanings: data.meanings }];
            const total = groups.reduce((n, g) => n + (g.meanings?.length || 0), 0);
            picked = groups[0]?.meanings?.[0] ? String(groups[0].meanings[0]) : null;
            pickedReading = groups[0]?.reading || null;
            if (data.entries && groups.every((g) => g.lang === 'en') && container.lang === 'ja' && document.documentElement.lang.startsWith('vi')) {
                frag.append(mutedLine(msg('english_only', 'Từ này chưa có nghĩa tiếng Việt.')));
            }
            groups.forEach((group) => {
                const label = [group.part_of_speech, group.reading].filter(Boolean).join(' · ');
                if (label) frag.append(mutedLine(label));
                const ul = document.createElement('ul');
                ul.className = 'mb-2 ps-3 small';
                if (group.lang) ul.lang = group.lang;
                (group.meanings || []).forEach((item) => {
                    const li = document.createElement('li');
                    li.textContent = String(item);
                    if (saveUrl && total > 1) {
                        const pick = () => {
                            picked = String(item);
                            pickedReading = group.reading || null;
                            pop.querySelectorAll('[data-meaning]').forEach((el) => {
                                el.setAttribute('aria-pressed', String(el === li));
                                el.style.fontWeight = el === li ? '600' : '';
                            });
                        };
                        li.dataset.meaning = '';
                        li.tabIndex = 0;
                        li.setAttribute('role', 'button');
                        li.setAttribute('aria-pressed', 'false');
                        li.style.cursor = 'pointer';
                        li.addEventListener('click', pick);
                        li.addEventListener('keydown', (e) => {
                            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); }
                        });
                    }
                    ul.append(li);
                });
                frag.append(ul);
            });
            if (saveUrl && total > 1) frag.append(mutedLine(msg('pick_meaning', 'Chạm vào nghĩa bạn muốn lưu.')));
            if (data.sources?.length) frag.append(mutedLine(msg('source', 'Nguồn: :source').replace(':source', data.sources.join(', '))));

            const foot = document.createElement('div');
            foot.className = 'd-flex align-items-center justify-content-between gap-2 mt-2';
            if (data.level) {
                const lv = document.createElement('span');
                lv.className = 'small';
                lv.style.color = 'var(--text-muted)';
                lv.textContent = msg('estimate', 'Ước lượng: :level').replace(':level', String(data.level));
                foot.append(lv);
            }
            if (saveUrl) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'vf-btn btn-outline-accent btn-sm ms-auto';
                btn.textContent = msg('save', 'Lưu từ');
                btn.addEventListener('click', async () => {
                    if (btn.disabled) return;
                    btn.disabled = true;
                    btn.textContent = msg('saving', 'Đang lưu…');
                    try {
                        const res = await fetch(saveUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                            body: JSON.stringify({
                                headword: String(data.headword || '').slice(0, 40),
                                reading: pickedReading || data.reading ? String(pickedReading || data.reading).slice(0, 60) : null,
                                meaning: picked ? picked.slice(0, 200) : null,
                                sentence: sentence ? sentence.slice(0, 300) : null,
                            }),
                        });
                        const payload = await res.json().catch(() => ({}));
                        if (!res.ok || !payload.word) throw new Error(payload.message || msg('save_error', 'Chưa lưu được từ lúc này, thử lại sau.'));
                        btn.textContent = msg('saved', 'Đã lưu');
                        upsertChip(payload.word);
                    } catch (err) {
                        btn.disabled = false;
                        btn.textContent = msg('save', 'Lưu từ');
                        showNote(err instanceof Error && err.message ? err.message : msg('save_error', 'Chưa lưu được từ lúc này, thử lại sau.'), true);
                    }
                });
                foot.append(btn);
            }
            frag.append(foot);
        } else {
            const tr = document.createElement('p');
            tr.className = 'mb-2 small';
            tr.textContent = data.translation || '';
            frag.append(tr);
            const notes = Array.isArray(data.grammar) ? data.grammar.slice(0, 3) : [];
            if (notes.length) {
                const lbl = document.createElement('div');
                lbl.className = 'small fw-semibold mb-1';
                lbl.textContent = msg('grammar', 'Ngữ pháp');
                const ul = document.createElement('ul');
                ul.className = 'list-unstyled mb-0 small d-flex flex-column gap-1';
                notes.forEach((n) => {
                    const li = document.createElement('li');
                    const pat = document.createElement('span');
                    pat.className = 'fw-semibold';
                    pat.textContent = n.pattern || '';
                    const exp = document.createElement('span');
                    exp.style.color = 'var(--text-muted)';
                    exp.textContent = n.explanation ? ` — ${n.explanation}` : '';
                    li.append(pat, exp);
                    ul.append(li);
                });
                frag.append(lbl, ul);
            }
        }
        body.replaceChildren(frag);
        if (activeRect) position(activeRect);
    };

    const extractSentence = (para, range, selected) => {
        const full = (para.textContent || '').normalize('NFC').replace(/\s+/g, ' ').trim();
        if (!full) return '';
        const pre = document.createRange();
        pre.selectNodeContents(para);
        pre.setEnd(range.startContainer, range.startOffset);
        let idx = pre.toString().normalize('NFC').replace(/\s+/g, ' ').trimStart().length;
        if (idx >= full.length) idx = Math.max(0, full.indexOf(selected));
        const enders = /[.!?。！？]/;
        let start = idx;
        while (start > 0 && !enders.test(full[start - 1])) start -= 1;
        let end = Math.min(full.length, idx + selected.length);
        while (end < full.length && !enders.test(full[end])) end += 1;
        if (end < full.length && enders.test(full[end])) end += 1;
        let sentence = full.slice(start, end).trim();
        if ([...sentence].length > 300) {
            const rel = Math.max(0, sentence.indexOf(selected));
            const sliceStart = Math.max(0, rel - 100);
            sentence = [...sentence].slice(sliceStart, sliceStart + 300).join('').trim();
        }
        return sentence;
    };

    const handleSelection = async () => {
        const sel = window.getSelection();
        if (!sel || sel.isCollapsed || !sel.rangeCount) return;
        const anchorEl = sel.anchorNode?.nodeType === 3 ? sel.anchorNode.parentElement : sel.anchorNode;
        if (!(anchorEl instanceof Element) || !container.contains(anchorEl)) return;
        const para = anchorEl.closest('p');
        if (!para || !container.contains(para)) return;

        const range = sel.getRangeAt(0).cloneRange();
        const pRange = document.createRange();
        pRange.selectNodeContents(para);
        if (range.compareBoundaryPoints(Range.START_TO_START, pRange) < 0) range.setStart(pRange.startContainer, pRange.startOffset);
        if (range.compareBoundaryPoints(Range.END_TO_END, pRange) > 0) range.setEnd(pRange.endContainer, pRange.endOffset);

        const text = range.toString().normalize('NFC').replace(/\s+/g, ' ').trim();
        if (!text) return;
        const rect = range.getBoundingClientRect();
        if (!rect.width && !rect.height) return;

        const key = `${text}|${Math.round(rect.left)}|${Math.round(rect.top)}`;
        if (key === lastKey && !pop.hidden) return;
        lastKey = key;
        activeRect = rect;
        openScrollY = window.scrollY;
        titleEl.textContent = text;

        if ([...text].length > 400) {
            showNote(msg('too_long', 'Chọn đoạn ngắn hơn (tối đa 400 ký tự).'));
            return;
        }

        const sentence = extractSentence(para, range, text);
        showLoading();
        position(rect);

        controller?.abort();
        controller = new AbortController();
        try {
            const res = await fetch(lookupUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: JSON.stringify({ text, context: sentence }),
                signal: controller.signal,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                showNote(data.message || msg('error', 'Chưa tra được lúc này, thử lại sau ít phút.'), true);
                return;
            }
            if (data.mode === 'translate') {
                await translateInBrowser(text, data.source, data.target, controller.signal);
                return;
            }
            renderResult(data, sentence);
        } catch (err) {
            if (err?.name === 'AbortError') return;
            showNote(msg('error', 'Chưa tra được lúc này, thử lại sau ít phút.'), true);
        }
    };

    const scheduleCheck = (delay) => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(handleSelection, delay);
    };

    container.addEventListener('mouseup', () => scheduleCheck(10));
    container.addEventListener('touchend', () => scheduleCheck(120), { passive: true });
    document.addEventListener('selectionchange', () => scheduleCheck(280));
    closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !pop.hidden) close(); });
    document.addEventListener('pointerdown', (e) => { if (!pop.hidden && !pop.contains(e.target)) close(); });
    window.addEventListener('scroll', () => {
        if (!pop.hidden && Math.abs(window.scrollY - openScrollY) > 200) close();
    }, { passive: true });
}
