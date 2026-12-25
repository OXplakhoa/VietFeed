import { showToast } from './toast';

const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];
const STRIKE = '<svg class="ad-strike" viewBox="0 0 400 14" preserveAspectRatio="none" aria-hidden="true"><path pathLength="1" vector-effect="non-scaling-stroke" d="M2 9C60 4 118 10 180 6S310 9 398 4"/></svg>';
const EASE = 'cubic-bezier(.16,1,.3,1)';
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const token = () => $('meta[name="csrf-token"]').content;
const fold = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase();
const say = (message, options = {}) => showToast(message, { closeLabel: 'Đóng', ...options });
const oops = (message) => say(message, { type: 'error', duration: 8000 });

/** `again` marks a failure that says nothing about the request itself, so the same one may be sent again. */
async function send(url, body) {
    try {
        const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token() }, body });
        const data = await response.json().catch(() => ({}));
        if (response.ok) return data;
        if (response.status === 419 || response.status === 401) return { error: 'Phiên đăng nhập đã hết hạn. Hãy tải lại trang.' };
        if (response.status === 403) return { error: 'Bạn không có quyền làm việc này.' };
        return { error: (response.status === 422 && data.message) || 'Chưa làm được. Vui lòng thử lại.', again: response.status === 429 || response.status >= 500 };
    } catch {
        return { error: 'Mất kết nối, chưa làm được. Vui lòng thử lại.', again: true };
    }
}

// ── Undo: the server names the request that takes an action back; Z runs the latest one. ──
const undos = [];
/** Shows the page as it is now and says there what was done. */
function reload(result) { sessionStorage.setItem('ad-done', JSON.stringify(result)); location.reload(); }
function offerUndo(message, undo, after) {
    if (!undo) return say(message);
    let ran = false;
    let close = () => {};
    const run = async () => {
        if (ran) return;
        ran = true;
        undos.splice(undos.indexOf(run), 1);
        close();
        const body = new FormData();
        if (undo.method) body.set('_method', undo.method);
        Object.entries(undo.data ?? {}).forEach(([key, value]) => (Array.isArray(value) ? value.forEach((v) => body.append(`${key}[]`, v)) : body.set(key, value)));
        const result = await send(undo.url, body);
        if (result.error) {
            if (!result.again) { oops(result.error); return; }
            ran = false;
            undos.push(run);
            close = say(result.error, { type: 'error', duration: 9000, action: { label: 'Thử lại', run } });
            return;
        }
        if (after) { after(); say(result.message); } else reload(result);
    };
    undos.push(run);
    close = say(message, { duration: 9000, action: { label: 'Hoàn tác', run } });
}

// ── The queue ─────────────────────────────────────────────────
function count(name, by) {
    let left = 0;
    $$(`[data-count="${name}"], [data-count="today"]`).forEach((badge) => {
        const next = Math.max(0, Number(badge.textContent) + by);
        badge.textContent = next;
        badge.hidden = next === 0;
        if (badge.dataset.count === 'today') left = next;
    });
    const line = $('[data-waiting]');
    if (line) line.textContent = left ? `${left} việc đang chờ.` : 'Không có việc nào chờ.';
    const empty = $('[data-empty]');
    if (empty) empty.hidden = left > 0;
    const hint = $('.ad-hint');
    if (hint) hint.hidden = left === 0;
}

/** Rows below a finished one glide into place. */
function glide(change) {
    const rows = $$('.ad-queue li, .ad-queue section');
    const was = new Map(rows.map((el) => [el, el.getBoundingClientRect().top]));
    change();
    if (calm.matches) return;
    rows.filter((el) => el.isConnected && el.matches('li')).forEach((el) => {
        const y = was.get(el) - el.getBoundingClientRect().top;
        if (Math.abs(y) > 1) el.animate([{ transform: `translateY(${y}px)` }, { transform: 'none' }], { duration: 260, easing: EASE });
    });
}

function finish(row, message, undo) {
    const group = row.closest('section');
    const list = row.parentElement;
    const next = row.nextElementSibling;
    row.classList.add('is-done');
    $('details', row).open = false;
    row.insertAdjacentHTML('beforeend', STRIKE);
    row.inert = true;
    count(group.dataset.group, -1);
    // With more waiting than the page shows, the link to all of them stays when its rows are done.
    const timer = setTimeout(() => glide(() => { row.remove(); group.hidden = !list.children.length && !Number($('h2 [data-count]', group).textContent); }), 620);
    offerUndo(message, undo, () => {
        clearTimeout(timer);
        glide(() => {
            row.classList.remove('is-done');
            row.inert = false;
            $('.ad-strike', row)?.remove();
            group.hidden = false;
            if (!row.isConnected) list.insertBefore(row, next?.parentElement === list ? next : null);
        });
        $$('button', row).forEach((button) => { button.disabled = false; });
        count(group.dataset.group, 1);
        $('summary', row).focus({ preventScroll: true });
    });
    const after = $$('.ad-queue li:not(.is-done) > details > summary');
    (after.find((el) => row.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING) ?? after.at(-1))?.focus({ preventScroll: true });
}

