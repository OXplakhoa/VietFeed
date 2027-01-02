import { n, rng } from './kit.js';

// Xin chữ: at Tết you ask the scholar for one word to keep. The goat's seal gives it:
// red paper is laid down, the word is written with a brush, the seal is pressed last.

const t = (key) => (window.VF_I18N && window.VF_I18N[key]) || key;
const WORDS = [ // the word, the same without its marks (written first), what it wishes
    ['An', 'An', 'Nhà yên, lòng nhẹ.'],
    ['Phúc', 'Phuc', 'Điều lành đến từ điều mình cho đi.'],
    ['Lộc', 'Loc', 'Cành nảy chồi, việc nảy quả.'],
    ['Tâm', 'Tam', 'Làm gì cũng để lòng mình vào đó.'],
    ['Nhẫn', 'Nhan', 'Chậm một nhịp, đến đúng chỗ.'],
    ['Đạt', 'Đat', 'Theo đến cùng rồi sẽ xong.'],
    ['Tín', 'Tın', 'Một lời nói ra, giữ trọn một lời.'],
    ['Học', 'Hoc', 'Mỗi ngày thêm một điều chưa biết.'],
    ['Thọ', 'Tho', 'Sống lâu, sống khỏe, sống vui.'],
];
const SHEET = { w: 244, h: 322, x: 122, y: 118, wordW: 172, wordH: 112 }; // x, y: the middle of the word
const INK = '#1a0b07';
const FONT = '400 100px "Water Brush"';
const calm = matchMedia('(prefers-reduced-motion:reduce)');

/* ---------- which word: one a day, unless the reader asks for another ---------- */
const KEY = 'vf-tet-chu';
const today = () => { const d = new Date(); return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`; };
let mine = null; // the word in hand, also when the browser keeps nothing
function kept() {
    try {
        const saved = JSON.parse(localStorage.getItem(KEY));
        if (saved && saved.d === today() && WORDS[saved.i]) return saved.i;
    } catch { /* nothing kept */ }
    return mine;
}
function pickNew() {
    let i;
    do i = Math.random() * WORDS.length | 0; while (i === mine);
    mine = i;
    try { localStorage.setItem(KEY, JSON.stringify({ d: today(), i })); } catch { /* private mode */ }
    return i;
}

/* ---------- the brush: its font is fetched once, when the page is at rest or the pointer comes near ---------- */
let brush = null;
function loadBrush() {
    if (brush) return brush;
    const letters = [...new Set(WORDS.map((w) => w[0] + w[1]).join(''))].join('');
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = `https://fonts.googleapis.com/css2?family=Water+Brush&text=${encodeURIComponent(letters)}&display=block`;
    const loaded = new Promise((done) => { link.onload = link.onerror = done; })
        .then(() => document.fonts.load(FONT, letters)).catch(() => {});
    document.head.append(link);
    brush = Promise.race([loaded, new Promise((done) => setTimeout(done, 1800))]);
    return brush;
}

/* ---------- the paper ---------- */
function paper() {
    const { w, h } = SHEET;
    const q = rng(31);
    const edge = [];
    const step = 13;
    const off = () => (q() - .5) * 1.7; // cut by hand
    for (let i = 3; i < w - 3; i += step) edge.push([i, 3 + off()]);
    for (let i = 3; i < h - 3; i += step) edge.push([w - 3 + off(), i]);
    for (let i = w - 3; i > 3; i -= step) edge.push([i, h - 3 + off()]);
    for (let i = h - 3; i > 3; i -= step) edge.push([3 + off(), i]);
    let gold = '';
    for (let i = 0; i < 150; i++) {
        const x = 8 + q() * (w - 16);
        const y = 8 + q() * (h - 16);
        const r = .5 + q() * q() * 3.4;
        if (Math.abs(x - 122) < 88 && Math.abs(y - 140) < 92 && q() < .82) continue; // little gold where the word stands
        gold += `<path transform="translate(${n(x)} ${n(y)}) rotate(${q() * 180 | 0})" d="M${n(-r)} ${n(-r * .5)}L${n(r * .6)} ${n(-r * .8)}L${n(r)} ${n(r * .4)}L${n(-r * .4)} ${n(r * .7)}Z" opacity="${n(.45 + q() * .5)}"/>`;
    }
    return `<svg class="xc-nen" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}" aria-hidden="true">`
        + `<path d="M${edge.map(([a, b]) => `${n(a)} ${n(b)}`).join('L')}Z" fill="#c42a1d"/><g fill="#f2c14e">${gold}</g>`
        + `<rect x="11" y="11" width="${w - 22}" height="${h - 22}" fill="none" stroke="#f2c14e" stroke-width="1.2"/></svg>`;
}

