// Drawing kit for the Tết issue: small SVG strings in two inks, currentColor for the plate being printed.
export const n = (v) => +v.toFixed(2);
export const rng = (a) => () => { a |= 0; a = (a + 0x6d2b79f5) | 0; let t = Math.imul(a ^ (a >>> 15), 1 | a); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
export const at = (x, y, body, turn = 0, k = 1) => `<g transform="translate(${n(x)} ${n(y)})${turn ? ` rotate(${n(turn)})` : ''}${k !== 1 ? ` scale(${n(k)})` : ''}">${body}</g>`;
export const line = (d, w = 1) => `<path d="${d}" fill="none" stroke="currentColor" stroke-width="${w}"/>`;
export const fill = (d) => `<path d="${d}" fill="currentColor"/>`;
export const box = (x, y, w, h, s) => `<rect x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" fill="none" stroke="currentColor" stroke-width="${s}"/>`;
const dot = (x, y, r) => `<circle cx="${n(x)}" cy="${n(y)}" r="${n(r)}" fill="currentColor"/>`;
export const svg = (w, h, body, cls) => `<svg class="gp-plate ${cls}" width="${n(w)}" height="${n(h)}" viewBox="0 0 ${n(w)} ${n(h)}" aria-hidden="true" focusable="false">${body}</svg>`;

/* ---------- Tết: apricot blossom and lattice ---------- */
const petal = (R) => { const p = (x, y) => `${n(x * R)} ${n(-y * R)}`; return `M${p(0, .17)}C${p(-.05, .3)} ${p(-.45, .47)} ${p(-.46, .72)}C${p(-.46, .95)} ${p(-.16, 1.06)} ${p(0, .9)}C${p(.16, 1.06)} ${p(.46, .95)} ${p(.46, .72)}C${p(.45, .47)} ${p(.05, .3)} ${p(0, .17)}Z`; };
// Turned by hand so a whole flower is a few paths, not thirty shapes: the browser has far less to keep and to repaint.
const spin = (d) => [0, 72, 144, 216, 288].map((a) => { const c = Math.cos(a * Math.PI / 180), k = Math.sin(a * Math.PI / 180); return d.replace(/(-?[\d.]+) (-?[\d.]+)/g, (_, x, y) => `${n(x * c - y * k)} ${n(x * k + y * c)}`); }).join('');
export const maiFlat = (R) => fill(spin(petal(R)));
export const maiLine = (R, w = .9) => line(spin(petal(R)), w)
  + line(spin(`M${n(-R * .27)} ${n(-R * .86)}L${n(-R * .19)} ${n(-R * .62)}M${n(-R * .1)} ${n(-R * .84)}L${n(-R * .07)} ${n(-R * .66)}M${n(R * .1)} ${n(-R * .84)}L${n(R * .07)} ${n(-R * .66)}M${n(R * .27)} ${n(-R * .86)}L${n(R * .19)} ${n(-R * .62)}M0 0L0 ${n(-R * .46)}M0 0L${n(R * .24)} ${n(-R * .33)}`), w * .6)
  + `<path d="${spin(`M0 ${n(-R * .49)}L0 ${n(-R * .49)}M${n(R * .26)} ${n(-R * .36)}L${n(R * .26)} ${n(-R * .36)}`)}" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="${n(R * .094)}"/>` + dot(0, 0, R * .1);
const lozenge = (R, w = .9) => {
  const q = (r) => `M0 ${n(-r)}L${n(r)} 0L0 ${n(r)}L${n(-r)} 0Z`;
  let s = line(q(R), w) + line(q(R * .8), w * .55);
  // woven strips, as on the wrapping of a square rice cake
  for (const t of [-.36, 0, .36]) {
    const a = R * .62; const o = t * R;
    s += line(`M${n(-a / 2 + o / 2)} ${n(-a / 2 - o / 2)}L${n(a / 2 + o / 2)} ${n(a / 2 - o / 2)}M${n(a / 2 + o / 2)} ${n(-a / 2 + o / 2)}L${n(-a / 2 + o / 2)} ${n(a / 2 + o / 2)}`, w * .7);
  }
  for (const [x, y] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) {
    s += line(`M${n(x * R)} ${n(y * R * .42)}L${n(x * R)} ${n(y * R)}L${n(x * R * .42)} ${n(y * R)}`, w * .8)
      + line(`M${n(x * R)} ${n(y * R * .62)}L${n(x * R * .62)} ${n(y * R)}M${n(x * R)} ${n(y * R * .8)}L${n(x * R * .8)} ${n(y * R)}`, w * .55);
  }
  return s;
};

// One length of split-bamboo lattice from x=0, h high, built of whole modules only.
export function lattice(len, h) {
  const c = Math.max(1, Math.round(len / (h * .98))); const s = len / c; const m = h / 2; let a = ''; let b = ''; let flat = '';
  for (let i = 0; i < c; i++) {
    const x = s * i; const cx = x + s / 2; const lz = (k) => `M${n(cx - s / 2 * k)} ${m}L${n(cx)} ${n(m - m * k)}L${n(cx + s / 2 * k)} ${m}L${n(cx)} ${n(m + m * k)}Z`;
    a += lz(1); b += lz(.8);
    // four-lobed lemon flower in the opening
    for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) { const r = h * .25; flat += `M${n(cx)} ${m}Q${n(cx + (dx * r + dy * r) * .5 )} ${n(m + (dy * r + dx * r) * .5)} ${n(cx + dx * r)} ${n(m + dy * r)}Q${n(cx + (dx * r - dy * r) * .5)} ${n(m + (dy * r - dx * r) * .5)} ${n(cx)} ${m}Z`; }
    // hatching where two strips cross, top and bottom
    for (const g of [0, 1]) for (let k = 1; k < 5; k++) { const yy = g ? h - k * h * .062 : k * h * .062; const half = s * .5 * (1 - (2 * k * .062)) - s * .1; b += `M${n(x - half * .72)} ${n(yy)}H${n(x + half * .72)}`; }
  }
  return [`<g clip-path="inset(0)">${line(a, 1.25)}${line(b, .55)}${fill(flat)}</g>`, len, h];
}
// The chain printed along the edges of the coloured bands: blossom, dot, lozenge. [width, height, picture]
const chain = (drawing, flat) => [34, 11, `<g color="${flat}">${at(8.5, 5.5, maiFlat(5))}</g><g color="${drawing}">${at(8.5, 5.5, maiLine(5, .7))}${at(25.5, 5.5, lozenge(4.2, .7))}${dot(17, 5.5, 1)}${dot(0, 5.5, 1)}${dot(34, 5.5, 1)}</g>`];

