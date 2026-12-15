import { Controller } from '@hotwired/stimulus';
import Highcharts from 'highcharts';

/*
 * Value or price over time (Depot and position pages). Line in the accent colour with a soft area,
 * text and grid from the Graphite tokens; redrawn when the theme changes.
 * Optional: markers (buys/sells as points), line (e.g. Ø cost as a dashed level), unit (default €).
 */
export default class extends Controller {
    static values = {
        points: Array,
        markers: { type: Array, default: [] },
        line: { type: Number, default: 0 },
        lineLabel: { type: String, default: '' },
        unit: { type: String, default: '€' },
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
        const unit = this.unitValue;
        const euro = (value) => `${Highcharts.numberFormat(value, 2, ',', '.')} ${unit}`;
        const markerColors = { buy: '#44dd88', sell: '#ee9944' };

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
                plotLines: this.lineValue ? [{
                    value: this.lineValue, color: token('muted'), dashStyle: 'Dash', width: 1, zIndex: 3,
                    label: { text: this.lineLabelValue, align: 'right', x: -4, style: font },
                }] : [],
            },
            tooltip: {
                backgroundColor: token('surface-2'),
                borderColor: token('border-strong'),
                style: { color: token('text'), fontSize: '12px' },
                formatter() {
                    const label = this.point.label ? `<br>${this.point.label}` : '';
                    return `<b>${Highcharts.dateFormat('%d.%m.%Y', this.x)}</b><br>${euro(this.y)}${label}`;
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
                name: 'Value',
                color: token('accent'),
                data: this.pointsValue.map((p) => [Date.parse(p.date), p.value]),
            }, {
                type: 'scatter',
                name: 'Bookings',
                zIndex: 5,
                data: this.markersValue.map((m) => ({
                    x: Date.parse(m.date), y: m.value, label: m.label,
                    marker: { symbol: m.type === 'sell' ? 'triangle-down' : 'triangle', radius: 6, fillColor: markerColors[m.type] ?? token('accent'), lineColor: token('surface'), lineWidth: 1 },
                })),
            }],
        });
    }
}
