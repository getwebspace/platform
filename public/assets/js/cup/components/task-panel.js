/* Alpine component "taskPanel": the background task list of the side panel (src/Template/cup/sidebar.twig).
   POST /cup/refresh with the known tasks {uuid: {status, progress}} answers {task: {new, update, delete}}.
   The server is asked once on load, at once when the panel opens and then again and again while it is on screen:
   nobody sees the list of a closed panel or of a background browser tab. */
document.addEventListener('alpine:init', () => {
    Alpine.store('panel', {open: false});

    Alpine.data('taskPanel', (names) => ({
        tab: 'task',
        tasks: [],
        known: {},
        loaded: false,
        timer: null,
        busy: false,

        init() {
            this.tick();
            this.$watch('$store.panel.open', (open) => open && this.tick());
            document.addEventListener('visibilitychange', () => this.visible() && this.tick());
        },

        visible() {
            return Alpine.store('panel').open && !document.hidden;
        },

        async tick() {
            if (this.busy) {
                return; // the running request plans the next one itself
            }

            clearTimeout(this.timer);
            this.busy = true;
            let ok = await this.refresh();
            this.busy = false;

            if (this.visible()) {
                this.timer = setTimeout(() => this.visible() && this.tick(), this.delay(ok));
            }
        },

        delay(ok) {
            if (!ok) {
                return 15000;
            }

            return this.tasks.some((t) => t.status === 'queue' || t.status === 'work') ? 1500 : 5000;
        },

        /* false when the server did not answer as expected */
        async refresh() {
            let body = new URLSearchParams();
            for (let [uuid, state] of Object.entries(this.known)) {
                body.set('tasks[' + uuid + '][status]', state.status);
                body.set('tasks[' + uuid + '][progress]', state.progress);
            }

            let diff;
            try {
                diff = (await (await fetch('/cup/refresh', {method: 'POST', body, credentials: 'same-origin'})).json()).task;
            } catch (e) {
                return false;
            }
            if (!diff) {
                return false;
            }

            this.loaded = true;

            let changed = [...diff.new, ...diff.update];
            if (!changed.length && !diff.delete.length) {
                return true;
            }

            let tasks = new Map(this.tasks.map((t) => [t.uuid, t]));
            for (let task of changed) {
                tasks.set(task.uuid, task);
                this.known[task.uuid] = {status: task.status, progress: task.progress};
            }
            for (let uuid of diff.delete) {
                tasks.delete(uuid);
                delete this.known[uuid];
            }

            // newest first; the date is kept to a second, the uuid (v7) grows with the time and settles the ties
            this.tasks = [...tasks.values()].sort((a, b) => Date.parse(b.date) - Date.parse(a.date) || (a.uuid < b.uuid ? 1 : -1));

            return true;
        },

        statusText(status) {
            return names[status] || status;
        },

        statusClass(status) {
            return {queue: 'text-muted-foreground', work: 'text-primary', done: 'text-success', fail: 'text-destructive', cancel: 'text-warning', delete: 'text-warning'}[status] || '';
        },

        formatDate(value) {
            let d = new Date(value);

            return isNaN(d) ? value : d.toLocaleString(undefined, {dateStyle: 'short', timeStyle: 'short'});
        },
    }));
});
