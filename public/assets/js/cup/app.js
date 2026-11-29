/* Admin panel: Alpine stores and components. Loaded `defer` before Alpine itself. */
document.addEventListener('alpine:init', () => {
    // light / dark, kept in localStorage; no stored choice follows the system
    Alpine.store('theme', {
        dark: document.documentElement.classList.contains('dark'),

        toggle() {
            this.dark = !this.dark;
            document.documentElement.classList.toggle('dark', this.dark);

            try {
                localStorage.setItem('cup-theme', this.dark ? 'dark' : 'light');
            } catch (e) {}
        },
    });

    // tabs: remembers the active one per page, opens the first one with a field in error
    // and counts the errors per tab (any element with [data-error] inside a [data-tab])
    Alpine.data('tabs', (first, key) => ({
        tab: first,
        errors: {},

        init() {
            let storage = 'cup-tab:' + (key || location.pathname);
            let panels = [...this.$root.querySelectorAll('[data-tab]')];

            try {
                let saved = localStorage.getItem(storage);
                if (saved && panels.some((el) => el.dataset.tab === saved)) {
                    this.tab = saved;
                }
            } catch (e) {}

            let firstWithErrors = null;
            for (let panel of panels) {
                let count = panel.querySelectorAll('[data-error]').length;
                if (count) {
                    this.errors[panel.dataset.tab] = count;
                    firstWithErrors = firstWithErrors || panel.dataset.tab;
                }
            }
            if (firstWithErrors) {
                this.tab = firstWithErrors;
            }

            this.$watch('tab', (value) => {
                try {
                    localStorage.setItem(storage, value);
                } catch (e) {}
            });
        },
    }));
});

/* ---- notifications ------------------------------------------------------------------------ */
document.addEventListener('alpine:init', () => {
    // Alpine.store('toast').add('Saved', 'success');   type: info | success | warning | error
    Alpine.store('toast', {
        items: [],
        seq: 0,

        add(text, type = 'info', ttl = 5000) {
            let id = ++this.seq;
            this.items.push({id, text, type});

            if (ttl > 0) {
                setTimeout(() => this.remove(id), ttl);
            }
        },
        remove(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },
    });

    // await Alpine.store('confirm').ask('Delete the page?')  ->  true | false
    // Forms, links and buttons with data-confirm="text" ask first (data-confirm-ok="Delete" for the button label)
    Alpine.store('confirm', {
        open: false,
        text: '',
        ok: '',
        resolve: null,

        ask(text, ok = '') {
            this.text = text;
            this.ok = ok;
            this.open = true;

            return new Promise((resolve) => (this.resolve = resolve));
        },
        answer(value) {
            this.open = false;
            this.resolve && this.resolve(value);
            this.resolve = null;
        },
    });
});

document.addEventListener('submit', async (e) => {
    let form = e.target, text = (e.submitter && e.submitter.dataset.confirm) || form.dataset.confirm;

    if (!text || form.__confirmed) {
        return;
    }

    e.preventDefault();

    let source = e.submitter && e.submitter.dataset.confirm ? e.submitter : form;
    if (await Alpine.store('confirm').ask(text, source.dataset.confirmOk || '')) {
        form.__confirmed = true;
        form.requestSubmit(e.submitter || undefined);
    }
}, true);

document.addEventListener('click', async (e) => {
    let el = e.target.closest('a[data-confirm], button[data-confirm]:not([type="submit"])');

    if (!el || el.__confirmed) {
        return;
    }

    e.preventDefault();

    if (await Alpine.store('confirm').ask(el.dataset.confirm, el.dataset.confirmOk || '')) {
        el.__confirmed = true;
        el.click();
    }
}, true);

/* ---- selects ------------------------------------------------------------------------------ */
// Native selects stay native. A select turns into a Tom Select (search, several values, tags, remote data)
// when it has data-enhance, multiple, data-ajax or many options.
//   data-ajax="/url?q="   remote options, the answer is [{value, text}] or {items: [...]}
//   data-tags             free tags (a text input is turned into one as well: <input data-tags value="a,b">)
//   data-placeholder, data-allow-clear
window.cupSelect = (el) => {
    if (!window.TomSelect || el.tomselect) {
        return el.tomselect;
    }

    let options = {
        maxOptions: 500,
        allowEmptyOption: el.dataset.tags === undefined, // free tags: an empty value is no tag
        placeholder: el.dataset.placeholder || undefined,
        plugins: el.multiple || el.dataset.tags !== undefined ? ['remove_button'] : (el.dataset.allowClear !== undefined ? ['clear_button'] : []),
    };

    if (el.dataset.tags !== undefined) {
        Object.assign(options, {create: true, persist: false, delimiter: ',', maxItems: 100});
    }

    if (el.dataset.ajax) {
        Object.assign(options, {
            valueField: 'value',
            labelField: 'text',
            searchField: ['text'],
            load: (query, callback) => {
                fetch(el.dataset.ajax + encodeURIComponent(query), {credentials: 'same-origin'})
                    .then((r) => r.json())
                    .then((json) => callback(Array.isArray(json) ? json : (json.items || json.results || [])))
                    .catch(() => callback());
            },
        });
    }

    // the control is drawn by .ts-control: the classes of the original field (height, border, padding)
    // that Tom Select copies to its wrapper would only draw a second frame and clip the chips
    let own = [...el.classList];
    let ts = new TomSelect(el, options);
    ts.wrapper.classList.remove(...own);

    return ts;
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('select, input[data-tags]').forEach((el) => {
        if (el.closest('template') || el.tomselect || el.hasAttribute('data-native')) {
            return;
        }

        let many = el.tagName === 'SELECT' && el.options.length >= 8;
        if (many || el.multiple || el.dataset.enhance !== undefined || el.dataset.ajax || el.dataset.tags !== undefined) {
            cupSelect(el);
        }
    });
});

