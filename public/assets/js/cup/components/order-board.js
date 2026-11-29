/* Alpine component "orderBoard": the kanban board of orders (src/Template/cup/catalog/order/board.twig).
   Cards are moved between status columns by drag and drop, on a phone by holding a card and carrying it to a tab. */
// back from an order shows the page as it was left: the statuses may have changed there
window.addEventListener('pageshow', (e) => {
    const nav = performance.getEntriesByType('navigation')[0];
    if (e.persisted || (nav && nav.type === 'back_forward')) {
location.reload();
    }
});

document.addEventListener('alpine:init', () => {
    Alpine.data('orderBoard', (init) => ({
        url: init.url,
        orders: init.orders,
        dragging: null,
        over: null,
        held: null,
        hover: null,
        ghost: {x: 0, y: 0},
        press: null,
        busy: {},
        tab: init.columns.length ? init.columns[0].uuid : '',

        get columns() {
            // the orders of no status (or of a status that is off) get a column of their own, only while there are some
            const rest = this.orders.some((o) => !o.status_uuid) ? [{uuid: '', title: init.noStatus, color: null}] : [];
            return init.columns.concat(rest);
        },

        items(col) {
            return this.orders.filter((o) => o.status_uuid === col.uuid);
        },

        sum(col) {
            return this.items(col).reduce((s, o) => s + o.total, 0);
        },

        money(value) {
            return Number(value || 0).toLocaleString(document.documentElement.lang || undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        },

        start(e, order) {
            this.dragging = order.uuid;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', order.uuid);
        },

        end() {
            this.dragging = null;
            this.over = null;
        },

        drop(col) {
            const order = this.orders.find((o) => o.uuid === this.dragging);
            this.end();
            if (order) {
                this.move(order, col.uuid);
            }
        },

        heldOrder() {
            return this.orders.find((o) => o.uuid === this.held);
        },


        // a finger cannot use the browser's drag and drop: hold a card for a moment, and it can be carried
        touchStart(e, order) {
            if (window.matchMedia('(min-width: 768px)').matches || this.busy[order.uuid]) {
                return;
            }

            const t = e.touches[0];
            this.touchReset();
            this.press = {x: t.clientX, y: t.clientY, timer: setTimeout(() => {
                this.held = order.uuid;
                this.ghost = {x: this.press.x, y: this.press.y};
                navigator.vibrate && navigator.vibrate(20);
            }, 350)};
        },

        touchMove(e) {
            if (!this.press) {
                return;
            }

            const t = e.touches[0];
            if (!this.held) {
                // the finger went before the card was picked up: the page is being scrolled
                if (Math.abs(t.clientX - this.press.x) > 8 || Math.abs(t.clientY - this.press.y) > 8) {
                    this.touchReset();
                }
                return;
            }

            e.preventDefault();
            this.press.x = t.clientX;
            this.press.y = t.clientY;
            this.ghost = {x: t.clientX, y: t.clientY};

            const zone = document.elementFromPoint(t.clientX, t.clientY);
            const target = zone && zone.closest('[data-drop]');
            this.hover = target ? target.dataset.drop : null;
        },

        touchEnd() {
            const order = this.heldOrder();
            const status = this.hover;
            this.touchReset();

            if (order && status !== null) {
                this.move(order, status);
            }
        },

        touchReset() {
            if (this.press) {
                clearTimeout(this.press.timer);
            }
            this.press = null;
            this.held = null;
            this.hover = null;
        },

        async move(order, status) {
            const previous = order.status_uuid;
            if (status === previous) {
                return;
            }

            // the card is already there while the server answers, and goes back if it refuses
            order.status_uuid = status;
            this.busy[order.uuid] = true;
            this.tab = status;

            try {
                const res = await fetch(this.url + '/' + order.uuid + '/status', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'},
                    body: new URLSearchParams({status_uuid: status}),
                });
                const body = await res.json().catch(() => ({}));
                if (!res.ok || !body.ok) {
                    throw new Error(body.error || init.error);
                }
            } catch (e) {
                order.status_uuid = previous;
                this.tab = previous;
                Alpine.store('toast').add(e.message || init.error, 'error');
            } finally {
                delete this.busy[order.uuid];
            }
        },
    }));
});
