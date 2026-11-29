/* Alpine component "entitySearch": a search box over the REST API of the panel, `/cup/api/v1/<entity>?search=`.
     x-data="entitySearch('/cup/api/v1/catalog/product', {label: 'title', sub: 'price'})"
   `query` is the input (x-model), `results` the list of {label, sub, data}, pick(result) fires the event
   `entity-picked` (detail: the raw record) and clears the box. Keys may be paths: 'name.full'. */
document.addEventListener('alpine:init', () => {
    const get = (object, path) => String(path || '').split('.').reduce((value, key) => (value == null ? value : value[key]), object);

    Alpine.data('entitySearch', (url, fields = {}) => ({
        query: '',
        results: [],
        open: false,
        loading: false,
        timer: null,

        init() {
            this.$watch('query', () => {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.search(), 300);
            });
        },

        async search() {
            let query = this.query.trim();

            // a value put into the box by the page (an order of a known client) is not a search: the list opens only while the box is used
            if (!this.$root.contains(document.activeElement)) {
                return;
            }

            if (!query) {
                this.results = [];
                return;
            }

            this.loading = true;
            try {
                let res = await (await fetch(url + '?search=' + encodeURIComponent(query), {credentials: 'same-origin'})).json();
                this.results = res.status === 200 ? res.data.map((data) => ({
                    label: get(data, fields.label || 'title') || '—',
                    sub: [].concat(fields.sub || []).map((key) => get(data, key)).filter(Boolean).join(' · '),
                    data,
                })) : [];
                this.open = true;
            } catch (e) {
                this.results = [];
            }
            this.loading = false;
        },

        pick(result) {
            this.$dispatch('entity-picked', result.data);
            this.query = '';
            this.results = [];
            this.open = false;
        },
    }));
});
