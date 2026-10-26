// Delegation survives Livewire renders; labels are rendered as text, never HTML.
let tooltip;
let active;
function hide() {
    if (active) active.removeAttribute('aria-describedby');
    active = null;
    if (tooltip) tooltip.hidden = true;
}
function show(target, event) {
    if (!tooltip) {
        tooltip = document.createElement('div');
        tooltip.id = 'wms-report-tooltip';
        tooltip.className = 'wms-report-tooltip';
        tooltip.setAttribute('role', 'tooltip');
        document.body.append(tooltip);
    }
    if (active !== target) active?.removeAttribute('aria-describedby');
    active = target;
    tooltip.replaceChildren();
    const title = document.createElement('strong');
    title.textContent = target.dataset.reportTooltipTitle;
    const value = document.createElement('span');
    value.textContent = target.dataset.reportTooltipValue;
    tooltip.append(title, value);
    tooltip.hidden = false;
    target.setAttribute('aria-describedby', tooltip.id);
    const bounds = target.getBoundingClientRect();
    const x = Number.isFinite(event?.clientX) ? event.clientX : bounds.x + bounds.width / 2;
    const y = Number.isFinite(event?.clientY) ? event.clientY : bounds.y;
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    tooltip.style.left = `${Math.max(8, Math.min(x - width / 2, window.innerWidth - width - 8))}px`;
    tooltip.style.top = `${Math.max(8, Math.min(y - height - 14 > 8 ? y - height - 14 : y + 18, window.innerHeight - height - 8))}px`;
}
const hit = event => event.target.closest?.('[data-report-tooltip-title]');
document.addEventListener('pointermove', event => { const target = hit(event); if (target) show(target, event); else if (event.pointerType !== 'touch') hide(); });
document.addEventListener('pointerout', event => { if (hit(event) && !event.relatedTarget?.closest?.('[data-report-tooltip-title]')) hide(); });
document.addEventListener('focusin', event => { const target = hit(event); if (target) show(target); });
document.addEventListener('focusout', hide);
document.addEventListener('click', event => { const target = hit(event); if (target) show(target, event); else hide(); });
document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
document.addEventListener('scroll', hide, true);
document.addEventListener('livewire:navigating', hide);
window.addEventListener('resize', hide);
// Use the card width for the SVG coordinates so chart labels keep their size.
const observedCharts = new WeakSet();
const chartResize = new ResizeObserver(entries => entries.forEach(({target}) => layoutChart(target)));
function layoutChart(svg) {
    const width = svg.getBoundingClientRect().width;
    if (!width) return;
    const axes = [...svg.querySelectorAll('[data-report-axis]')];
    const left = Math.max(24, ...axes.map(label => label.getComputedTextLength() + 10));
    const right = Math.max(left + 1, width - 6);
    const points = [...svg.querySelectorAll('.wms-report-point')];
    const x = index => left + index / Math.max(1, points.length - 1) * (right - left);
    const box = `0 0 ${width} 135`;
    if (svg.getAttribute('viewBox') !== box) svg.setAttribute('viewBox', box);
    axes.forEach(label => label.setAttribute('x', left - 8));
    svg.querySelectorAll('.wms-report-chart-grid').forEach(line => { line.setAttribute('x1', left); line.setAttribute('x2', right); });
    points.forEach((point, index) => point.setAttribute('cx', x(index)));
    const path = values => values.map((value, index) => `${index ? 'L' : 'M'}${x(index)},${value}`).join(' ');
    svg.querySelector('.wms-report-line-primary').setAttribute('d', path(points.map(point => point.getAttribute('cy'))));
    const secondary = svg.querySelector('.wms-report-line-secondary');
    if (secondary) secondary.setAttribute('d', path(JSON.parse(secondary.dataset.reportSecondaryY)));
    svg.querySelectorAll('[data-report-index]').forEach(label => label.setAttribute('x', x(Number(label.dataset.reportIndex))));
    svg.querySelectorAll('.wms-report-chart-hit').forEach((hit, index) => {
        const start = index ? (x(index - 1) + x(index)) / 2 : left;
        const end = index < points.length - 1 ? (x(index) + x(index + 1)) / 2 : right;
        hit.setAttribute('x', start); hit.setAttribute('width', end - start);
    });
}
let chartFrame;
function refreshCharts() {
    if (chartFrame) return;
    chartFrame = requestAnimationFrame(() => {
        chartFrame = null;
        document.querySelectorAll('.wms-report-line').forEach(svg => {
            if (!observedCharts.has(svg)) { observedCharts.add(svg); chartResize.observe(svg); }
            layoutChart(svg);
        });
    });
}
refreshCharts();
document.fonts?.ready.then(refreshCharts);
document.addEventListener('livewire:navigated', refreshCharts);
const observer = new MutationObserver(mutations => {
    if (mutations.some(({target, addedNodes}) => target.closest?.('.wms-report-analytics') || [...addedNodes].some(node => node.matches?.('.wms-report-line') || node.querySelector?.('.wms-report-line')))) refreshCharts();
 if (active && (!active.isConnected || active.dataset.reportTooltipTitle !== tooltip.firstChild?.textContent || active.dataset.reportTooltipValue !== tooltip.lastChild?.textContent)) hide(); });
if (document.body) observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-report-tooltip-title', 'data-report-tooltip-value', 'cy', 'data-report-secondary-y', 'viewBox'] });
