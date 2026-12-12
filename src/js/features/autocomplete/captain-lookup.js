/**
 * Team captain autocomplete
 */

import { getPlayerDetails, setPlayerDetails } from '../../utils/player-utils.js';
import { attachNativeAutocomplete } from './autocomplete-helpers.js';

/**
 * Initialise captain lookup autocomplete
 *
 * @param {HTMLElement|Document|object} [context=document] - Context to search within (for AJAX-loaded content)
 */
export function initializeCaptainLookup(context = document) {
    let root;
    if (typeof document !== 'undefined') {
        root = (context && typeof context.querySelectorAll === 'function')
            ? context
            : (context?.[0] || document);
    } else {
        root = (context && typeof context.querySelectorAll === 'function')
            ? context
            : (context?.[0] || null);
    }

    if (!root || typeof root.querySelectorAll !== 'function') {return;}

    const inputs = root.querySelectorAll('.teamcaptain');
    inputs.forEach((input) => {
        const captainInput = input.id;
        const ref = captainInput.startsWith('captain') ? captainInput.slice(7) : captainInput;
        const notifyField = `#updateTeamResponse${ref}`;

        attachNativeAutocomplete(input, {
            minLength: 2,
            source: (term, signal) => {
                const club = document.getElementById('clubId')?.value || null;
                return getPlayerDetails('name', term, club, notifyField, null, signal);
            },
            onSelect: (item) => {
                let val = item.value ?? item.label ?? '';
                if (val === 'null') {
                    val = '';
                }
                input.value = val;
                const playerIdEl = document.getElementById(`captainId${ref}`);
                if (playerIdEl) {playerIdEl.value = item.playerId ?? '';}
                const contactnoEl = document.getElementById(`contactno${ref}`);
                if (contactnoEl) {contactnoEl.value = item.contactno ?? '';}
                const contactemailEl = document.getElementById(`contactemail${ref}`);
                if (contactemailEl) {contactemailEl.value = item.user_email ?? '';}
            },
            onClear: () => {
                const playerId = `#captainId${ref}`;
                const contactno = `#contactno${ref}`;
                const contactemail = `#contactemail${ref}`;
                setPlayerDetails({ item: null }, `#${captainInput}`, playerId, contactno, contactemail);
            }
        });
    });
}
