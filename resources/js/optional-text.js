export function setOptionalText(element, value) {
    if (value == null || String(value).trim() === '') {
        const marker = document.createElement('span');
        marker.className = 'wms-empty-value';
        marker.setAttribute('role', 'img');
        marker.setAttribute('aria-label', 'Tidak ada data');
        marker.textContent = '-';
        element.replaceChildren(marker);
    } else {
        element.textContent = value;
    }

    return element;
}
