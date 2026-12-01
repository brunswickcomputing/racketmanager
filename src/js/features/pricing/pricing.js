/**
 * Pricing & Totals (Phase 5)
 * Modularized implementation of legacy pricing helpers:
 * - setEventPrice(eventId)
 * - clearEventPrice(eventId)
 * - updateTotalPrice()
 *
 * DOM contracts (from templates/entry/entry-tournament.php):
 * - Hidden event fee per event: #eventFee-<eventId>
 * - Formatted per-event price span: #event-price-fmt-<eventId>
 * - Hidden per-event price amount input (class .event-price-amt): #event-price-<eventId>
 * - Competition fee hidden field: #competitionFee (if present)
 * - Total formatted container: #priceCostTotalFmt
 * - Total hidden input: #priceCostTotal
 */

import { currencyFormat } from '../../utils/currency.js';

const COMPETITION_FEE = '#competitionFee';
const EVENT_PRICE_AMT_SELECTOR = '.event-price-amt';
const TOTAL_FMT = '#priceCostTotalFmt';
const TOTAL_VAL = '#priceCostTotal';

/**
 * Update a single event price from its fee field and refresh totals
 * @param {number|string} eventId
 */
export function setEventPrice(eventId) {
  const feeField = `#eventFee-${eventId}`;
  const feeEl = document.querySelector(feeField);
  const eventFee = feeEl?.value;
  const price = Number(eventFee || 0);
  if (price > 0) {
    const fmt = currencyFormat(price);
    const eventPriceEl = document.querySelector(`#event-price-${eventId}`);
    const eventPriceFmtEl = document.querySelector(`#event-price-fmt-${eventId}`);
    if (eventPriceEl) {
      eventPriceEl.value = price;
    }
    if (eventPriceFmtEl) {
      eventPriceFmtEl.innerHTML = fmt;
    }
  }
  updateTotalPrice();
}

/**
 * Clear a single event price and refresh totals
 * @param {number|string} eventId
 */
export function clearEventPrice(eventId) {
  const eventPriceEl = document.querySelector(`#event-price-${eventId}`);
  const eventPriceFmtEl = document.querySelector(`#event-price-fmt-${eventId}`);
  if (eventPriceEl) {
    eventPriceEl.value = '';
  }
  if (eventPriceFmtEl) {
    eventPriceFmtEl.innerHTML = '';
  }
  updateTotalPrice();
}

/**
 * Recalculate the total price across competition fee and selected event prices
 */
export function updateTotalPrice() {
  const compFeeEl = document.querySelector(COMPETITION_FEE);
  const competitionFee = Number(compFeeEl?.value || 0);
  const eventPrices = document.querySelectorAll(EVENT_PRICE_AMT_SELECTOR);
  let total = competitionFee;
  for (const element of eventPrices) {
    const v = Number(element.value || 0);
    total += v;
  }
  let fmt = '';
  if (total > 0) {
    fmt = 'Total: ' + currencyFormat(total);
  }
  const totalFmtEl = document.querySelector(TOTAL_FMT);
  const totalValEl = document.querySelector(TOTAL_VAL);
  if (totalFmtEl) {
    totalFmtEl.innerHTML = fmt;
  }
  if (totalValEl) {
    totalValEl.value = total;
  }
}

/**
 * Initialise pricing feature. Optionally recompute totals on load.
 */
export function initializePricing() {
  // Recompute total once on startup to reflect any pre-populated values
  try { updateTotalPrice(); } catch (e) { console.error(e); }
}
