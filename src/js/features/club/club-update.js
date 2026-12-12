import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

/**
 * Club Update Feature
 * Modularized version of legacy Racketmanager.updateClub
 */

/**
 * Perform club update via AJAX.
 * @param {Event} [e] - click event
 * @param {HTMLElement} link - button inside a form; expects 'link.form'
 */
export async function updateClub(e, link) {
    if (e && typeof e.preventDefault === 'function') {e.preventDefault();}

    if (!link?.form) {
        console.error('updateClub: invalid link/form');
        return false;
    }

    const formEl = link.form;
    const formData = new FormData(formEl);
    formData.append('action', 'racketmanager_update_club');
    const body = new URLSearchParams(formData).toString();

    const submitButton = document.querySelector('#updateClubSubmit');
    const alertField = document.querySelector('#clubUpdateResponse');
    const alertTextField = document.querySelector('#clubUpdateResponseText');

    // Reset UI
    if (submitButton) {submitButton.style.display = 'none';}
    if (alertField) {
        alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        alertField.style.display = 'none';
    }
    if (alertTextField) {alertTextField.innerHTML = '';}
    document.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback').forEach((el) => { el.innerHTML = ''; });
    document.querySelectorAll('.invalid-tooltip').forEach((el) => { el.innerHTML = ''; });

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
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, alertTextField, alertField);
            return false;
        }

        const status = response.data?.status || 'success';
        const alertClass = `alert--${status}`;
        if (alertField) {alertField.classList.add(alertClass);}
        if (alertTextField) {alertTextField.innerHTML = response.data?.msg || '';}
    } catch (err) {
        handleAjaxError(err, alertTextField, alertField);
    } finally {
        if (alertField) {alertField.style.display = '';}
        if (submitButton) {submitButton.style.display = '';}
    }

    return false;
}

function handleClubUpdateClick(e) {
    const trigger = e.target.closest('#updateClubSubmit');
    if (!trigger) {return;}
    return updateClub(e, trigger);
}

/**
 * Initialise feature: bind click to #updateClubSubmit using delegated event.
 */
export function initializeClubUpdate() {
    document.removeEventListener('click', handleClubUpdateClick);
    document.addEventListener('click', handleClubUpdateClick);
}
