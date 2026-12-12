/**
 * Match secretary autocomplete functionality
 */

import { attachNativeAutocomplete } from './autocomplete-helpers.js';
import { getPlayerDetails, setPlayerDetails } from '../../utils/player-utils.js';

/**
 * Initialise match secretary autocomplete
 *
 * @param {HTMLElement|Document|object} [context=document] - Context to search within (for AJAX-loaded content)
 */
export function initializeMatchSecretaryLookup(context = document) {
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

    const inputs = root.querySelectorAll('#matchSecretaryName');
    inputs.forEach((input) => {
        attachNativeAutocomplete(input, {
            minLength: 2,
            source: (term, signal) => {
                const club = document.getElementById('club_id')?.value || null;
                const notifyField = '#secretaryFeedback';
                return getPlayerDetails('name', term, club, notifyField, null, signal);
            },
            onSelect: (item) => {
                let val = item.value ?? item.label ?? '';
                if (val === 'null') {
                    val = '';
                }
                const secEl = document.getElementById('matchSecretary');
                if (secEl) {secEl.value = val;}
                const idEl = document.getElementById('matchSecretaryId');
                if (idEl) {idEl.value = item.playerId ?? '';}
                const phoneEl = document.getElementById('matchSecretaryContactNo');
                if (phoneEl) {phoneEl.value = item.contactno ?? '';}
                const emailEl = document.getElementById('matchSecretaryEmail');
                if (emailEl) {emailEl.value = item.user_email ?? '';}
            },
            onClear: () => {
                setPlayerDetails(
                    { item: null },
                    '#matchSecretary',
                    '#matchSecretaryId',
                    '#matchSecretaryContactNo',
                    '#matchSecretaryEmail'
                );
            }
        });
    });
}
