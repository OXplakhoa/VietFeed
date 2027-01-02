import { credit, esc, tidy, wordFields } from './dictionary';

// Highlight to look up: a round button turns the pointer into a marker; marked words show their meaning.
// Words are ranges over the article's own text nodes, so the page's markup is never changed.
const JA_ENDING = /^(し|さ|せ|た|だ|て|い|ます|まし|ませ|ん|ましょ|う|れ|れる|られ|られる|ない|なかっ|なく|なけれ|ば|たい|たかっ|ちゃ|き|く|ぬ|ず)$/;
const X = '<svg viewBox="0 0 14 14" aria-hidden="true"><path d="M2 2l10 10M12 2L2 12" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>';
const BACK = '<svg viewBox="0 0 14 14" aria-hidden="true"><path d="M9 2L4 7l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
const BOOKMARK = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M4 2.2h8v11.6l-4-3-4 3z"/></svg>';

const CUT = '<svg viewBox="0 0 16 16" aria-hidden="true"><circle cx="4" cy="4" r="2"/><circle cx="4" cy="12" r="2"/><path d="M5.6 5.3l8 6.2M5.6 10.7l8-6.2"/></svg>';

export function initHighlightLookup() {
    const button = document.querySelector('[data-look]');
    const article = document.querySelector('.vf-article-main');
    if (!button || !article || !window.Intl?.Segmenter) return;

    const { lookUrl, saveUrl, clipUrl, articleId, lookLang: lang } = button.dataset; // clipUrl: only in the reader on Học
    const keep = JSON.parse(button.dataset.keep); // { can, hint, link, url }
    const T = JSON.parse(button.dataset.i18n);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const blocks = () => [...article.querySelectorAll('.vf-article-title, .vf-article-body')]
        .filter((el) => (el.closest('[lang]')?.lang || '').slice(0, 2) === lang)
        .flatMap((el) => (el.querySelector('p') ? [...el.querySelectorAll('p')] : [el]));

    let on = false;
    let mouse = false;
    let selection = null; // { words, text, sentence }
    let request = null;
    const answers = new Map();
    const translations = new Map();
    const clips = new Map(Object.entries(JSON.parse(button.dataset.clips || '{}'))); // sentence -> id of its clipping

    const ink = document.createElement('div');
    ink.className = 'vf-look-ink';
    ink.setAttribute('aria-hidden', 'true');
    const pop = document.createElement('div');
    pop.className = 'vf-look-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', T.title);
    pop.lang = document.documentElement.lang;
    pop.hidden = true;
    button.hidden = false;

    // ── Words of a block ──
    let cache = new WeakMap();
    const wordsOf = (block) => {
        if (cache.has(block)) return cache.get(block);
        const nodes = [];
        let text = '';
        const walker = document.createTreeWalker(block, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            nodes.push([text.length, walker.currentNode]);
            text += walker.currentNode.data;
        }
        const spans = [];
        for (const { segment, index, isWordLike } of new Intl.Segmenter(lang, { granularity: 'word' }).segment(text)) {
            if (!isWordLike) continue;
            const last = spans.at(-1);
            const touching = last?.end === index;
            // The browser cuts 発表しました into 発表|し|まし|た and 死んで into 死ん|で: put endings back on their word.
            const ending = lang === 'ja' && touching && /[\p{sc=Han}\p{sc=Hiragana}]$/u.test(text.slice(last.start, last.end))
                && /\p{sc=Han}/u.test(text.slice(last.start, last.end))
                && (JA_ENDING.test(segment) || (segment === 'で' && /[んい]$/.test(text.slice(last.start, last.end))));
            if (ending) last.end = index + segment.length;
            else spans.push({ start: index, end: index + segment.length });
        }
        const data = { block, text, nodes, spans };
        cache.set(block, data);
        return data;
    };
    const rangeOf = ({ nodes }, start, end) => {
        const at = (offset, tail) => {
            const [from, node] = nodes.findLast(([begin]) => (tail ? begin < offset : begin <= offset)) || nodes[0];
            return [node, Math.min(offset - from, node.data.length)];
        };
        const range = document.createRange();
        range.setStart(...at(start, false));
        range.setEnd(...at(end, true));
        return range;
    };
    // The box of the big first letter has much air around it: keep only the letter.
    const tight = (r, block) => (r.height > 3 * parseFloat(getComputedStyle(block).fontSize)
        ? new DOMRect(r.left, r.top + r.height * 0.26, r.width, r.height * 0.57) : r);
    const rectsOf = (data, span) => [...rangeOf(data, span.start, span.end).getClientRects()].filter((r) => r.width > 0.5).map((r) => tight(r, data.block));

    // Nearest word of the paragraph, so gaps and line ends never lose the stroke.
    const boxesOf = (data) => data.spans.flatMap((span, index) => rectsOf(data, span)
        .map((r) => ({ index, left: r.left, right: r.right, top: r.top + scrollY, bottom: r.bottom + scrollY })));
    const nearest = (boxes, x, clientY) => {
        const y = clientY + scrollY;
        let best = null;
        let distance = Infinity;
        for (const b of boxes) {
            const d = Math.max(b.left - x, 0, x - b.right) + Math.max(b.top - y, 0, y - b.bottom) * 20 + Math.abs(y - (b.top + b.bottom) / 2) / 10;
            if (d < distance) { distance = d; best = b; }
        }
        return best && { ...best, distance };
    };

    // ── Ink: one strip per line, revealed with clip-path so its edge can follow the pointer ──
    const paint = (data, span, x, back) => {
        const frame = article.getBoundingClientRect();
        const rows = [];
        rectsOf(data, span).forEach((r) => {
            const top = r.top - frame.top;
            let row = rows.find((l) => Math.abs(l.top - top) < 8);
            if (!row) rows.push(row = { top, height: r.height, a: Infinity, b: 0 });
            row.a = Math.min(row.a, r.left - frame.left);
            row.b = Math.max(row.b, r.right - frame.left);
        });
        const live = x != null;
        const clip = (el, a, b) => { el.style.clipPath = `inset(0 ${Math.max(0, frame.width - b - 3)}px 0 ${Math.max(0, a - 3)}px round 4px)`; };
        ink.classList.remove('is-out');
        ink.classList.toggle('is-set', !live);
        const old = new Map([...ink.children].map((el) => [el.dataset.top, el]));
        rows.forEach((row, n) => {
            const id = String(Math.round(row.top));
            let el = old.get(id);
            let { a, b } = row;
            old.delete(id);
            if (!el) {
                el = document.createElement('i');
                el.dataset.top = id;
                el.style.top = `${row.top}px`;
                el.style.height = `${row.height}px`;
                clip(el, back ? b : a, back ? b : a);
                ink.append(el);
                void el.offsetWidth;
            }
            if (live && !back && n === rows.length - 1) b = Math.min(b, Math.max(a + 2, x - frame.left));
            if (live && back && n === 0) a = Math.max(a, Math.min(b - 2, x - frame.left));
            clip(el, a, b);
        });
        old.forEach((el) => el.remove());
    };
    const wipe = () => {
        const strips = [...ink.children];
        if (!strips.length) return;
        ink.classList.add('is-out');
        setTimeout(() => { if (ink.classList.contains('is-out')) strips.forEach((el) => el.remove()); }, 130);
    };

    // ── Popover ──
    const cover = () => {
        const a = pop.getBoundingClientRect();
        const x = innerWidth - button.offsetWidth - 20;
        const y = innerHeight - button.offsetHeight - 20;
        button.classList.toggle('is-covered', !pop.hidden && a.right > x && a.bottom > y && a.top < innerHeight);
    };
    const close = (keepInk = false) => {
        if (pop.contains(document.activeElement)) button.focus({ preventScroll: true });
        request?.abort();
        request = null;
        selection = null;
        pop.hidden = true;
        cover();
        if (!keepInk) wipe();
    };
    const place = () => {
        pop.hidden = false;
        const rects = rectsOf(selection.data, selection.span);
        const first = rects[0];
        const bottom = Math.max(...rects.map((r) => r.bottom));
        const roof = Math.max(12, document.getElementById('vf-mast')?.getBoundingClientRect().bottom || 0) + 8;
        pop.style.maxHeight = 'none';
        pop.style.minHeight = 0;
        const need = Math.max(pop.offsetHeight, selection.tallest || (selection.answer ? 0 : 320)); // while it loads: the room most answers take
        const down = innerHeight - 12 - (bottom + 10); // may use the round button's corner
        const clear = innerHeight - 88 - (bottom + 10);
        const up = first.top - 10 - roof;
        const fits = need <= clear;
        // It stays on the side of the word where it opened, so the answer does not jump away from where the eye is waiting.
        const kept = selection.below;
        const below = kept != null && (kept ? down : up) >= Math.min(need, 240) ? kept : fits || (need > up && down >= up);
        selection.below = below;
        pop.style.maxHeight = `${Math.max(140, below ? (fits ? clear : down) : up)}px`;
        if (!below && selection.tallest) pop.style.minHeight = `${Math.min(selection.tallest, up)}px`;
        const left = Math.max(12, Math.min(first.left + first.width / 2 - pop.offsetWidth / 2, document.documentElement.clientWidth - pop.offsetWidth - 12));
        pop.style.left = `${left + scrollX}px`;
        pop.style.top = `${(below ? bottom + 10 : first.top - 10 - pop.offsetHeight) + scrollY}px`;
        pop.style.transformOrigin = `${first.left + first.width / 2 - left}px ${below ? 0 : 100}%`;
        cover();
    };

    const rich = (m) => esc(tidy(m)).replace(/\([^()]*\)/g, '<span class="vf-look-mu">$&</span>');
    const head = (w) => (lang === 'ja' && w.reading && w.reading !== w.headword
        ? `<ruby>${esc(w.headword)}<rt>${esc(w.reading)}</rt></ruby>` : esc(w.headword));
    const ipa = (w) => (lang === 'en' && w.reading ? `<span class="vf-look-ipa">${esc(w.reading)}</span>` : '');
    const entry = (w, full) => `<div class="vf-look-rows">${w.entries.map((g) => `<span class="vf-look-mu">${g.reading ? `<b lang="ja">${esc(g.reading)}</b>` : ''}${esc(g.part_of_speech || (g.reading ? '' : T.other))}</span><div${g.lang === 'vi' ? '' : ` lang="${esc(g.lang)}"`}>${(full ? g.meanings : g.meanings.slice(0, 3)).map((m) => `<p>${rich(m)}</p>`).join('')}</div>`).join('')}</div>${!full && w.entries.some((g) => g.meanings.length > 3) ? `<button type="button" class="vf-look-more">${esc(T.more)}</button>` : ''}`;
    const single = (w, full) => `<header><h2 lang="${lang}">${head(w)}</h2>${ipa(w)}</header>${entry(w, full)}`;
    const keeper = (name, icon, label, done, pressed) => `<span class="vf-look-savewrap"><button type="button" class="vf-look-save" data-${name} ${keep.can ? `aria-pressed="${pressed}"` : `aria-describedby="vf-look-tip-${name}" aria-expanded="false"`}><span class="vf-look-bm">${icon}${icon}</span><span class="vf-look-label"><span>${esc(label)}</span>${keep.can ? `<span>${esc(done)}</span>` : ''}</span></button>${keep.can ? '' : `<span class="vf-look-tip" role="tooltip" id="vf-look-tip-${name}">${esc(keep.hint)} <a href="${esc(keep.url)}">${esc(keep.link)}</a></span>`}</span>`;
    const clipOf = (sel) => (sel.long && sel.answer.text.length <= 300 ? sel.answer.text.replace(/\s+/g, ' ').trim() : sel.sentence);
    const foot = (w, sel) => (w || clipUrl ? `<div class="vf-look-foot"><span>${w ? credit(w) : ''}</span><span class="vf-look-acts">${w ? keeper('save', BOOKMARK, T.save, T.saved, w.saved) : ''}${clipUrl ? keeper('cut', CUT, T.cut, T.was_cut, clips.has(clipOf(sel))) : ''}</span></div>` : '');

    const show = (state = {}) => {
        const sel = selection;
        const words = sel.answer.words;
        const long = sel.long && words.length > 1;
        const one = words.length === 1 && sel.whole ? words[0] : null;
        const n = one ? 0 : state.n ?? (long || !words.length ? -1 : 0);
        const word = words[n];
        const changed = state.n != null || state.full;
        const from = state.n != null && !state.full && pop.querySelector('.vf-look-tabs i')?.style.transform;
        const top = pop.scrollTop;
        let body;
        if (one) body = single(one, state.full);
        else if (long && word) body = `<button type="button" class="vf-look-back">${BACK}${esc(T.whole)}</button>${single(word, state.full)}`;
        else {
            body = `<div class="vf-look-tr" aria-live="polite"></div>${words.length ? `<div class="vf-look-tabs is-${lang}" lang="${lang}" role="tablist">${words.map((w, i) => `<button type="button" role="tab" data-n="${i}" aria-selected="${i === n}" tabindex="${i === Math.max(n, 0) ? 0 : -1}">${head(w)}</button>`).join('')}${word ? '<i></i>' : ''}</div>` : ''}${word ? `<div class="vf-look-entry">${ipa(word)}${entry(word, state.full)}</div>` : ''}`;
        }
        pop.className = `vf-look-pop${changed ? '' : ' is-new'}`;
        pop.innerHTML = `<button type="button" class="vf-look-x" aria-label="${esc(T.close)}">${X}</button>${body}${foot(word, sel)}`;

        // Room for the tallest tab, so switching tabs does not move the popover.
        delete sel.tallest;
        const box = pop.querySelector('.vf-look-entry');
        if (box) {
            const kept = box.innerHTML;
            pop.hidden = false;
            pop.style.minHeight = 0;
            pop.style.maxHeight = 'none';
            sel.tallest = Math.max(...words.map((w) => { box.innerHTML = ipa(w) + entry(w); return pop.offsetHeight; }));
            box.innerHTML = kept;
        }
        const tr = pop.querySelector('.vf-look-tr');
        if (tr) translate(tr, sel);
        place();
        pop.scrollTop = changed && !pop.querySelector('.vf-look-back') ? top : 0;

        const line = pop.querySelector('.vf-look-tabs i');
        const tab = pop.querySelector('[aria-selected=true]');
        if (line) {
            const to = `translate(${tab.offsetLeft}px,${tab.offsetTop + tab.offsetHeight - 2}px) scaleX(${tab.offsetWidth})`;
            line.style.transition = 'none';
            line.style.transform = from || to;
            void line.offsetWidth;
            line.style.transition = '';
            line.style.transform = to;
        }

        pop.querySelector('.vf-look-x').onclick = () => close();
        const more = pop.querySelector('.vf-look-more');
        if (more) more.onclick = (e) => { show({ n: one ? undefined : n, full: true }); if (!e.detail) pop.querySelector('.vf-look-x').focus({ preventScroll: true }); };
        const back = pop.querySelector('.vf-look-back');
        if (back) back.onclick = () => { show(); pop.querySelector('[data-n]').focus({ preventScroll: true }); };
        const tabs = [...pop.querySelectorAll('[data-n]')];
        tabs.forEach((el, i) => {
            el.onclick = () => { show({ n: i }); pop.querySelector('[aria-selected=true], .vf-look-back').focus({ preventScroll: true }); };
            el.onkeydown = (e) => {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (!step) return;
                const next = tabs[(i + step + tabs.length) % tabs.length];
                if (long) next.focus(); else next.click();
            };
        });
        const saveButton = pop.querySelector('[data-save]');
        if (saveButton) {
            saveButton.dataset.key = `word ${word.headword}`;
            saveButton.onclick = () => (keep.can ? toggleSaved(saveButton, word, sel) : toggleTip(saveButton));
        }
        const cutButton = pop.querySelector('[data-cut]');
        if (cutButton) {
            cutButton.dataset.key = `clip ${clipOf(sel)}`;
            cutButton.onclick = () => (keep.can ? toggleCut(cutButton, sel) : toggleTip(cutButton));
        }
    };

    const toggleTip = (el, open = !el.parentNode.classList.contains('is-open')) => {
        el.parentNode.classList.toggle('is-open', open);
        el.setAttribute('aria-expanded', String(open));
    };
    const send = async (url, method, body) => {
        const res = await fetch(url, {
            method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: body && JSON.stringify(body),
        });
        if (!res.ok) throw new Error();
        return res.status === 204 ? null : res.json();
    };
    // The button answers at once; `work` runs behind it and a failure takes the answer back.
    // Another tab redraws the button, so what is on its way is remembered by what it keeps, not by the element.
    const busy = new Set();
    const press = async (el, value, work, apply) => {
        const { key } = el.dataset;
        if (busy.has(key)) return;
        busy.add(key);
        const shown = () => (pop.hidden ? null : [...pop.querySelectorAll('.vf-look-save')].find((other) => other.dataset.key === key));
        const set = (now) => {
            apply(now);
            const button = shown();
            button?.setAttribute('aria-pressed', String(now));
            button?.classList.toggle('is-hop', now);
        };
        set(value);
        try { await work(); } catch {
            set(!value);
            const says = shown()?.closest('.vf-look-foot').firstElementChild;
            if (says) says.textContent = T.save_error;
            else window.showToast?.(T.save_error, 'error');
        }
        busy.delete(key);
    };
    const tell = (detail) => document.dispatchEvent(new CustomEvent('vf:kept', { detail }));
    const toggleSaved = (el, word, sel) => {
        const saved = !word.saved;
        const fields = wordFields(word);
        return press(el, saved, async () => {
            await send(saveUrl, saved ? 'POST' : 'DELETE', saved ? { article_id: articleId, lang, ...fields, sentence: sel.sentence } : { lang, headword: word.headword });
            tell({ word: fields, kept: saved });
        }, (value) => { word.saved = value; });
    };
    const toggleCut = (el, sel) => {
        const text = clipOf(sel);
        const id = clips.get(text);
        return press(el, !id, async () => {
            if (id) {
                await send(`${clipUrl}/${id}`, 'DELETE');
            } else clips.set(text, (await send(clipUrl, 'POST', { article_id: articleId, lang, text })).id);
            tell({ clip: { id: id ?? clips.get(text), text }, kept: !id, from: el });
        }, (value) => { if (value) clips.set(text, id); else clips.delete(text); });
    };

    // A browser may never answer (a frame without permission, a stuck download): the reader must not wait for ever.
    const within = (promise, ms) => Promise.race([promise, new Promise((_, reject) => { setTimeout(reject, ms); })]);
    // Chrome and Edge translate on the reader's own machine: free, and the text never leaves it.
    const translate = async (el, sel) => {
        const { text } = sel.answer;
        const pair = { sourceLanguage: lang, targetLanguage: sel.answer.target };
        const alive = () => selection === sel && el.isConnected;
        const put = (html) => { if (!alive()) return; el.innerHTML = html; place(); };
        const done = (value) => put(`<p class="vf-look-sent" lang="${esc(pair.targetLanguage)}">${esc(value)}</p>`);
        // With the words listed below, a missing translation needs no excuse; a sentence without one does.
        const none = () => put(sel.long || !sel.answer.words.length ? `<p class="vf-look-note">${esc(sel.answer.words.length || 'Translator' in window ? T.no_translation : T.not_found)}</p>` : '');
        const run = async (onProgress) => {
            const translator = await window.Translator.create({ ...pair, monitor: (m) => m.addEventListener('downloadprogress', (e) => onProgress?.(Math.round(e.loaded * 100))) });
            try {
                const value = await translator.translate(text);
                translations.set(text, value);
                done(value);
            } finally {
                translator.destroy?.();
            }
        };
        if (translations.has(text)) { el.innerHTML = `<p class="vf-look-sent" lang="${esc(pair.targetLanguage)}">${esc(translations.get(text))}</p>`; return; }
        if (!('Translator' in window)) { setTimeout(none); return; }
        el.innerHTML = `<p class="vf-look-note">${esc(T.translating)}</p>`;
        try {
            const state = await within(window.Translator.availability(pair), 4000);
            if (state === 'unavailable') return none();
            if (state === 'available') return await within(run(), 15000);
            put(`<p class="vf-look-note">${esc(T.download_hint)}</p><button type="button" class="vf-look-save vf-look-get">${esc(T.download)}</button>`);
            const get = alive() && el.querySelector('button');
            if (get) get.onclick = async () => {
                if (get.ariaBusy) return;
                get.ariaBusy = 'true';
                const progress = (percent) => { get.textContent = T.downloading.replace(':percent', percent); };
                progress(0);
                try { await run(progress); } catch { none(); }
            };
        } catch { none(); }
    };

    const sentenceAround = (text, start, end) => {
        // A full stop inside a number ($3.3m) or after an initial or a title (U.S., Mr.) does not end the sentence.
        const stop = (i) => /[!?。！？\n]/.test(text[i]) || (text[i] === '.' && !/\b(?:[A-Z]|Mr|Mrs|Ms|Dr|St|Prof)$/.test(text.slice(Math.max(0, i - 5), i)) && /^(?:[”’"')\]]*\s|$)/.test(text.slice(i + 1, i + 5)));
        let a = start;
        let b = end;
        while (a > 0 && !stop(a - 1)) a--;
        while (b < text.length && !stop(b)) b++;
        while (/[”’"')\]」』）]/.test(text[b + 1] ?? ' ')) b++; // closing quotes belong to it
        while (a < start && /[”’)\]」』）\s]/.test(text[a])) a++;
        const sentence = text.slice(a, b + 1).replace(/\s+/g, ' ').trim();
        return sentence.length <= 300 ? sentence : text.slice(Math.max(0, start - 100), start + 200).replace(/\s+/g, ' ').trim();
    };

    const open = async (data, from, to, back) => {
        close(true);
        const spans = data.spans.slice(from, to + 1);
        const span = { start: spans[0].start, end: spans.at(-1).end };
        paint(data, span, null, back);
        let text = data.text.slice(span.start, span.end);
        const tap = spans.length === 1;
        const query = new URLSearchParams({ lang, text: text.replace(/\s+/g, ' ').slice(0, 400) });
        if (tap && lang === 'ja') {
            query.set('before', [...data.text.slice(Math.max(0, span.start - 16), span.start)].slice(-8).join('').replace(/\s/g, ' '));
            query.set('after', [...data.text.slice(span.end, span.end + 24)].slice(0, 12).join('').replace(/\s/g, ' '));
        }
        const sel = { data, span, long: lang === 'ja' ? text.length > 12 && spans.length > 4 : spans.length > 4, whole: true };
        selection = sel;
        const key = query.toString();
        let answer = answers.get(key);
        if (!answer) {
            const control = request = new AbortController();
            const wait = setTimeout(() => note(T.loading), 250);
            const note = (message) => {
                if (selection !== sel) return;
                pop.className = 'vf-look-pop is-new';
                pop.innerHTML = `<button type="button" class="vf-look-x" aria-label="${esc(T.close)}">${X}</button><p class="vf-look-note" role="status">${esc(message)}</p>`;
                pop.querySelector('.vf-look-x').onclick = () => close();
                place();
            };
            try {
                const res = await fetch(`${lookUrl}?${key}`, { headers: { Accept: 'application/json' }, signal: control.signal });
                if (!res.ok) throw new Error(res.status === 429 ? T.too_fast : T.error);
                answer = await res.json();
                answers.set(key, answer);
            } catch (error) {
                clearTimeout(wait);
                if (error.name !== 'AbortError') note(error.message === T.too_fast ? T.too_fast : T.error);
                return;
            }
            clearTimeout(wait);
        }
        if (selection !== sel) return;
        sel.answer = answer;
        if (answer.before || answer.after) {
            const grow = (chars, count) => (count ? chars.slice(0, count).join('').length : 0);
            sel.span = {
                start: span.start - grow([...data.text.slice(0, span.start)].reverse(), answer.before),
                end: span.end + grow([...data.text.slice(span.end)], answer.after),
            };
            paint(data, sel.span);
        }
        // A single dictionary word needs no translation; one known word in a longer run does.
        const letters = (s) => s.replace(/[^\p{L}\p{N}]/gu, '').length;
        text = answer.text;
        sel.whole = answer.words.length === 1 && letters(answer.words[0].text) >= letters(text) - (lang === 'ja' ? 3 : 0);
        sel.sentence = sentenceAround(data.text, sel.span.start, sel.span.end);
        show();
    };

    // ── The marker ──
    let stroke = null;
    let hold = 0;
    const down = (e) => {
        mouse = e.pointerType === 'mouse';
        if (e.button || e.target.closest('a, button')) return;
        const block = blocks().find((el) => el.contains(e.target));
        if (!block) return;
        const data = wordsOf(block);
        const boxes = boxesOf(data);
        const start = nearest(boxes, e.clientX, e.clientY);
        if (!start || start.distance > 14) return;
        stroke = { data, boxes, from: start.index, x: e.clientX, y: e.clientY, moving: false, free: e.pointerType !== 'touch', id: e.pointerId };
        // On touch a short press scrolls or taps; holding for a moment starts the marker.
        if (!stroke.free) {
            hold = setTimeout(() => {
                if (!stroke) return;
                stroke.free = stroke.moving = true;
                close(true);
                ink.replaceChildren();
                paint(stroke.data, stroke.data.spans[stroke.from]);
            }, 260);
        }
    };
    const reach = (e) => {
        const to = nearest(stroke.boxes, e.clientX, e.clientY).index;
        return { a: Math.min(stroke.from, to), b: Math.max(stroke.from, to), back: to < stroke.from };
    };
    const move = (e) => {
        if (!stroke?.free) return;
        if (!stroke.moving) {
            if (Math.hypot(e.clientX - stroke.x, e.clientY - stroke.y) < 5) return;
            stroke.moving = true;
            article.setPointerCapture(stroke.id);
            close(true);
            ink.replaceChildren();
        }
        const { a, b, back } = reach(e);
        paint(stroke.data, { start: stroke.data.spans[a].start, end: stroke.data.spans[b].end }, e.clientX, back);
    };
    const up = (e) => {
        clearTimeout(hold);
        if (!stroke) return;
        const { data, from, moving } = stroke;
        const { a, b, back } = moving ? reach(e) : { a: from, b: from };
        stroke = null;
        open(data, a, b, back);
    };
    const cancel = () => {
        clearTimeout(hold);
        if (stroke?.moving) close();
        stroke = null;
    };
    const holdScroll = (e) => { if (stroke?.moving) e.preventDefault(); };
    const outside = (e) => {
        mouse = e.pointerType === 'mouse';
        const tip = pop.querySelector('.is-open');
        if (tip && !tip.contains(e.target)) toggleTip(tip.firstElementChild, false);
        if (e.button || pop.contains(e.target) || button.contains(e.target)) return;
        if (selection && !stroke) close();
    };
    // Right click puts the pen down. Listening only while the pen is on keeps the browser menu normal otherwise.
    const menu = (e) => {
        if (stroke?.moving) return e.preventDefault();
        if (!mouse || e.target.closest('.vf-look-pop, a, input, textarea')) return;
        e.preventDefault();
        toggle(false);
    };
    // By keyboard, with the pen in focus: the arrows walk over the words, Shift takes more of them, Enter shows the meaning.
    let at = null; // { block, data, from, to }
    const walk = (e) => {
        if (document.activeElement !== button || e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.key === 'Enter' && at) {
            e.preventDefault(); // otherwise the button would put the pen down
            const { data, from, to } = at;
            open(data, Math.min(from, to), Math.max(from, to)).then(() => {
                if (!pop.hidden && document.activeElement === button) pop.querySelector('.vf-look-x')?.focus({ preventScroll: true });
            });
            return;
        }
        const by = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
        if (!by) return;
        e.preventDefault();
        const roof = 72;
        const rectOf = (data, i) => rectsOf(data, data.spans[i])[0];
        if (!at) { // starts at the first word on the screen
            for (const block of blocks()) {
                const data = wordsOf(block);
                const from = block.getBoundingClientRect().bottom < roof ? -1 : data.spans.findIndex((_, i) => rectOf(data, i)?.top >= roof);
                if (from >= 0) { at = { block, data, from, to: from }; break; }
            }
            if (!at) return;
        } else if (at.data.spans[at.to + by]) {
            at.to += by;
            if (!e.shiftKey) at.from = at.to;
        } else if (!e.shiftKey) { // over the edge of a paragraph
            const list = blocks();
            let i = list.indexOf(at.block) + by;
            while (list[i] && !wordsOf(list[i]).spans.length) i += by;
            if (!list[i]) return;
            const data = wordsOf(list[i]);
            const to = by > 0 ? 0 : data.spans.length - 1;
            at = { block: list[i], data, from: to, to };
        }
        const { data, from, to } = at;
        if (!pop.hidden || selection) close(true);
        const box = rectOf(data, to);
        if (box.top < roof || box.bottom > innerHeight - 24) window.scrollBy({ top: box.top - innerHeight * 0.4, behavior: 'instant' });
        paint(data, { start: data.spans[Math.min(from, to)].start, end: data.spans[Math.max(from, to)].end });
    };
    const keys = (e) => {
        walk(e);
        if (e.key !== 'Escape') return;
        if (!pop.hidden) close(); else toggle(false);
    };
    const resize = () => {
        if (!selection?.answer) return;
        ink.replaceChildren();
        paint(selection.data, selection.span);
        place();
    };

    const toggle = (value) => {
        on = value;
        const listen = on ? 'addEventListener' : 'removeEventListener';
        document.documentElement.classList.toggle('vf-look-on', on);
        button.setAttribute('aria-pressed', String(on));
        if (on) {
            cache = new WeakMap();
            article.prepend(ink);
            document.body.append(pop);
            getSelection()?.removeAllRanges();
        } else {
            cancel();
            close();
            at = null;
        }
        article[listen]('pointerdown', down);
        article[listen]('pointermove', move);
        article[listen]('pointerup', up);
        article[listen]('pointercancel', cancel);
        article[listen]('touchmove', holdScroll, { passive: false });
        document[listen]('pointerdown', outside);
        document[listen]('contextmenu', menu);
        document[listen]('keydown', keys);
        window[listen]('scroll', cover, { passive: true });
        window[listen]('resize', resize);
        window[listen]('vf:reflow', resize);
    };
    button.addEventListener('click', () => toggle(!on));
    if ('lookOn' in button.dataset) toggle(true);
}
