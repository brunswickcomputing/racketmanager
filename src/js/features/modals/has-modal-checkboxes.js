/**
 * Checkboxes that trigger modals
 */

import { openPartnerModal } from './partner-modal.js';
import { setEventPrice, clearEventPrice } from '../pricing/pricing.js';

function handleHasModalClick(event) {
    const target = event.target;
    if (target?.matches?.('.hasModal[type="checkbox"], input.hasModal[type="checkbox"]')) {
        const liEventDetails = document.getElementById('liEventDetails');
        if (liEventDetails) liEventDetails.classList.add('is-loading');
        checkToggle(target, event);
    }
}

export function initializeHasModalCheckboxes() {
    document.removeEventListener('click', handleHasModalClick);
    document.addEventListener('click', handleHasModalClick);
}

function checkToggle(target, event) {
    const liEventDetails = document.getElementById('liEventDetails');
    if (liEventDetails) liEventDetails.classList.add('is-loading');

    const isCheckbox = target.getAttribute('type') === 'checkbox';
    const hasAriaControls = target.getAttribute('aria-controls');
    const inputIsChecked = target.checked;
    const eventId = target.id.substring(6);

    if (isCheckbox && hasAriaControls) {
        const target2 = document.getElementById(hasAriaControls);
        if (target2 && target2.classList.contains('is-doubles')) {
            target2.classList.toggle('form-checkboxes__conditional--hidden', !inputIsChecked);
            if (inputIsChecked) {
                // Open Partner modal using modular function (no globals)
                openPartnerModal(event, eventId);
            } else {
                const partnerIdEl = document.getElementById(`partnerId-${eventId}`);
                if (partnerIdEl) partnerIdEl.value = '';
                const partnerNameEl = document.getElementById(`partnerName-${eventId}`);
                if (partnerNameEl) partnerNameEl.innerHTML = '';
                // Update pricing using modular pricing
                clearEventPrice(eventId);
                if (liEventDetails) liEventDetails.classList.remove('is-loading');
            }
        } else {
            // Singles – update pricing using modular helpers
            if (inputIsChecked) {
                setEventPrice(eventId);
            } else {
                clearEventPrice(eventId);
            }
            if (liEventDetails) liEventDetails.classList.remove('is-loading');
        }
    } else {
        if (liEventDetails) liEventDetails.classList.remove('is-loading');
    }
}

// Export for use in partner-lookup
export { checkToggle };
