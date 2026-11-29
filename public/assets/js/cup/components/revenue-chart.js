/* Alpine component "revenueChart": revenue and average check as lines (left axis), orders as bars (right axis).
   data: [{date, sum, average_check, order_count}], names: {revenue, check, orders}. Chart.js 4 (core/chart.min.js). */
document.addEventListener('alpine:init', () => {
    Alpine.data('revenueChart', (data, names) => ({
        // not in the component's state: Alpine would wrap the chart in a reactive proxy, and Chart.js
        // then fails to destroy it (the canvas stays "in use" and the chart never comes back)
        init() {
            let chart = null;

            if (!window.Chart || !data.length) {
                return;
            }

            // the colours come from the theme, so the chart follows the light/dark switch.
            // Canvas colours are made plain rgb() through a pixel: oklch()/color-mix() are not understood by every
            // browser's canvas, and a colour it rejects used to leave the lines and labels invisible after a switch.
            const px = document.createElement('canvas');
            px.width = px.height = 1;
            const pctx = px.getContext('2d', {willReadFrequently: true});
            const css = (name, fallback, alpha = 1) => {
                let value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();

                pctx.clearRect(0, 0, 1, 1);
                pctx.fillStyle = '#010203';
                pctx.fillStyle = value;
                pctx.fillRect(0, 0, 1, 1);
                let [r, g, b, a] = pctx.getImageData(0, 0, 1, 1).data;

                if (r === 1 && g === 2 && b === 3 && a === 255) {
                    [r, g, b, a] = [...fallback, 255];
                }

                return 'rgba(' + r + ',' + g + ',' + b + ',' + (a / 255 * alpha).toFixed(3) + ')';
            };
            const dark = () => document.documentElement.classList.contains('dark');
            const build = () => {
                chart && chart.destroy();
                // a chart of an earlier build that was not cleaned up
                let old = Chart.getChart(this.$refs.canvas);
                old && old.destroy();

                const primary = css('--primary', dark() ? [59, 130, 246] : [37, 99, 235]),
                    warning = css('--warning', [245, 158, 11]),
                    muted = css('--muted-foreground', dark() ? [161, 161, 170] : [113, 113, 122]),
                    grid = css('--border', dark() ? [63, 63, 70] : [228, 228, 231]),
                    bars = css('--primary', dark() ? [59, 130, 246] : [37, 99, 235], 0.25);
                const axis = {ticks: {color: muted}, grid: {color: grid}, border: {display: false}};

                chart = new Chart(this.$refs.canvas, {
                    type: 'line',
                    data: {
                        labels: data.map((i) => i.date),
                        datasets: [
                            {label: names.revenue, data: data.map((i) => i.sum), borderColor: primary, backgroundColor: 'transparent', borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, tension: 0.35, yAxisID: 'y'},
                            {label: names.check, data: data.map((i) => i.average_check), borderColor: warning, backgroundColor: 'transparent', borderWidth: 2, borderDash: [4, 4], pointRadius: 0, pointHoverRadius: 4, tension: 0.35, yAxisID: 'y'},
                            {label: names.orders, data: data.map((i) => i.order_count), type: 'bar', backgroundColor: bars, borderRadius: 4, yAxisID: 'y2'},
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {intersect: false, mode: 'index'},
                        plugins: {legend: {position: 'bottom', labels: {usePointStyle: true, color: muted, boxWidth: 8}}},
                        scales: {x: {...axis, grid: {display: false}}, y: {...axis, position: 'left', beginAtZero: true, suggestedMax: 1}, y2: {...axis, position: 'right', beginAtZero: true, suggestedMax: 1, grid: {display: false}, ticks: {color: muted, precision: 0}}},
                    },
                });
            };

            build();
            // the period switch of the dashboard (components/dashboard.js) hands over a new slice
            window.addEventListener('dash-change', (e) => { data = e.detail; try { build(); } catch (err) { console.error(err); } });
            // a theme switch rebuilds it
            // (once, after the new variables are in effect)
            let wait = null;
            new MutationObserver(() => {
                cancelAnimationFrame(wait);
                wait = requestAnimationFrame(() => requestAnimationFrame(build));
            }).observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
        },
    }));
});
