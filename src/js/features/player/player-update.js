import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Player Update Feature
 * Modularized version of legacy Racketmanager.updatePlayer
 */

const SELECTORS = {
    SUBMIT_BUTTON: '#updatePlayerSubmit',
    ALERT_FIELD: '#playerUpdateResponse',
    ALERT_TEXT_FIELD: '#playerUpdateResponseText',
    INVALID_FIELDS: '.is-invalid',
    INVALID_FEEDBACK: '.invalid-feedback',
};

const ALERT_CLASSES = ['alert--success', 'alert--warning', 'alert--danger'];
const UPDATE_ACTION = 'racketmanager_update_player';

/**
 * Reset UI alert messages, response contents, and validation error states.
 * @param {object} elements
 * @param {HTMLElement|null} elements.submitButton
 * @param {HTMLElement|null} elements.alertField
 * @param {HTMLElement|null} elements.alertTextField
 */
function resetUi({ submitButton, alertField, alertTextField }) {
    if (submitButton) {submitButton.style.display = 'none';}
    if (alertField) {
        alertField.classList.remove(...ALERT_CLASSES);
        alertField.style.display = 'none';
    }
    if (alertTextField) {alertTextField.innerHTML = '';}
    document.querySelectorAll(SELECTORS.INVALID_FIELDS).forEach((el) => el.classList.remove('is-invalid'));
    document.querySelectorAll(SELECTORS.INVALID_FEEDBACK).forEach((el) => {
        if ('value' in el) {el.value = '';}
        el.textContent = '';
    });
}

/**
 * Render success response into the alert container.
 * @param {object} [data]
 * @param {object} elements
 * @param {HTMLElement|null} elements.alertField
 * @param {HTMLElement|null} elements.alertTextField
 */
function displaySuccess(data, { alertField, alertTextField }) {
    const alertClass = data?.state ? `alert--${data.state}` : 'alert--success';
    if (alertField) {alertField.classList.add(alertClass);}
    if (alertTextField) {alertTextField.innerHTML = data?.msg ?? '';}
}

/**
 * Perform player update via AJAX.
 * @param {Event} [e] - click event
 * @param {HTMLElement} link - button inside a form; expects link.form.id
 * @returns {Promise<boolean>}
 */
export async function updatePlayer(e, link) {
    if (e && typeof e.preventDefault === 'function') {e.preventDefault();}

    if (!link?.form?.id) {
        console.error('updatePlayer: invalid link/form');
        return false;
    }

    const elements = {
        submitButton: /** @type {HTMLElement|null} */ document.querySelector(SELECTORS.SUBMIT_BUTTON),
        alertField: /** @type {HTMLElement|null} */ document.querySelector(SELECTORS.ALERT_FIELD),
        alertTextField: /** @type {HTMLElement|null} */ document.querySelector(SELECTORS.ALERT_TEXT_FIELD),
    };

    resetUi(elements);

    const params = new URLSearchParams(new FormData(link.form));
    params.set('action', UPDATE_ACTION);

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        const response = await res.json().catch(() => null);

        if (!res.ok || (response?.success === false)) {
            const errorPayload = response || { status: res.status, statusText: res.statusText };
            handleAjaxError(errorPayload, elements.alertTextField, elements.alertField);
        } else {
            displaySuccess(response?.data, elements);
        }
    } catch (err) {
        handleAjaxError(err, elements.alertTextField, elements.alertField);
    } finally {
        if (elements.alertField) {elements.alertField.style.display = '';}
        if (elements.submitButton) {elements.submitButton.style.display = '';}
    }

    return false;
}

let playerUpdateInitialized = false;

function handlePlayerUpdateClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const btn = e.target.closest('#updatePlayerSubmit');
    if (!btn) {return;}
    return updatePlayer(e, btn);
}

/**
 * Initialise feature: bind click to #updatePlayerSubmit.
 */
export function initializePlayerUpdate() {
    if (!playerUpdateInitialized) {
        document.addEventListener('click', handlePlayerUpdateClick);
        playerUpdateInitialized = true;
    }
}
