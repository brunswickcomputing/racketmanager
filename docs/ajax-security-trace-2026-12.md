# RacketManager AJAX Security Trace (2026-12)

This document provides a comprehensive security trace of all 60 AJAX actions in RacketManager, satisfying **P1-1 / INF-1** of `docs/ddd-architecture-audit-2026-12-09.md`.

Every single action in this document has been extracted directly from its authoritative `register*()` call site in the codebase, mapped to its controller and adapter callbacks, and verified against the actual adapter/validator nonce, capability, and ownership checks with exact file and line provenance.

This serves as the specification for the policy-driven `Ajax_Registry` and runtime `Ajax_Request_Guard` (Steps 5 and 6).

---

## 1. Authoritative Inventory Summary

All 60 AJAX actions are registered under the `racketmanager_` prefix (hooked into WordPress as `wp_ajax_racketmanager_{action}` and conditionally `wp_ajax_nopriv_racketmanager_{action}`):

| Group | Count | Authoritative Registration Call Site | Controller Class | Adapter Class |
|---|---|---|---|---|
| **Fixture** | 14 | `Component_Coordinator.php:109-122` | `Fixture_Ajax_Controller` | `Fixture_Ajax_Adapter` |
| **Account** | 8 | `Account_Ajax_Controller.php:25-32` | `Account_Ajax_Controller` | `Account_Ajax_Adapter` |
| **Club** | 5 | `Club_Ajax_Controller.php:25-29` | `Club_Ajax_Controller` | `Club_Ajax_Adapter` |
| **Finance** | 2 | `Finance_Ajax_Controller.php:38-39` | `Finance_Ajax_Controller` | `Finance_Ajax_Adapter` |
| **Frontend** | 12 | `Frontend_Ajax_Controller.php:19-31` | `Frontend_Ajax_Controller` | `Frontend_Ajax_Adapter` |
| **Tournament** | 6 | `Tournament_Ajax_Controller.php:29-34` | `Tournament_Ajax_Controller` | `Tournament_Ajax_Adapter` |
| **Admin** | 13 | `Admin_Ajax_Controller.php:17-29` (wired via `Admin.php:149`) | `Admin_Ajax_Controller` | `Admin_Ajax_Adapter` |
| **Total** | **60** | | | |

---

## 2. Complete 60-Action Security Matrix

### Conventions & Definitions:
- **Registration Helper**:
  - `register($action, $cb, $public = false)`: registers for logged-in users; if `$public = true`, also registers `nopriv_`.
  - `register_with_unauthenticated($action, $cb, $unauth_cb)`: registers `$cb` for logged-in users, and `$unauth_cb` for `nopriv_` (typically returns a 401 error response, unless wired to a real public handler like `login`).
  - `register_unauthenticated($action, $cb)`: registers `$cb` strictly for `nopriv_` (unauthenticated guests).
- **Nonce Fields**:
  - `security`: standard field used by default across scripts and general AJAX requests (resolving to `ajax-nonce`).
  - `racketmanager_nonce`: field rendered in form markup by `wp_nonce_field($action, 'racketmanager_nonce')`.
- **Failure Format & Intentional HTTP 403 Standardization**:
  - **Standardized Guard Formats**: Every centralized guard rejection enforces HTTP **403** (Forbidden) per functional requirements:
    - `JSON` (`Ajax_Failure_Format::JSON`): sends JSON error payload via `Json_Response_Factory_Interface` with status 403 and halts execution with `wp_die()`.
    - `MODAL` (`Ajax_Failure_Format::MODAL`): sends rendered modal HTML alert (`Public_Api::show_alert(..., 'modal')`) with status 403 and halts execution with `wp_die()`.
  - **Standardization from Fragmented Legacy Responses**: In current adapters, security failures return varied response types:
    - Standard JSON 403 (e.g. `delete_messages`)
    - JSON 500 with positional array or string body (e.g. `reset_password`, `add_favourite`)
    - Modal HTML alert with status 403 (e.g. `team_partner`, `show_club_role_modal`)
    - Non-modal HTML alert (`show_alert(..., 'danger')`) with HTTP status **200** (e.g. `search_players`, `show_team_order_players`, `get_event_team_match_dropdown`)
    - Plain text error message with HTTP status **200** (e.g. `tab_data`, `tournament_withdrawal`)
  - The runtime guard intentionally standardizes all security failures to HTTP 403 (JSON or MODAL), leaving successful responses completely unchanged. Actions with legacy status or body differences are annotated below and flagged for JavaScript error-handling compatibility verification in Step 6.
- **Tightened Capabilities**:
  - `Ajax_Capability::LOGGED_IN` (`read`): standard capability for authenticated frontend members.
  - `Ajax_Capability::PUBLIC` (`__public__`): allowed only on public/unauthenticated actions (requires valid nonce; skips capability check).
  - Admin capabilities (`edit_leagues`, `edit_matches`, `racketmanager_settings`): required for administrative operations (`manage_racketmanager` always passes as a super-capability).

