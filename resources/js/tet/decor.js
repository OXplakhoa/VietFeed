import { strip } from './cover.js';
import { goat } from './goat.js';
import { at, fill, lattice, line, maiFlat, maiLine, n, rng } from './kit.js';
import { word } from './word.js';

// Everything below and beside the cover: section labels, the corners of the feature card,
// couplets in the margins, the closing greeting, and the seal by the nameplate.

const root = document.documentElement;
const $ = (s) => document.querySelector(s);
const sections = () => [...document.querySelectorAll('.vf-home-main section')].filter((s) => s.querySelector(':scope > .vf-sh'));

// Which pair hangs beside which section; the first half goes on the left.
const PAIRS = [
    ['An khang', 'Thịnh vượng'], ['Quốc thái', 'Dân an'], ['Thái bình', 'Thịnh trị'],
    ['Phát tài', 'Phát lộc'], ['Vạn sự', 'Như ý'], ['Mã đáo', 'Thành công'],
    ['Vui xuân', 'Đón Tết'], ['Sống lâu', 'Trăm tuổi'], ['Công thành', 'Danh toại'],
];

let nodes = [];
function add(parent, cls, before = null) {
    const e = document.createElement('div');
    e.className = `tt ${cls}`;
    e.setAttribute('aria-hidden', 'true');
    parent.insertBefore(e, before);
    nodes.push(e);
    return e;
}

/* ---------- section labels: a red tab with notched corners ---------- */
const tab = (w, h, r) => `M${r} 0H${n(w - r)}A${r} ${r} 0 0 0 ${n(w)} ${r}V${n(h - r)}A${r} ${r} 0 0 0 ${n(w - r)} ${n(h)}H${r}A${r} ${r} 0 0 0 0 ${n(h - r)}V${r}A${r} ${r} 0 0 0 ${r} 0Z`;

function labels() {
    const titles = sections().map((s) => s.querySelector('.vf-sh h2'));
    const sizes = titles.map((h2) => [h2.offsetWidth, h2.offsetHeight]);
    titles.forEach((h2, i) => {
        const [w, h] = sizes[i];
        const diamond = (x) => at(x, h / 2, fill('M0 -4L4 0L0 4L-4 0Z'));
        const inner = `<g transform="translate(3.5 3.5)">${line(tab(w - 7, h - 7, 7), .9)}</g>`;
        add(h2, 'tt-o').innerHTML = `<svg width="${w}" height="${h}">${fill(tab(w, h, 8))}<g color="var(--gp-cut)">${inner}${diamond(15)}${diamond(w - 15)}</g></svg>`;
    });
}

function corners() {
    const card = $('.vf-feature-wrap');
    if (!card) return;
    const s = innerWidth < 600 ? 30 : 46;
    const cut = `<path d="M1 46V1H46" fill="none" stroke="currentColor" stroke-width="2"/>${line('M5 46V20H20V5H46M9 46V24H24V9H46', .9)}${at(12.5, 12.5, maiLine(6.6, .8))}${fill('M31 13L34.5 16.5L31 20L27.5 16.5ZM16.5 27.5L20 31L16.5 34.5L13 31Z')}`;
    add(card, 'tt-goc').innerHTML = [0, 1, 2, 3].map((i) => {
        const place = `${i > 1 ? 'bottom' : 'top'}:5px;${i % 2 ? 'right' : 'left'}:5px;transform:scale(${i % 2 ? -1 : 1},${i > 1 ? -1 : 1})`;
        return `<svg width="${s}" height="${s}" viewBox="0 0 46 46" style="${place}"><g color="var(--gp-2)" opacity=".9">${at(13.6, 13.4, maiFlat(6.6))}</g>${cut}</svg>`;
    }).join('');
}

