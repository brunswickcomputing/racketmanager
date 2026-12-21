# DDD / Hexagonal Architecture Review — RacketManager (16 December 2026)

> **Supersedes `docs/ddd-architecture-audit-2026-12-09.md` for tracking open architectural debt.** The 9 December report is kept as the historical record (finding ids, rationale and its status notes); only a superseded note was added under its title. Cite its ids (`DEF-*`, `DOM-*`, `APP-*`, `INF-*`, `DEL-*`, `JS-*`, `QA-*`, `P0-*`…`P3-*`) in commits; this document gives the current status and the Now / Next plan.

**Date:** 2026-12-16  
**Scope at the original 16 December audit:** documentation only; no production code, test or baseline was changed then. **Status update:** N-6 and N-7 were delivered on 2026-12-19; current guardrail, APP-4 and fat-port statuses below include those deliveries, while earlier measurements remain dated snapshots.

---

## 1. Method and limits

Evidence tags:

- **[R]** — run on the date stated with the figure; post-audit N-6 and N-7 results are dated 2026-12-19.
- **[C]** — counted with `grep`/`wc`/a small script on the current tree; the counting definition is stated. Approximate.
- **[V]** — checked by reading the cited file and line.
- **[H]** — historical figure from the 9 December audit or its status notes. **Not re-verified.**

Commands run (original audit unless noted):

| Command | Result |
|---|---|
| `./vendor/bin/phpunit --testsuite Architecture` | original audit run: pass, 472 tests / 3,506 assertions, about 10 s (16 Dec) [R]; after N-6: pass, 556 tests / 3,797 assertions; after N-7: pass, 562 tests / 3,818 assertions (19 Dec) [R] |
| `npm test -- tests/js/architecture` | pass, 50 tests in 2 suites, under 2 s [R] |
| `composer phpstan` | no errors [R] |
| `./vendor/bin/phpcs --report=summary \| grep "A TOTAL"` | 7,487 errors, 1,004 warnings in 864 files, 4,268 auto-fixable [R] |

Not run as of the original 16 December audit: the `Unit` and `Integration` suites, ESLint, Qodana. The Unit and full PHPUnit suites were run after N-7; ESLint and Qodana remain unverified. Closures of P0, P1 and P2 findings are supported by the green guardrails and by the spot checks below; they were **not** each re-verified line by line. "Closed" below means "closed per the status notes and not contradicted by a spot check".

---

## 2. Guardrail state and reconciled counts

| Metric | 9 Dec audit | Now | Note |
|---|---|---|---|
| PHP rules in `Layer_Rules.php` | 61 (53 strict / 8 ratchet) | **71 rules (68 strict / 3 ratchet)** [R] (after N-7; **70 rules (68 strict / 2 ratchet) after N-6**, 65 strict / 5 ratchet before N-6) (69 rules, 65 strict / 4 ratchet, before N-12; 67 rules, 63 strict / 4 ratchet, before N-10; 68 rules, 64 strict / 4 ratchet, before N-11; 65 rules, 63 strict / 2 ratchet, before N-9; 64 rules, 62 strict / 2 ratchet, before the N-8 rule; 63 rules, 62 strict / 1 ratchet, before the N-4 rule; 60 strict / 2 ratchet, 62 rules, before N-2; 58 strict / 4 ratchet before N-1) (loaded `Layer_Rules::all()`, grouped by mode) | `grep RATCHET` over-counts: the docblock mentions it |
| Architecture suite | 467 tests / 3,452 assertions | **562 tests / 3,818 assertions** [R] (after N-7; **556 tests / 3,797 assertions after N-6**; 544 / 3,761 before N-12; 541 tests before N-11, assertion count not recorded; 511 / 3,653 before N-10 as previously recorded; 498 / 3,604 before N-9; 492 / 3,581 before the N-8 rule; 487 / 3,566 before the extra exact-name cases; 481 / 3,543 before the N-4 rule; 472 / 3,506 before N-2) | |
| Jest architecture | 41 tests | **50** [R] | .junie/guidelines.md fixed to 50 in this docs update |
| Baseline `application.no_translation_calls` | n/a | **now 0 keys / 0 occurrences, strict** after N-6 [R]; historical N-6 starting baseline: 116 / 651 (2026-12-18) | Added as a ratchet in N-4; at the N-6 start it overlapped `no_wordpress_functions` exactly, so the two baselines were never additive |
| Baseline `application.no_wordpress_functions` | n/a | Historical: 152 keys / 694 occurrences at the 16 December audit [C], then 116 / 651 after N-3/N-5; **now 0 / 0, strict** after N-6 [R] | At the 16 December audit: 123 files, 21 distinct functions; translation 651 (`__()` 641, `esc_html__()` 6, `_n()` 4); other 43 (16 in `Auth_Service`, 10 hooks, 8 tournament emails, 9 login/invoice queries) |
| Baseline `application.no_wordpress_classes` | n/a | 2 keys / 3 occurrences at this audit [C]; **now strict, 0** (N-3) | all `WP_User` in `Auth_Service` |
| Baseline combined | 154 keys / 697 | **now 0 / 0** for both rules; each is strict after N-6 | The 154 / 697 and 116 / 651 figures are historical snapshots from different stages. At N-6 start the two rules had overlapping, not additive, 116 / 651 baselines; both are now empty. |
| Zero-entry ratchets | n/a | `repositories.no_global_wpdb`, `all.no_globals_write` | flipped to strict by N-1 (delivered 2026-12-16) |
| JS baseline | `{}` | `{}` | |
| Full-tree PHPCS | 15,434 errors / 1,371 warnings | 7,487 / 1,004 [R] | CI runs changed files only |
| Unit test files | 708 | 745 [C]; 15 integration files | |

