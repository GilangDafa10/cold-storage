// Native Filament Chart.js plugin; no separate chart runtime.
const plugin = {
    id: 'kentCageSummary',
    afterUpdate(chart, _args, options) {
        if (!options?.enabled || !options.htmlLegend || chart.config.type !== 'doughnut') return;
        const parent = chart.canvas.closest('.fi-section-content');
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
