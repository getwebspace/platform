/* Order form (src/Template/cup/catalog/order/form*.twig).
   orderCustomer: the client picker of the main form and the "client profile" dialog;
   orderProducts: the product lines with their prices and the total. */
document.addEventListener('alpine:init', () => {
    const field = (name) => document.querySelector('form [name="' + name + '"]');
    const set = (name, value, onlyEmpty = false) => {
        let el = field(name);
        if (el && (!onlyEmpty || !el.value) && value !== undefined && value !== null) {
            el.value = value;
        }
    };

    Alpine.data('orderCustomer', (initial = {}) => ({
        // the profile dialog
        user: {uuid: '', firstname: '', lastname: '', phone: '', email: '', country: '', city: '', postcode: '', address: '', company: '', group_uuid: '', ...initial},
        format: '',
        busy: false,

        // a user picked in the main form: fill what is empty, remember the account
        pickClient(u) {
            set('delivery[client]', u.name && u.name.full ? u.name.full : [u.lastname, u.firstname].filter(Boolean).join(' '));
            set('user_uuid', u.uuid);
            set('phone', u.phone, true);
            set('email', u.email, true);
        },

        // typing a name by hand makes the order a guest's, not the previously picked account's
        typed() {
            set('user_uuid', '');
        },

        // a user picked in the dialog
        pickProfile(u) {
            this.user = {
                uuid: u.uuid, firstname: u.firstname || '', lastname: u.lastname || '', phone: u.phone || '', email: u.email || '', country: u.country || '', city: u.city || '',
                postcode: u.postcode || '', address: u.address || '', company: (u.company && u.company.title) || '', group_uuid: (u.group && u.group.uuid) || '',
            };
        },

        // writes the profile into the main form; the account is created or updated when the data is enough for one
        async apply() {
            let user = this.user, template = this.format;

            if (template) {
                let data = {uuid: user.uuid, firstname: user.firstname, lastname: user.lastname, phone: user.phone, email: user.email, country: user.country, city: user.city, postcode: user.postcode, address: user.address, 'company.title': user.company, group_uuid: user.group_uuid};
                Object.keys(data).forEach((key) => template = template.replaceAll('{' + key + '}', data[key] || ''));

                set('user_uuid', user.uuid);
                set('phone', user.phone);
                set('email', user.email);
                set('delivery[address]', template);

                let client = [user.lastname, user.firstname].filter(Boolean).join(' '), current = field('delivery[client]');
                if (client && current && current.value !== client) {
                    current.value = client;
                }

                if ((user.phone || user.email) && user.firstname && user.address) {
                    this.busy = true;
                    try {
                        let body = {firstname: user.firstname, lastname: user.lastname, phone: user.phone, email: user.email, country: user.country, city: user.city, postcode: user.postcode, address: user.address, company: {title: user.company}, group_uuid: user.group_uuid};
                        let res = await (await fetch('/cup/api/v1/user' + (user.uuid ? '?uuid=' + user.uuid : ''), {
                            method: user.uuid ? 'PATCH' : 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify(body),
                            credentials: 'same-origin',
                        })).json();

                        if (res.status === 201) {
                            set('user_uuid', res.data.uuid);
                        }
                    } catch (e) {}
                    this.busy = false;
                }
            }

            this.$dispatch('modal-close', 'order-user');
        },
    }));

    // rows: [{uuid, title, type, price, base: {price, price_wholesale}, discount, count}]
    Alpine.data('orderProducts', (rows, types) => ({
        rows,
        types,
        flash: null,

        add(product) {
            if (this.rows.some((r) => r.uuid === product.uuid)) {
                this.flash = product.uuid;
                setTimeout(() => this.flash = null, 2000);

                return;
            }

            let c = product.calculated || {};
            this.rows.push({
                uuid: product.uuid, title: product.title, type: 'price', price: c.price ?? product.price ?? 0,
                base: {price: c.price ?? 0, price_wholesale: c.price_wholesale ?? 0}, discount: Math.abs(product.discount || 0), count: 1,
            });
        },

        // a price type other than "own" takes the catalogue price and drops the discount
        setType(row) {
            row.price = row.type === 'price_self' ? row.price : +(row.base[row.type] ?? 0);
            row.discount = 0;
        },

        subtotal(row) {
            let count = parseFloat(row.count) || 0;

            return Math.max(0, ((parseFloat(row.price) || 0) - Math.abs(parseFloat(row.discount) || 0)) * count);
        },

        get total() {
            return this.rows.reduce((sum, row) => sum + this.subtotal(row), 0);
        },

        // a line with a zero quantity leaves the order
        clean(row) {
            if (!(parseFloat(row.count) > 0)) {
                this.rows = this.rows.filter((r) => r.uuid !== row.uuid);
            }
        },
    }));
});
