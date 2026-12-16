/*
 * Turbo confirm method that asks in the app's own dialog (templates/_confirmDialog.html.twig)
 * instead of the browser's. Resolves to true only when the red button was pressed;
 * Cancel, Escape and a click next to the dialog mean no.
 */
export default function confirmDialog(message, form, submitter) {
    const dialog = document.getElementById('confirm-dialog');
    if (!dialog) {
        return Promise.resolve(window.confirm(message));
    }

    const option = (name) => submitter?.dataset[name] ?? form?.dataset[name] ?? '';
    const text = dialog.querySelector('#confirm-dialog-text');
    dialog.querySelector('#confirm-dialog-title').textContent = message;
    text.textContent = option('confirmText');
    text.hidden = !text.textContent;
    dialog.querySelector('[data-confirm-button]').textContent = option('confirmLabel') || 'Confirm';
    dialog.returnValue = '';

    return new Promise((resolve) => {
        const clickOutside = (event) => {
            // the form fills the dialog, so only the backdrop has the dialog itself as target
            if (event.target === dialog) {
                dialog.close('');
            }
        };
        dialog.addEventListener('click', clickOutside);
        dialog.addEventListener('close', () => {
            dialog.removeEventListener('click', clickOutside);
            resolve(dialog.returnValue === 'confirm');
        }, { once: true });
        dialog.showModal();
    });
}
