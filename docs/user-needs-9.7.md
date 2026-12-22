# User needs: 9.7.x branch (since fork from main at 9071be9)

Source: `readme.txt` changelog, `git log 9071be9..9.7.0`, and `git diff --stat` / function-level diffs between release tags.
Purpose: a checklist to run against `main` to confirm each need is met, and to find gaps.
Status: `[ ]` = not yet verified on main, `[x]` = verified present.
Each release has a "Code-level analysis" block (files, methods, behaviour) and then the needs. Check the code evidence on main, not only the behaviour.

Verify on main with, for example:
- `git grep -n "<method>" main -- include admin`
- `git diff v9.7.(N-1)..v9.7.N -- <file>` to see all changes in that release (the `^` form sees only the tag's last commit).

## 9.7.0
Code-level analysis:
- `include/class-match.php`: result notification and chaser logic (`chase_match_result()` is later extended in 9.7.4 with a timeout parameter).
- Email templates show the timeout period. Chasers are skipped when the result is already confirmed.

Needs:
- [ ] As a player, I want the result notification to show the timeout period, so that I know how long I have to confirm or dispute a result.
- [ ] As a match secretary/captain, I want confirmation chasers sent only when needed, so that I am not nagged about results already confirmed.

## 9.7.1
Code-level analysis:
- NEW `include/admin/class-admin-competition-scheduler.php` (about 750 lines). Methods: `build_competition_schedule()`, `map_physical_courts()`, `rank_divisions()`, `get_circle_rotation()` (round-robin circle method), `finalize_seeds()`, `get_week1_opponent()`, `calculate_match_date()`, `find_team_by_id()`, `find_division_id_by_team_id()`. Constructor takes teams per division, home/away flag and match dates.
- `include/admin/class-admin-league.php` (+212): `schedule_league_matches()`, `display_scheduling_summary()`, `generate_matches_from_schedule()`. Used by `admin/league/show-schedule.php`.
- `include/class-match.php` (+79): new `add_rubbers()`. Also abandoned-match scoring, match tie break as a scoring type and match-day-below-5 weekday logic.
- `include/class-tournament.php`: new `contact_teams()` (with active/pending filters), used by `admin/includes/contact.php` to message players with pending entries.
- `include/class-event.php`, `class-club.php`, `class-util.php`: season passed to event teams, active-only teams, open gender and mixed/team-style events.
- `include/ajax/class-ajax-tournament.php` and `class-admin-tournament.php`: admin change of entry on a player's behalf, empty telephone allowed.
- `include/validator/class-validator-match.php`: new `players_involved()`. `admin/upgrade.php` gets a DB upgrade step.

Needs:
- [x] As an administrator, I want match days numbered below 5 to be treated as weekdays, so that fixtures are scheduled on the correct day type. (`Competition_Entry_Service_Test::test_friday_is_weekday_boundary_less_than_five`, `Competition_Entry_Input_Validator_Test::test_match_time_weekday_boundary_uses_weekend_bounds_for_saturday_and_weekday_bounds_for_friday`)
- [ ] As a club/team manager, I want correct permissions when withdrawing teams, so that only authorised users can withdraw them.
- [x] As an administrator, I want captain IDs to be numeric and unnecessary prepare statements removed, so that data is valid and queries are reliable. (`Competition_Entry_Input_Validator_Test::test_captain_validation_accepts_valid_numeric_captain_id_and_rejects_malformed`, `Competition_Entry_Request_Factory_Test::test_cup_captain_id_variants`, `Competition_Entry_Service_Test::test_request_league_entry_rejects_malformed_captain_id`)
- [ ] As a player/administrator, I want abandoned matches scored correctly, so that standings are accurate.
- [x] As a competition organiser, I want match tie break as a scoring type, so that I can run formats that use it. (`Set_Type_Rules_Test`, `Scoring_Type_Lookup_Test`, `Competition_Config_Input_Validator_Test::test_match_tie_break_scoring_is_accepted_by_competition_settings_validator`)
- [ ] As an administrator, I want to change a tournament entry on a player's behalf, so that I can correct or complete entries.
- [x] As an administrator, I want to leave the telephone number empty when completing an entry for a player, so that I can finish entries without all details. (`Competition_Entry_Service_Test::test_tournament_entry_bypasses_phone_validation_for_admin`)
- [x] As a visitor, I want the carousel to default to the current date period, so that I see relevant matches first. (mobile championship draw `templates/includes/championship-draw.php`: `Championship_Draw_Carousel_Test::test_carousel_active_round_selection`)
- [ ] As a visitor/manager, I want only active teams shown, so that withdrawn or inactive teams do not clutter lists.
- [x] As an administrator, I want to message players with pending entries (`Tournament::contact_teams`), so that I can chase them to complete entry. (`Tournament_Service::contact_teams( ..., $pending )`; fixed in this re-run, which restored the legacy `contactTeamPending` flow. Tests: `Tournament_Service_Test::test_contact_teams_pending_mails_only_pending_entries`, `Tournament_Contact_Action_Dispatcher_Test::test_resolves_send_pending_intent_and_requests_pending_only`; end-to-end flow: `Contact_Admin_Controller_Test::test_tournament_send_pending_post_returns_redirect`, `Tournament_Overview_Action_Dispatcher_Test::test_contact_team_pending_passes_guard_and_reaches_handler`, `Championship_Admin_Service_Contact_Test::test_contact_teams_forwards_pending_flag`, `Admin_Contact_Template_Test::test_tournament_contact_shows_pending_button_and_breadcrumbs`)
- [ ] As an administrator, I want automatic match scheduling (`Admin_Competition_Scheduler`, `schedule_league_matches`), so that fixtures are allocated efficiently across courts and weeks.
- [x] As a player, I want open gender events supported, so that I can enter events not restricted by gender. (`Event_Eligibility_Policy_Test::test_mixed_and_open_gender_events_accept_either_gender`, `Fixture_Service_Test::test_create_fixture_creates_associated_rubbers_for_open_team_event`)
- [ ] As an administrator, I want season passed to event team retrieval, so that teams shown belong to the right season.
- [x] As an organiser, I want mixed gender teams and team-style events (singles and doubles) handled (`add_rubbers`, `players_involved`), so that these formats work. (`Fixture_Service_Test::test_create_fixture_creates_associated_rubbers_for_mixed_team_event`, `Player_Validation_Service_Players_Involved_Test::test_players_involved_team_event_singles_and_doubles_allows_same_player_in_both`)

## 9.7.2
Code-level analysis:
- Mostly a structural release. About 160 files changed, including new `.github/workflows/*` (ci, ci-release, codeql), `.eslintrc.json` and `.eslintignore`.
- Admin files removed from `admin/` and `functions.php` slimmed (-346): `admin/championship.php`, `admin/event/player-stats.php`, `admin/includes/club.php`, `admin/js/ajax.js`, `functions.php` and others. They are re-added in 9.7.3 under new locations, so a diff of this tag alone looks like deletion.
- Bye, plate, WTN and team-status fixes sit in `include/class-match.php`, `class-championship.php`, `class-player.php` and `class-team.php`.

Needs:
- [ ] As an administrator, I want teams set to the existing team when none is passed, so that entries do not fail or duplicate.
- [ ] As a team captain, I want no notifications when the opponent is a bye, so that I am not sent meaningless emails.
- [x] As a tournament player, I want the system to check for me in the previous round, so that progression is correct. (previous-slot player warning (legacy `6b3ef83`) fixed in `Admin_Plan_Presenter`: `Admin_Plan_Templates_Test::test_tournament_plan_warns_when_player_plays_in_adjacent_slots`, `test_tournament_plan_does_not_warn_for_non_consecutive_slots`, `test_tournament_plan_labels_same_slot_clash`, `test_cup_plan_warns_when_player_plays_in_adjacent_slots`)
- [x] As an administrator, I want a null original PO (placeholder) handled safely, so that the draw does not error. (this is the invoice purchase order (legacy `3b7aa19`), not a draw placeholder: `Finance_Service_Test::test_set_purchase_order_accepts_invoice_with_null_original_purchase_order`)
- [x] As a player who got a walkover in round one, I want to enter the plate, so that I still get more matches. (`League_Service_Test::test_get_consolation_teams_includes_team_when_first_match_was_walkover`, `Championship_Manager_Test::test_set_consolation_team_retains_team_when_first_match_was_walkover`)
- [x] As a player, I want Singles WTN shown by default, so that ratings display consistently. (`Team_Details_Presenter_Test::test_presents_correct_wtn_format_for_non_s_d_event_type`, `Player_Factory_Test::test_player_get_ranking_defaults_to_singles_wtn`)
- [ ] As an administrator, I want only confirmed status used for teams, so that unconfirmed teams do not appear in play.

## 9.7.3
Code-level analysis:
- Refactor: templates moved `templates/admin/*` to `admin/*` (for example `championship/final-results.php`, `finals.php`, `preliminary.php`, `club/show-club-players.php`, `competition/include/settings/*.php`). On main, check the new paths rather than the old ones.
- `include/admin/class-admin-championship.php`: `set_championship_matches()`, `handle_championship_admin_page()`, `start_final_rounds()`.
- `include/admin/class-admin-club.php`: `handle_display()`, `display_clubs_page()`, `display_club_page()`, `display_club_players_page()`, `display_teams_page()`, `display_team_page()`.
- `include/admin/class-admin-competition.php`: `display_config_page()`, `get_config_input()`, `handle_config_update()`, `delete_events()`, `display_season_modify_page()`, `get_season_input()`, `validate_entry_events()`, `set_competition_dates()`, `update_competition_season_settings()`. `validate_entry_events()` backs the per-season offered events list.
- The scheduler class is re-added here (same methods as 9.7.1).

Needs:
- [x] As an administrator, I want an empty currency code in locale handled, so that pages and payments do not error. (`Currency_Code_Test::test_resolve`, `Hook_Adapters_Test::test_locale_adapter_falls_back_to_gbp_for_empty_locale_currency`, `Currency_Formatter_Test::test_currency_code_falls_back_to_gbp_for_empty_locale_currency`)
- [ ] As an administrator, I want event config links to go to the correct page (`display_config_page`), so that I can edit the right event.
- [x] As a competition organiser, I want the extra rubber included for playoffs, so that playoff ties are decided properly. (9.7.3 final-even decider: `Fixture_Service_Test::test_create_fixture_increments_rubbers_for_championship_final_even_rubbers`; `MPL` leg 2: `test_create_fixture_adds_mpl_decider_only_to_championship_second_leg`)
- [ ] As an administrator, I want a per-season list of events for competitions and tournaments (`validate_entry_events`, `admin/includes/season-edit.php`), so that I choose which are offered without changing event-season membership or affecting fixtures and results.
- [ ] As a developer, I want tidy PHP formatting and admin code under `admin/` with class-based page handlers, so that code is maintainable.

## 9.7.4
Code-level analysis:
- `include/class-competition.php` (new API): `resolve_season_name()`, `get_season_config()`, `resolve_event()`, `get_frontend_events()`, `get_entry_events()`, `is_event_allowed()`.
- `include/class-tournament.php`: constructor now takes an optional object. New `get_competition_object()`, `get_allowlist_event_ids()`, `get_entry_events()`, `get_frontend_events()`, `is_event_allowed()`, `set_entry_events()`, `get_events($name, $allowed_only)`.
- `include/ajax/class-ajax-frontend.php`: `get_valid_target_season()`. `include/shortcodes/class-shortcodes-tournament.php`: `resolve_tournament_event()`. Together they block unoffered events on direct URLs and AJAX tabs.
- Current main (P1.1, re-run 2026-12-19): AJAX tab requests resolve the season with `Application/Competition/Queries/Resolve_Valid_Target_Season` and check the allowlist with `Application/Event/Queries/Event_Allowlist_Guard`, in `Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php` (via `Frontend_Ajax_Controller.php`). The 9.7.4 release lines above describe the historical code; the new classes now serve the AJAX path. Overview event counts are scoped to the selected season in `Competition_Service::get_competition_overview` and `Tournament_Service::get_tournament_overview`. The admin competitions list is the exception (see the re-run section).
- `include/validator/class-validator-entry-form.php`: `withdrawn_team()` for withdrawal hierarchy validation, with inline errors.
- `include/admin/class-admin-tournament.php`: `add_season_to_competition()`. `admin/tournament-edit.php` and `admin/includes/season-edit.php` hold the entry events UI.
- `include/class-match.php`: `chase_match_result()` gets timeout parameters. `class-team.php`: `add_event()`. `class-season.php` constructor and `class-login.php` `redirect_logged_in_user()` added. `class-racketmanager.php`: `calculate_player_ratings()`.
- Dependency bump: Stripe 16.6.0 in `composer.json`/`composer.lock`, and PHP 8.4 compatibility (nullable typed params).

Needs:
- [ ] As a visitor/player, I want only events currently offered for a season shown on competition, tournament and club pages (`get_frontend_events`), so that I am not confused by unoffered or obsolete events.
- [ ] As a site owner, I want direct query parameters and URLs for unoffered events blocked (`is_event_allowed`, `resolve_tournament_event`), so that hidden events cannot be reached.
- [x] As a visitor, I want AJAX tab navigation filtered by season and tournament allowlists (`get_valid_target_season`), with shortcode injection protection, so that navigation is consistent and secure.
- [ ] As a club secretary, I want team withdrawal hierarchy validated on league entry forms with inline errors (`Validator_Entry_Form::withdrawn_team`), so that I can fix invalid withdrawals before submitting.
- [x] As an organiser, I want event-specific match day court capacity enforced without multi-division counter resets, so that courts are fairly distributed. (`Competition_Entry_Service_Test::test_court_capacity_across_multiple_events_on_same_matchday_and_time_exceeding_capacity_is_rejected`, `test_weekend_free_weekday_slots_are_counted_across_same_type_events`; `Competition_Entry_Input_Validator_Test::test_court_needs_multi_division_and_multi_event_capacity_calculation`)
- [ ] As a site owner, I want Stripe upgraded to 16.6.0, so that payments stay supported and secure.
- [ ] As a site owner, I want PHP 8.4 support, so that I can run a current PHP version.

## 9.7.5
Code-level analysis:
- `functions.php` (+14): null-safe `seo_url()` / `un_seo_url()`.
- `include/class-match.php` (+18): skip notifications when a team is a bye. `include/class-championship.php`: related bye handling.
- `include/shortcodes/class-shortcodes-email.php`: null-safe link generation.
- `include/ajax/class-ajax-tournament.php`: contact email validation uses the custom field name.
- `templates/team-details.php`: syntax fix in the format comparison.

Needs:
- [ ] As a team captain, I want no match notification emails when the match involves a bye, so that I only get relevant emails.
- [ ] As a visitor, I want null strings handled in `seo_url`/`un_seo_url`, so that pages do not fail.
- [ ] As a club manager, I want team details format comparison to work, so that the page has no syntax error.
- [ ] As a tournament entrant, I want contact email validation to use the custom field name, so that errors point to the correct field.
- [ ] As a recipient of emails, I want shortcode link generation to be null-safe, so that emails render without errors.

## 9.7.6
Code-level analysis:
- `include/class-championship.php` (about 38 lines) and `include/class-match.php`: next-round team placeholders (for example "Winner of ...") are kept while the feeder match is pending. They are replaced only once the result is known.
- `include/admin/class-admin-championship.php`: matching call adjustments.

Needs:
- [ ] As a tournament player, I want next-round team placeholders kept while the opponent match is pending, so that the draw shows correctly until results are known.

## 9.7.7
Code-level analysis:
- `include/admin/class-admin-competition-scheduler.php` (about 520 lines changed): the "division" concept is renamed to "league". Constructor now takes `$teams_per_league`, and `build_competition_schedule($leagues)`, `map_physical_courts($all_leagues)` and `rank_leagues()` replace the division versions. New public static `format_conflict_item()` and `format_duplicate_alert_item()` for admin output.
- `include/admin/class-admin-league.php`: resources and bye handling passed per league. On main, check for either naming.

Needs:
- [x] As a competition organiser, I want scheduler resources and bye handling scoped by league, so that one league's settings do not affect another's. (`Competition_Scheduler_Test::test_underpopulated_leagues_bye_matching_and_league_scoped_equity`, `test_bye_replacement_uses_an_available_court_when_another_league_occupies_the_bye_teams_court`, `test_scheduler_instance_can_be_reused_without_leaking_resource_state`)

## 9.7.8
Code-level analysis:
- `admin/tournament/entries.php` (+45): separate lists/totals for unpaid and refund-due entries.
- `include/class-tournament.php` and `class-admin-tournament.php`: supporting queries/flags.

Needs:
- [ ] As a tournament administrator, I want unpaid and refund-due entries handled separately, so that I collect or refund the right amounts.

## 9.7.9
Code-level analysis:
- `include/class-tournament.php` (+269): `get_player_partners()`, `notify_entry_pending()`, `notify_entry_unpaid()`.
- `include/class-racketmanager.php`: `notify_tournament_entry_pending()` and `notify_tournament_entry_unpaid()` (scheduled/triggered senders).
- `include/ajax/class-ajax-admin.php`: `notify_tournament_entries_pending()` and `notify_tournament_entries_unpaid()` handlers, wired in `admin/js/ajax.js` and `admin/show-tournament.php` / `admin/tournament/overview.php`.
- New templates: `templates/email/tournament-entry-pending.php` and `tournament-entry-pending-partner.php`.
- `admin/tournament/player-list.php` simplified (player links). `admin/tournament/entries.php` counts active entries only.

Needs:
- [ ] As a tournament administrator, I want only active entries counted, so that withdrawn entries do not inflate totals.
- [ ] As a visitor, I want simplified player links in the tournament player list, so that links render reliably.
- [ ] As a tournament entrant, I want notifications for pending and unpaid entries (and my partner notified of pending), so that I know to complete or pay.

## 9.7.10
Code-level analysis:
- `include/class-tournament.php`: `set_tournament_entry()` changed so pending entries can be confirmed after close.
- `include/class-tournament-entry.php` (+11) and `include/ajax/class-ajax-tournament.php` (+19): matching state and AJAX confirmation path. `templates/entry/entry-tournament.php` shows the confirm control after close.

Needs:
- [ ] As a tournament entrant/administrator, I want pending entries to be confirmable after close, so that late payments or approvals are not lost.

## 9.7.11
Code-level analysis:
- `include/class-invoice.php` (+91): `send_payment_receipt()`.
- `include/class-stripe-settings.php`: `update_payment($payment_ref, $status = 'paid')` triggers the receipt.
- `include/class-tournament.php`: `get_player_events()`. New template `templates/email/tournament-payment-receipt.php`.

Needs:
- [ ] As a tournament entrant, I want a payment receipt email, so that I have proof of payment.

## 9.7.12
Code-level analysis:
- `include/ajax/class-ajax-tournament.php` (+25): allows confirming after the withdrawal close date.
- `templates/entry/entry-tournament.php` and `templates/includes/tournament-header.php`: UI states for the post-close period. `class-validator-entry-form.php` tweak.

Needs:
- [ ] As a tournament entrant, I want entries to be confirmable after withdrawal close, so that I can complete a valid entry.

## 9.7.13
Code-level analysis:
- `include/ajax/class-ajax-tournament.php` and `include/class-tournament.php`: post-close guards preserving existing entries and doubles partners and preventing team creation/deletion. The v9.7.12..v9.7.13 diff has no invoice, checkout, payment or refund changes; those flows require separate verification.

Needs:
- [ ] As a tournament organiser, I want entry changes blocked after closing, so that the draw is not disturbed.
- [x] As a tournament entrant, I want a reliable payment checkout and withdrawal process, so that I am charged or refunded correctly. (Base withdrawal fixed in Step 4: `Competition_Entry_Service::confirm_tournament_withdrawal` runs inside `Transaction_Manager_Interface`, throws `Tournament_Withdrawal_Failed_Exception` on a failed entry, team, partner reconciliation or refund-invoice save so nothing is half-applied, defers entry and partner domain events until after successful transaction commit, creates the refund invoice before deleting other open invoices (excluding it), and `Tournament_Ajax_Adapter` returns 500 error responses without leaking infrastructure details. Tests: `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_*`, `Finance_Service_Test::test_cancel_player_invoices_keeps_replacement_and_never_deletes_another_billable`, `Tournament_Ajax_Adapter_Test::test_confirm_withdrawal_*`. In-flight checkout: `Finance_Service::cancel_player_invoices_after_cancelling_intents` calls `Payment_Gateway_Interface::cancel_payment_intent` for every open invoice carrying a `payment_reference` before the invoice is deleted. It is used whenever invoices are replaced: tournament withdrawal (player and removed doubles partner, including the partner-replacement branch that keeps a remaining event) and entry re-submission (player and partner reconcile). The shared `cancel_player_invoices_by_tournament` is no longer used on those replacement paths. A pending intent is cancelled, so no late charge can arrive. If the intent has already succeeded or is processing, or the gateway fails, `Tournament_Withdrawal_Failed_Exception` rolls the withdrawal back and the entrant is asked to retry; the webhook then records the payment on the still-open invoice and the retry raises the refund invoice for the paid amount. Tests: `Finance_Service_Test::test_withdrawal_*` (cancelled, no reference, succeeded, processing, gateway failure), `Finance_Service_Test::test_withdrawal_aborts_without_deleting_when_later_invoice_intent_succeeded` / `test_withdrawal_never_touches_gateway_for_excluded_refund_invoice`, `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_propagates_in_flight_payment_failure_without_events_or_email`, `Stripe_Payment_Gateway_Test::test_cancel_payment_intent_*` (pending, succeeded, processing, canceled, lookup/cancel SDK failure, missing key), `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_aborts_without_events_when_partner_in_flight_payment_cannot_be_cancelled` (partner, no remaining events), `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_cancels_partner_invoices_excluding_replacement_when_partner_keeps_event` / `test_confirm_tournament_withdrawal_aborts_without_events_or_email_when_partner_replacement_in_flight_payment_cannot_be_cancelled` (partner replacement with remaining event), `Competition_Entry_Service_Test::test_tournament_entry_withdraws_permitted_visible_event_when_explicitly_deselected` / `test_tournament_entry_resubmission_aborts_without_new_invoice_when_in_flight_payment_succeeded` (re-submission), `Update_Payment_Handler_Test`. Entry re-submission (`tournament_entry_valid`) is atomic: league-team withdrawals, deletes and saves, partner reconcile, fee update and invoice replacement all run in one `transactions->run()`; entry and partner events are collected inside and dispatched only after commit, so an aborted cancel returns a 500 with no events and no confirmation email. Tests: `Competition_Entry_Service_Test::test_tournament_entry_resubmission_writes_league_teams_inside_transaction_and_defers_events_on_abort` (transaction spy, positive inside-save count) and `test_tournament_entry_partner_swap_aborts_without_events_or_email_when_intent_safe_cancel_fails` (partner and player cancel failure). Limitations: a succeeded payment is not auto-refunded within the same request; the entrant must retry withdrawal. If a payment succeeded but its Stripe webhook is never delivered, every withdrawal attempt and every entry edit that replaces invoices aborts with a payment-in-progress error; recovery is manual: an admin replays the `payment_intent.succeeded` webhook (or marks the invoice paid), after which withdrawal proceeds.)

## 9.7.14
Code-level analysis:
- `include/class-league-team.php` (+230): `is_fixture_played()`, `get_team_fixtures()`, `has_played_fixtures()` (static), `abort_swap()` and `swap_team()`. They swap a team only when no fixtures have been played.
- `include/class-tournament.php`: `swap_doubles_partner()` and admin change-of-entry before withdrawal close. `class-ajax-tournament.php` handles the admin flow.
- `js/stripe-checkout.js` rewritten (+255): `getStripe()`, `async initialize(btn)`, `createPaymentBlock(clientSecret, btn)`. `templates/entry/tournament-payment.php` and `entry-tournament.php` updated.

Needs:
- [x] As a tournament administrator, I want to change entries before withdrawal close, so that I can correct entries on a player's behalf. (`Competition_Entry_Service_Test::test_tournament_entry_allows_admin_new_entry_after_close_before_withdrawal_deadline`, `test_tournament_entry_rejects_new_entry_outside_admin_window`, `test_tournament_entry_partner_switch_deletes_old_league_team_and_creates_new_team`, `test_tournament_entry_admin_partner_swap_reconciles_removed_partner`)
- [x] As an administrator, I want a team swap refused once fixtures have been played (`has_played_fixtures`, `swap_team`), so that results stay consistent. (Domain rule `Played_Fixtures_Policy` / `Fixture::has_been_played()`; `Competition_Entry_Service` rechecks under `Team_Fixture_Lock_Interface::lock_team_fixtures()` (`SELECT ... FOR UPDATE`) inside the transaction, failing closed with a 409, and repoints unplayed fixtures. It reuses the existing tournament-entry AJAX/Application route rather than a new one. Tests: `Played_Fixtures_Policy_Test`, `Fixture_Repository_Lock_Test`, `Competition_Entry_Service_Test::test_tournament_entry_rejects_admin_partner_change_when_fixtures_have_been_played`, `test_tournament_entry_allows_admin_partner_change_after_close_when_no_fixtures_played`, `test_tournament_entry_partner_change_aborts_when_fixture_played_after_pre_validation`, `test_tournament_entry_partner_swap_repoints_unplayed_home_and_away_fixtures`, `test_tournament_entry_partner_swap_fails_closed_when_fixture_lock_fails` (asserts 409 and the "Unable to verify team fixtures" message), `test_tournament_entry_partner_swap_rolls_back_without_save_or_event_when_fixture_update_fails` (asserts 409, the "Unable to update fixtures" message, no league-team save and no partner-removed event))
- [x] As a tournament entrant, I want a robust Stripe checkout (`stripe-checkout.js`), so that payment works reliably. (`src/js/features/payments/payment-checkout.js` `getStripe`/`initialize`/`createPaymentBlock`; Jest `stripe-hardening.test.js`: `createPaymentBlock propagates mount failure`, `second click succeeds after a mount failure`, `click retries getStripe after late Stripe.js load and mounts the block`, `click shows an error when Stripe.js is still unavailable`, `empty client secret shows error and re-shows the button`, `rejected confirmPayment resets loading state`; `payment-checkout.test.js`: `handles checkout start failure gracefully and re-shows checkout button`, `clicking checkout button starts payment and mounts Stripe element`; `payment-complete.test.js`: `shows an error after bounded retries when Stripe.js never loads`, `renders markup in the status as literal text, never as elements`; PHP `Presentation_Modernization_Templates_Test::test_tournament_payment_enqueues_stripe_js_in_footer_only_on_pay_and_complete_routes` and `Tournament_Payment_Presenter_Test::test_present_payment_page_maps_scalar_fields_for_checkout`)

## Unreleased on 9.7.0 (after v9.7.14)
Code-level analysis:
- `include/class-invoice.php` (+136): `set_status($status, $force)`, `cancel($reason)`, `send_cancellation()`.
- `include/admin/class-admin-finances.php`: `apply_invoice_status($invoice, $status, $reason)`. UI in `admin/finances/invoice.php` and `invoices.php`, with `templates/club/invoices.php` updated.
- `include/class-charge.php`: `has_cancelled_invoice($type, $id)`. `include/class-tournament.php` (+276): `has_cancelled_player_invoice()`, `get_team_partner_id()`, `reconcile_partner_financials()`, `notify_partner_removal()`.
- Supporting: `class-stripe-settings.php`, `class-player.php`, `class-racketmanager.php`, `shortcodes/class-shortcodes.php`.

Needs:
- [x] As a tournament player, I want my partner notified when I am removed (`notify_partner_removal`), with fees reconciled (`reconcile_partner_financials`), so that they know and are not wrongly charged. (`Tournament_Partner_Removed_Listener_Test`, `Send_Tournament_Partner_Removed_Email_Handler_Test`, `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_refunds_removed_partner_and_preserves_remaining_events`, `::test_confirm_tournament_withdrawal_does_not_rebill_partner_whose_prior_invoice_is_cancelled`, `::test_tournament_entry_admin_partner_swap_reconciles_removed_partner`)
- [x] As a tournament administrator, I want invoice cancellation handled with notifications (`Invoice::cancel`, `send_cancellation`), so that cancelled entries have consistent invoices and users are informed. (`Invoice_Cancellation_Test`, `Cancel_Invoice_Handler_Test`, `Invoice_Cancelled_Notification_Test`)
- [x] As a finance administrator, I want to set invoice status with a reason (`apply_invoice_status`), so that changes are auditable. (`Cancel_Invoice_Handler_Test` incl. `Set_Invoice_Status_Handler`, `Invoice_Cancellation_Test`, `Invoice_Presenter_Test`, `Finance_Invoice_Action_Dispatcher` tests)

## Use against main
1. For each unchecked item, run `git grep` for the listed methods/files on main, and `git diff v9.7.(N-1)..v9.7.N -- <file>` for the full release change to port.
2. Mark `[x]` if present; otherwise record the gap here and raise a follow-up task.
3. Account for refactors: 9.7.3 moved `templates/admin/*` to `admin/*`, and 9.7.7 renamed scheduler "division" to "league".

## Re-run against main (2026-12-19, scope: up to and including 9.7.13)
Method: static search of `src/php` at `01abb02`. Needs of 9.7.14 and "Unreleased" are out of scope for this run.

### Findings
- Stripe (9.7.4): The `composer.json` constraint has been raised to `^16.6.0` in the worktree, but `composer.lock` remains out of date; refresh the lock file before closing P1.2.
- Partner removal and payment receipt notifications are present (`Tournament_Partner_Removed_Listener`, `Send_Tournament_Partner_Removed_Email_Handler`).
- Unpaid and pending entry emails are present (`Send_Tournament_Unpaid_Entry_Email_Handler` and the pending handler). Unpaid/refund lists exist in `Tournament_Overview_Page_View_Model` (9.7.8).
- Close/withdrawal-close checks exist in `Tournament_Entry_Input_Validator`, `Tournament_Entry_Access` and `Tournament` (9.7.10, 9.7.12, 9.7.13 likely met; confirm with a test).

### Completed in this run
P1
1. ✅ DONE (P1.1, checklist 9.7.4 AJAX tab navigation item now `[x]`): AJAX tab navigation filtered by season and allowlist (`get_valid_target_season`, 9.7.4). Added `Resolve_Valid_Target_Season`; AJAX tab handlers (`Frontend_Ajax_Adapter` via `Frontend_Ajax_Controller`) check the nonce, resolve the season and reject events not on the allowlist (`Event_Allowlist_Guard`). Overview event counts (`Competition_Service::get_competition_overview`, `Tournament_Service::get_tournament_overview`) now count only allowed events for the selected season; a tournament with no competition, no season or a missing competition shows 0. Tests added; full PHPUnit, PHPStan and PHPCS clean, no baseline changes. Open caveat (not a P1.1 gap): the admin competitions list "Events" column (`Competition_Summary_DTO`) still counts across all seasons because it has no selected season.

### Still missing or unconfirmed (9.7.0 to 9.7.13 only)
P1
2. `composer.json` Stripe constraint should be `^16.6.0` (9.7.4).

P2
3. ✅ VERIFIED MET (Step 1, 9.7.4 capacity): league entry validation, not fixture scheduling, implements the legacy event-type/day counters in `Competition_Entry_Service::request_league_entry` (`competition_days['teams'][day][event type]`, `weekend_matches` retained across events, `num_rubbers ?: 2`, court totals per week/day/time). `Competition_Entry_Input_Validator::court_needs` checks capacity. Covered by `Competition_Entry_Service_Test::test_court_capacity_across_multiple_events_on_same_matchday_and_time_exceeding_capacity_is_rejected`, `test_court_capacity_across_multiple_events_on_same_matchday_and_time_within_capacity_is_accepted`, `test_weekend_free_weekday_slots_are_counted_across_same_type_events`, and `Competition_Entry_Input_Validator_Test::test_court_needs_multi_division_and_multi_event_capacity_calculation`. No scheduler capacity policy needed.
4. ✅ VERIFIED MET (Step 1, 9.7.1 tie break): `MTB` is in `Set_Type_Rules::rules()` and `Scoring_Type_Lookup::all()`, used by the competition and event settings selects (`templates/admin/competition/include/settings/matches.php`, `templates/admin/event/include/settings/general.php`). `Competition_Action_Dispatcher` and `Event_Action_Dispatcher` sanitise `scoring`; `Competition_Config_Input_Validator::scoring` accepts it; `Competition_Service` stores it in `settings['scoring']`. Covered by `Set_Type_Rules_Test`, `Scoring_Type_Lookup_Test`, `Competition_Config_Input_Validator_Test::test_match_tie_break_scoring_is_accepted_by_competition_settings_validator` and `MTB_Validation_Test`.
5. ✅ VERIFIED MET (Step 1, 9.7.1 mixed/open and team rubbers): `Fixture_Service::create_fixture` → `create_associated_rubbers` → `determine_rubber_type` is the `add_rubbers` equivalent (XT, MT, WT, OT, LD, non-multiples of 3 covered by `Fixture_Service_Test::test_create_fixture_creates_associated_rubbers_for_*`). `Player_Validation_Service::validate_players_involved` and `Player_Selection_Policy::check_eligibility` provide the `players_involved` rules (singles/doubles reuse and playoff selection covered by `Player_Validation_Service_Players_Involved_Test`, `Player_Selection_Policy_Test`). Open/mixed M and F eligibility covered by `Event_Eligibility_Policy_Test::test_mixed_and_open_gender_events_accept_either_gender`; gender `X` rejection is pre-existing and outside this legacy need.
6. ✅ VERIFIED MET (Step 1, 9.7.7 league resource/bye scope): `Competition_Scheduler` handles per-league team identity, resource equity, bye matching and collisions. `Competition_Scheduler_Test::test_underpopulated_leagues_bye_matching_and_league_scoped_equity`, `test_scheduler_instance_can_be_reused_without_leaking_resource_state`, `test_bye_replacement_uses_an_available_court_when_another_league_occupies_the_bye_teams_court`, `test_bye_replacement_does_not_make_a_team_host_twice_when_its_other_league_resource_is_free`, `test_shared_court_team_with_same_id_in_two_leagues_is_seeded_on_complementary_weeks_deterministically`, `test_duplicate_team_id_within_same_league_rejected_with_alert`. `templates/admin/league/show-schedule.php` renders conflicts and duplicate alerts with escaping. DTO "division" naming and inline template formatting are presentation details, not resource-scope gaps; no duplicate scheduler work needed.
7. ✅ VERIFIED MET (Step 1, 9.7.3 playoff extra rubber): commit `eb5203e` added the even-count championship-final decider, implemented by `Championship_Tie_Policy::requires_final_decider_rubber` in `Fixture_Service::calculate_max_rubbers`; `Fixture_Service_Test::test_create_fixture_increments_rubbers_for_championship_final_even_rubbers` and `test_create_fixture_does_not_increment_rubbers_for_non_final_or_odd_rubbers` test fixture creation and negatives. The earlier `MPL` second-leg branch is wired and now covered by `test_create_fixture_adds_mpl_decider_only_to_championship_second_leg`.
8. FIXED (Step 4, 9.7.13 payment/withdrawal: atomic withdrawal plus in-flight intent cancellation on withdrawal and entry re-submission, see 9.7.13 section). Original note: v9.7.12..v9.7.13 only adds post-close entry/team/partner guards, **not** invoice, payment, checkout or refund logic. Main's post-close preservation and rejection are covered by `Competition_Entry_Service_Test::test_tournament_entry_rebuilds_existing_events_and_partner_when_post_close_form_posts_none`, `test_tournament_entry_keeps_existing_partner_when_post_close_form_omits_partner`, and `test_tournament_entry_rejects_non_admin_partner_change_after_close`. Withdrawal invoice cancellation/refund is exercised by `Competition_Entry_Service_Test` withdrawal tests and `Tournament_Entry_Lifecycle_Integration_Test`.

P3 (verify): ✅ all four closed (Steps 1-4 of the P3 re-run). Each item is confirmed by named tests, listed on the checklist lines above.
9. ✅ Carousel defaults to the current date period (9.7.1): the carousel is the mobile championship draw `templates/includes/championship-draw.php`; `Championship_Draw_Carousel_Test::test_carousel_active_round_selection` (4 cases).
10. ✅ Match day below 5 as weekday, numeric captain IDs, empty telephone for admin entries, empty currency code (fixed through the shared `Domain/Shared/Currency_Code`, falling back to GBP).
11. ✅ Singles WTN default, plate entry after a round-one walkover, null original PO (the invoice purchase order, not a draw placeholder). The previous-round player check was a real gap and is fixed in `Admin_Plan_Presenter`.
12. ✅ `contact_teams` pending filter: it was a real gap (main only had all/active). It is fixed with `$pending` in `Tournament_Service::contact_teams`, the `contactTeamPending` button and dispatchers, and `Tournament_Entry_Repository::find_by_tournament( $id, 'pending' )`.

Not a gap for this scope: `swap_team`, `has_cancelled_invoice`, `send_cancellation` and `apply_invoice_status` belong to 9.7.14 and Unreleased.

## Re-run against main (2026-12-22, scope: 9.7.14 and Unreleased on 9.7.0)
Method: Full PHPUnit (10,484 tests, 112,785 assertions) and Jest (940 tests, 85 suites; 5 payments suites) passed. `composer phpstan` (PHPStan level 5) and PHPCS on changed PHP files passed. `npm run lint` had 0 errors and 1 pre-existing `no-console` warning in `src/js/features/tabdata/tab-data.js:119`. All six items are MET.

### Classification
- 9.7.14 admin change of entry before withdrawal close: MET. `Competition_Entry_Service::request_tournament_entry` computes the admin window inline (post-close, `manage_racketmanager`, withdrawal not closed) and runs the doubles partner swap (old league team delete, new team create/reuse, partner reconciliation) in the same flow. Tests: `test_tournament_entry_allows_admin_new_entry_after_close_before_withdrawal_deadline`, `test_tournament_entry_rejects_new_entry_outside_admin_window` (non-admin, admin during withdrawal, after started, complete), `test_tournament_entry_rejects_admin_partner_change_once_withdrawal_closed`, `test_tournament_entry_rejects_admin_partner_change_when_fixtures_have_been_played`, `test_tournament_entry_allows_admin_partner_change_after_close_when_no_fixtures_played`, `test_tournament_entry_partner_switch_deletes_old_league_team_and_creates_new_team`, `test_tournament_entry_partner_switch_reuses_existing_team_for_new_partner`, `test_tournament_entry_partner_switch_failure_does_not_delete_existing_league_team_or_save_new_league_team`, `test_tournament_entry_admin_partner_swap_reconciles_removed_partner`, `test_tournament_entry_partner_swap_aborts_without_events_or_email_when_intent_safe_cancel_fails`.
- 9.7.14 team swap refused once fixtures played: MET. `Played_Fixtures_Policy` (Domain) plus an in-transaction `FOR UPDATE` recheck via `Team_Fixture_Lock_Interface`; lock failure or a played fixture aborts with a 409 and rolls back. Existing tournament-entry AJAX/Application route reused. Tests are named on the checkbox above.
- 9.7.14 robust Stripe checkout: MET (implemented in Step 4). `src/js/features/payments/payment-checkout.js` exports `getStripe` (null on missing key/SDK/constructor throw), `initialize` and `createPaymentBlock`, uses delegated `data-action` listeners with a disposer, and avoids server-HTML injection (`payment-complete.js` uses `textContent` and bounded SDK retry). The named failure/recovery tests and PHP enqueue/presenter tests are listed on the checklist above. Caveat: `createPaymentBlock` failure propagation is tested; `elements()` itself throwing is not separately tested.
- Unreleased partner notified and fees reconciled: MET. Notification: `Tournament_Partner_Removed_Listener_Test`, `Send_Tournament_Partner_Removed_Email_Handler_Test`. Fees: `Competition_Entry_Service_Test::test_confirm_tournament_withdrawal_refunds_removed_partner_and_preserves_remaining_events`, `::test_confirm_tournament_withdrawal_does_not_rebill_partner_whose_prior_invoice_is_cancelled` (closes the former cancelled-invoice gap), `::test_tournament_entry_admin_partner_swap_reconciles_removed_partner`, `::test_confirm_tournament_withdrawal_cancels_partner_invoices_excluding_replacement_when_partner_keeps_event`.
- Unreleased invoice cancellation with notification: MET. `Invoice::cancel(reason, date)` with `Invoice_Cancelled_Event`; `Cancel_Invoice_Handler` cancels the payment intent via `Payment_Gateway_Interface`, saves in a transaction and dispatches after commit; `Send_Invoice_Cancelled_Email_Handler` emails the player. Tests: `Invoice_Cancellation_Test`, `Cancel_Invoice_Handler_Test` (`test_cancels_intent_then_invoice_and_dispatches_after_commit`, `test_refuses_when_payment_succeeded_or_processing`, `test_rejects_paid_invoice_without_calling_gateway`, `test_event_is_not_dispatched_when_save_fails`), `Invoice_Cancelled_Notification_Test`.
- Unreleased invoice status change with reason: MET. `Invoice::change_status(status, reason)` (guarded; stored in `status_reason`, migration 10.0.24) via `Set_Invoice_Status_Handler`, routed by `Finance_Invoice_Action_Dispatcher`. Tests: `Cancel_Invoice_Handler_Test::test_set_status_with_reason_saves_and_cancelled_delegates`, `::test_set_status_rejects_unknown_status_and_blank_reason`, `Invoice_Cancellation_Test`, `Invoice_Presenter_Test`, `Finance_Invoice_Action_Dispatcher_Test`.
