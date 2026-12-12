/**
 * RacketManager - Main Entry Point
 * Orchestrates all feature modules
 */

import { initializeTooltips } from './features/ui/tooltips.js';
import { initializeAcceptanceCheckbox } from './features/forms/acceptance-checkbox.js';
import { initializePasswordToggle } from './features/forms/password-toggle.js';
import { initializeCheckboxConditionals } from './features/forms/checkbox-conditionals.js';
import { initializePasswordStrength } from './features/forms/password-strength.js';
import { initializeNavigation } from './features/navigation';
import { initializeAutocomplete } from './features/autocomplete';
import { initializeTeamSelection } from './features/teams/team-selection.js';
import { initializeTeamOrder } from './features/teams/team-order.js';
import { initializeTeamsAdmin } from './features/teams/team-admin.js';
import { initializeTeamUpdate } from './features/teams/team-update.js';
import { initializeFavourites } from './features/favourites/favourites.js';
import { initializeModals } from './features/modals';
import { initializeTournamentDate } from './features/tournaments/tournament-date.js';
import { initializePopstateHandler } from './features/navigation/popstate-handler.js';
import { initializePrinting } from './features/printing';
import { initializeTabDataFeature } from './features/tabdata';
import { initializeSwitchTab } from './features/navigation/switch-tab.js';
import { initializeActivateTab } from './features/navigation/activate-tab.js';
import { initializeAccountUpdate } from './features/account/account-update.js';
import { initializeClubUpdate } from './features/club/club-update.js';
import { initializeAjaxError } from './features/ajax/handle-ajax-error.js';
import { initializePlayerUpdate } from './features/player/player-update.js';
import { initializeSetMatchStatus } from './features/match/set-match-status.js';
import { initializeLogin } from './features/auth/login.js';
import { initializeRegisterRecaptcha } from './features/auth/register-recaptcha.js';
import { initializeResetPassword } from './features/auth/reset-password.js';
import { initializeMessages } from './features/messages/messages.js';
import { initializeTelemetry } from './features/telemetry';
import { initializePlayerSearch } from './features/player/player-search.js';
import { initializePricing } from './features/pricing/pricing.js';
import { initializeTournamentWithdrawal } from './features/withdrawals/tournament-withdrawal.js';
import { initializeTournamentCheckout } from './features/payments/payment-checkout.js';
import { initializeStripePaymentComplete } from './features/payments/payment-complete.js';
import { initializeEntryRequest } from './features/entry/entry-request.js';
import { initializeClubAdmin } from './features/club/club-roles.js';
import { initializeMatchOptions } from './features/match/match-options.js';
import { initializeUpdateMatchResults } from './features/match/update-match-results.js';
import { initializeSetMatchDate } from './features/match/set-match-date.js';
import { initializeResetMatchResult } from './features/match/reset-match-result.js';
import { initializeResetMatchScores } from './features/match/reset-match-scores.js';
import { initializeSwitchHomeAway } from './features/match/switch-home-away.js';
import { initializeTeamMatchResult } from './features/match/update-team-result.js';
import { initializeClubPlayerRequest } from './features/club/club-player-request.js';
import { initializeClubPlayerRemove } from './features/club/club-player-remove.js';
import { initializeWidgetCarousel } from './features/widgets/widget-carousel.js';
import { initializeSetCalculator } from './features/match/set-calculator.js';
import { initializeAdminActions } from './features/admin/admin-actions.js';
import { initializeDropdownCascades } from './features/dropdowns/dropdown-cascade.js';
import { initializeTeamValidation } from './features/teams/team-validation.js';
import { initializeTeamAutocomplete } from './features/teams/team-autocomplete.js';
import { initializeAdminUI } from './features/ui/admin-ui.js';
import { initializeMatchDraggable } from './features/tournaments/match-draggable.js';
import { registerAdminBridge } from './features/admin/admin-bridge.js';
import { initSeasonCalculations } from './features/admin/admin-ajax.js';

