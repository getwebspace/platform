/* Alpine component "taskPanel": the background task list of the side panel (src/Template/cup/sidebar.twig).
   POST /cup/refresh with the known tasks {uuid: {status, progress}} answers {task: {new, update, delete}}. */
document.addEventListener('alpine:init', () => {
    Alpine.store('panel', {open: false});

    Alpine.data('taskPanel', (names) => ({
        tab: 'task',
        tasks: [],
        known: {},

        init() {
            let tick = async () => {
                await this.refresh();
                setTimeout(tick, Alpine.store('panel').open ? 5000 : 20000);
            };
            tick();
        },

        async refresh() {
            let body = new URLSearchParams();
            for (let [uuid, state] of Object.entries(this.known)) {
                body.set('tasks[' + uuid + '][status]', state.status);
                body.set('tasks[' + uuid + '][progress]', state.progress);
            }

            let res;
            try {
                res = await (await fetch('/cup/refresh', {method: 'POST', body, credentials: 'same-origin'})).json();
            } catch (e) {
                return;
            }

            let diff = res && res.task;
            if (!diff) {
                return;
            }

            for (let task of diff.new) {
                this.tasks.unshift(task);
                this.known[task.uuid] = {status: task.status, progress: task.progress};
            }
            for (let task of diff.update) {
                let i = this.tasks.findIndex((t) => t.uuid === task.uuid);
                i >= 0 && (this.tasks[i] = task);
                this.known[task.uuid] = {status: task.status, progress: task.progress};
            }
            for (let uuid of diff.delete) {
                this.tasks = this.tasks.filter((t) => t.uuid !== uuid);
                delete this.known[uuid];
            }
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
