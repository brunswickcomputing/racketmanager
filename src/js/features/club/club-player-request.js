/**
 * Club Player Request - Modularized
 * Replaces legacy Racketmanager.club_player_request
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

const FORM_ID = '#playerRequestFrm';
const ALERT_FIELD = '#playerAddResponse';
const ALERT_TEXT = '#playerAddResponseText';

export async function clubPlayerRequest() {
  const formEl = document.querySelector(FORM_ID);
  if (!formEl) {return;}

  const formData = new FormData(formEl);
  formData.append('action', 'racketmanager_club_player_request');
  const body = new URLSearchParams(formData).toString();

  const alertField = document.querySelector(ALERT_FIELD);
  const alertText = document.querySelector(ALERT_TEXT);

  // Prep UI
  if (alertField) {
    alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    alertField.style.display = 'none';
  }
  if (alertText) {alertText.innerHTML = '';}
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  document.querySelectorAll('.invalid-feedback').forEach((el) => { el.innerHTML = ''; });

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
      if (alertField) {alertField.style.display = '';}
      return;
    }

    const data = response?.data ? response.data : {};
    const msg = typeof data === 'string' ? data : (data.msg || '');
    const status = data.status || 'success';
    if (alertField) {
      alertField.classList.add(`alert--${status}`);
    }
    if (alertText) {alertText.innerHTML = msg;}
  } catch (err) {
    handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
  } finally {
    if (alertField) {alertField.style.display = '';}
  }
}

function handleClubPlayerRequestClick(e) {
  const trigger = e.target.closest('[data-action="club-player-request"], #clubPlayerUpdateSubmit');
  if (!trigger) {return;}

  if (e && typeof e.preventDefault === 'function') {e.preventDefault();}
  // Ignore if legacy inline onclick exists (should be removed, but guard)
  if (trigger.getAttribute?.('onclick')) {return;}
  return clubPlayerRequest();
}

export function initializeClubPlayerRequest() {
  document.removeEventListener('click', handleClubPlayerRequestClick);
  document.addEventListener('click', handleClubPlayerRequestClick);
}
