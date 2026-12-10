import { Controller } from '@hotwired/stimulus';
import Highcharts from 'highcharts';

/*
 * Depot value per fetch day (Depot page). Line in the accent colour with a soft area,
 * text and grid from the Graphite tokens; redrawn when the theme changes.
 */
export default class extends Controller {
    static values = {
        points: Array,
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

        const raw = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--mm-${name}`).trim();
        const token = (name) => `rgb(${raw(name)})`;
        const font = { fontFamily: 'Inter, sans-serif', fontSize: '11px', color: token('muted') };
        const euro = (value) => `${Highcharts.numberFormat(value, 2, ',', '.')} €`;

        this.chart = Highcharts.chart(this.element, {
            chart: { type: 'area', backgroundColor: 'transparent', spacing: [8, 0, 0, 0], style: { fontFamily: 'Inter, sans-serif' } },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            accessibility: { enabled: false },
            xAxis: {
                type: 'datetime',
                lineColor: token('border'),
                tickLength: 0,
                labels: { style: font, format: '{value:%d.%m.}' },
            },
            yAxis: {
                title: { text: null },
                gridLineColor: token('grid'),
                gridLineDashStyle: 'Dash',
                labels: { style: font, formatter() { return Highcharts.numberFormat(this.value, 0, ',', '.'); } },
            },
            tooltip: {
                backgroundColor: token('surface-2'),
                borderColor: token('border-strong'),
                style: { color: token('text'), fontSize: '12px' },
                formatter() {
                    return `<b>${Highcharts.dateFormat('%d.%m.%Y', this.x)}</b><br>${euro(this.y)}`;
                },
            },
            plotOptions: {
                area: {
                    lineWidth: 2,
                    threshold: null,
                    marker: { enabled: this.pointsValue.length < 40, radius: 3 },
                    fillColor: `rgb(${raw('accent')} / 0.15)`,
                },
            },
            series: [{
                name: 'Depot value',
                color: token('accent'),
                data: this.pointsValue.map((p) => [Date.parse(p.date), p.value]),
            }],
        });
    }
}