/* ---- publication preview ------------------------------------------------------------------- */
// <button type="button" data-preview> in a form: posts the form to the preview page in a small window
document.addEventListener('click', (e) => {
    let button = e.target.closest('[data-preview]');
    let form = button && button.closest('form');

    if (!form) {
        return;
    }

    e.preventDefault();

    let preview = window.open('/cup/publication/preview', 'prv', 'height=400,width=750,left=0,top=0,resizable=1,scrollbars=1');
    let [action, target] = [form.getAttribute('action'), form.getAttribute('target')];

    form.action = '/cup/publication/preview';
    form.target = 'prv';
    form.submit();
    preview && preview.focus();

    setTimeout(() => {
        action === null ? form.removeAttribute('action') : form.setAttribute('action', action);
        target === null ? form.removeAttribute('target') : form.setAttribute('target', target);
    }, 500);
});

/* ---- printing one element of the page (orders documents) ---------------------------------- */
window.print_element = (selector) => {
    let element = document.querySelector(selector);

    if (!element) {
        return;
    }

    let html = document.documentElement.cloneNode(true);
    html.querySelector('body').innerHTML = element.innerHTML;
    html.querySelector('body').insertAdjacentHTML('beforeend', '<style>* {background-color:#FFFFFF!important;}</style>');

    let print = window.open('', 'Print-Window');
    print.document.open();
    print.document.write('<!DOCTYPE html>' + html.outerHTML);
    print.document.close();
    setTimeout(() => { print.print(); setTimeout(() => print.close(), 10); }, 400);
};

/* ---- command palette (Ctrl/Cmd+K): jump to any page of the menu ---------------------------- */
document.addEventListener('alpine:init', () => {
    Alpine.store('palette', {open: false});

    Alpine.data('palette', () => ({
        query: '',
        index: 0,
        items: [],

        init() {
            // the menu is the list: every link of the sidebar, with the group it sits in
            // only the menu itself (not the logo); the group is the submenu a link sits in, top-level links have none
            this.items = [...document.querySelectorAll('#cup-nav nav a[href]')].map((a) => {
                let box = a.closest('nav > div[x-data]');

                return {
                    label: a.textContent.trim().replace(/\s+/g, ' '),
                    href: a.getAttribute('href'),
                    group: (box && box.querySelector('button span.truncate')?.textContent.trim()) || '',
                };
            });

            document.addEventListener('keydown', (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                    e.preventDefault();
                    this.toggle();
                }
            });
            this.$watch('query', () => this.index = 0);
            this.$watch('$store.palette.open', (open) => open && this.$nextTick(() => { this.query = ''; this.$refs.input.focus(); }));
        },

        toggle() {
            Alpine.store('palette').open = !Alpine.store('palette').open;
        },

        get found() {
            let q = this.query.trim().toLowerCase();

            return this.items.filter((i) => !q || (i.group + ' ' + i.label).toLowerCase().includes(q)).slice(0, 12);
        },

        move(delta) {
            let n = this.found.length;
            n && (this.index = (this.index + delta + n) % n);
        },

        go() {
            let item = this.found[this.index];
            item && (location.href = item.href);
        },
    }));
});

/* ---- a form with errors: scroll to the first field in error and focus it ------------------- */
window.addEventListener('load', () => {
    setTimeout(() => {
        let field = [...document.querySelectorAll('main [data-error]')].find((el) => el.offsetParent !== null);

        if (field) {
            field.scrollIntoView({block: 'center', behavior: 'smooth'});
            (field.querySelector('input:not([type=hidden]), select, textarea') || field).focus({preventScroll: true});
        }
    }, 400);
});

/* ---- accessibility: icon-only buttons and links take their name from the title ------------- */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('button[title], a[title]').forEach((el) => {
        if (!el.textContent.trim() && !el.hasAttribute('aria-label')) {
            el.setAttribute('aria-label', el.getAttribute('title'));
        }
    });
});

/* ---- quick view: a link with data-quick opens the page in a side drawer ------------------- */
document.addEventListener('alpine:init', () => {
    Alpine.store('quick', {open: false, loading: false, title: '', html: '', href: ''});
});

document.addEventListener('click', async (e) => {
    let link = e.target.closest('a[data-quick]');

    if (!link || e.ctrlKey || e.metaKey || e.shiftKey) {
        return;
    }

    e.preventDefault();
    let store = Alpine.store('quick');
    Object.assign(store, {open: true, loading: true, title: link.title || '', html: '', href: link.href});

    try {
        let doc = new DOMParser().parseFromString(await (await fetch(link.href, {credentials: 'same-origin'})).text(), 'text/html');
        let main = doc.querySelector('main');
        let heading = main && main.querySelector('h1');

        store.title = heading ? heading.textContent.trim() : store.title;
        heading && heading.closest('div.mb-6') && heading.closest('div.mb-6').remove();
        store.html = main ? main.innerHTML : '';
    } catch (err) {
        store.html = '';
    }

    store.loading = false;
});
