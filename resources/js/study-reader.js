// The opened paper on Học: what the pen keeps (highlight-lookup.js) lands beside the story at once.
import { dress, torn } from './clipping';
import { esc } from './dictionary';

const side = document.getElementById('hoc-side');
const clips = side.querySelector('[data-clips]');
const words = side.querySelector('[data-words]');
const jump = document.querySelector('.hoc-jump');
const lang = side.lang;
const wide = matchMedia('(min-width: 992px)');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const wordItem = (word) => [...words.children].find((item) => item.dataset.word === word.headword);

const tally = () => {
    const count = clips.children.length + words.children.length;
    jump.hidden = !count;
    jump.querySelector('b').textContent = count;
};
const draw = (html) => {
    const box = document.createElement('div');
    box.innerHTML = html;
    dress(box);
    return box.firstElementChild;
};

/** The sentence lifts off the page and lands on the clippings; on a phone they lie further down, so it drops that way. */
const fly = async (clip, mine, button) => {
    const to = mine.getBoundingClientRect();
    const from = (document.querySelector('.vf-look-ink i') ?? button).getBoundingClientRect();
    const width = wide.matches ? to.width : Math.min(300, innerWidth - 40);
    const paper = document.createElement('p');
    paper.className = 'hoc-fly';
    paper.lang = lang;
    paper.textContent = clip.text;
    paper.style.cssText = `left:${wide.matches ? Math.min(from.left, to.left - 60) : (innerWidth - width) / 2}px;top:${Math.max(70, Math.min(from.top, innerHeight - 220))}px;width:${width}px;clip-path:${torn(clip.id)}`;
    document.body.append(paper);
    const at = paper.getBoundingClientRect();
    const [x, y] = wide.matches ? [to.left - at.left, to.top - at.top] : [-at.left, innerHeight - at.top - 40];
    mine.style.visibility = 'hidden';
    try {
        await paper.animate([
            { opacity: 0, transform: 'scale(.97)' },
            { opacity: 1, transform: 'translateY(-8px) rotate(-1.5deg)', offset: 0.3, easing: 'cubic-bezier(.5,0,.2,1)' },
            { opacity: wide.matches ? 1 : 0, transform: `translate(${x}px,${y}px)${wide.matches ? '' : ' scale(.4)'}` },
        ], { duration: 640, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'forwards' }).finished;
    } finally {
        mine.style.visibility = '';
        paper.remove();
    }
};

document.addEventListener('vf:kept', ({ detail: { clip, word, kept, from } }) => {
    if (word) {
        wordItem(word)?.remove();
        if (kept) {
            words.prepend(draw(`<li data-word="${esc(word.headword)}"><b lang="${lang}">${esc(word.headword)}</b>${word.reading && word.reading !== word.headword ? `<small lang="${lang}">${esc(word.reading)}</small>` : ''}${word.meaning ? `<p>${esc(word.meaning)}</p>` : ''}</li>`));
        }
    }
    if (clip && !kept) clips.querySelector(`[data-clip="${CSS.escape(clip.id)}"]`)?.closest('.hoc-clip').remove();
    if (clip && kept) {
        const mine = draw(`<article class="hoc-clip"><div><blockquote lang="${lang}" data-clip="${esc(clip.id)}" data-marks="[]">${esc(clip.text)}</blockquote></div></article>`);
        clips.prepend(mine);
        if (!calm.matches) fly(clip, mine, from);
    }
    tally();
});
jump.addEventListener('click', () => side.scrollIntoView({ behavior: calm.matches ? 'auto' : 'smooth', block: 'start' }));
dress(side);
tally();
