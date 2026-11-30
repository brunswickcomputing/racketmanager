/**
 * @jest-environment jsdom
 */

import { setEventPrice, clearEventPrice, updateTotalPrice, initializePricing } from '../../../../src/js/features/pricing/pricing.js';

describe('features/pricing/pricing', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <div id="pricing-container">
                <input type="hidden" id="competitionFee" value="5" />
                <div class="event-row">
                    <input type="hidden" id="eventFee-101" value="15" />
                    <input type="hidden" id="event-price-101" class="event-price-amt" value="" />
                    <span id="event-price-fmt-101"></span>
                </div>
                <div class="event-row">
                    <input type="hidden" id="eventFee-102" value="20" />
                    <input type="hidden" id="event-price-102" class="event-price-amt" value="" />
                    <span id="event-price-fmt-102"></span>
                </div>
                <span id="priceCostTotalFmt"></span>
                <input type="hidden" id="priceCostTotal" value="" />
            </div>
        `;
    });

    test('sets event price and updates total price with currency formatting', () => {
        setEventPrice(101);

        expect(document.getElementById('event-price-101').value).toBe('15');
        expect(document.getElementById('event-price-fmt-101').innerHTML).toContain('15');
        // Total should be 5 (comp fee) + 15 = 20
        expect(document.getElementById('priceCostTotal').value).toBe('20');
        expect(document.getElementById('priceCostTotalFmt').innerHTML).toContain('Total:');
        expect(document.getElementById('priceCostTotalFmt').innerHTML).toContain('20');
    });

    test('clears event price and updates total price accordingly', () => {
        setEventPrice(101);
        setEventPrice(102);
        // Total should be 5 + 15 + 20 = 40
        expect(document.getElementById('priceCostTotal').value).toBe('40');

        clearEventPrice(101);
        expect(document.getElementById('event-price-101').value).toBe('');
        expect(document.getElementById('event-price-fmt-101').innerHTML).toBe('');
        // Total should be 5 + 20 = 25
        expect(document.getElementById('priceCostTotal').value).toBe('25');
    });

    test('updateTotalPrice formats empty string if total is 0', () => {
        document.getElementById('competitionFee').value = '0';
        updateTotalPrice();

        expect(document.getElementById('priceCostTotal').value).toBe('0');
        expect(document.getElementById('priceCostTotalFmt').innerHTML).toBe('');
    });

    test('initializePricing calculates pre-populated prices', () => {
        document.getElementById('event-price-101').value = '15';
        initializePricing();

        expect(document.getElementById('priceCostTotal').value).toBe('20');
    });
});
