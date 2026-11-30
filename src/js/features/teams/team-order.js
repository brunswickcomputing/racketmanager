/**
 * Teams - Team Ordering Feature (Phase 7)
 * Modularized implementation of legacy Racketmanager.showTeamOrderPlayers and Racketmanager.validateTeamOrder
 * using delegated event handlers and centralised utilities.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { resetMatchScoresByFormId } from '../match/reset-match-scores.js';
import { destroyAutocompletesInContainer } from '../autocomplete/index.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const SELECT_CLUB = '#club_id';
const SELECT_EVENT = '#event_id';
const TEAM_ORDER_CONTAINER = '#team-order-details';
const TEAM_ORDER_RUBBERS = '#team-order-rubbers';
const ALERT_FIELD = '#teamOrderAlert';
const ALERT_TEXT = '#teamOrderAlertResponse';

/**
 * Load the team order players list after club/event selection
 */
export async function showTeamOrderPlayers(event) {
  if (event && typeof event.preventDefault === 'function') {
    event.preventDefault();
  }

  const alertField = document.querySelector(ALERT_FIELD);
  if (alertField) alertField.style.display = 'none';

  const eventId = document.querySelector(SELECT_EVENT)?.value;
  const clubId = document.querySelector(SELECT_CLUB)?.value;

  if (!clubId || !eventId) {
    return; // need both to proceed
  }

  const rubbersEl = document.querySelector(TEAM_ORDER_RUBBERS);
  const containerEl = document.querySelector(TEAM_ORDER_CONTAINER);

  if (rubbersEl) rubbersEl.style.display = 'none';
  if (containerEl) containerEl.classList.add('is-loading');

  const params = new URLSearchParams({
    eventId: String(eventId),
    clubId: String(clubId),
    action: 'racketmanager_show_team_order_players',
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
      handleAjaxError(errPayload, ALERT_TEXT, ALERT_FIELD);
      if (alertField) alertField.style.display = '';
      return;
    }

    const html = await res.text();
    if (rubbersEl) {
      destroyAutocompletesInContainer(rubbersEl);
      rubbersEl.innerHTML = html;
      rubbersEl.style.display = '';
      dispatchContentLoaded(rubbersEl);
    }
  } catch (err) {
    handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
    if (alertField) alertField.style.display = '';
  } finally {
    if (rubbersEl) rubbersEl.style.display = '';
    if (containerEl) containerEl.classList.remove('is-loading');
  }
}

/**
 * Validate (and optionally set) team order
 * @param {HTMLElement} link - clicked button inside team order form
 * @param {string} setTeam - optional flag indicating set operation
 */
export async function validateTeamOrder(link, setTeam = '') {
  if (!link?.form) return;

  const containerEl = document.querySelector(TEAM_ORDER_CONTAINER);
  const rubbersEl = document.querySelector(TEAM_ORDER_RUBBERS);
  const alertField = document.querySelector(ALERT_FIELD);
  const alertText = document.querySelector(ALERT_TEXT);

  if (containerEl) containerEl.classList.add('is-loading');
  if (rubbersEl) rubbersEl.style.display = 'none';
  document.querySelectorAll('.winner').forEach((el) => el.classList.remove('winner'));
  document.querySelectorAll('.loser').forEach((el) => el.classList.remove('loser'));
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

  if (alertField) {
    alertField.style.display = 'none';
    alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  if (alertText) alertText.innerHTML = '';

  const formData = new FormData(link.form);
  formData.append('action', 'racketmanager_validate_team_order');
  formData.append('security', getAjaxNonce());
  formData.append('setTeam', setTeam || '');
  const body = new URLSearchParams(formData).toString();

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
      handleAjaxError(response || { status: res.status, statusText: res.statusText }, ALERT_TEXT, ALERT_FIELD);
      if (alertField) alertField.style.display = '';
      return;
    }

    const data = response?.data ? response.data : {};
    const updatedRubbers = data.rubbers || {};
    let rubberNo = 1;
    for (let r in updatedRubbers) {
      if (!Object.hasOwn(updatedRubbers, r)) continue;
      const rubber = updatedRubbers[r];
      const status = rubber['status'];
      const statusClass = rubber['status_class'];
      const statusField = document.querySelector('#match-status-' + rubberNo);
      if (statusField) {
        if (statusClass) statusField.classList.add(statusClass);
        statusField.value = status ?? '';
      }
      const wtnField = document.querySelector('#wtn_' + rubberNo);
      if (wtnField) {
        if (statusClass) wtnField.classList.add(statusClass);
        wtnField.value = rubber['wtn'] ?? '';
      }
      rubberNo++;
    }
    const msg = data.msg || '';
    if (alertText) alertText.innerHTML = msg;
    const valid = !!data.valid;
    const alertClass = valid ? 'alert--success' : 'alert--danger';
    if (alertField) {
      alertField.classList.add(alertClass);
      alertField.style.display = '';
    }
  } catch (err) {
    handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
    if (alertField) alertField.style.display = '';
  } finally {
    if (rubbersEl) rubbersEl.style.display = '';
    if (containerEl) containerEl.classList.remove('is-loading');
  }
}

function handleTeamOrderChange(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;
  const select = e.target.closest(`${SELECT_CLUB}, ${SELECT_EVENT}`);
  if (select) {
    return showTeamOrderPlayers(e);
  }
}

function handleTeamOrderClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;

  const resetScoreBtn = e.target.closest('#resetMatchScore');
  if (resetScoreBtn) {
    e.preventDefault();
    return resetMatchScoresByFormId('match');
  }

  const setTeamBtn = e.target.closest('#setTeamButton');
  if (setTeamBtn) {
    e.preventDefault();
    const setTeam = setTeamBtn.dataset.setTeam || '';
    return validateTeamOrder(setTeamBtn, setTeam);
  }

  const validateTeamBtn = e.target.closest('#validateTeamButton');
  if (validateTeamBtn) {
    e.preventDefault();
    return validateTeamOrder(validateTeamBtn);
  }
}

/**
 * Initialise the Team Order feature with delegated handlers
 */
export function initializeTeamOrder() {
  document.removeEventListener('change', handleTeamOrderChange);
  document.addEventListener('change', handleTeamOrderChange);

  document.removeEventListener('click', handleTeamOrderClick);
  document.addEventListener('click', handleTeamOrderClick);
}
