/**
 * Admin team form autocomplete: player details lookup, native dropdown, and field population.
 *
 * @module features/teams/team-autocomplete
 */

import { getPlayerDetails as fetchPlayerDetails } from '../../utils/player-utils.js';
import {
    attachNativeAutocomplete,


} from '../autocomplete/autocomplete-helpers.js';

export {
    attachNativeAutocomplete,


};

/**
 * Notify user of a player lookup failure using the legacy alert.
 */
function notifyLookupError() {
    if (typeof alert === 'function') {
        alert('Ajax error on getting player');
    }
}

/**
 * Lookup player details, preserving the legacy alert when the lookup fails.
 *
 * @param {string} type
 * @param {string} name
 * @param {number|string|null} [club=null]
 * @param {string|HTMLElement|null} [notifyField=null]
 * @param {string|null} [partnerGender=null]
 * @param {AbortSignal|null} [signal=null]
 * @returns {Promise<Array>}
 */
export async function getPlayerDetails(
    type,
    name,
    club = null,
    notifyField = null,
    partnerGender = null,
    signal = null
) {
    if (notifyField) {
        return fetchPlayerDetails(type, name, club, notifyField, partnerGender, signal);
    }

    const errorTracker = typeof document !== 'undefined' && typeof document.createElement === 'function'
        ? document.createElement('div')
        : null;

    const results = await fetchPlayerDetails(type, name, club, errorTracker, partnerGender, signal);

    if (errorTracker?.textContent) {
        notifyLookupError();
    }

    return results;
}

/**
 * Assign a value safely to an input element by ID.
 *
 * @param {string} id
 * @param {string|number|null} val
 */
function setVal(id, val) {
    const el = document.getElementById(id);
    if (el) {
        el.value = val !== undefined && val !== null ? String(val) : '';
    }
}

/**
 * Handle selection of player 1.
 *
 * @param {object} item
 */
export function handlePlayer1Select(item) {
    const playerId = item.playerId ?? item.id ?? '';
    const clubId = item.club_id ?? item.club ?? '';
    const captain = item.captain ?? item.value ?? item.label ?? '';
    const phone = item.contactno ?? item.phone ?? '';
    const email = item.user_email ?? item.email ?? '';

    setVal('teamPlayerId1', playerId);
    setVal('clubId', clubId);
    setVal('captain', captain);
    setVal('captainId', playerId);
    setVal('contactno', phone);
    setVal('contactemail', email);

    const cap = document.getElementById('captain');
    if (cap) {
        cap.dataset.selectedLabel = captain;
    }

    const team1 = document.getElementById('teamPlayer1')?.value || '';
    const teamPlayer2Val = document.getElementById('teamPlayer2')?.value || '';
    let team = team1;
    if (teamPlayer2Val) {
        team = `${team1} / ${teamPlayer2Val}`;
    }
    setVal('team', team);
}

/**
 * Handle clear of player 1.
 */
export function handlePlayer1Clear() {
    setVal('teamPlayerId1', '');
    setVal('clubId', '');
    setVal('captain', '');
    setVal('captainId', '');
    setVal('contactno', '');
    setVal('contactemail', '');
    setVal('team', '');

    const cap = document.getElementById('captain');
    if (cap) {
        delete cap.dataset.selectedLabel;
    }
}

/**
 * Handle selection of player 2.
 *
 * @param {object} item
 */
export function handlePlayer2Select(item) {
    const label = item.value ?? item.label ?? '';
    const playerId = item.playerId ?? item.id ?? '';
    setVal('teamPlayerId2', playerId);

    const team1 = document.getElementById('teamPlayer1')?.value || '';
    const team2 = document.getElementById('teamPlayer2')?.value || '';
    const partnerName = label || team2;
    let team = ` / ${partnerName}`;
    if (team1) {
        team = `${team1} / ${partnerName}`;
    }
    setVal('team', team);
}

/**
 * Handle clear of player 2.
 */
export function handlePlayer2Clear() {
    setVal('teamPlayerId2', '');
    setVal('team', '');
}

/**
 * Handle selection of team captain.
 *
 * @param {object} item
 */
export function handleCaptainSelect(item) {
    const playerId = item.playerId ?? item.id ?? '';
    const phone = item.contactno ?? item.phone ?? '';
    const email = item.user_email ?? item.email ?? '';

    setVal('captainId', playerId);
    setVal('contactno', phone);
    setVal('contactemail', email);
}

/**
 * Handle clear of team captain.
 */
export function handleCaptainClear() {
    setVal('captainId', '');
    setVal('contactno', '');
    setVal('contactemail', '');
}

/**
 * Handle selection of match secretary.
 *
 * @param {object} item
 */
export function handleSecretarySelect(item) {
    const playerId = item.playerId ?? item.id ?? '';
    const phone = item.contactno ?? item.phone ?? '';
    const email = item.user_email ?? item.email ?? '';

    setVal('match_secretary', playerId);
    setVal('match_secretary_contact_no', phone);
    setVal('match_secretary_email', email);
}

/**
 * Handle clear of match secretary.
 */
export function handleSecretaryClear() {
    setVal('match_secretary', '');
    setVal('match_secretary_contact_no', '');
    setVal('match_secretary_email', '');
}

/**
 * Setup autocomplete on player 1 input if present.
 */
function setupPlayer1Autocomplete() {
    const player1 = document.querySelector('#teamPlayer1');
    if (!player1) {return;}

    attachNativeAutocomplete(player1, {
        minLength: 2,
        source: (term, signal) => getPlayerDetails('name', term, null, null, null, signal),
        onSelect: handlePlayer1Select,
        onClear: handlePlayer1Clear,
    });
}

/**
 * Setup autocomplete on player 2 input if present.
 */
function setupPlayer2Autocomplete() {
    const player2 = document.querySelector('#teamPlayer2');
    if (!player2) {return;}

    attachNativeAutocomplete(player2, {
        minLength: 2,
        source: (term, signal) => getPlayerDetails('name', term, null, null, null, signal),
        onSelect: handlePlayer2Select,
        onClear: handlePlayer2Clear,
    });
}

/**
 * Setup autocomplete on captain input if present.
 */
function setupCaptainAutocomplete() {
    const captain = document.querySelector('#captain');
    if (!captain) {return;}

    attachNativeAutocomplete(captain, {
        minLength: 2,
        source: (term, signal) => {
            const club = document.getElementById('clubId')?.value || null;
            return getPlayerDetails('name', term, club, null, null, signal);
        },
        onSelect: handleCaptainSelect,
        onClear: handleCaptainClear,
    });
}

/**
 * Setup autocomplete on match secretary input if present.
 */
function setupSecretaryAutocomplete() {
    const sec = document.querySelector('#match_secretary_name');
    if (!sec) {return;}

    attachNativeAutocomplete(sec, {
        minLength: 2,
        source: (term, signal) => {
            const club = document.getElementById('club_id')?.value || null;
            return getPlayerDetails('name', term, club, null, null, signal);
        },
        onSelect: handleSecretarySelect,
        onClear: handleSecretaryClear,
    });
}

/**
 * Initialise autocompletes on team players, captain, and match secretary inputs if present.
 */
export function initTeamAutocomplete() {
    if (typeof document === 'undefined') {return;}

    setupPlayer1Autocomplete();
    setupPlayer2Autocomplete();
    setupCaptainAutocomplete();
    setupSecretaryAutocomplete();
}

export {initTeamAutocomplete as initializeTeamAutocomplete};

export {safeAutocomplete, whenAutocompleteReady} from '../autocomplete/autocomplete-helpers.js';