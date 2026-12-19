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

const THEME_STORAGE_KEY = 'kitablar-theme';

const THEME_PREFERENCES = ['dark', 'light', 'system'];

// The public site defaults to dark and the remembered choice is applied before
// paint by the layout. System mode is resolved by the CSS `prefers-color-scheme`
// media query, which reacts to device changes on its own.
const setupThemeControl = () => {
    const control = document.querySelector('[data-theme-control]');

    if (!control) {
        return;
    }

    const buttons = Array.from(control.querySelectorAll('[data-theme-option]'));

    if (buttons.length === 0) {
        return;
    }

    const currentPreference = () => {
        const value = document.documentElement.getAttribute('data-theme');

        return THEME_PREFERENCES.includes(value) ? value : 'dark';
    };

    const sync = (preference) => {
        buttons.forEach((button) => {
            button.setAttribute(
                'aria-pressed',
                button.getAttribute('data-theme-option') === preference ? 'true' : 'false',
            );
        });
    };

    const select = (preference) => {
        const next = THEME_PREFERENCES.includes(preference) ? preference : 'dark';

        document.documentElement.setAttribute('data-theme', next);

        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, next);
        } catch (error) {
            // Storage can be unavailable (private mode, blocked storage). The
            // site still works and defaults to dark on the next fresh load.
        }

        sync(next);
    };

    buttons.forEach((button) => {
        button.addEventListener('click', () => select(button.getAttribute('data-theme-option')));
    });

    sync(currentPreference());
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupChangePasswordDialog, { once: true });
    document.addEventListener('DOMContentLoaded', setupCopyButtons, { once: true });
    document.addEventListener('DOMContentLoaded', setupThemeControl, { once: true });
} else {
    setupChangePasswordDialog();
    setupCopyButtons();
    setupThemeControl();
}
