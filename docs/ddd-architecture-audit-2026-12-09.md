# DDD / Hexagonal Architecture Audit — RacketManager (9 December 2026)

> **Superseded on 2026-12-16 by [`ddd-architecture-audit-2026-12-16.md`](ddd-architecture-audit-2026-12-16.md)** for current status and the Now/Next plan. The 9 December findings and snapshots remain historical; later status notes below are labelled with their dates and point to the current audit.

> **Supersedes `docs/ddd-architecture-audit-2026-12-post-merge.md` for the purpose of tracking architectural debt.** The earlier reports (`docs/ddd-architecture-audit-2026-10.md`, `docs/ddd-architecture-audit-2026-11.md`, `docs/ddd-architecture-audit-2026-12.md`, `docs/ddd-architecture-audit-2026-12-post-merge.md`) are fully actioned and remain as the history of those remediation cycles. This report looks at what the guardrail suite does **not** measure.

**Date:** 2026-12-09  
**Plugin version:** 10.0.0 (`racketmanager.php`, `Requires PHP: 8.4`)  
**Toolchain:** PHP 8.4.27 · PHPUnit 13.5.2 · nikic/php-parser 5.10.0 · Jest 30.5.2 · @babel/parser 7.29.14 · esbuild 0.28.2  
**Tree audited:** commit `e87dce6` (clean working tree)  
**Scope:** `src/php/` (1,247 files: `Application/` 424, `Domain/` 243, `Admin/` 162, `Infrastructure/` 125, `Services/` 113, `Presentation/` 86, `Exceptions/` 48, `Repositories/` 35, root files 4, `Rest/` 3, `Cli/` 2, `Sports/` 1, `Public/` 1), `templates/` (307 PHP files, 329 files in total), `src/js/` (106 files), the root files `racketmanager.php`, `functions.php` and `uninstall.php`, `tests/` and `.github/workflows/ci.yml`.  
**Test count:** 9,602 PHPUnit tests listed (`Architecture` 467, `Integration` 149, `Unit` 8,986). Jest architecture ratchet: 41 tests in 2 suites.

---

## Legend and limits

Every figure is tagged with how it was obtained:

- **[A]** — measured by the PHP architecture suite (`tests/Architecture/`, php-parser AST). Authoritative.
- **[J]** — measured by the Jest ratchet (`tests/js/architecture/`).
- **[V]** — verified by reading the file at the cited line.
- **[M]** — regex count over source files. Approximate: comments and docblocks are included, so treat these as ±10% and as upper bounds for `object` / `mixed` / `array` type counts.

What was and was not run:

- **Run:** `./vendor/bin/phpunit --testsuite Architecture` (467 tests, 3,452 assertions, green in about 10 s) and `npm test -- tests/js/architecture` (41 tests, green).
- **Not run:** the `Unit` and `Integration` PHPUnit suites, the rest of the Jest suite, PHPCS and Qodana. Nothing in this report is a claim about whether those pass.
- **No code was changed** by the audit. Items that could not be confirmed are listed in §8.

---

## 1. Executive summary

The layer boundaries the earlier audits set out to enforce are in place:

- All **61 PHP rules** in `tests/Architecture/Rules/Layer_Rules.php` pass (53 strict, 8 ratchet); the 53 strict rules have zero entries and the 8 ratchet rules carry the existing baseline debt in `tests/Architecture/baseline.json` **[A]**. *Dated snapshot, 9 December audit. State after P2-5 (2026-12-14; superseded by N-1): 62 rules, 58 strict, 4 ratchet, 154 baseline keys / 697 occurrences (see §2 and Appendix B). After N-1 (2026-12-16), the current catalogue has 62 rules, 60 strict and 2 ratchet; see `ddd-architecture-audit-2026-12-16.md`.*
- All **3 JS/template rules** pass; `tests/js/architecture/baseline.json` is `{}` **[J]**.
- `src/php/` contains no `class_alias`, no `@deprecated` tag, no `TODO` / `FIXME` / `@todo`, no `var_dump` / `print_r` **[M]**. `template-tags.php` and `src/php/aliases.php` no longer exist **[V]**.

The remaining debt sits where the rules do not look:

1. **Six live defects**, two of which break user-facing pages, hidden because `tests/wp-stubs.php` still defines plugin functions that production deleted (§3).
2. **The domain model is still setter-driven** behind large legacy services: 469 `set_*` methods in `Domain/`, four entities over 1,500 lines, and `Services/` classes of up to 2,379 lines reached through ports that mirror them method for method (§4.1, §4.2).
3. **`Application/` is not framework-free and does not only depend inward**: it imports `Infrastructure\*` in 16 files, `Admin\DTO\*` in 20 and the `RacketManager` root class in 4 (*snapshot; the class itself was deleted in P2-4*), and it calls WordPress translation, scheduling and error APIs directly (§4.2).
4. **Guardrail and CI gaps**: no rule covers the items in 3, inline `<script>` in templates, `$GLOBALS` writes, or superglobals outside the request parsers; CI does not run PHPCS, PHPStan or ESLint, and its smoke test checks nothing (§4.6).

---

## 2. Guardrail status

| Suite | Rules | Strict | Ratchet | Baseline | Result |
|---|---|---|---|---|---|
| PHP `Architecture` (`tests/Architecture/`) | 61 | 53 | 8 | 8 ratchet rules only (see baseline.json, ~1,118 occurrences); strict rules 0 | 467 tests green **[A]** |
| PHP `Architecture`, state after P2-5 (2026-12-14; superseded by N-1) | 62 | 58 | 4 | At that point, 2 ratchet rules carried baseline debt (154 keys / 697 occurrences, see Appendix B: `application.no_wordpress_functions` 152 keys / 694 occurrences and `application.no_wordpress_classes` 2 keys / 3 occurrences); `repositories.no_global_wpdb` and `all.no_globals_write` were zero-entry ratchets; `admin.no_concrete_services`, `presentation.no_concrete_services` and `presentation.no_repository_ports` were strict at zero | 472 tests green |
| PHP `Architecture`, current after N-1 (2026-12-16) | 62 | 60 | 2 | `repositories.no_global_wpdb` and `all.no_globals_write` are strict; 2 ratchet rules carry baseline debt (154 keys / 697 occurrences) | See `ddd-architecture-audit-2026-12-16.md` |
| Jest ratchet (`tests/js/architecture/`) | 3 | 3 | 0 | `{}` | 41 tests green **[J]** |

Five rules were added since the post-merge report (41 → 46): `domain.no_presentation_dtos`, `domain.no_stdclass`, `repositories.no_php_serialize`, `all.no_test_seams`, `templates.no_do_shortcode`. The full catalogue is in Appendix A.

The live catalogue prevents regressions on strict rules and tracks residual debt in two ratchet rules (154 keys / 697 occurrences); Appendix B distinguishes historical snapshot counts from the live baseline and lists rules still to be written.

