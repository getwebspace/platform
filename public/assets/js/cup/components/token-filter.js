/* Tokenized search field of the lists: chips "Criterion: value" plus free text, a dropdown to pick the criterion and its value.
   window.cupTokenFilter() returns the state and methods; it is mixed into
     - the "dataTable" component (client-side lists, fields come from the rows: components/datatable.js)
     - "serverFilter" (a GET form of the lists that filter on the server: src/Template/cup/filterbar.twig)
   The markup is src/Template/mixin/ui/token-filter.twig. A host defines onChange() (and may define typed() for live search).
   field: {name, label, type: 'select'|'date', options: [[value, label], ...], default: ''} */
window.cupTokenFilter = () => ({
    fields: [],
    tokens: [],     // [{name, value}]
    text: '',
    open: false,
    stage: 'field', // 'field': criteria, 'value': values of `pending`
    pending: null,
    index: 0,
    textName: '',
    labels: {search: 'Search', filterBy: 'Filter by', clear: 'Clear'},

    field(name) {
        return this.fields.find((f) => f.name === name);
    },

    chipLabel(token) {
        let field = this.field(token.name) || {label: token.name};

        return field.label;
    },

    chipValue(token) {
        let field = this.field(token.name);

        if (field && field.type === 'date') {
            let d = new Date(token.value);

            return isNaN(d) ? token.value : d.toLocaleDateString();
        }

        let option = field && (field.options || []).find((o) => String(o[0]) === String(token.value));

        return option ? option[1] : token.value;
    },

    // what the dropdown lists now
    items() {
        let q = this.text.trim().toLowerCase(), list = [];

        if (this.stage === 'value' && this.pending) {
            if (this.pending.type === 'date') {
                return [];
            }

            return (this.pending.options || []).filter((o) => !q || String(o[1]).toLowerCase().includes(q)).map((o) => ({kind: 'value', field: this.pending, value: o[0], label: o[1]}));
        }

        if (q) {
            list.push({kind: 'text', label: this.labels.search + ': «' + this.text.trim() + '»'});
        }

        for (let f of this.fields) {
            if (!q || f.label.toLowerCase().includes(q)) {
                list.push({kind: 'field', field: f, label: f.label});
            }
        }

        // a typed value finds its criterion: "act" -> Status: Active
        if (q) {
            let seen = 0;
            for (let f of this.fields.filter((f) => f.type === 'select')) {
                for (let o of f.options || []) {
                    if (seen < 8 && String(o[1]).toLowerCase().includes(q)) {
                        list.push({kind: 'value', field: f, value: o[0], label: o[1], sub: f.label});
                        seen++;
                    }
                }
            }
        }

        return list;
    },

    choose(item) {
        if (!item) {
            return;
        }

        if (item.kind === 'text') {
            this.open = false;
            this.changed();
        } else if (item.kind === 'field') {
            this.pending = item.field;
            this.stage = 'value';
            this.text = '';
            this.index = 0;
            this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
        } else {
            this.add(item.field, item.value);
        }
    },

    add(field, value) {
        this.tokens = this.tokens.filter((t) => t.name !== field.name);

        if (value !== '' && value !== null && String(value) !== String(field.default ?? '')) {
            this.tokens.push({name: field.name, value: String(value)});
        }

        this.text = '';
        this.stage = 'field';
        this.pending = null;
        this.index = 0;
        this.open = false;
        this.changed();
    },

    remove(token) {
        this.tokens = this.tokens.filter((t) => t !== token);
        this.changed();
    },

    clear() {
        this.tokens = [];
        this.text = '';
        this.stage = 'field';
        this.pending = null;
        this.changed();
    },

    move(delta) {
        let n = this.items().length;

        n && (this.index = (this.index + delta + n) % n);
    },

    enter() {
        let items = this.items();

        if (this.stage === 'value' && this.pending && this.pending.type === 'date') {
            return;
        }

        // Enter on plain text without a highlighted suggestion applies the text
        items.length ? this.choose(items[this.index]) : (this.open = false, this.changed());
    },

    // Backspace in an empty box: cancel the half-made chip, then take the last one off
    back() {
        if (this.text !== '') {
            return;
        }

        if (this.pending) {
            this.pending = null;
            this.stage = 'field';
        } else if (this.tokens.length) {
            this.remove(this.tokens[this.tokens.length - 1]);
        }
    },

    input() {
        this.open = true;
        this.index = 0;
        this.typed && this.typed();
    },

    changed() {
        this.onChange && this.onChange();
    },

    // saved filters of this page, kept in the browser: [{name, tokens, text}]
    views: [],
    viewsOpen: false,

    viewsKey() {
        return 'cup-filters:' + location.pathname;
    },

    loadViews() {
        try { this.views = JSON.parse(localStorage.getItem(this.viewsKey()) || '[]'); } catch (e) { this.views = []; }
    },

    storeViews() {
        try { localStorage.setItem(this.viewsKey(), JSON.stringify(this.views)); } catch (e) {}
    },

    saveView() {
        if (!this.tokens.length && !this.text.trim()) {
            return;
        }

        let name = prompt(this.labels.saveAs || 'Name', this.tokens.map((t) => this.chipValue(t)).concat(this.text.trim() || []).join(' · '));

        if (name) {
            this.views = this.views.filter((v) => v.name !== name).concat({name, tokens: JSON.parse(JSON.stringify(this.tokens)), text: this.text});
            this.storeViews();
        }
    },

    applyView(view) {
        this.tokens = JSON.parse(JSON.stringify(view.tokens));
        this.text = view.text || '';
        this.viewsOpen = false;
        this.changed();
        this.typed && this.typed();
    },

    dropView(view) {
        this.views = this.views.filter((v) => v !== view);
        this.storeViews();
    },
});

document.addEventListener('alpine:init', () => {
    // GET form of a list that filters on the server: tokens and text become the query string
    Alpine.data('serverFilter', (config) => ({
        ...cupTokenFilter(),

        init() {
            this.fields = config.fields;
            this.tokens = config.tokens;
            this.text = config.text || '';
            this.textName = config.textName || '';
            this.labels = config.labels || this.labels;
            this.loadViews();

            // the form is kept in a closure: $root is not reachable from a callback that runs later
            let form = this.$root;
            this.submit = () => form.requestSubmit();
        },

        // the text goes with the form on Enter, or (a list that is paged on the server) while it is typed;
        // an own method, so a parent component's typed() is not reached
        typed() {
            if (config.live) {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.submit(), 350);
            }
        },

        onChange() {
            this.$nextTick(() => this.submit());
        },
    }));
});
