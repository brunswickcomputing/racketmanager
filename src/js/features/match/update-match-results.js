/**
 * Update Match Results - Modularized (tidied)
 * Replaces legacy Racketmanager.updateMatchResults used on match input pages.
 * - Maintains legacy-parity UI updates
 * - Adds reentrancy guard (busy flag) to prevent duplicate submissions
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { fetchWithTelemetry } from '../telemetry/index.js';

// Common selectors used across templates
const ALERT_ID_DEFAULT = '#matchAlert';
const ALERT_TEXT_DEFAULT = '#matchAlertResponse';
const SPLASH_DEFAULT = '#splash';

function parsePayload(payload) {
  // Supports legacy array and object responses
  let message;
  let homePoints = null;
  let awayPoints = null;
  let winner = null;
  let sets = null;

  if (Array.isArray(payload)) {
    message = payload[0];
    homePoints = payload[1];
    awayPoints = payload[2];
    winner = payload[3];
    sets = payload[4];
  } else if (payload && typeof payload === 'object') {
    message = payload.msg || payload.message || '';
    homePoints = payload.home_points ?? payload.home ?? null;
    awayPoints = payload.away_points ?? payload.away ?? null;
    winner = payload.winner ?? null;
    sets = payload.sets ?? null;
  } else {
    message = payload || '';
  }
  return { message, homePoints, awayPoints, winner, sets };
}

function renderSuccessUI({ message, homePoints, awayPoints, winner, sets }) {
  const alertEl = document.querySelector(ALERT_ID_DEFAULT);
  const alertTextEl = document.querySelector(ALERT_TEXT_DEFAULT);

  // Use an alert container if present (tournament/match pages)
  if (alertEl) {
    alertEl.setAttribute('role', alertEl.getAttribute('role') || 'alert');
    alertEl.classList.remove('alert--warning', 'alert--danger');
    alertEl.classList.add('alert--success');
    alertEl.style.display = '';
  }
  if (alertTextEl) {
    alertTextEl.innerHTML = message;
  }

  // Update points fields if present
  if (homePoints !== null && homePoints !== undefined) {
    const homePointsEl = document.querySelector('#home_points');
    if (homePointsEl) {
      homePointsEl.value = homePoints;
    }
  }
  if (awayPoints !== null && awayPoints !== undefined) {
    const awayPointsEl = document.querySelector('#away_points');
    if (awayPointsEl) {
      awayPointsEl.value = awayPoints;
    }
  }

  // Mark match winner (singles context)
  if (winner) {
    const winnerEl = document.querySelector(`#match-status-${winner}`);
    if (winnerEl) {
      winnerEl.classList.add('winner');
    }
  }

  // Update sets (supports [setNo, {player1,player2}] entries or object maps)
  if (sets) {
    // If sets is an array of entries [[setNo, teamScores], ...]
    if (Array.isArray(sets)) {
      for (const entry of sets) {
        const setNo = entry[0];
        const teamScores = entry[1] || {};
        Object.entries(teamScores).forEach(([teamKey, val]) => {
          const field = document.querySelector(`#set_${setNo}_${teamKey}`);
          if (field) {
            field.value = val;
          }
        });
      }
    } else if (typeof sets === 'object') {
      // If sets is an object map {setNo: {player1, player2}}
      Object.entries(sets).forEach(([setNo, teamScores]) => {
        Object.entries(teamScores || {}).forEach(([teamKey, val]) => {
          const field = document.querySelector(`#set_${setNo}_${teamKey}`);
          if (field) {
            field.value = val;
          }
        });
      });
    }
  }
}

/**
 * Perform the update match results request
 * Accepts the clicked element inside a form (button), where "link.form" is the form element
 * @param {HTMLElement} link
 */
export async function updateMatchResults(link) {
  if (!link?.form) return;

  if (link.dataset.busy === 'true' || link.disabled) return; // reentrancy guard
  link.dataset.busy = 'true';
  link.disabled = true;
  link.classList.add('disabled');
  link.setAttribute('aria-busy', 'true');

  const alertField = ALERT_ID_DEFAULT;
  const alertTextField = ALERT_TEXT_DEFAULT;
  const splash = SPLASH_DEFAULT;

  const alertEl = document.querySelector(alertField);
  const splashEl = document.querySelector(splash);

  // Pre-request clean-up (parity with legacy)
  if (alertEl) {
    alertEl.style.display = 'none';
    alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  // Clear any existing winner indicators
  document.querySelectorAll('.winner').forEach((el) => {
    if ('value' in el) el.value = '';
    el.classList.remove('winner');
  });

  // Splash/body visibility (mirror legacy)
  if (splashEl) {
    splashEl.classList.remove('d-none');
    splashEl.style.opacity = '1';
    splashEl.style.display = '';
  }
  document.querySelectorAll('.match__body').forEach((el) => {
    el.style.display = 'none';
  });

  const formData = new FormData(link.form);
  const params = new URLSearchParams();
  for (const [key, value] of formData.entries()) {
    params.append(key, value);
  }
  params.set('action', 'racketmanager_update_match');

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
      handleAjaxError(data || { status: res.status, statusText: res.statusText }, alertTextField, alertField);
      if (alertEl) {
        alertEl.style.display = '';
      }
    } else {
      const payload = (data?.data !== undefined) ? data.data : null;
      const parsed = parsePayload(payload);
      renderSuccessUI(parsed);
    }
  } catch (err) {
    handleAjaxError(err, alertTextField, alertField);
    if (alertEl) {
      alertEl.style.display = '';
    }
  } finally {
    // Restore UI state (legacy parity)
    if (splashEl) {
      splashEl.style.opacity = '0';
      splashEl.style.display = 'none';
    }
    document.querySelectorAll('.match__body').forEach((el) => {
      el.style.display = '';
    });
    // Re-enable button
    link.disabled = false;
    link.classList.remove('disabled');
    link.dataset.busy = 'false';
    link.removeAttribute('aria-busy');
  }
}

let updateMatchResultsInitialized = false;

function handleUpdateMatchClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;

  const btnAction = e.target.closest('[data-action="update-match-results"]');
  if (btnAction) {
    if (typeof e.preventDefault === 'function') e.preventDefault();
    return updateMatchResults(btnAction);
  }

  const btnFallback = e.target.closest('#updateMatchResults');
  if (btnFallback) {
    if (btnFallback.getAttribute('onclick')) return; // legacy template still active
    if (typeof e.preventDefault === 'function') e.preventDefault();
    return updateMatchResults(btnFallback);
  }
}

/**
 * Initialise delegated handlers for Update Match Results buttons
 */
export function initializeUpdateMatchResults() {
  if (!updateMatchResultsInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleUpdateMatchClick);
    updateMatchResultsInitialized = true;
  }
}
