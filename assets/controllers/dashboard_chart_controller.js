import { Controller } from '@hotwired/stimulus';
import Highcharts from 'highcharts';

/*
 * Income vs. spending columns of the Overview. Colours come from the 12-bit rainbow
 * (income #4d8, spending #36b), text and grid from the Graphite tokens, so the chart
 * follows the theme; it is redrawn when the theme changes.
 */
export default class extends Controller {
    static values = {
        months: Array,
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
        const months = this.monthsValue;
        const euro = (value) => `${Highcharts.numberFormat(value, 0, ',', '.')} €`;
        const font = { fontFamily: 'Inter, sans-serif', fontSize: '11px', color: token('muted') };

        this.chart = Highcharts.chart(this.element, {
            chart: { type: 'column', backgroundColor: 'transparent', spacing: [8, 0, 0, 0], style: { fontFamily: 'Inter, sans-serif' } },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            accessibility: { enabled: false },
            xAxis: {
                categories: months.map((m) => m.label),
                lineColor: token('border'),
                tickLength: 0,
                labels: { style: font },
                plotBands: [{ from: months.length - 1.5, to: months.length - 0.5, color: 'rgba(76,141,255,0.10)' }],
            },
            yAxis: {
                title: { text: null },
                gridLineColor: token('grid'),
                gridLineDashStyle: 'Dash',
                labels: { style: font, formatter() { return Highcharts.numberFormat(this.value, 0, ',', '.'); } },
            },
            tooltip: {
                shared: true,
                backgroundColor: token('surface-2'),
                borderColor: token('border-strong'),
                style: { color: token('text'), fontSize: '12px' },
                formatter() {
                    const month = months[this.points[0].point.index];
                    const net = month.income - month.spending;
                    return `<b>${month.title}</b><br>Income ${euro(month.income)}<br>Spending ${euro(month.spending)}<br>Saved ${euro(net)}`;
                },
            },
            plotOptions: {
                column: { borderWidth: 0, borderRadius: 2, groupPadding: 0.18, pointPadding: 0.04 },
            },
            series: [
                { name: 'Income', color: '#44dd88', data: months.map((m) => m.income) },
                { name: 'Spending', color: '#3366bb', data: months.map((m) => m.spending) },
            ],
        });
    }
}