/* ---------- writing ---------- */
// The brush goes up and down across the word, or line by line down over the marks; what it has passed over is there.
function track([x, y, w, h], down) {
    const step = down ? h / 5 : Math.min(h * .3, w / 3);
    const points = [];
    if (down) {
        for (let v = y + step * .4; v < y + h + step * .5; v += step) points.push([x - 4, v], [x + w + 4, v - step * .25]);
    } else {
        for (let u = x, k = 0; u < x + w + step; u += step / 2, k++) points.push([u + (k % 2 ? 0 : step * .35), k % 2 ? y + h : y]);
    }
    const at = [0];
    for (let i = 1; i < points.length; i++) at.push(at[i - 1] + Math.hypot(points[i][0] - points[i - 1][0], points[i][1] - points[i - 1][1]));
    return { points, at, length: at[at.length - 1], width: step * 1.75 };
}

// Adds to the mask the length of stroke between two distances along the track.
function stroke(g, { points, at, width }, from, to) {
    g.lineWidth = width;
    g.beginPath();
    let on = false;
    for (let i = 1; i < points.length; i++) {
        const a = Math.max(from, at[i - 1]);
        const b = Math.min(to, at[i]);
        if (b < a) continue;
        const span = at[i] - at[i - 1] || 1;
        const point = (v) => {
            const f = (v - at[i - 1]) / span;
            return [0, 1].map((k) => points[i - 1][k] + (points[i][k] - points[i - 1][k]) * f);
        };
        if (!on) g.moveTo(...point(a));
        on = true;
        g.lineTo(...point(b));
    }
    g.stroke();
}

const pen = document.createElement('canvas').getContext('2d');
const penFont = (size) => `400 ${size}px "Water Brush","Playfair Display",serif`;

