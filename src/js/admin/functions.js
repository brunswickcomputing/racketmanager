/**
 * Admin functions entrypoint: initialises UI components, form validation,
 * and exposes activaTab on window.Racketmanager namespace.
 *
 * @module admin/functions
 */

import { initAdminUI } from '../features/ui/admin-ui.js';
import { initTeamValidation } from '../features/teams/team-validation.js';
import { initTeamAutocomplete } from '../features/teams/team-autocomplete.js';
import { activaTab, initializeActivateTab } from '../features/navigation/activate-tab.js';
import { initSeasonCalculations } from '../features/admin/admin-ajax.js';

if (typeof window !== 'undefined') {
    window.Racketmanager = window.Racketmanager || {};
    window.Racketmanager.activaTab = activaTab;
}

function onReady() {
    initAdminUI();
    if (typeof document !== 'undefined') {
        initTeamValidation(document);
        initSeasonCalculations(document);
        initializeActivateTab(document);
    }
    initTeamAutocomplete();
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', onReady);
    } else {
        onReady();
    }
}
