import roomColors from '../data/warehouse-room-colors.json' with { type: 'json' };

export { roomColors };

export function locationCodeParts(code) {
    const text = String(code ?? '').trim() === '' ? '-' : String(code);
    const parts = /^(\d+)-(\d+)-(\d+)$/.exec(text);
    return parts ? [
        { text: parts[1], color: roomColors[Number(parts[1])]?.[1] || '#006fe6', part: 'room' },
        { text: '-', color: '#607674' },
        { text: parts[2], color: '#dc2626', part: 'row' },
        { text: '-', color: '#607674' },
        { text: parts[3], color: '#111111', part: 'column' },
    ] : [{ text, color: '#203735' }];
}

// DOM nodes keep location data as text, including legacy or untrusted codes.
export function locationCodeNode(code, svg = false) {
    const namespace = 'http://www.w3.org/2000/svg';
    const root = svg ? document.createElementNS(namespace, 'tspan') : document.createElement('span');
    if (code == null || String(code).trim() === '') {
        root.setAttribute('class', 'wms-empty-value wms-location-empty');
        root.setAttribute('role', 'img');
        root.setAttribute('aria-label', 'Tidak ada data');
        root.textContent = '-';
        return root;
    }
    root.setAttribute('class', 'wms-location-code');
    root.setAttribute('data-location-code', code);
    root.style.fontWeight = '700';
    root.style.whiteSpace = 'nowrap';
    for (const { text, color, part } of locationCodeParts(code)) {
        const child = svg ? document.createElementNS(namespace, 'tspan') : document.createElement('span');
        child.textContent = text;
        child.style.color = color;
        if (svg) child.setAttribute('fill', color);
        if (part) child.setAttribute('class', `wms-location-${part}`);
        root.append(child);
    }
    return root;
}
