/**
 * Rubber Score Status Modal - Modularized
 * Implements opening and saving rubber score status using delegated data-action hooks.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setRubberStatusMessages, setRubberStatusClasses } from './rubber-status-ui.js';
import { showModal, hideModal, hideModalAsync, disposeModal } from '../modals';
import { fetchWithTelemetry } from '../telemetry';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const SCORE_STATUS_MODAL = '#scoreStatusModal';
const ERROR_ALERT = '#scoreStatusResponse';
const ERROR_TEXT = '#scoreStatusResponseText';

const MATCH_ALERT_SELECTOR = '#matchAlert';
const MATCH_ALERT_RESPONSE_SELECTOR = '#matchAlertResponse';
const DEFAULT_ERROR_MESSAGE = 'An error occurred';
const RUBBER_STATUS_ACTION = 'racketmanager_match_rubber_status';
const SCORE_STATUS_MODAL_NAME = 'scoreStatusModal';

/**
 * Resolves the trigger element from the event or current execution context.
 * @param {Event} [event]
 * @param {Object} [context]
 * @returns {Element|null}
 */
function getTriggerElement(event, context) {
    if (event?.target?.closest) {
        return event.target.closest('[data-action="open-rubber-status-modal"]');
    }
    return event?.currentTarget || context || null;
}

/**
 * Retrieves the current rubber score status from the DOM input.
 * @param {string|number|undefined} rubberNumber
 * @returns {string}
 */
function getRubberScoreStatus(rubberNumber) {
    if (!rubberNumber) {
        return '';
    }
    const scoreStatusInput = document.querySelector(`#match_status_${rubberNumber}`);
    return scoreStatusInput ? scoreStatusInput.value : '';
}

/**
 * Hides the match alert banner.
 */
function clearMatchAlert() {
    const errorField = document.querySelector(MATCH_ALERT_SELECTOR);
    if (errorField) {
        errorField.style.display = 'none';
    }
}

/**
 * Displays an error message in the match alert banner.
 * @param {string} [message]
 */
function showMatchAlert(message = DEFAULT_ERROR_MESSAGE) {
    const errorResponseField = document.querySelector(MATCH_ALERT_RESPONSE_SELECTOR);
    const errorField = document.querySelector(MATCH_ALERT_SELECTOR);
    if (errorResponseField) {
        errorResponseField.innerHTML = message;
    }
    if (errorField) {
        errorField.style.display = '';
    }
}

/**
 * Constructs URLSearchParams payload for the rubber status modal AJAX request.
 * @param {string|number|undefined} rubberId
 * @param {string} scoreStatus
 * @returns {URLSearchParams}
 */
function buildRubberStatusParams(rubberId, scoreStatus) {
    const params = new URLSearchParams();
    if (rubberId !== undefined) {
        params.set('rubber_id', String(rubberId));
    }
    params.set('score_status', scoreStatus);
    params.set('modal', SCORE_STATUS_MODAL_NAME);
    params.set('action', RUBBER_STATUS_ACTION);
    params.set('security', getAjaxNonce());
    return params;
}

/**
 * Dispatches the AJAX request to fetch rubber status modal content.
 * @param {URLSearchParams} params
 * @returns {Promise<{ ok: boolean, text: string }>}
 */
async function requestRubberStatusModal(params) {
    const res = await fetchWithTelemetry(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });
    const text = await res.text();
    return { ok: res.ok, text };
}

/**
 * Safely extracts an error message from response text or falls back to default.
 * @param {string} text
 * @returns {string}
 */
function parseErrorMessage(text) {
    try {
        const data = JSON.parse(text);
        return data.message || data.msg || DEFAULT_ERROR_MESSAGE;
    } catch (_) {
        // return default error message
        return DEFAULT_ERROR_MESSAGE;
    }
}

/**
 * Populates and reveals the score status modal element.
 * @param {HTMLElement|null} modalEl
 * @param {string} htmlContent
 */
function updateAndShowModal(modalEl, htmlContent) {
    if (!modalEl) {
        return;
    }
    destroyAutocompletesInContainer(modalEl);
    disposeModal(modalEl);
    modalEl.innerHTML = htmlContent;
    dispatchContentLoaded(modalEl);
    showModal(modalEl);
}

/**
 * Open the rubber score status modal
 * @param {Event} event
 */
