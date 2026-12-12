/**
 * League archive navigation
 */

import { navigationHelper } from './navigation-helper.js';

function handleArchiveChange(e) {
    if (!e.target?.closest?.('#racketmanager_archive')) {return;}

    const league = document.querySelector('#league_id')?.value || '';
    const season = document.querySelector('#season')?.value || '';

    const base = `${globalThis.location.protocol}//${globalThis.location.host}`;
    const fullPath = `league/${league.toLowerCase()}/${season}/`;
    const finalUrl = new URL(fullPath, base).href;
    navigationHelper.redirect(finalUrl);
}

export function initializeArchiveNavigation() {
    document.removeEventListener('change', handleArchiveChange);
    document.addEventListener('change', handleArchiveChange);
}
