/**
 * Match card printing functionality (delegated handlers)
 */

import { printScoreCard } from './print-scorecard.js';

function handlePrintClick(e) {
    const btn = e.target?.closest?.('[data-print-match-card]');
    if (btn) {
        const matchId = btn.dataset?.printMatchCard || btn.dataset.printMatchCard;
        return printScoreCard(e, matchId);
    }
}

/**
 * Initialise match card print buttons
 */
export function initializeMatchCardPrint() {
    document.removeEventListener('click', handlePrintClick);
    document.addEventListener('click', handlePrintClick);
}
