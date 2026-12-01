/**
 * Bridge exposing administrative methods on window.Racketmanager namespace.
 * Ensures templates and inline handlers function identically in wp-admin and frontend portal.
 *
 * @module features/admin/admin-bridge
 */

import { checkAll, setShortcode, registerAdminActions } from './admin-actions.js';
import {
    amendDate,
    setEndDate,
    setTournamentOpenDate,
    setNumMatchDays,
    setEventName,
    getImportOption,
    sendFixtures,
    notifyTournamentEntryOpen,
    notify_open,
    emailConstitution,
    notifyTeams,
    insertHomeStadium,
    setMatchDate,
    setMatchDayPopUp,
    saveAddPoints,
} from './admin-ajax.js';
import {
    getEventDropdown,
    getLeagueDropdown,
    getSeasonDropdown,
    getMatchDropdown,
} from '../dropdowns/dropdown-cascade.js';
import { activaTab } from '../navigation/activate-tab.js';

const BRIDGE_CONTRACTS = Object.freeze({
    checkAll,
    setShortcode,
    registerAdminActions,
    amendDate,
    setEndDate,
    setTournamentOpenDate,
    setNumMatchDays,
    setEventName,
    getImportOption,
    sendFixtures,
    notifyTournamentEntryOpen,
    notify_open,
    emailConstitution,
    notifyTeams,
    insertHomeStadium,
    setMatchDate,
    setMatchDayPopUp,
    saveAddPoints,
    getEventDropdown,
    getLeagueDropdown,
    getSeasonDropdown,
    getMatchDropdown,
    activaTab,
});

/**
 * Register administrative contracts on the window.Racketmanager namespace.
 */
export function registerAdminBridge() {
    if (typeof window === 'undefined') {
        return;
    }

    window.Racketmanager = window.Racketmanager || {};
    const rm = window.Racketmanager;

    for (const [name, fn] of Object.entries(BRIDGE_CONTRACTS)) {
        if (typeof rm[name] !== 'function') {
            rm[name] = fn;
        }
    }
}

// Ensure bridge is established at module evaluation time in browser contexts
if (typeof window !== 'undefined') {
    registerAdminBridge();
}

export { registerAdminBridge as initializeAdminBridge };
