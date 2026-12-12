/**
 * Club Admin - Club Roles (Phase 8)
 * Modularise legacy Racketmanager.clubRoleModal and Racketmanager.setClubRole
 * using delegated handlers and centralised AJAX/error utilities.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { safeAutocomplete } from '../autocomplete/autocomplete-helpers.js';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { getPlayerDetails, setPlayerDetails } from '../../utils/player-utils.js';
import { showModal, hideModal } from '../modals';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const ROLES_ERROR_FIELD = '#rolesResponse';
const ROLES_ERROR_TEXT = '#rolesResponseText';
const CLUB_ROLE_MODAL = '#clubRoleModal';
const CLUB_ROLE_ALERT = '#clubRoleResponse';
const CLUB_ROLE_ALERT_TEXT = '#clubRoleResponseText';

function safeShowLoadingModal() {
  try { showModal(LOADING_MODAL); } catch (e) { console.error(e); }
}

function safeHideLoadingModal() {
  try { hideModal(LOADING_MODAL); } catch (e) { console.error(e); }
}

function resetRoleModalState() {
  const rolesError = document.querySelector(ROLES_ERROR_FIELD);
  if (rolesError) {rolesError.style.display = 'none';}

  const modalEl = document.querySelector(CLUB_ROLE_MODAL);
  if (modalEl) {
    destroyAutocompletesInContainer(modalEl);
    modalEl.innerHTML = '';
  }
}

async function handleRoleModalError(res) {
  const errText = await res.text();
  try {
    const data = JSON.parse(errText);
    const rolesText = document.querySelector(ROLES_ERROR_TEXT);
    if (rolesText) {rolesText.innerHTML = data.message || 'An error occurred';}
  } catch {
    handleAjaxError({ status: res.status, statusText: res.statusText, responseText: errText }, ROLES_ERROR_TEXT, ROLES_ERROR_FIELD);
  }
  const rolesError = document.querySelector(ROLES_ERROR_FIELD);
  if (rolesError) {rolesError.style.display = '';}
}

function renderRoleModal(html) {
  const modalEl = document.querySelector(CLUB_ROLE_MODAL);
  if (!modalEl) {return;}

  destroyAutocompletesInContainer(modalEl);
  modalEl.innerHTML = html;
  modalEl.style.display = '';
  try { showModal(modalEl); } catch (e) { console.error(e); }
  try { initUserAutocomplete(modalEl); } catch (e) { console.error(e); }
  dispatchContentLoaded(modalEl);
}

/**
 * Open the Club Role modal
 * @param {Event} [event]
 * @param {number|string} clubRoleId
 */
export async function openClubRoleModal(event, clubRoleId) {
  if (event && typeof event.preventDefault === 'function') {event.preventDefault();}
  if (!clubRoleId) {return;}

  safeShowLoadingModal();
  resetRoleModalState();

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

    safeHideLoadingModal();

    if (!res.ok) {
      await handleRoleModalError(res);
      return;
    }

    const html = await res.text();
    renderRoleModal(html);
  } catch (err) {
    safeHideLoadingModal();
    handleAjaxError(err, ROLES_ERROR_TEXT, ROLES_ERROR_FIELD);
    const rolesError = document.querySelector(ROLES_ERROR_FIELD);
    if (rolesError) {rolesError.style.display = '';}
  }
}

/**
 * Save Club Role updates from within the modal
 * @param {HTMLElement} link - the clicked button inside the modal footer
 */
export async function setClubRole(link) {
  if (!link?.form) {return;}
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
  if (alertTextEl) {alertTextEl.innerHTML = '';}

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
      if (alertEl) {alertEl.style.display = '';}
      return;
    }

    const data = response?.data || {};
    const message = data.msg || '';
    const status = data.status || 'success';
    if (alertEl) {
      alertEl.classList.add(`alert--${status}`);
      alertEl.style.display = '';
    }
    if (alertTextEl) {alertTextEl.innerHTML = message;}
  } catch (err) {
    handleAjaxError(err, CLUB_ROLE_ALERT_TEXT, CLUB_ROLE_ALERT);
    if (alertEl) {alertEl.style.display = '';}
  }
}

/**
 * Populate role modal form fields on user selection.
 *
 * @param {object|null} item
 */
function populateUserRoleFields(item) {
  if (!item) {return;}
  if (item.value === 'null') {
    item.value = '';
  }
  const nameEl = document.querySelector('#userName');
  if (nameEl) {nameEl.value = item.value || '';}
  const idEl = document.querySelector('#userId');
  if (idEl) {idEl.value = item.playerId || '';}
  const contactNoEl = document.querySelector('#contactno');
  if (contactNoEl) {contactNoEl.value = item.contactno || '';}
  const emailEl = document.querySelector('#contactemail');
  if (emailEl) {emailEl.value = item.user_email || '';}
}

/**
 * Clear role modal form fields on input change/reset.
 *
 * @param {object|null} ui
 */
function clearUserRoleFields(ui) {
  setPlayerDetails(ui, '#userName', '#userId', '#contactno', '#contactemail');
}

/**
 * Handle user autocomplete lookup for role modal.
 *
 * @param {object} request
 * @param {Function} response
 */
async function handleUserRoleLookup(request, response) {
  const clubEl = document.querySelector('#clubId');
  const club = clubEl ? clubEl.value : '';
  const notifyField = '#userFeedback';
  const results = await getPlayerDetails('name', request.term, club, notifyField);
  response(results);
}

/**
 * Initialise user autocomplete for the Club Role modal
 *
 * @param {HTMLElement|Document} [context=document]
 */
export function initUserAutocomplete(context = document) {
  const target = context.querySelector('#userName');
  if (!target) {return;}

  safeAutocomplete(target, {
    minLength: 2,
    source: handleUserRoleLookup,
    select: (_event, ui) => populateUserRoleFields(ui?.item),
    change: (_event, ui) => clearUserRoleFields(ui),
  });
}

function handleClubAdminClick(e) {
  const roleTrigger = e.target.closest('.club-role, [data-action="open-club-role-modal"]');
  if (roleTrigger) {
    const clubRoleId = roleTrigger.dataset?.clubRoleId ||
        roleTrigger.dataset.clubRoleId;
    return openClubRoleModal(e, clubRoleId);
  }

  const saveTrigger = e.target.closest('[data-action="set-club-role"], #clubRoleUpdateSubmit');
  if (saveTrigger) {
    if (e && typeof e.preventDefault === 'function') {e.preventDefault();}
    return setClubRole(saveTrigger);
  }
}

/**
 * Initialise Club Admin (Roles) delegated handlers
 */
export function initializeClubAdmin() {
  document.removeEventListener('click', handleClubAdminClick);
  document.addEventListener('click', handleClubAdminClick);
}
