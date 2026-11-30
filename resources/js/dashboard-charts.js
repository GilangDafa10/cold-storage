import './report-feedback';
import './report-tooltips';
import './report-headers';
import './gate-monitor';
import './document-preview';
import './quick-outbound-pick';
import './home-refresh';
// Native Filament Chart.js plugin; no separate chart runtime.
const plugin = {
    id: 'kentCageSummary',
    beforeInit(chart, _args, options) {
        if (!options?.enabled || !chart.canvas.closest('.wms-report-overview')) return;
        if (chart.canvas.parentElement.classList.contains('kent-cage-canvas')) return;

        // Chart.js measures its parent, so give the donut its own square render area.
        const frame = document.createElement('div');
        frame.className = 'kent-cage-canvas';
        chart.canvas.before(frame);
        frame.appendChild(chart.canvas);
    },
    afterUpdate(chart, _args, options) {
        if (!options?.enabled || !options.htmlLegend || chart.config.type !== 'doughnut') return;
        const frame = chart.canvas.parentElement;
        const parent = frame?.classList.contains('kent-cage-canvas') ? frame.parentElement : frame;
        parent?.classList.add('kent-cage-chart');
        if (!parent) return;
        if (!chart.$kentLegend) {
            const legend = document.createElement('div');
            legend.className = 'kent-cage-legend';
            legend.setAttribute('role', 'group');
            legend.setAttribute('aria-label', 'Sorot status cage');
            parent.appendChild(legend);
            chart.$kentLegend = legend;
        }
        const legend = chart.$kentLegend;
        if (legend.parentElement !== parent) parent.appendChild(legend);
        const values = chart.data.datasets[0]?.data ?? [];
        chart.data.labels.forEach((label, index) => {
            let button = legend.children[index];
            if (!button) {
                button = document.createElement('button');
                button.type = 'button';
                button.append(document.createElement('span'), document.createElement('span'), document.createElement('strong'));
                button.children[0].className = 'kent-cage-dot';
                button.children[0].setAttribute('aria-hidden', 'true');
                button.addEventListener('click', () => {
                    chart.$kentFocusedIndex = chart.$kentFocusedIndex === index ? null : index;
                    chart.setActiveElements(chart.$kentFocusedIndex === null ? [] : [{ datasetIndex: 0, index: chart.$kentFocusedIndex }]);
                    chart.update('none');
                });
                legend.appendChild(button);
            }
            button.children[0].style.backgroundColor = chart.data.datasets[0].backgroundColor[index];
            button.children[1].textContent = label;
            button.children[2].textContent = Number(values[index]).toLocaleString('id-ID');
            button.setAttribute('aria-label', `${label}: ${values[index]} cage`);
            button.setAttribute('aria-pressed', String(chart.$kentFocusedIndex === index));
        });
        while (legend.children.length > chart.data.labels.length) legend.lastChild.remove();
    },
    afterDestroy(chart) {
        chart.$kentLegend?.remove();
        chart.$kentTooltip?.remove();
        delete chart.$kentLegend;
    },
    afterDraw(chart, _args, options) {
        if (!options?.enabled || chart.config.type !== 'doughnut' || !chart.chartArea) return;
        const values = chart.data.datasets[0]?.data ?? [];
        const selected = chart.$kentFocusedIndex;
        const focused = Number.isInteger(selected) && selected >= 0 && selected < values.length;
        const value = focused ? values[selected] : values.reduce((sum, number) => sum + Number(number), 0);
        const label = focused ? chart.data.labels[selected] : 'cage aktif';
        const { left, right, top, bottom } = chart.chartArea;
        const x = (left + right) / 2, y = (top + bottom) / 2;
        const context = chart.ctx;
        const color = getComputedStyle(document.documentElement).getPropertyValue('--wms-ink').trim();
        context.save();
        context.fillStyle = color || chart.options.color;
        context.textAlign = 'center';
        context.textBaseline = 'middle';
        context.font = '500 32px Outfit, sans-serif';
        context.fillText(Number(value).toLocaleString('id-ID'), x, y - 10);
        context.font = '400 12px Inter, sans-serif';
        const words = String(label).split(' ');
        let first = '', second = '';
        for (const word of words) {
            if (context.measureText(`${first} ${word}`.trim()).width <= 116 && !second) first = `${first} ${word}`.trim();
            else second = `${second} ${word}`.trim();
        }
        context.fillText(first, x, y + 16);
        if (second) context.fillText(second, x, y + 32);
        context.restore();
    },
};

