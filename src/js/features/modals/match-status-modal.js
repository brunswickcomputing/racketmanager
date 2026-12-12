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
 * Match status request parameter builder.
 *
 * @param {number|string} matchId
 * @returns {URLSearchParams}
 */
function buildMatchStatusParams(matchId) {
    const matchStatus = document.getElementById('match_status')?.value || '';
    return new URLSearchParams({
        match_id: String(matchId),
        modal: 'scoreStatusModal',
        match_status: String(matchStatus),
        action: 'racketmanager_match_status',
        security: getAjaxNonce(),
    });
}

/**
 * Reset header error display.
 */
function resetHeaderError() {
    const headerAlert = document.querySelector(HEADER_ALERT_ID);
    if (headerAlert) {
        headerAlert.style.display = 'none';
    }
}

/**
 * Display an error message in the header alert container.
 *
 * @param {string} message
 */
function displayHeaderError(message) {
    const headerResponseText = document.querySelector(HEADER_RESPONSE_TEXT_ID);
    if (headerResponseText) {
        headerResponseText.textContent = message;
    }
    const headerAlert = document.querySelector(HEADER_ALERT_ID);
    if (headerAlert) {
        headerAlert.style.display = '';
    }
}

/**
 * Extract an error message from a fetch error or server response string.
 *
 * @param {Error|string} source
 * @param {boolean} [isNetworkError=false]
 * @returns {string}
 */
function extractErrorMessage(source, isNetworkError = false) {
    const DEFAULT_ERROR = 'An error occurred';
    const rawText = source instanceof Error ? source.message : source;
    if (!rawText) {return DEFAULT_ERROR;}

    try {
        const parsed = JSON.parse(rawText);
        return parsed?.message || parsed?.data?.message || (isNetworkError ? rawText : DEFAULT_ERROR);
    } catch (_) {
        // Return default error message if parsing fails
        return isNetworkError ? rawText : DEFAULT_ERROR;
    }
}

/**
 * Clear modal content and dispose any previous Bootstrap modal instance.
 *
 * @param {HTMLElement|null} modalEl
 */
function resetModal(modalEl) {
    if (!modalEl) {return;}
    destroyAutocompletesInContainer(modalEl);
    disposeModal(modalEl);
    modalEl.innerHTML = '';
}

/**
 * Populate and display the content modal, then dispatch content loaded event.
 *
 * @param {HTMLElement|null} modalEl
 * @param {string} content
 */
function renderModalContent(modalEl, content) {
    if (!modalEl) {return;}
    destroyAutocompletesInContainer(modalEl);
    modalEl.innerHTML = content;
    modalEl.style.display = '';
    showModal(SCORE_STATUS_MODAL);
    dispatchContentLoaded(modalEl);
}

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

    try {
        showModal(LOADING_MODAL);
    } catch (e) {
        console.error(e);
    }

    resetHeaderError();

    const modalEl = document.querySelector(SCORE_STATUS_MODAL);
    resetModal(modalEl);

    const params = buildMatchStatusParams(matchId);
    let response;
    let responseText;
    let fetchError = null;

    try {
        response = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });
        responseText = await response.text();
    } catch (error) {
        fetchError = error;
    } finally {
        try {
            await hideModalAsync(LOADING_MODAL);
        } catch (e) {
            console.error(e);
        }
    }

    if (fetchError) {
        displayHeaderError(extractErrorMessage(fetchError, true));
        return;
    }

    if (!response.ok) {
        displayHeaderError(extractErrorMessage(responseText, false));
        return;
    }

    renderModalContent(modalEl, responseText);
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
