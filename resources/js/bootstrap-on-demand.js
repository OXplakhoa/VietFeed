// Bootstrap's script opens the account menu, the comment menu and two dialogs. Most visits use none of them, so it is
// fetched once the page is quiet, or at the latest when one of its buttons is about to be pressed.
const URL = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js';
const BUTTONS = '[data-bs-toggle]';
let coming = null;

export function loadBootstrap() {
    coming ??= window.bootstrap ? Promise.resolve(window.bootstrap) : new Promise((done, fail) => {
        const script = document.createElement('script');
        script.src = URL;
        script.onload = () => done(window.bootstrap);
        script.onerror = () => {
            script.remove();
            coming = null; // the next press tries again
            fail(new Error('bootstrap'));
        };
        document.head.append(script);
    });
    return coming;
}

export function initBootstrapOnDemand(onFail) {
    // The × of a notice needs no library.
    document.addEventListener('click', (e) => e.target.closest('[data-bs-dismiss="alert"]')?.closest('.alert')?.remove());

    const near = (e) => { if (e.target.closest?.(BUTTONS)) loadBootstrap().catch(() => {}); };
    for (const name of ['pointerover', 'pointerdown', 'focusin']) document.addEventListener(name, near, { passive: true });

    // A dialog opened from a menu: the menu has closed since, so focus goes back to the button of that menu.
    document.addEventListener('show.bs.modal', (e) => {
        const menu = e.relatedTarget?.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
        if (menu) e.target.addEventListener('hidden.bs.modal', () => menu.focus(), { once: true });
    });

    // Pressed before it is here: hold the press and repeat it, once.
    let held = null;
    document.addEventListener('click', (e) => {
        const button = e.target.closest?.(BUTTONS);
        if (!button || window.bootstrap) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (held) return;
        held = button;
        loadBootstrap().then(() => button.click(), onFail).finally(() => { held = null; });
    }, true);

    if (document.querySelector(BUTTONS)) {
        const idle = window.requestIdleCallback ?? ((run) => setTimeout(run, 1500));
        const fetchQuietly = () => idle(() => loadBootstrap().catch(() => {}));
        if (document.readyState === 'complete') fetchQuietly();
        else window.addEventListener('load', fetchQuietly, { once: true });
    }
}
