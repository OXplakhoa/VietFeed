import { at, box, fill, lattice, line, maiFlat, maiLine, n, rng, svg } from './kit.js';

const COUPLET = ['Thịt mỡ dưa hành câu đối đỏ', 'Cây nêu tràng pháo bánh chưng xanh'];
const root = document.documentElement;

function frame(W, H, t) {
  let y = ''; let r = ''; const K = t * 1.5; const g = t * .82; const gi = (t - g) / 2; const mid = t * 1.05;
  const off = K - (K - t) / 2 + 3;
  const half = W / 2 - off - mid; const tall = H - 2 * off;
  let net = ''; const strip = (x, yy, w, h, cls) => { net += `<i class="gp-luoi${cls}" style="left:${n(x)}px;top:${n(yy)}px;width:${n(w)}px;height:${n(h)}px"></i>`; };
  for (const yy of [gi, H - t + gi]) for (const x of [off, W / 2 + mid]) strip(x, yy, half, g, '');
  for (const x of [gi, W - t + gi]) strip(x, off, g, tall, ' is-doc');
  y += `<path fill="currentColor" opacity=".5" fill-rule="evenodd" d="M${n(off - 3)} 0H${n(W - off + 3)}V${t}H${n(off - 3)}ZM${n(off - 3)} ${n(H - t)}H${n(W - off + 3)}V${n(H)}H${n(off - 3)}ZM0 ${n(off - 3)}H${t}V${n(H - off + 3)}H0ZM${n(W - t)} ${n(off - 3)}H${n(W)}V${n(H - off + 3)}H${n(W - t)}Z"/>`;
  const block = (x, yy, turn) => { const R = K * .43; y += at(x, yy, maiFlat(R), turn); r += at(x, yy, maiLine(R, 1.05), turn) + box(x - K / 2, yy - K / 2, K, K, 1.6) + box(x - K / 2 + 3, yy - K / 2 + 3, K - 6, K - 6, .6); };
  block(t / 2, t / 2, 0); block(W - t / 2, t / 2, 0); block(t / 2, H - t / 2, 0); block(W - t / 2, H - t / 2, 0);
  for (const yy of [t / 2, H - t / 2]) {
    const R = t * .47; y += at(W / 2, yy, maiFlat(R)); r += at(W / 2, yy, maiLine(R, .95));
    for (const k of [-1, 1]) r += at(W / 2 + k * t * .78, yy, fill(`M0 -3.4L3.4 0L0 3.4L-3.4 0Z`)) + line(`M${n(W / 2 + k * mid)} ${n(yy - t / 2)}v${t}`, .8);
  }
  const e = (K - t) / 2; const rule = (o, w) => line(`M${n(t + e)} ${o}H${n(W - t - e)}M${n(t + e)} ${n(H - o)}H${n(W - t - e)}M${o} ${n(t + e)}V${n(H - t - e)}M${n(W - o)} ${n(t + e)}V${n(H - t - e)}`, w);
  r += rule(-3, 2.2) + rule(.8, .6) + rule(t - .8, .6) + rule(t + 3, 1.1);
  return svg(W, H, y, 'gp-two') + `<div class="gp-plate gp-one">${net}${svg(W, H, r, '')}</div>`;
}
function band(W, H, gap) { // a swelled rule each side of the title, closed by one flower
  const len = (W - gap) / 2; if (len < 40) return ''; const m = H / 2; const R = H * .3; let y = ''; let r = '';
  for (const k of [0, 1]) {
    const X = (d) => n(k ? W - d : d); const f = len - R;
    y += at(X(f), m, maiFlat(R)); r += at(X(f), m, maiLine(R, .95));
    const a = f - R * 1.5; if (a < 60) continue; const c = a * .72;
    r += fill(`M${X(0)} ${m}L${X(c)} ${n(m - 1.7)}L${X(a)} ${m}L${X(c)} ${n(m + 1.7)}Z`) + line(`M${X(a * .4)} ${n(m - 4.5)}H${X(a - 8)}M${X(a * .4)} ${n(m + 4.5)}H${X(a - 8)}`, .6);
  }
  return svg(W, H, y, 'gp-two') + svg(W, H, r, 'gp-one');
}
function couplet(text, w, h) {
  const tall = h > w; const words = text.split(' '); const L = tall ? h : w; const S = tall ? w : h;
  const rand = rng(words.length * 7 + text.length); let cut = '';
  const e = tall ? S * .4 : 17; // ornament at both ends, cut out of the red
  for (const d of [e, L - e]) cut += tall ? at(S / 2, d, maiLine(S * .25, 1.1)) : '';
  cut += box(4, 4, w - 8, h - 8, 1.5) + box(7.5, 7.5, w - 15, h - 15, .6);
  if (tall) for (const d of [S * .74, L - S * .74]) cut += line(`M8 ${n(d)}H${n(w - 8)}`, .8) + line(`M8 ${n(d + (d < L / 2 ? 3 : -3))}H${n(w - 8)}`, .5);
  // ink that did not take: tiny pinholes of bare paper
  let salt = ''; const c = (w * h) / 260;
  for (let i = 0; i < c; i++) { const x = rand() * w, y = rand() * h, k = n(.22 + rand() * rand() * .65); salt += `M${n(x - k)} ${n(y)}a${k} ${k} 0 1 0 ${n(2 * k)} 0a${k} ${k} 0 1 0 ${n(-2 * k)} 0`; }
  return `${svg(w, h, `<rect width="${n(w)}" height="${n(h)}" fill="currentColor"/>`, 'gp-two')}<div class="gp-plate gp-one gp-doi__red">${svg(w, h, `<g opacity=".5">${fill(salt)}</g>${cut}`, 'gp-cut')}<p style="${tall ? `inset:${n(S * .78)}px 0 ${n(S * .8)}px` : 'inset:0 10px'}">${words.map((x) => `<span>${x}</span>`).join(' ')}</p></div>`;
}

