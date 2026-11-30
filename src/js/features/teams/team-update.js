/**
 * Teams - Team Update (Phase 10 clean-up)
 * Modularized replacement for legacy Racketmanager.updateTeam
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Update a team using the form values inside the clicked button's form
 * @param {HTMLElement} link - the clicked button inside the form
 */
export async function updateTeam(link) {
    if (!link?.form?.id) return;

    // Discover event and team ids from hidden inputs (keeps parity with legacy UI selectors)
    const event = link.form.querySelector('#event_id')?.value || link.form[3]?.value; // legacy index fallback
    const team = link.form.querySelector('#team_id')?.value || link.form[2]?.value;

    // Submit button selector (hide during request, then show)
    const submitButton = `#teamUpdateSubmit-${event}-${team}`;

    // Alert containers per legacy
    const alertField = `#teamUpdateResponse-${event}-${team}`;
    const alertTextField = `#teamUpdateResponseText-${event}-${team}`;

    const formData = new FormData(link.form);
    const params = new URLSearchParams();
    for (const [key, value] of formData.entries()) {
        params.append(key, value);
    }
    if (event && !params.has('event_id')) {
        params.append('event_id', event);
    }
    if (team && !params.has('team_id')) {
        params.append('team_id', team);
    }
    params.set('action', 'racketmanager_update_team');

    // Prep UI
    const submitBtnEl = document.querySelector(submitButton);
    if (submitBtnEl) submitBtnEl.style.display = 'none';

    const alertEl = document.querySelector(alertField);
    if (alertEl) {
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        alertEl.style.display = 'none';
    }
    const alertTextEl = document.querySelector(alertTextField);
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback').forEach(el => {
        if ('value' in el) el.value = '';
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

        const data = await res.json().catch(() => null);

        if (!res.ok || (data && data.success === false)) {
            handleAjaxError(data || { status: res.status, statusText: res.statusText }, alertTextField, alertField);
        } else {
            // Mirror legacy: update captain/contact summary fields if present
            const captainNameField = `#captain-${event}-${team}`;
            const captainNameEl = document.querySelector(captainNameField);
            if (captainNameEl?.value) {
                const teamCaptainNameEl = document.querySelector(`#captain-name-${event}-${team}`);
                if (teamCaptainNameEl) teamCaptainNameEl.textContent = captainNameEl.value;
            }
            const captainContactNoEl = document.querySelector(`#contactno-${event}-${team}`);
            if (captainContactNoEl?.value) {
                const teamContactNoEl = document.querySelector(`#captain-contact-no-${event}-${team}`);
                if (teamContactNoEl) teamContactNoEl.textContent = captainContactNoEl.value;
            }
            const captainContactEmailEl = document.querySelector(`#contactemail-${event}-${team}`);
            if (captainContactEmailEl?.value) {
                const teamContactEmailEl = document.querySelector(`#captain-contact-email-${event}-${team}`);
                if (teamContactEmailEl) teamContactEmailEl.textContent = captainContactEmailEl.value;
            }

            if (alertEl) alertEl.classList.add('alert--success');
            if (alertTextEl) alertTextEl.innerHTML = data?.data ?? '';
        }
    } catch (err) {
        handleAjaxError(err, alertTextField, alertField);
    } finally {
        if (alertEl) alertEl.style.display = '';
        if (submitBtnEl) submitBtnEl.style.display = '';
    }
}

let teamUpdateInitialized = false;

function handleTeamUpdateClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const link = e.target.closest('[data-action="update-team"]');
    if (!link) return;
    if (typeof e.preventDefault === 'function') e.preventDefault();
    updateTeam(link);
}

/**
 * Initialise delegated handler for updating team
 */
export function initializeTeamUpdate() {
    if (!teamUpdateInitialized) {
        document.addEventListener('click', handleTeamUpdateClick);
        teamUpdateInitialized = true;
    }
}
