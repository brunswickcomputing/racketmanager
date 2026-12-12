/**
 * Partner Modal (Phase 4)
 * Modularise legacy Racketmanager.partnerModal and Racketmanager.partnerSave
 * - Uses centralised AJAX utilities and error handling
 * - Provides delegated handlers (no globals/back-compat)
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setEventPrice } from '../pricing/pricing.js';
import { showModal, hideModal, disposeModal } from './modal-utils.js';
import { initializePartnerLookup, destroyAutocompletesInContainer} from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const PARTNER_MODAL = '#partnerModal';
const LIST_CONTAINER = '#liEventDetails';
const ALERT_ID = '#partnerResponse';
const ALERT_TEXT = '#partnerResponseText';

/**
 * Helper to retrieve an element's value or an empty string fallback.
 * @param {string} id
 * @param {string} [fallbackId]
 * @returns {string}
 */
function getElementValue(id, fallbackId) {
    const el = document.getElementById(id) || (fallbackId ? document.getElementById(fallbackId) : null);
    return el?.value || '';
}

/**
 * Builds the URLSearchParams for the partner modal request.
 * @param {number|string} eventId
 * @returns {URLSearchParams}
 */
function buildPartnerModalParams(eventId) {
    const playerId = getElementValue('playerId');
    const gender = getElementValue('playerGender');
    const season = getElementValue('season');
    const dateEnd = getElementValue('tournamentDateEnd');
    const tournamentId = getElementValue('tournamentId', 'tournament_id');
    const partnerIdEl = document.querySelector(`#partnerId-${eventId}`);
    const partnerId = partnerIdEl ? partnerIdEl.value : '';

    return new URLSearchParams({
        eventId: String(eventId),
        modal: 'partnerModal',
        playerId: String(playerId),
        gender: String(gender),
        season: String(season),
        partnerId: String(partnerId),
        dateEnd: String(dateEnd),
        tournamentId: String(tournamentId),
        action: 'racketmanager_team_partner',
        security: getAjaxNonce(),
    });
}

/**
 * Disposes previous modal instances and cleans up autocompletes.
 * @param {HTMLElement|null} modalEl
 */
function resetModalElement(modalEl) {
    if (!modalEl) {return;}
    destroyAutocompletesInContainer(modalEl);
    disposeModal(modalEl);
    modalEl.innerHTML = '';
}

/**
 * Renders HTML into the modal, initialises widgets, and shows the modal.
 * @param {HTMLElement} modalEl
 * @param {string} html
 * @param {number|string} eventId
 */
function renderPartnerModal(modalEl, html, eventId) {
    modalEl.innerHTML = html;
    modalEl.dataset.event = String(eventId);
    modalEl.style.display = '';
    initializePartnerLookup(modalEl);
    showModal(PARTNER_MODAL);
    dispatchContentLoaded(modalEl);
}

/**
 * Extracts JSON error payload or returns status fallback.
 * @param {Response} res
 * @returns {Promise<object>}
 */
async function extractErrorPayload(res) {
    try {
        return await res.json();
    } catch (_) {
        return { status: res.status, statusText: res.statusText };
    }
}

/**
 * Handles error reporting and displays the response alert container.
 * @param {object|Error} error
 * @param {HTMLElement|null} alertEl
 */
function displayError(error, alertEl) {
    handleAjaxError(error, ALERT_TEXT, ALERT_ID);
    if (alertEl) {
        alertEl.style.display = '';
    }
}

/**
 * Open the Partner selection modal for a given event ID.
 * Mirrors legacy behaviour but uses native fetch and modular utilities.
 * @param {Event} event
 * @param {number|string} eventId
 */
export async function openPartnerModal(event, eventId) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    // Guard
    if (!eventId) {return;}

    const listContainer = document.querySelector(LIST_CONTAINER);
    if (listContainer) {
        listContainer.classList.add('is-loading');
    }

    // Ensure the corresponding event checkbox is checked
    const eventCheckbox = document.querySelector(`#event-${eventId}`);
    if (eventCheckbox) {
        eventCheckbox.checked = true;
    }

    // Clear prior content and errors
    const alertEl = document.querySelector(ALERT_ID);
    if (alertEl) {
        alertEl.style.display = 'none';
    }

    const modalEl = document.querySelector(PARTNER_MODAL);
    resetModalElement(modalEl);

    const params = buildPartnerModalParams(eventId);

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        if (!res.ok) {
            const errPayload = await extractErrorPayload(res);
            displayError(errPayload, alertEl);
            return;
        }

        const html = await res.text();
        if (modalEl) {
            renderPartnerModal(modalEl, html, eventId);
        }
    } catch (error) {
        displayError(error, alertEl);
    } finally {
        if (listContainer) {
            listContainer.classList.remove('is-loading');
        }
    }
}

/**
 * Reset alert display and clear field validation error states.
 * @param {HTMLElement|null} alertEl
 */
function resetValidationState(alertEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    const alertTextEl = document.querySelector(ALERT_TEXT);
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }
}

/**
 * Update DOM elements with selected partner info, hide modal, and update price.
 * @param {Array} [data=[]] - [modalId, partnerId, partnerName, eventId]
 */
function applyPartnerSelection(data = []) {
    const [modalName, partnerId = '', partnerName = '', eventId] = data;
    const modalId = modalName ? `#${modalName}` : PARTNER_MODAL;

    const partnerIdEl = document.querySelector(`#partnerId-${eventId}`);
    if (partnerIdEl) {
        partnerIdEl.value = partnerId;
    }

    const partnerNameEl = document.querySelector(`#partnerName-${eventId}`);
    if (partnerNameEl) {
        partnerNameEl.innerHTML = partnerName;
    }

    hideModal(modalId);

    try {
        setEventPrice(eventId);
    } catch (e) {
        console.error(e);
    }

    const eventCheckbox = document.querySelector(`#event-${eventId}`);
    if (eventCheckbox) {
        eventCheckbox.checked = true;
    }
}

/**
 * Save the selected partner from the modal.
 * Expects to be called from a button inside the partner modal form.
 * @param {HTMLElement} link - the clicked button element inside the form
 */
export async function savePartner(link) {
    const form = link?.form;
    if (!form?.id) {return;}

    const params = new URLSearchParams(new FormData(form));
    params.set('action', 'racketmanager_validate_partner');

    const alertEl = document.querySelector(ALERT_ID);
    resetValidationState(alertEl);

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        let response;
        try {
            response = await res.json();
        } catch (_) {
            response = { status: res.status, statusText: res.statusText };
        }

        if (!res.ok || response?.success === false) {
            displayError(
                {
                    status: res.status,
                    statusText: res.statusText,
                    responseJSON: response,
                    ...response,
                },
                alertEl
            );
            return;
        }

        applyPartnerSelection(response?.data ?? []);
    } catch (error) {
        displayError(error, alertEl);
    }
}

function handlePartnerModalClicks(e) {
  const openTrigger = e.target?.closest?.('[data-action="open-partner-modal"]');
  if (openTrigger) {
    const eventId = openTrigger.dataset.eventId;
    return openPartnerModal(e, eventId);
  }

  const saveTrigger = e.target?.closest?.('[data-action="set-partner"]');
  if (saveTrigger) {
    e.preventDefault();
    return savePartner(saveTrigger);
  }
}

/**
 * Initialise delegated handlers for the Partner modal workflow
 */
export function initializePartnerModal() {
  document.removeEventListener('click', handlePartnerModalClicks);
  document.addEventListener('click', handlePartnerModalClicks);
}