// The word lives on its own small canvas: writing it never makes the page draw anything else again.
function written([text, plain]) {
    const { w, h } = SHEET;
    const density = Math.min(2, Math.max(1, devicePixelRatio || 1));
    pen.font = penFont(100);
    const m = pen.measureText(text);
    const [l, r, up, down] = [m.actualBoundingBoxLeft, m.actualBoundingBoxRight, m.actualBoundingBoxAscent, m.actualBoundingBoxDescent];
    const s = Math.min(SHEET.wordW / (l + r), SHEET.wordH / (up + down), 1.5); // measured by its ink, so no word is wider than its place
    const x = SHEET.x - ((r - l) / 2) * s;
    const y = SHEET.y + ((up - down) / 2) * s;
    const area = [x - l * s, y - up * s, (l + r) * s, (up + down) * s];
    const leaf = () => {
        const e = document.createElement('canvas');
        e.width = Math.round(w * density);
        e.height = Math.round(h * density);
        const g = e.getContext('2d');
        g.scale(density, density);
        return [e, g];
    };
    const print = (string) => {
        const [e, g] = leaf();
        g.font = penFont(100 * s);
        g.fillStyle = INK;
        g.fillText(string, x, y);
        return e;
    };

    const [canvas, g] = leaf();
    canvas.className = 'xc-muc';
    const whole = print(text);
    const bare = text === plain ? whole : print(plain);
    const passes = [{ image: bare, path: track(area, false), ms: 980 }];
    if (bare !== whole) { // the marks come last, as by hand
        let first = 0;
        let last = text.length - 1;
        while (text[first] === plain[first]) first++;
        while (text[last] === plain[last]) last--;
        const x0 = x + pen.measureText(text.slice(0, first)).width * s - 8;
        const x1 = x + pen.measureText(text.slice(0, last + 1)).width * s + 14;
        passes.push({ image: whole, path: track([x0, area[1], x1 - x0, area[3]], true), ms: 240 });
    }

    const put = (image, how) => { g.globalCompositeOperation = how; g.drawImage(image, 0, 0, w, h); };
    const full = () => { g.clearRect(0, 0, w, h); put(whole, 'source-over'); };
    const ease = (u) => (u < .5 ? 2 * u * u : 1 - (2 - 2 * u) ** 2 / 2);
    // Resolves true when the word is finished, false when it was called off.
    const write = (alive) => new Promise((done) => {
        const [mask, mg] = leaf();
        mg.lineCap = mg.lineJoin = 'round';
        let pass = 0;
        let start = 0;
        let drawn = 0;
        const frame = (now) => {
            if (!alive()) { done(false); return; }
            if (!start) start = now;
            const { image, path, ms } = passes[pass];
            const u = Math.min(1, (now - start) / ms);
            const to = ease(u) * path.length;
            stroke(mg, path, drawn, to);
            drawn = to;
            put(mask, 'copy');
            put(image, 'source-in');
            if (pass) put(bare, 'source-over');
            if (u < 1) { requestAnimationFrame(frame); return; }
            if (++pass < passes.length) {
                start = drawn = 0;
                mg.clearRect(0, 0, w, h);
                setTimeout(() => requestAnimationFrame(frame), 90); // the brush is lifted
                return;
            }
            full();
            done(true);
        };
        requestAnimationFrame(frame);
    });
    return { canvas, full, write };
}

/* ---------- the card ---------- */
let card = null;
let button = null;
let turn = 0; // every show or close starts a new turn; an older one still writing then stops

const isOpen = () => card && card.classList.contains('is-mo');
const pause = (ms) => new Promise((done) => setTimeout(done, ms));

function close(still) {
    if (!isOpen()) return;
    turn++;
    card.classList.toggle('is-yen', !!still);
    card.classList.remove('is-mo');
    button.setAttribute('aria-expanded', 'false');
}

function sheet(i) {
    const e = document.createElement('div');
    e.className = 'xc-to';
    e.innerHTML = `<div class="xc-giay">${paper()}<p class="xc-loi" lang="vi">${WORDS[i][2]}</p><div class="xc-an"></div>`
        + '<button type="button" class="xc-khac"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M16 10a6 6 0 1 1-1.9-4.4M16.2 2.8v3.6h-3.6"/></svg></button></div>';
    const stamp = button.querySelector('svg').cloneNode(true);
    stamp.removeAttribute('width');
    stamp.removeAttribute('height');
    e.querySelector('.xc-an').append(stamp);
    const again = e.querySelector('.xc-khac');
    again.append(t('Xin chữ khác'));
    again.addEventListener('click', () => show({ fresh: true, refocus: document.activeElement === again }));
    return e;
}

