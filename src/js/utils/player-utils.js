
/**
 * Player-related utility functions
 */
import { getAjaxUrl, getAjaxNonce } from '../config/ajax-config.js';

/**
 * Set notification message on a target element.
 *
 * @param {string|HTMLElement|null} notifyField
 * @param {string} message
 * @param {boolean} [isError=true]
 */
function setNotification(notifyField, message, isError = true) {
    if (!notifyField || typeof document === 'undefined') {return;}
    const el = typeof notifyField === 'string' ? document.querySelector(notifyField) : notifyField;
    if (!el) {return;}

    el.textContent = message;
    if (isError) {
        el.classList.add('error');
    } else {
        el.classList.remove('error');
    }
    el.style.display = 'block';
}

/**
 * Build URL search parameters for player lookup request.
 *
 * @param {object} params
 * @returns {URLSearchParams}
 */
function buildPlayerSearchParams({ type, name, club, partnerGender }) {
    const params = new URLSearchParams();
    params.append('action', 'racketmanager_get_player_details');
    params.append('security', getAjaxNonce());
    params.append('type', type);
    params.append('name', name);
    if (club !== null && club !== undefined && club !== '') {
        params.append('club', String(club));
    }
    if (partnerGender !== null && partnerGender !== undefined && partnerGender !== '') {
        params.append('partnerGender', String(partnerGender));
    }
    return params;
}

/**
 * Parse player response payload safely.
 *
 * @param {*} data
 * @returns {Array}
 */
function parsePlayerResponseData(data) {
    if (!data) {return [];}
    try {
        const results = typeof data === 'string' ? JSON.parse(data) : data;
        if (!results) {
            return [];
        }
        return Array.isArray(results) ? results : [results];
    } catch (e) {
        console.error('Error parsing player data:', e);
        return [];
    }
}

/**
 * Get player details via AJAX
 *
 * @param {string} type - Lookup type ('name' or 'btm')
 * @param {string} name - Search term
 * @param {number|string|null} [club=null] - Club ID
 * @param {string|HTMLElement|null} [notifyField=null] - Notification field selector
 * @param {string|null} [partnerGender=null] - Partner gender filter
 * @param {AbortSignal|null} [signal=null] - Optional AbortSignal
 * @returns {Promise<Array>} Player results
 */
export async function getPlayerDetails(
    type,
    name,
    club = null,
    notifyField = null,
    partnerGender = null,
    signal = null
) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') {
        return [];
    }

    const params = buildPlayerSearchParams({ type, name, club, partnerGender });

    try {
        const fetchOptions = {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        };
        if (signal) {
            fetchOptions.signal = signal;
        }

        const res = await fetch(getAjaxUrl(), fetchOptions);
        if (!res.ok) {
            console.error('Player lookup error:', res.statusText);
            setNotification(notifyField, 'Error connecting to server', true);
            return [];
        }

        const response = await res.json();
        if (response?.success) {
            return parsePlayerResponseData(response.data);
        }

        setNotification(notifyField, response?.data || 'Error fetching player details', true);
        return [];
    } catch (err) {
        if (err?.name === 'AbortError') {
            return [];
        }
        console.error('Player lookup error:', err?.message || err);
        setNotification(notifyField, 'Error connecting to server', true);
        return [];
    }
}

/**
 * Safely assign value to an input element specified by selector or element.
 *
 * @param {string|HTMLElement|null} selector
 * @param {string|number|null} val
 */
function setVal(selector, val) {
    if (!selector || typeof document === 'undefined') {return;}
    const el = typeof selector === 'string' ? document.querySelector(selector) : selector;
    if (el) {
        el.value = val !== undefined && val !== null ? String(val) : '';
    }
}

/**
 * Set player details in form fields
 *
 * @param {Object|null} ui - Autocomplete item container ({ item })
 * @param {string|HTMLElement} player - Player name field selector
 * @param {string|HTMLElement} playerId - Player ID field selector
 * @param {string|HTMLElement} [contactno] - Contact number field selector
 * @param {string|HTMLElement} [contactemail] - Contact email field selector
 * @param {string|HTMLElement} [btm] - LTA tennis number field selector
 */
export function setPlayerDetails(ui, player, playerId, contactno = null, contactemail = null, btm = null) {
    const item = ui?.item;
    if (!item) {
        setVal(player, '');
        setVal(playerId, '');
        if (contactno) {setVal(contactno, '');}
        if (contactemail) {setVal(contactemail, '');}
        if (btm) {setVal(btm, '');}
    } else {
        setVal(player, item.value ?? item.name ?? '');
        setVal(playerId, item.playerId ?? item.id ?? '');
        if (contactno) {setVal(contactno, item.contactno ?? '');}
        if (contactemail) {setVal(contactemail, item.user_email ?? item.email ?? '');}
        if (btm) {setVal(btm, item.btm ?? '');}
    }
}
