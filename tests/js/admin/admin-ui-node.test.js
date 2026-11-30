/**
 * @jest-environment node
 */

import {
  showPlayerClubs,
  initTooltips,
  disposeTooltips,
  initPopovers,
  disposePopovers,
  initGoTop,
  initStandingsSortable,
  disposeStandingsSortable,
  updateRowRanks,
  initMiscellaneousUI,
  initAdminUI,
} from '../../../src/js/admin/features/ui/admin-ui.js';

describe('Admin UI in Node environment (SSR / non-DOM guards)', () => {
  it('handles undefined window and document safely across all UI methods', async () => {
    expect(typeof window).toBe('undefined');
    expect(typeof document).toBe('undefined');

    await expect(showPlayerClubs(null)).resolves.toBe('');
    expect(() => initTooltips()).not.toThrow();
    expect(() => disposeTooltips()).not.toThrow();
    expect(() => initPopovers()).not.toThrow();
    expect(() => disposePopovers()).not.toThrow();
    expect(() => initGoTop()).not.toThrow();
    expect(() => initStandingsSortable()).not.toThrow();
    expect(() => disposeStandingsSortable()).not.toThrow();
    expect(() => updateRowRanks(null)).not.toThrow();
    expect(() => initMiscellaneousUI()).not.toThrow();
    expect(() => initAdminUI()).not.toThrow();
  });
});