| # | Hook Name | Registration Helper | Callback (Controller &rarr; Adapter) | Nonce Field | Nonce Action | Standardized Guard Failure Format | Current Adapter Capability Check | Tightened Policy Capability | Ownership / Authorization Check, Legacy Failure Response & File:Line Provenance |
|---|---|---|---|---|---|---|---|---|---|
| **Fixture (14)** | | | | | | | | | |
| 1 | `match_card` | `register(..., true)` | `print_match_card` &rarr; `Fixture_Ajax_Adapter::print_match_card` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | None found / unverified (`Fixture_Ajax_Adapter.php:87-124`: public read-only match scorecard; legacy failure is JSON 403). |
| 2 | `match_rubber_status` | `register_with_unauthenticated` | `rubber_status_options` &rarr; `Fixture_Ajax_Adapter::match_rubber_status_options` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Fixture_Ajax_Adapter.php:221-252`: queries rubber/fixture details for modal; legacy failure is MODAL 403). |
| 3 | `set_rubber_status` | `register_with_unauthenticated` | `set_rubber_status` &rarr; `Fixture_Ajax_Adapter::set_rubber_status` | `racketmanager_nonce` | `match-rubber-status` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:341-343, 695-733`: delegates to `handle_status_update`; legacy failure is JSON 403). |
| 4 | `match_status` | `register_with_unauthenticated` | `fixture_status_options` &rarr; `Fixture_Ajax_Adapter::fixture_status_options` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Fixture_Ajax_Adapter.php:184-211`: queries fixture status options for modal; legacy failure is JSON 403). |
| 5 | `set_fixture_status` | `register_with_unauthenticated` | `set_fixture_status` &rarr; `Fixture_Ajax_Adapter::set_fixture_status` | `racketmanager_nonce` | `match-status` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:263-265, 695-733`: delegates to `handle_status_update`; legacy failure is JSON 403). |
| 6 | `set_match_status` | `register_with_unauthenticated` | `set_fixture_status` &rarr; `Fixture_Ajax_Adapter::set_fixture_status` | `racketmanager_nonce` | `match-status` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:263-265`: alias of `set_fixture_status`; legacy failure is JSON 403). |
| 7 | `match_option` | `register_with_unauthenticated` | `show_fixture_option` &rarr; `Fixture_Ajax_Adapter::show_fixture_option` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Fixture_Ajax_Adapter.php:276-332`: renders fixture option modal; legacy failure is MODAL 403). |
| 8 | `set_fixture_date` | `register_with_unauthenticated` | `set_fixture_date` &rarr; `Fixture_Ajax_Adapter::set_fixture_date` | `racketmanager_nonce` | `match-option` | MODAL | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:355-429`: delegates to `Fixture_Maintenance_Service`; legacy failure is MODAL 403). |
| 9 | `set_match_date` | `register_with_unauthenticated` | `set_fixture_date` &rarr; `Fixture_Ajax_Adapter::set_fixture_date` | `racketmanager_nonce` | `match-option` | MODAL | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:355-429`: alias of `set_fixture_date`; legacy failure is MODAL 403). |
| 10 | `switch_home_away` | `register_with_unauthenticated` | `switch_home_away` &rarr; `Fixture_Ajax_Adapter::switch_home_away` | `racketmanager_nonce` | `match-option` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:439-497`: delegates to `Fixture_Maintenance_Service`; legacy failure is JSON 403). |
| 11 | `reset_fixture_result` | `register_with_unauthenticated` | `reset_fixture_result` &rarr; `Fixture_Ajax_Adapter::reset_fixture_result` | `racketmanager_nonce` | `match-option` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:507-560`: delegates to `Fixture_Result_Manager`; legacy failure is JSON 403). |
| 12 | `update_fixture_header` | `register` (logged-in only) | `update_fixture_header` &rarr; `Fixture_Ajax_Adapter::update_fixture_header` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:570-606`: updates fixture header date/time/venue; legacy failure is JSON 403). |
| 13 | `update_match` | `register_with_unauthenticated` | `update_fixture_result` &rarr; `Fixture_Ajax_Adapter::update_fixture_result` | `racketmanager_nonce` | `scores-match` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:133-175`: updates match scores; legacy failure is JSON 403). |
| 14 | `update_rubbers` | `register_with_unauthenticated` | `update_team_match` &rarr; `Fixture_Ajax_Adapter::update_team_match` | `racketmanager_nonce` | `rubbers-match` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Fixture_Ajax_Adapter.php:616-685`: updates rubber details and scores; legacy failure is JSON 403). |
| **Account (8)** | | | | | | | | | |
| 15 | `add_favourite` | `register` (logged-in only) | `add_favourite` &rarr; `Account_Ajax_Adapter::add_favourite` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | **Verified ownership**: Scoped strictly to current user via `$userid = get_current_user_id()` (`Account_Ajax_Adapter.php:132-146`). *Legacy failure returns JSON with HTTP status 500 and string body (`:129`); standardized to JSON 403.* |
| 16 | `get_message` | `register_with_unauthenticated` | `get_user_message` &rarr; `Account_Ajax_Adapter::get_user_message` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Account_Ajax_Adapter.php:167-172`: queries message by `message_id` without checking ownership; legacy failure is JSON 403). |
| 17 | `delete_message` | `register_with_unauthenticated` | `delete_message` &rarr; `Account_Ajax_Adapter::delete_message` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Account_Ajax_Adapter.php:189-199`: deletes message by `message_id` without checking ownership; legacy failure is JSON 403). |
| 18 | `delete_messages` | `register` (logged-in only) | `delete_messages` &rarr; `Account_Ajax_Adapter::delete_messages` | `racketmanager_nonce` | `racketmanager_delete-messages` | JSON | None | `LOGGED_IN` | **Verified ownership**: Scoped strictly to current user via `$userid = get_current_user_id()` and `delete_by_user_and_type()` (`Account_Ajax_Adapter.php:222-254`; legacy failure is JSON 403). |
| 19 | `deletes_message` | `register_unauthenticated` | `logged_out` &rarr; `Account_Ajax_Adapter::logged_out` | `racketmanager_nonce` | `racketmanager_delete-messages` | JSON | None | `PUBLIC` | N/A: Legacy rejector; guard runs and standardizes legacy 401 to 403. No client JS sends `racketmanager_deletes_message`. |
| 20 | `reset_password` | `register_unauthenticated` | `reset_password` &rarr; `Account_Ajax_Adapter::reset_password` | `racketmanager_nonce` | `reset_password` | JSON | None | `PUBLIC` | N/A: Public password reset request endpoint (`Account_Ajax_Adapter.php:281-318`). Nonce generated in `templates/forms/login-page.php:86` and submitted by `reset-password.js:91-92`. *Legacy failure returns JSON with HTTP status 500 and positional array body (`:284-290`); standardized to JSON 403.* |
| 21 | `login` | `register_unauthenticated` | `login` &rarr; `Account_Ajax_Adapter::login` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public login authentication endpoint via `wp_signon` (`Account_Ajax_Adapter.php:77-113`; legacy failure is JSON 403). |
| 22 | `update_account` | `register_with_unauthenticated` | `update_account` &rarr; `Account_Ajax_Adapter::update_account` (unauth &rarr; `login`) | `racketmanager_nonce` | `member_account` | JSON | None | `LOGGED_IN` (auth) / `PUBLIC` (unauth) | **Verified ownership**: Scoped strictly to current user via `wp_get_current_user()->ID` (`Account_Ajax_Adapter.php:333-335`). NOTE: Unauthenticated companion is `login` (real `wp_signon` handler), NOT a 401 rejector; requires separate nopriv policy in Step 5/6 (`security`, `ajax-nonce`, `PUBLIC`; see §3.3). |
| **Club (5)** | | | | | | | | | |
| 23 | `update_club` | `register_with_unauthenticated` | `update_club` &rarr; `Club_Ajax_Adapter::update_club` | `racketmanager_nonce` | `club-update` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Club_Ajax_Adapter.php:130-152`: updates club data via `club_service`; legacy failure is JSON 403). |
| 24 | `club_player_request` | `register_with_unauthenticated` | `club_player_request` &rarr; `Club_Ajax_Adapter::club_player_request` | `racketmanager_nonce` | `club-player-request` | JSON | None | `LOGGED_IN` | **Verified ownership**: Scoped strictly to current user via `wp_get_current_user()->ID` passed as `$user_id` (`Club_Ajax_Adapter.php:184`; legacy failure is JSON 403). |
| 25 | `club_players_remove` | `register_with_unauthenticated` | `club_player_remove` &rarr; `Club_Ajax_Adapter::club_player_remove` | `racketmanager_nonce` | `club-player-remove` | JSON | None | `LOGGED_IN` | **Verified ownership**: Scoped strictly to current user via `wp_get_current_user()->ID` passed to parser and registration removal (`Club_Ajax_Adapter.php:231-234`; legacy failure is JSON 403). |
| 26 | `club_role_modal` | `register_with_unauthenticated` | `show_club_role_modal` &rarr; `Club_Ajax_Adapter::show_club_role_modal` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Club_Ajax_Adapter.php:254-271`: renders club role modal template; legacy failure is MODAL 403). |
| 27 | `set_club_role` | `register_with_unauthenticated` | `set_club_role` &rarr; `Club_Ajax_Adapter::set_club_role` | `racketmanager_nonce` | `racketmanager_club-role-update` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Club_Ajax_Adapter.php:281-328`: reassigns role / updates contact; legacy failure is JSON 403). |
| **Finance (2)** | | | | | | | | | |
| 28 | `purchase_order_modal` | `register_with_unauthenticated` | `show_purchase_order_modal` &rarr; `Finance_Ajax_Adapter::show_purchase_order_modal` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Finance_Ajax_Adapter.php:87-88`, `Get_Purchase_Order_Handler.php:30-46`: queries invoice without ownership check; legacy failure is MODAL 403). |
| 29 | `set_purchase_order` | `register_with_unauthenticated` | `set_purchase_order` &rarr; `Finance_Ajax_Adapter::set_purchase_order` | `racketmanager_nonce` | `purchase-order-update` | JSON | None | `LOGGED_IN` | None found / unverified (`Finance_Ajax_Adapter.php:120-134`, `Set_Purchase_Order_Handler.php:32-37`: sets invoice purchase order without ownership check; legacy failure is JSON 403). |
| **Frontend (12)** | | | | | | | | | |
| 30 | `update_team` | `register_with_unauthenticated` | `update_team` &rarr; `Frontend_Ajax_Adapter::update_team` | `racketmanager_nonce` | `team-update` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Frontend_Ajax_Adapter.php:188-250`: delegates to `Team_Service::update_team`; legacy failure is JSON 403). |
| 31 | `update_player` | `register_with_unauthenticated` | `update_player` &rarr; `Frontend_Ajax_Adapter::update_player` | `racketmanager_nonce` | `racketmanager_update-player` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Frontend_Ajax_Adapter.php:268-298`: delegates to `Update_Player_Handler`; legacy failure is JSON 403). |
| 32 | `cup_entry` | `register_with_unauthenticated` | `cup_entry` &rarr; `Frontend_Ajax_Adapter::cup_entry` | `racketmanager_nonce` | `racketmanager_cup-entry` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Frontend_Ajax_Adapter.php:351-390`: delegates to `Submit_Cup_Entry_Handler`; legacy failure is JSON 403). |
| 33 | `league_entry` | `register_with_unauthenticated` | `league_entry` &rarr; `Frontend_Ajax_Adapter::league_entry` | `racketmanager_nonce` | `racketmanager_league-entry` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Frontend_Ajax_Adapter.php:406-445`: delegates to `Submit_League_Entry_Handler`; legacy failure is JSON 403). |
| 34 | `team_edit_modal` | `register_with_unauthenticated` | `show_team_edit_modal` &rarr; `Frontend_Ajax_Adapter::show_team_edit_modal` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Frontend_Ajax_Adapter.php:862-888`: renders team edit modal; legacy failure is MODAL 403). |
| 35 | `get_team_info` | `register` (logged-in only) | `get_team_event_info` &rarr; `Frontend_Ajax_Adapter::get_team_event_info` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Frontend_Ajax_Adapter.php:306-337`: queries team info; legacy failure is JSON 403). |
| 36 | `search_players` | `register(..., true)` | `search_players` &rarr; `Frontend_Ajax_Adapter::search_players` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public player lookup (`Frontend_Ajax_Adapter.php:454-492`). *Legacy failure returns non-modal HTML alert (`show_alert(..., 'danger')`) with HTTP status 200 (`:455, 995-1004`); standardized to JSON 403.* |
| 37 | `get_tab_data` | `register(..., true)` | `tab_data` &rarr; `Frontend_Ajax_Adapter::tab_data` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public tab contents renderer (`Frontend_Ajax_Adapter.php:499-634`). *Legacy failure returns plain text with HTTP status 200 (`:500, 1019-1028`); standardized to JSON 403.* |
| 38 | `show_team_order_players` | `register(..., true)` | `show_team_order_players` &rarr; `Frontend_Ajax_Adapter::show_team_order_players` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public team order player list HTML view (`Frontend_Ajax_Adapter.php:641-665`). *Legacy failure returns non-modal HTML alert with HTTP status 200 (`:642, 995-1004`); standardized to JSON 403.* |
| 39 | `validate_team_order` | `register(..., true)` | `validate_team_order` &rarr; `Frontend_Ajax_Adapter::validate_team_order` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public validation of team nomination order of play (`Frontend_Ajax_Adapter.php:672-855`; legacy failure is JSON 403). |
| 40 | `get_event_team_match_dropdown` | `register(..., true)` | `get_event_team_match_dropdown` &rarr; `Frontend_Ajax_Adapter::get_event_team_match_dropdown` | `security` | `ajax-nonce` | JSON | None | `PUBLIC` | N/A: Public dropdown HTML helper (`Frontend_Ajax_Adapter.php:895-918`). *Legacy failure returns non-modal HTML alert with HTTP status 200 (`:896, 995-1004`); standardized to JSON 403.* |
| 41 | `get_player_details` | `register` (logged-in only) | `get_player_details` &rarr; `Frontend_Ajax_Adapter::get_player_details` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Frontend_Ajax_Adapter.php:925-961`: delegates to `Get_Player_Details_Handler`; legacy failure is JSON 403). |
| **Tournament (6)** | | | | | | | | | |
| 42 | `tournament_entry` | `register_with_unauthenticated` | `tournament_entry_request` &rarr; `Tournament_Ajax_Adapter::tournament_entry_request` | `racketmanager_nonce` | `racketmanager_tournament-entry` | JSON | None | `LOGGED_IN` | **Authentication only**: Requires logged-in user session via `$validator->logged_in_entry()` (`Tournament_Ajax_Adapter.php:87`); domain ownership not verified. Legacy failure is JSON 403. |
| 43 | `tournament_payment_create` | `register_with_unauthenticated` | `tournament_payment_create` &rarr; `Tournament_Ajax_Adapter::tournament_payment_create` | `security` | `ajax-nonce` | JSON | None *(gap)* | `LOGGED_IN` | None found / unverified in adapter (`Tournament_Ajax_Adapter.php:277-286`; creates Stripe payment intent; see §3.1 for gap and stale-nonce risk). Standardized to JSON 403. |
| 44 | `tournament_withdrawal` | `register_with_unauthenticated` | `tournament_withdrawal` &rarr; `Tournament_Ajax_Adapter::tournament_withdrawal` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Tournament_Ajax_Adapter.php:181-199`: renders tournament withdrawal modal). *Legacy failure returns plain text with HTTP status 200 (`:184`); standardized to MODAL 403.* |
| 45 | `confirm_tournament_withdrawal` | `register_with_unauthenticated` | `confirm_tournament_withdrawal` &rarr; `Tournament_Ajax_Adapter::confirm_tournament_withdrawal` | `security` | `ajax-nonce` | JSON | None | `LOGGED_IN` | None found / unverified (`Tournament_Ajax_Adapter.php:201-225`, `Withdraw_Tournament_Entry_Handler.php:27-32`: reads `playerId` from payload without current user check; legacy failure is JSON 403). |
| 46 | `team_partner` | `register_with_unauthenticated` | `team_partner` &rarr; `Tournament_Ajax_Adapter::team_partner` | `security` | `ajax-nonce` | MODAL | None | `LOGGED_IN` | None found / unverified (`Tournament_Ajax_Adapter.php:227-275`: renders partner modal; legacy failure is MODAL 403 via `Public_Api::show_alert(..., 'modal')`). |
| 47 | `validate_partner` | `register_with_unauthenticated` | `validate_partner` &rarr; `Tournament_Ajax_Adapter::validate_partner` | `racketmanager_nonce` | `racketmanager_team-partner` | JSON | None | `LOGGED_IN` | None found / unverified in adapter (`Tournament_Ajax_Adapter.php:147-179`: delegates to `Submit_Tournament_Partner_Handler`; legacy failure is JSON 403). |
| **Admin (13)** | | | | | | | | | |
| 48 | `save_add_points` | `register` (logged-in only) | `save_add_points` &rarr; `Admin_Ajax_Adapter::save_add_points` | `security` | `ajax-nonce` | JSON | `edit_leagues` (`Admin_Ajax_Adapter.php:100`) | `edit_leagues` | None found / unverified (administrative point adjustment on league tables; legacy failure is JSON 403). |
| 49 | `insert_home_stadium` | `register` (logged-in only) | `insert_home_stadium` &rarr; `Admin_Ajax_Adapter::insert_home_stadium` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:132-153`: resolves home stadium for club; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 50 | `get_event_dropdown` | `register` (logged-in only) | `get_event_dropdown` &rarr; `Admin_Ajax_Adapter::get_event_dropdown` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:157-172`: renders event dropdown HTML; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 51 | `get_league_dropdown` | `register` (logged-in only) | `get_league_dropdown` &rarr; `Admin_Ajax_Adapter::get_league_dropdown` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:176-191`: renders league dropdown HTML; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 52 | `get_season_dropdown` | `register` (logged-in only) | `set_season_dropdown` &rarr; `Admin_Ajax_Adapter::set_season_dropdown` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:195-210`: renders season dropdown HTML; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 53 | `get_match_dropdown` | `register` (logged-in only) | `set_match_dropdown` &rarr; `Admin_Ajax_Adapter::set_match_dropdown` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:214-236`: renders match dropdown HTML; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 54 | `check_team_exists` | `register` (logged-in only) | `check_team_exists` &rarr; `Admin_Ajax_Adapter::check_team_exists` | `security` | `ajax-nonce` | JSON | None *(gap)* | `edit_leagues` | None found / unverified (`Admin_Ajax_Adapter.php:240-261`: validates team existence in league; see §3.1 for editor lockout impact; legacy failure is JSON 403). |
| 55 | `email_constitution` | `register` (logged-in only) | `email_constitution` &rarr; `Admin_Ajax_Adapter::email_constitution` | `security` | `ajax-nonce` | JSON | `edit_leagues` (`Admin_Ajax_Adapter.php:271`) | `edit_leagues` | None found / unverified (dispatches constitution emails to league club contacts; legacy failure is JSON 403). |
| 56 | `notify_competition_entries_open` | `register` (logged-in only) | `notify_competition_entries_open` &rarr; `Admin_Ajax_Adapter::notify_competition_entries_open` | `security` | `ajax-nonce` | JSON | `edit_leagues` (`Admin_Ajax_Adapter.php:305`) | `edit_leagues` | None found / unverified (dispatches competition entry reminder emails; legacy failure is JSON 403). |
| 57 | `notify_tournament_entries_open` | `register` (logged-in only) | `notify_tournament_entries_open` &rarr; `Admin_Ajax_Adapter::notify_tournament_entries_open` | `security` | `ajax-nonce` | JSON | `edit_leagues` (`Admin_Ajax_Adapter.php:357`) | `edit_leagues` | None found / unverified (dispatches tournament entry reminder emails; legacy failure is JSON 403). |
| 58 | `notify_teams` | `register` (logged-in only) | `notify_teams_fixture` &rarr; `Admin_Ajax_Adapter::notify_teams_fixture` | `security` | `ajax-nonce` | JSON | `edit_matches`, `edit_leagues` (`Admin_Ajax_Adapter.php:392`) | `edit_matches`, `edit_leagues` | None found / unverified (sends fixture notifications to team captains; legacy failure is JSON 403). |
| 59 | `set_tournament_dates` | `register` (logged-in only) | `set_tournament_dates` &rarr; `Admin_Ajax_Adapter::set_tournament_dates` | `security` | `ajax-nonce` | JSON | `edit_leagues`, `racketmanager_settings` (`Admin_Ajax_Adapter.php:463`) | `edit_leagues`, `racketmanager_settings` | None found / unverified (calculates tournament opening/closing lead dates; legacy failure is JSON 403). |
| 60 | `send_fixtures` | `register` (logged-in only) | `send_fixtures` &rarr; `Admin_Ajax_Adapter::send_fixtures` | `security` | `ajax-nonce` | JSON | `edit_matches`, `edit_leagues` (`Admin_Ajax_Adapter.php:427`) | `edit_matches`, `edit_leagues` | None found / unverified (dispatches event fixtures emails; legacy failure is JSON 403). |