function greeting() {
    const end = $('.vf-latest');
    if (!end) return;
    const w = 190;
    const wing = (flip) => `<svg class="tt-ket__canh" width="${w}" height="30" viewBox="0 0 ${w} 30" aria-hidden="true"${flip ? ' style="transform:scaleX(-1)"' : ''}><g color="var(--gp-2)">${at(w - 14.5, 16, maiFlat(12))}</g>${fill(`M0 15L${w - 66} 13.2L${w - 34} 15L${w - 66} 16.8Z`)}${line(`M60 10.5H${w - 40}M60 19.5H${w - 40}`, .6)}${at(w - 16, 15, maiLine(12, .9))}</svg>`;
    const e = add(end.parentNode, 'tt-ket', end.nextSibling);
    e.removeAttribute('aria-hidden');
    e.lang = 'vi';
    e.innerHTML = `<div class="tt-ket__hang">${wing()}<p>Cung chúc tân xuân</p>${wing(true)}</div>`;
}

/* ---------- the margins: a couplet beside every section ---------- */
function board(words, w, h, wide) {
    const end = -6; // the rods stand out above and below the paper
    const face = `<rect x=".8" y=".8" width="${n(w - 1.6)}" height="${n(h - 1.6)}" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="4" y="4" width="${n(w - 8)}" height="${n(h - 8)}" fill="none" stroke="currentColor" stroke-width=".6"/>`;
    const ornament = wide
        ? `${at(w / 2, 31, maiLine(17, 1))}${line(`M4 58H${n(w - 4)}M4 ${n(h - 34)}H${n(w - 4)}`, .8)}<svg class="tt-cat" x="4" y="${n(h - 30)}" width="${n(w - 8)}" height="26">${lattice(w - 8, 26)[0]}</svg>`
        : at(w / 2, 19, maiLine(10, .9)) + at(w / 2, h - 17, fill('M0 -6L6 0L0 6L-6 0Z'));
    return `<svg class="tt-lien__nen" width="${n(w)}" height="${n(h)}"><rect width="${n(w)}" height="${n(h)}" fill="currentColor"/></svg>`
        + `<svg class="tt-lien__net" width="${n(w)}" height="${n(h)}">${face}${ornament}</svg>`
        + `<i class="tt-lien__truc" style="top:${end}px"></i><i class="tt-lien__truc" style="bottom:${end}px"></i>`
        + `<p style="inset:${wide ? 58 : 32}px 0 ${wide ? 34 : 30}px">${words.split(' ').map((x) => `<span>${x}</span>`).join('')}</p>`;
}

function margins() {
    const row = $('.vf-mast__row').getBoundingClientRect();
    const room = row.left;
    if (room < 60) return;
    const wide = room >= 150;
    const w = wide ? 98 : Math.min(62, room - 10);
    const h = wide ? 236 : 168;
    const gap = wide ? 26 : Math.max(6, (room - w) / 2);
    const html = sections().flatMap((section, i) => PAIRS[i % PAIRS.length].map((words, side) => {
        const x = side ? row.right + gap : room - gap - w;
        const y = section.getBoundingClientRect().top + scrollY + 8;
        return `<div class="tt-lien${wide ? '' : ' is-nho'}" style="left:${n(x)}px;top:${n(y)}px;width:${n(w)}px"><div style="height:${h}px">${board(words, w, h, wide)}</div></div>`;
    })).join('');
    add(document.body, 'tt-ben').innerHTML = html;
}

/* ---------- the goat's seal ---------- */
function seal() {
    const row = $('.vf-mast__row');
    const a = row.getBoundingClientRect();
    const b = $('.vf-mast__wordmark').getBoundingClientRect();
    const small = innerWidth < 992;
    const s = small ? 34 : 58;
    // To the right of the name, unless the buttons there leave no room.
    const ear = row.querySelector('.vf-mast__ear--right').getBoundingClientRect();
    const before = small || b.right + 16 + s + 12 > ear.left;
    const e = add(row, 'tt-an');
    e.style.cssText = `left:${n(before ? b.left - a.left - s - (small ? 8 : 14) : b.right - a.left + 16)}px;top:${n(b.bottom - a.top - s - (small ? 2 : 14))}px;width:${s}px;height:${s}px`;

    e.innerHTML = stamp(s);
    word.mount(e);
}

