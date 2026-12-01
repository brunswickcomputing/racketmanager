/**
 * Auth: Reset Password (modular)
 * Replaces legacy Racketmanager.resetPassword
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from '../modals';

const LOGIN_ALERT = '#loginAlert';
const LOGIN_ALERT_TEXT = '#loginAlertResponse';
const RESET_ALERT = '#resetAlert';
const RESET_ALERT_TEXT = '#resetAlertResponse';
const RESET_MODAL = '#resetPasswordModal';

/**
 * Submit reset password using a form button inside the reset form
 * @param {HTMLButtonElement|HTMLInputElement|HTMLElement|Event} [btnOrEvent] - button (with .form) or event
 */
export async function submitResetPassword(btnOrEvent) {
    const event = btnOrEvent?.preventDefault ? btnOrEvent : null;
    if (event) event.preventDefault();

    // Derive form element
    let form;
    if (btnOrEvent?.form) {
        form = btnOrEvent.form;
    } else {
        // Fallback: try to find a visible reset form within the modal
        form = (typeof btnOrEvent?.closest === 'function' ? btnOrEvent.closest('form') : null)
            || document.querySelector(`${RESET_MODAL} form`)
            || document.querySelector('form#reset-password');
    }
    if (!form?.id) return;

    const loginAlert = document.querySelector(LOGIN_ALERT);
    const loginAlertText = document.querySelector(LOGIN_ALERT_TEXT);
    const resetAlert = document.querySelector(RESET_ALERT);

    if (loginAlert) {
        loginAlert.style.display = 'none';
        loginAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (resetAlert) {
        resetAlert.style.display = 'none';
        resetAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    document.querySelectorAll('.is-invalid').forEach((el) => {
        el.classList.remove('is-invalid');
    });

    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    params.set('action', 'racketmanager_reset_password');

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: params.toString()
        });

        const json = await res.json().catch(() => null);
        if (!res.ok || (json?.success === false)) {
            handleAjaxError(json || { status: res.status, statusText: res.statusText }, RESET_ALERT_TEXT, RESET_ALERT);
            if (resetAlert) {
                resetAlert.style.display = '';
            }
            return;
        }

        const message = json?.data?.[0] ?? json?.data?.msg ?? '';
        if (loginAlert) {
            loginAlert.style.display = '';
            loginAlert.classList.add('alert--success');
        }
        if (loginAlertText) {
            loginAlertText.innerHTML = message;
        }
        hideModal(RESET_MODAL);
    } catch (err) {
        handleAjaxError(err, RESET_ALERT_TEXT, RESET_ALERT);
        if (resetAlert) {
            resetAlert.style.display = '';
        }
    }
}

function handleResetPasswordClick(e) {
    const btn = e.target?.closest?.('[data-action="reset-password"]');
    if (btn) {
        e.preventDefault();
        void submitResetPassword(btn);
    }
}

/**
 * Initialise the delegated handler for reset password submit
 * Usage: add data-action="reset-password" to the button inside the reset form/modal
 */
export function initializeResetPassword() {
    document.removeEventListener('click', handleResetPasswordClick);
    document.addEventListener('click', handleResetPasswordClick);
}