---

## 3. Discovered Gaps & Compatibility Analysis

### 3.1 Gaps, Stale-Nonce Risks & Admin Editor Lockout

1. **`tournament_payment_create` Nonce and Capability Gap**:
   - **Current State**: In `Tournament_Ajax_Adapter::tournament_payment_create()` (`Tournament_Ajax_Adapter.php:277-286`), neither nonce verification nor capability checks are currently performed. It directly invokes `Tournament_Request_Parser::create_tournament_payment()` and `Create_Tournament_Payment_Handler::handle()`.
   - **Client Generation & Localization**:
     - Client script `src/js/features/payments/stripe-api.js` (lines 25–29) posts `security: getAjaxNonce() || ''` alongside `action: 'racketmanager_tournament_payment_create'`.
     - `getAjaxNonce()` (`src/js/config/ajax-config.js:33-35`) reads `window.ajax_var.ajax_nonce`.
     - `window.ajax_var.ajax_nonce` is localized in `Infrastructure/Wordpress/Assets/Asset_Manager.php:158` via `wp_create_nonce('ajax-nonce')` within an inline script registered on handle `racketmanager-config`.
     - The template `templates/entry/tournament-payment.php` relies on `Asset_Manager::load_frontend_scripts()` to enqueue this script.
   - **Risk Analysis for Step 5 & 6**:
     - Enforcing `ajax-nonce` centrally will reject any payment-intent creation where the nonce is absent or expired with HTTP 403.
     - **Stale Nonce / Page Caching Risk**: Centralized guard will reject any request where the nonce is absent or expired with HTTP 403. While anonymous visitors receive a valid `ajax-nonce` via `Asset_Manager`, cached HTML or long-open sessions exceeding the 12–24h nonce validity window will cause rejections.
     - **Recommendation for Step 6**: Step 6 must ensure pages rendering `tournament-payment.php` (and other public endpoints) have appropriate `Cache-Control: no-store` headers or cache exclusions to maintain nonce freshness.