Definitions: *keys* are `"file|symbol"` entries per rule in `tests/Architecture/baseline.json`; *occurrences* are the summed counts.

---

## 3. Status of the 9 December findings

### 3.1 Closed (per status notes; guardrails green)

DEF-1 to DEF-6; INF-1, INF-2, INF-5, INF-7; DEL-1 to DEL-4, DEL-6; APP-2, APP-3, APP-5, APP-6, APP-7; QA-2, QA-3; roadmap items P0-1 to P0-8 and P1-1 to P1-9 (all marked done in the 9 December roadmap tables); P2-2 to P2-8. INF-5 (migration runner, P2-7) and INF-7 (folder moves, P2-6) were resolved on 2026-12-14. P2-1 is done for APP-2 and APP-7 only; APP-1 stays open. Spot checks run and passing: no `RacketManager.php` singleton file; no `$GLOBALS['racketmanager']` writes (strict rule); Admin and Presentation depend on ports (strict rules); rule catalogue intact.

### 3.2 Open or partial

| Id | Status | Current evidence |
|---|---|---|
| APP-1 | **Open, worse** | Lines [C]: `Competition_Entry_Service` 2,390; `Tournament_Service` 1,664; `Competition_Service` 1,450; `League_Service` 1,146; `Services/Fixture/Fixture_Result_Manager` 1,088 (audit 1,040); `Finance_Service` 1,004. Constructor and public-method counts not re-measured. |
| APP-4 | **Closed 2026-12-19 (N-6 delivered; both translation rules strict at zero)** | Historical 16 December measurement: 152 / 694 for `no_wordpress_functions`, including 651 translation calls [C]. **Update 2026-12-18 (N-4):** the approved translation policy is Option C; see `docs/adr-0001-translation-policy.md`. **Update 2026-12-19 (N-6 delivered):** all Application translation calls were removed; `application.no_wordpress_functions` and `application.no_translation_calls` are strict with zero baseline entries. The baseline at N-6 start was 116 keys / 651 occurrences for each overlapping rule. |
| APP-8 | **Partial** | **Update 2026-12-16 (N-2 delivered):** `WP_Error` no longer appears in `Services/`, `Admin/` or `Admin.php`; the producers now throw `Validation_Failed_Exception` and strict rule `services.no_wp_error` guards `Services/`. The list below is the historical audit finding.  `new WP_Error` in `Tournament_Service` (`add_tournament`, `save_tournament`, `update_tournament`, `set_tournament_information`), `Season_Service::create_season` and `src/php/Admin.php:614-622` (`schedule_player_ratings(): bool|WP_Error`, two producers). `is_wp_error` consumers: `Season_Action_Dispatcher:69`, `Tournament_Action_Dispatcher:72,106`, `Tournament_Information_Action_Dispatcher:61`, `Tournament_Service:470`, `Tournament_Admin_Controller:130`. `Player_Service:550` tests `wp_schedule_event`; it is not a producer. `return false`/`return null`: 136 in `Services/` and 46 in `Application/` (audit 136 / 36). `catch (Throwable\|Exception)`: 25 / 13 (as audit). `error_log(`: 10 / 0. See also `docs/wp-error-inventory-app-8.md`. |
| `Auth_Service` | **Open** | Lives at `src/php/Application/Login/Services/Auth_Service.php` (Application, not `Services/`; 284 lines). `is_wp_error( $user_id )` at `:66` on `wp_insert_user`. `WP_User` in code at `:18`, `:133`, `:255`. Holds 11 of the baseline's non-translation WordPress functions (16 occurrences) and all 3 `no_wordpress_classes` occurrences. `count_users` and `get_password_reset_key` are WordPress calls not covered by that function baseline. |
| APP-9 | **Open, reduced** | `array $args\|$data` parameters: 37 in `Application/` (audit 41), 49 in `Services/` (audit 85) [C]. |
| APP-10 | **Resolved (N-8, 2026-12-18)** | The 5 direct calls (`send_result_notification` in `Fixture_Result_Manager`, `send_result_error_notification` in `Results_Checker_Manager`, `notify_withdrawn_team` in `League_Service`) are now domain events handled by Application listeners; strict rule `services.no_direct_notification_calls` keeps `Services/` at 0 [R]. |
| Fat ports (P2-1 follow-up) | **Partly delivered (N-7, 2026-12-19)** | **N-7 delivered:** `League_Query_Service_Interface` (21), `Club_Service_Interface` (20) and `Finance_Service_Interface` (17) were split into 11 narrow ports of ≤ 10 methods (Finance 4, Club 4, League 3) and deleted. The live `ports.max_methods` baseline contains exactly 16 over-limit ports (method counts): Application ports — `Club_Validator_Interface` 17, `Team_Service_Interface` 11, `Competition_Entry_Service_Interface` 17, `Competition_Season_Config_Validator_Interface` 21, `Finance_Validator_Interface` 13, `Fixture_Service_Interface` 15, `League_Service_Interface` 14, `Tournament_Validator_Interface` 14; repository ports — `Competition_Repository_Interface` 16, `Event_Repository_Interface` 28, `League_Repository_Interface` 27, `League_Team_Repository_Interface` 21, `Fixture_Repository_Interface` 24, `Player_Repository_Interface` 19, `Team_Repository_Interface` 18, `Tournament_Repository_Interface` 21. The three large repository ports in X-11 are included; this live inventory excludes the split ports and `Fixture_Result_Manager` (10 is not over the threshold). |
| DOM-1 / P3-1 | **Open** | 469 `function set_*` in `Domain/` [C]. |
| DOM-2 / P3-2 | **Open** | `Tournament.php:137` holds `?Competition`; `set_competition` at `:851` [V]. |
| DOM-3 / P3-3 | **Open** | 130 `from_object`/`from_array` function lines in `Domain/` (unchanged) [C]. |
| DOM-4 / P3-4 | **Open** | `record_event` used only by `Fixture`, `Tournament_Entry`, `Invoice` (and the `Record_Events` trait) [C]. |
| DOM-6 / P3-6 | **Open** | 69 files in `Domain/DTO` [C]. |
| DOM-7 | **Resolved (N-10, 2026-12-18)** | Fixed: `domain.no_clock_reads` is strict with zero baseline. Was: About 10 clock reads: `Invoice.php:599`, `Abstract_Domain_Event.php:15`, `Date_Range.php:88`, `Tournament.php:320`, `Competition.php:1718,1751`, `Player_Age.php:32`, `User.php:446`, `Player.php:877`, `Championship_Rating.php:128`. Definition: `new DateTime*()` with no argument, `date`/`gmdate` with a constant format, `strtotime` relative to now. |
| INF-3 | **Open** | 173 `phpcs:ignore` lines in `Repositories/` (audit 129; definition may differ) [C]. |
| INF-4 | **Open** | `Club_Repository::find_all(): array\|int` (`:232`), `Team_Repository::find_all(): array\|int` (`:756`), `Charge_Repository::save(): int\|bool` (`:46`) [V]. |
| INF-6 | **Open** | `Tournament_Shortcode_Adapter` optional `?Competition_Service` at `:99`, `method_exists` at `:345,346,400,432` [V]. |
| INF-8 | **Open** | `global` reads in `Wp_Query_Vars` (4), `Competition_Request:159`, `Portal_Page_Router:112` (was `:114` at audit time; N-11 removed two lines above it), `Matches_Shortcode_Adapter:119`, `Plugin_Bootstrap:183`, `Activator:163` [V]. |
| INF-9 | **Resolved (N-15, 2026-12-18)** | Fixed: the Stripe webhook route at `Rest_Resources.php:313` accepts POST only (`WP_REST_Server::CREATABLE`); `Rest_Routes_Test::test_stripe_route_accepts_post_only` asserts the registered route method. Expected GET behaviour is inferred from the POST-only registration and WordPress core route matching (`WP_REST_Server::match_request_to_handler`: 404 `rest_no_route`, not 405); it is not covered by an executed integration test and no live request was checked. Was: the route accepted GET and POST [V]. |
| §5 leftovers | **Delivered (N-16, 2026-12-18)** | **Update 2026-12-18 (N-11 delivered):** `wp_redirect` sites → 0; `Portal_Page_Router` now calls `wp_safe_redirect( $url, 302 )` then `terminate()`, guarded by strict `all.no_wp_redirect` with zero baseline entries. N-16 delivered: `Activator.php:40` now calls `add_option( 'racketmanager', $options, autoload: false )`, asserted by `Activator_Add_Option_Test`. Historical: `wp_redirect` at `Portal_Page_Router.php:104,145` at audit time [V]. |
| DEL-5 | **Partial** | Template fallbacks/inline script work is closed per notes. The audit's 231 path `require` / 166 static-call figures **could not be reproduced** and are **historical, unverified**. N-9 (delivered) defines the AST counting rule and measures **555 include/require nodes** (`templates.no_path_require`, 342 baseline keys) and **371 static-call nodes** (`templates.no_static_call`, 151 baseline keys) across `templates/`; these replace 231 / 166. `Public_Api::` appears on 246 template lines (290 occurrences) [C]. |
| DEL-7 | **Open** | Providers [C]: `Competition_Service_Provider` 1,245; `Admin_Screens_Service_Provider` 1,241; `Admin_Service_Provider` 921. `Admin/Controllers/Admin_Redirect_Url_Builder` 812 lines. |
| DEL-8 | **Resolved (N-13, 2026-12-18)** | Fixed: `srcdoc` is `esc_attr`-escaped, double-quoted, `sandbox=""` + `referrerpolicy="no-referrer"`, no `phpcs:ignore`; covered by `Message_Shortcode_Handlers_Test::test_message_template_escapes_hostile_message_body`. Was: `templates/account/message.php:45` echoes `$frame_source` into `srcdoc` under `phpcs:ignore` [V]. |
| DEL-9 | **Resolved (N-14, 2026-12-18)** | Fixed: the placeholder tooltip (`data-toggle`/`data-placement`/`data-html` and the untranslated `title="Tooltip on left"`) was removed from the Filter button in `templates/admin/players/players.php`; `grep -rn 'data-toggle\|data-placement' templates` → 0; covered by `Players_Template_Bootstrap_Attributes_Test::test_players_template_has_no_bootstrap_4_data_attributes`. Was: `templates/admin/players/players.php:42` used Bootstrap 4 `data-toggle`/`data-placement`/`data-html` [V]. |
| JS-1 | **Open** | Every `fetch(` in `src/js` goes to `getAjaxUrl()` (admin-ajax); no REST call exists [C]. |
| JS-2 | **Open** | 97 `innerHTML =` assignments (audit 91) [C]. |
| JS-3 | **Open** | `jquery` ^4.0.0 still in `package.json`; `css/jquery/` present [V]. |
| QA-1 | **Open** | No `mysql` in `.github/workflows/ci.yml`; integration tests (15 files) use no real database [C]. |
| P3-5, P3-7, P3-8, P3-9 | **Open** | Not individually re-measured; carried from the audit [H]. |