/** One picture as a CSS url(). */
export const uri = (w, h, s) => {
    const picture = `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">${s}</svg>`;
    return `url("data:image/svg+xml,${encodeURIComponent(picture)}")`;
};

// Repeating pictures carry their own colours, so both lights are prepared at once:
// changing the light then only changes one attribute.
const PLATES = { light: ['#b5231b', '#e9ae3a', '#fbeccb'], dark: ['#e2523f', '#dba42a', '#fbe6c2'] };
export function preparePlates() {
    const h = 21.32;
    const s = h * .98;
    const weave = lattice(s * 3, h)[0].replace('clip-path="inset(0)"', '');
    const rules = Object.entries(PLATES).map(([light, [drawing, flat, cut]]) => {
        const net = `<g color="${drawing}">${weave}</g>`;
        const [w, high, edge] = chain(drawing, flat);
        return `[data-season=tet][data-theme=${light}]{`
            + `--gp-rule:${uri(w, high, edge)};--gp-rule-cut:${uri(w, high, chain(cut, flat)[2])};--gp-rule-w:${w}px;--gp-rule-h:${high}px;`
            + `--gp-luoi:${uri(n(s), n(h), `<g transform="translate(${n(-s)} 0)">${net}</g>`)};`
            + `--gp-luoi-doc:${uri(n(h), n(s), `<g transform="translate(${n(h)} ${n(-s)}) rotate(90)">${net}</g>`)}}`;
    });
    const sheet = document.createElement('style');
    sheet.textContent = rules.join('');
    document.head.append(sheet);
}
