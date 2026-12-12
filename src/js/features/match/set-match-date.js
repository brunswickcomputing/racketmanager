/**
 * Set Match Date - Modularized
 * Mirrors legacy Racketmanager.setMatchDate with centralised config and error handling.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { fetchWithTelemetry } from '../telemetry';
import { matchHeader } from './match-header.js';

const ALERT_MATCH = '#matchAlert';
const ALERT_MATCH_TEXT = '#matchAlertResponse';
const ALERT_DATE = '#matchDateAlert';
const ALERT_DATE_TEXT = '#alertMatchDateResponse';
const UPDATE_STATUS_RESPONSE = '#updateStatusResponse';

/**
 * Render success alerts for match date update
 * @param {Object} data
 * @param {string} alert1
 * @param {string} alert1Text
 */
function renderMatchDateAlerts(data, alert1, alert1Text) {
  const message = data.msg;

  const dateAlertEl = document.querySelector(ALERT_DATE);
  if (dateAlertEl) {
    dateAlertEl.classList.remove('alert--warning', 'alert--danger');
    dateAlertEl.classList.add('alert--success');
    dateAlertEl.style.display = '';
  }
  const alertDateText = document.querySelector(ALERT_DATE_TEXT);
  if (alertDateText) {
    alertDateText.innerHTML = message;
  }

  const alert1El = document.querySelector(alert1);
  if (alert1El) {
    alert1El.classList.remove('alert--warning', 'alert--danger');
    alert1El.classList.add('alert--success');
    alert1El.style.display = '';
  }
  const alert1TextEl = document.querySelector(alert1Text);
  if (alert1TextEl) {
    alert1TextEl.innerHTML = message;
  }
}

function updateTournamentDateUI(matchDate) {
  const tournamentDateHeader = document.getElementById('match-tournament-date-header');
  if (tournamentDateHeader) {
    tournamentDateHeader.innerHTML = matchDate;
  }
}

const modalHiddenHandlers = new WeakMap();

function updateLeagueMatchDateUI(data, link, matchId) {
  const modalEl = link?.closest('.modal') || (data.modal ? document.getElementById(data.modal) : null) || document.getElementById('matchModal');
  if (modalEl) {
    const previousHandler = modalHiddenHandlers.get(modalEl);
    if (previousHandler) {
      modalEl.removeEventListener('hidden.bs.modal', previousHandler);
    }

    const onHidden = function () {
      modalHiddenHandlers.delete(modalEl);
        void matchHeader(matchId);
    };

    modalHiddenHandlers.set(modalEl, onHidden);
    modalEl.addEventListener('hidden.bs.modal', onHidden, { once: true });
    return;
  }
    void matchHeader(matchId);
}

/**
 * Update match date in UI headers or defer match header update on modal hide
 * @param {Object} data
 * @param {boolean} isTournament
 * @param {HTMLElement} link
 * @param {string|number} matchId
 */
function updateMatchDateUI(data, isTournament, link, matchId) {
  const matchDate = data.schedule_date;
  if (!matchDate) {
    return;
  }

  if (isTournament) {
    updateTournamentDateUI(matchDate);
    return;
  }

  updateLeagueMatchDateUI(data, link, matchId);
}

const ACTION_SET_FIXTURE_DATE = 'racketmanager_set_fixture_date';
const ALERT_MATCH_OPTIONS = '#matchOptionsAlert';
const ALERT_MATCH_OPTIONS_TEXT = '#alertMatchOptionsResponse';
const REQUEST_HEADERS = {
    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
    'X-Requested-With': 'XMLHttpRequest',
};

/**
 * Reset an alert element visual state and visibility.
 * @param {HTMLElement|null} element
 */
function resetAlertElement(element) {
    if (element) {
        element.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        element.style.display = 'none';
    }
}

/**
 * Reset UI alert messages and validation state before form submission.
 * @param {HTMLElement|null} alert1El
 * @param {HTMLElement|null} alertDateEl
 */
function resetFormFeedback(alert1El, alertDateEl) {
    resetAlertElement(alert1El);
    resetAlertElement(alertDateEl);
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const updateStatusResponseEl = document.querySelector(UPDATE_STATUS_RESPONSE);
    if (updateStatusResponseEl) {
        if ('value' in updateStatusResponseEl) {
            updateStatusResponseEl.value = '';
        }
        updateStatusResponseEl.style.display = 'none';
    }
}

/**
 * Build URLSearchParams from the form and set the action parameter.
 * @param {HTMLFormElement} form
 * @returns {URLSearchParams}
 */
function serializeMatchDateFormData(form) {
    const params = new URLSearchParams(new FormData(form));
    params.set('action', ACTION_SET_FIXTURE_DATE);
    return params;
}

/**
 * Handle AJAX error and ensure the date alert is made visible.
 * @param {unknown} error
 * @param {HTMLElement|null} alertDateEl
 */
function displayMatchDateError(error, alertDateEl) {
    handleAjaxError(error, ALERT_DATE_TEXT, ALERT_DATE);
    if (alertDateEl) {
        alertDateEl.style.display = '';
    }
}

/**
 * Submit match date form
 * @param {HTMLElement} link - Button inside the form
 * @param {boolean} isTournament - indicates tournament page variant
 */
export async function setMatchDate(link, isTournament = false) {
    if (!link?.form) {
        return;
    }

    const alert1 = isTournament ? ALERT_MATCH : ALERT_MATCH_OPTIONS;
    const alert1Text = isTournament ? ALERT_MATCH_TEXT : ALERT_MATCH_OPTIONS_TEXT;

    const alert1El = document.querySelector(alert1);
    const alertDateEl = document.querySelector(ALERT_DATE);

    resetFormFeedback(alert1El, alertDateEl);

    const params = serializeMatchDateFormData(link.form);

    try {
        const res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: REQUEST_HEADERS,
            body: params.toString(),
        });

        const data = await res.json().catch(() => null);

        if (!res.ok || (data?.success === false)) {
            const error = data || { status: res.status, statusText: res.statusText };
            displayMatchDateError(error, alertDateEl);
            return;
        }

        const payload = data?.data || {};
        const matchId = payload.match_id;

        renderMatchDateAlerts(payload, alert1, alert1Text);
        updateMatchDateUI(payload, isTournament, link, matchId);
    } catch (err) {
        displayMatchDateError(err, alertDateEl);
    }
}

let setMatchDateInitialized = false;

function handleSetMatchDateClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const link = e.target.closest('button[data-action="set-match-date"], a[data-action="set-match-date"], [data-action="set-match-date"]:not(input)');
  if (!link || link.tagName === 'INPUT') {return;}
  if (typeof e.preventDefault === 'function') {
    e.preventDefault();
  }
  const isTournament = link.dataset?.isTournament === 'true';
  return setMatchDate(link, isTournament);
}

export function initializeSetMatchDate() {
  if (!setMatchDateInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleSetMatchDateClick);
    setMatchDateInitialized = true;
  }
}
