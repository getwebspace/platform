/* Alpine component "uploader": drop or choose files, one request per file with progress, then reload the page.
   Endpoint: POST url, field "file" (src/Application/Actions/Common/File/FileUploadAction.php) */
document.addEventListener('alpine:init', () => {
    Alpine.data('uploader', (url) => ({
        over: false,
        queue: [],

        add(files) {
            for (let file of files) {
                this.queue.push({id: this.queue.length + 1, name: file.name, progress: 0, error: '', file});
            }
            this.run();
        },

        async run() {
            for (let item of this.queue.filter((i) => !i.started)) {
                item.started = true;
                await this.send(item);
            }

            if (this.queue.length && this.queue.every((i) => i.progress === 100 && !i.error)) {
                location.reload();
            }
        },

        // XMLHttpRequest, because fetch has no upload progress; the CSRF header comes from csrf.js
        send(item) {
            return new Promise((resolve) => {
                let xhr = new XMLHttpRequest(), data = new FormData();
                data.append('file', item.file);

                xhr.upload.onprogress = (e) => e.lengthComputable && (item.progress = Math.min(99, Math.round(e.loaded / e.total * 100)));
                xhr.onload = () => {
                    xhr.status >= 200 && xhr.status < 300 ? (item.progress = 100) : (item.error = 'HTTP ' + xhr.status);
                    resolve();
                };
                xhr.onerror = () => {
                    item.error = 'Network error';
                    resolve();
                };

                xhr.open('POST', url);
                let token = (document.querySelector('meta[name="csrf-token"]') || {}).content;
                token && xhr.setRequestHeader('X-CSRF-Token', token);
                xhr.send(data);
            });
        },
    }));
});
