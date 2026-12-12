/**
 * Daily matches navigation
 */

import { navigationHelper } from './navigation-helper.js';

function handleDailyMatchesChange(e) {
    if (!e.target?.matches?.('#racketmanager_daily_matches #match_date')) {return;}

    const matchDate = document.querySelector('#match_date')?.value || '';

    const finalUrl = encodeURI(globalThis.location.protocol) + '//' +
        encodeURIComponent(globalThis.location.host) + '/leagues/daily-matches/' +
        encodeURIComponent(matchDate) + '/';
    navigationHelper.redirect(finalUrl);
}

export function initializeDailyMatches() {
    document.removeEventListener('change', handleDailyMatchesChange);
    document.addEventListener('change', handleDailyMatchesChange);
}
