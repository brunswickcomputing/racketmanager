/**
 * Match/Teams - Update Team Result (Rubbers)
 * Modular implementation that updates team rubber results.
 * Moved from src/js/features/teams/update-team-result.js to this match directory.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { matchHeader } from './match-header.js';

const ALERT_FIELD = '#matchAlert';
const ALERT_TEXT = '#matchAlertResponse';
const SPLASH = '#splash';
const RUBBERS_CONTAINER = '#showMatchRubbers';
const UPDATE_BUTTON = '#updateRubberResults';

function setPlayerInputValues(teamName, rubberNo, team = []) {
  team.forEach((player, p) => {
    const id = p + 1;
    const el1 = document.querySelector(`#${teamName}player${id}_${rubberNo}`);
    if (el1) {
      el1.value = player;
    }
    const el2 = document.querySelector(`#players_${rubberNo}_${teamName}_${id}`);
    if (el2) {
      el2.value = player;
    }
  });
}

/**
 * Populate player fields for a single rubber
 * @param {Object} players
 * @param {number} rubberNo
 */
function populateRubberPlayers(players, rubberNo) {
  for (const [teamName, team] of Object.entries(players || {})) {
    if (Array.isArray(team)) {
      setPlayerInputValues(teamName, rubberNo, team);
    }
  }
}

/**
 * Populate set scores for a single rubber
 * @param {Object} sets
 * @param {number} rubberNo
 */
function populateRubberSets(sets, rubberNo) {
  for (const [setName, team] of Object.entries(sets || {})) {
    for (const [playerNo, score] of Object.entries(team || {})) {
      const el = document.querySelector(`#set_${rubberNo}_${setName}_${playerNo}`);
      if (el) {
        el.value = score;
      }
    }
  }
}

/**
 * Populate rubber winners, players, and set scores
 * @param {Object} rubbers
 */
function populateRubberResults(rubbers) {
  let rubberNo = 1;
  for (const [, rubber] of Object.entries(rubbers || {})) {
    if (!rubber) {
      rubberNo++;
      continue;
    }
    const winner = rubber.winner;
    const winnerField = document.querySelector(`#match-status-${rubberNo}-${winner}`);
    if (winnerField) {
      winnerField.classList.add('winner');
      if ('value' in winnerField) {
        winnerField.value = 'W';
      }
    }

    populateRubberPlayers(rubber.players, rubberNo);
    populateRubberSets(rubber.sets, rubberNo);
    rubberNo++;
  }
}

/**
 * Apply field-level validation warnings
 * @param {Object|null} warnings
 */
function applyFieldWarnings(warnings) {
  if (!warnings) {
    return;
  }
  for (const [w, warningMsg] of Object.entries(warnings)) {
    const playerEl = document.querySelector(`#${w}`);
    if (playerEl) {
      playerEl.classList.add('is-invalid');
    }
    const feedbackEl = document.querySelector(`#${w}Feedback`);
    if (feedbackEl) {
      feedbackEl.innerHTML = warningMsg;
    }
  }
}

/**
 * Apply field-level validation errors
 * @param {Array<string>} [errFields=[]]
 * @param {Array<string>} [errMsgs=[]]
 */
function applyFieldErrors(errFields = [], errMsgs = []) {
  errFields.forEach((field, index) => {
    const fieldEl = document.querySelector(`#${field}`);
    if (fieldEl) {
      fieldEl.classList.add('is-invalid');
    }
    const feedbackEl = document.querySelector(`#${field}Feedback`);
    if (feedbackEl && errMsgs[index]) {
      feedbackEl.innerHTML = errMsgs[index];
    }
  });
}

/**
 * Update team (rubber) results
 * @param {HTMLElement} link - clicked button inside a form
 */
export async function updateTeamResult(link) {
  if (!link?.form) {
    return;
  }

  // Guard against double-trigger: ignore if already processing
  if (link.dataset.busy === 'true' || link.disabled) {
    return;
  }
  link.dataset.busy = 'true';
  link.disabled = true;
  link.classList.add('disabled');

  // Context
  const matchId = document.querySelector('#current_match_id')?.value;
  const match_edit = !!document.querySelector('#matchStatusButton');

  const alertEl = document.querySelector(ALERT_FIELD);
  const alertTextEl = document.querySelector(ALERT_TEXT);
  const splashEl = document.querySelector(SPLASH);
  const rubbersEl = document.querySelector(RUBBERS_CONTAINER);

  // Prep UI
  if (alertEl) {
    alertEl.style.display = 'none';
    alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  if (splashEl) {
    splashEl.classList.remove('d-none');
    splashEl.style.opacity = '1';
    splashEl.style.display = '';
  }
  if (rubbersEl) {
    rubbersEl.style.display = 'none';
  }

  const formData = new FormData(link.form);
  const params = new URLSearchParams();
  for (const [key, value] of formData.entries()) {
    params.append(key, value);
  }
  params.set('action', 'racketmanager_update_rubbers');

  try {
    const res = await fetchWithTelemetry(getAjaxUrl(), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: params.toString(),
    });

    const data = await res.json().catch(() => null);

    if (!res.ok || (data && data.success === false)) {
      handleAjaxError(data || { status: res.status, statusText: res.statusText }, ALERT_TEXT, ALERT_FIELD);
    } else {
      const payload = data?.data || {};
      const message = payload.msg || '';
      const status = payload.status || 'success';
      const rubbers = payload.rubbers || {};
      const warnings = payload.warnings || null;

      // Apply alert
      if (alertEl) {
        alertEl.classList.add(`alert--${status}`);
      }
      if (alertTextEl) {
        alertTextEl.innerHTML = message;
      }

      populateRubberResults(rubbers);
      applyFieldWarnings(warnings);
      applyFieldErrors(payload.err_flds || [], payload.err_msgs || []);

      // Refresh header
      try {
        matchHeader(matchId, match_edit);
      } catch (e) {
        console.error(e);
      }
    }
  } catch (err) {
    handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
  } finally {
    if (alertEl) {
      alertEl.style.display = '';
    }
    if (splashEl) {
      splashEl.style.opacity = '0';
      splashEl.style.display = 'none';
    }
    if (rubbersEl) {
      rubbersEl.style.display = '';
    }
    // Re-enable the clicked button and clear busy flag
    link.disabled = false;
    link.classList.remove('disabled');
    link.dataset.busy = 'false';
  }
}

let updateTeamResultInitialized = false;

function handleTeamResultClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;
  const link = e.target.closest('[data-action="update-team-result"]');
  if (!link) return;
  if (typeof e.preventDefault === 'function') {
    e.preventDefault();
  }
  return updateTeamResult(link);
}

/**
 * Initialize delegated handlers for team result updates
 * Supports both the new data-action and the legacy #updateRubberResults id.
 */
export function initializeTeamMatchResult() {
  if (!updateTeamResultInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleTeamResultClick);
    updateTeamResultInitialized = true;
  }
}
