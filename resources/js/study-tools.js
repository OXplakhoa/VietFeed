// Học pages: saving a page with the bookmarklet, waiting for its text, and looking words up in it.
const t = (key, params = {}) => {
    let str = (window.VF_I18N || {})[key] ?? key;
    for (const [k, v] of Object.entries(params)) {
        str = str.replaceAll(`:${k}`, () => String(v));
    }
    return str;
};

// ── Study Mode: bookmarklet receiver (/hoc/nhan) ───────────────
export function initStudyCapture() {
    const root = document.getElementById('study-capture');
    if (!root) return;

    const waitingEl = root.querySelector('[data-capture-waiting]');
    const noOpenerEl = root.querySelector('[data-capture-no-opener]');
    const previewEl = root.querySelector('[data-capture-preview]');
    const titleEl = root.querySelector('[data-capture-title]');
    const hostEl = root.querySelector('[data-capture-host]');
    const countEl = root.querySelector('[data-capture-count]');
    const excerptEl = root.querySelector('[data-capture-excerpt]');
    const saveBtn = root.querySelector('[data-capture-save]');
    const errorEl = root.querySelector('[data-capture-error]');

    if (!window.opener) {
        if (waitingEl) waitingEl.hidden = true;
        if (noOpenerEl) noOpenerEl.hidden = false;
        return;
    }

    let captured = null;
    let saving = false;

    const showError = (message) => {
        if (!errorEl) return;
        errorEl.textContent = message;
        errorEl.hidden = false;
    };

    window.addEventListener('message', (e) => {
        if (e.source !== window.opener) return;
        if (!e.data || typeof e.data !== 'object' || e.data.type !== 'vf-study') return;

        const title = typeof e.data.title === 'string' ? e.data.title.trim() : '';
        const url = typeof e.data.url === 'string' ? e.data.url.trim() : '';
        const paragraphs = Array.isArray(e.data.paragraphs)
            ? e.data.paragraphs.filter((p) => typeof p === 'string' && p.trim() !== '').map((p) => p.trim())
            : [];

        if (waitingEl) waitingEl.hidden = true;
        if (previewEl) previewEl.hidden = false;

        if (!paragraphs.length) {
            if (saveBtn) saveBtn.disabled = true;
            showError(root.dataset.labelEmpty || t('Không tìm thấy nội dung phù hợp từ trang vừa mở.'));
            return;
        }

        captured = { title: title || url, url, paragraphs };

        if (titleEl) titleEl.textContent = captured.title;
        if (hostEl) {
            try {
                hostEl.textContent = url ? new URL(url).hostname.replace(/^www\./, '') : '';
            } catch {
                hostEl.textContent = '';
            }
        }
        if (countEl) {
            const tpl = root.dataset.labelParagraphs || ':n đoạn văn';
            countEl.textContent = tpl.replace(':n', String(paragraphs.length));
        }
        if (excerptEl) {
            excerptEl.replaceChildren(...paragraphs.slice(0, 3).map((text) => {
                const p = document.createElement('p');
                p.className = 'mb-2';
                p.textContent = text;
                return p;
            }));
        }
        if (errorEl) errorEl.hidden = true;
        if (saveBtn) saveBtn.disabled = false;
    });

    const signalReady = () => {
        if (captured || !window.opener) return;
        try { window.opener.postMessage({ type: 'vf-study-ready' }, '*'); } catch {}
    };
    signalReady();
    setTimeout(signalReady, 300);

    saveBtn?.addEventListener('click', async () => {
        if (!captured || saving) return;
        saving = true;
        saveBtn.ariaDisabled = 'true'; // not disabled: that would take the focus away
        saveBtn.style.minWidth = `${saveBtn.getBoundingClientRect().width}px`; // the shorter label must not pull the button beside it
        saveBtn.textContent = root.dataset.labelSaving || t('Đang lưu…');
        if (errorEl) errorEl.hidden = true;

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

        try {
            const res = await fetch(root.dataset.storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(captured),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.url) {
                throw new Error(data.message || root.dataset.labelError || t('Không thể lưu bài học lúc này. Vui lòng thử lại.'));
            }
            window.location.href = data.url;
        } catch (err) {
            saving = false;
            saveBtn.ariaDisabled = null;
            saveBtn.textContent = root.dataset.labelSave || t('Lưu để học');
            showError(err instanceof Error && err.message ? err.message : (root.dataset.labelError || t('Không thể lưu bài học lúc này. Vui lòng thử lại.')));
        }
    });
}

