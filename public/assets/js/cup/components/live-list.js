/* Alpine component "liveList": a list that is paged, searched and sorted on the server (src/Template/mixin/listing.twig).
   The filter form, the links of the pager and the sortable headers ask the server for the same page with other
   parameters; only the table (the element with data-swap) and the heading are replaced, the address follows. */
document.addEventListener('alpine:init', () => {
    Alpine.data('liveList', (config) => ({
        labels: config.labels,
        busy: false,
        selected: [],
        controller: null,

        init() {
            const root = this.$root;

            // the form of the filter (cup/filterbar.twig): the parameters go to the server in the background
            root.addEventListener('submit', (e) => {
                let form = e.target.closest('[data-filterbar]');

                if (form) {
                    e.preventDefault();
                    this.load(this.urlOf(form));
                }
            }, true);

            // the pager and the headers
            root.addEventListener('click', (e) => {
                let link = e.target.closest('a[data-live-link]');

                if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.button === 0) {
                    e.preventDefault();
                    this.load(link.href);
                }
            });

            this.bind();
        },

        // the query of the form plus what the form does not know: the sort and the size of the page
        urlOf(form) {
            let params = new URLSearchParams(new FormData(form)), now = new URLSearchParams(location.search);

            for (let key of ['sort', 'dir', 'per_page']) {
                now.has(key) && params.set(key, now.get(key));
            }
            [...params.keys()].forEach((key) => params.get(key) === '' && params.delete(key));

            return location.pathname + (params.size ? '?' + params : '');
        },

        async load(url) {
            this.controller && this.controller.abort();
            this.controller = new AbortController();
            this.busy = true;

            try {
                let res = await fetch(url, {headers: {'X-Requested-With': 'fetch'}, credentials: 'same-origin', signal: this.controller.signal});

                if (!res.ok || res.redirected && !res.url.startsWith(location.origin + '/cup')) {
                    return (location.href = url);
                }

                let doc = new DOMParser().parseFromString(await res.text(), 'text/html'),
                    swap = doc.querySelector('[data-live] [data-swap]'),
                    here = this.$root.querySelector('[data-swap]');

                if (!swap || !here) {
                    return (location.href = url);
                }

                here.innerHTML = swap.innerHTML;

                // the number in the heading
                let title = doc.querySelector('main h1'), mine = document.querySelector('main h1');
                title && mine && (mine.textContent = title.textContent);

                history.replaceState(null, '', url);
                this.bind();
            } catch (e) {
                if (e.name !== 'AbortError') {
                    location.href = url;
                }

                return;
            }

            this.busy = false;
        },

        // what the new rows need: a click opens the row, a checkbox for the bulk delete
        bind() {
            this.selected = [];

            let rows = [...this.$root.querySelectorAll('[data-swap] tbody > tr')];

            for (let row of rows) {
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

            if (!config.bulk) {
                return;
            }

            let head = this.$root.querySelector('[data-swap] thead tr');

            head.insertAdjacentHTML('afterbegin', '<th class="w-9"><input type="checkbox" class="size-4 cursor-pointer accent-primary" data-bulk-all title="' + this.labels.all + '"></th>');
            head.querySelector('[data-bulk-all]').addEventListener('change', (e) => {
                rows.forEach((row) => {
                    let box = row.querySelector('[data-bulk-row]');
                    box && (box.checked = e.target.checked);
                });
                this.collect();
            });

            for (let row of rows) {
                let form = row.querySelector('form[action$="/delete"]');

                row.insertAdjacentHTML('afterbegin', '<td class="w-9">' + (form ? '<input type="checkbox" class="size-4 cursor-pointer accent-primary" data-bulk-row="' + form.getAttribute('action') + '">' : '') + '</td>');
                let box = row.querySelector('[data-bulk-row]');
                box && box.addEventListener('change', () => this.collect());
            }
        },

        collect() {
            this.selected = [...this.$root.querySelectorAll('[data-bulk-row]:checked')].map((box) => box.dataset.bulkRow);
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