function label(form) {
    const chosen = $('input[data-press]:checked', form);
    const button = $('[data-main]', form);
    if (!$('input[data-press]', form)) return;
    $$('[data-for]', form).forEach((part) => {
        const on = !!chosen && part.dataset.for.split(' ').includes(chosen.value);
        part.hidden = !on;
        $$('input, textarea', part).forEach((field) => { field.disabled = !on; });
    });
    const days = $('[name="duration_days"]:checked:not(:disabled)', form);
    delete button.dataset.armed;
    button.disabled = !chosen;
    button.classList.toggle('ad-hard', ['mute', 'temporary_ban', 'permanent_ban'].includes(chosen?.value));
    button.classList.toggle('ad-go', !button.classList.contains('ad-hard'));
    button.textContent = chosen ? chosen.dataset.press + (days ? ` ${days.value} ngày` : '') : 'Chọn một quyết định';
}

/** A press that cannot be taken back asks for a second press on the same button. */
function sure(button, question) {
    if (!question) return true;
    const calmDown = () => { button.textContent = button.dataset.armed; delete button.dataset.armed; };
    clearTimeout(button.wait);
    if (button.dataset.armed) { calmDown(); return true; }
    button.dataset.armed = button.textContent;
    button.textContent = question;
    button.wait = setTimeout(() => { if (button.dataset.armed) calmDown(); }, 4000);
    return false;
}

async function decide(form, button) {
    if (!sure(button, button.dataset.sure ?? $('input[data-sure]:checked', form)?.dataset.sure)) return;
    const text = button.textContent;
    const body = new FormData(form, button);
    const row = form.closest('.ad-queue li');
    const buttons = $$('button', form);
    buttons.forEach((other) => { other.disabled = true; });
    button.textContent = 'Đang lưu…';
    const result = await send(button.hasAttribute('formaction') ? button.formAction : form.action, body);
    button.textContent = text;
    if (result.error) {
        buttons.forEach((other) => { other.disabled = false; });
        oops(result.error);
        return;
    }
    if (row) finish(row, result.message, result.undo);
    else reload(result);
}

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!form.matches('[data-decide]')) return;
    e.preventDefault();
    const button = e.submitter ?? $('[data-main]', form);
    if (!button.disabled) decide(form, button);
});
document.addEventListener('change', (e) => {
    if (e.target.form?.matches('[data-decide]')) label(e.target.form);
    if (e.target.matches('.ad-pick')) picks(e.target);
});
$$('[data-decide]').forEach(label);
// On a phone the tabs are one row that scrolls: start at the chosen one.
$$('.ad-tabs [aria-current]').forEach((tab) => { tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 16; });

// ── Several comments at once ──────────────────────────────────
function picks(box) {
    if (box.dataset.all !== undefined) $$('.ad-pick[name]').forEach((other) => { other.checked = box.checked; });
    const n = $$('.ad-pick[name]:checked').length;
    const bar = $('[data-bulk]');
    bar.hidden = n === 0;
    $('[data-n]', bar).textContent = n;
}