2. **Admin Dropdown and Utility Capability Gaps & Intentional Editor Lockout**:
   - **Current State**: 6 of the 13 methods in `Admin_Ajax_Adapter` (`insert_home_stadium`, `get_event_dropdown`, `get_league_dropdown`, `set_season_dropdown` [action `get_season_dropdown`], `set_match_dropdown` [action `get_match_dropdown`], and `check_team_exists`) validate nonces (`security` / `ajax-nonce`), but lack a `check_capability()` call in the adapter.
   - **Role Capability Differences**:
     - In `Activator.php:49-73`, administrators receive all specific capabilities: `manage_racketmanager`, `edit_leagues`, `edit_matches`, `racketmanager_settings`, and `racket_manager`.
     - In contrast, users with the standard WordPress **editor** role are granted only `racket_manager` (`Activator.php:72-73`).
     - In `Admin.php:316-366`, the top-level RacketManager admin menus (Competitions, Leagues, Clubs, Results, Players, Finances) require only the `racket_manager` capability.
     - Because editors can view these admin screens, and the legacy adapter did not check capabilities on these 6 utility/dropdown actions, editors can currently populate cascading dropdowns and validate teams.
   - **Impact of User Choice 'Tighten Now'**:
     - Under the technical design mandate to tighten admin capabilities immediately, all 6 actions declare `edit_leagues` in their `Ajax_Action_Policy` (with `manage_racketmanager` passing as super-admin fallback).
     - **Editors will be intentionally locked out** from calling these AJAX actions.
     - **Affected Screens** (unverified: the listed page slugs have not been traced to these specific AJAX senders):
       - `wp-admin/admin.php?page=racketmanager-competitions`
       - `wp-admin/admin.php?page=racketmanager-leagues`
       - `wp-admin/admin.php?page=racketmanager-clubs`
       - `wp-admin/admin.php?page=racketmanager-results`
     - **Client Senders**:
       - `insert_home_stadium`: `src/js/features/admin/admin-ajax.js`
       - Cascading dropdowns: `src/js/features/dropdowns/dropdown-cascade.js`
       - `check_team_exists`: `src/js/features/teams/team-validation.js`
     - Where these senders are invoked, an editor will receive HTTP 403; the specific screen associations listed above are unverified.
     - This lockout is documented and accepted as an intentional security tightening measure: non-administrator editors should not manipulate competition league hierarchies or club home stadium assignments.