---

## 4. Plan conventions

Size: **S** ≤ 1 day, **M** 2–4 days, **L** 1–2 weeks, **XL** more than 2 weeks. Complexity: **Low / Med / High** (risk of behavioural regression and breadth of callers). Every exit criterion is a guardrail rule or a count with a stated definition. "Baseline" means `tests/Architecture/baseline.json`; shrink it only with `RM_ARCH_UPDATE_BASELINE=1`, run twice for no diff.

---

## 5. Now (current sprint): cheap wins and finishing P2

| # | Finding | Action | Size | Complexity | Exit criterion / guardrail |
|---|---|---|---|---|---|
| N-1 (**Delivered 2026-12-16**)| Guardrails | Flip `repositories.no_global_wpdb` and `all.no_globals_write` to `Rule_Mode::STRICT` (zero baseline entries) | S | Low | `Layer_Rules.php` shows 60 strict / 2 ratchet; Architecture suite green; `Baseline_Integrity_Test` green |
| N-2 (**Delivered 2026-12-16**) | APP-8 | Replace `WP_Error` with typed exceptions in `Tournament_Service::add_tournament`, `save_tournament`, `update_tournament`, `set_tournament_information`, the private `validate_tournament()` (returns `bool` or `WP_Error`) (`Tournament_Service:517,533`), `Season_Service::create_season` and `Admin::schedule_player_ratings`; update the consumers: `Tournament_Information_Action_Dispatcher:61` (`is_WP_Error`), `Tournament_Admin_Controller:323,331` (`WP_Error $error` parameter) and the `is_wp_error` callers listed in §3.2 | M | Med | `grep -rnw "WP_Error" src/php/Services src/php/Admin src/php/Admin.php` returns 0, docblocks and `use WP_Error` imports included (the lower-case `is_wp_error()` check on `wp_schedule_event` in `Player_Service:550` is legitimate and not matched). **New rule** `services.no_wp_error` (strict): AST scan of `Services/` (including `Services/Admin/`) for any `WP_Error` class reference (`new`, type hint, `instanceof`, `use`); it does not ban the `is_wp_error()` function. `Admin.php` and `Admin/Controllers/` are outside that scope and are covered by the grep only |
| N-3 (**Delivered 2026-12-17**) | APP-8 / APP-4 | Move **all** `Auth_Service` WordPress calls behind ports: `User_Account_Gateway_Interface` for registration, email validation (`is_email`), account checks, password generation/notification, user counts and reset keys (`count_users`, `get_password_reset_key`); translate `WP_User`/`WP_Error` to a typed result or exception at the boundary. Use a URL/redirect port for `home_url`, `admin_url`, `wp_validate_redirect` and a capability port for `user_can`. **At N-3 start (historical):** 11 non-translation functions / 16 occurrences (`home_url` 4, `admin_url` 2, `user_can` 2, 1 each for the other eight) plus 2 `__()` | L | Med | `application.no_wordpress_classes` baseline 2 / 3 → 0 and the rule flips to strict; all `Auth_Service` keys in `no_wordpress_functions` go from 16 non-translation occurrences to 0 (the 2 `__()` follow N-4/N-6); `count_users` and `get_password_reset_key` also leave Application. No new rule |
| N-4 (**Delivered 2026-12-18**: decision only, ADR `docs/adr-0001-translation-policy.md`; conversion is N-6) | APP-4 | **Decide translation policy** (ADR in `docs/`). Option A: permanently allow only the existing `__()`, `esc_html__()`, `_n()` calls **for `application.no_wordpress_functions`**, by adding a rule-id-scoped exact-name skip to `Rule_Evaluator::forbidden_function_calls()` before glob matching; leave `Layer_Rules::WORDPRESS_FUNCTIONS` and the strict `domain.no_wordpress_functions` unchanged (see guardrail specification below). Option B: `Translator_Interface` in `Application/Ports/`. Trade-off: `wp i18n make-pot` extracts only its built-in WordPress functions and has no custom keyword option, so strings passed to a wrapper are not extracted (the repo has no make-pot script; `racketmanager.pot` has 470 `msgid`s). B therefore needs one of: literal `__()` calls kept in an outer-layer caller (adapter, presenter or mail template, outside `Application/`), with Application receiving already-translated strings or message keys (if the literal `__()` stays inside `Application/` this is Option A, not B); a different extractor such as `xgettext --keyword=…`; or a custom WP-CLI extractor. A leaves WordPress translation calls in Application. **Resolved as Option C (approved, ADR in §5.1):** error enums mapped to literal `__()` messages in presenters, remaining strings moved to presenters or mail templates, no `Translator_Interface`. A/B are historical alternatives only. | S (decision) | Med | **Met 2026-12-18:** ADR `docs/adr-0001-translation-policy.md` accepted, Option C; the A/B branches in the original proposal are superseded. The msgid-preservation check belongs to N-6; its token-based approximation is recorded under the ADR's Step 4 record, while a genuine `make-pot` comparison remains unverified (see §7) |
| N-5 (**Delivered 2026-12-17**) | APP-4 | Remove the **27 non-translation occurrences outside `Auth_Service`**: 10 `do_action`/`apply_filters` through an event/filter port; 8 `esc_html`/`esc_url` calls in `Send_Tournament_*` email handlers to presenters or mail templates; 7 in `Get_Login_Form_Handler` (`esc_url_raw` ×3, `esc_url`, `home_url`, `wp_specialchars_decode`, `wp_validate_redirect`) and 2 in `Get_Invoice_Handler` (`wp_login_url`, `wp_specialchars_decode`). Reuse N-3's URL/redirect port (including the login URL); put output escaping in the presenter and decoding/normalisation at the adapter/presenter boundary. N-3 owns the other 16, not this item | L | Med | Non-translation occurrences outside `Auth_Service` 27 → 0; together with N-3, all non-translation occurrences 43 → 0. **At N-6 start (historical):** after N-3/N-5 the baseline was 116 keys / 651 translation occurrences; N-6 converted those 651 → 0 and both translation rules are now strict. **Historical alternatives, superseded by N-4:** Option A excluded translations before N-3/N-5; Option B retained the 694 baseline until N-6. **Delivered 2026-12-17:** the 27 non-translation occurrences outside `Auth_Service` are now 0 (10 hook calls via `Event_Dispatcher_Interface` / `Filter_Gateway_Interface`, 8 escapes moved to the email templates, 9 login/invoice calls via `Redirect_Gateway_Interface`); with N-3 the non-translation total is 43 → 0, and 25 baseline entries were removed with none added. |
| N-6 (**Delivered 2026-12-19**: `application.no_wordpress_functions`, `application.no_translation_calls` strict at zero; `application.no_wordpress_heavy_class` also flipped to strict at its empty baseline) | APP-4 (Option C, `docs/adr-0001-translation-policy.md`) | Convert Application translation calls by context to error codes or presenter/mail-template messages using the §5.1 migration. | L (incremental, per bounded context) | Med | **Met 2026-12-19:** the 651 translation occurrences at N-6 start → 0 in Application; both translation rules are strict, the heavy-class rule is also strict, and no baseline entries remain for these rules |
| N-7 (**Delivered 2026-12-19**) | Fat ports (P2-1 follow-up) | Split by consumer use case: `League_Query_Service_Interface` (21), `Club_Service_Interface` (20), `Finance_Service_Interface` (17); no new methods on existing ports | L | Med | Each resulting port ≤ 10 methods. **New rule** `ports.max_methods` (ratchet, threshold 10, baseline = remaining ports) |
| N-8 (**Delivered 2026-12-18**) | APP-10 | Move `send_result_notification` (`Fixture_Result_Manager:312,659`), `Results_Checker_Manager:99,154` and `notify_withdrawn_team` (`League_Service:1094`) to domain events with async listeners | M | Med | The 5 direct calls → 0; **new rule** `services.no_direct_notification_calls` (strict) or equivalent AST rule. **Delivered 2026-12-18.** |
| N-9 (**Delivered 2026-12-18.**)| DEL-5 | Counting rule: one violation per AST `include`/`include_once`/`require`/`require_once` node (literal or dynamic target) and one per static call node (named or variable class, `$c::m()`) in files under `templates/`. Split into two ratchets because the evaluator takes one rule kind per rule: `templates.no_path_require` (555) and `templates.no_static_call` (371), baselines committed (sum occurrence values, not keys). Original: Define the counting rule (AST: `include`/`require` expressions and static calls inside `templates/`) and measure it; make it a ratchet | M | Low | **New rule** `templates.no_path_require` (ratchet) with a committed baseline; the measured count replaces 231 / 166 in the next review |
| N-10 (**Delivered 2026-12-18**) | DOM-7 | Add rule: no clock reads in `Domain/`; inject `Clock_Interface` or pass `DateTimeImmutable` | S (rule) + M (fix 10 sites) | Low | Rule added as ratchet with measured baseline, driven to 0, now strict with empty baseline (`domain.no_clock_reads`); sites listed in §3.2 → 0 |
| N-11 (**Delivered 2026-12-18**) | §5 | Add rule banning `wp_redirect` in `src/php`; replace `Portal_Page_Router.php:104,145` with `wp_safe_redirect` + `exit` | S | Low | **New rule** `all.no_wp_redirect` (strict); 2 → 0; `Portal_Page_Router` now calls `wp_safe_redirect( $url, 302 )` then `terminate()`, no baseline entries (catalogue 69 rules, 65 strict, 4 ratchet) |
| N-12 (**Delivered 2026-12-18**) | APP-4/§5 | Add rule for `Auth_Service`-style WordPress-heavy classes: ratchet `application.no_wordpress_heavy_class` counting non-translation WordPress function calls per Application class (translation calls excluded; threshold 5) | S | Low | Rule added as ratchet (`MAX_FUNCTION_CALLS_PER_CLASS`, threshold 5, translation functions excluded). Baseline taken from its real output is empty: no Application class has more than 5 non-translation WordPress calls (`Auth_Service` has only two `__` calls, excluded; all 651 `application.no_wordpress_functions` occurrences are translation calls). New heavy classes fail immediately |
| N-13 (**Delivered 2026-12-18**) | DEL-8 | Replace the `message.php` `srcdoc` iframe echo with escaped content or a sandboxed iframe | S | Low | `phpcs:ignore` removed from `templates/account/message.php`; test renders escaped output; delivered: `srcdoc="<?php echo esc_attr( ... ); ?>"` with `sandbox=""` and `referrerpolicy="no-referrer"`, covered by `Message_Shortcode_Handlers_Test::test_message_template_escapes_hostile_message_body` (the `esc_attr` test stub gained an opt-in `wp_stubs_esc_attr_callback` hook; the test enables WordPress-equivalent `ENT_QUOTES` escaping) |
| N-14 (**Delivered 2026-12-18**) | DEL-9 | Replace `data-toggle`/`data-placement` with Bootstrap 5 `data-bs-*` in `players.php` | S | Low | Delivered by removal, not conversion: the placeholder tooltip on the Filter button (`data-toggle`, `data-placement`, `data-html`, untranslated `title="Tooltip on left"`) was deleted; no JS in `src/js` initialised it. `grep -rn 'data-toggle\|data-placement' templates` → 0. Guarded by `Players_Template_Bootstrap_Attributes_Test::test_players_template_has_no_bootstrap_4_data_attributes` (case-insensitive check for `data-toggle`, `data-placement` and `data-html`). No baseline entries added. |
| N-15 (**Delivered 2026-12-18**) | INF-9 | Restrict the Stripe webhook route to `CREATABLE` | S | Low | Delivered: `Rest_Resources.php:313` registers POST only; `Rest_Routes_Test::test_stripe_route_accepts_post_only` asserts the registered `methods === WP_REST_Server::CREATABLE`. A GET is not registered; the expected response (404 `rest_no_route`, not 405) is inferred from WordPress core route matching and is not covered by an executed integration test. |
| N-16 (**Delivered 2026-12-18**) | §5 | `Activator::add_option` clean-up only (redirects are N-11) | S | Low | `Activator.php:40` no longer calls `add_option( 'racketmanager', …, '', 'yes' )` with the deprecated empty parameter; the call uses the named argument `autoload: false` (a positional third `false` would set the deprecated slot); `Activator_Add_Option_Test` asserts it |

