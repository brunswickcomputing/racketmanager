/**
 * Tournament navigation
 */

import { sanitizeUrlParam } from '../../utils/url-helpers.js';
import { navigationHelper } from './navigation-helper.js';

function handleTournamentChange(e) {
    if (!e.target?.matches?.('#racketmanager_tournament #tournament_id')) {return;}

    const tournament = sanitizeUrlParam(document.querySelector('#tournament_id')?.value || '');

    const base = `${globalThis.location.protocol}//${globalThis.location.host}`;
    const fullPath = `/tournament/${tournament.toLowerCase()}/`;
    const finalUrl = new URL(fullPath, base).href;
    navigationHelper.redirect(finalUrl);
}

export function initializeTournamentNavigation() {
    document.removeEventListener('change', handleTournamentChange);
    document.addEventListener('change', handleTournamentChange);
}