3. **Hidden / Delegated Fixture Nonces**:
   - In `Fixture_Ajax_Adapter`, several methods validate nonces indirectly:
     - `set_fixture_status` (and alias `set_match_status`) delegates to `handle_status_update('match-status', $post)` (`Fixture_Ajax_Adapter.php:696`), which verifies `$post['racketmanager_nonce']`. Template `match-status-modal.php` generates this field via `wp_nonce_field('match-status', 'racketmanager_nonce')`.
     - `set_rubber_status` delegates to `handle_status_update('match-rubber-status', $post)` (`Fixture_Ajax_Adapter.php:696`), which verifies `$post['racketmanager_nonce']`. Template `rubber-status-modal.php` renders `wp_nonce_field('match-rubber-status', 'racketmanager_nonce')`.
     - `update_fixture_header` calls `$validator->check_security_token('security', 'ajax-nonce', $post)` (`Fixture_Ajax_Adapter.php:572`). `src/js/features/match/match-header.js:37-41` sends `security: getAjaxNonce()`.
     - `update_team_match` (hook `update_rubbers`) calls `$validator->check_security_token('racketmanager_nonce', 'rubbers-match', $post)` (`Fixture_Ajax_Adapter.php:618`). Template `result-form.php` renders `wp_nonce_field('rubbers-match', 'racketmanager_nonce')`.

