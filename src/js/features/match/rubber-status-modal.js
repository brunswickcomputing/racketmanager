/**
 * Rubber Score Status Modal - Modularized
 * Implements opening and saving rubber score status using delegated data-action hooks.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setRubberStatusMessages, setRubberStatusClasses } from './rubber-status-ui.js';
import { showModal, hideModal, hideModalAsync, disposeModal } from '../modals/modal-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { destroyAutocompletesInContainer } from '../autocomplete/autocomplete-helpers.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const SCORE_STATUS_MODAL = '#scoreStatusModal';
const ERROR_ALERT = '#scoreStatusResponse';
const ERROR_TEXT = '#scoreStatusResponseText';

/**
 * Open the rubber score status modal
 * @param {Event} event
 */
export async function openRubberStatusModal(event) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    const trigger = event?.target?.closest ? event.target.closest('[data-action="open-rubber-status-modal"]') : (event?.currentTarget || this);
    const rubberId = trigger?.dataset?.rubberId;
    const rubberNumber = trigger?.dataset?.rubberNumber;

    showModal(LOADING_MODAL);

    const errorField = document.querySelector('#matchAlert');
    const errorResponseField = document.querySelector('#matchAlertResponse');
    if (errorField) {
        errorField.style.display = 'none';
    }

    const scoreStatusInput = rubberNumber ? document.querySelector(`#match_status_${rubberNumber}`) : null;
    const scoreStatus = scoreStatusInput ? scoreStatusInput.value : '';

    const modalEl = document.querySelector(SCORE_STATUS_MODAL);
    if (modalEl && 'value' in modalEl) {
        modalEl.value = '';
    }

    const params = new URLSearchParams();
    if (rubberId !== undefined) {
        params.set('rubber_id', String(rubberId));
    }
    params.set('score_status', scoreStatus);
    params.set('modal', 'scoreStatusModal');
    params.set('action', 'racketmanager_match_rubber_status');
    params.set('security', getAjaxNonce());

    let res;
    let text = '';
    let fetchError = null;

    try {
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
    }

    // Ensure loading modal is fully dismissed before showing content or error
    try {
        await hideModalAsync(LOADING_MODAL);
    } catch (_) {}

    if (fetchError) {
        if (errorResponseField) {
            errorResponseField.innerHTML = 'An error occurred';
        }
        if (errorField) {
            errorField.style.display = '';
        }
        return;
    }

    if (!res.ok) {
        let msg = 'An error occurred';
        try {
            const data = JSON.parse(text);
            msg = data.message || data.msg || msg;
        } catch (_) {}
        if (errorResponseField) {
            errorResponseField.innerHTML = msg;
        }
        if (errorField) {
            errorField.style.display = '';
        }
    } else {
        if (modalEl) {
            destroyAutocompletesInContainer(modalEl);
            disposeModal(modalEl);
            modalEl.innerHTML = text;
            dispatchContentLoaded(modalEl);
            showModal(modalEl);
        }
    }
}

/**
 * Save rubber status from modal form
 * @param {HTMLElement} link - the clicked button inside the modal footer
 */
export async function setRubberStatus(link) {
    if (!link?.form) return;

    const splashBlock = document.querySelector('#splashBlockRubber');
    if (splashBlock) {
        splashBlock.classList.add('is-loading');
    }

    const errorAlert = document.querySelector(ERROR_ALERT);
    const errorText = document.querySelector(ERROR_TEXT);
    if (errorAlert) {
        errorAlert.style.display = 'none';
    }
    if (errorText) {
        errorText.innerHTML = '';
    }
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const formData = new FormData(link.form);
    const params = new URLSearchParams();
    for (const [key, value] of formData.entries()) {
        params.append(key, value);
    }
    params.set('action', 'racketmanager_set_rubber_status');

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
            handleAjaxError(data || { status: res.status, statusText: res.statusText }, ERROR_TEXT, ERROR_ALERT);
            if (errorAlert) {
                errorAlert.style.display = '';
            }
        } else {
            const payload = data?.data || {};
            const rubberNumber = payload.rubber_number;
            const scoreStatus = payload.score_status;
            const statusMessages = Object.entries(payload.status_message || {});
            const statusClasses = Object.entries(payload.status_class || {});
            setRubberStatusMessages(rubberNumber, statusMessages);
            setRubberStatusClasses(rubberNumber, statusClasses);
            const modal = payload.modal ? `#${payload.modal}` : SCORE_STATUS_MODAL;
            const matchStatusRef = document.querySelector(`#match_status_${rubberNumber}`);
            if (matchStatusRef) {
                matchStatusRef.value = scoreStatus;
            }
            hideModal(modal);
        }
    } catch (err) {
        handleAjaxError(err, ERROR_TEXT, ERROR_ALERT);
        if (errorAlert) {
            errorAlert.style.display = '';
        }
    } finally {
        if (splashBlock) {
            splashBlock.classList.remove('is-loading');
        }
    }
}

let rubberStatusInitialized = false;

function handleRubberStatusClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;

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
 * Initialize delegated handlers for rubber status modal
 */
export function initializeRubberStatusModal() {
    if (!rubberStatusInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
        document.addEventListener('click', handleRubberStatusClick);
        rubberStatusInitialized = true;
    }
}
