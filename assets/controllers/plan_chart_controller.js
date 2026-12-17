import { Controller } from '@hotwired/stimulus';
import Highcharts from 'highcharts';

/*
 * Projected depot value (Goal & planning): one line per scenario, the goal as a dashed level and
 * the target year as a dotted line. The legend is in the template. Redrawn when the theme changes.
 */
export default class extends Controller {
    static values = {
        series: Array, // [{name, color, data: [[year, euros], …]}]
        goal: { type: Number, default: 0 },
        targetYear: Number,
    };

    connect() {
        this.render();
        this.observer = new MutationObserver(() => this.render());
        this.observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }

    disconnect() {
        this.observer?.disconnect();
        this.chart?.destroy();
    }

    render() {
        this.chart?.destroy();

        const token = (name) => `rgb(${getComputedStyle(document.documentElement).getPropertyValue(`--mm-${name}`).trim()})`;
        const font = { fontFamily: 'Inter, sans-serif', fontSize: '11px', color: token('muted') };
        const euro = (value) => `${Highcharts.numberFormat(value, 0, ',', '.')} €`;

        this.chart = Highcharts.chart(this.element, {
            chart: { type: 'line', backgroundColor: 'transparent', spacing: [8, 4, 0, 0], style: { fontFamily: 'Inter, sans-serif' } },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            accessibility: { enabled: false },
            xAxis: {
                allowDecimals: false,
                lineColor: token('border'),
                tickLength: 0,
                labels: { style: font, format: '{value}' },
                plotLines: [{
                    value: this.targetYearValue, color: token('muted'), dashStyle: 'Dot', width: 1, zIndex: 3,
                    label: { text: String(this.targetYearValue), rotation: 0, y: 10, style: font },
                }],
            },
            yAxis: {
                title: { text: null },
                min: 0,
                softMax: this.goalValue * 1.1,
                gridLineColor: token('grid'),
                gridLineDashStyle: 'Dash',
                labels: { style: font, formatter() { return Highcharts.numberFormat(this.value, 0, ',', '.'); } },
                plotLines: this.goalValue ? [{ value: this.goalValue, color: token('muted'), dashStyle: 'Dash', width: 1.5, zIndex: 3 }] : [],
            },
            tooltip: {
                shared: true,
                backgroundColor: token('surface-2'),
                borderColor: token('border-strong'),
                style: { color: token('text'), fontSize: '12px' },
                formatter() {
                    const rows = this.points.map((p) => `<span style="color:${p.color}">●</span> ${p.series.name}: <b>${euro(p.y)}</b>`);
                    return [`<b>${this.x}</b>`, ...rows.reverse()].join('<br>');
                },
            },
            plotOptions: { line: { lineWidth: 2, marker: { enabled: false, symbol: 'circle', radius: 4 } } },
            series: this.seriesValue,
        });
    }
}
