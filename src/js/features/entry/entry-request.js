/**
 * Entry Request - Modularized
 * Replaces legacy Racketmanager.entryRequest and removes dependency on js/entry-link.js
 */

import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { getAjaxUrl } from '../../config/ajax-config.js';

const FORM_ID = '#form-entry';
const ENTRY_DETAILS = '#entry-details';
const ALERT_FIELD = '#entryAlert';
const ALERT_TEXT = '#entryAlertResponse';
const SUBMIT_BUTTON = '#entrySubmit';
const ACCEPTANCE = '#acceptance';

const ALERT_MODIFIER_CLASSES = ['alert--success', 'alert--warning', 'alert--info', 'alert--danger'];

/**
 * @typedef {object} EntryRequestElements
 * @property {HTMLElement|Element|null} [entryDetails]
 * @property {HTMLElement|Element|null} [alertField]
 * @property {HTMLElement|Element|null} [alertText]
 * @property {HTMLElement|Element|null} [submitButton]
 */

/**
 * Reset form validation error classes and messages
 */
function resetValidationState() {
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback, .invalid-tooltip').forEach((el) => {
        if ('value' in el) {el.value = '';}
        el.textContent = '';
    });
}

/**
 * Prepare UI elements for an in-flight entry request
 * @param {EntryRequestElements} elements
 */
function prepareUiState({ entryDetails, alertField, alertText, submitButton }) {
    if (entryDetails) {entryDetails.classList.add('is-loading');}
    if (alertField) {
        alertField.classList.remove(...ALERT_MODIFIER_CLASSES);
        alertField.style.display = 'none';
    }
    if (alertText) {alertText.innerHTML = '';}
    resetValidationState();
    if (submitButton) {submitButton.style.display = 'none';}
}

/**
 * Restore UI elements once an entry request concludes
 * @param {EntryRequestElements} elements
 */
function cleanupUiState({ alertField, entryDetails }) {
    if (alertField) {alertField.style.display = '';}
    const acceptance = /** @type {HTMLInputElement|null} */ (document.querySelector(ACCEPTANCE));
    if (acceptance) {
        acceptance.checked = false;
    }
    if (entryDetails) {entryDetails.classList.remove('is-loading');}
}

/**
 * Build URL-encoded form parameters for the entry request
 * @param {HTMLFormElement|null} formEl
 * @param {string} type
 * @returns {URLSearchParams}
 */
function buildEntryPayload(formEl, type) {
    const params = formEl ? new URLSearchParams(new FormData(formEl)) : new URLSearchParams();
    params.set('action', `racketmanager_${type}_entry`);
    return params;
}

/**
 * Handle successful entry response payload and execute optional navigation
 * @param {*} data
 * @param {HTMLElement|Element|null} alertField
 * @param {HTMLElement|Element|null} alertText
 */
function handleEntrySuccess(data, alertField, alertText) {
    let msg = data;
    let msgType = 'success';

    if (Array.isArray(data)) {
        const [message, type, shouldRedirect, redirectUrl] = data;
        msg = message;
        msgType = type || 'success';

        if (shouldRedirect && redirectUrl) {
            try {
                globalThis.location = redirectUrl;
            } catch (err) {
                console.error(err);
            }
        }
    }

    if (alertField) {alertField.classList.add(`alert--${msgType}`);}
    if (alertText) {alertText.innerHTML = msg ?? '';}
}

/**
 * Perform the entry request
 * @param {Event} [event]
 * @param {string} type - e.g. 'tournament' | 'league' | 'cup'
 */
export async function entryRequest(event, type) {
    if (event?.preventDefault) {
        event.preventDefault();
    }
    if (!type) {return;}

    /** @type {EntryRequestElements} */
    const elements = {
        entryDetails: /** @type {HTMLElement|null} */ (document.querySelector(ENTRY_DETAILS)),
        alertField: /** @type {HTMLElement|null} */ (document.querySelector(ALERT_FIELD)),
        alertText: /** @type {HTMLElement|null} */ (document.querySelector(ALERT_TEXT)),
        submitButton: /** @type {HTMLElement|null} */ (document.querySelector(SUBMIT_BUTTON)),
    };
    const formEl = /** @type {HTMLFormElement|null} */ (document.querySelector(FORM_ID));

    prepareUiState(elements);
    const payload = buildEntryPayload(formEl, type);

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: payload.toString(),
        });

        const response = await res.json().catch(() => null);

        if (!res.ok || response?.success === false) {
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, ALERT_TEXT, ALERT_FIELD);
        } else {
            handleEntrySuccess(response?.data, elements.alertField, elements.alertText);
        }
    } catch (err) {
        handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
    } finally {
        cleanupUiState(elements);
    }
}

let entryRequestInitialized = false;

function handleEntryRequestClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const btn = e.target.closest('[data-action="entry-submit"]');
    if (!btn) {return;}
    const type = btn.dataset?.type || btn.dataset.type;
    return entryRequest(e, type);
}

/**
 * Initialise delegated handler for entry submit
 */
export function initializeEntryRequest() {
    if (!entryRequestInitialized) {
        document.addEventListener('click', handleEntryRequestClick);
        entryRequestInitialized = true;
    }
}
