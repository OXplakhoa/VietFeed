// Two Đông Sơn bronze drums in the empty margins of an article. Each drum is drawn once, then only turned.
const TAU = Math.PI * 2;
const SIDE = 350; // how far from the article the drums may reach
const RINGS = [[0, 0.4], [0.4, 0.632], [0.632, 1]];

function engrave(R, ink) {
    const scale = Math.min(2, window.devicePixelRatio);
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = Math.ceil(R * 2 * scale);
    const g = canvas.getContext('2d');
    g.scale(scale, scale);
    g.translate(R, R);
    g.strokeStyle = g.fillStyle = ink;
    g.lineCap = g.lineJoin = 'round';

    const line = (points, width) => {
        g.lineWidth = width;
        g.beginPath();
        points.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y)));
    };
    const around = (n, draw) => {
        for (let i = 0; i < n; i++) {
            g.save();
            g.rotate((i / n) * TAU);
            draw();
            g.restore();
        }
    };
    const count = (r, step) => Math.round((TAU * r * R) / step);
    const ring = (r, width = 1) => { g.lineWidth = width; g.beginPath(); g.arc(0, 0, r * R, 0, TAU); g.stroke(); };
    const teeth = (base, tip) => around(count(Math.max(base, tip), 9), () => { line([[-3.6, -base * R], [3.6, -base * R], [0, -tip * R]], 1); g.fill(); });
    const ticks = (a, b) => around(count(b, 5), () => { line([[0, -a * R], [0, -b * R]], 1); g.stroke(); });
    const eyes = (r, size) => around(count(r, size * 2.7), () => {
        const y = -r * R;
        g.lineWidth = 1.1;
        g.beginPath(); g.arc(0, y, size, 0, TAU); g.stroke();
        g.beginPath(); g.arc(0, y, size * 0.32, 0, TAU); g.fill();
        line([[size * 0.75, y - size * 0.7], [size * 2, y + size * 0.7]], 1.1); g.stroke();
    });

    // The sun
    line(Array.from({ length: 28 }, (_, i) => {
        const r = (i % 2 ? 0.075 : 0.2) * R;
        return [Math.sin((i * TAU) / 28) * r, -Math.cos((i * TAU) / 28) * r];
    }), 1);
    g.fill();
    around(14, () => {
        g.rotate(TAU / 28);
        for (const t of [0.115, 0.145, 0.175]) { line([[-0.016 * R, -(t + 0.022) * R], [0, -t * R], [0.016 * R, -(t + 0.022) * R]], 1.1); g.stroke(); }
    });
    ring(0.215, 1.6); ring(0.235); eyes(0.27, 0.02 * R); ring(0.305); teeth(0.34, 0.31); ring(0.345, 1.6); ticks(0.36, 0.385); ring(0.4);

    // Lạc birds, all flying the same way round
    around(10, () => {
        g.translate(0, -0.515 * R);
        g.scale(R / 330, R / 330);
        g.lineWidth = 1.6;
        g.beginPath();
        g.moveTo(-47, -3); g.lineTo(-24, -7); g.quadraticCurveTo(-19, -13, -9, -14); g.quadraticCurveTo(-14, -9, -13, -5); g.quadraticCurveTo(-2, -7, 9, -3);
        g.lineTo(44, -9); g.lineTo(38, 0); g.lineTo(45, 8); g.lineTo(10, 5); g.quadraticCurveTo(-4, 7, -15, 1); g.lineTo(-24, -2);
        g.closePath(); g.fill();
        for (const s of [-1, 1]) {
            line([[-6, 3 * s], [13, 30 * s], [19, 25 * s], [8, 3 * s]], 1.6); g.closePath(); g.stroke();
            for (const t of [0.35, 0.6, 0.85]) { line([[-6 + 19 * t, s * (3 + 27 * t)], [8 + 11 * t, s * (3 + 22 * t)]], 1.6); g.stroke(); }
        }
    });

    ring(0.625); ring(0.64, 1.6); eyes(0.68, 0.024 * R); ring(0.72); teeth(0.727, 0.765); ring(0.77, 1.6);
    around(count(0.82, 22), () => {
        const y = -0.82 * R;
        line([[-9, y + 7], [-9, y - 7], [7, y - 7], [7, y + 4], [-4, y + 4], [-4, y - 2], [2, y - 2]], 1.3); g.stroke();
    });
    ring(0.87); ticks(0.885, 0.91); ring(0.925); teeth(0.932, 0.965); ring(0.975, 2);
    return canvas;
}

