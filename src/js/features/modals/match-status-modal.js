/**
 * Match Status Modal
 * Modularized from legacy Racketmanager.statusModal
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { showModal, hideModalAsync, disposeModal } from './modal-utils.js';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const SCORE_STATUS_MODAL = '#scoreStatusModal';
const HEADER_ALERT_ID = '#headerResponse';
const HEADER_RESPONSE_TEXT_ID = '#headerResponseResponse';

/**
 * Open the match status modal.
 * Mirrors legacy behaviour while using modular utilities and native fetch.
 *
 * @param {Event} event
 * @param {number|string} matchId
 */
export async function openMatchStatusModal(event, matchId) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    // Show loading modal
    try {
        showModal(LOADING_MODAL);
    } catch (e) { console.error(e); }

    // Reset header error
    const headerAlert = document.querySelector(HEADER_ALERT_ID);
    if (headerAlert) {
        headerAlert.style.display = 'none';
    }

    // Build parameters
    const matchStatus = document.getElementById('match_status')?.value || '';
    const params = new URLSearchParams({
        match_id: String(matchId),
        modal: 'scoreStatusModal',
        match_status: String(matchStatus),
        action: 'racketmanager_match_status',
        security: getAjaxNonce(),
    });

    // Clear modal content and dispose any previous instance
    const modalEl = document.querySelector(SCORE_STATUS_MODAL);
    if (modalEl) {
        destroyAutocompletesInContainer(modalEl);
        disposeModal(modalEl);
        modalEl.innerHTML = '';
    }

    let res;
    let responseText;
    let fetchError = null;

    try {
        res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        responseText = await res.text();
    } catch (error) {
        fetchError = error;
    }

    // ALWAYS hide loading modal before showing content modal or reporting error
    try {
        await hideModalAsync(LOADING_MODAL);
    } catch (e) { console.error(e); }

    if (fetchError) {
        let errorMsg = 'An error occurred';
        if (fetchError?.message) {
            try {
                const parsed = JSON.parse(fetchError.message);
                errorMsg = parsed?.message || fetchError.message;
            } catch (_) {
                errorMsg = fetchError.message;
            }
        }
        const headerResponseText = document.querySelector(HEADER_RESPONSE_TEXT_ID);
        if (headerResponseText) {
            headerResponseText.textContent = errorMsg;
        }
        if (headerAlert) {
            headerAlert.style.display = '';
        }
        return;
    }

    if (!res.ok) {
        let errorMsg = 'An error occurred';
        try {
            const parsed = JSON.parse(responseText);
            if (parsed?.message) errorMsg = parsed.message;
            else if (parsed?.data?.message) errorMsg = parsed.data.message;
        } catch (_) {
            // Non-JSON response text; fallback to default error message
        }

        const headerResponseText = document.querySelector(HEADER_RESPONSE_TEXT_ID);
        if (headerResponseText) {
            headerResponseText.textContent = errorMsg;
        }
        if (headerAlert) {
            headerAlert.style.display = '';
        }
        return;
    }

    if (modalEl) {
        destroyAutocompletesInContainer(modalEl);
        modalEl.innerHTML = responseText;
        modalEl.style.display = '';
        showModal(SCORE_STATUS_MODAL);
        dispatchContentLoaded(modalEl);
    }
}

function handleMatchStatusClick(e) {
    const trigger = e.target?.closest?.('[data-action="open-match-status-modal"]');
    if (trigger) {
        const matchId = trigger.dataset.matchId;
        return openMatchStatusModal(e, matchId);
    }
}

/**
 * Initialise the match status modal feature.
 */
export function initializeMatchStatusModal() {
    document.removeEventListener('click', handleMatchStatusClick);
    document.addEventListener('click', handleMatchStatusClick);
}
