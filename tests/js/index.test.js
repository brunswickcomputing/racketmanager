/**
 * Tests for RacketManager Main Entry Point (index.js)
 */

jest.mock('../../src/js/features/ui/tooltips.js', () => ({
    initializeTooltips: jest.fn()
}));
jest.mock('../../src/js/features/forms/acceptance-checkbox.js', () => ({
    initializeAcceptanceCheckbox: jest.fn()
}));
jest.mock('../../src/js/features/forms/password-toggle.js', () => ({
    initializePasswordToggle: jest.fn()
}));
jest.mock('../../src/js/features/forms/checkbox-conditionals.js', () => ({
    initializeCheckboxConditionals: jest.fn()
}));
jest.mock('../../src/js/features/forms/password-strength.js', () => ({
    initializePasswordStrength: jest.fn()
}));
jest.mock('../../src/js/features/navigation/index.js', () => ({
    initializeNavigation: jest.fn()
}));
jest.mock('../../src/js/features/autocomplete/index.js', () => ({
    initializeAutocomplete: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-selection.js', () => ({
    initializeTeamSelection: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-order.js', () => ({
    initializeTeamOrder: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-admin.js', () => ({
    initializeTeamsAdmin: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-update.js', () => ({
    initializeTeamUpdate: jest.fn()
}));
jest.mock('../../src/js/features/favourites/favourites.js', () => ({
    initializeFavourites: jest.fn()
}));
jest.mock('../../src/js/features/modals/index.js', () => ({
    initializeModals: jest.fn()
}));
jest.mock('../../src/js/features/tournaments/tournament-date.js', () => ({
    initializeTournamentDate: jest.fn()
}));
jest.mock('../../src/js/features/navigation/popstate-handler.js', () => ({
    initializePopstateHandler: jest.fn()
}));
jest.mock('../../src/js/features/printing/index.js', () => ({
    initializePrinting: jest.fn()
}));
jest.mock('../../src/js/features/tabdata/index.js', () => ({
    initializeTabDataFeature: jest.fn()
}));
jest.mock('../../src/js/features/navigation/switch-tab.js', () => ({
    initializeSwitchTab: jest.fn()
}));
jest.mock('../../src/js/features/navigation/activate-tab.js', () => ({
    initializeActivateTab: jest.fn()
}));
jest.mock('../../src/js/features/account/account-update.js', () => ({
    initializeAccountUpdate: jest.fn()
}));
jest.mock('../../src/js/features/club/club-update.js', () => ({
    initializeClubUpdate: jest.fn()
}));
jest.mock('../../src/js/features/ajax/handle-ajax-error.js', () => ({
    initializeAjaxError: jest.fn()
}));
jest.mock('../../src/js/features/player/player-update.js', () => ({
    initializePlayerUpdate: jest.fn()
}));
jest.mock('../../src/js/features/match/set-match-status.js', () => ({
    initializeSetMatchStatus: jest.fn()
}));
jest.mock('../../src/js/features/auth/login.js', () => ({
    initializeLogin: jest.fn()
}));
jest.mock('../../src/js/features/auth/register-recaptcha.js', () => ({
    initializeRegisterRecaptcha: jest.fn()
}));
jest.mock('../../src/js/features/auth/reset-password.js', () => ({
    initializeResetPassword: jest.fn()
}));
jest.mock('../../src/js/features/messages/messages.js', () => ({
    initializeMessages: jest.fn()
}));
jest.mock('../../src/js/features/telemetry/index.js', () => ({
    initializeTelemetry: jest.fn()
}));
jest.mock('../../src/js/features/player/player-search.js', () => ({
    initializePlayerSearch: jest.fn()
}));
jest.mock('../../src/js/features/pricing/pricing.js', () => ({
    initializePricing: jest.fn()
}));
jest.mock('../../src/js/features/withdrawals/tournament-withdrawal.js', () => ({
    initializeTournamentWithdrawal: jest.fn()
}));
jest.mock('../../src/js/features/payments/payment-checkout.js', () => ({
    initializeTournamentCheckout: jest.fn()
}));
jest.mock('../../src/js/features/payments/payment-complete.js', () => ({
    initializeStripePaymentComplete: jest.fn()
}));
jest.mock('../../src/js/features/entry/entry-request.js', () => ({
    initializeEntryRequest: jest.fn()
}));
jest.mock('../../src/js/features/club/club-roles.js', () => ({
    initializeClubAdmin: jest.fn()
}));
jest.mock('../../src/js/features/match/match-options.js', () => ({
    initializeMatchOptions: jest.fn()
}));
jest.mock('../../src/js/features/match/update-match-results.js', () => ({
    initializeUpdateMatchResults: jest.fn()
}));
jest.mock('../../src/js/features/match/set-match-date.js', () => ({
    initializeSetMatchDate: jest.fn()
}));
jest.mock('../../src/js/features/match/reset-match-result.js', () => ({
    initializeResetMatchResult: jest.fn()
}));
jest.mock('../../src/js/features/match/reset-match-scores.js', () => ({
    initializeResetMatchScores: jest.fn()
}));
jest.mock('../../src/js/features/match/switch-home-away.js', () => ({
    initializeSwitchHomeAway: jest.fn()
}));
jest.mock('../../src/js/features/match/update-team-result.js', () => ({
    initializeTeamMatchResult: jest.fn()
}));
jest.mock('../../src/js/features/club/club-player-request.js', () => ({
    initializeClubPlayerRequest: jest.fn()
}));
jest.mock('../../src/js/features/club/club-player-remove.js', () => ({
    initializeClubPlayerRemove: jest.fn()
}));
jest.mock('../../src/js/features/widgets/widget-carousel.js', () => ({
    initializeWidgetCarousel: jest.fn()
}));
jest.mock('../../src/js/features/match/set-calculator.js', () => ({
    initializeSetCalculator: jest.fn()
}));
jest.mock('../../src/js/features/admin/admin-actions.js', () => ({
    initializeAdminActions: jest.fn()
}));
jest.mock('../../src/js/features/dropdowns/dropdown-cascade.js', () => ({
    initializeDropdownCascades: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-validation.js', () => ({
    initializeTeamValidation: jest.fn()
}));
jest.mock('../../src/js/features/teams/team-autocomplete.js', () => ({
    initializeTeamAutocomplete: jest.fn()
}));
jest.mock('../../src/js/features/ui/admin-ui.js', () => ({
    initializeAdminUI: jest.fn()
}));
jest.mock('../../src/js/features/tournaments/match-draggable.js', () => ({
    initializeMatchDraggable: jest.fn()
}));
jest.mock('../../src/js/features/admin/admin-bridge.js', () => ({
    registerAdminBridge: jest.fn()
}));

