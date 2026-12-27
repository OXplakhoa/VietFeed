// Trang Học: pick an article from a front page, read it on the publisher's own site, and look words up in the lens (Kính),
// a small window that stays on top where the browser has one (Document Picture-in-Picture), the same panel in the page elsewhere.
import { credit, esc, tidy, wordFields } from './dictionary';
import { initFan } from './newsstand-fan';

const { papers, urls, t, ...data } = JSON.parse(document.getElementById('hoc-data').textContent);
let { keep } = data;
let csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
const dialog = document.getElementById('hoc-paper');
const panel = document.getElementById('hoc-panel');
const MAX_CLIP = 300;
const NO_FURIGANA = 'rt, rp, script, style';
const state = { paper: papers[0], article: null, out: null, pip: null, busy: false, signingIn: false };

const api = async (url, method = 'GET', body = null) => {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', ...(method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }) },
        body: body && JSON.stringify(body),
    });
    if (!response.ok) throw new Error(String(response.status));
    return response.status === 204 ? null : response.json();
};

/** Redraws part of the page without losing the reader's place: the same control if it is still there, else `rest`, which is told what is now in its spot. */
const holdFocus = (root, rest, redraw) => {
    const doc = root.ownerDocument, was = root.contains(doc.activeElement) ? doc.activeElement : null;
    const name = was && Object.keys(was.dataset).map((key) => `[data-${key}]`).join('');
    const twins = (within) => (name ? [...within.querySelectorAll(name)].filter((el) => !el.disabled) : []);
    const same = (el) => Object.entries(was.dataset).every(([key, value]) => el.dataset[key] === value);
    const spot = twins(root).indexOf(was), after = redraw() ?? root;
    if (!was || was.isConnected) return;
    const now = twins(after);
    (now.find(same) ?? rest(after, now[Math.min(spot, now.length - 1)])).focus({ preventScroll: true });
};