/** A strip of lattice as wide as the page. */
export const strip = (W) => svg(W, 28, `<path fill="currentColor" opacity=".55" d="M0 2H${W}V26H0Z"/>`, 'gp-two') + svg(W, 28, at(0, 4, lattice(W, 20)[0]) + line(`M0 1H${W}M0 27H${W}`, 1.8), 'gp-one');

/** The closed cover: lattice frame, swelled rules beside the issue line, and the couplet hung either side of the lead photo. */
export function startCover(whenReady) {
    const mast = document.getElementById('vf-mast');
    const front = document.querySelector('.vf-front');
    const lead = front.querySelector('.vf-lead');
    const photo = lead.querySelector('.vf-media');
    const bandEl = mast.querySelector('.gp-band');
    const issue = bandEl.querySelector('.gp-issue span');
    const add = (parent, cls) => {
        const e = document.createElement('div');
        e.className = `gp ${cls}`;
        parent.append(e);
        return e;
    };
    const frameEl = add(document.body, 'gp-frame');
    frameEl.setAttribute('aria-hidden', 'true');
    const scrolls = COUPLET.map(() => add(lead, 'gp-doi'));
    scrolls.forEach((e) => { e.lang = 'vi'; });
    let drawn = '';
    let queued = 0;

    function layout() {
        queued = 0;
        const W = root.clientWidth;
        const row = mast.querySelector('.vf-mast__row').getBoundingClientRect();
        const key = [W, front.offsetHeight, mast.offsetHeight, photo.offsetWidth, photo.offsetHeight, issue.offsetWidth].join();
        if (key === drawn) return;
        drawn = key;

        bandEl.querySelector('.gp-art').innerHTML = band(bandEl.clientWidth, bandEl.clientHeight, issue.offsetWidth + (W < 600 ? 22 : 52));

        const bottom = front.getBoundingClientRect().bottom + scrollY;
        const full = row.left >= 46;
        frameEl.classList.toggle('is-strip', !full);
        if (full) {
            const x = row.left - 46;
            const y = 16;
            frameEl.style.cssText = `left:${x}px;top:${y}px`;
            frameEl.innerHTML = frame(W - 2 * x, bottom - y + 8, 26);
        } else { // no room for a frame: one strip of lattice above the cover, one below
            const at = (top) => `<div class="gp-strip" style="top:${n(top)}px;width:${W}px">${strip(W)}</div>`;
            frameEl.style.cssText = 'left:0;top:0';
            frameEl.innerHTML = at(0) + at(bottom + 4);
        }

        const L = lead.getBoundingClientRect();
        const M = photo.getBoundingClientRect();
        const x = M.left - L.left;
        const y = M.top - L.top;
        const beside = x > 30; // on a phone the couplet lies above and below the photo
        const w = beside ? x - 16 : M.width - 3;
        const h = beside ? M.height : 36;
        scrolls.forEach((e, i) => {
            const left = beside && i ? x + M.width + 16 : (beside ? 0 : x);
            const top = beside ? y : (i ? y + M.height + 8 : y - 44);
            e.style.cssText = `width:${n(w)}px;height:${n(h)}px;left:${n(left)}px;top:${n(top)}px`;
            if (e.dataset.size === `${w}|${h}`) return;
            e.dataset.size = `${w}|${h}`;
            e.innerHTML = couplet(COUPLET[i], w, h);
        });
    }

    whenReady(layout);
    const watch = new ResizeObserver(() => { if (!queued) queued = requestAnimationFrame(layout); });
    [root, mast, front, lead].forEach((e) => watch.observe(e));
}