function hasAdminPortalShell(root) {
    if (!root || typeof root.querySelector !== 'function') {
        return false;
    }
    return Boolean(root.querySelector('.racketmanager-portal-shell, .rm-portal-wrapper'));
}

function shouldInitAdminActions(root) {
    if (hasAdminPortalShell(root)) {
        return true;
    }
    return Boolean(root.querySelector('[data-action]'));
}

function shouldInitDropdownCascades(root) {
    if (hasAdminPortalShell(root)) {
        return true;
    }
    return Boolean(root.querySelector(
        '[data-action="get-event-dropdown"], [data-action="get-league-dropdown"], [data-action="get-season-dropdown"], [data-action="get-match-dropdown"], #events, #leagues, #seasons, #matches'
    ));
}

function shouldInitTeamValidation(root) {
    return Boolean(root.querySelector('#teamPlayerFrm'));
}

function shouldInitTeamAutocomplete(root) {
    return Boolean(root.querySelector('#teamPlayer1, #teamPlayer2, #captain, #match_secretary_name'));
}

function shouldInitAdminUI(root) {
    if (hasAdminPortalShell(root)) {
        return true;
    }
    return Boolean(root.querySelector('table.sortable, tbody.sortable, .standings-table, .go-top, input.rank-input, #teams-filter'));
}

function shouldInitMatchDraggable(root) {
    return Boolean(root.querySelector('.finals-match, .tournament-match, .matchId'));
}

/**
 * Initialise administrative features when matching DOM elements or the portal shell exist.
 *
 * @param {Document|HTMLElement} [context=document]
 */
export function initializeAdminFeatures(context = document) {
    if (!context || typeof context.querySelector !== 'function') {
        return;
    }

    const doc = context.ownerDocument || (context.nodeType === 9 ? context : document);

    if (shouldInitAdminActions(context)) {
        initializeAdminActions(doc);
    }
    if (shouldInitDropdownCascades(context)) {
        initializeDropdownCascades(doc);
    }
    if (shouldInitTeamValidation(context)) {
        initializeTeamValidation(context);
    }
    if (shouldInitTeamAutocomplete(context)) {
        initializeTeamAutocomplete();
    }
    if (shouldInitAdminUI(context)) {
        initializeAdminUI(context);
    }
    if (shouldInitMatchDraggable(context)) {
        initializeMatchDraggable(context);
    }
    initSeasonCalculations(context);
}

/**
 * Initialise all submodules on document ready
 */
