import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Player Update Feature
 * Modularized version of legacy Racketmanager.updatePlayer
 */

/**
 * Perform player update via AJAX.
 * @param {Event} [e] - click event
 * @param {HTMLElement} link - button inside a form; expects link.form.id
 */
export async function updatePlayer(e, link) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();

    if (!link?.form?.id) {
        console.error('updatePlayer: invalid link/form');
        return false;
    }

    const formEl = link.form;
    const formData = new FormData(formEl);
    const params = new URLSearchParams();
    for (const [key, value] of formData.entries()) {
        params.append(key, value);
    }
    params.set('action', 'racketmanager_update_player');

    const submitButton = document.querySelector('#updatePlayerSubmit');
    const alertField = document.querySelector('#playerUpdateResponse');
    const alertTextField = document.querySelector('#playerUpdateResponseText');

    // Reset UI
    if (submitButton) submitButton.style.display = 'none';
    if (alertField) {
        alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        alertField.style.display = 'none';
    }
    if (alertTextField) alertTextField.innerHTML = '';
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback').forEach((el) => {
        if ('value' in el) el.value = '';
        el.textContent = '';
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

        if (!res.ok || (response && response.success === false)) {
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, alertTextField, alertField);
        } else {
            const data = response?.data || {};
            const alertClass = data.state ? `alert--${data.state}` : 'alert--success';
            if (alertField) alertField.classList.add(alertClass);
            if (alertTextField) alertTextField.innerHTML = data.msg ?? '';
        }
    } catch (err) {
        handleAjaxError(err, alertTextField, alertField);
    } finally {
        if (alertField) alertField.style.display = '';
        if (submitButton) submitButton.style.display = '';
    }

    return false;
}

let playerUpdateInitialized = false;

function handlePlayerUpdateClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const btn = e.target.closest('#updatePlayerSubmit');
    if (!btn) return;
    return updatePlayer(e, btn);
}

/**
 * Initialise feature: bind click to #updatePlayerSubmit.
 */
export function initializePlayerUpdate() {
    if (!playerUpdateInitialized) {
        document.addEventListener('click', handlePlayerUpdateClick);
        playerUpdateInitialized = true;
    }
}
