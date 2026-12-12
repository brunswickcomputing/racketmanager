/**
 * Favourites management
 */
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { fetchWithTelemetry } from '../telemetry';

const ACTION_ADD_FAVOURITE = 'racketmanager_add_favourite';
const DEFAULT_ERROR_MESSAGE = 'Error updating favourite';
const CLASS_IS_FAVOURITE = 'is-favourite';
const CLASS_ICON_SELECTED = 'fav-icon-svg-selected';
const CLASS_MESSAGE_ERROR = 'message-error';

/**
 * Update UI presentation for favourite toggle
 * @param {HTMLElement} element
 * @param {boolean} isFavourite
 */
function updateFavouriteUI(element, isFavourite) {
    element.dataset.status = isFavourite ? '1' : '0';
    element.dataset.bsOriginalTitle = isFavourite ? 'Remove favourite' : 'Add favourite';
    element.classList.toggle(CLASS_IS_FAVOURITE, isFavourite);

    const icon = element.querySelector('i');
    if (icon) {
        icon.classList.toggle(CLASS_ICON_SELECTED, isFavourite);
    }
}

/**
 * Render error notification message
 * @param {HTMLElement|null} notifyEl
 * @param {string} message
 */
function displayNotificationError(notifyEl, message) {
    if (!notifyEl) {return;}
    notifyEl.textContent = message;
    notifyEl.style.display = '';
    notifyEl.classList.add(CLASS_MESSAGE_ERROR);
}

/**
 * Dispatch favourite update AJAX request
 * @param {string} type
 * @param {string} id
 * @returns {Promise<Response>}
 */
async function sendFavouriteRequest(type, id) {
    const params = new URLSearchParams({
        type: String(type),
        id: String(id),
        action: ACTION_ADD_FAVOURITE,
        security: getAjaxNonce(),
    });

    return fetchWithTelemetry(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });
}

/**
 * Toggle favourite status for an element
 * @param {HTMLElement} element
 */
export async function toggleFavourite(element) {
    if (!element?.dataset) {return;}

    const favouriteId = element.dataset.favourite ?? '';
    const favouriteType = element.dataset.type ?? '';
    const currentStatus = Number.parseInt(element.dataset.status ?? '0', 10);
    const notifyEl = document.querySelector(`#fav-msg-${favouriteId}`);

    const isNextFavourite = currentStatus !== 1;
    updateFavouriteUI(element, isNextFavourite);

    try {
        const res = await sendFavouriteRequest(favouriteType, favouriteId);
        const response = await res.json().catch(() => null);

        if (!res.ok || response?.success === false) {
            const errorMsg = response?.data || res.statusText || DEFAULT_ERROR_MESSAGE;
            displayNotificationError(notifyEl, errorMsg);
        }
    } catch (err) {
        displayNotificationError(notifyEl, err?.message || DEFAULT_ERROR_MESSAGE);
    }
}

let favouritesInitialized = false;

function handleFavouriteClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const btn = e.target.closest('[data-js="add-favourite"]');
    if (!btn) {return;}
    if (typeof e.preventDefault === 'function') {e.preventDefault();}
    void toggleFavourite(btn);
}

export function initializeFavourites() {
    if (!favouritesInitialized) {
        document.addEventListener('click', handleFavouriteClick);
        favouritesInitialized = true;
    }
}
