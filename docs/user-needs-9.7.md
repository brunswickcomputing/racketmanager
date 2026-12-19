# User needs: 9.7.x branch (since fork from main at 9071be9)

Source: `readme.txt` changelog, `git log 9071be9..9.7.0`, and `git diff --stat` / function-level diffs between release tags.
Purpose: a checklist to run against `main` to confirm each need is met, and to find gaps.
Status: `[ ]` = not yet verified on main, `[x]` = verified present.
Each release has a "Code-level analysis" block (files, methods, behaviour) and then the needs. Check the code evidence on main, not only the behaviour.

Verify on main with, for example:
- `git grep -n "<method>" main -- include admin`
- `git diff v9.7.N^..v9.7.N -- <file>` to see the exact change to port.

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
- [ ] As an administrator, I want match days numbered below 5 to be treated as weekdays, so that fixtures are scheduled on the correct day type.
- [ ] As a club/team manager, I want correct permissions when withdrawing teams, so that only authorised users can withdraw them.
- [ ] As an administrator, I want captain IDs to be numeric and unnecessary prepare statements removed, so that data is valid and queries are reliable.
- [ ] As a player/administrator, I want abandoned matches scored correctly, so that standings are accurate.
- [ ] As a competition organiser, I want match tie break as a scoring type, so that I can run formats that use it.
- [ ] As an administrator, I want to change a tournament entry on a player's behalf, so that I can correct or complete entries.
- [ ] As an administrator, I want to leave the telephone number empty when completing an entry for a player, so that I can finish entries without all details.
- [ ] As a visitor, I want the carousel to default to the current date period, so that I see relevant matches first.
- [ ] As a visitor/manager, I want only active teams shown, so that withdrawn or inactive teams do not clutter lists.
- [ ] As an administrator, I want to message players with pending entries (`Tournament::contact_teams`), so that I can chase them to complete entry.
- [ ] As an administrator, I want automatic match scheduling (`Admin_Competition_Scheduler`, `schedule_league_matches`), so that fixtures are allocated efficiently across courts and weeks.
- [ ] As a player, I want open gender events supported, so that I can enter events not restricted by gender.
- [ ] As an administrator, I want season passed to event team retrieval, so that teams shown belong to the right season.
- [ ] As an organiser, I want mixed gender teams and team-style events (singles and doubles) handled (`add_rubbers`, `players_involved`), so that these formats work.

## 9.7.2
Code-level analysis:
- Mostly a structural release. About 160 files changed, including new `.github/workflows/*` (ci, ci-release, codeql), `.eslintrc.json` and `.eslintignore`.
- Admin files removed from `admin/` and `functions.php` slimmed (-346): `admin/championship.php`, `admin/event/player-stats.php`, `admin/includes/club.php`, `admin/js/ajax.js`, `functions.php` and others. They are re-added in 9.7.3 under new locations, so a diff of this tag alone looks like deletion.
- Bye, plate, WTN and team-status fixes sit in `include/class-match.php`, `class-championship.php`, `class-player.php` and `class-team.php`.

Needs:
- [ ] As an administrator, I want teams set to the existing team when none is passed, so that entries do not fail or duplicate.
- [ ] As a team captain, I want no notifications when the opponent is a bye, so that I am not sent meaningless emails.
- [ ] As a tournament player, I want the system to check for me in the previous round, so that progression is correct.
- [ ] As an administrator, I want a null original PO (placeholder) handled safely, so that the draw does not error.
- [ ] As a player who got a walkover in round one, I want to enter the plate, so that I still get more matches.
- [ ] As a player, I want Singles WTN shown by default, so that ratings display consistently.
- [ ] As an administrator, I want only confirmed status used for teams, so that unconfirmed teams do not appear in play.

## 9.7.3
Code-level analysis:
- Refactor: templates moved `templates/admin/*` to `admin/*` (for example `championship/final-results.php`, `finals.php`, `preliminary.php`, `club/show-club-players.php`, `competition/include/settings/*.php`). On main, check the new paths rather than the old ones.
- `include/admin/class-admin-championship.php`: `set_championship_matches()`, `handle_championship_admin_page()`, `start_final_rounds()`.
- `include/admin/class-admin-club.php`: `handle_display()`, `display_clubs_page()`, `display_club_page()`, `display_club_players_page()`, `display_teams_page()`, `display_team_page()`.
- `include/admin/class-admin-competition.php`: `display_config_page()`, `get_config_input()`, `handle_config_update()`, `delete_events()`, `display_season_modify_page()`, `get_season_input()`, `validate_entry_events()`, `set_competition_dates()`, `update_competition_season_settings()`. `validate_entry_events()` backs the per-season offered events list.
- The scheduler class is re-added here (same methods as 9.7.1).

Needs:
- [ ] As an administrator, I want an empty currency code in locale handled, so that pages and payments do not error.
- [ ] As an administrator, I want event config links to go to the correct page (`display_config_page`), so that I can edit the right event.
- [ ] As a competition organiser, I want the extra rubber included for playoffs, so that playoff ties are decided properly.
- [ ] As an administrator, I want a per-season list of events for competitions and tournaments (`validate_entry_events`, `admin/includes/season-edit.php`), so that I choose which are offered without changing event-season membership or affecting fixtures and results.
- [ ] As a developer, I want tidy PHP formatting and admin code under `admin/` with class-based page handlers, so that code is maintainable.

