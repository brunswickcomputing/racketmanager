/**
 * Competition archive navigation
 */

import { navigationHelper } from './navigation-helper.js';

function handleCompetitionChange(e) {
    if (!e.target?.matches?.('#racketmanager_competition_archive #season')) {return;}

    const pagename = document.querySelector('#pagename')?.value || '';
    const season = document.querySelector('#season')?.value || '';
    const base = `${globalThis.location.protocol}//${globalThis.location.host}`;
    const fullPath = `${pagename.toLowerCase()}/${season}/`;
    const finalUrl = new URL(fullPath, base).href;
    navigationHelper.redirect(finalUrl);
}

export function initializeCompetitionNavigation() {
    document.removeEventListener('change', handleCompetitionChange);
    document.addEventListener('change', handleCompetitionChange);
}
