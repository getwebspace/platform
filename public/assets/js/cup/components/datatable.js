/* Alpine component "dataTable": search, sorting, select filters, paging and bulk delete over the rows
   already in the page (see src/Template/mixin/datatable.twig for the markup contract). */
document.addEventListener('alpine:init', () => {
    // a phone as bare digits without the country prefix: "+7 (925) 123-45-67", "89251234567" and "9251234567" match
    const phone = (value) => {
        let digits = value.replace(/\D/g, '');

        return digits.length === 11 && /^[78]/.test(digits) ? digits.slice(1) : digits;
    };

    const parseDate = (value) => {
        let m = value.trim().match(/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})(?:\s+(\d{1,2}):(\d{2}))?/);

        return m ? Date.UTC(m[3].length === 2 ? 2000 + +m[3] : +m[3], m[2] - 1, m[1], m[4] || 0, m[5] || 0) : 0;
    };

    const sortKey = (row, col, type) => {
        let cell = row.children[col], text = cell ? cell.innerText.trim() : '';

        if (type === 'num') {
            return parseFloat(text.replace(/\s/g, '').replace(',', '.').replace(/[^\d.\-]/g, '')) || 0;
        }

        return type === 'date' ? parseDate(text) : text.toLowerCase();
    };

    const collator = new Intl.Collator(undefined, {numeric: true});

    Alpine.data('dataTable', (config) => ({
        ...cupTokenFilter(),
        labels: config.labels,
        query: '',
        page: 1,
        sort: null, // {col, dir, type}
        active: {},
        filterDefs: [],
        rows: [],
        matched: [],
        selected: [],
        busy: false,
        hasExtra: false,

        init() {
            let body = this.$refs.body;
            this.hasExtra = !!this.$refs.extra && this.$refs.extra.children.length > 0;
            this.rows = [...body.querySelectorAll(':scope > tr')];

            // select filters: options are the values the rows carry in data-f-<name>
            for (let f of config.filters) {
                let values = [...new Set(this.rows.map((row) => row.dataset['f' + f.name.charAt(0).toUpperCase() + f.name.slice(1)]).filter((v) => v))].sort();
                if (values.length > 1) {
                    this.filterDefs.push({...f, values});
                    this.active[f.name] = '';
                    this.fields.push({name: f.name, label: f.label, type: 'select', options: values.map((v) => [v, v]), default: ''});
                }
            }

            // a row with an edit link opens it on click, links, buttons and selected text keep their own behaviour
            for (let row of this.rows) {
                let edit = row.querySelector('a[href$="/edit"]');
                if (edit) {
                    row.classList.add('cursor-pointer');
                    row.addEventListener('click', (e) => {
                        if (!e.target.closest('a, button, input, label, form, select, textarea') && !getSelection().toString()) {
                            location.href = edit.getAttribute('href');
                        }
                    });
                }
            }

            this.prepareHead();
            if (config.bulk) {
                this.prepareBulk();
            }

            this.loadViews();
            this.$watch('query', () => this.refresh());
            this.$watch('active', () => this.refresh());
            this.$watch('sort', () => this.refresh());
            this.$watch('page', () => this.render());
            this.refresh();
        },

        // the tokenized field: the text is the search, the chips are the select filters
        onChange() {
            this.query = this.text;
            for (let f of this.filterDefs) {
                let token = this.tokens.find((t) => t.name === f.name);
                this.active[f.name] = token ? token.value : '';
            }
        },

        typed() {
            this.query = this.text;
        },

        // sortable headers get a pointer and an arrow
        prepareHead() {
            let heads = [...this.$refs.head.querySelectorAll('th')];

            heads.forEach((th, col) => {
                if (!th.dataset.sort) {
                    return;
                }

                th.classList.add('cursor-pointer', 'select-none');
                th.title = this.labels.sort;
                th.tabIndex = 0;
                th.setAttribute('role', 'button');
                th.addEventListener('keydown', (e) => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), th.click()));
                th.insertAdjacentHTML('beforeend', ' <span data-sort-icon class="inline-block align-middle opacity-40">&#8693;</span>');
                th.addEventListener('click', () => {
                    let dir = this.sort && this.sort.col === col ? -this.sort.dir : 1;
                    this.sort = {col, dir, type: th.dataset.sort};
                    heads.forEach((h) => h.querySelector('[data-sort-icon]') && (h.querySelector('[data-sort-icon]').innerHTML = '&#8693;'));
                    th.querySelector('[data-sort-icon]').innerHTML = dir > 0 ? '&#9650;' : '&#9660;';
                    heads.forEach((h) => h.removeAttribute('aria-sort'));
                    th.setAttribute('aria-sort', dir > 0 ? 'ascending' : 'descending');
                });
            });
        },

        // a first column with a checkbox for every row that has a delete form (rows without one keep the grid aligned)
        prepareBulk() {
            this.$refs.head.querySelector('tr').insertAdjacentHTML('afterbegin', '<th class="w-9"><input type="checkbox" class="size-4 cursor-pointer accent-primary" data-bulk-all title="' + this.labels.all + '"></th>');
            this.$refs.head.querySelector('[data-bulk-all]').addEventListener('change', (e) => {
                this.matched.forEach((row) => {
                    let box = row.querySelector('[data-bulk-row]');
                    box && (box.checked = e.target.checked);
                });
                this.collect();
            });

            for (let row of this.rows) {
                let form = row.querySelector('form[action$="/delete"]');
                row.insertAdjacentHTML('afterbegin', '<td class="w-9">' + (form ? '<input type="checkbox" class="size-4 cursor-pointer accent-primary" data-bulk-row="' + form.getAttribute('action') + '">' : '') + '</td>');
                let box = row.querySelector('[data-bulk-row]');
                box && box.addEventListener('change', () => this.collect());
            }

            // the sort columns moved one to the right
            this.offset = 1;
        },

        offset: 0,

        collect() {
            this.selected = this.rows.map((row) => row.querySelector('[data-bulk-row]:checked')).filter(Boolean).map((box) => box.dataset.bulkRow);

            let all = this.$refs.head.querySelector('[data-bulk-all]');
            if (all) {
                all.checked = this.matched.length > 0 && this.matched.every((row) => row.querySelector('[data-bulk-row]:checked') || !row.querySelector('[data-bulk-row]'));
            }
        },

        // the rows that match the search and the filters, in the sort order
        refresh() {
            let q = this.query.trim().toLowerCase(),
                digits = /^[\d\s()+\-]+$/.test(q) ? q.replace(/\D/g, '') : '',
                qPhone = digits.length >= 3 ? [...new Set([phone(digits), digits.replace(/^[78]/, '')])] : [],
                list = [];

            for (let row of this.rows) {
                let text = row.innerText.toLowerCase();

                if (this.filterDefs.some((f) => this.active[f.name] && row.dataset['f' + f.name.charAt(0).toUpperCase() + f.name.slice(1)] !== this.active[f.name])) {
                    continue;
                }

                if (!q || text.includes(q) || (qPhone.length && (text.match(/\+?\d[\d\s()\-]{5,}\d/g) || []).some((item) => qPhone.some((p) => p && phone(item).includes(p))))) {
                    list.push(row);
                }
            }

            if (this.sort) {
                let col = this.sort.col + this.offset,
                    keys = new Map(list.map((row) => [row, sortKey(row, col, this.sort.type)]));

                list.sort((a, b) => {
                    let x = keys.get(a), y = keys.get(b);

                    return this.sort.dir * (typeof x === 'number' ? x - y : collator.compare(x, y));
                });
            }

            this.matched = list;
            this.page = 1;
            this.render();
            this.collect();
        },

        render() {
            let from = (this.page - 1) * config.perPage, shown = new Set(this.matched.slice(from, from + config.perPage));

            for (let row of this.rows) {
                row.hidden = !shown.has(row);
            }
            // the DOM order follows the sort order
            for (let row of this.matched) {
                this.$refs.body.appendChild(row);
            }
        },

        // a short list without criteria needs no search bar
        get showBar() {
            return this.rows.length > 7 || this.fields.length > 0 || this.hasExtra || this.selected.length > 0;
        },

        get total() {
            return this.matched.length;
        },

        get pages() {
            return Math.max(1, Math.ceil(this.matched.length / config.perPage));
        },

        get counter() {
            return this.query || Object.values(this.active).some((v) => v) ? this.labels.found + ': ' + this.matched.length + ' / ' + this.rows.length : '';
        },

        // one by one: SQLite allows a single writer
        async deleteSelected() {
            if (!this.selected.length || !(await Alpine.store('confirm').ask(this.labels.delete + ': ' + this.selected.length + '?', this.labels.delete))) {
                return;
            }

            this.busy = true;
            for (let action of this.selected) {
                await fetch(action, {method: 'POST', credentials: 'same-origin'});
            }

            location.reload();
        },
    }));
});
