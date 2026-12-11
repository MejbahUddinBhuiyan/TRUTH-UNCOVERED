// Native form validation runs before submit; the server still rejects duplicates.
if (document.body.classList.contains('admin-workspace')) {
    document.querySelectorAll('form[data-admin-action]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) return;
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            const button = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
            if (button) {
                // Preserve a named submitter's value when disabling it.
                if (button.name) {
                    const copy = document.createElement('input');
                    Object.assign(copy, { type: 'hidden', name: button.name, value: button.value });
                    copy.dataset.submitterCopy = 'true';
                    form.append(copy);
                }
                button.dataset.originalLabel = button.textContent;
                button.textContent = document.body.dataset.submittingLabel;
                button.disabled = true;
            }
        });
    });

    // Restore controls when returning through the browser's page cache.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-admin-action]').forEach((form) => {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-submitter-copy]').forEach((copy) => copy.remove());
            form.querySelectorAll('[data-original-label]').forEach((button) => {
                button.textContent = button.dataset.originalLabel;
                button.disabled = false;
                delete button.dataset.originalLabel;
            });
        });
    });
}
