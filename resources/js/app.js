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

const setupCopyButtons = () => {
    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        const target = document.getElementById(button.getAttribute('data-copy-target'));

        if (!target) {
            return;
        }

        const group = button.closest('[data-copy-group]');
        const status = group ? group.querySelector('[data-copy-status]') : null;

        const setStatus = (message) => {
            if (status) {
                status.textContent = message;
            }
        };

        button.addEventListener('click', () => {
            const value = 'value' in target ? target.value : target.textContent;

            const copied = () => setStatus('Copied to clipboard.');

            const copyManually = () => {
                target.focus();

                if (typeof target.select === 'function') {
                    target.select();
                }

                setStatus('Copy failed. Select the address and copy it manually.');
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(copied).catch(copyManually);
            } else {
                // Older browsers and non-secure contexts: fall back to a manual selection.
                try {
                    target.focus();
                    target.select();
                    document.execCommand('copy');
                    copied();
                } catch (error) {
                    copyManually();
                }
            }
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupChangePasswordDialog, { once: true });
    document.addEventListener('DOMContentLoaded', setupCopyButtons, { once: true });
} else {
    setupChangePasswordDialog();
    setupCopyButtons();
}
