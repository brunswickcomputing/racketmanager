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

const ACTION_SET_PURCHASE_ORDER = 'racketmanager_set_purchase_order';
const ALERT_CLASSES = ['alert--success', 'alert--warning', 'alert--danger'];
const INVOICE_DETAILS_ID = 'invoiceDetails';

/**
 * Reset alert element visibility and style modifier classes.
 *
 * @param {HTMLElement|null} alertElement
 */
function resetAlert(alertElement) {
    if (alertElement) {
        alertElement.style.display = 'none';
        alertElement.classList.remove(...ALERT_CLASSES);
    }
}

/**
 * Reset UI alerts and validation error states.
 *
 * @param {HTMLElement|null} invoiceAlert
 * @param {HTMLElement|null} poAlert
 */
function resetFormUi(invoiceAlert, poAlert) {
    resetAlert(invoiceAlert);
    resetAlert(poAlert);
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
}

/**
 * Submit purchase order form request to the server and parse JSON response.
 *
 * @param {URLSearchParams} params
 * @returns {Promise<{ response: Response, json: any }>}
 */
async function postPurchaseOrder(params) {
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

    return { response, json };
}

/**
 * Handle successful purchase order response by updating UI and closing modal.
 *
 * @param {object} [data]
 * @param {HTMLElement|null} invoiceAlert
 */
function handleSuccess(data, invoiceAlert) {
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
        } catch (err) {
            console.error(err);
        }
    }

    if (invoice) {
        const invoiceDetails = document.getElementById(INVOICE_DETAILS_ID);
        if (invoiceDetails) {
            invoiceDetails.innerHTML = invoice;
        }
    }
}

/**
 * Handle AJAX or runtime error and display error alert.
 *
 * @param {any} error
 * @param {HTMLElement|null} poAlert
 */
function handleError(error, poAlert) {
    handleAjaxError(error, PO_RESPONSE_TEXT_ID, PO_ALERT_ID);
    if (poAlert) {
        poAlert.style.display = '';
    }
}

/**
 * Submit purchase order form via native fetch
 *
 * @param {Event} e
 * @param {HTMLButtonElement|HTMLAnchorElement} link - element inside a form (uses 'link.form')
 */
export async function setPurchaseOrder(e, link) {
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
    }

    const form = link?.form;
    if (!form?.id) {
        console.error('setPurchaseOrder: invalid link/form');
        return false;
    }

    const params = new URLSearchParams(new FormData(form));
    params.set('action', ACTION_SET_PURCHASE_ORDER);

    const invoiceAlert = document.querySelector(INVOICE_ALERT_ID);
    const poAlert = document.querySelector(PO_ALERT_ID);
    resetFormUi(invoiceAlert, poAlert);

    try {
        const { response, json } = await postPurchaseOrder(params);

        if (!response.ok || json?.success === false) {
            handleError(
                {
                    status: response.status,
                    statusText: response.statusText,
                    responseJSON: json,
                    ...json,
                },
                poAlert
            );
            return false;
        }

        handleSuccess(json.data, invoiceAlert);
    } catch (err) {
        handleError(err, poAlert);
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