## 9.7.4
Code-level analysis:
- `include/class-competition.php` (new API): `resolve_season_name()`, `get_season_config()`, `resolve_event()`, `get_frontend_events()`, `get_entry_events()`, `is_event_allowed()`.
- `include/class-tournament.php`: constructor now takes an optional object. New `get_competition_object()`, `get_allowlist_event_ids()`, `get_entry_events()`, `get_frontend_events()`, `is_event_allowed()`, `set_entry_events()`, `get_events($name, $allowed_only)`.
- `include/ajax/class-ajax-frontend.php`: `get_valid_target_season()`. `include/shortcodes/class-shortcodes-tournament.php`: `resolve_tournament_event()`. Together they block unoffered events on direct URLs and AJAX tabs.
- `include/validator/class-validator-entry-form.php`: `withdrawn_team()` for withdrawal hierarchy validation, with inline errors.
- `include/admin/class-admin-tournament.php`: `add_season_to_competition()`. `admin/tournament-edit.php` and `admin/includes/season-edit.php` hold the entry events UI.
- `include/class-match.php`: `chase_match_result()` gets timeout parameters. `class-team.php`: `add_event()`. `class-season.php` constructor and `class-login.php` `redirect_logged_in_user()` added. `class-racketmanager.php`: `calculate_player_ratings()`.
- Dependency bump: Stripe 16.6.0 in `composer.json`/`composer.lock`, and PHP 8.4 compatibility (nullable typed params).

Needs:
- [ ] As a visitor/player, I want only events currently offered for a season shown on competition, tournament and club pages (`get_frontend_events`), so that I am not confused by unoffered or obsolete events.
- [ ] As a site owner, I want direct query parameters and URLs for unoffered events blocked (`is_event_allowed`, `resolve_tournament_event`), so that hidden events cannot be reached.
- [ ] As a visitor, I want AJAX tab navigation filtered by season and tournament allowlists (`get_valid_target_season`), with shortcode injection protection, so that navigation is consistent and secure.
- [ ] As a club secretary, I want team withdrawal hierarchy validated on league entry forms with inline errors (`Validator_Entry_Form::withdrawn_team`), so that I can fix invalid withdrawals before submitting.
- [ ] As an organiser, I want event-specific match day court capacity enforced without multi-division counter resets, so that courts are fairly distributed.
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
- [ ] As a competition organiser, I want scheduler resources and bye handling scoped by league, so that one league's settings do not affect another's.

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
- `include/ajax/class-ajax-tournament.php` (about 70 lines) and `include/class-tournament.php` (about 57 lines): guards that block entry changes after close, and payment checkout and withdrawal flow fixes (invoice and payment status).

Needs:
- [ ] As a tournament organiser, I want entry changes blocked after closing, so that the draw is not disturbed.
- [ ] As a tournament entrant, I want a reliable payment checkout and withdrawal process, so that I am charged or refunded correctly.

## 9.7.14
Code-level analysis:
- `include/class-league-team.php` (+230): `is_fixture_played()`, `get_team_fixtures()`, `has_played_fixtures()` (static), `abort_swap()` and `swap_team()`. They swap a team only when no fixtures have been played.
- `include/class-tournament.php`: `swap_doubles_partner()` and admin change-of-entry before withdrawal close. `class-ajax-tournament.php` handles the admin flow.
- `js/stripe-checkout.js` rewritten (+255): `getStripe()`, `async initialize(btn)`, `createPaymentBlock(clientSecret, btn)`. `templates/entry/tournament-payment.php` and `entry-tournament.php` updated.

Needs:
- [ ] As a tournament administrator, I want to change entries before withdrawal close, so that I can correct entries on a player's behalf.
- [ ] As an administrator, I want a team swap refused once fixtures have been played (`has_played_fixtures`, `swap_team`), so that results stay consistent.
- [ ] As a tournament entrant, I want a robust Stripe checkout (`stripe-checkout.js`), so that payment works reliably.

## Unreleased on 9.7.0 (after v9.7.14)
Code-level analysis:
- `include/class-invoice.php` (+136): `set_status($status, $force)`, `cancel($reason)`, `send_cancellation()`.
- `include/admin/class-admin-finances.php`: `apply_invoice_status($invoice, $status, $reason)`. UI in `admin/finances/invoice.php` and `invoices.php`, with `templates/club/invoices.php` updated.
- `include/class-charge.php`: `has_cancelled_invoice($type, $id)`. `include/class-tournament.php` (+276): `has_cancelled_player_invoice()`, `get_team_partner_id()`, `reconcile_partner_financials()`, `notify_partner_removal()`.
- Supporting: `class-stripe-settings.php`, `class-player.php`, `class-racketmanager.php`, `shortcodes/class-shortcodes.php`.

Needs:
- [ ] As a tournament player, I want my partner notified when I am removed (`notify_partner_removal`), with fees reconciled (`reconcile_partner_financials`), so that they know and are not wrongly charged.
- [ ] As a tournament administrator, I want invoice cancellation handled with notifications (`Invoice::cancel`, `send_cancellation`), so that cancelled entries have consistent invoices and users are informed.
- [ ] As a finance administrator, I want to set invoice status with a reason (`apply_invoice_status`), so that changes are auditable.

## Use against main
1. For each unchecked item, run `git grep` for the listed methods/files on main, and `git diff v9.7.N^..v9.7.N -- <file>` for the change to port.
2. Mark `[x]` if present; otherwise record the gap here and raise a follow-up task.
3. Account for refactors: 9.7.3 moved `templates/admin/*` to `admin/*`, and 9.7.7 renamed scheduler "division" to "league".
4. Add new needs under a new release heading as the branch grows.
