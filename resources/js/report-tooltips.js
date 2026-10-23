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
const observer = new MutationObserver(() => { if (active && (!active.isConnected || active.dataset.reportTooltipTitle !== tooltip.firstChild?.textContent || active.dataset.reportTooltipValue !== tooltip.lastChild?.textContent)) hide(); });
if (document.body) observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-report-tooltip-title', 'data-report-tooltip-value'] });
