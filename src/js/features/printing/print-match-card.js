/**
 * Match card printing functionality (delegated handlers)
 */

import { printScoreCard } from './print-scorecard.js';

function handlePrintClick(e) {
    const btn = e.target?.closest?.('[data-print-match-card]');
    if (btn) {
        const matchId = btn.dataset?.printMatchCard || btn.getAttribute('data-print-match-card');
        return printScoreCard(e, matchId);
    }
}

/**
 * Initialize match card print buttons
 */
export function initializeMatchCardPrint() {
    document.removeEventListener('click', handlePrintClick);
    document.addEventListener('click', handlePrintClick);
}
