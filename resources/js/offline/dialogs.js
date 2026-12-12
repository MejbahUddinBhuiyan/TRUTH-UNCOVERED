const active = new Set();

/** A keyboard-accessible, text-only confirmation; no citizen text becomes HTML. */
export function confirmDialog({ title, message, confirm, cancel, dangerous = false }) {
    return new Promise((resolve) => {
        const previous = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'tu-offline-dialog';
        const heading = document.createElement('h2');
        heading.id = `tu-dialog-${crypto.randomUUID()}`;
        heading.textContent = title;
        dialog.setAttribute('aria-labelledby', heading.id);
        const detail = document.createElement('p');
        detail.textContent = message;
        const actions = document.createElement('div');
        actions.className = 'tu-dialog-actions';
        const no = document.createElement('button');
        no.type = 'button';
        no.textContent = cancel;
        no.dataset.dialogCancel = '';
        const yes = document.createElement('button');
        yes.type = 'button';
        yes.textContent = confirm;
        yes.dataset.dialogConfirm = '';
        if (dangerous) yes.className = 'tu-dialog-danger';
        actions.append(no, yes);
        dialog.append(heading, detail, actions);
        let finished = false;
        const finish = (value) => {
            if (finished) return;
            finished = true;
            active.delete(finish);
            if (dialog.open) dialog.close();
            dialog.remove();
            previous?.focus?.();
            resolve(value);
        };
        active.add(finish);
        no.addEventListener('click', () => finish(false));
        yes.addEventListener('click', () => finish(true));
        dialog.addEventListener('cancel', (event) => { event.preventDefault(); finish(false); });
        document.body.append(dialog);
        dialog.showModal();
        no.focus();
    });
}

export function closeDialogs() {
    for (const finish of [...active]) finish(false);
}