---

### 3.2 Dual Registrations & Aliases

1. **`set_fixture_status` / `set_match_status`**:
   - Registered in `Component_Coordinator.php:113-114`:
     ```php
     $registry->register_with_unauthenticated( 'set_fixture_status', [ $controller, 'set_fixture_status' ], [ $controller, 'logged_out' ] );
     $registry->register_with_unauthenticated( 'set_match_status', [ $controller, 'set_fixture_status' ], [ $controller, 'logged_out' ] );
     ```
   - Both hook names route to `Fixture_Ajax_Controller::set_fixture_status()` &rarr; `Fixture_Ajax_Adapter::set_fixture_status()` &rarr; `handle_status_update('match-status', $post)`.
   - Policy: nonce field `racketmanager_nonce`, nonce action `match-status`, capability `Ajax_Capability::LOGGED_IN`, failure format `JSON`.

2. **`set_fixture_date` / `set_match_date`**:
   - Registered in `Component_Coordinator.php:116-117`:
     ```php
     $registry->register_with_unauthenticated( 'set_fixture_date', [ $controller, 'set_fixture_date' ], [ $controller, 'logged_out' ] );
     $registry->register_with_unauthenticated( 'set_match_date', [ $controller, 'set_fixture_date' ], [ $controller, 'logged_out' ] );
     ```
   - Both hook names route to `Fixture_Ajax_Controller::set_fixture_date()` &rarr; `Fixture_Ajax_Adapter::set_fixture_date()`.
   - Policy: nonce field `racketmanager_nonce`, nonce action `match-option`, capability `Ajax_Capability::LOGGED_IN`, failure format `MODAL`.

