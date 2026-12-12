/**
 * Purchase Order Modal (POModal) feature
 * Modularized from legacy Racketmanager.POModal
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { showModal, hideModalAsync, disposeModal } from './modal-utils.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';
import { fetchWithTelemetry } from '../telemetry';

const DEFAULT_MODAL_ID = '#POModal';
const ERROR_ALERT_ID = '#POUpdateResponse';
const ERROR_TEXT_ID = '#POUpdateResponseText';

const DEFAULT_ERROR_MESSAGE = 'Error loading modal';
const FETCH_PO_ACTION = 'racketmanager_purchase_order_modal';

/**
 * Reset error alert container and text content
 */
function clearErrorAlert() {
    const errorAlert = document.querySelector(ERROR_ALERT_ID);
    if (errorAlert) {
        errorAlert.style.display = 'none';
        errorAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    const errorText = document.querySelector(ERROR_TEXT_ID);
    if (errorText) {
        errorText.textContent = '';
    }
}

/**
 * Display an error message in the update response container
 *
 * @param {string} message
 */
function displayErrorAlert(message) {
    const errorText = document.querySelector(ERROR_TEXT_ID);
    if (errorText) {
        errorText.textContent = message;
    }
    const errorAlert = document.querySelector(ERROR_ALERT_ID);
    if (errorAlert) {
        errorAlert.style.display = '';
    }
}

/**
 * Extract an error message from an Error instance, JSON string, or plain text response
 *
 * @param {Error|string|null} source
 * @param {string} [defaultMessage=DEFAULT_ERROR_MESSAGE]
 * @returns {string}
 */
function extractErrorMessage(source, defaultMessage = DEFAULT_ERROR_MESSAGE) {
    if (!source) {
        return defaultMessage;
    }
    const raw = typeof source === 'object' && source.message ? source.message : String(source);
    try {
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed.message === 'string') {
            return parsed.message;
        }
    } catch (_) {
        // Return message if source is valid JSON but does not contain a message property
        if (typeof source === 'object' && source.message) {
            return source.message;
        }
    }
    return defaultMessage;
}

/**
 * Clear existing modal instance and clean-up autocompletes
 *
 * @param {HTMLElement|null} modalEl
 */
function resetModalElement(modalEl) {
    if (!modalEl) {
        return;
    }
    disposeModal(modalEl);
    destroyAutocompletesInContainer(modalEl);
    modalEl.innerHTML = '';
}

/**
 * Safely show a modal dialogue by selector
 *
 * @param {string} selector
 */
function safeShowModal(selector) {
    if (!selector) {return;}
    try {
        showModal(selector);
    } catch (err) {
        console.error(err);
    }
}

/**
 * Safely hide a modal dialogue asynchronously by selector
 *
 * @param {string} selector
 */
async function safeHideModalAsync(selector) {
    if (!selector) {return;}
    try {
        await hideModalAsync(selector);
    } catch (err) {
        console.error(err);
    }
}

/**
 * Fetch purchase order modal markup via telemetry-wrapped fetch
 *
 * @param {number|string} invoiceId
 * @param {string} modalSelector
 * @returns {Promise<Response>}
 */
function fetchPurchaseOrderHtml(invoiceId, modalSelector) {
    const params = new URLSearchParams({
        invoiceId: String(invoiceId),
        modal: modalSelector.replace('#', ''),
        action: FETCH_PO_ACTION,
        security: getAjaxNonce(),
    });

    return fetchWithTelemetry(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });
}

/**
 * Inject response content, reveal modal, and dispatch lifecycle event
 *
 * @param {HTMLElement|null} modalEl
 * @param {string} modalSelector
 * @param {string} content
 */
function renderModalContent(modalEl, modalSelector, content) {
    if (modalEl) {
        modalEl.innerHTML = content;
        modalEl.style.display = '';
    }
    showModal(modalSelector);
    if (modalEl) {
        dispatchContentLoaded(modalEl);
    }
}

/**
 * Open the Purchase Order modal via native fetch
 *
 * @param {Event} e - click event
 * @param {number|string} invoiceId - invoice identifier
 * @param {Object} options - optional overrides
 */
export async function openPurchaseOrderModal(e, invoiceId, options = {}) {
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
    }

    const modalSelector = options.modalSelector || DEFAULT_MODAL_ID;
    const loadingSelector = options.loadingSelector || LOADING_MODAL;

    clearErrorAlert();
    safeShowModal(loadingSelector);

    const modalEl = document.querySelector(modalSelector);
    resetModalElement(modalEl);

    let res;
    let responseText;
    let fetchError = null;

    try {
        res = await fetchPurchaseOrderHtml(invoiceId, modalSelector);
        responseText = await res.text();
    } catch (err) {
        fetchError = err;
    }

    // ALWAYS hide loading modal before showing content modal or reporting error
    await safeHideModalAsync(loadingSelector);

    if (fetchError || !res?.ok) {
        const errorSource = fetchError || responseText;
        displayErrorAlert(extractErrorMessage(errorSource));
        return;
    }

    renderModalContent(modalEl, modalSelector, responseText);
}

function handlePOModalClick(e) {
    const trigger = e.target?.closest?.('#POModalLink, [data-action="open-po-modal"]');
    if (trigger) {
        const invoiceId = trigger.dataset.invoiceId;
        void openPurchaseOrderModal(e, invoiceId);
    }
}

/**
 * Wire up default click handler for the invoice page trigger button
 * Looks for an element with id "POModalLink" (as used in templates/club/invoice.php)
 */
export function initializePOModal() {
    document.removeEventListener('click', handlePOModalClick);
    document.addEventListener('click', handlePOModalClick);

    // Legacy shim: Some templates call Racketmanager.POModal(e, invoiceId)
    // Preserve compatibility by exposing the new function on the legacy namespace if available.
    if (typeof window !== 'undefined') {
        window.Racketmanager = window.Racketmanager || {};
        window.Racketmanager.POModal = function (e, invoiceId) {
            return openPurchaseOrderModal(e, invoiceId);
        };
    }
}
