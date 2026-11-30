/**
 * Reset Match Result - Modularized
 * Mirrors legacy Racketmanager.resetMatchResult
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from '../modals/modal-utils.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { matchHeader } from './match-header.js';
import { resetMatchScoresByFormId } from './reset-match-scores.js';

const ALERT_MATCH = '#matchAlert';
const ALERT_MATCH_TEXT = '#matchAlertResponse';
const ALERT_OPTIONS = '#matchOptionsAlert';
const ALERT_OPTIONS_TEXT = '#alertMatchOptionsResponse';
const ALERT_RESET = '#matchResetAlert';
const ALERT_RESET_TEXT = '#alertMatchResetResponse';

/**
 * Submit reset match result
 * @param {HTMLElement} link - Button inside the form
 * @param {boolean} isTournament - indicates tournament page variant
 */
export async function resetMatchResult(link, isTournament = false) {
  if (!link?.form) return;

  const alert1 = isTournament ? ALERT_MATCH : ALERT_OPTIONS;
  const alert1Text = isTournament ? ALERT_MATCH_TEXT : ALERT_OPTIONS_TEXT;
  const alert2 = ALERT_RESET;
  const alert2Text = ALERT_RESET_TEXT;

  const alert1El = document.querySelector(alert1);
  const alert1TextEl = document.querySelector(alert1Text);
  const alert2El = document.querySelector(alert2);

  if (alert1El) {
    alert1El.style.display = 'none';
    alert1El.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  if (alert2El) {
    alert2El.style.display = 'none';
    alert2El.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }

  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

  const formData = new FormData(link.form);
  const params = new URLSearchParams();
  for (const [key, value] of formData.entries()) {
    params.append(key, value);
  }
  params.set('action', 'racketmanager_reset_fixture_result');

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
      handleAjaxError(data || { status: res.status, statusText: res.statusText }, alert2Text, alert2);
      if (alert2El) {
        alert2El.style.display = '';
      }
    } else {
      const payload = data?.data || {};
      const message = payload.msg;
      const modalId = payload.modal ? `#${payload.modal}` : null;
      const matchId = payload.match_id;

      if (alert1El) {
        alert1El.classList.add('alert--success');
        alert1El.style.display = '';
      }
      if (alert1TextEl) {
        alert1TextEl.innerHTML = message || '';
      }

      if (modalId) {
        try {
          hideModal(modalId);
        } catch (e) {
          console.error(e);
        }
      }

      // Refresh header
      matchHeader(matchId);

      // Also reset any visible match score input forms, if present
      const candidates = [`form-match-${matchId}`, 'match-view', 'match'];
      candidates.forEach((id) => {
        if (document.getElementById(id)) {
          resetMatchScoresByFormId(id);
        }
      });

      // Optional URL update
      if (payload.link && history.replaceState) {
        try {
          history.replaceState('', document.title, payload.link);
        } catch (e) {
          console.error(e);
        }
      }
    }
  } catch (err) {
    handleAjaxError(err, alert2Text, alert2);
    if (alert2El) {
      alert2El.style.display = '';
    }
  }
}

let resetMatchResultInitialized = false;

function handleResetMatchResultClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') return;
  const link = e.target.closest('[data-action="reset-match-result"]');
  if (!link) return;
  if (typeof e.preventDefault === 'function') {
    e.preventDefault();
  }
  const isTournament = link.dataset?.isTournament === 'true';
  return resetMatchResult(link, isTournament);
}

export function initializeResetMatchResult() {
  if (!resetMatchResultInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleResetMatchResultClick);
    resetMatchResultInitialized = true;
  }
}
