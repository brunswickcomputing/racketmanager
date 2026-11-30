/**
 * Switch Home and Away (Modularized)
 * Mirrors legacy Racketmanager.switchHomeAway used in match options modal.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from '../modals/modal-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { matchHeader } from './match-header.js';

const ALERT_MATCH_OPTIONS = '#matchOptionsAlert';
const ALERT_MATCH_OPTIONS_TEXT = '#alertMatchOptionsResponse';
const ALERT_FIXTURE_SWITCH = '#switchFixtureAlert';
const ALERT_FIXTURE_SWITCH_TEXT = '#alertSwitchFixtureResponse';

/**
 * Perform switch home/away request
 * @param {HTMLElement} link - clicked button inside the form
 */
export async function switchHomeAway(link) {
  if (!link?.form) return;

  const alertMatchOptionsEl = document.querySelector(ALERT_MATCH_OPTIONS);
  const alertMatchOptionsTextEl = document.querySelector(ALERT_MATCH_OPTIONS_TEXT);
  const alertFixtureSwitchEl = document.querySelector(ALERT_FIXTURE_SWITCH);
  const alertFixtureSwitchTextEl = document.querySelector(ALERT_FIXTURE_SWITCH_TEXT);

  // Reset alert states
  if (alertMatchOptionsEl) {
    alertMatchOptionsEl.style.display = 'none';
    alertMatchOptionsEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  if (alertFixtureSwitchEl) {
    alertFixtureSwitchEl.style.display = 'none';
    alertFixtureSwitchEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }

  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

  const formData = new FormData(link.form);
  const params = new URLSearchParams();
  for (const [key, value] of formData.entries()) {
    params.append(key, value);
  }
  params.set('action', 'racketmanager_switch_home_away');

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
      handleAjaxError(data || { status: res.status, statusText: res.statusText }, ALERT_FIXTURE_SWITCH_TEXT, ALERT_FIXTURE_SWITCH);
      if (alertFixtureSwitchEl) {
        alertFixtureSwitchEl.style.display = '';
      }
    } else {
      const payload = data?.data || {};
      const message = payload.msg || '';
      const modal = payload.modal ? `#${payload.modal}` : null;
      const matchId = payload.match_id || payload.matach_id; // tolerate legacy typo

      // Show success
      if (alertMatchOptionsEl) {
        alertMatchOptionsEl.classList.add('alert--success');
        alertMatchOptionsEl.style.display = '';
      }
      if (alertMatchOptionsTextEl) {
        alertMatchOptionsTextEl.innerHTML = message;
      }

      // Hide modal
      if (modal) {
        try {
          hideModal(modal);
        } catch (e) {
          console.error(e);
        }
      }

      // Refresh header if possible
      try {
        matchHeader(matchId);
      } catch (e) {
        console.error(e);
      }

      // Update URL if provided
      if (payload.link && history.replaceState) {
        try {
          history.replaceState('', document.title, payload.link);
        } catch (e) {
          console.error(e);
        }
      }
    }
  } catch (err) {
    handleAjaxError(err, ALERT_FIXTURE_SWITCH_TEXT, ALERT_FIXTURE_SWITCH);
    if (alertFixtureSwitchEl) {
      alertFixtureSwitchEl.style.display = '';
    }
  }
}

let switchHomeAwayInitialized = false;

function handleSwitchHomeAwayClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;
  const link = e.target.closest('[data-action="switch-home-away"]');
  if (!link) return;
  if (typeof e.preventDefault === 'function') {
    e.preventDefault();
  }
  return switchHomeAway(link);
}

/**
 * Initialise delegated handler for switch home/away
 */
export function initializeSwitchHomeAway() {
  if (!switchHomeAwayInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleSwitchHomeAwayClick);
    switchHomeAwayInitialized = true;
  }
}