// ── Quick find ────────────────────────────────────────────────
const finder = $('#ad-finder');
const field = $('input', finder);
const pages = $$('body > .ad-nav a:not(.ad-logo)').map((a) => ({ name: $('span', a)?.textContent.trim() ?? a.getAttribute('aria-label'), kind: 'Trang', url: a.href }));
let at = 0;
let asked = 0;
let timer = 0;
function show(hits) {
    const list = $('ul', finder);
    list.replaceChildren(...hits.map(({ name, kind, url }) => {
        const li = document.createElement('li');
        const a = document.createElement('a');
        const span = document.createElement('span');
        const small = document.createElement('small');
        a.href = url; span.textContent = name; small.textContent = kind;
        a.append(span, small); li.append(a);
        return li;
    }));
    if (!hits.length) list.innerHTML = '<li class="ad-none">Không tìm thấy</li>';
    mark(0);
}
function mark(i) {
    const links = $$('a', finder);
    at = links.length ? (i + links.length) % links.length : 0;
    links.forEach((a, n) => a.classList.toggle('is-on', n === at));
    links[at]?.scrollIntoView({ block: 'nearest' });
}
function look() {
    const q = field.value.trim();
    const near = pages.filter((page) => fold(page.name).includes(fold(q)));
    const mine = ++asked;
    clearTimeout(timer);
    show(near);
    if (q.length < 2) return;
    timer = setTimeout(async () => {
        const response = await fetch(`${document.body.dataset.find}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (mine === asked && response?.ok) show([...near, ...await response.json()]);
    }, 180);
}
field.addEventListener('input', look);
function openFinder() { if (!finder.open) finder.showModal(); field.value = ''; look(); field.focus(); }

// ── Buttons and keys ──────────────────────────────────────────
const DO = { find: openFinder, menu: () => $('#ad-menu').showModal(), help: () => { $('#ad-menu').close(); $('#ad-keys').showModal(); } };
document.addEventListener('click', (e) => {
    if (e.target.matches('dialog.ad-dialog')) e.target.close();
    DO[e.target.closest('[data-ad]')?.dataset.ad]?.();
});

// Runs before the reader's own Ctrl K.
document.addEventListener('keydown', (e) => {
    const mod = e.ctrlKey || e.metaKey;
    const key = e.key.toLowerCase();
    if (mod && !e.altKey && key === 'k') { e.preventDefault(); e.stopImmediatePropagation(); openFinder(); return; }
    if (finder.open) {
        if (key === 'escape') { e.preventDefault(); finder.close(); } // a search field would only empty itself
        if (key === 'arrowdown' || key === 'arrowup') { e.preventDefault(); mark(at + (key === 'arrowdown' ? 1 : -1)); }
        if (key === 'enter' && !e.isComposing) { e.preventDefault(); $('a.is-on', finder)?.click(); }
        return;
    }
    if ($('dialog[open]') || $('#vf-confirm-backdrop.open')) return;
    const typing = e.target.matches('textarea, select, input:not([type=radio], [type=checkbox])') || e.target.isContentEditable;
    // A key held down is one press: only moving through the queue repeats.
    if (e.repeat && key !== 'j' && key !== 'k') {
        if (key === 'enter' && (mod || !typing)) e.preventDefault();
        return;
    }
    const row = document.activeElement.closest('.ad-queue li'); // keys act on the item in focus, not on another one left open
    const form = $('details[open] [data-decide]', row ?? document) ?? $('.ad-main > * [data-decide]:not(details *)');
    if (mod && key === 'enter' && form) { e.preventDefault(); form.requestSubmit($('[data-main]', form)); return; }
    if (typing) return;
    if (e.altKey && !mod && /^Digit[1-9]$/.test(e.code)) {
        const link = $(`body > .ad-nav [data-alt="${e.code[5]}"]`);
        if (link) { e.preventDefault(); location.assign(link.href); }
        return;
    }
    if (mod || e.altKey) return;
    if (key === '?') { DO.help(); return; }
    if (key === 'z') { undos.at(-1)?.(); return; }
    if (key === 'j' || key === 'k') {
        const rows = $$('.ad-queue li:not(.is-done) > :is(details > summary, a), .ad-queue li:not(.is-done) summary').filter((el) => el.getClientRects().length);
        if (!rows.length) return;
        const now = rows.findIndex(row ? (el) => row.contains(el) : (el) => el.parentElement.open);
        const next = rows[Math.max(0, Math.min(rows.length - 1, now < 0 ? 0 : now + (key === 'j' ? 1 : -1)))];
        if (next.matches('summary')) next.parentElement.open = true;
        else $$('.ad-queue details[open]').forEach((other) => { other.open = false; });
        next.focus({ preventScroll: true });
        next.scrollIntoView({ block: 'nearest' });
        return;
    }
    if (/^[1-9]$/.test(key) && form) {
        const choice = $$('input[data-press]', form).find((input) => $('kbd', input.parentElement).textContent === key);
        if (choice) { choice.checked = true; label(form); }
    }
}, true);

// ── What the previous page did ────────────────────────────────
const flash = $('#ad-flash');
// The browser's Back shows the old page again, message included: that action is not news any more.
const back = performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
if (flash && !back) offerUndo(flash.textContent.trim(), flash.dataset.undo ? JSON.parse(flash.dataset.undo) : null);
const done = sessionStorage.getItem('ad-done');
if (done) {
    sessionStorage.removeItem('ad-done');
    const { message, undo } = JSON.parse(done);
    offerUndo(message, undo);
}
