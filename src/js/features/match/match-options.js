/**
 * Match Options (Phase 10 - Stage 2)
 * Modularized implementation of legacy Racketmanager.matchOptions
 * - Opens a modal with match options like schedule, switch home/away, reset result
 * - Uses centralised AJAX utilities and error handling
 * - Delegated handlers on document for dynamic content
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { showModal, hideModalAsync, disposeModal } from '../modals';
import { fetchWithTelemetry } from '../telemetry';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const MATCH_MODAL = '#matchModal';
const HEADER_ALERT = '#headerResponse';
const HEADER_ALERT_TEXT = '#headerResponseResponse';

/**
 * Ensure match and score modals reside directly under 'document.body'
 */
function ensureModalsAttachedToBody() {
    document.querySelectorAll('#matchModal, #scoreModal').forEach((modal) => {
        if (modal.parentElement && modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
    });
}

/**
 * Reset header alert visibility and content
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} alertTextEl
 */
function resetHeaderAlert(alertEl, alertTextEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
    }
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }
}

/**
 * Show error message in header alert element
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} alertTextEl
 * @param {string} message
 */
function showHeaderErrorMessage(alertEl, alertTextEl, message) {
    if (alertTextEl) {
        alertTextEl.innerHTML = message;
    }
    if (alertEl) {
        alertEl.style.display = '';
    }
}

/**
 * Handle HTTP response error by parsing JSON message or delegating to handleAjaxError
 * @param {Response} res
 * @param {string} responseText
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} alertTextEl
 */
function handleResponseError(res, responseText, alertEl, alertTextEl) {
    try {
        const data = JSON.parse(responseText);
        const message = data.message || data.msg || 'An error occurred';
        showHeaderErrorMessage(alertEl, alertTextEl, message);
    } catch (_) {
        // Use standard error handling
        handleAjaxError(
            { status: res.status, statusText: res.statusText, responseText },
            HEADER_ALERT_TEXT,
            HEADER_ALERT
        );
        if (alertEl) {
            alertEl.style.display = '';
        }
    }
}

/**
 * Populate and display match option modal with rendered content
 * @param {HTMLElement} modalEl
 * @param {string} content
 */
function renderModalContent(modalEl, content) {
    destroyAutocompletesInContainer(modalEl);
    disposeModal(modalEl);
    modalEl.innerHTML = content;
    dispatchContentLoaded(modalEl);
    showModal(modalEl);
}

/**
 * Build URLSearchParams payload for match option AJAX request
 * @param {number|string} matchId
 * @param {string} optionKey
 * @returns {URLSearchParams}
 */
function buildMatchOptionParams(matchId, optionKey) {
    const params = new URLSearchParams();
    params.set('match_id', String(matchId));
    params.set('modal', 'matchModal');
    params.set('option', optionKey);
    params.set('action', 'racketmanager_match_option');
    params.set('security', getAjaxNonce());
    return params;
}

/**
 * Open match options modal for a given match and option
 * @param {Event} [event]
 * @param {number|string} matchId
 * @param {string} optionKey
 */
export async function openMatchOptions(event, matchId, optionKey) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    if (!matchId || !optionKey) {
        return;
    }

    showModal(LOADING_MODAL);
    ensureModalsAttachedToBody();

    const headerAlert = document.querySelector(HEADER_ALERT);
    const headerAlertText = document.querySelector(HEADER_ALERT_TEXT);
    resetHeaderAlert(headerAlert, headerAlertText);

    const modalEl = document.querySelector(MATCH_MODAL);
    if (modalEl && 'value' in modalEl) {
        modalEl.value = '';
    }

    let res;
    let text = '';
    let fetchError = null;

    try {
        const params = buildMatchOptionParams(matchId, optionKey);
        res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });
        text = await res.text();
    } catch (err) {
        fetchError = err;
    } finally {
        try {
            await hideModalAsync(LOADING_MODAL);
        } catch (_) { /* best-effort: ignore */ }
    }

    if (fetchError) {
        handleAjaxError(fetchError, HEADER_ALERT_TEXT, HEADER_ALERT);
        if (headerAlert) {
            headerAlert.style.display = '';
        }
        return;
    }

    if (!res.ok) {
        handleResponseError(res, text, headerAlert, headerAlertText);
        return;
    }

    if (modalEl) {
        renderModalContent(modalEl, text);
    }
}

let matchOptionsInitialized = false;

function handleMatchOptionClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const link = e.target.closest('.matchOptionLink');
  if (!link) {return;}
  const matchId = link.dataset?.matchId || link.dataset.matchId;
  const optionKey = link.dataset?.matchOption || link.dataset.matchOption;
  return openMatchOptions(e, matchId, optionKey);
}

/**
 * Initialise delegated handlers for match options links in header menus
 */
export function initializeMatchOptions() {
  if (!matchOptionsInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleMatchOptionClick);
    matchOptionsInitialized = true;
  }
}