---

### 3.3 Public Endpoints, Rejectors & Anonymous Nonce Sources

The plan mandates that `Ajax_Capability::PUBLIC` is rejected by `register()` (unless `$public = true`) and by `register_with_unauthenticated()`.

#### Distinction: Pure Unauthenticated Rejectors vs Real Public Handlers
1. **Unauthenticated Rejector (`deletes_message`)**:
   - Hook `racketmanager_deletes_message` is registered in `Account_Ajax_Controller.php:30` via `register_unauthenticated('deletes_message', [$this->adapter, 'logged_out'])`.
   - The callback is `logged_out()`, which immediately emits HTTP 401: `You must be logged in`.
   - No JavaScript caller ever emits `racketmanager_deletes_message`.
   - Although this callback is a pure rejector, `register_unauthenticated` always applies its declared policy. The selected policy for this route is nonce field `racketmanager_nonce`, nonce action `racketmanager_delete-messages`, capability `Ajax_Capability::PUBLIC`, failure format `JSON`. This nonce action is a new policy choice, not a nonce checked by `logged_out()` today. A missing or invalid nonce will therefore be rejected by the guard with HTTP 403 before the callback, changing the legacy HTTP 401 response in that case.
2. **Real Nopriv Handler on Authenticated Action (`update_account`)**:
   - Hook `racketmanager_update_account` is registered in `Account_Ajax_Controller.php:32`:
     ```php
     $registry->register_with_unauthenticated(
         'update_account',
         [ $this->adapter, 'update_account' ],
         [ $this->adapter, 'login' ]
     );
     ```
   - While the authenticated callback `update_account` requires `LOGGED_IN` and `racketmanager_nonce` / `member_account`, its unauthenticated companion callback is **`login`** (`Account_Ajax_Adapter::login`). The account form (`account-update.js`) submits the whole `#memberAccountForm` through `FormData`, and `form-member-account.php` renders `racketmanager_nonce` / `member_account`. It does not submit `security`, so an anonymous request from this form already fails `login`'s existing `security` / `ajax-nonce` nonce check today. No JavaScript change is required for the logged-in route; Step 6 must retain `racketmanager_nonce` / `member_account` for its authenticated policy and separately guard the nopriv `login` companion with `security` / `ajax-nonce` / `PUBLIC`.
   - `login` is a REAL authentication handler performing `wp_signon`!
   - If `register_with_unauthenticated` skips the central guard for this companion, `login` remains subject to its existing adapter nonce check, but there is no central policy enforcement; requests from the account form continue to fail because they omit `security`.
   - **Step 5/6 Architectural Directive**: `register_with_unauthenticated` may leave its unauthenticated companion unguarded only when no separate `$unauth_policy` is supplied (for known rejectors such as `logged_out`). For a real handler such as `login`, supply an explicit nopriv policy, e.g. `Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON )`, while rejecting `PUBLIC` on the authenticated policy. This is separate from `register_unauthenticated`, whose callback is always guarded by its required policy.

#### True Public Endpoints with `Ajax_Capability::PUBLIC`:
In the traced inventory, exactly 8 true public endpoints execute domain handlers and declare `Ajax_Capability::PUBLIC`. The source of nonces for anonymous (logged-out) browsers for each is verified below:

