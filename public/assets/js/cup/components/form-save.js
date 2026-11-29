/* Alpine component "formSave": keyboard shortcuts and the unsaved-changes warning of an edit form
   (markup in src/Template/cup/form-save.twig) */
document.addEventListener('alpine:init', () => {
    Alpine.data('formSave', () => ({
        init() {
            const box = this.$root, form = box.closest('form');

            if (!form) {
                return;
            }

            const state = () => new URLSearchParams(new FormData(form)).toString();
            let initial = null, submitting = false;

            // widgets (editors, tag inputs) fill their fields after the load
            window.addEventListener('load', () => setTimeout(() => initial = state(), 700));
            form.addEventListener('submit', () => submitting = true);

            window.addEventListener('beforeunload', (e) => {
                if (!submitting && initial !== null && state() !== initial) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });

            // Ctrl/Cmd+S saves and stays, with Shift saves and closes
            document.addEventListener('keydown', (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                    e.preventDefault();
                    (e.shiftKey ? box.querySelector('button[value="exit"]') : box.querySelector('[data-form-save-stay]')).click();
                }
            });
        },
    }));
});
