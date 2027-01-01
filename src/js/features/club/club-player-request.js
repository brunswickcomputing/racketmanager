/**
 * Club Player Request - Modularized
 * Replaces legacy Racketmanager.club_player_request
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

const FORM_ID = '#playerRequestFrm';
const ALERT_FIELD = '#playerAddResponse';
const ALERT_TEXT = '#playerAddResponseText';
const MODAL_ID = 'addPlayerModal';

let playerAdded = false;
let submitToken = 0;

function setBusy(busy) {
  const modalEl = document.getElementById(MODAL_ID);
  const splash = modalEl?.querySelector('#splash');
  if (splash) {splash.classList.toggle('d-none', !busy);}
  ['playerLookupStep', 'playerDetailsStep'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {el.classList.toggle('d-none', busy);}
  });
  ['clubPlayerLookupSubmit', 'clubPlayerUpdateSubmit'].forEach((id) => {
    const btn = document.getElementById(id);
    if (btn) {btn.disabled = busy;}
  });
}

let reloadPage = () => window.location.reload();

export async function clubPlayerRequest() {
  const formEl = document.querySelector(FORM_ID);
  if (!formEl) {return;}

  const formData = new FormData(formEl);
  formData.append('action', 'racketmanager_club_player_request');
  const body = new URLSearchParams(formData).toString();

  const alertField = document.querySelector(ALERT_FIELD);
  const alertText = document.querySelector(ALERT_TEXT);

  submitToken += 1;
  const token = submitToken;
  let addedNow = false;
  setBusy(true);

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
    if (token !== submitToken) {
      // Modal was closed while the add was pending: the server change still happened, so refresh the list.
      const lateStatus = response?.data?.status || 'success';
      if (res.ok && response && lateStatus === 'success') {reloadPage();}
      return;
    }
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
    if (status === 'success') {
      playerAdded = true;
      addedNow = true;
    }
  } catch (err) {
    if (token === submitToken) {handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);}
  } finally {
    if (token === submitToken) {
      if (alertField) {alertField.style.display = '';}
      setBusy(false);
      if (addedNow) {
        const submitBtn = document.getElementById('clubPlayerUpdateSubmit');
        if (submitBtn) {submitBtn.disabled = true;}
      }
    }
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

function setValue(id, value) {
  const el = document.getElementById(id);
  if (el) {el.value = value ?? '';}
}

let lookupToken = 0;

function clearDetails() {
  ['btm', 'firstname', 'surname', 'email', 'playerId'].forEach((id) => setValue(id, ''));
  document.querySelectorAll(`${FORM_ID} input[name="gender"]`).forEach((el) => { el.checked = false; });
  setValue('year_of_birth', '');
}

export function clubPlayerLookupReset() {
  lookupToken += 1;
  setBusy(false);
  clearDetails();
  document.querySelectorAll(`${FORM_ID} .is-invalid`).forEach((el) => el.classList.remove('is-invalid'));
  document.querySelectorAll(`${FORM_ID} .invalid-feedback`).forEach((el) => { el.textContent = ''; });
  const alertField = document.querySelector(ALERT_FIELD);
  if (alertField) {alertField.style.display = 'none';}
  showDetailsStep(false);
}

function showDetailsStep(show) {
  const lookupStep = document.getElementById('playerLookupStep');
  const detailsStep = document.getElementById('playerDetailsStep');
  if (lookupStep) {lookupStep.style.display = show ? 'none' : '';}
  if (detailsStep) {detailsStep.style.display = show ? '' : 'none';}
}

export function resetClubPlayerModal() {
  lookupToken += 1;
  setBusy(false);
  const formEl = document.querySelector(FORM_ID);
  if (formEl) {formEl.reset();}
  setValue('playerId', '');
  document.querySelectorAll(`${FORM_ID} .is-invalid`).forEach((el) => el.classList.remove('is-invalid'));
  document.querySelectorAll(`${FORM_ID} .invalid-feedback`).forEach((el) => { el.textContent = ''; });
  const alertField = document.querySelector(ALERT_FIELD);
  const alertText = document.querySelector(ALERT_TEXT);
  if (alertField) {
    alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    alertField.style.display = 'none';
  }
  if (alertText) {alertText.textContent = '';}
  submitToken += 1;
  const modalEl = document.getElementById(MODAL_ID);
  showDetailsStep(modalEl?.dataset.ltaRequired !== '1');
}

function handleModalHidden(e) {
  if (!e.target || e.target.id !== MODAL_ID) {return;}
  const added = playerAdded;
  playerAdded = false;
  resetClubPlayerModal();
  if (added) {reloadPage();}
}

export async function clubPlayerLookup() {
  const formEl = document.querySelector(FORM_ID);
  if (!formEl) {return;}

  lookupToken += 1;
  const token = lookupToken;
  const formData = new FormData(formEl);
  const btm = (document.getElementById('btmLookup')?.value ?? '').trim();
  const body = new URLSearchParams({
    action: 'racketmanager_club_player_lookup',
    racketmanager_nonce: formData.get('racketmanager_nonce') ?? '',
    btm,
    club: formData.get('club') ?? '',
  }).toString();
  showDetailsStep(false);
  clearDetails();
  setBusy(true);

  const alertField = document.querySelector(ALERT_FIELD);
  const alertText = document.querySelector(ALERT_TEXT);
  if (alertField) {
    alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    alertField.style.display = 'none';
  }
  if (alertText) {alertText.textContent = '';}
  document.querySelectorAll(`${FORM_ID} .is-invalid`).forEach((el) => el.classList.remove('is-invalid'));
  document.querySelectorAll(`${FORM_ID} .invalid-feedback`).forEach((el) => { el.textContent = ''; });

  const showLookupError = (message) => {
    const btmEl = document.getElementById('btmLookup');
    const feedback = document.getElementById('btmLookupFeedback');
    if (btmEl) {btmEl.classList.add('is-invalid');}
    if (feedback) {feedback.textContent = message;}
  };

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
    if (token !== lookupToken) {return;}
    if (!res.ok || !response) {
      const data = response?.data ?? {};
      showLookupError((data.err_msgs && data.err_msgs[0]) || data.msg || res.statusText);
      return;
    }
    const data = response.data ?? {};
    setValue('btm', btm);
    setValue('playerId', data.source === 'local' && data.player_id ? String(data.player_id) : '');
    setValue('firstname', data.firstname);
    setValue('surname', data.surname);
    const yob = document.getElementById('year_of_birth');
    const yobValue = data.year_of_birth ? String(data.year_of_birth) : '';
    if (yob && yobValue && Array.from(yob.options ?? []).some((option) => option.value === yobValue)) {
      yob.value = yobValue;
    }
    if (data.gender === 'M' || data.gender === 'F') {
      const radio = document.getElementById(data.gender === 'M' ? 'genderMale' : 'genderFemale');
      if (radio) {radio.checked = true;}
    }
    showDetailsStep(true);
    if (alertField && alertText) {
      alertField.classList.add('alert--success');
      alertText.textContent = data.msg || '';
      alertField.style.display = '';
    }
  } catch (err) {
    if (token !== lookupToken) {return;}
    showLookupError(err?.message || 'Lookup failed');
  } finally {
    if (token === lookupToken) {setBusy(false);}
  }
}

function handleClubPlayerSearchAgainClick(e) {
  const trigger = e.target.closest('[data-action="club-player-lookup-reset"]');
  if (!trigger) {return;}
  e.preventDefault();
  clubPlayerLookupReset();
}

function handleClubPlayerLookupClick(e) {
  const trigger = e.target.closest('[data-action="club-player-lookup"]');
  if (!trigger) {return;}
  e.preventDefault();
  return clubPlayerLookup();
}

export function initializeClubPlayerRequest({ reloadPage: reload = () => window.location.reload() } = {}) {
  reloadPage = reload;
  playerAdded = false;
  document.removeEventListener('click', handleClubPlayerRequestClick);
  document.addEventListener('click', handleClubPlayerRequestClick);
  document.removeEventListener('click', handleClubPlayerSearchAgainClick);
  document.addEventListener('click', handleClubPlayerSearchAgainClick);
  document.removeEventListener('hidden.bs.modal', handleModalHidden);
  document.addEventListener('hidden.bs.modal', handleModalHidden);
  document.removeEventListener('click', handleClubPlayerLookupClick);
  document.addEventListener('click', handleClubPlayerLookupClick);
}