async function show({ still = false, fresh = false, refocus = false } = {}) {
    const now = ++turn;
    const alive = () => now === turn && card;
    await loadBrush();
    if (!alive()) return;

    const old = fresh ? null : kept();
    const isNew = old === null;
    const i = mine = isNew ? pickNew() : old;
    const write = isNew && !calm.matches;
    const replacing = isOpen();
    const pile = card.firstChild;
    pile.querySelectorAll('.is-di').forEach((e) => e.remove());
    const before = pile.querySelector('.xc-to');
    const page = sheet(i);
    const ink = written(WORDS[i]);
    page.querySelector('.xc-nen').after(ink.canvas);
    if (write) page.classList.add('is-viet'); else ink.full();

    const r = button.getBoundingClientRect();
    const x = r.left + r.width / 2;
    const left = Math.max(12, Math.min(document.documentElement.clientWidth - SHEET.w - 12, x - SHEET.w / 2));
    // Under the seal, or over it when the window ends too soon below and there is room above.
    const over = r.bottom + 10 + SHEET.h > innerHeight && r.top - 10 - SHEET.h > 0;
    card.classList.toggle('is-tren', over);
    card.style.cssText = `left:${n(left)}px;top:${n(scrollY + (over ? r.top - 10 - SHEET.h : r.bottom + 10))}px;width:${SHEET.w}px;height:${SHEET.h}px;--ox:${n(x - left)}px`;
    pile.prepend(page); // the new sheet lies under the old one
    if (before && replacing && !calm.matches) {
        before.classList.add('is-di');
        before.inert = true;
        setTimeout(() => before.remove(), 420);
    } else if (before) before.remove();
    card.classList.toggle('is-yen', still || replacing);
    void card.offsetWidth;
    card.classList.add('is-mo');
    card.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' }); // moves only if part of it is out of sight
    button.setAttribute('aria-expanded', 'true');
    card.lastChild.textContent = `Chữ ${WORDS[i][0]}. ${WORDS[i][2]}`;

    if (write) {
        await pause(replacing ? 260 : still ? 60 : 380);
        if (alive() && await ink.write(alive)) page.classList.add('is-xong');
    }
    // The button is there again once the word is written.
    if (refocus && alive() && (document.activeElement === document.body || pile.contains(document.activeElement))) {
        page.querySelector('.xc-khac').focus({ preventScroll: true });
    }
}

// When the text is set anew the seal moves away from under the sheet.
const settings = ['size', 'gap', 'font', 'wide', 'focus'].map((name) => `data-read-${name}`);
new MutationObserver(() => close(true)).observe(document.documentElement, { attributes: true, attributeFilter: settings });
let width = document.documentElement.clientWidth;
window.addEventListener('resize', () => {
    const now = document.documentElement.clientWidth;
    if (now !== width) close(true);
    width = now;
}, { passive: true });
document.addEventListener('pointerdown', (e) => { if (!e.target.closest('.tt-an,.xc')) close(); });
document.addEventListener('keydown', (e) => {
    if (!isOpen()) return;
    if (e.key === 'Tab') { // the sheet stands at the end of the page, but comes right after the seal
        const again = card.querySelector('.xc-to:not(.is-di) .xc-khac'), here = document.activeElement;
        const to = !e.shiftKey && here === button && getComputedStyle(again).visibility === 'visible' ? again
            : e.shiftKey && here === again ? button : null;
        if (!to) {
            if (here === again) button.focus({ preventScroll: true }); // and on from the seal, not from the end of the page
            if (here === again || (e.shiftKey && here === button)) close(true); // left behind, it would cover what comes next
            return;
        }
        e.preventDefault();
        to.focus({ preventScroll: true });
        return;
    }
    if (e.key !== 'Escape') return;
    close(true);
    button.focus({ preventScroll: true });
});

export const word = {
    /** Turns the drawn seal into the button that gives a word. */
    mount(seal) {
        seal.removeAttribute('aria-hidden');
        button = document.createElement('button');
        button.type = 'button';
        button.className = 'tt-an__nut';
        button.setAttribute('aria-label', t('Xin chữ đầu xuân'));
        button.setAttribute('aria-expanded', 'false');
        button.append(...seal.childNodes);
        seal.append(button);
        card = document.createElement('div');
        card.className = 'tt xc';
        card.innerHTML = '<div class="xc-khung"></div><span class="visually-hidden" role="status" lang="vi"></span>';
        document.body.append(card);
        setTimeout(() => (window.requestIdleCallback || setTimeout)(loadBrush), 2500); // a phone has no hover to warn us
        for (const event of ['pointerenter', 'focus', 'pointerdown']) button.addEventListener(event, loadBrush, { passive: true });
        button.addEventListener('click', (e) => { // detail 0: pressed from the keyboard, so nothing unfolds
            if (isOpen()) close(e.detail === 0); else show({ still: e.detail === 0 });
        });
    },
    unmount() {
        turn++;
        card?.remove();
        card = button = null;
    },
};
