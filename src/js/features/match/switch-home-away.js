/**
 * Switch Home and Away (Modularized)
 * Mirrors legacy Racketmanager.switchHomeAway used in match options modal.
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { hideModal } from '../modals';
import { fetchWithTelemetry } from '../telemetry';
import { matchHeader } from './match-header.js';

const ALERT_MATCH_OPTIONS = '#matchOptionsAlert';
const ALERT_MATCH_OPTIONS_TEXT = '#alertMatchOptionsResponse';
const ALERT_FIXTURE_SWITCH = '#switchFixtureAlert';
const ALERT_FIXTURE_SWITCH_TEXT = '#alertSwitchFixtureResponse';

/**
 * Reset visibility and state modifiers on an alert container
 * @param {HTMLElement|null} alertEl
 */
function resetAlertElement(alertEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
}

/**
 * Handle and display AJAX error message and alert container
 * @param {Object} error
 * @param {HTMLElement|null} alertEl
 */
function displaySwitchError(error, alertEl) {
    handleAjaxError(error, ALERT_FIXTURE_SWITCH_TEXT, ALERT_FIXTURE_SWITCH);
    if (alertEl) {
        alertEl.style.display = '';
    }
}

/**
 * Display success alert and update message text
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} textEl
 * @param {string} [message='']
 */
function displaySuccessAlert(alertEl, textEl, message = '') {
    if (alertEl) {
        alertEl.classList.add('alert--success');
        alertEl.style.display = '';
    }
    if (textEl) {
        textEl.innerHTML = message;
    }
}

/**
 * Safely hide a modal by selector
 * @param {string|null} modalSelector
 */
function safelyHideModal(modalSelector) {
    if (modalSelector) {
        try {
            hideModal(modalSelector);
        } catch (e) {
            console.error(e);
        }
    }
}

/**
 * Safely refresh match header
 * @param {string|number|undefined} matchId
 */
async function safelyRefreshMatchHeader(matchId) {
    try {
        await matchHeader(matchId);
    } catch (e) {
        console.error(e);
    }
}

/**
 * Safely update browser URL state without throwing
 * @param {string|undefined} linkUrl
 */
function updateBrowserUrl(linkUrl) {
    if (linkUrl && history.replaceState) {
        try {
            history.replaceState('', document.title, linkUrl);
        } catch (e) {
            console.error(e);
        }
    }
}

/**
 * Perform switch home/away request
 * @param {HTMLElement} link - clicked button inside the form
 */
export async function switchHomeAway(link) {
    if (!link?.form) {return;}

    const alertMatchOptionsEl = document.querySelector(ALERT_MATCH_OPTIONS);
    const alertMatchOptionsTextEl = document.querySelector(ALERT_MATCH_OPTIONS_TEXT);
    const alertFixtureSwitchEl = document.querySelector(ALERT_FIXTURE_SWITCH);

    resetAlertElement(alertMatchOptionsEl);
    resetAlertElement(alertFixtureSwitchEl);
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const params = new URLSearchParams(new FormData(link.form));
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

        if (!res.ok || data?.success === false) {
            const errorData = data || { status: res.status, statusText: res.statusText };
            displaySwitchError(errorData, alertFixtureSwitchEl);
            return;
        }

        const payload = data?.data || {};
        const message = payload.msg || '';
        const modal = payload.modal ? `#${payload.modal}` : null;
        const matchId = payload.match_id || payload.matach_id; // tolerate legacy typo

        displaySuccessAlert(alertMatchOptionsEl, alertMatchOptionsTextEl, message);
        safelyHideModal(modal);
        await safelyRefreshMatchHeader(matchId);
        updateBrowserUrl(payload.link);
    } catch (err) {
        displaySwitchError(err, alertFixtureSwitchEl);
    }
}

let switchHomeAwayInitialized = false;

function handleSwitchHomeAwayClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const link = e.target.closest('[data-action="switch-home-away"]');
  if (!link) {return;}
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
