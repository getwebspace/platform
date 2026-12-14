/* Alpine component "settingsPage": the sections of the settings (src/Template/cup/parameters/index.twig).
   One section is open at a time (remembered, or taken from #hash), the search jumps to a field and highlights it,
   the groups of the list are folded, changed fields are counted per section, warned about on leaving and the page saves with Ctrl+S. */
document.addEventListener('alpine:init', () => {
    Alpine.data('settingsPage', () => ({
        section: 'other-common',
        query: '',
        found: [],
        index: 0,
        counts: {},
        expanded: {},
        changed: 0,
        initial: new Map(),
        submitting: false,

        init() {
            const KEY = 'settings-section';
            let saved = '';
            try { saved = location.hash.slice(1) || localStorage.getItem(KEY) || ''; } catch (e) {}
            if (saved && this.$root.querySelector('[data-section="' + saved + '"]')) {
                this.section = saved;
            }
            // folded groups are remembered, the group of the open section is unfolded
            try { this.expanded = JSON.parse(localStorage.getItem('settings-groups')) || {}; } catch (e) {}
            this.expand(this.section);
            this.$watch('section', (value) => {
                this.expand(value);
                try { localStorage.setItem(KEY, value); } catch (e) {}
            });

            let fields = this.fields();
            this.initial = new Map(fields.map((el) => [el, this.value(el)]));
            // fields made later (new variables) are changes by themselves
            this.$root.addEventListener('input', () => this.refresh());
            this.$root.addEventListener('change', () => this.refresh());
            this.$root.addEventListener('submit', () => this.submitting = true);
            window.addEventListener('beforeunload', (e) => {
                if (!this.submitting && this.refresh()) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
            document.addEventListener('keydown', (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                    e.preventDefault();
                    this.$root.querySelector('[data-settings-save]').click();
                }
            });

            this.$watch('query', () => this.search());
        },

        fields() {
            return [...this.$root.querySelectorAll('input[name], select[name], textarea[name]')].filter((el) => el.type !== 'hidden' && el.type !== 'submit' && !el.closest('aside'));
        },

        value(el) {
            return el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value;
        },

        // changed fields: a mark on the field, the counter, a count per section
        refresh() {
            let changed = this.fields().filter((el) => !this.initial.has(el) || this.value(el) !== this.initial.get(el)), counts = {};

            this.fields().forEach((el) => (el.closest('[data-input]') || el.parentElement).classList.toggle('settings-changed', changed.includes(el)));
            for (let el of changed) {
                let section = el.closest('[data-section]');
                section && (counts[section.dataset.section] = (counts[section.dataset.section] || 0) + 1);
            }
            this.counts = counts;
            this.changed = changed.length;

            return changed.length;
        },

        discard() {
            this.submitting = true;
            location.reload();
        },

        open(id) {
            this.section = id;
            history.replaceState(null, '', '#' + id);
            // a new section is read from its start
            window.scrollTo({top: 0});
        },

        toggle(group) {
            this.expanded[group] = !this.expanded[group];
            this.remember();
        },

        expand(id) {
            let group = this.$root.querySelector('[data-item="' + id + '"]')?.closest('[data-group]');
            if (group && !this.expanded[group.dataset.group]) {
                this.expanded[group.dataset.group] = true;
                this.remember();
            }
        },

        remember() {
            try { localStorage.setItem('settings-groups', JSON.stringify(this.expanded)); } catch (e) {}
        },

        groupCount(group) {
            return [...this.$root.querySelectorAll('[data-group="' + group + '"] [data-item]')].reduce((sum, el) => sum + (this.counts[el.dataset.item] || 0), 0);
        },

        search() {
            let q = this.query.trim().toLowerCase();

            this.found = q.length < 2 ? [] : [...this.$root.querySelectorAll('[data-section] [data-input]')].filter((el) => el.textContent.toLowerCase().includes(q));
            this.index = 0;
            this.go();
        },

        next() {
            this.index++;
            this.go();
        },

        go() {
            this.$root.querySelectorAll('.settings-found').forEach((el) => el.classList.remove('settings-found'));

            if (!this.found.length) {
                return;
            }

            let el = this.found[this.index % this.found.length], section = el.closest('[data-section]');
            section && (this.section = section.dataset.section);
            el.classList.add('settings-found');
            setTimeout(() => el.scrollIntoView({block: 'center', behavior: 'smooth'}), 150);
        },
    }));
});
