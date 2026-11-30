/**
 * Auth: Login (modular)
 * Replaces the legacy "Racketmanager.login" function
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

export const loginNavigator = {
    redirect(url) {
        if (typeof window !== 'undefined' && window.location) {
            window.location.href = url;
        }
    }
};

/**
 * Submit login using current form fields
 * Expects inputs with IDs: #user_login, #user_pass, optional #redirect_to
 */
export async function submitLogin(eventOrButton) {
    const event = eventOrButton?.preventDefault ? eventOrButton : null;
    if (event) event.preventDefault();

    const notifyField = '#login';
    const alertTextField = '#loginAlertResponse';
    const alertField = '#loginAlert';

    const notifyEl = document.querySelector(notifyField);
    if (notifyEl) {
        notifyEl.style.opacity = '0.25';
    }

    const alertEl = document.querySelector(alertField);
    if (alertEl) {
        alertEl.style.display = 'none';
    }

    const alertTextEl = document.querySelector(alertTextField);
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }

    document.querySelectorAll('.is-invalid').forEach((el) => {
        el.classList.remove('is-invalid');
    });

    const userLogin = document.querySelector('#user_login')?.value || '';
    const userPass = document.querySelector('#user_pass')?.value || '';
    const redirectURL = document.querySelector('#redirect_to')?.value || '';

    const formData = new URLSearchParams();
    formData.append('action', 'racketmanager_login');
    formData.append('security', getAjaxNonce());
    formData.append('log', userLogin);
    formData.append('pwd', userPass);
    formData.append('redirect_to', redirectURL);

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: formData.toString()
        });

        const json = await res.json().catch(() => null);
        if (!res.ok || (json && json.success === false)) {
            const err = new Error(json?.data?.msg || json?.data || res.statusText || 'Login failed');
            err.response = json || { statusText: res.statusText };
            err.responseJSON = json;
            err.statusText = res.statusText;
            throw err;
        }

        if (json?.data) {
            loginNavigator.redirect(json.data);
        }
    } catch (err) {
        handleAjaxError(err.responseJSON || err.response || err, alertTextField, alertField);
        if (alertEl) {
            alertEl.style.display = '';
        }
    } finally {
        if (notifyEl) {
            notifyEl.style.opacity = '1';
        }
    }
}

function handleLoginSubmitClick(e) {
    const btn = e.target?.closest?.('[data-action="login-submit"]');
    if (btn) {
        e.preventDefault();
        submitLogin(btn);
    }
}

/**
 * Initialise the delegated handler for login submit
 * Usage: add data-action="login-submit" to the "submit" button
 */
export function initializeLogin() {
    document.removeEventListener('click', handleLoginSubmitClick);
    document.addEventListener('click', handleLoginSubmitClick);
}
