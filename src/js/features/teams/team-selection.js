/**
 * Team selection and AJAX operations (refactored)
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

/**
 * Safely set a field value if the element exists
 * @param {string} selector
 * @param {any} value
 */
function setFieldValue(selector, value) {
    const el = document.querySelector(selector);
    if (el) {
        el.value = value ?? '';
    }
}

/**
 * Show loading splash and hide the response area
 */
function showLoading(splashSel, responseSel) {
    const splash = document.querySelector(splashSel);
    if (splash) {
        splash.classList.remove('d-none');
        splash.style.opacity = '1';
        splash.style.display = '';
    }
    const resp = document.querySelector(responseSel);
    if (resp) {
        resp.style.display = 'none';
    }
}

/**
 * Hide loading splash and show the response area
 */
function hideLoading(splashSel, responseSel) {
    const splash = document.querySelector(splashSel);
    if (splash) {
        splash.style.opacity = '0';
        splash.style.display = 'none';
    }
    const resp = document.querySelector(responseSel);
    if (resp) {
        resp.style.display = '';
    }
}

export async function handleTeamSelectionChange(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const cupTeamSelect = e.target.closest('select.cupteam');
    if (!cupTeamSelect) {return;}

    const teamId = cupTeamSelect.value;
    // name appears like team[EVENT]; extract EVENT
    const name = cupTeamSelect.name || '';
    const eventId = name.substring(5, name.length - 1);

    const notifyField = `#team-${eventId}`;
    const responseField = `#team-dtls-${eventId}`;
    const splash = `#splash-${eventId}`;

    const notifyEl = document.querySelector(notifyField);
    if (notifyEl) {
        notifyEl.classList.remove('is-invalid');
    }
    showLoading(splash, responseField);

    // Build AJAX data
    const params = new URLSearchParams({
        teamId: String(teamId),
        eventId: String(eventId),
        action: 'racketmanager_get_team_info',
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

        const response = await res.json().catch(() => null);
        if (!res.ok || !response?.data?.info) {
            const feedback = document.querySelector(`${notifyField}Feedback`);
            const message = response?.data?.msg || res.statusText || 'An error occurred';
            if (feedback) {feedback.textContent = message;}
            if (notifyEl) {
                notifyEl.classList.add('is-invalid');
                notifyEl.style.display = '';
            }
            return;
        }

        const team_info = response.data.info || {};
        const captainInput = `captain-${eventId}`;
        const ref = captainInput.substring(7);

        setFieldValue(`#${captainInput}`, team_info.captain_name);
        setFieldValue(`#captainId${ref}`, team_info.captain_id);
        setFieldValue(`#contactno${ref}`, team_info.captain_contact_no);
        setFieldValue(`#contactemail${ref}`, team_info.captain_email);
        setFieldValue(`#matchday${ref}`, team_info.match_day_num);
        setFieldValue(`#matchtime${ref}`, team_info.match_time);
    } catch (err) {
        const feedback = document.querySelector(`${notifyField}Feedback`);
        const message = err?.message || 'An error occurred';
        if (feedback) {feedback.textContent = message;}
        if (notifyEl) {
            notifyEl.classList.add('is-invalid');
            notifyEl.style.display = '';
        }
    } finally {
        hideLoading(splash, responseField);
    }
}

export function initializeTeamSelection() {
    document.removeEventListener('change', handleTeamSelectionChange);
    document.addEventListener('change', handleTeamSelectionChange);
}
