const SVG_NS = 'http://www.w3.org/2000/svg';

function isSafeStoryUrl(url) {
    if (typeof url !== 'string' || url === '') return false;
    if (url.startsWith('/') && !url.startsWith('//') && !url.startsWith('/\\')) return true;
    try {
        const parsed = new URL(url, window.location.origin);
        return (parsed.protocol === 'http:' || parsed.protocol === 'https:')
            && parsed.origin === window.location.origin;
    } catch {
        return false;
    }
}

function truncateLabel(text, maxChars) {
    const clean = String(text ?? '').trim().replace(/\s+/g, ' ');
    if (clean.length <= maxChars) return clean;
    return `${clean.slice(0, Math.max(1, maxChars - 1)).trimEnd()}…`;
}

function svgEl(tag, attrs = {}) {
    const el = document.createElementNS(SVG_NS, tag);
    for (const [key, value] of Object.entries(attrs)) {
        el.setAttribute(key, String(value));
    }
    return el;
}

function nodeAngles(count) {
    if (count === 1) return [0];
    if (count === 2) return [Math.PI, 0];
    if (count === 3) return [-Math.PI / 2, Math.PI / 6, (5 * Math.PI) / 6];
    if (count === 4) return [-Math.PI * 0.75, -Math.PI * 0.25, Math.PI * 0.25, Math.PI * 0.75];
    return Array.from({ length: count }, (_, i) => (i * 2 * Math.PI) / count - Math.PI / 2);
}

function buildSvgDiagram(graph, itemsById, ariaLabel) {
    const nodes = Array.isArray(graph?.nodes) ? graph.nodes : [];
    const edges = Array.isArray(graph?.edges) ? graph.edges : [];
    const center = nodes.find((n) => n && n.current === true);
    const neighbors = nodes
        .filter((n) => n && n.current !== true && typeof n.id === 'string' && n.id !== '')
        .slice(0, 5);

    if (!center || !neighbors.length) return null;

    const width = 480;
    const height = 320;
    const cx = width / 2;
    const cy = height / 2;
    const rx = 152;
    const ry = 98;

    const svg = svgEl('svg', {
        viewBox: `0 0 ${width} ${height}`,
        class: 'vf-related__svg',
        role: 'group',
        'aria-label': ariaLabel,
    });

    const svgTitle = svgEl('title');
    svgTitle.textContent = ariaLabel;
    svg.append(svgTitle);

    const edgesLayer = svgEl('g', { class: 'vf-related__edges' });
    const nodesLayer = svgEl('g', { class: 'vf-related__nodes' });
    svg.append(edgesLayer, nodesLayer);

    const angles = nodeAngles(neighbors.length);
    const positions = new Map();
    neighbors.forEach((node, index) => {
        const angle = angles[index];
        positions.set(node.id, {
            x: Math.round((cx + rx * Math.cos(angle)) * 10) / 10,
            y: Math.round((cy + ry * Math.sin(angle)) * 10) / 10,
        });
    });

    const edgeByTarget = new Map();
    edges.forEach((edge) => {
        if (edge && typeof edge.target === 'string') {
            edgeByTarget.set(edge.target, edge);
        }
    });

    neighbors.forEach((node) => {
        const pos = positions.get(node.id);
        const edge = edgeByTarget.get(node.id);
        if (!pos) return;

        const weight = Number.isFinite(Number(edge?.weight)) ? Math.max(1, Number(edge.weight)) : 1;
        const strokeWidth = Math.min(3.2, 1.4 + weight * 0.35);
        const label = typeof edge?.label === 'string' && edge.label.trim() !== ''
            ? edge.label.trim()
            : `${weight} điểm chung`;

        const group = svgEl('g', {
            class: 'vf-related__edge',
            'data-related-id': node.id,
        });

        const line = svgEl('line', {
            x1: cx,
            y1: cy,
            x2: pos.x,
            y2: pos.y,
            class: 'vf-related__edge-line',
            'stroke-width': strokeWidth.toFixed(2),
        });
        group.append(line);

        const pillT = 0.57;
        const mx = cx + (pos.x - cx) * pillT;
        const my = cy + (pos.y - cy) * pillT;
        const pillWidth = Math.max(54, Math.min(112, label.length * 6.4 + 16));
        const pillHeight = 19;

        const pill = svgEl('rect', {
            x: (mx - pillWidth / 2).toFixed(1),
            y: (my - pillHeight / 2).toFixed(1),
            width: pillWidth.toFixed(1),
            height: pillHeight,
            rx: 9.5,
            class: 'vf-related__edge-pill',
        });

        const text = svgEl('text', {
            x: mx.toFixed(1),
            y: my.toFixed(1),
            'text-anchor': 'middle',
            'dominant-baseline': 'central',
            class: 'vf-related__edge-label',
        });
        text.textContent = label;

        group.append(pill, text);
        edgesLayer.append(group);
    });

    neighbors.forEach((node) => {
        const pos = positions.get(node.id);
        if (!pos) return;

        const item = itemsById.get(node.id);
        const safeUrl = isSafeStoryUrl(node.url) ? node.url : null;
        const nodeDescription = item?.reason
            ? `${String(node.title || '')} — ${item.reason}`
            : String(node.title || '');
        const wrapper = safeUrl
            ? svgEl('a', {
                href: safeUrl,
                class: 'vf-related__node',
                'data-related-id': node.id,
                'aria-label': nodeDescription,
            })
            : svgEl('g', {
                class: 'vf-related__node',
                'data-related-id': node.id,
            });

        const tooltip = svgEl('title');
        tooltip.textContent = nodeDescription;
        wrapper.append(tooltip);

        const ring = svgEl('circle', {
            cx: pos.x,
            cy: pos.y,
            r: 12,
            class: 'vf-related__node-circle',
        });
        const core = svgEl('circle', {
            cx: pos.x,
            cy: pos.y,
            r: 3.8,
            class: 'vf-related__node-dot',
        });

        const labelAbove = pos.y < cy - 55;
        const labelY = labelAbove ? pos.y - 20 : pos.y + 24;
        const clampedX = Math.max(76, Math.min(width - 76, pos.x));
        const labelEl = svgEl('text', {
            x: clampedX.toFixed(1),
            y: labelY.toFixed(1),
            'text-anchor': 'middle',
            class: 'vf-related__node-label',
        });
        labelEl.textContent = truncateLabel(node.title, 22);

        wrapper.append(ring, core, labelEl);
        nodesLayer.append(wrapper);
    });

    const centerGroup = svgEl('g', { class: 'vf-related__center' });
    const centerTooltip = svgEl('title');
    centerTooltip.textContent = String(center.title || '');
    centerGroup.append(centerTooltip);

    const halo = svgEl('circle', {
        cx,
        cy,
        r: 22,
        class: 'vf-related__center-halo',
    });
    const centerDot = svgEl('circle', {
        cx,
        cy,
        r: 14,
        class: 'vf-related__center-circle',
    });
    const centerInner = svgEl('circle', {
        cx,
        cy,
        r: 4.5,
        class: 'vf-related__center-core',
    });
    const centerText = svgEl('text', {
        x: cx,
        y: cy + 31,
        'text-anchor': 'middle',
        class: 'vf-related__center-label',
    });
    centerText.textContent = truncateLabel(center.title, 20);

    centerGroup.append(halo, centerDot, centerInner, centerText);
    nodesLayer.append(centerGroup);

    return svg;
}

