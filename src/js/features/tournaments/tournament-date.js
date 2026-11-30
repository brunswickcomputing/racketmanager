/**
 * Tournament date change handler
 */

import { sanitizeUrlParam } from '../../utils/url-helpers.js';
import { tabDataLink } from '../tabdata/index.js';

export function handleTournamentDateChange(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const matchDateEl = e.target.closest('#tournament-match-date-form #match_date');
    if (!matchDateEl) return;

    const match_date = sanitizeUrlParam(matchDateEl.value || '', false);
    const tournamentIdEl = document.querySelector('#tournament_id');
    const tournamentId = tournamentIdEl?.value || '';
    const tournament = sanitizeUrlParam(tournamentId);

    const tournamentLink = `/tournament/${tournament.toLowerCase()}/matches/${match_date}/`;
    const linkId = match_date;
    const linkType = 'matches';

    tabDataLink(e, 'tournament', tournamentId, null, tournamentLink, linkId, linkType);
    return false;
}

let tournamentDateInitialized = false;

export function initializeTournamentDate() {
    if (!tournamentDateInitialized) {
        document.addEventListener('change', handleTournamentDateChange);
        tournamentDateInitialized = true;
    }
}
