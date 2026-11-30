/**
 * @jest-environment jsdom
 */

import { jest } from '@jest/globals';

jest.mock('../../../../src/js/features/tabdata/index.js', () => ({
    tabData: jest.fn(),
    tabDataLink: jest.fn(),
}));

import { initializeArchiveNavigation } from '../../../../src/js/features/navigation/archive-navigation.js';
import { initializeCompetitionNavigation } from '../../../../src/js/features/navigation/competition-navigation.js';
import { initializeDailyMatches } from '../../../../src/js/features/navigation/daily-matches.js';
import { initializeMatchDay } from '../../../../src/js/features/navigation/match-day.js';
import { initializeTournamentNavigation } from '../../../../src/js/features/navigation/tournament-navigation.js';
import { initializePopstateHandler } from '../../../../src/js/features/navigation/popstate-handler.js';
import { viewMatch, attachMatchViewEventListeners } from '../../../../src/js/features/navigation/match-viewer.js';
import { navigationHelper } from '../../../../src/js/features/navigation/navigation-helper.js';
import { tabDataLink } from '../../../../src/js/features/tabdata/index.js';

describe('features/navigation handlers', () => {
    let redirectSpy;

    beforeEach(() => {
        document.body.innerHTML = '';
        redirectSpy = jest.spyOn(navigationHelper, 'redirect').mockImplementation(() => {});
    });

    afterEach(() => {
        jest.restoreAllMocks();
    });

    describe('archive-navigation', () => {
        test('navigates to archive URL on select change inside #racketmanager_archive', () => {
            document.body.innerHTML = `
                <div id="racketmanager_archive">
                    <input id="league_id" value="PREMIER" />
                    <input id="season" value="2025" />
                    <select id="season_select"><option value="2025">2025</option></select>
                </div>
            `;

            initializeArchiveNavigation();
            initializeArchiveNavigation(); // Test idempotence

            const select = document.getElementById('season_select');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(redirectSpy).toHaveBeenCalledTimes(1);
            expect(redirectSpy).toHaveBeenCalledWith('http://localhost/league/premier/2025/');
        });

        test('ignores changes outside #racketmanager_archive', () => {
            document.body.innerHTML = `
                <div id="other_container">
                    <select id="season_select"><option value="2025">2025</option></select>
                </div>
            `;

            initializeArchiveNavigation();

            const select = document.getElementById('season_select');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(redirectSpy).not.toHaveBeenCalled();
        });
    });

    describe('competition-navigation', () => {
        test('navigates to competition URL on #season change inside #racketmanager_competition_archive', () => {
            document.body.innerHTML = `
                <div id="racketmanager_competition_archive">
                    <input id="pagename" value="KnockoutCup" />
                    <select id="season"><option value="2024">2024</option></select>
                </div>
            `;

            initializeCompetitionNavigation();
            initializeCompetitionNavigation(); // Idempotency check

            const select = document.getElementById('season');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(redirectSpy).toHaveBeenCalledTimes(1);
            expect(redirectSpy).toHaveBeenCalledWith('http://localhost/knockoutcup/2024/');
        });
    });

    describe('daily-matches', () => {
        test('navigates to daily matches URL on #match_date change inside #racketmanager_daily_matches', () => {
            document.body.innerHTML = `
                <div id="racketmanager_daily_matches">
                    <input id="match_date" value="2025-05-15" />
                </div>
            `;

            initializeDailyMatches();
            initializeDailyMatches(); // Idempotency check

            const dateInput = document.getElementById('match_date');
            dateInput.dispatchEvent(new Event('change', { bubbles: true }));

            expect(redirectSpy).toHaveBeenCalledTimes(1);
            expect(redirectSpy).toHaveBeenCalledWith(expect.stringContaining('/leagues/daily-matches/2025-05-15/'));
        });
    });

    describe('match-day', () => {
        test('calls tabDataLink with normalized matchday when match day changes', () => {
            document.body.innerHTML = `
                <div id="racketmanager_match_day_selection">
                    <input id="league_id" value="MixedDiv1" />
                    <input id="leagueId" value="42" />
                    <input id="season" value="2025" />
                    <select id="match_day"><option value="-1">All</option></select>
                </div>
            `;

            initializeMatchDay();
            initializeMatchDay(); // Idempotency check

            const select = document.getElementById('match_day');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(tabDataLink).toHaveBeenCalledTimes(1);
            expect(tabDataLink).toHaveBeenCalledWith(
                expect.any(Event),
                'league',
                '42',
                '2025',
                '/league/mixeddiv1/2025/matches/day0/',
                0,
                'matches'
            );
        });

        test('preserves positive matchday value', () => {
            document.body.innerHTML = `
                <div id="racketmanager_match_day_selection">
                    <input id="league_id" value="MixedDiv1" />
                    <input id="leagueId" value="42" />
                    <input id="season" value="2025" />
                    <select id="match_day"><option value="5">Day 5</option></select>
                </div>
            `;

            initializeMatchDay();

            const select = document.getElementById('match_day');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(tabDataLink).toHaveBeenCalledWith(
                expect.any(Event),
                'league',
                '42',
                '2025',
                '/league/mixeddiv1/2025/matches/day5/',
                '5',
                'matches'
            );
        });
    });

    describe('tournament-navigation', () => {
        test('navigates to tournament URL on #tournament_id change inside #racketmanager_tournament', () => {
            document.body.innerHTML = `
                <div id="racketmanager_tournament">
                    <select id="tournament_id"><option value="SummerOpen">SummerOpen</option></select>
                </div>
            `;

            initializeTournamentNavigation();
            initializeTournamentNavigation(); // Idempotency check

            const select = document.getElementById('tournament_id');
            select.dispatchEvent(new Event('change', { bubbles: true }));

            expect(redirectSpy).toHaveBeenCalledTimes(1);
            expect(redirectSpy).toHaveBeenCalledWith('http://localhost/tournament/summeropen/');
        });
    });

    describe('popstate-handler', () => {
        test('updates #pageContentTab on popstate with string state', () => {
            document.body.innerHTML = `
                <div id="pageContentTab">Old Content</div>
            `;

            initializePopstateHandler();
            initializePopstateHandler(); // Idempotency check

            window.dispatchEvent(new PopStateEvent('popstate', {
                state: '<div>New Content From String</div>'
            }));

            expect(document.getElementById('pageContentTab').innerHTML).toBe('<div>New Content From String</div>');
        });

        test('updates #pageContentTab on popstate with object state', () => {
            document.body.innerHTML = `
                <div id="pageContentTab">Old Content</div>
            `;

            initializePopstateHandler();

            window.dispatchEvent(new PopStateEvent('popstate', {
                state: { html: '<div>New Content From Object</div>' }
            }));

            expect(document.getElementById('pageContentTab').innerHTML).toBe('<div>New Content From Object</div>');
        });

        test('does nothing if event state is null or #pageContentTab missing', () => {
            document.body.innerHTML = `
                <div id="pageContentTab">Keep Content</div>
            `;

            initializePopstateHandler();

            window.dispatchEvent(new PopStateEvent('popstate', { state: null }));
            expect(document.getElementById('pageContentTab').textContent).toBe('Keep Content');
        });
    });

    describe('match-viewer', () => {
        test('viewMatch prevents default and navigates to anchor href', () => {
            const wrapper = document.createElement('div');
            wrapper.className = 'score-row__wrapper';
            wrapper.innerHTML = `<a class="score-row__anchor" href="/match/123/">View</a>`;

            const fakeEvt = {
                currentTarget: wrapper,
                preventDefault: jest.fn()
            };

            viewMatch(fakeEvt);

            expect(fakeEvt.preventDefault).toHaveBeenCalled();
            expect(redirectSpy).toHaveBeenCalledWith('/match/123/');
        });

        test('attachMatchViewEventListeners attaches click listener to .score-row__wrapper elements', () => {
            document.body.innerHTML = `
                <div class="score-row__wrapper" id="match-row">
                    <a class="score-row__anchor" href="/match/456/">View</a>
                </div>
            `;

            attachMatchViewEventListeners();
            attachMatchViewEventListeners(); // Idempotency check

            const row = document.getElementById('match-row');
            row.click();

            expect(redirectSpy).toHaveBeenCalledWith('/match/456/');
        });
    });
});