/* ── The opened paper ── */
const $ = (selector) => dialog.querySelector(selector);
const showPaper = () => holdFocus(dialog, () => $('.hoc-row'), () => {
    const { paper, article } = state;
    dialog.querySelectorAll('.hoc-seg button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.lang === paper.lang));
    $('.hoc-tabs').innerHTML = papers.filter((p) => p.lang === paper.lang)
        .map((p) => `<button type="button" data-paper="${esc(p.key)}" aria-pressed="${p === paper}" lang="${p.lang}">${esc(p.name)}</button>`).join('');
    $('.hoc-name').textContent = paper.name;
    $('.hoc-name').lang = paper.lang;
    $('.hoc-rows').innerHTML = paper.articles.map((a, i) => `<li><button type="button" class="hoc-row" data-row="${i}" aria-pressed="${a === article}"><b lang="${paper.lang}">${esc(a.title)}</b><small>${esc(a.meta)}</small></button></li>`).join('');
    $('.hoc-go').hidden = !article;
    if (!article) return;
    $('.hoc-go a').href = article.url;
    $('.hoc-go a').innerHTML = `<span>${esc(t.open_on).replace(':paper', `<span lang="${paper.lang}">${esc(paper.name)}</span>`)}</span> <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>`;
});
const turnTo = (paper) => {
    if (!paper.articles.includes(state.article)) state.article = null;
    state.paper = paper;
    showPaper();
};
const fan = initFan(document.getElementById('hoc-fan'), dialog, (key) => {
    turnTo(papers.find((p) => p.key === key));
    if (!dialog.open) dialog.showModal();
});
/** The lens needs a click of its own to open, and so does the article. With the lens already open, one click opens the article. */
const pick = async (article, direct) => {
    const ready = Boolean(state.pip);
    state.article = article;
    state.out = null;
    if (ready && direct && visit()) return;
    showPaper();
    $('.hoc-row[aria-pressed=true]')?.scrollIntoView({ block: 'nearest' });
    if (canFloat) await openLens();
};
/**
 * One window is used for every article, and a browser only allows that while the window knows its opener. An empty frame
 * opens it, so all a publisher could ever reach through `opener` is that frame, or the lens, and never this page.
 */
function doorway() {
    let frame = document.getElementById('hoc-door');
    if (!frame?.contentDocument) { // missing, or a publisher sent it elsewhere
        frame?.remove();
        frame = document.createElement('iframe');
        frame.id = 'hoc-door';
        frame.hidden = true;
        document.body.append(frame);
    }
    return frame.contentWindow;
}
/** Opens the article beside the lens; false leaves the click to the plain link. */
function visit(view = window) {
    const { article, pip } = state;
    let tab = null;
    if (pip) {
        const width = Math.min(1100, screen.availWidth - 420);
        tab = (view === window ? doorway() : view).open(article.url, 'vf-bai', `popup,left=20,top=40,width=${width},height=${screen.availHeight - 80}`);
    } else panel.hidden = false;
    fan.close();
    showLens();
    return Boolean(tab);
}
dialog.addEventListener('click', (e) => {
    const { lang, paper, row } = e.target.closest('button')?.dataset ?? {};
    if (lang) turnTo(papers.find((p) => p.lang === lang));
    if (paper) turnTo(papers.find((p) => p.key === paper));
    if (row) pick(state.paper.articles[row], true);
    if (e.target.closest('.hoc-go a') && visit()) e.preventDefault();
});
document.querySelector('[data-random]').addEventListener('click', () => {
    const pool = papers.filter((p) => p.random).flatMap((p) => p.articles.map((a) => [p, a])).filter(([, a]) => a !== state.article);
    if (!pool.length) return;
    const [paper, article] = pool[Math.floor(Math.random() * pool.length)];
    fan.lift(paper.key);
    pick(article, false);
});
document.querySelector('[data-lens]').addEventListener('click', async () => {
    panel.hidden = canFloat;
    await openLens();
    const home = lensHome();
    if (!home.hidden) (matchMedia('(hover: hover)').matches ? home.querySelector('.hoc-drop input') : home).focus({ preventScroll: true });
});
const hidePanel = () => { panel.hidden = true; document.querySelector('[data-lens]').focus({ preventScroll: true }); };
panel.addEventListener('keydown', (e) => { if (e.key === 'Escape') hidePanel(); });

/* ── Kính ── */
const canFloat = 'documentPictureInPicture' in window;
async function openLens() {
    if (canFloat && !state.pip) {
        try {
            const pip = await documentPictureInPicture.requestWindow({ width: 380, height: 560 });
            state.pip = pip;
            const root = pip.document.documentElement;
            root.lang = document.documentElement.lang;
            root.dataset.theme = document.documentElement.dataset.theme;
            pip.document.title = t.lens;
            document.querySelectorAll('style, link[rel=stylesheet]').forEach((node) => pip.document.head.append(node.cloneNode(true)));
            pip.document.body.className = 'hoc-pip';
            wire(pip.document);
            panel.hidden = true;
            pip.addEventListener('pagehide', () => { state.pip = null; });
        } catch { panel.hidden = dialog.open; }
    }
    showLens();
}
new MutationObserver(() => {
    if (state.pip) state.pip.document.documentElement.dataset.theme = document.documentElement.dataset.theme;
}).observe(document.documentElement, { attributeFilter: ['data-theme'] });

const button = (act, label, main = false, more = '') => `<button type="button" class="hoc-btn${main ? ' is-main' : ''}" data-act="${act}" ${more}>${esc(label)}</button>`;
const chips = (words, lang) => (words.length ? `<div class="hoc-chips">${words.map((w, n) => `<button type="button" class="hoc-chip" data-act="word" data-n="${n}" lang="${lang}">${esc(w.headword)}</button>`).join('')}</div>` : '');
const signIn = () => (keep.can ? '' : `<span>${esc(keep.hint)} <a href="${esc(keep.url)}" data-signin target="_blank" rel="noopener">${esc(keep.link)}</a></span>`);
function result(out) {
    if (out.note) return `<p>${esc(out.note)}</p>`;
    const failed = out.failed ? `<p role="alert">${esc(out.failed)}</p>` : '';
    if (out.clip) {
        return `<p class="hoc-done">${esc(t.was_cut)}<button type="button" class="hoc-link" data-act="uncut" data-id="${esc(out.clip.id)}">${esc(t.undo)}</button></p>${failed}
            <article class="hoc-clip"><div><blockquote lang="${out.lang}" data-clip="${esc(out.clip.id)}" data-marks="${esc(JSON.stringify(out.clip.marks))}">${esc(out.clip.text)}</blockquote></div></article>${chips(out.words, out.lang)}`;
    }
    const cut = keep.can && !out.back ? button('cut', t.cut) : '';
    if (out.word) {
        const w = out.word, group = w.entries[0], reading = group?.reading || w.reading;
        const about = [reading && reading !== w.headword && `<span lang="${out.lang}">${esc(reading)}</span>`, group?.part_of_speech && esc(group.part_of_speech)].filter(Boolean).join(' · ');
        return `<h3 lang="${out.lang}">${esc(w.headword)}</h3>${about ? `<div class="hoc-read">${about}</div>` : ''}
            <ul>${(group?.meanings ?? []).slice(0, 3).map((m) => `<li${group.lang === 'vi' ? '' : ` lang="${esc(group.lang)}"`}>${esc(tidy(m))}</li>`).join('')}</ul>${failed}
            <div class="hoc-keep">${keep.can ? button('save', w.saved ? t.saved : t.save, true, w.saved ? 'disabled' : '') : ''}${cut}${out.back ? button('back', t.back) : ''}${signIn()}</div>
            <p class="hoc-credit">${credit(w)}</p>`;
    }
    return `${out.words.length ? chips(out.words, out.lang) : `<p>${esc(t.not_found)}</p>`}${failed}<div class="hoc-keep">${cut}${signIn()}</div>`;
}
const lensHome = () => (state.pip ? state.pip.document.body : panel);
/** The answer is redrawn on its own: the field keeps the reader's place, and screen readers hear the change. */
const showResult = () => {
    const box = lensHome().querySelector('.hoc-out'), { out } = state;
    if (!box) return;
    holdFocus(box, () => box, () => { box.innerHTML = out ? result(out) : ''; });
    dress(box);
};
function showLens() {
    const home = lensHome(), { article, paper } = state;
    home.innerHTML = `<div class="hoc-lens">
        <div class="hoc-lens-top">${esc(t.lens)}${state.pip ? '' : `<button type="button" class="hoc-x" data-act="hide" aria-label="${esc(t.close)}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>`}</div>
        ${article ? `<div class="hoc-now"><p lang="${paper.lang}">${esc(article.title)}</p><a class="hoc-btn is-main" data-act="visit" href="${esc(article.url)}" target="_blank" rel="noopener">${esc(t.open)}</a></div>` : ''}
        <form class="hoc-drop"><input name="q" aria-label="${esc(t.field)}" placeholder="${esc(state.pip ? t.drop : t.paste_here)}" autocomplete="off" enterkeyhint="search">${button('paste', t.paste)}</form>
        <div class="hoc-out" aria-live="polite" tabindex="-1"></div></div>`;
    showResult();
}
const say = (out) => { state.out = out; showResult(); };

/** A word shows its meaning, a sentence goes into the clippings. */
async function take(raw) {
    const text = String(raw || '').replace(/\s+/g, ' ').trim();
    if (!text) return;
    const input = lensHome().querySelector('.hoc-drop input');
    input.value = '';
    if (!matchMedia('(hover: hover)').matches) input.blur(); // the keyboard would cover the answer
    if (text.length > MAX_CLIP) { say({ note: t.too_long }); return; }
    const lang = /[\u3040-\u30ff\u3400-\u9fff]/.test(text) ? 'ja' : 'en';
    const sentence = lang === 'ja' ? text.length > 10 || /[。、]/.test(text) : text.split(' ').length > 4;
    const waiting = { note: t.loading };
    say(waiting);
    let words = [];
    try {
        ({ words } = await api(`${urls.look}?${new URLSearchParams({ lang, text })}`));
    } catch {
        if (state.out === waiting && !(sentence && keep.can)) say({ note: t.error });
        if (!(sentence && keep.can)) return;
    }
    if (state.out !== waiting) return; // something newer was dropped meanwhile
    words = words.filter((w, n) => w.entries.length && words.findIndex((x) => x.headword === w.headword) === n);
    const out = { text, lang, words: sentence ? words.filter((w) => w.headword.length > 1).slice(0, 12) : words };
    if (sentence && keep.can) await snip(out);
    else say(words.length === 1 && !sentence ? { ...out, word: words[0] } : out);
}
async function snip(out) {
    try {
        const clip = await api(urls.clip, 'POST', { article_id: state.article?.id ?? null, lang: out.lang, text: out.text });
        say({ clip, lang: out.lang, words: out.word ? [] : out.words });
        refresh();
    } catch { say({ ...out, failed: t.save_error }); }
}

/* ── Clippings: torn paper, with marks kept as [from, to, kind] ── */
const torn = (id) => {
    let seed = [...id].reduce((n, c) => (n * 31 + c.charCodeAt(0)) % 9973, 7) + 1;
    const next = () => (seed = seed * 16807 % 2147483647) / 2147483647, edge = [];
    for (let x = 0; x <= 100; x += 4) edge.push(`${x}% ${(next() * 7).toFixed(1)}px`);
    for (let x = 100; x >= 0; x -= 4) edge.push(`${x}% calc(100% - ${(next() * 7).toFixed(1)}px)`);
    return `polygon(${edge.join()})`;
};
const inked = (text, marks) => {
    const cuts = [...new Set([0, text.length, ...marks.flatMap(([from, to]) => [from, to])])].sort((a, b) => a - b);
    return cuts.slice(1).map((to, n) => {
        const from = cuts[n], has = (kind) => marks.some((m) => m[2] === kind && m[0] <= from && m[1] >= to);
        let html = esc(text.slice(from, to));
        if (has('u')) html = `<u>${html}</u>`;
        return has('mark') ? `<mark>${html}</mark>` : html;
    }).join('');
};
const dress = (root) => root.querySelectorAll('[data-clip]').forEach((quote) => {
    quote.innerHTML = inked(quote.textContent, JSON.parse(quote.dataset.marks));
    quote.parentNode.style.clipPath = torn(quote.dataset.clip);
});
/** Overlapping strokes of one kind become one, so the list stays short. */
const drawOver = (marks, from, to, kind) => {
    if (!kind) return marks.flatMap(([a, b, k]) => [[a, Math.min(b, from), k], [Math.max(a, to), b, k]].filter(([x, y]) => x < y));
    const touching = marks.filter(([a, b, k]) => k === kind && a <= to && b >= from);
    return [...marks.filter((m) => !touching.includes(m)), [Math.min(from, ...touching.map((m) => m[0])), Math.max(to, ...touching.map((m) => m[1])), kind]];
};
const clipUrl = (id) => `${urls.clip}/${id}`;
const saved = new Map(); // clipping -> the marks the server has
let inking = Promise.resolve();
function ink(id, from, to, kind) {
    const quotes = () => [document, state.pip?.document].filter(Boolean).flatMap((d) => [...d.querySelectorAll(`[data-clip="${id}"]`)]);
    const before = quotes()[0].dataset.marks, after = JSON.stringify(drawOver(JSON.parse(before), from, to, kind));
    const show = (marks) => {
        quotes().forEach((quote) => { quote.dataset.marks = marks; dress(quote.parentNode); });
        if (state.out?.clip?.id === id) state.out.clip.marks = JSON.parse(marks);
    };
    if (!saved.has(id)) saved.set(id, before);
    show(after);
    // One at a time, each with every stroke so far. A failed one is taken back only if no later stroke carries it.
    inking = inking.then(async () => {
        try { await api(clipUrl(id), 'PATCH', { marks: JSON.parse(after) }); saved.set(id, after); } catch {
            if (quotes()[0]?.dataset.marks === after) show(saved.get(id));
        }
    });
}
/** A word taken out of the list can be saved again from the lens. */
function unsaved(lang, headword) {
    for (let out = state.out; out; out = out.back) {
        if (out.lang === lang) [out.word, ...(out.words ?? [])].forEach((w) => { if (w?.headword === headword) w.saved = false; });
    }
    showResult();
}
async function uncut(id) {
    try {
        await api(clipUrl(id), 'DELETE');
        if (state.out?.clip?.id === id) say(null);
        refresh();
    } catch { /* it stays where it is */ }
}

/** What the reader keeps is drawn by the server. Leaving the page would close the lens, so only this part is fetched again. */
async function refresh(url = location.href) {
    const kept = document.getElementById('hoc-kept');
    if (!kept) return;
    try {
        const response = await fetch(url, { headers: { Accept: 'text/html' } });
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('hoc-kept');
        if (!response.ok || !fresh) return;
        holdFocus(kept, (now, next) => next ?? now, () => { kept.replaceWith(fresh); dress(fresh); return fresh; });
        if (url !== location.href) history.replaceState(null, '', url);
    } catch { /* the next visit shows it */ }
}

/** The reader went to sign in or verify in another tab. Reloading would close the lens, so what they may keep is read again. */
async function welcome() {
    if (!state.signingIn || keep.can) return;
    try {
        const fresh = new DOMParser().parseFromString(await (await fetch(location.href, { headers: { Accept: 'text/html' } })).text(), 'text/html');
        const now = JSON.parse(fresh.getElementById('hoc-data').textContent).keep, kept = fresh.getElementById('hoc-kept');
        const news = now.url !== keep.url;
        keep = now;
        csrf = fresh.querySelector('meta[name="csrf-token"]').content;
        if (kept && !document.getElementById('hoc-kept')) { panel.after(kept); dress(kept); }
        if (news) showResult();
    } catch { /* tried again on the next return */ }
}

/* ── The same handlers serve the page and the floating window ── */
const plain = (data) => {
    const html = data.getData('text/html');
    if (!/<rt[\s>]/i.test(html)) return data.getData('text/plain');
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll(NO_FURIGANA).forEach((node) => node.remove());
    return doc.body.textContent;
};
function wire(doc) {
    const inPage = doc === document;
    doc.defaultView.addEventListener('focus', welcome);
    const pen = doc.createElement('div');
    pen.className = 'hoc-pen';
    pen.hidden = true;
    pen.innerHTML = [['mark', t.mark], ['u', t.underline], ['', t.clean]].map(([kind, label]) => `<button type="button" data-ink="${kind}">${esc(label)}</button>`).join('');
    doc.documentElement.append(pen);
    let stroke = null;
    doc.addEventListener('selectionchange', () => {
        const selection = doc.getSelection(), range = selection.rangeCount && !selection.isCollapsed ? selection.getRangeAt(0) : null;
        const node = range?.commonAncestorContainer, quote = (node?.nodeType === 3 ? node.parentElement : node)?.closest?.('[data-clip]');
        pen.hidden = !quote;
        stroke = null;
        if (!quote) return;
        const before = doc.createRange();
        before.selectNodeContents(quote);
        before.setEnd(range.startContainer, range.startOffset);
        const from = before.toString().length, box = range.getBoundingClientRect(), view = doc.defaultView;
        stroke = [quote.dataset.clip, from, from + range.toString().length];
        pen.style.top = `${box.bottom + view.scrollY + 10}px`;
        pen.style.left = `${Math.max(8, Math.min(box.left, view.innerWidth - pen.offsetWidth - 8))}px`;
    });
    pen.addEventListener('pointerdown', (e) => e.preventDefault());
    pen.addEventListener('click', (e) => {
        const kind = e.target.dataset.ink;
        if (kind === undefined || !stroke) return;
        ink(...stroke, kind);
        doc.getSelection().removeAllRanges();
    });

    const zone = (e) => (inPage ? e.target.closest?.('.hoc-lens') : doc.body)?.querySelector('.hoc-drop');
    doc.addEventListener('dragover', (e) => { const z = zone(e); if (z) { e.preventDefault(); z.classList.add('is-over'); } });
    doc.addEventListener('dragleave', (e) => { if (!e.relatedTarget) doc.querySelector('.hoc-drop')?.classList.remove('is-over'); });
    doc.addEventListener('drop', (e) => { if (zone(e)) { e.preventDefault(); take(plain(e.dataTransfer)); } });
    doc.addEventListener('paste', (e) => { if (zone(e)) { e.preventDefault(); take(plain(e.clipboardData)); } });
    doc.addEventListener('submit', async (e) => {
        if (e.target.matches('.hoc-drop')) { e.preventDefault(); take(e.target.q.value); }
        if (e.target.matches('[data-unsave]')) {
            e.preventDefault();
            const { lang, headword } = Object.fromEntries(new FormData(e.target));
            try { await api(urls.word, 'DELETE', { lang, headword }); unsaved(lang, headword); refresh(); } catch { e.target.submit(); }
        }
    });
    doc.addEventListener('click', async (e) => {
        const clipping = e.target.closest?.('[data-uncut]');
        if (clipping) uncut(clipping.dataset.uncut);
        const page = e.target.closest?.('#hoc-kept .pagination a');
        if (page && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); refresh(page.href); }

        if (e.target.closest?.('.vf-bookmarklet')) { // it belongs on the bookmarks bar; here it would send this page
            e.preventDefault();
            const hint = document.getElementById('hoc-send-hint');
            hint.hidden = false;
            hint.textContent = hint.dataset.hint;
        }
        if (e.target.closest?.('[data-signin]')) state.signingIn = true;

        const act = e.target.closest?.('[data-act]'), out = state.out;
        switch (act?.dataset.act) {
            case 'visit': if (visit(doc.defaultView)) e.preventDefault(); break;
            case 'hide': hidePanel(); break;
            case 'cut':
                if (state.busy) break;
                state.busy = true;
                await snip(out);
                state.busy = false;
                break;
            case 'uncut': uncut(act.dataset.id); break;
            case 'word': say({ text: out.text ?? out.clip.text, lang: out.lang, word: out.words[act.dataset.n], back: out }); break;
            case 'back': say(out.back); break;
            case 'save':
                if (state.busy) break;
                state.busy = true;
                try {
                    await api(urls.word, 'POST', { article_id: state.article?.id ?? null, lang: out.lang, ...wordFields(out.word), sentence: out.back ? out.text : null });
                    out.word.saved = true;
                    if (state.out === out) say({ ...out, failed: null });
                    refresh();
                } catch { if (state.out === out) say({ ...out, failed: t.save_error }); }
                state.busy = false;
                break;
            case 'paste': {
                const input = doc.querySelector('.hoc-drop input');
                if (input.value.trim()) { take(input.value); break; }
                try { await take(await doc.defaultView.navigator.clipboard.readText()); } catch { input.placeholder = t.paste_hint; input.focus(); }
            }
        }
    });
}
wire(document);
dress(document);
