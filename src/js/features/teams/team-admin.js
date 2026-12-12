/**
 * Teams - Admin helpers for Team Order workflow (Phase 7)
 * Modularized implementation of legacy get_event_team_match_dropdown and teamEditModal.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { LOADING_MODAL } from '../../config/constants.js';
import { showModal, hideModalAsync, disposeModal } from '../modals';
import { initializeCaptainLookup, destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';
import { fetchWithTelemetry } from '../telemetry';

const TEAM_SELECT = '#teamId';
const MATCHES_CONTAINER = '#matches';
const SET_TEAM_BUTTON = '#setTeamButton';

export async function getEventTeamMatchDropdown(teamId) {
  const eventEl = document.querySelector('#event_id');
  const eventId = eventEl ? eventEl.value : '';
  if (!eventId) {return;}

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
      if (headerResponse) {headerResponse.style.display = '';}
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
    if (headerResponse) {headerResponse.style.display = '';}
  }
}

const MODAL_SELECTOR = '#teamModal';
const ERROR_CONTAINER_SELECTOR = '#rolesResponse';
const ERROR_TEXT_SELECTOR = '#rolesResponseText';

function safeModalCall(action, target) {
    try {
        action(target);
    } catch (error) {
        console.error(error);
    }
}

function resetModalContainer(container) {
    if (container) {
        destroyAutocompletesInContainer(container);
        disposeModal(container);
        container.innerHTML = '';
    }
}

function buildTeamEditParams(teamId, eventId) {
    return new URLSearchParams({
        teamId: String(teamId),
        eventId: String(eventId),
        modal: 'teamModal',
        action: 'racketmanager_team_edit_modal',
        security: getAjaxNonce(),
    });
}

async function handleResponseError(res, errorTextSelector, errorContainerSelector) {
    const errText = await res.text();
    try {
        const data = JSON.parse(errText);
        const errTextEl = document.querySelector(errorTextSelector);
        if (errTextEl) {
            errTextEl.innerHTML = data.message || 'An error occurred';
        }
    } catch {
        handleAjaxError(
            { status: res.status, statusText: res.statusText, responseText: errText },
            errorTextSelector,
            errorContainerSelector
        );
    }
}

function renderModalContent(modalEl, html) {
    if (!modalEl) {return;}
    modalEl.innerHTML = html;
    modalEl.style.display = '';
    safeModalCall(showModal, modalEl);
    initializeCaptainLookup(modalEl);
    dispatchContentLoaded(modalEl);
}

export async function teamEditModal(event, teamId, eventId) {
    event?.preventDefault?.();

    safeModalCall(showModal, LOADING_MODAL);

    const errorEl = document.querySelector(ERROR_CONTAINER_SELECTOR);
    if (errorEl) {errorEl.style.display = 'none';}

    const modalEl = document.querySelector(MODAL_SELECTOR);
    resetModalContainer(modalEl);

    const params = buildTeamEditParams(teamId, eventId);

    try {
        let res;
        try {
            res = await fetchWithTelemetry(getAjaxUrl(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: params.toString(),
            });
        } finally {
            try {
                await hideModalAsync(LOADING_MODAL);
            } catch (error) {
                console.error(error);
            }
        }

        if (!res.ok) {
            await handleResponseError(res, ERROR_TEXT_SELECTOR, ERROR_CONTAINER_SELECTOR);
            if (errorEl) {errorEl.style.display = '';}
            return;
        }

        const html = await res.text();
        renderModalContent(modalEl, html);
    } catch (err) {
        handleAjaxError(err, ERROR_TEXT_SELECTOR, ERROR_CONTAINER_SELECTOR);
        if (errorEl) {errorEl.style.display = '';}
    }
}

function handleTeamAdminChange(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}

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
      if (btn) {btn.style.display = '';}
    }
  }
}

function handleTeamAdminClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}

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
    if (btn) {btn.style.display = '';}
  };
}