**Option A guardrail specification (fallback only, rejected by `docs/adr-0001-translation-policy.md`; not implemented):** `Rule_Evaluator::forbidden_function_calls()` currently tests each call and its `function_exists()` fallback with `Name_Pattern::matches_any()`; it has no exclusion syntax. Add an exact-name filter for the three names above, applied **only** when `$rule->id` is `application.no_wordpress_functions`, before checking either candidate against the patterns. Keep the shared `WORDPRESS_FUNCTIONS` constant, including `__`, `_n` and `esc_*`, unchanged: removing explicit names would weaken Domain and `esc_*` would still match all six `esc_html__()` calls. Add `Layer_Rules_Test` positive/negative snippets: `__()` and `esc_html__()` still violate strict `domain.no_wordpress_functions`; `__()`, `_n()` and `esc_html__()` are allowed by the Application rule; `esc_html()`, `esc_url()` and `wp_login_url()` are still flagged there. If a new translation function is desired later, update the ADR and exact-name tests rather than broadening the exception silently. This is future guardrail work, **not** a production or test change in this review.

**Dependency note (N-3 / N-4 / N-5 / N-6):** N-3's URL/redirect port preceded N-5's query-handler move. The translation decision preceded N-6 and determined N-5's total-baseline target; N-2, N-3, N-11 and N-5's non-translation work could start beforehand. **Resolved:** N-4 chose Option C (`docs/adr-0001-translation-policy.md`), and N-6 delivered that conversion on 2026-12-19; Option A remains a fallback only and Option B is rejected.