export function init() {
    // Populate Racketmanager contracts bridge early before feature initialisation
    registerAdminBridge();

    // Global AJAX error handler
    initializeAjaxError();

    // Telemetry (opt-in, off in production by default)
    initializeTelemetry();

    // UI Components
    initializeTooltips();

    // Forms
    initializeAcceptanceCheckbox();
    initializePasswordToggle();
    initializeCheckboxConditionals();
    // Password strength meter
    initializePasswordStrength();

    // Navigation
    initializeNavigation();
    initializePopstateHandler();
    initializeSwitchTab();
    // Activate specific tab panels declared in markup
    initializeActivateTab();

    // Tab Data (AJAX content loading)
    initializeTabDataFeature();

    // Autocomplete
    initializeAutocomplete();

    // Teams
    initializeTeamSelection();
    initializeTeamOrder();
    initializeTeamsAdmin();
    initializeTeamUpdate();

    // Match Set Calculator (exposes globals for inline onblur handlers)
    initializeSetCalculator();

    // Modals
    initializeModals();

    // Tournaments
    initializeTournamentDate();

    // Favourites
    initializeFavourites();

    // Printing
    initializePrinting();

    // Account Update
    initializeAccountUpdate();
    // Club Update
    initializeClubUpdate();
    // Player Update
    initializePlayerUpdate();

    // Match Status (delegated data-action handler)
    initializeSetMatchStatus();

    // Auth
    initializeLogin();
    initializeRegisterRecaptcha();
    initializeResetPassword();

    // Messages feature (delegated handlers)
    initializeMessages();

    // Player Search (delegated form submit)
    initializePlayerSearch();

    // Pricing & Totals
    initializePricing();

    // Payments & Withdrawals (Phase 6)
    initializeTournamentWithdrawal();
    // Stripe Checkout (Payment Element)
    initializeTournamentCheckout();

    // Stripe Payment Complete (handle return status)
    initializeStripePaymentComplete();

    // Entry Requests (modularised legacy entryRequest)
    initializeEntryRequest();

    // Club Admin (Phase 8)
    initializeClubAdmin();

    // Club Players (Remove/Request)
    initializeClubPlayerRequest();
    initializeClubPlayerRemove();

    // Match Options (Phase 10 - Stage 2)
    initializeMatchOptions();

    // Update Match Results (Phase 10 - Stage 3)
    initializeUpdateMatchResults();

    // Match Date, Reset Result, Reset Scores (Phase 10)
    initializeSetMatchDate();
    initializeResetMatchResult();
    initializeResetMatchScores();

    // Switch Home/Away (from Match Options modal)
    initializeSwitchHomeAway();

    // Teams: Update Team Result (wrapper for rubbers)
    initializeTeamMatchResult();

    // Widgets
    initializeWidgetCarousel();

    // Administrative & Management Portal features (selector guarded)
    initializeAdminFeatures(document);
}

/**
 * Re-initialise dynamic modules after asynchronous content injection.
 * Accepts an optional container context (e.g. modal element, tab pane).
 *
 * @param {HTMLElement|Element|Document} [container=document]
 */
export function onContentLoaded(container = document) {
    const context = (container && typeof container.querySelectorAll === 'function') ? container : document;

    // Ensure global error handler remains available
    initializeAjaxError();

    // Scoped autocomplete initialisation for injected markup
    initializeAutocomplete(context);
    initializeTooltips(context);

    initializeFavourites();
    initializeNavigation();
    initializePopstateHandler();
    initializeTournamentDate();
    // Ensure feature handlers are present after dynamic content loads
    initializeAccountUpdate();
    initializeClubUpdate();
    initializePlayerUpdate();
    // Modals (some bind direct events, e.g., has-modal checkboxes)
    initializeModals();
    // Navigation-related initialisers that may depend on injected markup
    initializeSwitchTab();
    initializeActivateTab(context);
    // Teams (ensure delegated handlers are bound after dynamic injections)
    initializeTeamsAdmin();
    initializeTeamUpdate();
    // Club Admin delegated handlers
    initializeClubAdmin();
    // Club Players delegated handlers
    initializeClubPlayerRequest();
    initializeClubPlayerRemove();
    // Widgets (in case a widget is injected via AJAX)
    initializeWidgetCarousel();
    // Ensure SetCalculator globals are available after dynamic injections
    initializeSetCalculator();

    // Administrative features for injected portal fragments
    registerAdminBridge();
    initializeAdminFeatures(context);
}

function handleContentLoaded(event) {
    const container = event?.detail?.container || (event?.target instanceof Element ? event.target : document);
    onContentLoaded(container);
}

// Lifecycle registration
if (typeof document !== 'undefined') {
    if (document._rmReadyListener) {document.removeEventListener('DOMContentLoaded', document._rmReadyListener);}
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
        document._rmReadyListener = init;
    } else {
        document._rmReadyListener = null;
        init();
    }

    // Native event for dynamic content lifecycle
    if (document._rmContentLoadedListener) {document.removeEventListener('rm:content-loaded', document._rmContentLoadedListener);}
    document.addEventListener('rm:content-loaded', handleContentLoaded);
    document._rmContentLoadedListener = handleContentLoaded;
}