---

## 3. Defects to fix first

| ID | Defect | Evidence |
|---|---|---|
| DEF-1 | Tournament payment pages call a function that no longer exists, so they fatal when a fee is due. | `get_currency_amount()` in `templates/entry/tournament-payment.php:93` **[V]** and `templates/entry/tournament-payment-complete.php:87`; the only definition is the stub at `tests/wp-stubs.php:22` |
| DEF-2 | Club invoice detail renders empty in production. | `Infrastructure/Wordpress/Shortcodes/Club_Shortcode_Adapter.php:332` guards `show_invoice()` with `function_exists`, and the function is gone |
| DEF-3 | Tests cannot catch DEF-1 or DEF-2. | `tests/wp-stubs.php` defines 41 `Racketmanager\*` functions that production no longer has **[M]** |
| DEF-4 | Uninstall never drops the plugin tables. | `uninstall.php:32-37` runs `$wpdb->prepare( 'DROP TABLE %s', $t )`, which quotes the table name as a string literal; it needs the `%i` identifier placeholder **[V]** |
| DEF-5 | The CI "Composer Autoload Smoke Test" checks nothing. | `racketmanager.php:23-25` exits when `ABSPATH` is undefined, so the `php -r "require 'racketmanager.php'; …"` step in `.github/workflows/ci.yml` stops with exit code 0; the classes it then names (`Racketmanager\Player`, `Racketmanager\Charges`, …) no longer exist **[V]** |
| DEF-6 | A nonce call that does nothing sits in an Application handler. | `Application/League/Queries/Get_League_Matches_Handler.php:20-22` calls `wp_verify_nonce( 'matches' )` with one argument and ignores the result **[V]** |

Related, not confirmed: `tests/Unit/Template_Tags_Decoupling_Test.php` and the two runner fixtures in `tests/Unit/Infrastructure/Wordpress/Templates/Fixtures/` (`template_tag_wrapper_runner.php`, `template_tags_helper_runner.php`) still target the deleted `template-tags.php`. Whether they fail, skip or pass vacuously was not established.

---

## 4. Findings by layer

### 4.1 Domain (243 files)

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| DOM-1 | High | Entities are large and driven by generic setters. State is `public private(set)`, so writes are guarded, but the model is still a property bag. | 469 `function set_` in `Domain/` **[M]**: `Competition` 74, `Event` 54, `League` 49, `Fixture` 44, `Tournament` 39, `League_Team` 37, `Player` 27, `Team` 23, `Club` 22, `Invoice` 16. Line counts: `Fixture.php` 2,341, `Competition.php` 2,082, `League.php` 1,534, `Event.php` 1,529, `Tournament.php` 1,391, `League_Team.php` 1,236 |
| DOM-2 | High | Aggregates hold each other's objects instead of identifiers, and one event carries a whole aggregate. | `Tournament.php:137` holds `?Competition`; `Event.php:394` and `:458` hold `?League`; `League.php:445` holds `?Event`; `Domain/Fixture/Events/Fixture_Result_Finalized_Event.php:33` carries a `League` |
| DOM-3 | High | Row mapping lives inside the Domain. | `from_object` and `from_array` are each defined 65 times **[M]** (25 in `DTO/`, about 40 in entity folders); `Event.php:588` and `League.php:582` take a raw `object $row`; `json_decode` in `Event.php:81`, `Competition.php:2041`, `Results_Report.php:142` |
| DOM-4 | Medium | Domain events cover three aggregates only. | `record_event` is called in `Fixture.php` (`:1718`, `:2044`), `Tournament_Entry.php` (`:232`, `:273`, `:301`) and `Invoice.php:605`. 11 event classes, 9 listeners. `Competition`, `League`, `Event`, `Player`, `Team`, `Club` and `Tournament` record none |
| DOM-5 | Medium | Repository ports are fat and loosely typed. | 27 port interfaces; `Event_Repository_Interface` 28 methods, `League_Repository_Interface` 27, `Fixture_Repository_Interface` 24, `Tournament_Repository_Interface` 21, `League_Team_Repository_Interface` 21. About 100 port methods return `array`, `object` or `mixed` **[M]** |
| DOM-6 | Medium | Folders are organised by technical type beside the contexts. | `DTO/` 69 files (28% of the layer), `Enums/` 10, `Value_Objects/` 12, `Shared/` 6; `Event/` (eligibility) and `Events/` (domain-event plumbing) mean different things; `Match/` (4 files) overlaps `Fixture/` |
| DOM-7 | Medium | Primitive obsession and direct clock reads remain. | Entity ids are `?int` although `Player_Id` and `Team_Id` exist; status and type literals (`'W'`, `'L'`, `'championship'`, `'league'`) appear about 27 times **[M]**; `Invoice.php:599`, `Events/Abstract_Domain_Event.php:15`, `Value_Objects/Date_Range.php:88` and `Tournament.php:321` read the current time instead of taking it from `Domain\Ports\Clock_Interface` |
| DOM-8 | Low | 69 `phpcs:` suppressions, 40 of them `ExceptionNotEscaped`. | `Fixture.php` 13, `Tournament_Entry.php` 10, `Tournament_Schedule_Policy.php` 8 **[M]** |

Clean: no `__()` or HTML in `Domain/`, no `#[AllowDynamicProperties]`, no real `serialize` / `unserialize`, the event-recording trait and dispatcher port exist, and the money / date / season / id value objects are `final readonly`.

