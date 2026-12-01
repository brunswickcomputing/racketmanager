
/**
 * Autocomplete feature module index
 */

import { whenAutocompleteReady,} from './autocomplete-helpers.js';
import {initializeMatchSecretaryLookup} from './match-secretary-lookup.js';
import {initializeCaptainLookup} from './captain-lookup.js';
import {initializeUserLookup} from './user-lookup.js';
import {initializePartnerLookup} from './partner-lookup.js';

/**
 * Initialise all autocomplete features
 *
 * @param {HTMLElement|Document|object} [context=document] - Context to search within (for AJAX-loaded content)
 */
export function initializeAutocomplete(context = document) {
    whenAutocompleteReady(() => {
        initializeCaptainLookup(context);
        initializePartnerLookup(context);
        initializeUserLookup(context);
        initializeMatchSecretaryLookup(context);
    });
}

// Export individual initialisers for targeted use
export {
    initializeCaptainLookup,
    initializePartnerLookup,
    initializeUserLookup,
    initializeMatchSecretaryLookup,

};
export {destroyAutocompletesInContainer} from './autocomplete-helpers.js';