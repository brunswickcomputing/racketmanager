/**
 * Set Match Status - Modularized
 * Mirrors legacy Racketmanager.setMatchStatus behavior using architecture guidelines.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setRubberStatusMessages, setRubberStatusClasses, setTeamMessage } from './rubber-status-ui.js';
import { hideModal } from '../modals/modal-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';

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

/**
 * Core implementation for setting match status.
 * Accepts the same "link" element passed from inline onclick, where link.form is the form.
 * @param {HTMLElement} link
 */
export async function setMatchStatus(link) {
    if (!link?.form) {
        return;
    }

    const splashBlock = document.querySelector('#splashBlockMatch');
    if (splashBlock) {
        splashBlock.classList.add('is-loading');
    }

    const notifyField = document.querySelector('#matchStatusResponse');
    const alertTextField = document.querySelector('#matchStatusResponseText');

    if (notifyField) {
        notifyField.style.display = 'none';
    }
    if (alertTextField) {
        alertTextField.innerHTML = '';
    }
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const formData = new FormData(link.form);
    const params = new URLSearchParams();
    for (const [key, value] of formData.entries()) {
        params.append(key, value);
    }
    params.set('action', 'racketmanager_set_fixture_status');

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

        if (!res.ok || (data && data.success === false)) {
            handleAjaxError(data || { status: res.status, statusText: res.statusText }, alertTextField || '#matchStatusResponseText', notifyField || '#matchStatusResponse');
            if (notifyField) {
                notifyField.style.display = '';
            }
        } else {
            const payload = data?.data || {};
            const scoreStatus = payload.match_status;
            const statusMessages = Object.entries(payload.status_message || {});
            const statusClasses = Object.entries(payload.status_class || {});
            const numRubbers = payload.num_rubbers;

            if (numRubbers) {
                updateRubbersStatusUI(numRubbers, statusMessages, statusClasses, scoreStatus);
            } else {
                updateSinglesStatusUI(statusMessages, statusClasses);
            }

            // Update base match status field
            const matchStatusEl = document.querySelector('#match_status');
            if (matchStatusEl) {
                matchStatusEl.value = scoreStatus;
                matchStatusEl.setAttribute('value', scoreStatus);
            }

            // Hide modal provided in response
            hideStatusModal(payload.modal);
        }
    } catch (err) {
        handleAjaxError(err, alertTextField || '#matchStatusResponseText', notifyField || '#matchStatusResponse');
        if (notifyField) {
            notifyField.style.display = '';
        }
    } finally {
        if (splashBlock) {
            splashBlock.classList.remove('is-loading');
        }
    }
}

let setMatchStatusInitialized = false;

function handleSetMatchStatusClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const link = e.target.closest('[data-action="set-match-status"]');
    if (!link) return;
    if (typeof e.preventDefault === 'function') {
        e.preventDefault();
    }
    return setMatchStatus(link);
}

/**
 * Initialize feature: attach delegated handler.
 * Expose initializer on a neutral global namespace for templates to call directly.
 */
export function initializeSetMatchStatus() {
    if (!setMatchStatusInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
        document.addEventListener('click', handleSetMatchStatusClick);
        setMatchStatusInitialized = true;
    }
}

