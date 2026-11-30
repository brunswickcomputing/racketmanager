/**
 * Set Purchase Order submission
 * Modularized from legacy Racketmanager.setPurchaseOrder
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from './modal-utils.js';

const INVOICE_ALERT_ID = '#invoiceAlert';
const INVOICE_RESPONSE_ID = '#invoiceResponse';
const PO_ALERT_ID = '#POUpdateResponse';
const PO_RESPONSE_TEXT_ID = '#POUpdateResponseText';

/**
 * Submit purchase order form via native fetch
 *
 * @param {Event} e
 * @param {HTMLButtonElement|HTMLAnchorElement} link - element inside a form (uses link.form)
 */
export async function setPurchaseOrder(e, link) {
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
    }

    const form = link?.form;
    if (!form || !form.id) {
        console.error('setPurchaseOrder: invalid link/form');
        return false;
    }

    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    params.set('action', 'racketmanager_set_purchase_order');

    // Reset alerts
    const invoiceAlert = document.querySelector(INVOICE_ALERT_ID);
    if (invoiceAlert) {
        invoiceAlert.style.display = 'none';
        invoiceAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    const poAlert = document.querySelector(PO_ALERT_ID);
    if (poAlert) {
        poAlert.style.display = 'none';
        poAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }

    // Clear validation state
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    try {
        const response = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        let json;
        try {
            json = await response.json();
        } catch (_) {
            json = { status: response.status, statusText: response.statusText };
        }

        if (!response.ok || json?.success === false) {
            handleAjaxError(
                {
                    status: response.status,
                    statusText: response.statusText,
                    responseJSON: json,
                    ...json,
                },
                PO_RESPONSE_TEXT_ID,
                PO_ALERT_ID
            );
            if (poAlert) poAlert.style.display = '';
            return false;
        }

        const data = json.data || {};
        const message = data.msg || '';
        const modal = data.modal ? `#${data.modal}` : '';
        const invoice = data.invoice;

        if (invoiceAlert) {
            invoiceAlert.style.display = '';
            invoiceAlert.classList.add('alert--success');
        }
        const invoiceResponse = document.querySelector(INVOICE_RESPONSE_ID);
        if (invoiceResponse) {
            invoiceResponse.innerHTML = message;
        }

        if (modal) {
            try {
                hideModal(modal);
            } catch (err) { console.error(err); }
        }
        if (invoice) {
            const invoiceDetails = document.getElementById('invoiceDetails');
            if (invoiceDetails) {
                invoiceDetails.innerHTML = invoice;
            }
        }
    } catch (err) {
        handleAjaxError(err, PO_RESPONSE_TEXT_ID, PO_ALERT_ID);
        if (poAlert) poAlert.style.display = '';
    }

    return false;
}

function handleSetPOClick(e) {
    const trigger = e.target?.closest?.('[data-action="set-purchase-order"]');
    if (trigger) {
        return setPurchaseOrder(e, trigger);
    }
}

/**
 * Initialise delegated handler for setting purchase order
 */
export function initializeSetPurchaseOrder() {
    document.removeEventListener('click', handleSetPOClick);
    document.addEventListener('click', handleSetPOClick);
}
