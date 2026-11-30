jest.mock('../../../../src/js/features/tabdata/index.js', () => ({ tabDataLink: jest.fn() }));

import { initializeTournamentDate } from '../../../../src/js/features/tournaments/tournament-date.js';
import { tabDataLink } from '../../../../src/js/features/tabdata/index.js';

describe('tournament date without jQuery', () => {
    let originalJQuery;

    beforeEach(() => {
        originalJQuery = global.jQuery;
        delete global.jQuery;
        delete window.jQuery;
        document.body.innerHTML = '<input id="tournament_id" value="Summer-Open"><form id="tournament-match-date-form"><input id="match_date" value="2026-07-12"></form>';
        tabDataLink.mockClear();
    });

    afterEach(() => {
        global.jQuery = originalJQuery;
        window.jQuery = originalJQuery;
        document.body.innerHTML = '';
    });

    test('date changes delegate to the correct tournament matches link exactly once', () => {
        initializeTournamentDate();
        initializeTournamentDate();
        const input = document.getElementById('match_date');
        const event = new Event('change', { bubbles: true });
        input.dispatchEvent(event);
        expect(tabDataLink).toHaveBeenCalledTimes(1);
        expect(tabDataLink).toHaveBeenCalledWith(
            event, 'tournament', 'Summer-Open', null,
            '/tournament/summer_open/matches/2026-07-12/', '2026-07-12', 'matches'
        );
    });
});
