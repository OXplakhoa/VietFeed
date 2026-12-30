// The front pages on /hoc. Wide screen: an opened hand of papers whose stacking order never changes; a covered paper
// is shown by moving its neighbours aside. Phone: a pile. Hold the top paper, throw it left or right, it goes to the bottom.
// Every position is computed from springs, so a change of mind keeps its speed instead of restarting.
const TILT = [-2.6, 1.9, -1.4, 1.1, 2.8, -2.2, 1.6, -2.4]; // each paper lies a little crooked, always the same way
const DROP = [3, -2, 4, 0, -3, 2, -2, 3];
const DRAW = 'cubic-bezier(.32,.72,0,1)';
const REST = { x: 0, y: 0, r: 0, s: 0 };
const AXES = ['x', 'y', 'r', 's'];
const mix = (a, b, t) => a + (b - a) * t;
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
const mod = (a, n) => ((a % n) + n) % n;
const css = (p) => `translate3d(${p.x.toFixed(2)}px,${p.y.toFixed(2)}px,0) rotate(${p.r.toFixed(3)}deg) scale(${p.s.toFixed(4)})`;

/** @param open called with a paper's key just before the dialog has to show it */
export function initFan(fan, dialog, open) {
    const stage = fan.querySelector('.hoc-stage');
    const count = fan.parentNode.querySelector('.hoc-nth');
    const sheets = [...fan.querySelectorAll('.hoc-sheet')];
    const lifts = sheets.map((sheet) => sheet.querySelector('.hoc-lift'));
    const small = matchMedia('(max-width: 899px)');
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const N = sheets.length;
    const TOP = Math.floor(N / 2);
    const LAYER = sheets.map((_, i) => TOP + 1 - Math.abs(i - TOP));
    const tilt = (i) => TILT[i % TILT.length];
    const sag = (i) => DROP[i % DROP.length];
    let size = { w: 318, W: 1320 };
    const measure = () => { size = { w: sheets[0].offsetWidth, W: Math.min(fan.clientWidth, 1320) }; };

    /* ── Wide screen ── */
    const spring = (x, w) => ({ x, v: 0, to: x, w });
    const aside = sheets.map(() => spring(0, 5.8));
    const press = sheets.map(() => spring(0, 26));
    const opened = spring(calm ? 1 : 0, 2.9);
    let hot = -1, raf = 0, last = 0, leaving = 0, held = -1;
    const step = (s, dt) => {
        const c1 = s.x - s.to, c2 = s.v + s.w * c1, e = Math.exp(-s.w * dt);
        s.x = s.to + (c1 + c2 * dt) * e;
        s.v = (c2 - s.w * (c1 + c2 * dt)) * e;
        if (Math.abs(s.x - s.to) >= 4e-4 || Math.abs(s.v) >= 4e-3) return true;
        s.x = s.to; s.v = 0;
        return false;
    };
    /** Centres of the papers when paper i is wanted by lifted[i] (0..1): the gap over a covered paper opens until it is whole. */
    const layout = (lifted) => {
        const full = size.w + 34, gaps = N - 1, S = Math.min(size.W - size.w - 76, full * gaps);
        const more = S >= full * gaps ? 0 : (full * gaps - S) / (S - full);
        const share = Array.from({ length: gaps }, (_, j) => 1 + more * lifted[j < TOP ? j : j + 1]);
        const sum = share.reduce((a, b) => a + b, 0);
        const x = [0];
        share.forEach((part, j) => x.push(x[j] + S * part / sum));
        return x.map((v) => v - S / 2 * Math.sign(gaps));
    };
    const draw = () => {
        if (small.matches) return;
        const o = opened.x, a = aside.map((s) => s.x), R = 4200;
        layout(a).forEach((x0, i) => {
            const d = i - TOP, t = Math.min(1, Math.abs(d)), k = Math.min(3, Math.abs(d)), arc = x0 / R;
            const shut = { x: Math.sign(d) * t * (5 + k * 6), y: sag(i) * t + k * 1.5, r: tilt(i) * mix(.3, 1.05, t) };
            sheets[i].style.transform = css({
                x: mix(shut.x, x0, o),
                y: mix(shut.y, R * (1 - Math.cos(arc)) + sag(i), o) - a[i] * 20 * (1 - .5 * press[i].x) + (1 - o) * 26,
                r: mix(shut.r, (arc * 57.2958 + tilt(i) * .42) * (1 - .8 * a[i]), o),
                s: 1 - .012 * press[i].x,
            });
            lifts[i].style.opacity = a[i].toFixed(3);
        });
        stage.style.opacity = Math.min(1, o * 5);
    };
    const all = [opened, ...aside, ...press];
    const frame = (t) => {
        const dt = Math.min(.034, last ? (t - last) / 1000 : .016);
        last = t;
        const moving = all.map((s) => step(s, dt)).some(Boolean);
        draw();
        raf = moving ? requestAnimationFrame(frame) : 0;
        if (!moving) last = 0;
    };
    const wake = () => {
        if (small.matches) return;
        if (calm) { all.forEach((s) => { s.x = s.to; s.v = 0; }); draw(); return; }
        if (!raf) { last = 0; raf = requestAnimationFrame(frame); }
    };
    const aim = (i) => {
        if (i === hot) return;
        hot = i;
        aside.forEach((s, j) => { s.to = j === i ? 1 : 0; });
        wake();
    };
    /** Read from where the papers will settle, never from papers in flight, so hover cannot flicker. */
    const under = (clientX) => {
        const box = stage.getBoundingClientRect(), px = clientX - box.left - box.width / 2, half = size.w / 2 + 6;
        const x = layout(sheets.map((_, j) => (j === hot ? 1 : 0)));
        let best = -1;
        x.forEach((v, i) => { if (Math.abs(px - v) <= half && (best < 0 || LAYER[i] > LAYER[best])) best = i; });
        return best < 0 && px > x[0] && px < x[N - 1] ? hot : best;
    };

    /* ── Phone ──
       The held paper is moved by the finger alone. Every flight is worked out once and handed to the compositor, so a busy
       page cannot make it stutter. A thrown paper changes layer only at the far end of its swing, clear of the pile. */
    const clock = () => performance.now() / 1000;
    const flights = sheets.map(() => null); // { f(t) -> pose, T, t0, apex, side, motion, timer }
    let line = sheets.map((_, k) => mod(TOP + k, N)), drag = null, slid = false, tapped = -1;
    const slot = (i, k) => ({ x: k * 4.2, y: k ? sag(i) * .8 + k * 1.6 : 0, r: tilt(i) * (k ? 1 : .3), s: 1 - .008 * k });
    const pose = (i) => { const m = flights[i]; return m ? m.f(Math.min(m.T, clock() - m.t0)) : slot(i, line.indexOf(i)); };
    const speed = (i) => {
        const m = flights[i], t = m ? clock() - m.t0 : 0;
        if (!m || t >= m.T) return REST;
        const a = m.f(Math.max(0, t - .004)), b = m.f(t + .004);
        return Object.fromEntries(AXES.map((c) => [c, (b[c] - a[c]) / .008]));
    };
    const outward = (i) => Boolean(flights[i]?.apex) && clock() - flights[i].t0 < flights[i].apex;
    const layer = () => line.forEach((i, k) => { sheets[i].style.zIndex = outward(i) ? 40 + k : 20 - k; });
    const label = () => { count.textContent = `${mod(line[0] - TOP, N) + 1} / ${N}`; };
    const stop = (i) => { const m = flights[i]; if (m) { m.motion.cancel(); clearTimeout(m.timer); flights[i] = null; } };
    const halt = () => { drag = null; sheets.forEach((sheet, i) => { stop(i); sheet.classList.remove('is-held'); }); };
    const place = (top) => {
        halt();
        line = sheets.map((_, k) => mod(top + k, N));
        layer(); label();
        line.forEach((i, k) => { sheets[i].style.transform = css(slot(i, k)); lifts[i].style.opacity = ''; });
        stage.style.opacity = 1;
    };
    const play = (i, f, T, apex = 0, side = 0) => {
        stop(i);
        const n = Math.ceil(T * 60), frames = Array.from({ length: n + 1 }, (_, k) => css(f(T * k / n)));
        sheets[i].style.transform = frames[n];
        const m = { f, T, apex, side, t0: clock(), motion: sheets[i].animate({ transform: frames }, { duration: T * 1000, easing: 'linear' }) };
        flights[i] = m;
        if (apex) m.timer = setTimeout(layer, apex * 1000 + 8);
        m.motion.finished.then(() => { if (flights[i] === m) { flights[i] = null; layer(); } }).catch(() => {});
    };
    const glide = (p, v, e, w, t) => {
        const c1 = p - e, most = w * Math.abs(c1) + w * 4, c2 = clamp(v, -most, most) + w * c1;
        return e + (c1 + c2 * t) * Math.exp(-w * t);
    };
    /** Come to rest in a place in the pile, keeping whatever speed it had. */
    const settle = (i, p, v, e, w) => {
        const T = 8.5 / w;
        play(i, (t) => {
            const end = clamp((t / T - .8) / .2, 0, 1);
            return Object.fromEntries(AXES.map((c) => [c, mix(glide(p[c], v[c], e[c], w, t), e[c], end)]));
        }, T);
    };
    /** Out, round and under. */
    const toss = (i, p, v, side, e, pace, left) => {
        const X = side * Math.max(size.w * 1.1 + 24, Math.abs(p.x) + 16), D = X - p.x, v0 = clamp(v.x * side, 0, 2600);
        const out = left || clamp(2 * Math.abs(D) / Math.max(1, v0), .27, .4) * pace;
        const push = side * Math.min(v0, 2.6 * Math.abs(D) / out), w = pace > 1 ? 6.4 / pace : 7.5, T = out + 8.5 / w;
        const far = { x: X, y: p.y * .5 + 8, r: side * 3.4, s: .985 };
        play(i, (t) => {
            if (t < out) {
                const u = t / out, h = u * u * (3 - 2 * u);
                return { ...Object.fromEntries(AXES.map((c) => [c, mix(p[c], far[c], h)])), x: p.x + D * h + push * out * u * (1 - u) * (1 - u) };
            }
            const q = t - out, g = (1 + w * q) * Math.exp(-w * q) * (1 - clamp((t / T - .85) / .15, 0, 1));
            return Object.fromEntries(AXES.map((c) => [c, mix(e[c], far[c], g)]));
        }, T, out, side);
    };
    const send = (side, from = pose(line[0]), v = REST, pace = 1) => {
        if (N < 2) return;
        if (calm) { place(line[1]); return; }
        const [i, ...others] = line;
        const were = others.map((j) => ({ j, p: pose(j), v: speed(j), out: outward(j) }));
        line = [...others, i];
        were.forEach(({ j, p, v: vj, out }, k) => {
            const m = flights[j];
            if (out) toss(j, p, vj, m.side, slot(j, k), 1, m.apex - (clock() - m.t0));
            else settle(j, p, vj, slot(j, k), 6.4 / pace);
        });
        toss(i, from, v, side, slot(i, N - 1), pace);
        layer(); label();
    };
    const bring = (i) => {
        if (line[0] === i) return;
        if (calm) { place(i); return; }
        const were = sheets.map((_, j) => [pose(j), speed(j)]), k = line.indexOf(i);
        line = [...line.slice(k), ...line.slice(0, k)];
        line.forEach((j, n) => settle(j, ...were[j], slot(j, n), 6));
        layer(); label();
    };
    const touch = (i) => { if (i === line[0]) lift(i); else send(-1); };

    const drop = (e) => {
        const g = drag;
        if (!g || e.pointerId !== g.id) return;
        drag = null;
        if (!g.on) return;
        sheets[g.i].classList.remove('is-held');
        const a = g.trail[0], b = g.trail.at(-1);
        const vx = e.timeStamp - b[0] > 90 || b[0] - a[0] < 6 ? 0 : (b[1] - a[1]) / (b[0] - a[0]) * 1000;
        const x = g.now.x, target = x + vx * .14, v = { ...REST, x: vx };
        const thrown = e.type === 'pointerup' && Math.abs(target) > size.w * .26 && target * x > 0 && Math.abs(x) > size.w * .1;
        if (thrown) send(Math.sign(target), g.now, v);
        else if (calm) place(g.i);
        else settle(g.i, g.now, v, slot(g.i, 0), 8);
    };

    /* ── The paper you pick is the paper that opens, and it goes back where it came from ── */
    const back = () => {
        sheets.forEach((sheet) => sheet.getAnimations().forEach((a) => a.id === 'away' && a.cancel()));
        held = -1;
        clearTimeout(leaving);
        leaving = setTimeout(() => { if (!small.matches && !stage.matches(':hover')) aim(-1); }, 160);
    };
    const place0 = () => {
        const s = sheets[held].getBoundingClientRect(), d = dialog.getBoundingClientRect();
        const r = /rotate\(([-\d.]+)/.exec(sheets[held].style.transform)?.[1] || 0;
        return `translate(${s.left + s.width / 2 - d.left - d.width / 2}px,${s.top + s.height / 2 - d.top - d.height / 2}px) rotate(${r}deg) scale(${size.w / d.width},${sheets[held].offsetHeight / d.height})`;
    };
    function lift(i, quick = false) {
        held = i;
        open(sheets[i].dataset.paper);
        if (quick || calm) return;
        if (small.matches) dialog.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: 620, easing: DRAW });
        else {
            dialog.animate([{ transform: place0(), backgroundColor: getComputedStyle(sheets[i]).backgroundColor }, { transform: 'none' }], { duration: 720, easing: DRAW });
            dialog.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 180 });
            [...dialog.children].forEach((c) => c.animate([{ opacity: 0 }, { opacity: 0, offset: .15 }, { opacity: 1 }], { duration: 620, easing: 'ease-out' }));
            sheets[i].animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200, fill: 'forwards', id: 'away' });
        }
        dialog.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 600, easing: 'ease-out', pseudoElement: '::backdrop' });
    }
    let closing = false;
    const close = () => {
        if (closing || !dialog.open) return;
        if (held < 0 || calm) { dialog.close(); return; }
        closing = true;
        const o = { duration: 520, easing: DRAW, fill: 'forwards' }, paper = sheets[held];
        const motions = [
            dialog.animate(small.matches ? [{ transform: 'none' }, { transform: 'translateY(100%)' }]
                : [{ transform: 'none' }, { transform: place0(), backgroundColor: getComputedStyle(paper).backgroundColor }], o),
            dialog.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 460, easing: 'ease-out', fill: 'forwards', pseudoElement: '::backdrop' }),
        ];
        if (!small.matches) {
            paper.getAnimations().forEach((a) => a.id === 'away' && a.cancel());
            motions.push(dialog.animate([{ opacity: 1 }, { opacity: 1, offset: .25 }, { opacity: 0, offset: .8 }, { opacity: 0 }], o));
            [...dialog.children].forEach((c) => motions.push(c.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 280, easing: 'ease-out', fill: 'forwards' })));
        }
        motions[0].finished.finally(() => { closing = false; dialog.close(); motions.forEach((m) => m.cancel()); });
    };
    dialog.addEventListener('close', back);
    dialog.addEventListener('cancel', (e) => { e.preventDefault(); close(); });
    dialog.addEventListener('click', (e) => { if (e.target === dialog || e.target.closest('[data-close]')) close(); });

    /* ── Pointer ── */
    stage.addEventListener('pointermove', (e) => {
        if (e.pointerType === 'mouse' && !small.matches && !dialog.open) {
            clearTimeout(leaving);
            for (let n = 0, i; n < 4 && (i = under(e.clientX)) !== hot; n++) aim(i);
        }
        const g = drag;
        if (!g || e.pointerId !== g.id) return;
        if (!g.on) {
            if (Math.abs(e.clientX - g.x) < 5) return;
            g.on = slid = true;
            tapped = -1;
            g.from = pose(g.i);
            stop(g.i);
            g.x = e.clientX; g.y = e.clientY;
            sheets[g.i].classList.add('is-held');
            stage.setPointerCapture(e.pointerId);
        }
        g.trail.push([e.timeStamp, e.clientX]);
        while (g.trail.length > 2 && e.timeStamp - g.trail[0][0] > 80) g.trail.shift();
        const dx = e.clientX - g.x, dy = e.clientY - g.y;
        g.now = { x: g.from.x + dx, y: g.from.y + dy * .6, r: g.from.r + clamp(dx / size.w, -1.2, 1.2) * 3.4, s: g.from.s };
        sheets[g.i].style.transform = css(g.now);
    });
    stage.addEventListener('pointerleave', () => { if (!dialog.open) { clearTimeout(leaving); leaving = setTimeout(() => aim(-1), 140); } });
    stage.addEventListener('pointerdown', (e) => {
        const i = sheets.indexOf(e.target.closest('.hoc-sheet'));
        if (!small.matches) {
            const j = e.pointerType === 'mouse' ? under(e.clientX) : i;
            if (j >= 0) { press[j].to = 1; wake(); }
            return;
        }
        if (!e.isPrimary || dialog.open) return;
        slid = false;
        tapped = i;
        drag = { id: e.pointerId, i: line[0], x: e.clientX, y: e.clientY, on: false, trail: [], now: null };
    });
    stage.addEventListener('pointerup', drop);
    stage.addEventListener('pointercancel', (e) => { tapped = -1; drop(e); });
    const release = () => { press.forEach((s) => { s.to = 0; }); wake(); };
    addEventListener('pointerup', release);
    addEventListener('pointercancel', release);
    // A tap right after a hard swipe never becomes a click, so taps are taken here.
    stage.addEventListener('touchend', (e) => {
        if (!small.matches || tapped < 0 || e.touches.length) return;
        e.preventDefault();
        const i = tapped;
        tapped = -1;
        touch(i);
    }, { passive: false });
    stage.addEventListener('click', (e) => {
        let i = sheets.indexOf(e.target.closest('.hoc-sheet'));
        if (small.matches && e.detail) { if (!slid && i >= 0) touch(i); return; }
        if (e.detail && e.pointerType !== 'touch') { const j = under(e.clientX); if (j >= 0) i = j; }
        if (i >= 0) lift(i, !e.detail);
    });
    sheets.forEach((sheet, i) => sheet.addEventListener('focus', () => {
        if (sheet.matches(':focus-visible')) (small.matches ? bring : aim)(i);
    }));

    /* ── Start: a closed pile that opens once, when it is first seen ── */
    let entered = false;
    const deal = () => {
        measure();
        if (small.matches) { place(line[0]); if (!entered) stage.style.opacity = 0; return; }
        halt();
        sheets.forEach((sheet, i) => { sheet.style.zIndex = LAYER[i]; });
        draw();
    };
    deal();
    let width = innerWidth;
    addEventListener('resize', () => { if (innerWidth !== width) { width = innerWidth; deal(); } });
    const seen = new IntersectionObserver((entries) => {
        if (!entries.some((x) => x.isIntersecting)) return;
        seen.disconnect();
        document.fonts.ready.then(() => setTimeout(() => {
            entered = true;
            measure();
            opened.to = 1;
            if (!small.matches) { wake(); return; }
            opened.x = 1;
            place(calm ? TOP : mod(TOP - 1, N));
            if (calm) return;
            send(-1, undefined, undefined, 1.75); // one slow turn shows that the pile can be thrown through
            stage.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 450, easing: 'ease-out' });
        }, 200));
    }, { threshold: .3 });
    seen.observe(fan);

    return { lift: (key) => lift(sheets.findIndex((sheet) => sheet.dataset.paper === key)), close };
}
