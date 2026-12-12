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
 * Resolves the form element from the trigger button, event, or DOM fallback.
 * @param {HTMLButtonElement|HTMLInputElement|HTMLElement|Event} [btnOrEvent]
 * @returns {HTMLFormElement|null}
 */
function resolveResetForm(btnOrEvent) {
    if (btnOrEvent?.form) {
        return btnOrEvent.form;
    }
    return (typeof btnOrEvent?.closest === 'function' ? btnOrEvent.closest('form') : null)
        || document.querySelector(`${RESET_MODAL} form`)
        || document.querySelector('form#reset-password');
}

/**
 * Resets alert UI elements and clears contextual alert classes.
 * @param {Element|null} alertEl
 */
function clearAlert(alertEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
}

/**
 * Handles presenting an AJAX or network error in the reset alert.
 * @param {unknown} error
 * @param {Element|null} resetAlert
 */
function showResetError(error, resetAlert) {
    handleAjaxError(error, RESET_ALERT_TEXT, RESET_ALERT);
    if (resetAlert) {
        resetAlert.style.display = '';
    }
}

/**
 * Displays success feedback in the login alert and closes the reset modal.
 * @param {string} message
 * @param {Element|null} loginAlert
 * @param {Element|null} loginAlertText
 */
function showResetSuccess(message, loginAlert, loginAlertText) {
    if (loginAlert) {
        loginAlert.style.display = '';
        loginAlert.classList.add('alert--success');
    }
    if (loginAlertText) {
        loginAlertText.innerHTML = message;
    }
    hideModal(RESET_MODAL);
}

/**
 * Submit reset password using a form button inside the reset form
 * @param {HTMLButtonElement|HTMLInputElement|HTMLElement|Event} [btnOrEvent] - button (with .form) or event
 */
export async function submitResetPassword(btnOrEvent) {
    btnOrEvent?.preventDefault?.();

    const form = resolveResetForm(btnOrEvent);
    if (!form?.id) {return;}

    const loginAlert = document.querySelector(LOGIN_ALERT);
    const loginAlertText = document.querySelector(LOGIN_ALERT_TEXT);
    const resetAlert = document.querySelector(RESET_ALERT);

    clearAlert(loginAlert);
    clearAlert(resetAlert);

    document.querySelectorAll('.is-invalid').forEach((el) => {
        el.classList.remove('is-invalid');
    });

    const params = new URLSearchParams(new FormData(form));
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
        if (!res.ok || json?.success === false) {
            showResetError(json || { status: res.status, statusText: res.statusText }, resetAlert);
            return;
        }

        const message = json?.data?.[0] ?? json?.data?.msg ?? '';
        showResetSuccess(message, loginAlert, loginAlertText);
    } catch (err) {
        showResetError(err, resetAlert);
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
