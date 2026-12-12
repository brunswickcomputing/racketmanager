/**
 * Match day navigation
 */

import { sanitizeUrlParam } from '../../utils/url-helpers.js';
import { tabDataLink } from '../tabdata';

function handleMatchDayChange(e) {
    if (!e.target?.closest?.('#racketmanager_match_day_selection')) {return;}

    let league = sanitizeUrlParam(document.querySelector('#league_id')?.value || '');
    let season = document.querySelector('#season')?.value || '';
    let matchday = document.querySelector('#match_day')?.value;

    if (Number(matchday) === -1 || matchday === '-1') {matchday = 0;}

    let leagueLink = '/league/' + league.toLowerCase() + '/' + season +
        '/matches/day' + matchday + '/';
    let leagueId = document.querySelector('#leagueId')?.value || '';

    void tabDataLink(e, 'league', leagueId, season, leagueLink, matchday, 'matches');
}

export function initializeMatchDay() {
    document.removeEventListener('change', handleMatchDayChange);
    document.addEventListener('change', handleMatchDayChange);
}