export function initRelatedStories() {
    const section = document.getElementById('story-related');
    if (!section) return;

    const url = section.dataset.relatedUrl;
    const listEl = section.querySelector('[data-related-list]');
    const diagramEl = section.querySelector('[data-related-diagram]');
    if (!url || !listEl) return;

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);

    fetch(url, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal: controller.signal,
    })
        .then((res) => (res.ok ? res.json() : null))
        .then((data) => {
            if (!data || !Array.isArray(data.items) || data.items.length === 0) {
                return;
            }

            const validItems = data.items
                .filter((item) => item && typeof item.id === 'string' && typeof item.title === 'string' && isSafeStoryUrl(item.url))
                .slice(0, 5);

            if (validItems.length === 0) return;

            const itemsById = new Map(validItems.map((item) => [item.id, item]));
            const listNodes = validItems.map((item) => {
                const li = document.createElement('li');
                li.className = 'vf-related__item';
                li.dataset.relatedId = item.id;

                const link = document.createElement('a');
                link.className = 'vf-related__link';
                link.href = item.url;
                link.textContent = item.title;

                const reason = document.createElement('p');
                reason.className = 'vf-related__reason mb-0';
                reason.textContent = typeof item.reason === 'string' ? item.reason : '';

                li.append(link, reason);
                return li;
            });

            listEl.replaceChildren(...listNodes);

            if (diagramEl) {
                const svg = buildSvgDiagram(
                    data.graph,
                    itemsById,
                    diagramEl.dataset.diagramLabel || 'Sơ đồ câu chuyện liên quan',
                );
                if (svg) {
                    diagramEl.replaceChildren(svg);
                }
            }

            const setActive = (id) => {
                section.querySelectorAll('[data-related-id]').forEach((el) => {
                    el.classList.toggle('is-active', Boolean(id) && el.getAttribute('data-related-id') === id);
                });
            };

            section.querySelectorAll('[data-related-id]').forEach((el) => {
                const id = el.getAttribute('data-related-id');
                el.addEventListener('mouseenter', () => setActive(id));
                el.addEventListener('mouseleave', () => setActive(null));
                el.addEventListener('focusin', () => setActive(id));
                el.addEventListener('focusout', () => setActive(null));
            });

            section.hidden = false;
        })
        .catch(() => {
            // Graceful degradation: leave the section hidden without showing errors.
        })
        .finally(() => {
            clearTimeout(timeout);
        });
}
