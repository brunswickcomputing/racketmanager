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

/**
 * Perform the entry request
 * @param {Event} [event]
 * @param {string} type - e.g. 'tournament' | 'league' | 'cup'
 */
export async function entryRequest(event, type) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    if (!type) return;

    const entryDetails = document.querySelector(ENTRY_DETAILS);
    const alertField = document.querySelector(ALERT_FIELD);
    const alertText = document.querySelector(ALERT_TEXT);
    const submitButton = document.querySelector(SUBMIT_BUTTON);
    const formEl = document.querySelector(FORM_ID);

    // UI state prep
    if (entryDetails) entryDetails.classList.add('is-loading');
    if (alertField) {
        alertField.classList.remove('alert--success', 'alert--warning', 'alert--info', 'alert--danger');
        alertField.style.display = 'none';
    }
    if (alertText) alertText.innerHTML = '';
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback, .invalid-tooltip').forEach((el) => {
        if ('value' in el) el.value = '';
        el.textContent = '';
    });
    if (submitButton) submitButton.style.display = 'none';

    // Build form payload
    const params = new URLSearchParams();
    if (formEl) {
        const formData = new FormData(formEl);
        for (const [k, v] of formData.entries()) {
            params.append(k, v);
        }
    }
    params.set('action', `racketmanager_${type}_entry`);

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

        if (!res.ok || (response && response.success === false)) {
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, ALERT_TEXT, ALERT_FIELD);
        } else {
            let msg;
            let msgType;
            if (Array.isArray(response?.data)) {
                msg = response.data[0];
                msgType = response.data[1];
                // Optional redirect link
                if (response.data[2]) {
                    const link = response.data[3];
                    if (link) {
                        try {
                            globalThis.location = link;
                        } catch (e) {
                            console.error(e);
                        }
                    }
                }
            } else {
                msg = response?.data;
                msgType = 'success';
            }
            const msgClass = `alert--${msgType}`;
            if (alertField) alertField.classList.add(msgClass);
            if (alertText) alertText.innerHTML = msg ?? '';
        }
    } catch (err) {
        handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
    } finally {
        if (alertField) alertField.style.display = '';
        const acceptance = document.querySelector(ACCEPTANCE);
        if (acceptance) {
            acceptance.checked = false;
        }
        if (entryDetails) entryDetails.classList.remove('is-loading');
    }
}

let entryRequestInitialized = false;

function handleEntryRequestClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const btn = e.target.closest('[data-action="entry-submit"]');
    if (!btn) return;
    const type = btn.dataset?.type || btn.getAttribute('data-type');
    return entryRequest(e, type);
}

/**
 * Initialize delegated handler for entry submit
 */
export function initializeEntryRequest() {
    if (!entryRequestInitialized) {
        document.addEventListener('click', handleEntryRequestClick);
        entryRequestInitialized = true;
    }
}
