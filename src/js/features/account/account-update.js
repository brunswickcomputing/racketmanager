import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Account Update Feature
 * Modularized version of Racketmanager.accountUpdate
 */

/**
 * Perform account update via AJAX.
 * Mirrors legacy behavior used by templates (form-member-account.php).
 *
 * @param {Event} e - The event from the click/submit handler.
 * @param {HTMLElement} link - The triggering element; expected to have a form property.
 */
export async function accountUpdate(e, link) {
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
    }

    const alertField = '#userAlert';
    const alertResponseField = '#userAlertResponse';
    const loadingField = '#accountUpdateModule';
    const notifyField = '#memberAccountForm';

    const alertEl = document.querySelector(alertField);
    const alertResponseEl = document.querySelector(alertResponseField);
    const loadingEl = document.querySelector(loadingField);
    const notifyEl = document.querySelector(notifyField);

    // Reset UI
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (alertResponseEl) {
        alertResponseEl.innerHTML = '';
        if ('value' in alertResponseEl) {
            alertResponseEl.value = '';
        }
    }
    document.querySelectorAll('.is-invalid').forEach((el) => {
        el.classList.remove('is-invalid');
    });

    // Show loading
    if (loadingEl) {
        loadingEl.classList.add('is-loading');
    }
    if (notifyEl) {
        notifyEl.style.display = 'none';
    }

    const form = link?.form || (link?.closest ? link.closest('form') : null) || document.querySelector('form#memberAccountForm');
    const params = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams();
    params.set('action', 'racketmanager_update_account');

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: params.toString()
        });

        const json = await res.json().catch(() => null);
        if (!res.ok || (json && json.success === false)) {
            const err = new Error(json?.data?.msg || json?.data || res.statusText || 'Account update failed');
            err.response = json || { statusText: res.statusText };
            err.responseJSON = json;
            err.statusText = res.statusText;
            throw err;
        }

        const data = json.data;
        const msg = data?.msg || '';
        if (alertResponseEl) {
            alertResponseEl.innerHTML = msg;
        }
        if (data?.class && alertEl) {
            alertEl.classList.add('alert--' + data.class);
        }
    } catch (err) {
        handleAjaxError(err.responseJSON || err.response || err, alertResponseField, alertField);
    } finally {
        if (alertEl) {
            alertEl.style.display = '';
        }
        if (notifyEl) {
            notifyEl.style.display = '';
        }
        if (loadingEl) {
            loadingEl.classList.remove('is-loading');
        }
    }
}

function handleAccountButtonClick(e) {
    const btn = e.target?.closest?.('#memberAccountButton');
    if (btn) {
        accountUpdate(e, btn);
    }
}

/**
 * Initialize feature: expose accountUpdate on global Racketmanager for templates relying on it.
 */
export function initializeAccountUpdate() {
    document.removeEventListener('click', handleAccountButtonClick);
    document.addEventListener('click', handleAccountButtonClick);
}