### 4.2 Application (424 files) and Services (113 files)

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| APP-1 | High | God services remain in `Services/`. | `Competition_Entry_Service` 2,379 lines, 20 constructor parameters; `Tournament_Service` 1,632 lines, 42 public methods; `Competition_Service` 1,219 lines, 51 public methods; `League_Service` 1,142; `Fixture/Fixture_Result_Manager` 1,040 lines, 21 constructor parameters; `Finance_Service` 1,001. **Status (P2-1, 2026-12-12): still open.** The concrete services remain in `Services/` behind the new narrow ports; only the port surface and the APP-7 rules moved. Full dissolution continues incrementally. |
| APP-2 | High | Application ports mirror those services method for method, so handlers still depend on the legacy surface. | `Competition_Service_Interface` 46 methods, `Competition_Config_Validator_Interface` 44, `Tournament_Service_Interface` 42, `Player_Service_Interface` 25, `Event_Query_Service_Interface` 23. **Status (P2-1, 2026-12-12): done.** The five fat interfaces are deleted and replaced by per-use-case ports in `Application/<Context>/Ports/`, mostly 1–7 methods. Exception: `Competition_Season_Config_Validator_Interface` has 21 methods and remains a fluent validation contract used by `Competition_Season_Handler` and `Competition_Config_Input_Validator`; review it for further splitting. The ports are bound in the `*_Service_Provider`; consumer and test mocks type-hint the narrow ports. `Provider_Port_Keys_Test` and booted wiring tests cover the bindings. |
| APP-3 | High | `Application/` imports outer layers. No rule covers this. | 16 files import `Racketmanager\Infrastructure\*` (request DTOs in `Submit_*_Command`, `Tournament_Service_Interface`, `Fixture_Result_Manager_Interface`, `Competition_Entry_Service_Interface`; `Wp_Scheduler` in `Admin/Commands/Competition_Season_Handler.php:17`; `Option_Service` in `Login/Services/Auth_Service.php:14`; `Response` in `Ports/Json_Response_Factory_Interface.php:12`). 20 files import `Racketmanager\Admin\DTO\*` (`Action_Result_DTO`, `Admin_Message_Type`). The four `Tournament/Notifications/Send_Tournament_*_Email_Handler` classes import the `Racketmanager\RacketManager` root class and read `$this->racketmanager->admin_email` **[V]**. **Status (P1-7, 2026-12-12): forbidden import statements are closed.** `Application/` has no `Infrastructure\*`, `Admin\*`, `Rest\*`, `Public\*` or root `RacketManager` import, enforced by the strict `application.no_outer_layer_imports` rule with an empty baseline. **Docblock references closed (2026-12-12):** `Tournament_Action_Result_DTO`, `Tournament_Contact_Action_Result_DTO`, `Draw_Action_Response_DTO`, `Tournament_Fixtures_Data_DTO` and `Tournament_Draw_Page_View_Model` moved to `Application\Admin\DTO`, so no `Racketmanager\Admin\` string remains in `src/php/Application`; the five ports use native types. Remaining debt: about 26 other `*_Action_Dispatcher_Interface` ports still return `object` with `@todo APP-3`, although they return the Application-side `Action_Result_DTO`. |
| APP-4 | High | WordPress runtime calls inside Application and Services. `application.no_request_parsing` covers sanitising only. | Translation calls: 658 in Application, 435 in Services. `WP_Error` / `WP_User` / `is_wp_error`: 95 and 130. `wp_schedule_single_event`: `Competition_Season_Handler.php:569,583,618,653`, `Fixture/Listeners/Schedule_Fixture_Report_Listener.php:31`. Direct `get_option`: 5 calls in the four `Send_Tournament_*_Email_Handler` classes (the other 11 `get_option` matches go through `Option_Gateway_Interface`, which is correct). `get_permalink` and `get_the_ID` in `Get_League_Matches_Handler.php:79,106` **[V]**. Sanitise / escape calls in Services: 309, mostly `Services/Admin/*` dispatchers **[M]****Status (P2-2, 2026-12-13): partly done.** The named scheduler, option, permalink and current-post calls, and the current-user and `error_log` calls in the League handler, `Auth_Service` and `Competition_Season_Handler`, now go through `Scheduler_Interface`, `Option_Gateway_Interface`, `Current_Post_Interface`, `Current_User_Interface` and `Logger_Interface`. Translation calls remain, because moving literals behind `Translator_Interface` would drop them from `racketmanager.pot`; the ratchet `application.no_wordpress_functions` tracks them and its baseline has shrunk. |
| APP-5 | High | Admin and Presentation bypass the ports and import the concrete services. | `Competition_Service` is imported by Admin controllers 26 times, `Tournament_Service` 15, `League_Service` 10, `Finance_Service` 4 **[M]**. Resolved in P1-6: Admin and Presentation depend on Application ports; `admin.no_concrete_services` and `presentation.no_concrete_services` are strict at zero, with provider files exempt by exact path. | |
| APP-6 | High | No transaction port. | Transactions exist only in `Repositories/Concerns/Wpdb_Transactions.php` (used by the Fixture, Tournament, Team and Invoice repositories), so multi-write handlers such as `Competition_Season_Handler` rely on per-repository atomicity**Status (P2-2, 2026-12-13): done.** `Transaction_Manager_Interface` is implemented by `Wpdb_Transaction_Manager`; repositories use savepoints inside an open outer transaction, with state kept per `wpdb` connection; `Competition_Season_Handler` wraps its add and edit writes in `run()`. |
| APP-7 | High | Business rules live outside the Domain. | `Services/Competition_Service.php:805` `calculate_team_ratings`; `Services/Championship_Factory.php:322` `calculate_num_seeds`, `:342` `determine_current_final`; `Services/Fixture/Fixture_Permission_Service.php:321` `determine_player_cap_update_mode`; `Application/Competition/Queries/Get_Competition_Entry_Handler.php:674` `calculate_player_age`; `Standings_Service::calculate_points`; `Fixture_Result_Manager::apply_penalty`. **Status (P2-1, 2026-12-12): done for the seven listed rules.** Moved to Domain with unit tests in `tests/Unit/Domain/` (seeding policy, player age, player cap update policy, penalty via `Fixture::apply_penalty`, points calculator, team rating); old call sites delegate. Other rules in `Services/` may still exist and are not covered by this finding. |
| APP-8 | Medium | Mixed error contract. | `return false` / `return null`: 36 in Application, 136 in Services; catch-all `catch ( Throwable\|Exception )`: 13 and 25; `error_log`: 2 and 10 **[M]** **Status (P2-3, 2026-12-14): partly done.** `WP_Error` is removed from the Application ports, handlers and adapters converted in P2-3, and `application.no_wordpress_classes` holds no `WP_Error` entries. Still open: `return false` / `return null` in Application and Services outside the converted ports, the catch-all `Throwable` blocks, `error_log`, the `WP_Error` returns of `Tournament_Service` and `Season_Service` (legacy, no Application port), and `Auth_Service` (`WP_User` and `is_wp_error()` on `wp_insert_user`, APP-4). |
| APP-9 | Medium | Loose shapes. | `array $args` / `array $data` parameters: 41 in Application, 85 in Services; `Application/Common/` holds 19 static lookup classes; `Application/Login/Services/Auth_Service.php` is a WordPress-heavy `*_Service` inside Application |
| APP-10 | Medium | Notifications are sent synchronously from legacy services. | `Services/Notification/Notification_Service.php`, `Notify_Service.php`; `Infrastructure/Gateways/Mail/Wp_Mailer.php:20` is the single `wp_mail` call site, behind `Mailer_Interface` **Status (P2-8, 2026-12-16): done for event-driven sends, with exceptions.** Next-fixture, date-change, chase-result, chase-approval and team-withdrawal emails are raised as domain events (`Domain/Fixture/Events/*`) and handled by Application listeners queued through `Async_Domain_Event_Queue_Interface` (Action Scheduler, then WP-Cron, then synchronous fallback on a reported scheduling failure). The entry-form email is also queued, but its event carries the rendered message (recipient, subject, body, headers) because the request-only content is not persisted; this is a deliberate DOM-2 exception. `Notify_Service` is deleted. Admin-triggered interactive sends (`send_constitution`, `send_event_fixtures`, next-fixture resend, `contact_teams`, `contact_league_teams`) stay synchronous behind `Application/Competition/Ports/Admin_Notification_Sender_Interface`. Still synchronous and called directly from `Services/`, outside P2-8 scope: `Fixture_Result_Manager` (`send_result_notification`, two call sites), `Result/Results_Checker_Manager` (`send_result_error_notification`) and `League_Service` (`Competition_Notification_Service::notify_withdrawn_team`). Remaining debt: `Notification_Service` and `Competition_Notification_Service` still live in `Services/` behind the Infrastructure adapters `Notification_Service_Fixture_Notifier` and `Legacy_Admin_Notification_Sender`; the notification logic itself has not moved, and mail failure is not retried. |

Existing ports to build on: `Domain\Ports\Clock_Interface`, `Application\Ports\Option_Gateway_Interface` and `Application\Ports\Settings_Service_Interface` already exist and are used by most handlers. The gap is the remaining direct calls, plus ports that do not exist yet (translator, current user, scheduler, logger, transaction manager).

Clean: no `wp_mail` or `wp_remote_*` in either layer, and only 3 `new` of collaborators in Application.

### 4.3 Infrastructure (125 files) and Repositories (35 files)

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| INF-1 | High | AJAX security is per method, not central. | `Infrastructure/Wordpress/Ajax/Ajax_Registry.php` now enforces security centrally via `Ajax_Request_Guard` with mandatory `Ajax_Action_Policy` instances (nonce action, nonce field, capabilities, failure format). All 60 actions across the 7 controller/coordinator areas (Account 8, Admin 13, Club 5, Finance 2, Frontend 12, Tournament 6, Fixture 14) are catalogued in `docs/ajax-security-trace-2026-12.md`, migrated to explicit policies, and verified by `tests/Unit/Infrastructure/Wordpress/Ajax/Ajax_Registration_Policy_Test.php`. Closed in P1-1. |
| INF-2 | High | Superglobals outside the request parsers. | Resolved: `Http_Request_Interface` and `Wp_Http_Request` provide a single live-reading request source in `Infrastructure/Wordpress/Request/`. AJAX controllers, shortcode adapters, delivery adapters, Admin bridges (via `Admin_Action_Adapter`), and Admin controllers now read HTTP input through this source; direct superglobal reads outside `Infrastructure/Wordpress/Request/` are eliminated. `infrastructure.superglobals_only_in_request` and `admin.no_superglobals` are flipped to strict with empty baselines. Closed in P1-2. |
| INF-3 | Medium | Repository SQL relies on blanket suppressions, and `$wpdb` is fetched globally. | 14,410 lines, 129 `phpcs:ignore` **[M]**. The `$wpdb` part is resolved in P1-5: every repository and query object accepts a `wpdb`, the container injects it via `Core_Service_Provider::resolve_wpdb()`, the `wpdb` constructor argument is now **required** (no nullable/defaulted parameter, no `Wpdb_Connection` fallback in `Repositories/`), the only global read is `Wpdb_Connection::current()` reached through `Core_Service_Provider::resolve_wpdb()` (throws `RuntimeException` when no connection exists), the `repositories.no_global_wpdb` baseline is empty, and the strict rules `repositories.require_wpdb_injection` (no nullable/union-null/defaulted `wpdb` constructor parameter) and `repositories.no_wpdb_connection_fallback` (no `Wpdb_Connection` dependency) guard it with no baseline. The migration service and `Migrate_Serialized_Data_Command` take a required `wpdb`, and `Upgrade_Admin_Controller` has migrated to a required `Database_Upgrade_Runner_Interface` with no `wpdb` injection, and `repositories.require_wpdb_injection` also covers `Infrastructure/Migration/`. Still open: the blanket SQL `phpcs:ignore` suppressions |
| INF-4 | Medium | Repository return types are loose. | `Club_Repository::find_all(): array\|int` (`:233`), `Team_Repository::find_all(): array\|int` (`:758`), `Charge_Repository::save( object $entity ): int\|bool` (`:47`) |
| INF-5 | Medium | **Resolved (P2-7).** Upgrades are one migration class per version run by `Infrastructure/Migration/Migration_Runner`; failures surface as `Database_Upgrade_Failed_Exception`. Historical evidence: Upgrades were a monolith with fragile failure detection. | `Services/Upgrade.php` is 802 lines with about 28 version steps; `Admin/Controllers/Upgrade_Admin_Controller.php:94-144` detects failure by reading `$GLOBALS['EZSQL_ERROR']` and the output buffer |
| INF-6 | Medium | Shortcode adapters are uneven. | `League_Shortcode_Adapter` goes request parser → handler → presenter throughout; `Tournament_Shortcode_Adapter.php:408,429,431` calls `competition_service` directly and duck-types with `method_exists` |
| INF-7 | Low | Misplaced folders. **Done (2026-12-14):** `Rest/`, `Cli/` and `Sports/` are folded into `Infrastructure/`, the 48 exceptions live in their contexts and `sql/` is removed. Originally: | `src/php/Rest/` (3 files) beside `Infrastructure/Wordpress/Rest/` (1); `Cli/` (2); `Public/` (1); `Sports/` (1); 48 classes in a context-less `Exceptions/`; `sql/` is empty |
| INF-8 | Low | `global` reads of WordPress state. | `global $wp` in `Wp_Query_Vars.php` (4) and `Competition_Request.php:159`; `global $wp_query` in `Portal_Page_Router.php:111`; `global $wpdb` in `Plugin_Bootstrap.php:220` and `Activator.php:163` |
| INF-9 | Low | The Stripe webhook route accepts GET and POST. | `Infrastructure/Wordpress/Rest/Rest_Resources.php:314`; the handler verifies the signature (`:903`), so this is hardening only |

Clean: gateways sit behind ports (`Stripe_Payment_Gateway` → `Payment_Gateway_Interface`, `Lta_Wtn_Gateway_Adapter` → `Rating_Gateway_Interface`); no `unserialize` outside `Serialized_Data_Migration_Service`; no `permission_callback => '__return_true'`; every repository class implements an interface (the nine files without `implements` are query objects and helpers).

Retirement candidates once every site has migrated: `Json_Column::is_serialized` guards (`Domain/Shared/Json_Column.php:43,143`, `Fixture_Hydration_DTO.php:261`), `Cli/Migrate_Serialized_Data_Command` and `Infrastructure/Migration/`.

### 4.4 Delivery: Admin (162), Presentation (86), templates (329), bootstrap

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| DEL-1 | High | ~~The `RacketManager` singleton and service locator survive.~~ **Resolved in P2-4**: `RacketManager.php` is deleted, `Plugin_Bootstrap::launch()` boots the container itself and no `$GLOBALS['racketmanager']` is set; guarded by strict rule `all.no_racketmanager_singleton`. Historical evidence: | `src/php/RacketManager.php`: `get_instance()` (`:211`), `resolve_service()` (`:172`), about 12 public mutable properties (`:48-135`), 34 methods. `Plugin_Bootstrap.php:147` sets `$GLOBALS['racketmanager']`; `Presentation_Service_Provider.php:134-135` reads `$app?->site_url` and `$app?->site_name` |
| DEL-2 | High | Global state is swapped during rendering. | Resolved in P1-5: `League_Standings_Presenter`, `Shortcode_Template_Renderer` and `Public/Shortcodes::get_league` no longer write `$GLOBALS['league']` / `$GLOBALS['event']`. The `Frontend_Ajax_Adapter` / `Tournament_Ajax_Adapter` `$GLOBALS['racketmanager_*_callback']` test seams are removed, and the shortcode adapters and `Public/Shortcodes` no longer read `$GLOBALS['event']` / `$GLOBALS['league']`; the strict rule `all.no_globals_rendering_state` guards `src/php` and `templates` with no baseline. Fully closed in P2-4: no `$GLOBALS['racketmanager']` is set anywhere and `services.no_global_racketmanager` now covers `Plugin_Bootstrap` |
| DEL-3 | High | **Resolved (P2-5).** Presenters are pure mappers over read models. Historical evidence: | `Notification_Presenter` took five repositories (`Presentation_Service_Provider.php:124-139`); `Order_Of_Play_Presenter` took `fixture_repository` (`:179-185`) |
| DEL-4 | High | Inline JavaScript in templates. The Jest ratchet scans `src/js` and inline `on*=` only. | Resolved: all 22 inline `<script>` blocks moved to ES modules driven by `data-action` attributes (tab activation markers, delegated click action map, and explicit-render reCAPTCHA). The Jest ratchet rule `templates.no_inline_script` is now strict with 0 baseline debt (`tests/js/architecture/baseline.json` is `{}`). The 2 external Stripe `<script src>` tags remain and are ignored. |
| DEL-5 | Medium | Templates satisfy `templates.require_vm` while still using loose variables. | Fallbacks resolved in P1-4: templates read data only from `$vm`, and `templates.no_vars_fallback` is strict with an empty baseline. Still open: 231 `require` / `include` by path; 166 static calls into plugin classes, mostly `Public_Api::manage_url` |
| DEL-6 | Medium | ~~`functions.php` is nearly dead but still loaded.~~ **Resolved in P2-4**: the file is deleted; the 28 rewrite tags are registered by `Infrastructure/Wordpress/Rewrite/Rewrite_Tag_Registrar`. Historical evidence: | `debug_to_console`, `log_trace` and `wp_get_current_url` have no production callers; the file also registers 28 rewrite tags on `init` (`:62-92`) and is required by `Plugin_Bootstrap.php:324` **[V]** |
| DEL-7 | Medium | DI wiring is concentrated in very large providers. | `Admin_Screens_Service_Provider` 1,196 lines; `Competition_Service_Provider` 1,148; `Admin_Service_Provider` 833; `Admin_Redirect_Url_Builder` 812 |
| DEL-8 | Low | An unescaped echo with a suppression. | `templates/account/message.php:45` echoes `$frame_source` into an iframe `srcdoc` under `phpcs:ignore EscapeOutput`; it needs sanitising or a documented trust boundary |
| DEL-9 | Low | Bootstrap 4 markup remains. | `templates/admin/players/players.php:42` uses `data-toggle`, `data-placement`, `data-html` |

Not `Admin_Display` debt: the 13 `Admin_*` root classes (`Admin_Cup`, `Admin_League`, `Admin_Tournament`, …) are `final readonly` bridges that only route to `Admin/Controllers/*`. Renaming them (`*_Screen_Bridge`) is cosmetic.

### 4.5 JavaScript and assets

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| JS-1 | Medium | No REST transport. Everything posts form-encoded to `admin-ajax.php`. | `src/js/config/ajax-config.js` **[V]**; no REST call found in `src/js` |
| JS-2 | Medium | Server-returned HTML is written with `innerHTML`. | 91 `innerHTML` assignments **[M]**, including `src/js/features/admin/admin-ajax.js:322` and `:578` (`response.responseJSON.data`) **[V]** |
| JS-3 | Low | jQuery leftovers. | `css/jquery/` ships jQuery UI 1.13.2; `jquery` 4.0.0 is still a devDependency; `.eslintrc.json` enables the jquery env and turns `no-undef` off; `Asset_Manager.php:191-212` prints a global `RacketManagerAjaxL10n` in an inline script **[V]** |

### 4.6 Tests, tooling and documentation

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| QA-1 | High | Tests run against stubs that are out of step with production. | See DEF-3. 708 unit test files against 15 integration files; no test uses a real database and CI has no MySQL service |
| QA-2 | Medium | CI does not enforce the project's own coding standard or type checks. **Done (2026-12-12):** `ci.yml` now has `phpcs` (changed PHP files only, `composer phpcs -- <paths>`), `phpstan` (`composer phpstan` with `phpstan-baseline.neon`) and `eslint` (`npm run lint`, ESLint 8) jobs. Remaining debt: full-tree PHPCS (15,434 errors, 1,371 warnings), the PHPStan baseline, 2 ESLint warnings; Qodana is not run. | Previously: `.github/workflows/ci.yml` ran PHPUnit, Jest and a SonarQube Cloud scan, and `codeql.yml` exists, but there was no PHPCS (`phpcs.xml.dist`), PHPStan, ESLint or Qodana step; ESLint was not installed |
| QA-3 | Medium | Stale guidance. **Done (2026-12-12):** the `docs/architecture.md` enqueue example is jQuery-free and mirrors `Asset_Manager`, its port and asset guidance is current, the `Layer_Rules.php` docblock points at this report for remaining debt and identifies itself as the live catalogue, and the `Ports_Location_Test.php` docblock lists `Domain/<Context>/Ports/` (docs and comments only). | `docs/architecture.md:277` still shows a `['jquery', 'jquery-ui-core']` enqueue; the docblock at `tests/Architecture/Rules/Layer_Rules.php:13` points at the November report's Appendix A.1; the docblock at `tests/Architecture/Ports_Location_Test.php:14-16` lists only `Domain/Ports/` and omits `Domain/<Context>/Ports/`. `.junie/guidelines.md` and the audit index in `docs/architecture.md` / `docs/archive/README.md` were refreshed alongside this report |

---

## 5. Deprecated functions and classes

- **None found** in `src/php`: `@deprecated` tags, `class_alias`, `get_page_by_title`, `date_i18n`, `strftime`, `FILTER_SANITIZE_STRING`, `utf8_encode`, `create_function`, `get_currentuserinfo`, `like_escape`, `mysql_*` (searched in `Infrastructure/` and `Repositories/`).
- **Not cleanly verified:** the same API search over `Admin/` and `templates/` returned unreliable results and should be re-run (§8).
- **Legacy usage that remains:**
  - `wp_redirect` rather than `wp_safe_redirect` in `Infrastructure/Wordpress/Portal/Portal_Page_Router.php:101,142`.
  - `add_option( 'racketmanager', …, '', 'yes' )` in `Activator.php:40` (empty deprecated parameter, string autoload flag).
  - Bootstrap 4 `data-toggle` attributes (DEL-9).
  - Calls to deleted plugin functions (DEF-1, DEF-2).

---

## 6. Roadmap

**Legend.** *Size* (T-shirt): XS < ½ day · S ≤ 2 days · M ≤ 1 week · L 1–3 weeks · XL > 3 weeks. *Complexity*: Low / Medium / High, reflecting risk, number of layers touched, behaviour change and sequencing needs. Ratings are relative estimates derived from the evidence in §3–§4 (counts and line numbers), not commitments. Done items show `—`.

### P0 — this week: correctness

P0 total: mostly XS/S, two M (P0-3, P0-7).

| Item | Action | Size | Complexity | Closes |
|---|---|---|---|---|
| P0-1 | Replace `get_currency_amount()` in the two payment templates with a formatted value on `$vm`. | S | Low | DEF-1 (Done, 2026-12-13) |
| P0-2 | Render the club invoice through the invoice presenter instead of `show_invoice()`. | S | Medium | DEF-2 (Done, 2026-12-13) |
| P0-3 | Delete the 41 plugin-function stubs from `tests/wp-stubs.php` and fix whatever then fails. | M | Medium | DEF-3, QA-1 (Done, 2026-12-13) |
| P0-4 | Use `%i` in `uninstall.php`; also remove the plugin's other options, transients and cron events. | S | Low | DEF-4 (Done, 2026-12-13) |
| P0-5 | Replace the CI smoke test with one that defines `ABSPATH`, loads the stubs and boots the container. | S | Medium | DEF-5 (Done, 2026-12-13) |
| P0-6 | Remove the no-op nonce call from `Get_League_Matches_Handler`. | XS | Low | DEF-6 (Done, 2026-12-13) |
| P0-7 | Add a strict rule that bare function calls in templates must resolve to a PHP, WordPress or declared function (Appendix B). | M | High | DEF-1, DEF-2 (Done, 2026-12-13) |
| P0-8 | Delete or rewrite the tests that still target `template-tags.php`. | XS | Low | §3 (Done, 2026-12-13) |

### P1 — next release: close the guardrail gaps

Add each rule in Appendix B as a ratchet and commit its baseline. P1 total: mostly M, Low–Medium complexity. Then:

| Item | Action | Size | Complexity | Closes |
|---|---|---|---|---|
| P1-1 | `Ajax_Registry` requires a nonce action and a capability at registration; trace the remaining controllers first. | — | — | INF-1 (Done) |
| P1-2 | One request source for AJAX, shortcodes and Admin bridges, in `Infrastructure/Wordpress/Request/`. | — | — | INF-2 (Done) |
| P1-3 | Move the 22 inline `<script>` blocks (in 22 templates) to ES modules driven by `data-action`. The 24 script-bearing templates include 2 external Stripe `src` tags, which are not counted. | — | — | DEL-4 (Done) |
| P1-4 | Remove the `?? $vars[...]` fallbacks. | — | — | DEL-5 (Done; 2026-12-13: the last `$vars[...] ??` fallbacks were removed and `templates.no_vars_fallback` now also flags `$vars[...]` on the left of `??`) |
| P1-5 | Stop writing `$GLOBALS`; inject `$wpdb` into repositories. | — | — | DEL-2, INF-3 (Done; strict `wpdb` injection with no fallback, guarded by `repositories.require_wpdb_injection` (Repositories and Infrastructure/Migration), `repositories.no_wpdb_connection_fallback` and `all.no_globals_rendering_state`; AJAX callback seams and event/league global reads removed) |
| P1-6 | Admin controllers and presenters type-hint Application ports, not `Services\*` classes. | L | Medium | APP-5 (done: Admin and Presentation depend on ports; `admin.no_concrete_services` and `presentation.no_concrete_services` are strict at zero) |
| P1-7 | ~~Move request DTOs and `Action_Result_DTO` to where Application may depend on them, or map them at the boundary.~~ **Done (2026-12-11):** `Action_Result_DTO`, `Admin_Message_Type`, the Draw/Overview/Draw-data DTOs and the 12 Competition/Fixture/Tournament request DTOs now live in `Application/<Context>/DTO` as pure DTOs; WordPress sanitising moved to Infrastructure factories (`Competition_Entry_Request_Factory`, `Tournament_Request_Factory`, Fixture factory). `application.no_outer_layer_imports` baseline cut from 60 to 13. **Fully done (2026-12-12):** `Option_Service`, root `RacketManager`, `Wp_Scheduler`, `Request_Context` and `Response` are replaced by `Option_Gateway_Interface`, `Site_Info_Interface`, `Scheduler_Interface`, pure query DTOs and `Json_Result`; `application.no_outer_layer_imports` is now strict at zero (baseline 60 -> 0). Docblock `Admin\*` references in Application ports were removed in the APP-3 follow-up (2026-12-12). | M | Medium | APP-3 |
| P1-8 | ~~Run PHPCS, PHPStan (with a baseline) and ESLint in CI, alongside the existing SonarQube Cloud scan.~~ **Done (2026-12-12):** `phpcs` (changed files), `phpstan` (baseline) and `eslint` jobs added to `ci.yml`. | M | Medium | QA-2 (Done) |
| P1-9 | ~~Refresh `docs/architecture.md` and the stale comments in the architecture tests.~~ **Done (2026-12-12):** jQuery-free enqueue example and current port/asset guidance in `docs/architecture.md`; `Layer_Rules.php` and `Ports_Location_Test.php` docblocks corrected (comments only). | XS | Low | QA-3 (Done) |

### P2 — version 11.0: dissolve `Services/`

P2 total: mostly L/XL, High complexity.

| Item | Action | Size | Complexity | Closes | Status |
|---|---|---|---|---|---|
| P2-1 | Split the mirror ports per use case; move the rules in APP-7 into Domain services or entity methods. | XL | High | APP-1, APP-2, APP-7 | **Done for APP-2 and APP-7 (2026-12-12)**; APP-1 remains open because concrete god services remain in `Services/`; the wider P2 goal is not yet complete. |
| P2-2 | Add translator, current-user, scheduler, logger and transaction-manager ports; route the remaining direct calls through the existing clock, option and settings ports. | L | High | APP-4, APP-6 | **Done 2026-12-13** (translation call sites remain in the ratchet baseline). |
| P2-3 | Replace `WP_Error` / `false` returns with exceptions or result objects.  | L | High | APP-8 | **Done 2026-12-14 for `WP_Error` behind Application ports** (typed `Validation_Failed_Exception` / `Not_Permitted_Exception` / `Database_Operation_Exception`); `Application/` has zero `WP_Error` returns and the ratchet baseline holds no `WP_Error` entries. Remaining debt: `Tournament_Service::add_tournament`/`update_tournament`/`set_tournament_information` and `Season_Service::create_season` still return `WP_Error` (no Application port), the `Services/` `return false` sites, and `Auth_Service` (`WP_User`, `is_wp_error()` on `wp_insert_user`, APP-4). |
| P2-4 | Retire the `RacketManager` singleton and `functions.php`; move the rewrite tags to `Infrastructure/Wordpress/`. | L | High | DEL-1, DEL-6 | **Done (2026-12-14):**  |
| P2-5 | Presenters become pure mappers over read models returned by query handlers. | M | Medium | DEL-3 | **Done (2026-12-14).** |
| P2-6 | Fold `Rest/`, `Cli/`, `Public/` and `Sports/` into `Infrastructure/`; move exceptions into their contexts. | M | Low | INF-7 | **Done (2026-12-14).** `Public/` was already gone. |
| P2-7 | One migration class per version, with a runner and typed failure reporting. | M | Medium | INF-5 | **Done (2026-12-14).** |
| P2-8 | Send notifications through domain events and the async queue. | M | Medium | APP-10 | **Done (2026-12-16)**, with the exceptions listed under APP-10 |

**P2-1 follow-up — remaining fat Application ports (at least 10 public methods; counts checked against source on 2026-12-12):** `League_Query_Service_Interface` (21), `Competition_Season_Config_Validator_Interface` (21; fluent-chain exception described in APP-2), `Club_Service_Interface` (20), `Finance_Service_Interface` (17), `Competition_Entry_Service_Interface` (17), `Club_Validator_Interface` (16), `Fixture_Service_Interface` (15), `League_Service_Interface` (14), `Tournament_Validator_Interface` (14), `Finance_Validator_Interface` (12), `Team_Service_Interface` (11), and `Fixture_Result_Manager_Interface` (10). Split these by consumer use case where their current contracts combine independently usable operations; the method count is a triage threshold, not a claim that every listed port is method-for-method with a concrete service.

### P3 — version 12.0: deepen the model

P3 total: mostly L/XL, Medium–High complexity.

| Item | Action | Size | Complexity | Closes |
|---|---|---|---|---|
| P3-1 | Replace setters with intention-revealing methods, starting with `Competition`, `Event`, `League` and `Fixture`. | XL | High | DOM-1 |
| P3-2 | Reference other aggregates by id; events carry ids and scalars. | L | High | DOM-2 |
| P3-3 | Move row mapping out of Domain into repository mappers. | L | Medium | DOM-3 |
| P3-4 | Record events on the remaining aggregates. | M | Medium | DOM-4 |
| P3-5 | Split repository ports into read and write; typed criteria and results. | L | Medium | DOM-5, INF-4 |
| P3-6 | Regroup Domain folders by context; rename `Event/` (eligibility). | M | Low | DOM-6 |
| P3-7 | Adopt id value objects and enums for result codes and competition types; take time from the clock port. | L | Medium | DOM-7 |
| P3-8 | Move the JS transport to REST with JSON; render from data, not server HTML. | XL | High | JS-1, JS-2 |
| P3-9 | Add real-database integration tests and a MySQL service in CI. | M | Medium | QA-1 |

---

## 7. Next steps

1. **Done (2026-12-14):** P0-1 to P0-8 are complete; the `Racketmanager\RacketManager` test stub was deleted and the full suite passes. P1 follow-ups are closed too; P2-4 removed the last `$GLOBALS['racketmanager']` write (`Plugin_Bootstrap::launch()`); `services.no_global_racketmanager` and `all.no_racketmanager_singleton` keep it gone.
2. Trace nonce, capability and ownership checks for the Account, Admin, Frontend, Tournament, Finance and Fixture AJAX controllers (INF-1). Done: documented in `docs/ajax-security-trace-2026-12.md`; central runtime enforcement via `Ajax_Request_Guard` and `Ajax_Registry` completed, asserted by `Ajax_Registration_Policy_Test.php`.
3. Appendix B ratchets: see P1 above (done).

---

## 8. Not verified

- Whether the `Unit` and `Integration` suites and the full Jest suite pass at `e87dce6`.
- Nonce coverage for every AJAX controller except Club, and capability / ownership checks for all of them: **traced**: all 60 actions migrated to explicit policies and enforced by `Ajax_Request_Guard` / `Ajax_Registry`; asserted in `Ajax_Registration_Policy_Test.php` (ownership checks recorded in trace).
- Deprecated WordPress API usage in `Admin/` and `templates/`; unescaped `echo` counts in templates; inline `style=` counts.
- Whether `Presentation/View_Models` expose Domain entities to templates (`$vm->league->…` graphs).
- Whether `Stripe\Exception` types escape the payment adapter.
- Which catch-all blocks in Application and Services swallow the error.
- `Event_Shortcode_Adapter` (only League and Tournament were read).
- `Admin.php` (675 lines), `Public_Api.php` (275) and `Activator.php` (205) were not read in full.

---

## Appendix A — Guardrail catalogue at `e87dce6`

**PHP (46, all strict)** — `tests/Architecture/Rules/Layer_Rules.php` **[A]**

- **Domain (10):** `domain.no_wpdb`, `domain.no_outer_layer_imports`, `domain.no_superglobals`, `domain.no_wordpress_functions`, `domain.no_util_static`, `domain.no_untyped_constructor`, `domain.no_lenient_from_object`, `domain.no_public_mutable_properties`, `domain.no_presentation_dtos`, `domain.no_stdclass`.
- **Application (9):** `application.no_wpdb`, `application.no_global_racketmanager`, `application.no_superglobals`, `application.no_concrete_repositories`, `application.no_presentation_imports`, `application.no_concrete_services`, `application.no_util_static`, `application.no_global_wp`, `application.no_request_parsing`.
- **Services and Repositories (8):** `services.no_wpdb`, `services.no_global_racketmanager`, `services.no_presentation_imports`, `services.no_concrete_repositories`, `services.no_superglobals`, `services.no_wordpress_hooks`, `repositories.no_service_imports`, `repositories.no_php_serialize`.
- **Cross-cutting (11):** `all.no_legacy_helper_calls`, `all.no_deprecated_helper_calls`, `all.no_deprecated_template_includes`, `all.no_get_instance_outside_bootstrap`, `all.no_alias_class_references`, `all.strict_types`, `all.no_extract`, `all.no_fallback_construction`, `all.no_literal_container_keys`, `all.no_literal_resolve_service`, `all.no_test_seams`.
- **Templates (5):** `templates.no_globals_or_db`, `templates.no_global_racketmanager`, `templates.no_do_shortcode`, `templates.no_legacy_helper_calls`, `templates.require_vm`.
- **Admin (2):** `admin.no_template_require`, `admin.no_admin_display_inheritance`.
- **Scanner (1):** `scanner.parse_error`.

Alongside the rule catalogue the suite also runs `Ports_Location_Test`, `Baseline_Integrity_Test`, the dead-code auditor and the support tests.

**JS / templates (3, all strict)** — `tests/js/architecture/support/rules.js` **[J]**: `js.jquery_reference`, `js.window_global_assignment`, `templates.inline_event_handler`.

## Appendix B — Proposed rules

Ids are suggestions. All start as ratchets except the first.

*Historical ratchet baseline counts recorded 2026-12-09 (`tests/Architecture/baseline.json`):*
- `admin.no_concrete_services`: 235 occurrences across 235 distinct keys
- `admin.no_superglobals`: 188 occurrences across 56 distinct keys (closed in P1-2)
- `all.no_globals_write`: 8 occurrences across 3 distinct keys
- `application.no_outer_layer_imports`: 60 occurrences across 60 distinct keys
- `application.no_wordpress_classes`: 50 occurrences across 32 distinct keys (companion to `application.no_wordpress_functions` for `WP_Error`, `WP_User`, `WP_Post`, `WP_Query`)
- `application.no_wordpress_functions`: 725 occurrences across 171 distinct keys
- `infrastructure.superglobals_only_in_request`: 43 occurrences across 29 distinct keys (closed in P1-2)
- `presentation.no_concrete_services`: 39 occurrences across 39 distinct keys
- `presentation.no_repository_ports`: 16 occurrences across 16 distinct keys
- `repositories.no_global_wpdb`: 25 occurrences across 25 distinct keys
- `templates.no_vars_fallback`: 842 occurrences across 806 distinct keys
Total historical PHP ratchet debt: 2,231 occurrences across 1,472 keys.

*PHP baseline after P2-5 (snapshot 2026-12-14, `tests/Architecture/baseline.json`; superseded by N-1):*
At that point, this baseline tracked 4 ratchet rules; 2 carried debt. The rules `repositories.no_global_wpdb` and `all.no_globals_write` were ratchets with zero entries. After N-1 (2026-12-16), these two rules are strict and the current catalogue has 60 strict / 2 ratchet; see `ddd-architecture-audit-2026-12-16.md`.
- `application.no_wordpress_functions`: 694 occurrences across 152 keys
- `application.no_wordpress_classes`: 3 occurrences across 2 keys (`Auth_Service` `WP_User` only; `WP_Error` is zero)
- `repositories.no_global_wpdb`: 0 occurrences across 0 keys
- `all.no_globals_write`: 0 occurrences across 0 keys
Total PHP baseline in the P2-5 snapshot: 697 occurrences across 154 keys (down from 713 across 170 after P2-3; was 1,118 across 552 after P1-4 and DEL-2/P1-5; the 'after P1-2' figures of 50/32 and 719/171 are superseded).
Jest ratchet debt (`tests/js/architecture/baseline.json`): `templates.no_inline_script`: 0 occurrences (strict, baseline is `{}`).

| Proposed id | What it forbids | Roadmap | Closes | Baseline (historical snapshot, 2026-12-09) |
|---|---|---|---|---|
| `templates.no_unresolved_function_calls` (strict) | A bare function call in a template that is not a PHP, WordPress or declared plugin function | P0-7 | DEF-1, DEF-2 | strict (0) |
| `application.no_outer_layer_imports` | `Infrastructure\*`, `Admin\*`, `Rest\*`, `Public\*` and the root `RacketManager` class in `Application/` | P1 | APP-3 | 0 (was 60; strict, P1-7 done) |
| `application.no_wordpress_functions` | WordPress runtime calls in `Application/` (translation, options, hooks, scheduling, URLs) | P1 | APP-4 | 725 |
| `application.no_wordpress_classes` | `WP_Error`, `WP_User`, `WP_Post`, `WP_Query` core classes in `Application/` | P1 | APP-8 | 3 (was 50; only `WP_User` in `Auth_Service`, `WP_Error` is zero) |
| `infrastructure.superglobals_only_in_request` (strict) | Superglobals in `Infrastructure/` outside `Wordpress/Request/` | P1 | INF-2 | 43 |
| `admin.no_superglobals` (strict) | Superglobals in `Admin/` | P1 | INF-2 | 188 |
| `admin.no_concrete_services` | Imports of `Services\*` classes in `Admin/` other than through Application ports | P1 | APP-5 | 235 (historical; now 0, strict after P1-6) |
| `presentation.no_concrete_services` | Imports of `Services\*` classes in `Presentation/` other than through Application ports | P1 | APP-5 | 39 (historical; now 0, strict after P1-6) |
| `presentation.no_repository_ports` (strict) | Repository ports injected into presenters (`Presentation/Presenters/`) | P1 | DEL-3 | 16 (historical; now 0, strict after P2-5) |
| `all.no_globals_write` | Assignments to `$GLOBALS[...]` outside the composition root | P1 | DEL-2 | 8 |
| `repositories.no_global_wpdb` | `global $wpdb` in `Repositories/` | P1 | INF-3 | 25 |
| `repositories.require_wpdb_injection` (strict) | Nullable (`?wpdb`, `wpdb\|null`, `null\|wpdb`) or defaulted `wpdb` constructor parameters in `Repositories/` and `Infrastructure/Migration/`, read from the AST (`Rule_Kind::FORBIDDEN_OPTIONAL_CONSTRUCTOR_PARAM_TYPE`, so multi-line and promoted parameters count) | P1 | INF-3 | 0 (strict) |
| `repositories.no_wpdb_connection_fallback` (strict) | Any dependency on `Wpdb_Connection` (import, FQN, static call) in `Repositories/` | P1 | INF-3 | 0 (strict) |
| `templates.no_inline_script` (Jest, strict) | `<script>` blocks in templates | P1 | DEL-4 | 0 (strict) |
| `templates.no_vars_fallback` (strict) | `?? $vars[...]` and bare-variable fallbacks in templates | P1 | DEL-5 | 842 (now strict, 0) |
| AJAX registration test | An action registered without a nonce action and capability | P1 | INF-1 | Done (`tests/Unit/Infrastructure/Wordpress/Ajax/Ajax_Registration_Policy_Test.php`) |
| `domain.no_generic_setters` | New `set_*` methods on entities | P3 | DOM-1 | P3 |