export function initBronzeDrum() {
    const main = document.querySelector('.vf-article-main');
    const wide = window.matchMedia('(min-width: 1200px)');
    // At Tết the branches of tet/breeze.js stand in the margins instead.
    if (!main || !document.getElementById('vf-read') || document.documentElement.dataset.season === 'tet') return;

    const root = document.documentElement;
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    const canvas = document.createElement('canvas');
    canvas.className = 'vf-drum';
    canvas.setAttribute('aria-hidden', 'true');
    const x = canvas.getContext('2d');
    // Text that stands on the drum gets a soft clear patch.
    const clear = [...document.querySelectorAll('.vf-article-side > *')];

    let w = 0; let h = 0; let ink = ''; let light = false; let drum = null; let R = 0;
    // The drums keep the place they have beside the normal column; focus mode spreads the article over them.
    let left = 0; let right = 0; let edgeL = 0; let edgeR = 0; let resting = true;
    let frame = 0; let last = 0; let start = 0; let time = 0;
    const moving = () => !calm.matches && root.getAttribute('data-read-motion') !== 'off';

    const ringOf = (X, Y, way, from, to, angle, alpha) => {
        if (to <= from || alpha <= 0) return;
        x.save();
        x.translate(X, Y);
        x.beginPath();
        x.arc(0, 0, to * R, 0, TAU);
        if (from) { x.moveTo(from * R, 0); x.arc(0, 0, from * R, 0, TAU); }
        x.clip('evenodd');
        x.rotate(angle * way);
        x.globalAlpha = alpha;
        x.drawImage(drum, -R, -R, R * 2, R * 2);
        x.restore();
    };
    const erase = (from, to, edge) => {
        const fade = x.createLinearGradient(from, 0, to, 0);
        fade.addColorStop(0, '#0000');
        fade.addColorStop(1, '#000');
        x.fillStyle = fade;
        x.fillRect(Math.min(from, edge), 0, Math.abs(edge - from), h);
    };

    const draw = () => {
        x.clearRect(0, 0, w, h);
        const box = main.getBoundingClientRect();
        const ease = calm.matches || !edgeL ? 1 : 0.2;
        edgeL += (box.left - 26 - edgeL) * ease;
        edgeR += (box.right + 26 - edgeR) * ease;
        resting = Math.abs(box.left - 26 - edgeL) + Math.abs(box.right + 26 - edgeR) < 0.5;
        const size = Math.max(210, Math.min(470, (left + 40) * 0.98));
        if (!drum || size !== R) { R = size; drum = engrave(R, ink); }

        const age = time - start;
        const still = !moving();
        const open = still ? 1 : 1 - (1 - Math.min(1, age / 2600)) ** 3;
        const scroll = window.scrollY * 0.0006;
        const s = time / 1000;
        const angles = [scroll * 0.6 + s * 0.012, -(scroll * 1.5 + s * 0.045), scroll + s * 0.02];
        const alpha = light ? 0.19 : 0.23;
        const drums = [[Math.max(-6, left - SIDE), h * 0.64, 1], [Math.min(w + 6, right + SIDE), h * 0.6, -1]];
        const both = (a, from, to) => drums.forEach(([X, Y, way]) => RINGS.forEach(([p, q], i) => ringOf(X, Y, way, Math.max(p, from), Math.min(q, to), angles[i], a)));

        both(alpha, 0, open);
        // Now and then a beat runs outwards.
        const beat = still ? -1 : ((age - 2600) % 7000) / 2600;
        if (beat >= 0 && beat < 1) {
            const edge = 0.16 + beat * 0.95;
            both(alpha * 1.2 * (1 - beat) ** 1.4, Math.max(0, edge - 0.12), Math.min(1, edge));
        }

        x.globalCompositeOperation = 'destination-out';
        erase(edgeL - 90, edgeL + 10, (edgeL + edgeR) / 2 + 1);
        erase(edgeR + 90, edgeR - 10, (edgeL + edgeR) / 2 - 1);
        erase(left - SIDE + 170, left - SIDE, -1);
        erase(right + SIDE - 170, right + SIDE, w + 1);
        x.globalAlpha = 0.9;
        x.shadowBlur = 34 * Math.min(2, window.devicePixelRatio);
        x.shadowColor = x.fillStyle = '#000';
        clear.forEach((el) => {
            const r = el.getBoundingClientRect();
            if (r.width && r.bottom > 0 && r.top < h) x.fillRect(r.left + 2, r.top + 2, r.width - 4, r.height - 4);
        });
        x.shadowBlur = 0;
        x.globalAlpha = 1;
        x.globalCompositeOperation = 'source-over';
    };

    const loop = (t) => {
        frame = 0;
        if (!wide.matches || document.hidden) { last = 0; return; }
        if (last && t - last < 15) { frame = requestAnimationFrame(loop); return; }
        // Time stands still while the motion is off, so switching it back on never jumps.
        if (moving()) time += last ? Math.min(64, t - last) : 0;
        last = t;
        draw();
        if (moving() || !resting) frame = requestAnimationFrame(loop); else last = 0;
    };
    const wake = () => { if (!frame) frame = requestAnimationFrame(loop); };
    const fit = () => {
        const scale = Math.min(2, window.devicePixelRatio);
        w = root.clientWidth;
        h = window.innerHeight;
        canvas.width = w * scale;
        canvas.height = h * scale;
        x.setTransform(scale, 0, 0, scale, 0, 0);
        const focus = root.getAttribute('data-read-wide');
        const top = window.scrollY;
        root.removeAttribute('data-read-wide');
        const box = main.getBoundingClientRect();
        if (focus) {
            root.setAttribute('data-read-wide', focus);
            // The normal layout can be shorter, which pulls a reader near the end upwards.
            if (window.scrollY !== top) window.scrollTo({ top, behavior: 'instant' });
        }
        left = box.left - 26;
        right = box.right + 26;
        edgeL = 0;
        wake();
    };
    const tone = () => {
        light = root.dataset.theme === 'light';
        ink = getComputedStyle(root).getPropertyValue('--text').trim();
        drum = null;
        wake();
    };

    document.body.prepend(canvas);
    window.addEventListener('scroll', wake, { passive: true });
    window.addEventListener('resize', fit, { passive: true });
    document.addEventListener('visibilitychange', wake);
    wide.addEventListener('change', fit);
    calm.addEventListener('change', wake);
    new MutationObserver((changes) => (changes.some((c) => c.attributeName === 'data-theme') ? tone() : wake()))
        .observe(root, { attributes: true, attributeFilter: ['data-theme', 'data-read-motion', 'data-read-wide', 'data-read-size', 'data-read-gap', 'data-read-font'] });
    tone();
    fit();
}
