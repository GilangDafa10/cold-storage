// Short report headings use the normal size. Only headings that would wrap
// at that size use compact text, measured against the actual column width.
const selector = 'body.wms-reports-screen .fi-ta-table .fi-ta-header-cell-label';
const context = document.createElement('canvas').getContext('2d');
const cells = new Set();
let frame;

function schedule() {
    if (frame) return;
    frame = requestAnimationFrame(update);
}

const resize = new ResizeObserver(schedule);
function update() {
    frame = null;
    const activeCells = new Set();
    const changes = [...document.querySelectorAll(selector)].map(label => {
        const cell = label.closest('th');
        activeCells.add(cell);
        if (!cells.has(cell)) { cells.add(cell); resize.observe(cell); }
        const style = getComputedStyle(label);
        const wrapper = label.parentElement;
        const wrapperStyle = getComputedStyle(wrapper);
        const siblings = [...wrapper.children].filter(child => child !== label);
        const reserved = siblings.reduce((width, child) => width + child.getBoundingClientRect().width, 0)
            + siblings.length * (parseFloat(wrapperStyle.columnGap) || 0);
        const available = wrapper.clientWidth - reserved;
        if (!context || available <= 0) return [label, false];
        context.font = `${style.fontStyle} ${style.fontWeight} 14px ${style.fontFamily}`;
        const text = label.textContent.replace(/\s+/g, ' ').trim();
        const spacing = (parseFloat(style.letterSpacing) || 0) * Math.max(0, text.length - 1);
        return [label, context.measureText(text).width + spacing > available + 0.5];
    });
    // Apply after reading sizes so a font change does not trigger layout per label.
    changes.forEach(([label, compact]) => label.toggleAttribute('data-report-header-compact', compact));
    for (const cell of cells) {
        if (!activeCells.has(cell)) { resize.unobserve(cell); cells.delete(cell); }
    }
}

schedule();
document.fonts?.ready.then(schedule);
document.addEventListener('livewire:navigated', schedule);
const observer = new MutationObserver(mutations => {
    if (!document.body?.classList.contains('wms-reports-screen')) return;
    if (mutations.some(({ target, addedNodes, removedNodes }) => target.closest?.('thead')
        || [...addedNodes, ...removedNodes].some(node => node.matches?.('thead, .fi-ta-header-cell-label')
            || node.querySelector?.('.fi-ta-header-cell-label')))) schedule();
});
if (document.body) observer.observe(document.body, { childList: true, subtree: true, characterData: true });
