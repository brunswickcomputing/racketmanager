/**
 * Club Admin - Club Roles (Phase 8)
 * Modularizes legacy Racketmanager.clubRoleModal and Racketmanager.setClubRole
 * using delegated handlers and centralized AJAX/error utilities.
 */

import { getAjaxUrl, getAjaxNonce } from '../../../config/ajax-config.js';
import { LOADING_MODAL } from '../../../config/constants.js';
import { handleAjaxError } from '../../ajax/handle-ajax-error.js';
import { safeAutocomplete } from '../../autocomplete/autocomplete-helpers.js';
import { destroyAutocompletesInContainer } from '../../autocomplete/index.js';
import { getPlayerDetails, setPlayerDetails } from '../../../utils/player-utils.js';
import { showModal, hideModal } from '../../modals/modal-utils.js';
import { dispatchContentLoaded } from '../../../utils/dom-utils.js';

const ROLES_ERROR_FIELD = '#rolesResponse';
const ROLES_ERROR_TEXT = '#rolesResponseText';
const CLUB_ROLE_MODAL = '#clubRoleModal';
const CLUB_ROLE_ALERT = '#clubRoleResponse';
const CLUB_ROLE_ALERT_TEXT = '#clubRoleResponseText';

/**
 * Open the Club Role modal
 * @param {Event} [event]
 * @param {number|string} clubRoleId
 */
export async function openClubRoleModal(event, clubRoleId) {
  if (event && typeof event.preventDefault === 'function') event.preventDefault();
  if (!clubRoleId) return;

  try { showModal(LOADING_MODAL); } catch (e) { console.error(e); }

  // Reset page-level error field
  const rolesError = document.querySelector(ROLES_ERROR_FIELD);
  if (rolesError) rolesError.style.display = 'none';

  const modalEl = document.querySelector(CLUB_ROLE_MODAL);
  if (modalEl) {
    destroyAutocompletesInContainer(modalEl);
    modalEl.innerHTML = '';
  }

  const params = new URLSearchParams({
    clubRoleId: String(clubRoleId),
    modal: 'clubRoleModal',
    action: 'racketmanager_club_role_modal',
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

    try { hideModal(LOADING_MODAL); } catch (e) { console.error(e); }

    if (!res.ok) {
      const errText = await res.text();
      try {
        const data = JSON.parse(errText);
        const rolesText = document.querySelector(ROLES_ERROR_TEXT);
        if (rolesText) rolesText.innerHTML = data.message || 'An error occurred';
      } catch {
        handleAjaxError({ status: res.status, statusText: res.statusText, responseText: errText }, ROLES_ERROR_TEXT, ROLES_ERROR_FIELD);
      }
      if (rolesError) rolesError.style.display = '';
      return;
    }

    const html = await res.text();
    if (modalEl) {
      destroyAutocompletesInContainer(modalEl);
      modalEl.innerHTML = html;
      modalEl.style.display = '';
      try { showModal(modalEl); } catch (e) { console.error(e); }
      try { initUserAutocomplete(modalEl); } catch (e) { console.error(e); }
      dispatchContentLoaded(modalEl);
    }
  } catch (err) {
    try { hideModal(LOADING_MODAL); } catch (e) { console.error(e); }
    handleAjaxError(err, ROLES_ERROR_TEXT, ROLES_ERROR_FIELD);
    if (rolesError) rolesError.style.display = '';
  }
}

/**
 * Save Club Role updates from within the modal
 * @param {HTMLElement} link - the clicked button inside the modal footer
 */
export async function setClubRole(link) {
  if (!link?.form) return;
  const form = link.form;
  const formData = new FormData(form);
  formData.append('action', 'racketmanager_set_club_role');
  const body = new URLSearchParams(formData).toString();

  // Reset alerts/validation
  const alertEl = document.querySelector(CLUB_ROLE_ALERT);
  const alertTextEl = document.querySelector(CLUB_ROLE_ALERT_TEXT);
  if (alertEl) {
    alertEl.style.display = 'none';
    alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  if (alertTextEl) alertTextEl.innerHTML = '';

  try {
    const res = await fetch(getAjaxUrl(), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body,
    });

    const response = await res.json().catch(() => null);
    if (!res.ok || !response) {
      handleAjaxError(response || { status: res.status, statusText: res.statusText }, CLUB_ROLE_ALERT_TEXT, CLUB_ROLE_ALERT);
      if (alertEl) alertEl.style.display = '';
      return;
    }

    const data = response?.data || {};
    const message = data.msg || '';
    const status = data.status || 'success';
    if (alertEl) {
      alertEl.classList.add(`alert--${status}`);
      alertEl.style.display = '';
    }
    if (alertTextEl) alertTextEl.innerHTML = message;
  } catch (err) {
    handleAjaxError(err, CLUB_ROLE_ALERT_TEXT, CLUB_ROLE_ALERT);
    if (alertEl) alertEl.style.display = '';
  }
}

// Initialize user autocomplete for the Club Role modal
function initUserAutocomplete(context = document) {
  const target = context.querySelector('#userName');
  if (!target) return;

  safeAutocomplete(target, {
    minLength: 2,
    source: async function(request, response) {
      const clubEl = document.querySelector('#clubId');
      const club = clubEl ? clubEl.value : '';
      const notifyField = '#userFeedback';
      const results = await getPlayerDetails('name', request.term, club, notifyField);
      response(results);
    },
    select: function(_event, ui) {
      if (ui?.item) {
        if (ui.item.value === 'null') ui.item.value = '';
        const nameEl = document.querySelector('#userName');
        if (nameEl) nameEl.value = ui.item.value || '';
        const idEl = document.querySelector('#userId');
        if (idEl) idEl.value = ui.item.playerId || '';
        const contactNoEl = document.querySelector('#contactno');
        if (contactNoEl) contactNoEl.value = ui.item.contactno || '';
        const emailEl = document.querySelector('#contactemail');
        if (emailEl) emailEl.value = ui.item.user_email || '';
      }
    },
    change: function(_event, ui) {
      // If cleared or invalid, clear all related fields
      setPlayerDetails(ui, '#userName', '#userId', '#contactno', '#contactemail');
    }
  });
}

function handleClubAdminClick(e) {
  const roleTrigger = e.target.closest('.club-role, [data-action="open-club-role-modal"]');
  if (roleTrigger) {
    const clubRoleId = roleTrigger.dataset?.clubRoleId ||
      roleTrigger.getAttribute('data-club-role-id');
    return openClubRoleModal(e, clubRoleId);
  }

  const saveTrigger = e.target.closest('[data-action="set-club-role"], #clubRoleUpdateSubmit');
  if (saveTrigger) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();
    return setClubRole(saveTrigger);
  }
}

/**
 * Initialize Club Admin (Roles) delegated handlers
 */
export function initializeClubAdmin() {
  document.removeEventListener('click', handleClubAdminClick);
  document.addEventListener('click', handleClubAdminClick);
}
