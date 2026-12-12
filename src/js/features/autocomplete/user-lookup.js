/**
 * User lookup autocomplete functionality
 */

import { attachNativeAutocomplete } from './autocomplete-helpers.js';
import { getPlayerDetails, setPlayerDetails } from '../../utils/player-utils.js';

/**
 * Initialise user lookup autocomplete
 *
 * @param {HTMLElement|Document|object} [context=document] - Context to search within (for AJAX-loaded content)
 */
export function initializeUserLookup(context = document) {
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

    const inputs = root.querySelectorAll('.user-lookup');
    inputs.forEach((input) => {
        attachNativeAutocomplete(input, {
            minLength: 2,
            source: (term, signal) => {
                const club = document.getElementById('clubId')?.value || null;
                const notifyField = '#userFeedback';
                return getPlayerDetails('name', term, club, notifyField, null, signal);
            },
            onSelect: (item) => {
                let val = item.value ?? item.label ?? '';
                if (val === 'null') {
                    val = '';
                }
                const nameEl = document.getElementById('userName');
                if (nameEl) {nameEl.value = val;}
                const idEl = document.getElementById('userId');
                if (idEl) {idEl.value = item.playerId ?? '';}
                const phoneEl = document.getElementById('userContactno');
                if (phoneEl) {phoneEl.value = item.contactno ?? '';}
                const emailEl = document.getElementById('userEmail');
                if (emailEl) {emailEl.value = item.user_email ?? '';}
            },
            onClear: () => {
                setPlayerDetails(
                    { item: null },
                    '#userName',
                    '#userId',
                    '#userContactno',
                    '#userEmail'
                );
            }
        });
    });
}
