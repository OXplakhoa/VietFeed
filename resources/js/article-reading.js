// The article page: reading options kept on this device, and the underline that is drawn while reading.
const DEFAULTS = { size: 'm', gap: 'm', font: 'serif', focus: 'off', motion: 'on' };

export function initArticleReading() {
    const main = document.querySelector('.vf-article-main');
    const panel = document.getElementById('vf-read');
    if (!main || !panel) return;

    const root = document.documentElement;
    const paragraphs = [...main.querySelectorAll('.vf-article-body p')];
    const get = (key) => root.getAttribute(`data-read-${key}`) || DEFAULTS[key];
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
        panel.querySelectorAll('[data-read-switch]').forEach((button) => {
            button.setAttribute('aria-checked', String(get(button.dataset.readSwitch) === 'on'));
        });
    };
    const set = (key, value) => {
        // The paragraph being read stays where it is while the text changes size.
        const top = current?.getBoundingClientRect().top;
        root.setAttribute(`data-read-${key}`, value);
        paint();
        try {
            localStorage.setItem('vf-read', JSON.stringify(Object.fromEntries(Object.keys(DEFAULTS).map((k) => [k, get(k)]))));
        } catch { /* private window: the choice lasts for this page */ }
        if (current && window.scrollY > 0) window.scrollBy({ top: current.getBoundingClientRect().top - top, behavior: 'instant' });
        queue();
    };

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
        if (button && !(dragged && e.detail)) set(button.dataset.readSwitch, get(button.dataset.readSwitch) === 'on' ? 'off' : 'on');
        dragged = false;
    });

    // ── The sheet on narrow screens ──
    const opener = document.querySelector('[data-read-open]');
    const sheet = (open) => {
        if (open === panel.classList.contains('is-open')) return;
        panel.classList.toggle('is-open', open);
        opener.setAttribute('aria-expanded', String(open));
        (open ? panel.querySelector('[data-read-close]') : opener).focus({ preventScroll: true });
    };
    opener?.addEventListener('click', () => sheet(true));
    panel.querySelector('[data-read-close]').addEventListener('click', () => sheet(false));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') sheet(false); });
    document.addEventListener('pointerdown', (e) => {
        if (panel.classList.contains('is-open') && !panel.contains(e.target) && !opener.contains(e.target)) sheet(false);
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
