import './bootstrap';

const setupChangePasswordDialog = () => {
    const trigger = document.querySelector('[data-change-password-trigger]');
    const dialog = document.querySelector('[data-change-password-dialog]');

    if (!trigger || !dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    const firstField = dialog.querySelector('input[name="current_password"]');

    const open = () => {
        if (!dialog.open) {
            dialog.showModal();
        }

        // Focus the first invalid field after a failed submission, otherwise
        // start at the current-password field.
        const invalidField = dialog.querySelector('[aria-invalid="true"]');
        (invalidField || firstField || dialog).focus();
    };

    trigger.addEventListener('click', open);

    dialog.querySelectorAll('[data-change-password-close]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });

    // Native <dialog> handles Escape. Return focus to the trigger whenever the
    // dialog closes, including keyboard dismissal.
    dialog.addEventListener('close', () => trigger.focus());

    // The server marks the dialog for reopening after a validation failure.
    if (dialog.hasAttribute('data-open-on-load')) {
        open();
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupChangePasswordDialog, { once: true });
} else {
    setupChangePasswordDialog();
}