### 5.1 ADR (approved): N-4 translation policy, Option C (error codes, presentation-layer messages)

**Status:** Accepted. Approved 2026-12-17 and published as the standalone ADR `docs/adr-0001-translation-policy.md` on 2026-12-18 (N-4 delivered; the ADR is the authoritative text and this section records the original decision). **Update 2026-12-19:** N-6 is delivered; both translation rules are strict at zero and the Application baseline entries are empty.

**Context (16 December snapshot).** `application.no_wordpress_functions` had 694 occurrences, 651 of them translation calls (`__()` 641, `esc_html__()` 6, `_n()` 4). `wp i18n make-pot` extracts only literal calls to its built-in functions, so a wrapper such as `Translator_Interface::t()` hides strings from extraction. N-2 and N-3 already replaced `WP_Error` with typed exceptions and result objects (APP-8). At N-6 start, after N-3/N-5, the baseline was 116 keys / 651 occurrences; it is now zero.

**Decision.**

1. `Application/` and `Domain/` contain no translation calls. Failures and validation problems are reported with a typed exception or result object carrying a backed enum code plus scalar context (for example `Tournament_Error::NAME_REQUIRED`, context `['max' => 5]`).
2. The outer layer (presenter, REST/AJAX/admin adapter, mail template) maps each code to a literal `__( '…', 'racketmanager' )` message. Literal calls stay in the outer layer, so `make-pot` needs no change.
3. Strings that are not errors (labels, notices, email subjects and bodies) move to presenters or mail templates. Application returns data, not prose.
4. **Rejected:** the generic `Translator_Interface` (it needs a custom extractor and leaves 651 call sites to wrap), and Option A (it keeps WordPress calls in `Application/`). The Option A guardrail specification above is kept only as a fallback if the rule cannot reach zero.

