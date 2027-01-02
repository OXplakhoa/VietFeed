// The article page: reading options kept on this device, and the underline that is drawn while reading.
const DEFAULTS = { size: 'm', gap: 'm', font: 'serif', focus: 'off', motion: 'on', wide: 'off' };
const KEYS = { f: 'wide', l: 'focus', s: 'motion' };

export function initArticleReading() {
    const main = document.querySelector('.vf-article-main');
    const panel = document.getElementById('vf-read');
    if (!main || !panel) return;

    const root = document.documentElement;
    const paragraphs = [...main.querySelectorAll('.vf-article-body p')];
    const get = (key) => root.getAttribute(`data-read-${key}`) || DEFAULTS[key];
    const big = window.matchMedia('(min-width: 1200px)');
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    let current = null;

    // ── Options ──
    const paint = () => {
        panel.querySelectorAll('.vf-read__group').forEach((group) => {
            [...group.children].forEach((button, i) => {
                const chosen = get(button.dataset.read) === button.dataset.value;
                button.setAttribute('aria-pressed', String(chosen));
                if (chosen) group.style.setProperty('--i', i);
            });
        });
        document.querySelectorAll('[data-read-switch]').forEach((button) => {
            button.setAttribute('aria-checked', String(get(button.dataset.readSwitch) === 'on'));
        });
    };
    const apply = (key, value) => {
        // The paragraph being read stays where it is while the text changes size.
        const top = current?.getBoundingClientRect().top;
        const from = key === 'wide' ? 260 : 0;
        root.setAttribute(`data-read-${key}`, value);
        paint();
        try {
            localStorage.setItem('vf-read', JSON.stringify(Object.fromEntries(Object.keys(DEFAULTS).map((k) => [k, get(k)]))));
        } catch { /* private window: the choice lasts for this page */ }
        if (current && window.scrollY > from) window.scrollBy({ top: current.getBoundingClientRect().top - top, behavior: 'instant' });
        queue();
    };
    // Focus mode: the layout changes at once, then every block glides from where it is on the screen.
    // Nothing waits for the motion, so a second press turns it round at any moment.
    let gliding = [];
    const glide = (change) => {
        const blocks = [...main.children, ...paragraphs].filter((el) => !el.matches('.vf-article-body:has(p), .vf-look-ink'));
        const before = blocks.map((el) => el.getBoundingClientRect());
        const near = (box) => box.bottom > -200 && box.top < window.innerHeight + 200;
        gliding.forEach((motion) => motion.cancel());
        change();
        const timing = { duration: 440, easing: 'cubic-bezier(.16, 1, .3, 1)' };
        gliding = blocks.flatMap((el, i) => {
            const a = before[i];
            const b = el.getBoundingClientRect();
            if (!b.width || !(near(a) || near(b))) return [];
            const scale = el.matches('p, h1, figure') ? a.width / b.width : 1;
            const start = `translate(${a.left - b.left}px, ${a.top - b.top}px) scale(${scale})`;
            return [el.animate([{ transform: start, transformOrigin: '0 0' }, { transform: 'none', transformOrigin: '0 0' }], timing)];
        });
        const side = document.querySelector('.vf-article-side');
        if (side?.offsetWidth) gliding.push(side.animate([{ opacity: 0 }, { opacity: 1 }], timing));
    };
    const settled = () => Promise.allSettled(gliding.map((motion) => motion.finished)).then(() => window.dispatchEvent(new Event('vf:reflow')));
    const set = (key, value) => {
        const beside = key === 'wide' && document.activeElement?.closest('.vf-article-side');
        if (key === 'wide' && !calm.matches) glide(() => apply(key, value)); else apply(key, value);
        if (beside && !beside.offsetWidth) document.querySelector('.vf-article-quick__wide')?.focus({ preventScroll: true }); // the column it was in is gone
        if (key !== 'focus' && key !== 'motion') settled();
    };
    const flip = (key) => set(key, get(key) === 'on' ? 'off' : 'on');
    document.querySelector('.vf-article-quick__wide')?.addEventListener('click', () => flip('wide'));

    // A switch answers to a tap or to a drag, like the ones on a phone.
    let from = 0;
    let dragged = false;
    panel.addEventListener('pointerdown', (e) => { from = e.clientX; dragged = false; });
    panel.addEventListener('pointermove', (e) => {
        const button = e.target.closest('[data-read-switch]');
        const move = e.clientX - from;
        if (!button || !e.buttons || Math.abs(move) < 12) return;
        dragged = true;
        from = e.clientX;
        const value = move > 0 ? 'on' : 'off';
        if (get(button.dataset.readSwitch) !== value) set(button.dataset.readSwitch, value);
    });
    panel.addEventListener('click', (e) => {
        const choice = e.target.closest('[data-read]');
        const button = e.target.closest('[data-read-switch]');
        if (choice) set(choice.dataset.read, choice.dataset.value);
        if (button && !(dragged && e.detail)) flip(button.dataset.readSwitch);
        dragged = false;
    });

    // ── A tab on the screen's edge, a sheet on narrow screens ──
    const face = panel.querySelector('.vf-read__face');
    const tab = panel.querySelector('[data-read-tab]');
    const opener = document.querySelector('[data-read-open]');
    let pinned = false; // opened by a press or a key: it stays until told otherwise
    let closing = 0;
    let cameFrom = null; // where the reader was when the key A opened it
    let mouse = [-1, -1];
    const isOpen = () => panel.classList.contains('is-open');
    const open = (value) => {
        clearTimeout(closing);
        closing = 0;
        if (!value) pinned = false;
        panel.classList.toggle('is-open', value);
        [tab, opener].forEach((el) => el?.setAttribute('aria-expanded', String(value)));
    };
    const enter = () => {
        open(true);
        pinned = true;
        panel.querySelector('.vf-read__body button:not(.vf-read__done)').focus({ preventScroll: true });
    };
    const sheet = (value) => {
        if (value === isOpen()) return;
        open(value);
        (value ? panel.querySelector('[data-read-close]') : opener)?.focus({ preventScroll: true });
    };
    opener?.addEventListener('click', () => sheet(true));
    panel.querySelector('[data-read-close]').addEventListener('click', () => sheet(false));
    big.addEventListener('change', () => open(false));

    // Where the pointer is decides, not enter and leave events: using the panel must never close it.
    const inside = () => {
        const box = face.getBoundingClientRect();
        return mouse[0] < box.right + 10 && mouse[1] > box.top - 10 && mouse[1] < box.bottom + 10;
    };
    face.addEventListener('pointerenter', (e) => { if (big.matches && e.pointerType === 'mouse' && !isOpen()) open(true); });
    document.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse') return;
        mouse = [e.clientX, e.clientY];
        if (!big.matches || !isOpen() || pinned) return;
        if (inside()) { clearTimeout(closing); closing = 0; return; }
        closing ||= setTimeout(() => { closing = 0; if (!inside()) open(false); }, 260);
    }, { passive: true });
    tab.addEventListener('click', enter);
    panel.addEventListener('focusout', (e) => {
        if (isOpen() && e.relatedTarget && !panel.contains(e.relatedTarget)) open(false);
    });
    document.addEventListener('pointerdown', (e) => {
        if (isOpen() && !panel.contains(e.target) && !opener?.contains(e.target)) { if (big.matches) open(false); else sheet(false); }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isOpen()) {
            const back = panel.contains(document.activeElement);
            if (!big.matches) sheet(false); else { open(false); if (back) tab.focus({ preventScroll: true }); }
            return;
        }
        // Single letters, so never while someone is typing or a dialog is in front.
        if (!big.matches || e.repeat || e.ctrlKey || e.metaKey || e.altKey || e.isComposing) return;
        if (e.target.closest?.('input, textarea, select, [contenteditable]:not([contenteditable="false"]), dialog, [role="dialog"]')) return;
        if (document.querySelector('.vf-modal-backdrop.open')) return;
        const key = e.key.toLowerCase();
        if (key === 'a') {
            if (!isOpen()) { cameFrom = document.activeElement; enter(); return; }
            const back = panel.contains(document.activeElement);
            open(false);
            if (back) (cameFrom?.isConnected && cameFrom !== document.body ? cameFrom : tab).focus({ preventScroll: true });
            return;
        }
        const button = KEYS[key] && panel.querySelector(`[data-read-switch="${KEYS[key]}"]`);
        if (button && getComputedStyle(button).display !== 'none') flip(KEYS[key]);
    });

    // ── What has been read ──
    const read = () => {
        const line = window.innerHeight * 0.62;
        const end = window.scrollY + window.innerHeight >= root.scrollHeight - 4;
        const boxes = paragraphs.map((p) => p.getBoundingClientRect());
        let now = 0;
        boxes.forEach((box, i) => {
            if (box.top < line) now = i;
            if (end || box.top + box.height * 0.25 < line) paragraphs[i].classList.add('is-read');
        });
        if (paragraphs[now] === current) return;
        current?.classList.remove('is-current');
        current = paragraphs[now];
        current.classList.add('is-current');
    };
    let queued = false;
    const queue = () => {
        if (queued || !paragraphs.length) return;
        queued = true;
        requestAnimationFrame(() => { queued = false; read(); });
    };
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue, { passive: true });
    paint();
    queue();
}
