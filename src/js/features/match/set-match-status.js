/**
 * Set Match Status - Modularized
 * Mirrors legacy Racketmanager.setMatchStatus behaviour using architecture guidelines.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setRubberStatusMessages, setRubberStatusClasses, setTeamMessage } from './rubber-status-ui.js';
import { hideModal } from '../modals';
import { fetchWithTelemetry } from '../telemetry';

/**
 * Update status messages, classes, and values across rubbers
 * @param {number} numRubbers
 * @param {Array<[string, string]>} statusMessages
 * @param {Array<[string, string]>} statusClasses
 * @param {string} scoreStatus
 */
function updateRubbersStatusUI(numRubbers, statusMessages, statusClasses, scoreStatus) {
    for (let x = 1; x <= numRubbers; x++) {
        const rubberNumber = x;
        setRubberStatusMessages(rubberNumber, statusMessages);
        setRubberStatusClasses(rubberNumber, statusClasses);
        const matchStatusRef = document.querySelector(`#match_status_${rubberNumber}`);
        if (matchStatusRef) {
            matchStatusRef.value = scoreStatus;
            matchStatusRef.setAttribute('value', scoreStatus);
        }
    }
}

/**
 * Update singles or non-rubber team messages and status classes
 * @param {Array<[string, string]>} statusMessages
 * @param {Array<[string, string]>} statusClasses
 */
function updateSinglesStatusUI(statusMessages, statusClasses) {
    for (const [teamRef, teamMessage] of statusMessages) {
        const messageRef = `#match-message-${teamRef}`;
        setTeamMessage(messageRef, teamMessage);
    }
    for (const [teamRef, teamClass] of statusClasses) {
        const statusRef = `#match-status-${teamRef}`;
        const statusEl = document.querySelector(statusRef);
        if (statusEl) {
            statusEl.classList.remove('winner', 'loser', 'tie');
            if (teamClass) {
                teamClass.split(/\s+/).filter(Boolean).forEach((c) => statusEl.classList.add(c));
            }
        }
    }
}

function hideStatusModal(modalId) {
    if (!modalId) {
        return;
    }
    const modal = `#${modalId}`;
    try {
        hideModal(modal);
    } catch (e) {
        console.error(e);
    }
}

const ACTION_SET_FIXTURE_STATUS = 'racketmanager_set_fixture_status';
const SELECTOR_SPLASH_BLOCK = '#splashBlockMatch';
const SELECTOR_RESPONSE_ALERT = '#matchStatusResponse';
const SELECTOR_RESPONSE_ALERT_TEXT = '#matchStatusResponseText';
const SELECTOR_MATCH_STATUS = '#match_status';
const SELECTOR_INVALID = '.is-invalid';
const CLASS_LOADING = 'is-loading';
const CLASS_INVALID = 'is-invalid';

const REQUEST_HEADERS = {
    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
    'X-Requested-With': 'XMLHttpRequest',
};

/**
 * Toggle loading state on the splash container.
 * @param {Element|null} splashBlock
 * @param {boolean} isLoading
 */
function toggleLoading(splashBlock, isLoading) {
    if (splashBlock) {
        splashBlock.classList.toggle(CLASS_LOADING, isLoading);
    }
}

/**
 * Reset error and response UI elements before submission.
 * @param {HTMLElement|null} notifyField
 * @param {HTMLElement|null} alertTextField
 */
function resetResponseFeedback(notifyField, alertTextField) {
    if (notifyField) {
        notifyField.style.display = 'none';
    }
    if (alertTextField) {
        alertTextField.innerHTML = '';
    }
    document.querySelectorAll(SELECTOR_INVALID).forEach((el) => el.classList.remove(CLASS_INVALID));
}

/**
 * Build URLSearchParams from form and append the target action.
 * @param {HTMLFormElement} form
 * @returns {URLSearchParams}
 */
function serializeStatusFormData(form) {
    const params = new URLSearchParams(new FormData(form));
    params.set('action', ACTION_SET_FIXTURE_STATUS);
    return params;
}

/**
 * Display AJAX error and restore response alert container visibility.
 * @param {unknown} error
 * @param {HTMLElement|null} alertTextField
 * @param {HTMLElement|null} notifyField
 */
function displayStatusError(error, alertTextField, notifyField) {
    handleAjaxError(
        error,
        alertTextField || SELECTOR_RESPONSE_ALERT_TEXT,
        notifyField || SELECTOR_RESPONSE_ALERT
    );
    if (notifyField) {
        notifyField.style.display = '';
    }
}

/**
 * Apply UI updates and modal dismissals upon successful response.
 * @param {object} payload
 */
function applyStatusResponseUI(payload) {
    const scoreStatus = payload.match_status;
    const statusMessages = Object.entries(payload.status_message || {});
    const statusClasses = Object.entries(payload.status_class || {});
    const numRubbers = payload.num_rubbers;

    if (numRubbers) {
        updateRubbersStatusUI(numRubbers, statusMessages, statusClasses, scoreStatus);
    } else {
        updateSinglesStatusUI(statusMessages, statusClasses);
    }

    const matchStatusEl = document.querySelector(SELECTOR_MATCH_STATUS);
    if (matchStatusEl) {
        matchStatusEl.value = scoreStatus;
        matchStatusEl.setAttribute('value', scoreStatus);
    }

    hideStatusModal(payload.modal);
}

/**
 * Core implementation for setting match status.
 * Accepts the same "link" element passed from inline onclick, where 'link.form' is the form.
 * @param {HTMLElement} link
 */
export async function setMatchStatus(link) {
    if (!link?.form) {
        return;
    }

    const splashBlock = document.querySelector(SELECTOR_SPLASH_BLOCK);
    const notifyField = document.querySelector(SELECTOR_RESPONSE_ALERT);
    const alertTextField = document.querySelector(SELECTOR_RESPONSE_ALERT_TEXT);

    toggleLoading(splashBlock, true);
    resetResponseFeedback(notifyField, alertTextField);

    const params = serializeStatusFormData(link.form);

    try {
        const res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: REQUEST_HEADERS,
            body: params.toString(),
        });

        const data = await res.json().catch(() => null);

        if (!res.ok || data?.success === false) {
            const error = data || { status: res.status, statusText: res.statusText };
            displayStatusError(error, alertTextField, notifyField);
        } else {
            applyStatusResponseUI(data?.data || {});
        }
    } catch (err) {
        displayStatusError(err, alertTextField, notifyField);
    } finally {
        toggleLoading(splashBlock, false);
    }
}

let setMatchStatusInitialized = false;

function handleSetMatchStatusClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const link = e.target.closest('[data-action="set-match-status"]');
    if (!link) {return;}
    if (typeof e.preventDefault === 'function') {
        e.preventDefault();
    }
    return setMatchStatus(link);
}

/**
 * Initialise feature: attach delegated handler.
 * Expose initialiser on a neutral global namespace for templates to call directly.
 */
export function initializeSetMatchStatus() {
    if (!setMatchStatusInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
        document.addEventListener('click', handleSetMatchStatusClick);
        setMatchStatusInitialized = true;
    }
}