**Conventions.**

- Enums live in `Domain/<Context>/` when the rule is a domain rule, or `Application/<Context>/` for use-case failures. They are named `<Context>_Error`, are string-backed, and use stable `snake_case` values that are never shown to users.
- Exceptions carry `code` (enum) and `context` (`array<string, scalar>`) and no message text. Domain events and exceptions hold ids and scalars only (DOM-2).
- Presenters map with an exhaustive `match` of literal `__()` strings. A dynamic `__( $code->value )` is forbidden because it is not extractable. Parameters use `sprintf()` and plurals use `_n()` in the presenter.
- Mapping is total: a unit test per enum iterates `Enum::cases()` and asserts each has a non-empty message.
- Nonce, capability and escaping stay in the driving adapter or presenter (DEF-6). Output escaping uses `esc_html()` there, which also serves N-5.

**Migration (N-6, completed 2026-12-19).** The conversion was completed per bounded context, starting with the handlers touched by N-2 and N-3 (`Auth_Service`'s 2 `__()`, then tournament, season and entry validation):

1. Call sites were classified as errors or validation (enum), labels or notices (presenter), or email content (mail template).
2. Enum cases, throw/result sites, presenter mappings and their tests were added.
3. The required genuine `wp i18n make-pot` before/after check could not be completed; the WP-CLI failure and token-based approximation are recorded in the ADR and §7. The approximation found identical msgid sets but is not equivalent to `make-pot`.
4. The baseline was regenerated after removing debt; Architecture regeneration was run twice with no diff.

**Guardrail.** No rule change was needed for the decision. Historical progression: `application.no_wordpress_functions` had 694 occurrences at the 16 December audit; N-3/N-5 removed the 43 non-translation occurrences, leaving 116 keys / 651 translation occurrences at N-6 start. **Delivered 2026-12-19:** `application.no_translation_calls` (added in N-4 for `__`, `_e`, `_n`, `_x`, `esc_html__`, `esc_attr__`, `esc_html_e`) and `application.no_wordpress_functions` both have zero baseline entries and are strict; the additional `application.no_wordpress_heavy_class` rule was also flipped to strict at its empty baseline.

**Consequences.** Positive: Application stays free of WordPress and locale concerns, the same error renders as REST, AJAX, admin or mail, tests assert enum cases instead of English text, and `make-pot` tooling is untouched. Negative: the migration was not mechanical (messages required enum cases, throw sites and mappings), and parameterised and plural messages needed structured context. N-6 was delivered on 2026-12-19.

---

## 6. Now / Next / Later plan (revised 2026-12-19, after N-1 to N-16)

All Now items N-1 to N-16 are delivered, so the sprint list in §5 is historical. The latest delivered change is `01abb02` (reset-password failures now return structured errors from `Account_Ajax_Adapter` to `login-page.php`, with Jest and PHPUnit coverage); it affects no guardrail count.

**Ordering constraint (revised):** X-1 (real-database CI, QA-1) is **not** a dependency of decomposing god services (X-3). X-3 proceeds on the existing unit and architecture suites; each split must keep those green and add focused unit tests for moved behaviour. X-1 runs as an independent parallel track; where a repository it covers is touched by a split, its real-SQL tests are an extra safety net, not a gate. The earlier rule that QA-1 must precede X-3 is withdrawn.

### 6.1 Plan

| Horizon | Items | Rationale |
|---|---|---|
| **Now** | **X-3** start: `Competition_Entry_Service` (2,390 lines) first, one service per PR set; **X-11** (shrink the 16 over-limit ports, starting with those X-3 touches); **X-2** (repository return types); **X-6** (provider and redirect-builder splits); **X-1** as a parallel, non-blocking track | God services are the largest open debt (APP-1, worse). Port splitting accompanies handler extraction. X-2 and X-6 are small, low-risk wins |
| **Next** | **X-3** continues (`Tournament_Service`, `Competition_Service`, `League_Service`, `Fixture_Result_Manager`, `Finance_Service`); **X-13** (typed commands replacing `array $args\|$data`, per extracted handler); **X-4** (`Query_Builder`, `%i`); **X-17**; **X-15** | Typed commands are cheapest when written as services are dissolved. X-4 benefits from X-1 where available |
| **Later** | **X-5** (template renderer, 555 / 371 baselines); **X-7** to **X-10** and **X-12** (domain model deepening); **X-14** (REST transport); **X-16** (remove jQuery) | Large, cross-cutting changes best done once services are decomposed |

Each X item below keeps its id, size and exit criterion; only the horizon and the X-1 / X-3 ordering changed.

| # | Finding | Action | Size | Complexity | Exit criterion / guardrail |
|---|---|---|---|---|---|
| X-1 | QA-1 / P3-9 | Add a MySQL service to `.github/workflows/ci.yml`, a `Database_Test_Case` with schema bootstrap, and real-database tests for the busiest repositories (`Fixture`, `League`, `Competition`, `Tournament_Entry`, `Charge`/`Invoice`) | L | High | CI job green with `mysql` service; at least 5 repositories covered by tests running real SQL; CI check (not a `Layer_Rule`): the workflow runs the DB-backed test group and fails if fewer than 5 DB-backed test classes execute |
| X-2 | INF-4 | Tighten repository return types: `Club_Repository::find_all`, `Team_Repository::find_all`, `Charge_Repository::save`, then the rest | M | Med | 0 `array\|int`/`int\|bool` union return types in `Repositories/`; **new rule** `repositories.no_union_scalar_returns` (ratchet) |
| X-3 | APP-1 / P2-1 | (No dependency on X-1.) Dissolve god services into per-use-case handlers in `Application/`. Order: `Competition_Entry_Service` (2,390), `Tournament_Service` (1,664), `Competition_Service` (1,450), `League_Service` (1,146), `Fixture_Result_Manager` (1,088), `Finance_Service` (1,004). One work item per service, each a separate PR set. | XL overall (each service L) | High | **New rule** `services.max_class_lines` (ratchet, cap 800, baseline = the six above); each dissolved service ≤ 300 lines or deleted; every new handler that writes to more than one repository depends on `Transaction_Manager_Interface` (keeps APP-6 closed); `Services/` top-level `*.php` total lines (currently 12,597 [C]) trending to 0 |
| X-4 | INF-3 | Adopt `Query_Builder` and `%i`; remove blanket `phpcs:ignore WordPress.DB.PreparedSQL` | L | Med | `phpcs:ignore` lines in `Repositories/` 173 → 0 (definition: lines containing `phpcs:ignore` under `src/php/Repositories`); **new rule** `repositories.no_blanket_phpcs_ignore` (ratchet) |
| X-5 | DEL-5 | Replace path `require` in templates with a template renderer | L | Med | Count from N-9 → 0; rules `templates.no_path_require` and `templates.no_static_call` both strict (baselines 555 / 371 → 0) |
| X-6 | DEL-7 | Split `Competition_Service_Provider` (1,245), `Admin_Screens_Service_Provider` (1,241), `Admin_Service_Provider` (921) per context; split `Admin_Redirect_Url_Builder` (812) | M | Low | **New rule** `infrastructure.max_provider_lines` (ratchet, cap 500) with the three as baseline → 0 |
| X-7 | DOM-1 / P3-1 | Replace setters with intention methods, starting with `Fixture` then `Competition` | XL | High | `function set_*` in `Domain/` 469 → under 300 at 12.0 milestone; **new rule** `domain.no_new_setters` (ratchet on setter count per class) |
| X-8 | DOM-2 / P3-2 | Reference aggregates by id (`Tournament::$competition`) and keep events to ids and scalars | L | High | 0 aggregate-typed properties on entities in the chosen contexts; **new rule** `domain.no_aggregate_references` (ratchet) |
| X-9 | DOM-3 / P3-3 | Move `from_object`/`from_array` mapping to repositories | L | Med | 130 → 0 lines in `Domain/`; `domain.no_lenient_from_object` extended |
| X-10 | DOM-4 / P3-4 | Record domain events for significant state changes beyond `Fixture`, `Tournament_Entry`, `Invoice` | L | Med | `record_event` users 3 → at least 6 aggregates; each event has a test |
| X-11 | DOM-5 / P3-5 | Split repository ports into read and write (`Event` 28, `League` 27, `Fixture` 24) | L | Med | Each port ≤ 12 methods; `ports.max_methods` (N-7) baseline shrinks |
| X-12 | DOM-6 / P3-6, P3-7 | Move `Domain/DTO` (69 files) into contexts; introduce value objects for ids, scores, dates | L | Med | `Domain/DTO` files 69 → 0; `?int $id` properties on `Player`, `Team`, `Club`, `Fixture` replaced by `*_Id` value objects (count → 0); status/type string literals in `Domain/` (about 27 [H]) → 0 via enums |
| X-13 | APP-9 | Replace loose `array $args\|$data` with typed commands | L | Med | 37 (Application) + 49 (Services) → 0 (definition: parameters named `$args`/`$data` typed `array`) |
| X-14 | JS-1 / P3-8 | Add a REST transport for client calls and migrate AJAX endpoints | XL | High | `fetch` calls to `getAjaxUrl()` → 0 in migrated features; **new Jest rule** `js.no_ajax_url_fetch` (ratchet) |
| X-15 | JS-2 | Replace `innerHTML =` of server HTML with JSON rendering | L | Med | 97 → 0 (`grep -rn "innerHTML *=" src/js`); **new Jest rule** `js.no_inner_html_assignment` |
| X-16 | JS-3 | Remove jQuery dependency and `css/jquery/` | M | Med | `jquery` absent from `package.json`; `js.jquery_reference` baseline stays `{}` |
| X-17 | INF-6, INF-8 | Remove optional `?Competition_Service` and `method_exists` in `Tournament_Shortcode_Adapter`; replace `global` reads with request parsers | M | Low | 0 `global` statements outside Activator/Bootstrap allow-list; **new rule** `infrastructure.no_global_reads` |

---

## 7. Risks

- Counts marked [C] are regex-based; re-measure before committing to sizes.
- Splitting god services without real-database tests (X-1) can break SQL behaviour no unit test exercises. Accepted: X-1 is not a prerequisite of X-3. Mitigate with behaviour-preserving moves (no query rewrites), unit tests for moved logic, and landing X-1 coverage early as capacity allows.
- N-6 (APP-4) is delivered: both Application translation rules are strict at zero. A true `wp i18n make-pot` before/after comparison remains unverified because WP-CLI 3.0.1 crashes in its bundled PHP-Parser on this PHP 8.4 codebase; the token-based approximation recorded in the ADR found 2,124 unique msgids before (8c95443) and after (HEAD), with identical sets. Re-run a genuine `make-pot` comparison when the WP-CLI/PHP-Parser incompatibility is resolved.
- DEL-5 counts are now defined by N-9 (555 include/require, 371 static calls); the audit's 231 / 166 are superseded.
- Appendix B rule names above are proposals; confirm id prefixes match the test class that owns them (`Layer_Rules.php`).

## 8. Not verified

DEF-*, INF-1/2, APP-2/3/5/6/7, QA-2/3 and P2-2…P2-8 closures beyond the green guardrails and listed spot checks; constructor/public-method counts of god services; P3-5/7/8/9 specifics; ESLint. Full PHPUnit and Architecture suites were run after the original audit; see the N-6 status update and ADR for the results and the remaining `make-pot` limitation.
