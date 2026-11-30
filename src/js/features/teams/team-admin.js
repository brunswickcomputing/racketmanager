/**
 * Teams - Admin helpers for Team Order workflow (Phase 7)
 * Modularized implementation of legacy get_event_team_match_dropdown and teamEditModal.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { showModal, hideModal } from '../modals/modal-utils.js';
import { initializeCaptainLookup, destroyAutocompletesInContainer } from '../autocomplete/index.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';

const TEAM_SELECT = '#teamId';
const MATCHES_CONTAINER = '#matches';
const SET_TEAM_BUTTON = '#setTeamButton';

export async function getEventTeamMatchDropdown(teamId) {
  const eventEl = document.querySelector('#event_id');
  const eventId = eventEl ? eventEl.value : '';
  if (!eventId) return;

  const matchesEl = document.querySelector(MATCHES_CONTAINER);
  if (matchesEl) {
    destroyAutocompletesInContainer(matchesEl);
    matchesEl.style.display = 'none';
    matchesEl.innerHTML = '';
  }

  const setTeamBtn = document.querySelector(SET_TEAM_BUTTON);
  if (setTeamBtn) {
    setTeamBtn.style.display = 'none';
  }

  const params = new URLSearchParams({
    eventId: String(eventId),
    teamId: String(teamId),
    action: 'racketmanager_get_event_team_match_dropdown',
    security: getAjaxNonce(),
  });

  try {
    const res = await fetchWithTelemetry(getAjaxUrl(), {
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
      handleAjaxError(errPayload, '#headerResponseText', '#headerResponse');
      const headerResponse = document.querySelector('#headerResponse');
      if (headerResponse) headerResponse.style.display = '';
      return;
    }

    const html = await res.text();
    if (matchesEl) {
      matchesEl.innerHTML = html;
      matchesEl.style.display = '';
      dispatchContentLoaded(matchesEl);
    }
  } catch (err) {
    handleAjaxError(err, '#headerResponseText', '#headerResponse');
    const headerResponse = document.querySelector('#headerResponse');
    if (headerResponse) headerResponse.style.display = '';
  }
}

export async function teamEditModal(event, teamId, eventId) {
  if (event && typeof event.preventDefault === 'function') event.preventDefault();
  const modal = '#teamModal';
  const errorField = '#rolesResponse';
  const errorResponseField = errorField + 'Text';

  try { showModal(LOADING_MODAL); } catch (e) { console.error(e); }

  const errorEl = document.querySelector(errorField);
  if (errorEl) errorEl.style.display = 'none';

  const modalEl = document.querySelector(modal);
  if (modalEl) {
    destroyAutocompletesInContainer(modalEl);
    modalEl.innerHTML = '';
  }

  const params = new URLSearchParams({
    teamId: String(teamId),
    eventId: String(eventId),
    modal: 'teamModal',
    action: 'racketmanager_team_edit_modal',
    security: getAjaxNonce(),
  });

  try {
    const res = await fetchWithTelemetry(getAjaxUrl(), {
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
        const errTextEl = document.querySelector(errorResponseField);
        if (errTextEl) errTextEl.innerHTML = data.message || 'An error occurred';
      } catch {
        handleAjaxError({ status: res.status, statusText: res.statusText, responseText: errText }, errorResponseField, errorField);
      }
      if (errorEl) errorEl.style.display = '';
      return;
    }

    const html = await res.text();
    if (modalEl) {
      modalEl.innerHTML = html;
      modalEl.style.display = '';
      try { showModal(modalEl); } catch (e) { console.error(e); }
      initializeCaptainLookup(modalEl);
      dispatchContentLoaded(modalEl);
    }
  } catch (err) {
    try { hideModal(LOADING_MODAL); } catch (e) { console.error(e); }
    handleAjaxError(err, errorResponseField, errorField);
    if (errorEl) errorEl.style.display = '';
  }
}

function handleTeamAdminChange(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;

  const teamSelect = e.target.closest(TEAM_SELECT);
  if (teamSelect) {
    return getEventTeamMatchDropdown(teamSelect.value);
  }

  const showBtnTrigger = e.target.closest('[data-action="show-set-team-button"]');
  if (showBtnTrigger) {
    if (typeof globalThis.Racketmanager?.show_set_team_button === 'function') {
      globalThis.Racketmanager.show_set_team_button();
    } else {
      const btn = document.querySelector(SET_TEAM_BUTTON);
      if (btn) btn.style.display = '';
    }
  }
}

function handleTeamAdminClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;

  const trigger = e.target.closest('[data-action="open-team-edit-modal"]');
  if (trigger) {
    const teamId = trigger.dataset.teamId;
    const eventId = trigger.dataset.eventId;
    return teamEditModal(e, teamId, eventId);
  }
}

export function initializeTeamsAdmin() {
  document.removeEventListener('change', handleTeamAdminChange);
  document.addEventListener('change', handleTeamAdminChange);

  document.removeEventListener('click', handleTeamAdminClick);
  document.addEventListener('click', handleTeamAdminClick);

  // When server indicates set team is possible, show button
  // Provide a simple API if PHP templates call Racketmanager.show_set_team_button()
  globalThis.Racketmanager = globalThis.Racketmanager || {};
  globalThis.Racketmanager.show_set_team_button = function () {
    const btn = document.querySelector(SET_TEAM_BUTTON);
    if (btn) btn.style.display = '';
  };
}
