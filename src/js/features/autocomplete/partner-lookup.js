/**
 * Partner lookup autocomplete functionality
 */

import { attachNativeAutocomplete } from './autocomplete-helpers.js';
import { getPlayerDetails, setPlayerDetails } from '../../utils/player-utils.js';

/**
 * Initialise partner lookup autocomplete
 *
 * @param {HTMLElement|Document|object} [context=document] - Context to search within (for AJAX-loaded content)
 */
export function initializePartnerLookup(context = document) {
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

    // Partner name autocomplete
    root.querySelectorAll('.partner-name').forEach((input) => {
        attachNativeAutocomplete(input, {
            minLength: 2,
            source: (term, signal) => {
                const partnerGender = document.getElementById('partnerGender')?.value || null;
                const notifyField = '#partnerFeedback';
                return getPlayerDetails('name', term, null, notifyField, partnerGender, signal);
            },
            onSelect: (item) => {
                let val = item.value ?? item.label ?? '';
                if (val === 'null') {
                    val = '';
                }
                const nameEl = document.getElementById('partner') || document.getElementById('partnerName');
                if (nameEl) {
                    nameEl.value = val;
                    nameEl.dataset.selectedLabel = val;
                }
                const legacyNameEl = document.getElementById('partnerName');
                if (legacyNameEl && legacyNameEl !== nameEl) {
                    legacyNameEl.value = val;
                }
                const idEl = document.getElementById('partnerId');
                if (idEl) {idEl.value = item.playerId ?? '';}
                const phoneEl = document.getElementById('partnerContactno');
                if (phoneEl) {phoneEl.value = item.contactno ?? '';}
                const emailEl = document.getElementById('partnerContactemail');
                if (emailEl) {emailEl.value = item.user_email ?? '';}
                const btmEl = document.getElementById('partnerBTM');
                if (btmEl) {
                    btmEl.value = item.btm ?? '';
                    btmEl.dataset.selectedLabel = item.btm ?? '';
                }
            },
            onClear: () => {
                const partnerEl = document.getElementById('partner');
                const partnerNameEl = document.getElementById('partnerName');
                const btmEl = document.getElementById('partnerBTM');
                if (partnerEl) {delete partnerEl.dataset.selectedLabel;}
                if (partnerNameEl) {delete partnerNameEl.dataset.selectedLabel;}
                if (btmEl) {delete btmEl.dataset.selectedLabel;}

                const nameField = partnerEl ? '#partner' : '#partnerName';
                setPlayerDetails(
                    { item: null },
                    nameField,
                    '#partnerId',
                    '#partnerContactno',
                    '#partnerContactemail',
                    '#partnerBTM'
                );
                if (partnerNameEl && partnerEl) {
                    partnerNameEl.value = '';
                }
            }
        });
    });

    // Partner BTM number autocomplete
    root.querySelectorAll('.partner-btm').forEach((input) => {
        attachNativeAutocomplete(input, {
            minLength: 2,
            source: (term, signal) => {
                const notifyField = '#partnerFeedback';
                return getPlayerDetails('btm', term, null, notifyField, null, signal);
            },
            onSelect: (item) => {
                let val = item.value ?? item.label ?? '';
                if (val === 'null') {
                    val = '';
                }
                const btmEl = document.getElementById('partnerBTM');
                if (btmEl) {
                    btmEl.value = val;
                    btmEl.dataset.selectedLabel = val;
                }
                const nameEl = document.getElementById('partner') || document.getElementById('partnerName');
                if (nameEl) {
                    nameEl.value = item.name ?? item.value ?? '';
                    nameEl.dataset.selectedLabel = item.name ?? item.value ?? '';
                }
                const legacyNameEl = document.getElementById('partnerName');
                if (legacyNameEl && legacyNameEl !== nameEl) {
                    legacyNameEl.value = item.name ?? item.value ?? '';
                }
                const idEl = document.getElementById('partnerId');
                if (idEl) {idEl.value = item.playerId ?? '';}
                const phoneEl = document.getElementById('partnerContactno');
                if (phoneEl) {phoneEl.value = item.contactno ?? '';}
                const emailEl = document.getElementById('partnerContactemail');
                if (emailEl) {emailEl.value = item.user_email ?? '';}
            },
            onClear: () => {
                const partnerEl = document.getElementById('partner');
                const partnerNameEl = document.getElementById('partnerName');
                const btmEl = document.getElementById('partnerBTM');
                if (partnerEl) {delete partnerEl.dataset.selectedLabel;}
                if (partnerNameEl) {delete partnerNameEl.dataset.selectedLabel;}
                if (btmEl) {delete btmEl.dataset.selectedLabel;}

                const nameField = partnerEl ? '#partner' : '#partnerName';
                setPlayerDetails(
                    { item: null },
                    nameField,
                    '#partnerId',
                    '#partnerContactno',
                    '#partnerContactemail',
                    '#partnerBTM'
                );
                if (partnerNameEl && partnerEl) {
                    partnerNameEl.value = '';
                }
            }
        });
    });
}
