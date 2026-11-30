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
    const url = getAjaxUrl();
    const security = getAjaxNonce();

    // Hide any prior errors
    const errorAlert = document.querySelector(ERROR_ALERT_ID);
    if (errorAlert) {
        errorAlert.style.display = 'none';
        errorAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    const errorText = document.querySelector(ERROR_TEXT_ID);
    if (errorText) {
        errorText.textContent = '';
    }

    // Show loading modal if present
    if (loadingSelector) {
        try { showModal(loadingSelector); } catch (err) { console.error(err); }
    }

    const modalEl = document.querySelector(modalSelector);
    if (modalEl) {
        disposeModal(modalEl);
        destroyAutocompletesInContainer(modalEl);
        modalEl.innerHTML = '';
    }

    const params = new URLSearchParams({
        invoiceId: String(invoiceId),
        modal: modalSelector.replace('#', ''),
        action: 'racketmanager_purchase_order_modal',
        security: security,
    });

    let res;
    let responseText;
    let fetchError = null;

    try {
        res = await fetchWithTelemetry(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        responseText = await res.text();
    } catch (err) {
        fetchError = err;
    }

    // ALWAYS hide loading modal before showing content modal or reporting error
    if (loadingSelector) {
        try { await hideModalAsync(loadingSelector); } catch (err) { console.error(err); }
    }

    if (fetchError) {
        let message = 'Error loading modal';
        if (fetchError?.message) {
            try {
                const data = JSON.parse(fetchError.message);
                message = data?.message || fetchError.message;
            } catch (_) {
                // If fetchError.message is not valid JSON, ignore parse error and use raw message string
                message = fetchError.message;
            }
        }
        if (errorText) errorText.textContent = message;
        if (errorAlert) errorAlert.style.display = '';
        return;
    }

    if (!res.ok) {
        let message = 'Error loading modal';
        try {
            const data = JSON.parse(responseText);
            if (data?.message) message = data.message;
        } catch (_) {
            // Ignore parse error when response is plain text or HTML; fall back to default error message
        }
        if (errorText) errorText.textContent = message;
        if (errorAlert) errorAlert.style.display = '';
        return;
    }

    if (modalEl) {
        modalEl.innerHTML = responseText;
        modalEl.style.display = '';
    }
    showModal(modalSelector);
    if (modalEl) dispatchContentLoaded(modalEl);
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
