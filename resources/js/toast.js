// Toasts: newspaper clippings that stack in the corner, fan out under the pointer and can be swiped away.
// Stack, timing and swipe follow Sonner (https://sonner.emilkowal.ski).
const GAP = 10;
const PEEK = 14;
const VISIBLE = 3;
const CIRCLE = '<svg viewBox="0 0 58 40" preserveAspectRatio="none" aria-hidden="true"><path pathLength="1" d="M41 5.500C28 1.500 9 5 4.500 15.500 0 27 12 36.500 29 36.500S56 29 54.500 17.500C53 7.500 38 2.500 22 6"/></svg>';

let box = null;
let toasts = []; // newest first
let fanned = false;

function layout() {
    const front = toasts[0]?.height ?? 0;
    let up = 0;
    box.classList.toggle('is-fanned', fanned);
    toasts.forEach((toast, i) => {
        const { el, height } = toast;
        el.style.height = `${fanned ? height : front}px`;
        el.style.setProperty('--y', `${fanned ? -up : -i * PEEK}px`);
        el.style.setProperty('--s', fanned ? 1 : 1 - i * 0.05);
        el.style.setProperty('--o', i < VISIBLE ? 1 : 0);
        el.style.zIndex = 99 - i;
        el.inert = i >= VISIBLE || (i > 0 && !fanned);
        if (i < VISIBLE) up += height + GAP;
    });
    box.style.setProperty('--fan', `${fanned ? up : 0}px`);
}

function start(toast) {
    if (toast.timer || fanned || document.hidden || toast.left === Infinity) return;
    toast.since = performance.now();
    toast.timer = setTimeout(() => remove(toast), toast.left);
}
function pause(toast) {
    if (!toast.timer) return;
    clearTimeout(toast.timer);
    toast.timer = 0;
    toast.left = Math.max(900, toast.left - (performance.now() - toast.since));
}
function fan(open) {
    if (fanned === open) return;
    fanned = open;
    toasts.forEach(open ? pause : start);
    layout();
}
function remove(toast, sideways = false) {
    if (!toasts.includes(toast)) return;
    clearTimeout(toast.timer);
    toasts = toasts.filter((other) => other !== toast);
    toast.el.style.transition = '';
    toast.el.classList.add(sideways ? 'is-swiped' : 'is-out');
    if (toast.el.contains(document.activeElement) && toast.from?.isConnected) toast.from.focus({ preventScroll: true });
    toast.el.inert = true;
    setTimeout(() => toast.el.remove(), 420);
    if (!toasts.length) fanned = false;
    layout();
}

function swipe(toast, act) {
    const { el } = toast;
    let from = null;
    let by = [0, 0];
    const settle = () => { from = null; el.style.transition = ''; el.style.translate = ''; };
    el.addEventListener('pointerdown', (e) => {
        if (from || e.button) return;
        from = [e.clientX, e.clientY, e.timeStamp];
        by = [0, 0];
        if (!e.target.closest('button')) el.setPointerCapture(e.pointerId);
    });
    el.addEventListener('pointermove', (e) => {
        if (!from) return;
        if (!e.buttons) { settle(); return; } // let go outside the clipping
        const x = e.clientX - from[0];
        const y = e.clientY - from[1];
        if (!el.hasPointerCapture(e.pointerId)) {
            // Pressed on the button: once it moves it is a swipe, and the button no longer gets a click.
            if (Math.hypot(x, y) < 4) return;
            el.setPointerCapture(e.pointerId);
        }
        const drag = (n) => (n < 0 ? -2 * Math.sqrt(-n) : n); // away from the corner it resists
        by = Math.abs(x) > Math.abs(y) ? [drag(x), 0] : [0, drag(y)];
        el.style.transition = 'none';
        el.style.translate = `${by[0]}px ${by[1]}px`;
    });
    const end = (e) => {
        if (!from) return;
        const far = Math.max(...by);
        const speed = far / Math.max(1, e.timeStamp - from[2]);
        const still = Math.abs(by[0]) + Math.abs(by[1]) < 4;
        if (!still && (far > 45 || (far > 8 && speed > 0.11))) { from = null; remove(toast, by[0] > 0); return; }
        settle();
        // The whole clipping is the button; the button itself answers to its own click, keyboard included.
        if (still && e.type === 'pointerup' && !e.target.closest('button')) act();
    };
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
}

function listen() {
    box.addEventListener('pointerover', (e) => { if (e.pointerType === 'mouse') fan(true); });
    box.addEventListener('pointerout', (e) => {
        if (e.pointerType !== 'mouse' || box.contains(e.relatedTarget)) return;
        // A clipping that has just been closed leaves the pointer over nothing for a moment.
        setTimeout(() => { if (!box.matches(':hover')) fan(false); }, 120);
    });
    box.addEventListener('focusin', (e) => { if (e.target.matches(':focus-visible')) fan(true); });
    box.addEventListener('focusout', (e) => { if (!box.contains(e.relatedTarget) && !box.matches(':hover')) fan(false); });
    document.addEventListener('visibilitychange', () => toasts.forEach(document.hidden ? pause : start));
}

/**
 * `action` is what a press on the clipping does: { label, run }. Without one a press closes it.
 * Returns a function that takes the clipping away.
 * `image` is printed on the clipping in halftone. `duration: Infinity` keeps it until it is closed.
 */
export function showToast(message, { type = 'success', action = null, image = null, duration = 5000, closeLabel = 'Đóng' } = {}) {
    if (!box) {
        box = document.getElementById('toast-container');
        if (!box) return;
        listen();
    }
    const el = document.createElement('div');
    el.className = 'vf-toast';
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const text = document.createElement('p');
    text.textContent = message;
    el.append(text);
    if (image) {
        const photo = document.createElement('span');
        const img = document.createElement('img');
        photo.className = 'vf-toast__photo';
        img.alt = '';
        img.referrerPolicy = 'no-referrer';
        img.addEventListener('error', () => photo.remove());
        img.src = image;
        photo.append(img);
        el.append(photo);
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = (action?.label ?? closeLabel).replace(/\s*→$/, ''); // the pencil points at it already
    button.insertAdjacentHTML('beforeend', CIRCLE);
    el.append(button);

    const toast = { el, height: 0, left: duration, timer: 0, since: 0 };
    const act = () => { remove(toast); action?.run(); };
    button.addEventListener('click', act);
    el.addEventListener('focusin', (e) => { if (e.relatedTarget && !box.contains(e.relatedTarget)) toast.from = e.relatedTarget; });
    swipe(toast, act);

    box.append(el);
    toast.height = el.offsetHeight;
    toasts.unshift(toast);
    while (toasts.length > VISIBLE + 1) remove(toasts.at(-1));
    layout();
    start(toast);
    // A step the reader must take, after a key press: Tab would need the whole page to get here.
    if (action && document.activeElement?.matches(':is(a, button):focus-visible')) button.focus({ preventScroll: true });
    return () => remove(toast);
}