export async function openRubberStatusModal(event) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    const trigger = getTriggerElement(event, this);
    const rubberId = trigger?.dataset?.rubberId;
    const rubberNumber = trigger?.dataset?.rubberNumber;

    showModal(LOADING_MODAL);
    clearMatchAlert();

    const scoreStatus = getRubberScoreStatus(rubberNumber);
    const modalEl = document.querySelector(SCORE_STATUS_MODAL);
    if (modalEl && 'value' in modalEl) {
        modalEl.value = '';
    }

    const params = buildRubberStatusParams(rubberId, scoreStatus);
    let fetchResult = null;
    let fetchError = null;

    try {
        fetchResult = await requestRubberStatusModal(params);
    } catch (err) {
        fetchError = err;
    }

    // Ensure loading modal is fully dismissed before showing content or error
    try {
        await hideModalAsync(LOADING_MODAL);
    } catch (_) { /* best-effort: ignore */ }

    if (fetchError || !fetchResult) {
        showMatchAlert(DEFAULT_ERROR_MESSAGE);
        return;
    }

    if (!fetchResult.ok) {
        showMatchAlert(parseErrorMessage(fetchResult.text));
    } else {
        updateAndShowModal(modalEl, fetchResult.text);
    }
}

const ACTION_SET_RUBBER_STATUS = 'racketmanager_set_rubber_status';
const SPLASH_BLOCK_RUBBER_SELECTOR = '#splashBlockRubber';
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
function toggleRubberLoading(splashBlock, isLoading) {
    if (splashBlock) {
        splashBlock.classList.toggle(CLASS_LOADING, isLoading);
    }
}

/**
 * Reset error and validation state in the modal UI.
 * @param {HTMLElement|null} errorAlert
 * @param {HTMLElement|null} errorText
 */
function resetRubberStatusFeedback(errorAlert, errorText) {
    if (errorAlert) {
        errorAlert.style.display = 'none';
    }
    if (errorText) {
        errorText.innerHTML = '';
    }
    document.querySelectorAll(SELECTOR_INVALID).forEach((el) => el.classList.remove(CLASS_INVALID));
}

/**
 * Build URLSearchParams payload for setting rubber status.
 * @param {HTMLFormElement} form
 * @returns {URLSearchParams}
 */
function serializeRubberStatusFormData(form) {
    const params = new URLSearchParams(new FormData(form));
    params.set('action', ACTION_SET_RUBBER_STATUS);
    return params;
}

/**
 * Display an error response in the modal feedback area.
 * @param {unknown} error
 * @param {HTMLElement|null} errorAlert
 */
function displayRubberStatusError(error, errorAlert) {
    handleAjaxError(error, ERROR_TEXT, ERROR_ALERT);
    if (errorAlert) {
        errorAlert.style.display = '';
    }
}

/**
 * Update UI elements and dismiss modal after a successful rubber status save.
 * @param {object} [payload={}]
 */
function applyRubberStatusSuccess(payload = {}) {
    const { rubber_number: rubberNumber, score_status: scoreStatus, modal } = payload;
    const statusMessages = Object.entries(payload.status_message || {});
    const statusClasses = Object.entries(payload.status_class || {});

    setRubberStatusMessages(rubberNumber, statusMessages);
    setRubberStatusClasses(rubberNumber, statusClasses);

    const matchStatusRef = document.querySelector(`#match_status_${rubberNumber}`);
    if (matchStatusRef) {
        matchStatusRef.value = scoreStatus;
    }

    const modalSelector = modal ? `#${modal}` : SCORE_STATUS_MODAL;
    hideModal(modalSelector);
}

/**
 * Save rubber status from modal form
 * @param {HTMLElement} link - the clicked button inside the modal footer
 */
export async function setRubberStatus(link) {
    if (!link?.form) {return;}

    const splashBlock = document.querySelector(SPLASH_BLOCK_RUBBER_SELECTOR);
    const errorAlert = document.querySelector(ERROR_ALERT);
    const errorText = document.querySelector(ERROR_TEXT);

    toggleRubberLoading(splashBlock, true);
    resetRubberStatusFeedback(errorAlert, errorText);

    const params = serializeRubberStatusFormData(link.form);

    try {
        const res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: REQUEST_HEADERS,
            body: params.toString(),
        });

        const data = await res.json().catch(() => null);

        if (!res.ok || data?.success === false) {
            const error = data || { status: res.status, statusText: res.statusText };
            displayRubberStatusError(error, errorAlert);
        } else {
            applyRubberStatusSuccess(data?.data || {});
        }
    } catch (err) {
        displayRubberStatusError(err, errorAlert);
    } finally {
        toggleRubberLoading(splashBlock, false);
    }
}

let rubberStatusInitialized = false;

function handleRubberStatusClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}

    const openTrigger = e.target.closest('[data-action="open-rubber-status-modal"]');
    if (openTrigger) {
        return openRubberStatusModal(e);
    }

    const saveTrigger = e.target.closest('[data-action="set-rubber-status"]');
    if (saveTrigger) {
        if (typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        return setRubberStatus(saveTrigger);
    }
}

/**
 * Initialise delegated handlers for rubber status modal
 */
export function initializeRubberStatusModal() {
    if (!rubberStatusInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
        document.addEventListener('click', handleRubberStatusClick);
        rubberStatusInitialized = true;
    }
}