- **`match_card`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` (`window.ajax_var.ajax_nonce = wp_create_nonce('ajax-nonce')`). Enqueued for all frontend visitors.
- **`search_players`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/players/player-search.js:78-82`.
- **`get_tab_data`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/tabdata/tab-data.js:138-142`.
- **`show_team_order_players`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/teams/team-order.js:30-34`.
- **`validate_team_order`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/teams/team-order.js:144-148`.
- **`get_event_team_match_dropdown`** (`register(..., true)`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/teams/team-admin.js:36-40`.
- **`login`** (`register_unauthenticated`):
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`. Sent by `src/js/features/auth/login.js:52-56`.
- **`reset_password`** (`register_unauthenticated`):
  - Nonce: `racketmanager_nonce` / `reset_password`.
  - Nonce source: Rendered in `templates/forms/login-page.php:86` via `wp_nonce_field('reset_password', 'racketmanager_nonce')`. Sent by `src/js/features/auth/reset-password.js:91-92`.
- **`update_account` (nopriv companion &rarr; `login`)**:
  - Nonce: `security` / `ajax-nonce`.
  - Nonce source: `Asset_Manager.php:158` via `getAjaxNonce()`.

Because `window.ajax_var.ajax_nonce` is localized on all frontend requests regardless of login status (`Asset_Manager.php:158`), anonymous visitors have access to a valid `ajax-nonce`. However, central enforcement can reject requests (HTTP 403) if the nonce is absent or expired, for example due to stale HTML page caches or sessions exceeding the 12–24h nonce validity window. Admin pages similarly receive nonces via `Asset_Manager.php:267` (`window.racketmanager_admin.ajax_nonce`).

---

## 4. Implementation Directives for Step 5 & Step 6

1. **Policy Class (`Ajax_Action_Policy`)**:
   ```php
   namespace Racketmanager\Infrastructure\Wordpress\Ajax;

   enum Ajax_Failure_Format: string {
       case JSON  = 'json';
       case MODAL = 'modal';
   }

   final class Ajax_Capability {
       public const string LOGGED_IN = 'read';
       public const string PUBLIC    = '__public__';
   }

   final readonly class Ajax_Action_Policy {
       /**
        * @param non-empty-string $nonce_action
        * @param non-empty-list<string> $capabilities
        * @param non-empty-string $nonce_field
        */
       public function __construct(
           public string $nonce_action,
           public array $capabilities,
           public string $nonce_field = 'security',
           public Ajax_Failure_Format $failure = Ajax_Failure_Format::JSON,
       ) {
           if ( '' === $this->nonce_action ) {
               throw new \InvalidArgumentException( 'Nonce action must not be empty.' );
           }
           if ( [] === $this->capabilities ) {
               throw new \InvalidArgumentException( 'Capabilities list must not be empty.' );
           }
           if ( '' === $this->nonce_field ) {
               throw new \InvalidArgumentException( 'Nonce field must not be empty.' );
           }
       }
   }
   ```

2. **Registry Enforcement (`Ajax_Registry`)**:
   - `register(string $action, callable $cb, Ajax_Action_Policy $policy, bool $public = false): void`
     - Validates that `Ajax_Capability::PUBLIC` is NOT in `$policy->capabilities` unless `$public === true`.
     - Wraps `$cb` in a closure executing `Ajax_Request_Guard::allow($policy)`.
   - `register_with_unauthenticated(string $action, callable $cb, callable $unauth_cb, Ajax_Action_Policy $policy, ?Ajax_Action_Policy $unauth_policy = null): void`
     - Validates that `Ajax_Capability::PUBLIC` is NOT in `$policy->capabilities`.
     - Wraps `$cb` in the guard closure.
     - For `$unauth_cb`:
       - If `$unauth_policy` is supplied (e.g. for `update_account` where `$unauth_cb` is `login`), wraps `$unauth_cb` with `$guard->allow($unauth_policy)`.
       - If no `$unauth_policy` is supplied, the unauthenticated companion is registered without guard evaluation; use this only for known rejectors such as `logged_out`.
   - `register_unauthenticated(string $action, callable $cb, Ajax_Action_Policy $policy): void`
     - Allows `Ajax_Capability::PUBLIC`.
     - Always wraps `$cb` in the guard closure, including rejectors such as `deletes_message` / `logged_out`; a missing or invalid nonce fails with HTTP 403 before the callback.

3. **Guard Execution (`Ajax_Request_Guard`)**:
   - Reads nonce via `Infrastructure/Wordpress/Request/Ajax/Ajax_Nonce_Reader`.
   - Verifies nonce using `Security_Service_Interface::verify_nonce($nonce, $policy->nonce_action)`.
   - Checks capability: if `Ajax_Capability::PUBLIC` is in `$policy->capabilities`, passes capability check. Otherwise, checks if user has `manage_racketmanager` or any of `$policy->capabilities`.
   - On failure: sends HTTP 403 formatted per `$policy->failure` (JSON error response or modal HTML alert) and halts execution via `wp_die()`. Controller callback is never invoked.

4. **Registration Test Assertion (`Ajax_Registration_Policy_Test`)**:
   - Step 6 will instantiate all 7 registration sites against a test/recording registry.
   - It will assert that all 60 actions in this trace are registered with non-empty policies and matching hook names, and that no unregistered `wp_ajax_racketmanager_*` hooks exist.
