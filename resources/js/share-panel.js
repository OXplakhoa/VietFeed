// The share panel of an article (components/share-panel.blade.php).
const COPIED_MS = 2000;

/** The clipboard API needs https; on plain http the selected text is copied the old way. */
async function copy(input) {
    try {
        await navigator.clipboard.writeText(input.value);
        return true;
    } catch {
        input.focus();
        input.select();
        return document.execCommand('copy');
    }
}

export function initSharePanel() {
    const panel = document.getElementById('vf-share');
    const openers = document.querySelectorAll('[data-share-open]');
    if (!panel?.showModal || !openers.length) return;

    const button = panel.querySelector('[data-share-copy]');
    const status = panel.querySelector('[role="status"]');
    const more = panel.querySelector('[data-share-more]');
    let timer;
    const reset = () => {
        clearTimeout(timer);
        button.classList.remove('is-done');
        status.textContent = '';
    };

    openers.forEach((opener) => opener.addEventListener('click', (e) => {
        reset();
        panel.classList.toggle('is-instant', e.detail === 0); // opened from the keyboard: no motion
        panel.showModal();
    }));
    // Only the backdrop belongs to the dialog itself: the box inside covers the rest.
    let pressed = null;
    panel.addEventListener('pointerdown', (e) => { pressed = e.target; });
    panel.addEventListener('click', (e) => {
        if ((e.target === panel && pressed === panel) || e.target.closest('[data-share-close]')) panel.close();
    });
    panel.addEventListener('cancel', () => panel.classList.add('is-instant'));

    const input = panel.querySelector('input');
    input.addEventListener('focus', () => input.select());
    button.addEventListener('click', async () => {
        const done = await copy(input);
        reset();
        status.textContent = done ? status.dataset.done : button.dataset.failed;
        if (!done) return;
        button.classList.add('is-done');
        timer = setTimeout(reset, COPIED_MS);
    });

    // A small window over the page, so the reader never leaves the article. Phones and blocked popups use the plain link.
    panel.querySelectorAll('[data-share-window]').forEach((link) => link.addEventListener('click', (e) => {
        if (e.ctrlKey || e.metaKey || e.shiftKey || !matchMedia('(min-width: 768px) and (pointer: fine)').matches) return;
        const [w, h] = [600, 640];
        const left = Math.round(screenX + (outerWidth - w) / 2);
        const top = Math.round(screenY + (outerHeight - h) / 2);
        const opened = window.open(link.href, 'vf-share', `popup,width=${w},height=${h},left=${left},top=${top}`);
        if (!opened) return;
        opened.opener = null;
        e.preventDefault();
    }));

    if (navigator.share) {
        more.hidden = false;
        more.addEventListener('click', () => {
            navigator.share({ title: panel.dataset.title, url: panel.dataset.url }).then(() => panel.close(), () => {});
        });
    }
}
