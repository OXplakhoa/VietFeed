// Trang Học: pick an article from a front page to read here or on its own site, and manage kept clippings and words.
import { dress } from './clipping';
import { esc } from './dictionary';
import { initFan } from './newsstand-fan';

const { papers, urls, t } = JSON.parse(document.getElementById('hoc-data').textContent);
const byKey = new Map(papers.map((p) => [p.key, p]));
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
const dialog = document.getElementById('hoc-paper');
let current = papers[0];

const api = async (url, method, body = null) => {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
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
const rowHtml = (paper, a) => {
    const ext = !a.read;
    const meta = [esc(a.meta), ext && `<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden">${esc(t.ext)}</span>`].filter(Boolean).join(' ');
    return `<li><a class="hoc-row" href="${esc(a.read || a.url)}"${ext ? ' target="_blank" rel="noopener"' : ''}><b lang="${paper.lang}">${esc(a.title)}</b>${meta ? `<small>${meta}</small>` : ''}</a></li>`;
};
const showPaper = () => holdFocus(dialog, () => $('.hoc-row') ?? $('[data-close]'), () => {
    const paper = current;
    dialog.querySelectorAll('.hoc-seg button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.lang === paper.lang));
    $('.hoc-tabs').innerHTML = papers.filter((p) => p.lang === paper.lang)
        .map((p) => `<button type="button" data-paper="${esc(p.key)}" aria-pressed="${p.key === paper.key}" lang="${p.lang}">${esc(p.name)}</button>`).join('');
    $('.hoc-name').textContent = paper.name;
    $('.hoc-name').lang = paper.lang;
    $('.hoc-rows').innerHTML = paper.articles.map((a) => rowHtml(paper, a)).join('');
    const note = $('.hoc-note');
    note.hidden = Boolean(paper.readable);
    note.innerHTML = paper.readable ? '' : `${esc(t.link_out).replace(':paper', `<span lang="${paper.lang}">${esc(paper.name)}</span>`)} <a class="hoc-link" href="${esc(urls.paste)}">${esc(t.paste)}</a>`;
});
const turnTo = (paper) => {
    if (!paper) return;
    current = paper;
    showPaper();
};
initFan(document.getElementById('hoc-fan'), dialog, (key) => {
    turnTo(byKey.get(key));
    if (!dialog.open) dialog.showModal();
});
dialog.addEventListener('click', (e) => {
    const { lang, paper } = e.target.closest('button')?.dataset ?? {};
    if (lang) turnTo(papers.find((p) => p.lang === lang));
    if (paper) turnTo(byKey.get(paper));
});

const randomPool = papers.filter((p) => p.random && p.readable).flatMap((p) => p.articles).filter((a) => a.read);
const randomBtn = document.querySelector('[data-random]');
randomBtn?.addEventListener('click', () => location.assign(randomPool[Math.floor(Math.random() * randomPool.length)].read));

/* ── Marks on the clippings (clipping.js draws them) ── */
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
    const quotes = () => [...document.querySelectorAll(`[data-clip="${CSS.escape(id)}"]`)];
    const before = quotes()[0].dataset.marks, after = JSON.stringify(drawOver(JSON.parse(before), from, to, kind));
    const show = (marks) => quotes().forEach((quote) => { quote.dataset.marks = marks; dress(quote.parentNode); });
    if (!saved.has(id)) saved.set(id, before);
    show(after);
    // One at a time, each with every stroke so far. A failed one is taken back only if no later stroke carries it.
    inking = inking.then(async () => {
        try { await api(clipUrl(id), 'PATCH', { marks: JSON.parse(after) }); saved.set(id, after); } catch {
            if (quotes()[0]?.dataset.marks === after) show(saved.get(id));
        }
    });
}
async function uncut(id) {
    try {
        await api(clipUrl(id), 'DELETE');
        refresh();
    } catch { /* it stays where it is */ }
}

/** What the reader keeps is drawn by the server; only this section is fetched again so the page stays put. */
let asked = 0;
async function refresh(url = location.href) {
    const turn = ++asked;
    const kept = document.getElementById('hoc-kept');
    if (!kept) return;
    try {
        const response = await fetch(url, { headers: { Accept: 'text/html' } });
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('hoc-kept');
        if (!response.ok || !fresh || turn !== asked) return; // a later refresh is on its way
        holdFocus(kept, (now, next) => next ?? now, () => { kept.replaceWith(fresh); dress(fresh); return fresh; });
        if (url !== location.href) history.replaceState(null, '', url);
    } catch { /* the next visit shows it */ }
}

/* ── Pen toolbar and kept-list actions ── */
const pen = document.createElement('div');
pen.className = 'hoc-pen';
pen.hidden = true;
pen.innerHTML = [['mark', t.mark], ['u', t.underline], ['', t.clean]].map(([kind, label]) => `<button type="button" data-ink="${kind}">${esc(label)}</button>`).join('');
document.documentElement.append(pen);
let stroke = null;
document.addEventListener('selectionchange', () => {
    const selection = document.getSelection(), range = selection.rangeCount && !selection.isCollapsed ? selection.getRangeAt(0) : null;
    const node = range?.commonAncestorContainer, quote = (node?.nodeType === 3 ? node.parentElement : node)?.closest?.('[data-clip]');
    pen.hidden = !quote;
    stroke = null;
    if (!quote) return;
    const before = document.createRange();
    before.selectNodeContents(quote);
    before.setEnd(range.startContainer, range.startOffset);
    const from = before.toString().length, box = range.getBoundingClientRect();
    stroke = [quote.dataset.clip, from, from + range.toString().length];
    pen.style.top = `${box.bottom + scrollY + 10}px`;
    pen.style.left = `${Math.max(8, Math.min(box.left, innerWidth - pen.offsetWidth - 8))}px`;
});
pen.addEventListener('pointerdown', (e) => e.preventDefault());
pen.addEventListener('click', (e) => {
    const kind = e.target.dataset.ink;
    if (kind === undefined || !stroke) return;
    ink(...stroke, kind);
    document.getSelection().removeAllRanges();
});

document.addEventListener('submit', async (e) => {
    if (!e.target.matches('[data-unsave]')) return;
    e.preventDefault();
    const { lang, headword } = Object.fromEntries(new FormData(e.target));
    try { await api(urls.word, 'DELETE', { lang, headword }); refresh(); } catch { e.target.submit(); }
});
document.addEventListener('click', (e) => {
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
});

dress(document);
