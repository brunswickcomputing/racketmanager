/**
 * Tests for admin-bridge.js contract registration on window.Racketmanager.
 */
import { registerAdminBridge } from '../../../../src/js/features/admin/admin-bridge.js';

describe('Admin Bridge (registerAdminBridge)', () => {
    const EXPECTED_CONTRACTS = [
        'checkAll',
        'setShortcode',
        'registerAdminActions',
        'amendDate',
        'setEndDate',
        'setTournamentOpenDate',
        'setNumMatchDays',
        'initSeasonCalculations',
        'setEventName',
        'getImportOption',
        'sendFixtures',
        'notifyTournamentEntryOpen',
        'notify_open',
        'emailConstitution',
        'notifyTeams',
        'insertHomeStadium',
        'setMatchDate',
        'setMatchDayPopUp',
        'saveAddPoints',
        'getEventDropdown',
        'getLeagueDropdown',
        'getSeasonDropdown',
        'getMatchDropdown',
        'activaTab',
    ];

    beforeEach(() => {
        delete window.Racketmanager;
    });

    afterEach(() => {
        delete window.Racketmanager;
    });

    test('exposes all expected contracts on window.Racketmanager as functions', () => {
        expect(window.Racketmanager).toBeUndefined();

        registerAdminBridge();

        expect(window.Racketmanager).toBeDefined();
        for (const contract of EXPECTED_CONTRACTS) {
            expect(typeof window.Racketmanager[contract]).toBe('function');
        }
    });

    test('preserves pre-existing methods on window.Racketmanager', () => {
        const customCheckAll = jest.fn();
        const customNotifyTeams = jest.fn();

        window.Racketmanager = {
            checkAll: customCheckAll,
            notifyTeams: customNotifyTeams,
            customProp: 42,
        };

        registerAdminBridge();

        expect(window.Racketmanager.checkAll).toBe(customCheckAll);
        expect(window.Racketmanager.notifyTeams).toBe(customNotifyTeams);
        expect(window.Racketmanager.customProp).toBe(42);

        // Ensure other contracts are still populated
        expect(typeof window.Racketmanager.setShortcode).toBe('function');
        expect(typeof window.Racketmanager.getEventDropdown).toBe('function');
    });

    test('is safe and idempotent when called multiple times', () => {
        registerAdminBridge();
        const initialFns = { ...window.Racketmanager };

        registerAdminBridge();

        for (const contract of EXPECTED_CONTRACTS) {
            expect(window.Racketmanager[contract]).toBe(initialFns[contract]);
        }
    });
});
