/**
 * Club Player Remove - Modularized
 * Replaces legacy Racketmanager.clubPlayerRemove
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Remove selected club players for the given gender
 * @param {string} formSelector - CSS selector for the gender-specific form
 * @param {string} gender - 'M' or 'F'
 */
export async function clubPlayerRemove(formSelector, gender) {
  const formEl = document.querySelector(formSelector);
  if (!formEl) {return;}

  const formData = new FormData(formEl);
  formData.append('action', 'racketmanager_club_players_remove');
  const body = new URLSearchParams(formData).toString();

  const alertField = document.querySelector(`#playerDel${gender}Response`);
  const alertText = document.querySelector(`#playerDel${gender}ResponseText`);

  // Reset alerts and validation
  if (alertField) {
    alertField.style.display = 'none';
    alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
  }
  if (alertText) {alertText.innerHTML = '';}
  document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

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
      handleAjaxError(response || { status: res.status, statusText: res.statusText }, alertText, alertField);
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

    // Remove each checked row from the table (parity with legacy)
    try {
      const checked = formEl.querySelectorAll('input.checkbox:checked');
      checked.forEach((input) => {
        const rosterId = input.value;
        const row = document.querySelector(`#club_player-${rosterId}`);
        if (row) {row.remove();}
      });
    } catch (e) { console.error(e); }
  } catch (err) {
    handleAjaxError(err, alertText, alertField);
  } finally {
    if (alertField) {alertField.style.display = '';}
  }
}

function handleClubPlayerRemoveClick(e) {
  const trigger = e.target.closest('[data-action="club-player-remove"], #clubPlayerRemoveSubmit');
  if (!trigger) {return;}

  if (e && typeof e.preventDefault === 'function') {e.preventDefault();}
  if (trigger.getAttribute?.('onclick')) {return;}

  const formId = trigger.dataset?.formId;
  const gender = trigger.dataset?.gender;
  // If attributes not provided (legacy id case), attempt to infer from enclosing table heading
  const formTarget = formId || trigger.form?.id;
  const selector = formTarget ? `#${formTarget}` : undefined;
  if (!selector || !gender) {return;}
  return clubPlayerRemove(selector, gender);
}

export function initializeClubPlayerRemove() {
  document.removeEventListener('click', handleClubPlayerRemoveClick);
  document.addEventListener('click', handleClubPlayerRemoveClick);
}
