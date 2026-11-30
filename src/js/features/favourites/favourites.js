/**
 * Favourites management
 */
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { fetchWithTelemetry } from '../telemetry/index.js';

/**
 * Toggle favourite status for an element
 * @param {HTMLElement} element
 */
export async function toggleFavourite(element) {
    if (!element) return;

    const favouriteId = element.dataset?.favourite || element.getAttribute('data-favourite') || '';
    const favouriteType = element.dataset?.type || element.getAttribute('data-type') || '';
    const rawStatus = element.dataset?.status || element.getAttribute('data-status') || '0';
    const favouriteStatus = parseInt(rawStatus, 10);
    const notifyField = `#fav-msg-${favouriteId}`;
    const notifyEl = document.querySelector(notifyField);

    const icon = element.querySelector('i');

    // Toggle UI state
    if (favouriteStatus === 1) {
        element.setAttribute('data-status', '0');
        if (element.dataset) element.dataset.status = '0';
        element.setAttribute('data-bs-original-title', 'Add favourite');
        element.classList.remove('is-favourite');
        if (icon) icon.classList.remove('fav-icon-svg-selected');
    } else {
        element.setAttribute('data-status', '1');
        if (element.dataset) element.dataset.status = '1';
        element.setAttribute('data-bs-original-title', 'Remove favourite');
        element.classList.add('is-favourite');
        if (icon) icon.classList.add('fav-icon-svg-selected');
    }

    // Build AJAX data
    const params = new URLSearchParams({
        type: String(favouriteType),
        id: String(favouriteId),
        action: 'racketmanager_add_favourite',
        security: getAjaxNonce(),
    });

    try {
        const res = await fetchWithTelemetry(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        const response = await res.json().catch(() => null);

        if (!res.ok || (response && response.success === false)) {
            const errorMsg = response?.data || res.statusText || 'Error updating favourite';
            if (notifyEl) {
                notifyEl.textContent = errorMsg;
                notifyEl.style.display = '';
                notifyEl.classList.add('message-error');
            }
        }
    } catch (err) {
        if (notifyEl) {
            notifyEl.textContent = err?.message || 'Error updating favourite';
            notifyEl.style.display = '';
            notifyEl.classList.add('message-error');
        }
    }
}

let favouritesInitialized = false;

function handleFavouriteClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const btn = e.target.closest('[data-js="add-favourite"]');
    if (!btn) return;
    if (typeof e.preventDefault === 'function') e.preventDefault();
    toggleFavourite(btn);
}

export function initializeFavourites() {
    if (!favouritesInitialized) {
        document.addEventListener('click', handleFavouriteClick);
        favouritesInitialized = true;
    }
}
