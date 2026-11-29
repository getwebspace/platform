/* Alpine component "dashPeriod": the period switch of the dashboard (7 / 30 / 90 days).
   daily: [{date, sum, order_count, average_check}] for the last 180 days; the tiles show the totals of the period and the change
   against the period before it, the chart gets the slice through the `dash-change` event (components/revenue-chart.js). */
document.addEventListener('alpine:init', () => {
    Alpine.data('dashPeriod', (daily) => ({
        period: 30,
        periods: [7, 30, 90],

        get slice() {
            return daily.slice(-this.period);
        },

        get previous() {
            return daily.slice(-this.period * 2, -this.period);
        },

        sum(list, key) {
            return list.reduce((total, row) => total + (row[key] || 0), 0);
        },

        get revenue() {
            return this.sum(this.slice, 'sum');
        },

        get orders() {
            return this.sum(this.slice, 'order_count');
        },

        get check() {
            return this.orders ? this.revenue / this.orders : 0;
        },

        // change against the previous period, in percent; null when there is nothing to compare with
        trend(key) {
            let now = this.sum(this.slice, key), before = this.sum(this.previous, key);

            return before ? Math.round((now - before) / before * 100) : null;
        },

        money(value) {
            return Math.round(value).toLocaleString(document.documentElement.lang || undefined);
        },

        set(days) {
            this.period = days;
            window.dispatchEvent(new CustomEvent('dash-change', {detail: this.slice}));
        },
    }));
});
