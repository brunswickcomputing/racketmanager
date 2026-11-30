/**
 * Partner Modal (Phase 4)
 * Modularizes legacy Racketmanager.partnerModal and Racketmanager.partnerSave
 * - Uses centralized AJAX utilities and error handling
 * - Provides delegated handlers (no globals/back-compat)
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { setEventPrice } from '../pricing/pricing.js';
import { showModal, hideModal, disposeModal } from './modal-utils.js';
import { initializePartnerLookup } from '../autocomplete/partner-lookup.js';
import { destroyAutocompletesInContainer } from '../autocomplete/index.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const PARTNER_MODAL = '#partnerModal';
const LIST_CONTAINER = '#liEventDetails';
const ALERT_ID = '#partnerResponse';
const ALERT_TEXT = '#partnerResponseText';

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
  if (!eventId) return;

  const listContainer = document.querySelector(LIST_CONTAINER);
  if (listContainer) {
    listContainer.classList.add('is-loading');
  }

  // Ensure the corresponding event checkbox is checked
  const eventCheckbox = document.querySelector(`#event-${eventId}`);
  if (eventCheckbox) {
    eventCheckbox.checked = true;
  }

  // Read ancillary fields (playerId/gender/season/dateEnd) if present on page
  const playerId = document.getElementById('playerId')?.value || '';
  const gender = document.getElementById('playerGender')?.value || '';
  const season = document.getElementById('season')?.value || '';
  const dateEnd = document.getElementById('tournamentDateEnd')?.value || '';
  const tournamentId = document.getElementById('tournamentId')?.value || document.getElementById('tournament_id')?.value || '';
  const partnerIdEl = document.querySelector(`#partnerId-${eventId}`);
  const partnerId = partnerIdEl ? partnerIdEl.value : '';

  // Clear prior content/errors
  const alertEl = document.querySelector(ALERT_ID);
  if (alertEl) {
    alertEl.style.display = 'none';
  }

  const modalEl = document.querySelector(PARTNER_MODAL);
  if (modalEl) {
    destroyAutocompletesInContainer(modalEl);
    disposeModal(modalEl);
    modalEl.innerHTML = '';
  }

  const params = new URLSearchParams({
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
      let errPayload;
      try {
        errPayload = await res.json();
      } catch (_) {
        errPayload = { status: res.status, statusText: res.statusText };
      }
      handleAjaxError(errPayload, ALERT_TEXT, ALERT_ID);
      if (alertEl) alertEl.style.display = '';
      return;
    }

    const html = await res.text();
    if (modalEl) {
      modalEl.innerHTML = html;
      modalEl.setAttribute('data-event', String(eventId));
      modalEl.style.display = '';
      initializePartnerLookup(modalEl);
      showModal(PARTNER_MODAL);
      dispatchContentLoaded(modalEl);
    }
  } catch (error) {
    handleAjaxError(error, ALERT_TEXT, ALERT_ID);
    if (alertEl) alertEl.style.display = '';
  } finally {
    if (listContainer) {
      listContainer.classList.remove('is-loading');
    }
  }
}

/**
 * Save the selected partner from the modal.
 * Expects to be called from a button inside the partner modal form.
 * @param {HTMLElement} link - the clicked button element inside the form
 */
export async function savePartner(link) {
  const form = link?.form;
  if (!form || !form.id) return;

  const formData = new FormData(form);
  const params = new URLSearchParams(formData);
  params.set('action', 'racketmanager_validate_partner');

  // Reset alerts and validation
  const alertEl = document.querySelector(ALERT_ID);
  if (alertEl) {
    alertEl.style.display = 'none';
    alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  const alertTextEl = document.querySelector(ALERT_TEXT);
  if (alertTextEl) {
    alertTextEl.innerHTML = '';
  }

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
      handleAjaxError(
        {
          status: res.status,
          statusText: res.statusText,
          responseJSON: response,
          ...response,
        },
        ALERT_TEXT,
        ALERT_ID
      );
      if (alertEl) {
        alertEl.style.display = '';
      }
      return;
    }

    const data = response?.data ? response.data : [];
    const modalId = data[0] ? `#${data[0]}` : PARTNER_MODAL;
    const partnerId = data[1];
    const partnerName = data[2];
    const eventId = data[3];

    // Update partner id/name fields on the page
    const partnerIdLink = `#partnerId-${eventId}`;
    const partnerIdEl = document.querySelector(partnerIdLink);
    if (partnerIdEl) {
      partnerIdEl.value = partnerId ?? '';
    }

    const partnerNameLink = `#partnerName-${eventId}`;
    const partnerNameEl = document.querySelector(partnerNameLink);
    if (partnerNameEl) {
      partnerNameEl.innerHTML = partnerName ?? '';
    }

    // Hide modal
    hideModal(modalId);

    // Update pricing for the event using modular pricing
    try { setEventPrice(eventId); } catch (e) { console.error(e); }

    // Ensure the corresponding event checkbox is checked
    const eventRef = document.querySelector(`#event-${eventId}`);
    if (eventRef) {
      eventRef.checked = true;
    }
  } catch (error) {
    handleAjaxError(error, ALERT_TEXT, ALERT_ID);
    if (alertEl) {
      alertEl.style.display = '';
    }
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
 * Initialize delegated handlers for the Partner modal workflow
 */
export function initializePartnerModal() {
  document.removeEventListener('click', handlePartnerModalClicks);
  document.addEventListener('click', handlePartnerModalClicks);
}