function stamp(s) {
    const q = rng(9);
    const steps = 14;
    let edge = ''; // a stamped edge is never quite straight
    for (let i = 0; i < steps * 4; i++) {
        const v = 3 + (i % steps) / steps * 94;
        const off = () => q() * 2.2;
        const points = [`${n(v)} ${n(off())}`, `${n(100 - off())} ${n(v)}`, `${n(100 - v)} ${n(100 - off())}`, `${n(off())} ${n(100 - v)}`];
        edge += `${i ? 'L' : 'M'}${points[i / steps | 0]}`;
    }
    let bare = ''; // where the ink did not take
    for (let i = 0; i < 46; i++) {
        const x = q() * 100;
        const y = q() * 100;
        const r = n(.3 + q() * q() * 1.5);
        bare += `M${n(x - r)} ${n(y)}a${r} ${r} 0 1 0 ${n(2 * r)} 0a${r} ${r} 0 1 0 ${n(-2 * r)} 0`;
    }
    return `<svg width="${s}" height="${s}" viewBox="0 0 100 100" aria-hidden="true"><path d="${edge}Z" fill="var(--gp-solid)"/><rect x="6" y="6" width="88" height="88" fill="none" stroke="var(--gp-cut)" stroke-width="2.4"/><g transform="translate(9 11) scale(.408)" style="color:var(--gp-cut);--cat:var(--gp-solid)">${goat}</g><g fill="var(--gp-cut)" opacity=".55"><path d="${bare}"/></g></svg>`;
}

/* ---------- inside pages: a strip of lattice on top, the seal where the text ends ---------- */
// A print is signed at its foot: a reader who gets there finds the goat's seal, and a word in it.
function colophon() {
    const text = $('.vf-article-main .vf-article-body');
    if (!text || $('.vf-lock-card')) return; // a locked story has not ended
    const row = add(text.parentNode, 'tt-trien', text.nextSibling);
    row.removeAttribute('aria-hidden');
    const ask = 'Xin chữ đầu xuân';
    const rule = `<svg width="120" height="12" viewBox="0 0 120 12" aria-hidden="true">${fill('M0 6L82 4.4L108 6L82 7.6Z')}${line('M34 1.6H104M34 10.4H104', .6)}</svg>`;
    row.innerHTML = `${rule}<div class="tt tt-an">${stamp(54)}<span>${window.VF_I18N?.[ask] || ask}</span></div>${rule}`;
    word.mount(row.querySelector('.tt-an'));
}


export function startInside(whenReady) {
    const mast = $('.vf-mast');
    let drawn = '';
    let band = null;
    const draw = () => {
        const key = [root.clientWidth, $('.vf-mast__wordmark').offsetWidth].join();
        if (key === drawn) return;
        drawn = key;
        band ??= add(document.body, 'gp-strip');
        band.style.top = 0;
        band.innerHTML = strip(root.clientWidth);
    };
    colophon(); // once: drawing it again would take the focus or an open word away from the reader
    whenReady(draw);
    new ResizeObserver(() => requestAnimationFrame(draw)).observe(mast);
}

/* ---------- putting it together ---------- */
export function startDecor(whenReady) {
    const main = $('.vf-home-main');
    const mast = $('.vf-mast');
    let drawn = '';
    let queued = 0;
    // Drawn again only when something it was measured from has moved.
    const measure = () => [root.clientWidth, mast.offsetHeight, $('.vf-mast__wordmark').offsetWidth,
        ...sections().map((s) => [Math.round(s.getBoundingClientRect().top + scrollY), s.querySelector('.vf-sh h2').offsetWidth])].join();
    const draw = () => {
        queued = 0;
        if (measure() === drawn) return;
        word.unmount();
        nodes.forEach((e) => e.remove());
        nodes = [];
        labels();
        corners();
        greeting();
        seal();
        margins();
        drawn = measure();
    };
    whenReady(draw);
    const watch = new ResizeObserver(() => { if (!queued) queued = requestAnimationFrame(draw); });
    [main, mast].forEach((e) => watch.observe(e));
}
