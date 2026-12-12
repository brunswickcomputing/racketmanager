/**
 * Reset Match Result - Modularized
 * Mirrors legacy Racketmanager.resetMatchResult
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from '../modals';
import { fetchWithTelemetry } from '../telemetry';
import { matchHeader } from './match-header.js';
import { resetMatchScoresByFormId } from './reset-match-scores.js';

const ALERT_MATCH = '#matchAlert';
const ALERT_MATCH_TEXT = '#matchAlertResponse';
const ALERT_OPTIONS = '#matchOptionsAlert';
const ALERT_OPTIONS_TEXT = '#alertMatchOptionsResponse';
const ALERT_RESET = '#matchResetAlert';
const ALERT_RESET_TEXT = '#alertMatchResetResponse';

/**
 * Reset visibility and state modifiers on an alert container
 * @param {HTMLElement|null} alertEl
 */
function resetAlertElement(alertEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
}

/**
 * Handle and display AJAX error message and alert container
 * @param {Object} error
 * @param {HTMLElement|null} alertEl
 * @param {string} textSelector
 * @param {string} containerSelector
 */
function displayResetError(error, alertEl, textSelector, containerSelector) {
    handleAjaxError(error, textSelector, containerSelector);
    if (alertEl) {
        alertEl.style.display = '';
    }
}

/**
 * Display success alert and update message text
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} textEl
 * @param {string} [message='']
 */
function displaySuccessAlert(alertEl, textEl, message = '') {
    if (alertEl) {
        alertEl.classList.add('alert--success');
        alertEl.style.display = '';
    }
    if (textEl) {
        textEl.innerHTML = message;
    }
}

/**
 * Safely hide a modal by selector
 * @param {string|null} modalSelector
 */
function safelyHideModal(modalSelector) {
    if (modalSelector) {
        try {
            hideModal(modalSelector);
        } catch (e) {
            console.error(e);
        }
    }
}

/**
 * Reset visible candidate score input forms for a match
 * @param {string|number|undefined} matchId
 */
function resetRelatedMatchForms(matchId) {
    const candidateIds = [`form-match-${matchId}`, 'match-view', 'match'];
    candidateIds.forEach((id) => {
        if (document.getElementById(id)) {
            resetMatchScoresByFormId(id);
        }
    });
}

/**
 * Safely update browser URL state without throwing
 * @param {string|undefined} linkUrl
 */
function updateBrowserUrl(linkUrl) {
    if (linkUrl && history.replaceState) {
        try {
            history.replaceState('', document.title, linkUrl);
        } catch (e) {
            console.error(e);
        }
    }
}

/**
 * Submit reset match result
 * @param {HTMLElement} link - Button inside the form
 * @param {boolean} isTournament - indicates tournament page variant
 */
export async function resetMatchResult(link, isTournament = false) {
    if (!link?.form) {return;}

    const resultAlertSelector = isTournament ? ALERT_MATCH : ALERT_OPTIONS;
    const resultAlertTextSelector = isTournament ? ALERT_MATCH_TEXT : ALERT_OPTIONS_TEXT;
    const errorAlertSelector = ALERT_RESET;
    const errorAlertTextSelector = ALERT_RESET_TEXT;

    const resultAlertEl = document.querySelector(resultAlertSelector);
    const resultAlertTextEl = document.querySelector(resultAlertTextSelector);
    const errorAlertEl = document.querySelector(errorAlertSelector);

    resetAlertElement(resultAlertEl);
    resetAlertElement(errorAlertEl);
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const params = new URLSearchParams(new FormData(link.form));
    params.set('action', 'racketmanager_reset_fixture_result');

    try {
        const res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        const data = await res.json().catch(() => null);

        if (!res.ok || data?.success === false) {
            const errorData = data || { status: res.status, statusText: res.statusText };
            displayResetError(errorData, errorAlertEl, errorAlertTextSelector, errorAlertSelector);
            return;
        }

        const payload = data?.data || {};
        displaySuccessAlert(resultAlertEl, resultAlertTextEl, payload.msg);
        safelyHideModal(payload.modal ? `#${payload.modal}` : null);
        void matchHeader(payload.match_id);
        resetRelatedMatchForms(payload.match_id);
        updateBrowserUrl(payload.link);
    } catch (err) {
        displayResetError(err, errorAlertEl, errorAlertTextSelector, errorAlertSelector);
    }
}

let resetMatchResultInitialized = false;

function handleResetMatchResultClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const link = e.target.closest('[data-action="reset-match-result"]');
  if (!link) {return;}
  if (typeof e.preventDefault === 'function') {
    e.preventDefault();
  }
  const isTournament = link.dataset?.isTournament === 'true';
  return resetMatchResult(link, isTournament);
}

export function initializeResetMatchResult() {
  if (!resetMatchResultInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleResetMatchResultClick);
    resetMatchResultInitialized = true;
  }
}
