/**
 * Match Options (Phase 10 - Stage 2)
 * Modularized implementation of legacy Racketmanager.matchOptions
 * - Opens a modal with match options like schedule, switch home/away, reset result
 * - Uses centralized AJAX utilities and error handling
 * - Delegated handlers on document for dynamic content
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { showModal, hideModalAsync, disposeModal } from '../modals/modal-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { destroyAutocompletesInContainer } from '../autocomplete/autocomplete-helpers.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const MATCH_MODAL = '#matchModal';
const HEADER_ALERT = '#headerResponse';
const HEADER_ALERT_TEXT = '#headerResponseResponse';

/**
 * Open match options modal for a given match and option
 * @param {Event} event
 * @param {number|string} matchId
 * @param {string} optionKey
 */
export async function openMatchOptions(event, matchId, optionKey) {
  if (event && typeof event.preventDefault === 'function') event.preventDefault();
  if (!matchId || !optionKey) return;

  // Show loading modal
  showModal(LOADING_MODAL);

  // Safeguard: ensure match and score modals are attached to body, not nested in #match-header
  document.querySelectorAll('#matchModal, #scoreModal').forEach((modal) => {
    if (modal.parentElement && modal.parentElement !== document.body) {
      document.body.appendChild(modal);
    }
  });

  // Reset header error area
  const headerAlert = document.querySelector(HEADER_ALERT);
  const headerAlertText = document.querySelector(HEADER_ALERT_TEXT);
  if (headerAlert) {
    headerAlert.style.display = 'none';
  }
  if (headerAlertText) {
    headerAlertText.innerHTML = '';
  }

  const modalEl = document.querySelector(MATCH_MODAL);
  if (modalEl && 'value' in modalEl) {
    modalEl.value = '';
  }

  const params = new URLSearchParams();
  params.set('match_id', String(matchId));
  params.set('modal', 'matchModal');
  params.set('option', optionKey);
  params.set('action', 'racketmanager_match_option');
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
    handleAjaxError(fetchError, HEADER_ALERT_TEXT, HEADER_ALERT);
    if (headerAlert) {
      headerAlert.style.display = '';
    }
    return;
  }

  if (!res.ok) {
    try {
      const data = JSON.parse(text);
      if (headerAlertText) {
        headerAlertText.innerHTML = data.message || data.msg || 'An error occurred';
      }
    } catch (_) {
      handleAjaxError({ status: res.status, statusText: res.statusText, responseText: text }, HEADER_ALERT_TEXT, HEADER_ALERT);
    }
    if (headerAlert) {
      headerAlert.style.display = '';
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

let matchOptionsInitialized = false;

function handleMatchOptionClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;
  const link = e.target.closest('.matchOptionLink');
  if (!link) return;
  const matchId = link.dataset?.matchId || link.getAttribute('data-match-id');
  const optionKey = link.dataset?.matchOption || link.getAttribute('data-match-option');
  return openMatchOptions(e, matchId, optionKey);
}

/**
 * Initialize delegated handlers for match options links in header menus
 */
export function initializeMatchOptions() {
  if (!matchOptionsInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleMatchOptionClick);
    matchOptionsInitialized = true;
  }
}