import { initializeTooltips } from '../../src/js/features/ui/tooltips.js';
import { initializeAcceptanceCheckbox } from '../../src/js/features/forms/acceptance-checkbox.js';
import { initializePasswordToggle } from '../../src/js/features/forms/password-toggle.js';
import { initializeCheckboxConditionals } from '../../src/js/features/forms/checkbox-conditionals.js';
import { initializePasswordStrength } from '../../src/js/features/forms/password-strength.js';
import { initializeNavigation } from '../../src/js/features/navigation/index.js';
import { initializeAutocomplete } from '../../src/js/features/autocomplete/index.js';
import { initializeTeamSelection } from '../../src/js/features/teams/team-selection.js';
import { initializeTeamOrder } from '../../src/js/features/teams/team-order.js';
import { initializeTeamsAdmin } from '../../src/js/features/teams/team-admin.js';
import { initializeTeamUpdate } from '../../src/js/features/teams/team-update.js';
import { initializeFavourites } from '../../src/js/features/favourites/favourites.js';
import { initializeModals } from '../../src/js/features/modals/index.js';
import { initializeTournamentDate } from '../../src/js/features/tournaments/tournament-date.js';
import { initializePopstateHandler } from '../../src/js/features/navigation/popstate-handler.js';
import { initializePrinting } from '../../src/js/features/printing/index.js';
import { initializeTabDataFeature } from '../../src/js/features/tabdata/index.js';
import { initializeSwitchTab } from '../../src/js/features/navigation/switch-tab.js';
import { initializeActivateTab } from '../../src/js/features/navigation/activate-tab.js';
import { initializeAccountUpdate } from '../../src/js/features/account/account-update.js';
import { initializeClubUpdate } from '../../src/js/features/club/club-update.js';
import { initializeAjaxError } from '../../src/js/features/ajax/handle-ajax-error.js';
import { initializePlayerUpdate } from '../../src/js/features/player/player-update.js';
import { initializeSetMatchStatus } from '../../src/js/features/match/set-match-status.js';
import { initializeLogin } from '../../src/js/features/auth/login.js';
import { initializeRegisterRecaptcha } from '../../src/js/features/auth/register-recaptcha.js';
import { initializeResetPassword } from '../../src/js/features/auth/reset-password.js';
import { initializeMessages } from '../../src/js/features/messages/messages.js';
import { initializeTelemetry } from '../../src/js/features/telemetry/index.js';
import { initializePlayerSearch } from '../../src/js/features/player/player-search.js';
import { initializePricing } from '../../src/js/features/pricing/pricing.js';
import { initializeTournamentWithdrawal } from '../../src/js/features/withdrawals/tournament-withdrawal.js';
import { initializeTournamentCheckout } from '../../src/js/features/payments/payment-checkout.js';
import { initializeStripePaymentComplete } from '../../src/js/features/payments/payment-complete.js';
import { initializeEntryRequest } from '../../src/js/features/entry/entry-request.js';
import { initializeClubAdmin } from '../../src/js/features/club/club-roles.js';
import { initializeMatchOptions } from '../../src/js/features/match/match-options.js';
import { initializeUpdateMatchResults } from '../../src/js/features/match/update-match-results.js';
import { initializeSetMatchDate } from '../../src/js/features/match/set-match-date.js';
import { initializeResetMatchResult } from '../../src/js/features/match/reset-match-result.js';
import { initializeResetMatchScores } from '../../src/js/features/match/reset-match-scores.js';
import { initializeSwitchHomeAway } from '../../src/js/features/match/switch-home-away.js';
import { initializeTeamMatchResult } from '../../src/js/features/match/update-team-result.js';
import { initializeClubPlayerRequest } from '../../src/js/features/club/club-player-request.js';
import { initializeClubPlayerRemove } from '../../src/js/features/club/club-player-remove.js';
import { initializeWidgetCarousel } from '../../src/js/features/widgets/widget-carousel.js';
import { initializeSetCalculator } from '../../src/js/features/match/set-calculator.js';
import { initializeAdminActions } from '../../src/js/features/admin/admin-actions.js';
import { initializeDropdownCascades } from '../../src/js/features/dropdowns/dropdown-cascade.js';
import { initializeTeamValidation } from '../../src/js/features/teams/team-validation.js';
import { initializeTeamAutocomplete } from '../../src/js/features/teams/team-autocomplete.js';
import { initializeAdminUI } from '../../src/js/features/ui/admin-ui.js';
import { initializeMatchDraggable } from '../../src/js/features/tournaments/match-draggable.js';
import { registerAdminBridge } from '../../src/js/features/admin/admin-bridge.js';
describe('RacketManager Main Entry Point (index.js)', () => {
    let warnSpy;
    let originalJQuery;

    beforeEach(() => {
        jest.clearAllMocks();
        warnSpy = jest.spyOn(console, 'warn').mockImplementation(() => {});
        originalJQuery = global.jQuery;
        delete global.jQuery;
        delete window.jQuery;
    });

    afterEach(() => {
        warnSpy.mockRestore();
        global.jQuery = originalJQuery;
        window.jQuery = originalJQuery;
        if (document._rmReadyListener) document.removeEventListener('DOMContentLoaded', document._rmReadyListener);
        if (document._rmContentLoadedListener) document.removeEventListener('rm:content-loaded', document._rmContentLoadedListener);
        delete document._rmReadyListener;
        delete document._rmContentLoadedListener;
        document.body.innerHTML = '';
    });

    function loadAndExecuteIndex() {
        jest.isolateModules(() => {
            const index = require('../../src/js/index.js');
            if (initializeTooltips.mock.calls.length === 0) {
                index.init();
            }
        });
    }

    test('initializes all submodules on document ready without jQuery', () => {

        loadAndExecuteIndex();

        expect(warnSpy).not.toHaveBeenCalled();

        // Check global AJAX error handler & telemetry
        expect(initializeAjaxError).toHaveBeenCalledTimes(1);
        expect(initializeTelemetry).toHaveBeenCalledTimes(1);

        // Check UI components
        expect(initializeTooltips).toHaveBeenCalledTimes(1);

        // Check Forms
        expect(initializeAcceptanceCheckbox).toHaveBeenCalledTimes(1);
        expect(initializePasswordToggle).toHaveBeenCalledTimes(1);
        expect(initializeCheckboxConditionals).toHaveBeenCalledTimes(1);
        expect(initializePasswordStrength).toHaveBeenCalledTimes(1);

        // Check Navigation & Tabs
        expect(initializeNavigation).toHaveBeenCalledTimes(1);
        expect(initializePopstateHandler).toHaveBeenCalledTimes(1);
        expect(initializeSwitchTab).toHaveBeenCalledTimes(1);
        expect(initializeActivateTab).toHaveBeenCalledTimes(1);
        expect(initializeTabDataFeature).toHaveBeenCalledTimes(1);

        // Check Autocomplete
        expect(initializeAutocomplete).toHaveBeenCalledTimes(1);

        // Check Teams
        expect(initializeTeamSelection).toHaveBeenCalledTimes(1);
        expect(initializeTeamOrder).toHaveBeenCalledTimes(1);
        expect(initializeTeamsAdmin).toHaveBeenCalledTimes(1);
        expect(initializeTeamUpdate).toHaveBeenCalledTimes(1);

        // Check Set Calculator
        expect(initializeSetCalculator).toHaveBeenCalledTimes(1);

        // Check Modals, Tournaments, Favourites, Printing
        expect(initializeModals).toHaveBeenCalledTimes(1);
        expect(initializeTournamentDate).toHaveBeenCalledTimes(1);
        expect(initializeFavourites).toHaveBeenCalledTimes(1);
        expect(initializePrinting).toHaveBeenCalledTimes(1);

        // Check Account, Club, Player
        expect(initializeAccountUpdate).toHaveBeenCalledTimes(1);
        expect(initializeClubUpdate).toHaveBeenCalledTimes(1);
        expect(initializePlayerUpdate).toHaveBeenCalledTimes(1);

        // Check Match Status, Auth, Messages, Player Search
        expect(initializeSetMatchStatus).toHaveBeenCalledTimes(1);
        expect(initializeLogin).toHaveBeenCalledTimes(1);
        expect(initializeRegisterRecaptcha).toHaveBeenCalledTimes(1);
        expect(initializeResetPassword).toHaveBeenCalledTimes(1);
        expect(initializeMessages).toHaveBeenCalledTimes(1);
        expect(initializePlayerSearch).toHaveBeenCalledTimes(1);

        // Check Pricing, Payments, Withdrawals, Entry Requests
        expect(initializePricing).toHaveBeenCalledTimes(1);
        expect(initializeTournamentWithdrawal).toHaveBeenCalledTimes(1);
        expect(initializeTournamentCheckout).toHaveBeenCalledTimes(1);
        expect(initializeStripePaymentComplete).toHaveBeenCalledTimes(1);
        expect(initializeEntryRequest).toHaveBeenCalledTimes(1);

        // Check Club Admin, Club Players
        expect(initializeClubAdmin).toHaveBeenCalledTimes(1);
        expect(initializeClubPlayerRequest).toHaveBeenCalledTimes(1);
        expect(initializeClubPlayerRemove).toHaveBeenCalledTimes(1);

        // Check Match options, results, date, scores
        expect(initializeMatchOptions).toHaveBeenCalledTimes(1);
        expect(initializeUpdateMatchResults).toHaveBeenCalledTimes(1);
        expect(initializeSetMatchDate).toHaveBeenCalledTimes(1);
        expect(initializeResetMatchResult).toHaveBeenCalledTimes(1);
        expect(initializeResetMatchScores).toHaveBeenCalledTimes(1);
        expect(initializeSwitchHomeAway).toHaveBeenCalledTimes(1);
        expect(initializeTeamMatchResult).toHaveBeenCalledTimes(1);

        // Check Widgets
        expect(initializeWidgetCarousel).toHaveBeenCalledTimes(1);

        // Check Administrative & Bridge features (guarded)
        expect(registerAdminBridge).toHaveBeenCalledTimes(1);
        expect(initializeAdminActions).not.toHaveBeenCalled();
        expect(initializeDropdownCascades).not.toHaveBeenCalled();
        expect(initializeTeamValidation).not.toHaveBeenCalled();
        expect(initializeTeamAutocomplete).not.toHaveBeenCalled();
        expect(initializeAdminUI).not.toHaveBeenCalled();
        expect(initializeMatchDraggable).not.toHaveBeenCalled();
    });

    test('re-initializes injected markup on native rm:content-loaded event without jQuery', () => {
        loadAndExecuteIndex();

        // Clear mock calls from the document ready phase
        jest.clearAllMocks();

        const container = document.createElement('div');
        container.innerHTML = '<input class="teamcaptain" id="captain-event10">';
        document.body.appendChild(container);
        container.dispatchEvent(new CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        // Check native fragment lifecycle initializers
        expect(initializeAjaxError).toHaveBeenCalledTimes(1);
        expect(initializeAutocomplete).toHaveBeenCalledTimes(1);
        expect(initializeAutocomplete).toHaveBeenCalledWith(container);
        expect(initializeTooltips).toHaveBeenCalledWith(container);
        expect(initializeFavourites).toHaveBeenCalledTimes(1);
        expect(initializeNavigation).toHaveBeenCalledTimes(1);
        expect(initializePopstateHandler).toHaveBeenCalledTimes(1);
        expect(initializeTournamentDate).toHaveBeenCalledTimes(1);
        expect(initializeAccountUpdate).toHaveBeenCalledTimes(1);
        expect(initializeClubUpdate).toHaveBeenCalledTimes(1);
        expect(initializePlayerUpdate).toHaveBeenCalledTimes(1);
        expect(initializeModals).toHaveBeenCalledTimes(1);
        expect(initializeSwitchTab).toHaveBeenCalledTimes(1);
        expect(initializeActivateTab).toHaveBeenCalledTimes(1);
        expect(initializeActivateTab).toHaveBeenCalledWith(container);
        expect(initializeTeamsAdmin).toHaveBeenCalledTimes(1);
        expect(initializeTeamUpdate).toHaveBeenCalledTimes(1);
        expect(initializeClubAdmin).toHaveBeenCalledTimes(1);
        expect(initializeClubPlayerRequest).toHaveBeenCalledTimes(1);
        expect(initializeClubPlayerRemove).toHaveBeenCalledTimes(1);
        expect(initializeWidgetCarousel).toHaveBeenCalledTimes(1);
        expect(initializeSetCalculator).toHaveBeenCalledTimes(1);
        expect(registerAdminBridge).toHaveBeenCalledTimes(1);

        // Check that one-time ready initializers are NOT called on fragment load
        expect(initializeAcceptanceCheckbox).not.toHaveBeenCalled();
        expect(initializePasswordToggle).not.toHaveBeenCalled();
        expect(initializeCheckboxConditionals).not.toHaveBeenCalled();
        expect(initializePasswordStrength).not.toHaveBeenCalled();
        expect(initializeTabDataFeature).not.toHaveBeenCalled();
        expect(initializeTeamSelection).not.toHaveBeenCalled();
        expect(initializeTeamOrder).not.toHaveBeenCalled();
        expect(initializePrinting).not.toHaveBeenCalled();
        expect(initializeSetMatchStatus).not.toHaveBeenCalled();
        expect(initializeLogin).not.toHaveBeenCalled();
        expect(initializeRegisterRecaptcha).not.toHaveBeenCalled();
        expect(initializeResetPassword).not.toHaveBeenCalled();
        expect(initializeMessages).not.toHaveBeenCalled();
        expect(initializePlayerSearch).not.toHaveBeenCalled();
        expect(initializePricing).not.toHaveBeenCalled();
        expect(initializeTournamentWithdrawal).not.toHaveBeenCalled();
        expect(initializeTournamentCheckout).not.toHaveBeenCalled();
        expect(initializeStripePaymentComplete).not.toHaveBeenCalled();
        expect(initializeEntryRequest).not.toHaveBeenCalled();
        expect(initializeMatchOptions).not.toHaveBeenCalled();
        expect(initializeUpdateMatchResults).not.toHaveBeenCalled();
        expect(initializeSetMatchDate).not.toHaveBeenCalled();
        expect(initializeResetMatchResult).not.toHaveBeenCalled();
        expect(initializeResetMatchScores).not.toHaveBeenCalled();
        expect(initializeSwitchHomeAway).not.toHaveBeenCalled();
        expect(initializeTeamMatchResult).not.toHaveBeenCalled();
        container.remove();
    });

    test('initializes guarded administrative features when matching selectors exist in document', () => {
        const adminContainer = document.createElement('div');
        adminContainer.innerHTML = `
            <button data-action="test-action">Action</button>
            <select data-action="get-event-dropdown"></select>
            <form id="teamPlayerFrm"><input type="submit"></form>
            <input id="teamPlayer1">
            <table class="sortable"><tbody><tr><td>1</td></tr></tbody></table>
            <div class="finals-match" id="match-1"></div>
        `;
        document.body.appendChild(adminContainer);

        loadAndExecuteIndex();

        expect(registerAdminBridge).toHaveBeenCalledTimes(1);
        expect(initializeAdminActions).toHaveBeenCalledWith(document);
        expect(initializeDropdownCascades).toHaveBeenCalledWith(document);
        expect(initializeTeamValidation).toHaveBeenCalledWith(document);
        expect(initializeTeamAutocomplete).toHaveBeenCalledTimes(1);
        expect(initializeAdminUI).toHaveBeenCalledWith(document);
        expect(initializeMatchDraggable).toHaveBeenCalledWith(document);

        adminContainer.remove();
    });

    test('initializes administrative features when inside portal shell', () => {
        const portalShell = document.createElement('div');
        portalShell.className = 'racketmanager-portal-shell';
        document.body.appendChild(portalShell);

        loadAndExecuteIndex();

        expect(registerAdminBridge).toHaveBeenCalledTimes(1);
        expect(initializeAdminActions).toHaveBeenCalledWith(document);
        expect(initializeDropdownCascades).toHaveBeenCalledWith(document);
        expect(initializeAdminUI).toHaveBeenCalledWith(document);

        portalShell.remove();
    });

    test('re-initializes administrative features in dynamic container on rm:content-loaded', () => {
        loadAndExecuteIndex();
        jest.clearAllMocks();

        const container = document.createElement('div');
        container.innerHTML = `
            <button data-action="notify-teams">Notify</button>
            <select data-action="get-league-dropdown"></select>
            <form id="teamPlayerFrm"></form>
            <input id="captain">
            <div class="finals-match"></div>
        `;
        document.body.appendChild(container);

        container.dispatchEvent(new CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        expect(registerAdminBridge).toHaveBeenCalledTimes(1);
        expect(initializeAdminActions).toHaveBeenCalledWith(document);
        expect(initializeDropdownCascades).toHaveBeenCalledWith(document);
        expect(initializeTeamValidation).toHaveBeenCalledWith(container);
        expect(initializeTeamAutocomplete).toHaveBeenCalledTimes(1);
        expect(initializeMatchDraggable).toHaveBeenCalledWith(container);

        container.remove();
    });

    test('initializes season calculations on initial init when league fields exist in document', () => {
        const seasonForm = document.createElement('div');
        seasonForm.innerHTML = `
            <input type="text" id="competitionType" value="league">
            <input type="date" id="dateStart" value="2026-06-01">
            <input type="date" id="dateEnd" value="">
            <input type="number" id="round_length" value="7">
            <input type="number" id="filler_weeks" value="0">
            <input type="number" id="home_away_diff" value="0">
            <input type="number" id="max_teams" value="6">
            <input type="checkbox" id="homeAwayTrue" checked>
            <input type="number" id="num_match_days" value="0">
        `;
        document.body.appendChild(seasonForm);

        loadAndExecuteIndex();

        expect(document.getElementById('num_match_days').value).toBe('10');
        expect(document.getElementById('dateEnd').value).toBe('2026-08-09');

        seasonForm.remove();
    });

    test('calculates season fields in dynamic container on rm:content-loaded while preserving separate existing form', () => {
        const existingForm = document.createElement('div');
        existingForm.id = 'existing-form-container';
        existingForm.innerHTML = `
            <input type="text" id="competitionType" value="league">
            <input type="date" id="dateStart" value="2026-05-01">
            <input type="date" id="dateEnd" value="2026-06-01">
            <input type="number" id="round_length" value="7">
            <input type="number" id="filler_weeks" value="0">
            <input type="number" id="home_away_diff" value="0">
            <input type="number" id="max_teams" value="4">
            <input type="number" id="num_match_days" value="6">
        `;
        document.body.appendChild(existingForm);

        loadAndExecuteIndex();
        jest.clearAllMocks();

        const dynamicContainer = document.createElement('div');
        dynamicContainer.id = 'dynamic-form-container';
        dynamicContainer.innerHTML = `
            <input type="text" id="competitionType" value="league">
            <input type="date" id="dateStart" value="2026-06-01">
            <input type="date" id="dateEnd" value="">
            <input type="number" id="round_length" value="7">
            <input type="number" id="filler_weeks" value="0">
            <input type="number" id="home_away_diff" value="0">
            <input type="number" id="max_teams" value="6">
            <input type="checkbox" id="homeAwayTrue" checked>
            <input type="number" id="num_match_days" value="0">
        `;
        document.body.appendChild(dynamicContainer);

        dynamicContainer.dispatchEvent(new CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container: dynamicContainer },
        }));

        // Dynamic container fields are calculated
        expect(dynamicContainer.querySelector('#num_match_days').value).toBe('10');
        expect(dynamicContainer.querySelector('#dateEnd').value).toBe('2026-08-09');

        // Existing form remains preserved
        expect(existingForm.querySelector('#num_match_days').value).toBe('6');
        expect(existingForm.querySelector('#dateEnd').value).toBe('2026-06-01');

        existingForm.remove();
        dynamicContainer.remove();
    });
});
