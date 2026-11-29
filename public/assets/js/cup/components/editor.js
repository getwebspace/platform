/* Text editors of the forms (src/Template/cup/editor.twig): Jodit (WYSIWYG, loaded on demand) or CodeMirror for code.
   <textarea data-editor="html|code" data-readonly data-language="en" data-phrases='{...}'> is turned into one when it
   becomes visible, so editors in a closed tab or section cost nothing until it is opened. */
(() => {
    const V = (document.querySelector('meta[name="asset-version"]') || {}).content || '';
    const q = (url) => url + (V ? '?v=' + V : '');

    const CODE_FILES = [
        'lib/codemirror.css', 'lib/codemirror.js', 'addon/mode/overlay.js', 'addon/edit/matchbrackets.js', 'addon/dialog/dialog.css', 'addon/dialog/dialog.js',
        'addon/search/search.js', 'addon/search/jump-to-line.js', 'addon/search/searchcursor.js', 'addon/selection/selection-pointer.js',
        'mode/css/css.js', 'mode/htmlmixed/htmlmixed.js', 'mode/javascript/javascript.js', 'mode/markdown/markdown.js', 'mode/twig/twig.js', 'mode/xml/xml.js',
    ].map((f) => q('/assets/js/plugin/codemirror/' + f));

    const token = () => (document.querySelector('meta[name="csrf-token"]') || {}).content;

    async function code(el) {
        await window.loader(CODE_FILES);

        let phrases = {};
        try { phrases = JSON.parse(el.dataset.phrases || '{}'); } catch (e) {}

        let cm = CodeMirror.fromTextArea(el, {
            lineNumbers: true,
            readOnly: el.hasAttribute('readonly'),
            matchBrackets: true,
            continueComments: 'Enter',
            extraKeys: {'Ctrl-q': 'toggleComment'},
            phrases,
        });

        cm.setSize(null, 320);
    }

    // the images already uploaded: a grid in a dialog, a click inserts one
    async function library(editor, title) {
        let images = [];
        try { images = await (await fetch('/cup/file/image', {credentials: 'same-origin'})).json(); } catch (e) {}

        let box = document.createElement('div');
        box.className = 'fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4';
        box.innerHTML = '<div class="max-h-[85vh] w-full max-w-4xl overflow-y-auto rounded-xl border bg-popover p-6 text-popover-foreground shadow-lg">'
            + '<div class="mb-4 flex items-center justify-between"><h3 class="font-semibold"></h3><button type="button" class="cursor-pointer text-muted-foreground hover:text-foreground" data-close>' + cupIcon('x', 'size-4') + '</button></div>'
            + '<div class="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-5" data-grid></div></div>';
        box.querySelector('h3').textContent = title;

        let grid = box.querySelector('[data-grid]');
        if (!images.length) {
            grid.textContent = '—';
        }
        for (let image of images) {
            let item = document.createElement('button');
            item.type = 'button';
            item.className = 'cursor-pointer overflow-hidden rounded-md border hover:ring-2 hover:ring-ring';
            item.innerHTML = '<img class="aspect-square w-full object-cover" alt="">';
            item.firstChild.src = image.thumb || image.url;
            item.addEventListener('click', () => { editor.s.insertImage(image.url); box.remove(); });
            grid.appendChild(item);
        }

        box.addEventListener('click', (e) => (e.target === box || e.target.closest('[data-close]')) && box.remove());
        document.body.appendChild(box);
    }

    async function html(el) {
        await window.loader([q('/assets/js/plugin/jodit/jodit.min.css'), q('/assets/js/plugin/jodit/jodit.min.js')]);

        // an uploaded file answers {link}; Jodit wants its own envelope
        const uploader = {
            url: '/file/upload?path_only=1',
            format: 'json',
            filesVariableName: () => 'file',
            headers: {'X-CSRF-Token': token()},
            isSuccess: (resp) => !!(resp && resp.link),
            getMessage: () => '',
            process: (resp) => ({files: [resp.link], path: '', baseurl: '', error: resp && resp.link ? 0 : 1, msg: ''}),
            defaultHandlerSuccess(data) {
                for (let src of data.files || []) {
                    /\.(jpe?g|png|gif|webp|svg)$/i.test(src) ? this.s.insertImage(src) : this.s.insertHTML('<a href="' + src + '">' + src.split('/').pop() + '</a>');
                }
            },
        };

        let editor = Jodit.make(el, {
            // Jodit knows 'ru' and 'ua', not 'ru-RU' / 'uk-UA'
            language: ({uk: 'ua'})[(el.dataset.language || 'en').slice(0, 2).toLowerCase()] || (el.dataset.language || 'en').slice(0, 2).toLowerCase(),
            theme: document.documentElement.classList.contains('dark') ? 'dark' : 'default',
            // data-fill (the only field of a page): as tall as the window; otherwise a fixed height
            height: el.dataset.fill !== undefined ? Math.max(300, window.innerHeight - 380) : 300,
            toolbarAdaptive: true,
            readonly: el.hasAttribute('readonly'),
            buttons: ['bold', 'italic', 'underline', 'strikethrough', '|', 'paragraph', 'fontsize', 'brush', 'align', '|', 'ul', 'ol', '|', 'table', 'link', 'image', 'library', 'video', 'file', '|', 'eraser', '|', 'undo', 'redo', '|', 'source'],
            askBeforePasteHTML: false,
            defaultActionOnPaste: 'insert_as_text',
            enter: 'p',
            allowTabNavigation: true,
            showCharsCounter: false,
            showWordsCounter: false,
            showXPathInStatusbar: false,
            uploader,
            extraButtons: [{
                name: 'library',
                iconURL: '',
                icon: 'image',
                tooltip: el.dataset.libraryTitle || 'Library',
                exec: (jodit) => library(jodit, el.dataset.libraryTitle || 'Library'),
            }],
        });

        // the form is sent from the textarea
        el.form && el.form.addEventListener('submit', () => editor.synchronizeValues());

        // the theme switch of the panel
        new MutationObserver(() => editor.container.classList.toggle('jodit_theme_dark', document.documentElement.classList.contains('dark')))
            .observe(document.documentElement, {attributes: true, attributeFilter: ['class']});
    }

    function start(el) {
        if (el.dataset.editorStarted) {
            return;
        }
        el.dataset.editorStarted = '1';
        (el.dataset.editor === 'code' ? code : html)(el).then(() => el.closest('[data-editor-box]')?.querySelector('[data-editor-spinner]')?.remove());
    }

    document.addEventListener('DOMContentLoaded', () => {
        let watcher = new IntersectionObserver((entries) => entries.forEach((e) => {
            if (e.isIntersecting) {
                watcher.unobserve(e.target);
                start(e.target);
            }
        }), {rootMargin: '200px'});

        document.querySelectorAll('textarea[data-editor]').forEach((el) => watcher.observe(el));
    });
})();
