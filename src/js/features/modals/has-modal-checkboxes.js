/**
 * Checkboxes that trigger modals
 */

import { openPartnerModal } from './partner-modal.js';
import { setEventPrice, clearEventPrice } from '../pricing/pricing.js';

function handleHasModalClick(event) {
    const target = event.target;
    if (target?.matches?.('.hasModal[type="checkbox"], input.hasModal[type="checkbox"]')) {
        const liEventDetails = document.getElementById('liEventDetails');
        if (liEventDetails) {liEventDetails.classList.add('is-loading');}
        checkToggle(target, event);
    }
}

export function initializeHasModalCheckboxes() {
    document.removeEventListener('click', handleHasModalClick);
    document.addEventListener('click', handleHasModalClick);
}

/**
 * Toggles the loading state indicator on the event details container.
 *
 * @param {boolean} isLoading
 */
function setEventDetailsLoading(isLoading) {
    const liEventDetails = document.getElementById('liEventDetails');
    if (liEventDetails) {
        liEventDetails.classList.toggle('is-loading', isLoading);
    }
}

/**
 * Clears partner ID and name input fields for a given event ID.
 *
 * @param {string} eventId
 */
function clearPartnerFields(eventId) {
    const partnerIdEl = document.getElementById(`partnerId-${eventId}`);
    if (partnerIdEl) {
        partnerIdEl.value = '';
    }
    const partnerNameEl = document.getElementById(`partnerName-${eventId}`);
    if (partnerNameEl) {
        partnerNameEl.innerHTML = '';
    }
}

/**
 * Handles doubles checkbox toggling: updates conditional visibility and
 * either opens the partner modal or clears partner details and event price.
 *
 * @param {HTMLInputElement} target
 * @param {Event|null} event
 * @param {string} eventId
 * @param {HTMLElement} controlledEl
 */
function handleDoublesToggle(target, event, eventId, controlledEl) {
    const isChecked = target.checked;
    controlledEl.classList.toggle('form-checkboxes__conditional--hidden', !isChecked);

    if (isChecked) {
        void openPartnerModal(event, eventId);
        return;
    }

    clearPartnerFields(eventId);
    clearEventPrice(eventId);
    setEventDetailsLoading(false);
}

/**
 * Handles singles checkbox toggling by updating event pricing.
 *
 * @param {boolean} isChecked
 * @param {string} eventId
 */
function handleSinglesToggle(isChecked, eventId) {
    if (isChecked) {
        setEventPrice(eventId);
    } else {
        clearEventPrice(eventId);
    }
    setEventDetailsLoading(false);
}

/**
 * Coordinates event checkbox state changes for singles and doubles events.
 *
 * @param {HTMLInputElement} target
 * @param {Event|null} [event=null]
 */
function checkToggle(target, event = null) {
    setEventDetailsLoading(true);

    const isCheckbox = target?.getAttribute('type') === 'checkbox';
    const controlsId = target?.getAttribute('aria-controls');

    if (!isCheckbox || !controlsId) {
        setEventDetailsLoading(false);
        return;
    }

    const eventId = target.id.substring(6);
    const controlledEl = document.getElementById(controlsId);

    if (controlledEl?.classList.contains('is-doubles')) {
        handleDoublesToggle(target, event, eventId, controlledEl);
    } else {
        handleSinglesToggle(target.checked, eventId);
    }
}

// Export for use in partner-lookup
export { checkToggle };
