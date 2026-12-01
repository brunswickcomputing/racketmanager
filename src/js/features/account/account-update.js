import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Account Update Feature
 * Modularized version of Racketmanager.accountUpdate
 */

const SELECTORS = {
    ALERT: '#userAlert',
    ALERT_RESPONSE: '#userAlertResponse',
    LOADING: '#accountUpdateModule',
    FORM: '#memberAccountForm',
    INVALID_FIELDS: '.is-invalid'
};

const ALERT_CLASSES = ['alert--success', 'alert--warning', 'alert--danger'];
const UPDATE_ACTION = 'racketmanager_update_account';

/**
 * @typedef {object} AccountUpdateElements
 * @property {HTMLElement|null} [alertEl]
 * @property {HTMLElement|null} [alertResponseEl]
 * @property {HTMLElement|null} [loadingEl]
 * @property {HTMLElement|null} [notifyEl]
 */

/**
 * Resolve the target form element from the trigger link or DOM fallback.
 *
 * @param {HTMLElement|null} link
 * @returns {HTMLFormElement|null}
 */
function resolveForm(link) {
    return link?.form || (typeof link?.closest === 'function' ? link.closest('form') : null) || /** @type {HTMLFormElement|null} */ (document.querySelector(SELECTORS.FORM));
}

/**
 * Reset UI alert messages, response contents, and validation error states.
 *
 * @param {AccountUpdateElements} elements
 */
function resetUi({ alertEl, alertResponseEl }) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove(...ALERT_CLASSES);
    }
    if (alertResponseEl) {
        alertResponseEl.innerHTML = '';
        if ('value' in alertResponseEl) {
            alertResponseEl.value = '';
        }
    }
    document.querySelectorAll(SELECTORS.INVALID_FIELDS).forEach((el) => {
        el.classList.remove('is-invalid');
    });
}

/**
 * Toggle the loading indicator and visibility of the form container.
 *
 * @param {AccountUpdateElements} elements
 * @param {boolean} isLoading
 */
function toggleLoading({ loadingEl, notifyEl }, isLoading) {
    if (loadingEl) {
        loadingEl.classList.toggle('is-loading', isLoading);
    }
    if (notifyEl) {
        notifyEl.style.display = isLoading ? 'none' : '';
    }
}

/**
 * Render success response into the alert container.
 *
 * @param {object} [data]
 * @param {AccountUpdateElements} elements
 */
function displaySuccess(data, { alertEl, alertResponseEl }) {
    if (alertResponseEl) {
        alertResponseEl.innerHTML = data?.msg || '';
    }
    if (data?.class && alertEl) {
        alertEl.classList.add(`alert--${data.class}`);
    }
}

/**
 * Perform account update via AJAX.
 * Mirrors legacy behaviour used by templates (form-member-account.php).
 *
 * @param {Event} e - The event from the click/submit handler.
 * @param {HTMLElement} link - The triggering element; expected to have a form property.
 */
export async function accountUpdate(e, link) {
    if (typeof e?.preventDefault === 'function') {
        e.preventDefault();
    }

    /** @type {AccountUpdateElements} */
    const elements = {
        alertEl: /** @type {HTMLElement|null} */ (document.querySelector(SELECTORS.ALERT)),
        alertResponseEl: /** @type {HTMLElement|null} */ (document.querySelector(SELECTORS.ALERT_RESPONSE)),
        loadingEl: /** @type {HTMLElement|null} */ (document.querySelector(SELECTORS.LOADING)),
        notifyEl: /** @type {HTMLElement|null} */ (document.querySelector(SELECTORS.FORM))
    };

    resetUi(elements);
    toggleLoading(elements, true);

    const form = resolveForm(link);
    const params = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams();
    params.set('action', UPDATE_ACTION);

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
            const errorPayload = json || { status: res.status, statusText: res.statusText };
            handleAjaxError(errorPayload, SELECTORS.ALERT_RESPONSE, SELECTORS.ALERT);
        } else {
            displaySuccess(json.data, elements);
        }
    } catch (err) {
        handleAjaxError(err, SELECTORS.ALERT_RESPONSE, SELECTORS.ALERT);
    } finally {
        toggleLoading(elements, false);
        if (elements.alertEl) {
            elements.alertEl.style.display = '';
        }
    }
}
function handleAccountButtonClick(e) {
    const btn = e.target?.closest?.('#memberAccountButton');
    if (btn) {
        void accountUpdate(e, btn);
    }
}

/**
 * Initialise feature: expose accountUpdate on global Racketmanager for templates relying on it.
 */
export function initializeAccountUpdate() {
    document.removeEventListener('click', handleAccountButtonClick);
    document.addEventListener('click', handleAccountButtonClick);
}