window.filamentChartJsPlugins ??= [];
if (!window.filamentChartJsPlugins.some((registered) => registered.id === plugin.id)) {
    window.filamentChartJsPlugins.push(plugin);
}


// Keep tooltip content as text nodes; chart labels never become HTML.
window.kentDashboardTooltip = ({ chart, tooltip }) => {
    if (!chart.$kentTooltip) {
        const element = document.createElement('div');
        element.className = 'kent-dashboard-tooltip';
        element.setAttribute('role', 'tooltip');
        element.setAttribute('aria-hidden', 'true');
        chart.canvas.parentElement.appendChild(element);
        chart.$kentTooltip = element;
    }
    const element = chart.$kentTooltip;
    if (!tooltip.opacity) {
        element.dataset.visible = 'false';
        element.setAttribute('aria-hidden', 'true');
        return;
    }
    const source = chart.data.datasets.find(dataset => dataset.putawayWaiting);
    const contentKey = JSON.stringify([tooltip.title, tooltip.dataPoints?.map(point => [point.dataset.label, point.dataIndex, point.parsed.y]), source?.putawayWaiting, source?.putawayPlaced]);
    if (element.$contentKey !== contentKey) {
        element.$contentKey = contentKey;
        element.replaceChildren();
        const title = document.createElement('strong');
        title.className = 'kent-dashboard-tooltip-date';
        title.textContent = (tooltip.title ?? []).join(' · ');
        element.appendChild(title);
        const rows = document.createElement('div');
        rows.className = 'kent-dashboard-tooltip-rows';
        element.appendChild(rows);
        const addRow = (parent, label, value, color) => {
            const row = document.createElement('div');
            row.className = 'kent-dashboard-tooltip-row';
            const marker = document.createElement('span');
            marker.className = 'kent-dashboard-tooltip-dot';
            marker.setAttribute('aria-hidden', 'true');
            marker.style.backgroundColor = color;
            const name = document.createElement('span');
            name.textContent = label;
            const amount = document.createElement('strong');
            amount.textContent = value;
            row.append(marker, name, amount);
            parent.appendChild(row);
        };
        for (const point of tooltip.dataPoints ?? []) {
            const dataset = point.dataset;
            const color = dataset.borderColor ?? dataset.backgroundColor;
            const unit = dataset.unit ?? 'kg';
            const amount = Number(point.parsed.y).toLocaleString('id-ID', { minimumFractionDigits: unit === 'kg' ? 2 : 0, maximumFractionDigits: 2 });
            addRow(rows, dataset.label.replace(/\s*\(kg\)$/, ''), `${amount} ${unit}`, Array.isArray(color) ? color[point.dataIndex] : color);
        }
        const index = tooltip.dataPoints?.[0]?.dataIndex;
        if (source && Number.isInteger(index)) {
            const status = document.createElement('div');
            status.className = 'kent-dashboard-tooltip-status';
            const heading = document.createElement('span');
            heading.textContent = 'Status peletakan saat ini';
            status.appendChild(heading);
            addRow(status, 'Sudah diletakkan', `${Number(source.putawayPlaced[index]).toLocaleString('id-ID')} cage`, '#12653F');
            addRow(status, 'Masih menunggu', `${Number(source.putawayWaiting[index]).toLocaleString('id-ID')} cage`, '#E6A028');
            element.appendChild(status);
        }
    }
    const bounds = chart.canvas.getBoundingClientRect();
    const width = element.offsetWidth;
    const height = element.offsetHeight;
    const left = Math.max(8, Math.min(tooltip.caretX - width / 2, bounds.width - width - 8));
    const above = tooltip.caretY - height - 12;
    const top = Math.max(8, Math.min(above > 8 ? above : tooltip.caretY + 12, bounds.height - height - 8));
    if (!element.$positioned) element.style.transition = 'none';
    element.style.transform = `translate3d(${left}px, ${top}px, 0)`;
    if (!element.$positioned) {
        // Start at the first hovered point, then animate moves between points.
        void element.offsetWidth;
        element.style.transition = '';
        element.$positioned = true;
    }
    element.dataset.visible = 'true';
    element.setAttribute('aria-hidden', 'false');
};
