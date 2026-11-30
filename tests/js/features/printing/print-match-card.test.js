/**
 * @jest-environment jsdom
 */

import { jest } from '@jest/globals';

jest.mock('../../../../src/js/features/printing/print-scorecard.js', () => ({
    printScoreCard: jest.fn(),
}));

import { initializeMatchCardPrint } from '../../../../src/js/features/printing/print-match-card.js';
import { printScoreCard } from '../../../../src/js/features/printing/print-scorecard.js';

describe('features/printing/print-match-card', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
    });

    test('calls printScoreCard with match ID on clicking button with data-print-match-card', () => {
        document.body.innerHTML = `
            <button id="printBtn" data-print-match-card="123"><i class="icon"></i>Print</button>
            <button id="otherBtn">Other</button>
        `;

        initializeMatchCardPrint();
        initializeMatchCardPrint(); // Idempotency check

        const icon = document.querySelector('.icon');
        icon.click();

        expect(printScoreCard).toHaveBeenCalledTimes(1);
        expect(printScoreCard).toHaveBeenCalledWith(expect.any(MouseEvent), '123');

        const otherBtn = document.getElementById('otherBtn');
        otherBtn.click();

        expect(printScoreCard).toHaveBeenCalledTimes(1);
    });

    test('reads match ID from attribute when dataset is absent', () => {
        document.body.innerHTML = `
            <div id="printDiv" data-print-match-card="999">Print Div</div>
        `;

        initializeMatchCardPrint();

        const printDiv = document.getElementById('printDiv');
        printDiv.click();

        expect(printScoreCard).toHaveBeenCalledWith(expect.any(MouseEvent), '999');
    });
});