// ── Study Mode: poll/refresh while fetching article text ───────
export function initStudyFetchPoll() {
    const el = document.querySelector('[data-study-fetching]');
    if (!el) return;

    const pollUrl = el.dataset.pollUrl || window.location.href;
    let timer;
    let request;
    let attempts = 0;
    let stopped = false;

    const schedule = (ms = 2000) => {
        clearTimeout(timer);
        if (!stopped && !document.hidden && attempts < 30) {
            timer = setTimeout(poll, ms);
        }
    };

    const poll = async () => {
        if (stopped || document.hidden || request) return;
        attempts += 1;
        const controller = new AbortController();
        request = controller;
        const timeout = setTimeout(() => controller.abort(), 8000);

        try {
            const res = await fetch(pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!res.ok) throw new Error('Unavailable');
            const data = await res.json();
            if (data.status && data.status !== 'fetching') {
                stopped = true;
                window.location.reload();
                return;
            }
        } catch {
            // Keep polling until max attempts or user refreshes.
        } finally {
            clearTimeout(timeout);
            request = null;
            schedule();
        }
    };

    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) request?.abort();
        else schedule(1000);
    });

    schedule();
}

// ── Study Mode: inline word/sentence lookup popover ────────────
export function initStudyLookup() {
    const container = document.querySelector('.vf-study-text[data-lookup-url]');
    if (!container) return;

    const lookupUrl = container.dataset.lookupUrl;
    const saveUrl = container.dataset.saveWordUrl || '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let labels = {};
    try { labels = JSON.parse(container.dataset.studyI18n || '{}'); } catch {}
    const msg = (k, fallback) => labels[k] || t(fallback);

    const pop = document.createElement('div');
    pop.className = 'vf-study-card shadow-lg p-3';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', msg('title', 'Tra nghĩa'));
    pop.hidden = true;
    pop.style.cssText = 'position:fixed;z-index:1060;max-height:70vh;overflow-y:auto;color:inherit;';

    const head = document.createElement('div');
    head.className = 'd-flex align-items-center justify-content-between gap-2 mb-2';
    const titleEl = document.createElement('div');
    titleEl.className = 'small fw-semibold text-truncate';
    titleEl.style.color = 'var(--text-muted)';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-sm p-0 border-0 bg-transparent ms-auto';
    closeBtn.style.cssText = 'color:var(--text-muted);line-height:1;font-size:1.1rem;';
    closeBtn.setAttribute('aria-label', msg('close', 'Đóng'));
    closeBtn.textContent = '×';
    head.append(titleEl, closeBtn);

    const body = document.createElement('div');
    body.setAttribute('aria-live', 'polite');
    pop.append(head, body);
    document.body.append(pop);

    let activeRect = null;
    let openScrollY = 0;
    let lastKey = '';
    let controller = null;
    let debounceTimer = null;

    const close = () => {
        controller?.abort();
        controller = null;
        pop.hidden = true;
        lastKey = '';
        activeRect = null;
    };

    const position = (rect) => {
        const pad = 12;
        const popW = Math.min(340, window.innerWidth - pad * 2);
        pop.style.width = `${popW}px`;
        pop.hidden = false;
        const popH = pop.offsetHeight || 120;
        let left = rect.left + rect.width / 2 - popW / 2;
        left = Math.max(pad, Math.min(left, window.innerWidth - popW - pad));
        let top = rect.bottom + 8;
        if (top + popH > window.innerHeight - pad && rect.top - popH - 8 >= pad) {
            top = rect.top - popH - 8;
        } else {
            top = Math.max(pad, Math.min(top, window.innerHeight - popH - pad));
        }
        pop.style.left = `${Math.round(left)}px`;
        pop.style.top = `${Math.round(top)}px`;
    };

    const showNote = (text, isError = false) => {
        const p = document.createElement('p');
        p.className = isError ? 'mb-0 small text-danger' : 'mb-0 small';
        p.textContent = text;
        body.replaceChildren(p);
        if (activeRect) position(activeRect);
    };

    const showLoading = () => {
        const wrap = document.createElement('div');
        wrap.className = 'd-flex align-items-center gap-2 small';
        wrap.style.color = 'var(--text-muted)';
        const spin = document.createElement('span');
        spin.className = 'spinner-border spinner-border-sm';
        spin.setAttribute('aria-hidden', 'true');
        const txt = document.createElement('span');
        txt.textContent = msg('loading', 'Đang tra nghĩa…');
        wrap.append(spin, txt);
        body.replaceChildren(wrap);
    };

    const upsertChip = (word) => {
        const wrap = document.querySelector('[data-study-words]');
        const list = wrap?.querySelector('[data-study-words-list]');
        const heading = wrap?.querySelector('[data-study-words-heading]');
        if (!wrap || !list || !word?.headword) return;

        wrap.hidden = false;
        const existing = [...list.children].find((el) => el.dataset.studyWord === word.headword);
        const chip = existing || document.createElement('span');
        chip.className = 'vf-study-card d-inline-flex align-items-baseline gap-1 px-2 py-1 rounded-pill';
        chip.dataset.studyWord = word.headword;
        chip.style.cssText = 'font-size:.82rem;line-height:1.3;';
        chip.title = [word.reading, word.meaning].filter(Boolean).join(' — ');

        const hw = document.createElement('span');
        hw.className = 'fw-medium';
        hw.textContent = word.headword;
        chip.replaceChildren(hw);
        if (word.meaning) {
            const m = document.createElement('span');
            m.style.color = 'var(--text-muted)';
            const short = word.meaning.length > 36 ? `${word.meaning.slice(0, 36)}…` : word.meaning;
            m.textContent = `· ${short}`;
            chip.append(m);
        }
        if (!existing) list.prepend(chip);
        if (heading) {
            const tpl = heading.dataset.labelTemplate || 'Từ đã lưu (:n)';
            heading.textContent = tpl.replace(':n', String(list.children.length));
        }
    };

    const mutedLine = (text) => {
        const p = document.createElement('p');
        p.className = 'mb-1 small';
        p.style.color = 'var(--text-muted)';
        p.textContent = text;
        return p;
    };

    // Chrome and Edge ship an on-device translator: free, and the text never leaves the reader's machine.
    const translateInBrowser = async (text, sourceLanguage, targetLanguage, signal) => {
        const pair = { sourceLanguage, targetLanguage };
        const unsupported = () => showNote(msg('translate_unsupported', 'Chưa dịch được đoạn này trên trình duyệt của bạn.'));
        const run = async (onProgress) => {
            const translator = await window.Translator.create({
                ...pair,
                monitor: (m) => m.addEventListener('downloadprogress', (e) => onProgress?.(Math.round(e.loaded * 100))),
            });
            try {
                const translation = await translator.translate(text);
                if (signal.aborted) return;
                renderResult({ mode: 'sentence', translation }, '');
                body.append(mutedLine(msg('translate_source', 'Dịch ngay trên trình duyệt của bạn.')));
            } finally {
                translator.destroy?.();
            }
        };

        if (!('Translator' in window)) return unsupported();
        try {
            const state = await window.Translator.availability(pair);
            if (signal.aborted) return;
            if (state === 'unavailable') return unsupported();
            if (state === 'available') return await run();

            // Downloading needs a click, and the reader should know why there is a wait.
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vf-btn btn-outline-accent btn-sm mt-1';
            btn.textContent = msg('translate_download', 'Tải bộ dịch');
            btn.addEventListener('click', async () => {
                if (btn.ariaDisabled) return;
                btn.ariaDisabled = 'true';
                const progress = (percent) => {
                    btn.textContent = msg('translate_downloading', 'Đang tải bộ dịch… :percent%').replace(':percent', String(percent));
                };
                progress(0);
                try {
                    await run(progress);
                } catch {
                    if (!signal.aborted) unsupported();
                }
            });
            body.replaceChildren(mutedLine(msg('translate_download_hint', 'Lần đầu cần tải bộ dịch về trình duyệt.')), btn);
            if (activeRect) position(activeRect);
        } catch {
            if (!signal.aborted) unsupported();
        }
    };

    const renderResult = (data, sentence) => {
        const frag = document.createDocumentFragment();
        let picked = null;
        let pickedReading = null;
        if (data.mode === 'word') {
            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-baseline gap-2 mb-2';
            const hw = document.createElement('strong');
            hw.textContent = data.headword || '';
            top.append(hw);
            if (data.reading) {
                const rd = document.createElement('span');
                rd.className = 'small';
                rd.style.color = 'var(--text-muted)';
                rd.textContent = data.reading;
                top.append(rd);
            }
            frag.append(top);

            const groups = Array.isArray(data.entries) ? data.entries : [{ part_of_speech: data.part_of_speech, meanings: data.meanings }];
            const total = groups.reduce((n, g) => n + (g.meanings?.length || 0), 0);
            picked = groups[0]?.meanings?.[0] ? String(groups[0].meanings[0]) : null;
            pickedReading = groups[0]?.reading || null;
            if (data.entries && groups.every((g) => g.lang === 'en') && container.lang === 'ja' && document.documentElement.lang.startsWith('vi')) {
                frag.append(mutedLine(msg('english_only', 'Từ này chưa có nghĩa tiếng Việt.')));
            }
            groups.forEach((group) => {
                const label = [group.part_of_speech, group.reading].filter(Boolean).join(' · ');
                if (label) frag.append(mutedLine(label));
                const ul = document.createElement('ul');
                ul.className = 'mb-2 ps-3 small';
                if (group.lang) ul.lang = group.lang;
                (group.meanings || []).forEach((item) => {
                    const li = document.createElement('li');
                    li.textContent = String(item);
                    if (saveUrl && total > 1) {
                        const pick = () => {
                            picked = String(item);
                            pickedReading = group.reading || null;
                            pop.querySelectorAll('[data-meaning]').forEach((el) => {
                                el.setAttribute('aria-pressed', String(el === li));
                                el.style.fontWeight = el === li ? '600' : '';
                            });
                        };
                        li.dataset.meaning = '';
                        li.tabIndex = 0;
                        li.setAttribute('role', 'button');
                        li.setAttribute('aria-pressed', 'false');
                        li.style.cursor = 'pointer';
                        li.addEventListener('click', pick);
                        li.addEventListener('keydown', (e) => {
                            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); }
                        });
                    }
                    ul.append(li);
                });
                frag.append(ul);
            });
            if (saveUrl && total > 1) frag.append(mutedLine(msg('pick_meaning', 'Chạm vào nghĩa bạn muốn lưu.')));
            if (data.sources?.length) frag.append(mutedLine(msg('source', 'Nguồn: :source').replace(':source', data.sources.join(', '))));

            const foot = document.createElement('div');
            foot.className = 'd-flex align-items-center justify-content-between gap-2 mt-2';
            if (data.level) {
                const lv = document.createElement('span');
                lv.className = 'small';
                lv.style.color = 'var(--text-muted)';
                lv.textContent = msg('estimate', 'Ước lượng: :level').replace(':level', String(data.level));
                foot.append(lv);
            }
            if (saveUrl) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'vf-btn btn-outline-accent btn-sm ms-auto';
                btn.textContent = msg('save', 'Lưu từ');
                btn.addEventListener('click', async () => {
                    if (btn.ariaDisabled) return;
                    btn.ariaDisabled = 'true';
                    btn.textContent = msg('saving', 'Đang lưu…');
                    try {
                        const res = await fetch(saveUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                            body: JSON.stringify({
                                headword: String(data.headword || '').slice(0, 40),
                                reading: pickedReading || data.reading ? String(pickedReading || data.reading).slice(0, 60) : null,
                                meaning: picked ? picked.slice(0, 200) : null,
                                sentence: sentence ? sentence.slice(0, 300) : null,
                            }),
                        });
                        const payload = await res.json().catch(() => ({}));
                        if (!res.ok || !payload.word) throw new Error(payload.message || msg('save_error', 'Chưa lưu được từ lúc này, thử lại sau.'));
                        btn.textContent = msg('saved', 'Đã lưu');
                        upsertChip(payload.word);
                    } catch (err) {
                        btn.ariaDisabled = null;
                        btn.textContent = msg('save', 'Lưu từ');
                        showNote(err instanceof Error && err.message ? err.message : msg('save_error', 'Chưa lưu được từ lúc này, thử lại sau.'), true);
                    }
                });
                foot.append(btn);
            }
            frag.append(foot);
        } else {
            const tr = document.createElement('p');
            tr.className = 'mb-2 small';
            tr.textContent = data.translation || '';
            frag.append(tr);
            const notes = Array.isArray(data.grammar) ? data.grammar.slice(0, 3) : [];
            if (notes.length) {
                const lbl = document.createElement('div');
                lbl.className = 'small fw-semibold mb-1';
                lbl.textContent = msg('grammar', 'Ngữ pháp');
                const ul = document.createElement('ul');
                ul.className = 'list-unstyled mb-0 small d-flex flex-column gap-1';
                notes.forEach((n) => {
                    const li = document.createElement('li');
                    const pat = document.createElement('span');
                    pat.className = 'fw-semibold';
                    pat.textContent = n.pattern || '';
                    const exp = document.createElement('span');
                    exp.style.color = 'var(--text-muted)';
                    exp.textContent = n.explanation ? ` — ${n.explanation}` : '';
                    li.append(pat, exp);
                    ul.append(li);
                });
                frag.append(lbl, ul);
            }
        }
        body.replaceChildren(frag);
        if (activeRect) position(activeRect);
    };

    const extractSentence = (para, range, selected) => {
        const full = (para.textContent || '').normalize('NFC').replace(/\s+/g, ' ').trim();
        if (!full) return '';
        const pre = document.createRange();
        pre.selectNodeContents(para);
        pre.setEnd(range.startContainer, range.startOffset);
        let idx = pre.toString().normalize('NFC').replace(/\s+/g, ' ').trimStart().length;
        if (idx >= full.length) idx = Math.max(0, full.indexOf(selected));
        const enders = /[.!?。！？]/;
        let start = idx;
        while (start > 0 && !enders.test(full[start - 1])) start -= 1;
        let end = Math.min(full.length, idx + selected.length);
        while (end < full.length && !enders.test(full[end])) end += 1;
        if (end < full.length && enders.test(full[end])) end += 1;
        let sentence = full.slice(start, end).trim();
        if ([...sentence].length > 300) {
            const rel = Math.max(0, sentence.indexOf(selected));
            const sliceStart = Math.max(0, rel - 100);
            sentence = [...sentence].slice(sliceStart, sliceStart + 300).join('').trim();
        }
        return sentence;
    };

    const handleSelection = async () => {
        const sel = window.getSelection();
        if (!sel || sel.isCollapsed || !sel.rangeCount) return;
        const anchorEl = sel.anchorNode?.nodeType === 3 ? sel.anchorNode.parentElement : sel.anchorNode;
        if (!(anchorEl instanceof Element) || !container.contains(anchorEl)) return;
        const para = anchorEl.closest('p');
        if (!para || !container.contains(para)) return;

        const range = sel.getRangeAt(0).cloneRange();
        const pRange = document.createRange();
        pRange.selectNodeContents(para);
        if (range.compareBoundaryPoints(Range.START_TO_START, pRange) < 0) range.setStart(pRange.startContainer, pRange.startOffset);
        if (range.compareBoundaryPoints(Range.END_TO_END, pRange) > 0) range.setEnd(pRange.endContainer, pRange.endOffset);

        const text = range.toString().normalize('NFC').replace(/\s+/g, ' ').trim();
        if (!text) return;
        const rect = range.getBoundingClientRect();
        if (!rect.width && !rect.height) return;

        const key = `${text}|${Math.round(rect.left)}|${Math.round(rect.top)}`;
        if (key === lastKey && !pop.hidden) return;
        lastKey = key;
        activeRect = rect;
        openScrollY = window.scrollY;
        titleEl.textContent = text;
        controller?.abort(); // the answer to the last selection must not land under this title

        if ([...text].length > 400) {
            showNote(msg('too_long', 'Chọn đoạn ngắn hơn (tối đa 400 ký tự).'));
            return;
        }

        const sentence = extractSentence(para, range, text);
        showLoading();
        position(rect);

        controller = new AbortController();
        try {
            const res = await fetch(lookupUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: JSON.stringify({ text, context: sentence }),
                signal: controller.signal,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                showNote(data.message || msg('error', 'Chưa tra được lúc này, thử lại sau ít phút.'), true);
                return;
            }
            if (data.mode === 'translate') {
                await translateInBrowser(text, data.source, data.target, controller.signal);
                return;
            }
            renderResult(data, sentence);
        } catch (err) {
            if (err?.name === 'AbortError') return;
            showNote(msg('error', 'Chưa tra được lúc này, thử lại sau ít phút.'), true);
        }
    };

    const scheduleCheck = (delay) => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(handleSelection, delay);
    };

    container.addEventListener('mouseup', () => scheduleCheck(10));
    container.addEventListener('touchend', () => scheduleCheck(120), { passive: true });
    document.addEventListener('selectionchange', () => scheduleCheck(280));
    closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !pop.hidden) close(); });
    document.addEventListener('pointerdown', (e) => { if (!pop.hidden && !pop.contains(e.target)) close(); });
    window.addEventListener('scroll', () => {
        if (!pop.hidden && Math.abs(window.scrollY - openScrollY) > 200) close();
    }, { passive: true });
}
