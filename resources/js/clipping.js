// A clipping looks like torn paper, always torn the same way, with the reader's marks kept as [from, to, kind].
import { esc } from './dictionary';

export const torn = (id) => {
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
export const dress = (root) => root.querySelectorAll('[data-clip]').forEach((quote) => {
    quote.innerHTML = inked(quote.textContent, JSON.parse(quote.dataset.marks));
    quote.parentNode.style.clipPath = torn(quote.dataset.clip);
});
