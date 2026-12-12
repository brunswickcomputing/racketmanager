# DDD / Hexagonal Architecture Audit — RacketManager (December 2026 Post-Merge)

> **Supersedes `docs/ddd-architecture-audit-2026-12.md` for the purpose of tracking architectural debt and layer invariants.** This report is the active source of truth for RacketManager's architectural invariants, layer boundaries, and remaining technical debt following the integration of the 9.7.0 legacy branch merge across commits `2cb2682` through `7bc8937`. The October 2026 (`docs/ddd-architecture-audit-2026-10.md`), November 2026 (`docs/ddd-architecture-audit-2026-11.md`), and December 2026 pre-merge (`docs/ddd-architecture-audit-2026-12.md`) audits remain preserved as historical records of prior remediation cycles.

**Date:** 2026-12-05  
**Plugin version:** 10.0.0 (`racketmanager.php`, `Requires PHP: 8.4`)  
**Toolchain:** PHP 8.4.27 · PHPUnit 13.4.6 · nikic/php-parser 5.9.0 · Jest 30.4.0 · esbuild  
**Tree audited:** commit `7bc8937` (post-merge HEAD, clean working tree)  
**Historical range analysed:** commits `2cb2682` through `7bc8937` (35 commits: 34 non-merge + 1 dependabot merge; 733 files changed repository-wide: +41,579 / −17,977 lines; 359 PHP files touched in `src/php/` across 26 commits: +19,088 insertions, -10,830 deletions)  
**Scope:** `src/php/` (1,253 files: `Application/` 424, `Domain/` 240, `Admin/` 153, `Infrastructure/` 120, `Services/` 118, `Presentation/` 82, `Repositories/` 58, `Exceptions/` 48, root files 4, `Rest/` 3, `Cli/` 1, `Sports/` 1, `Public/` 1), `template-tags.php` (68 declared procedural functions: 66 unconditional + 2 guarded), `templates/` (307 PHP template files, 331 total files), `src/js/` (106 JS source files, 108 total files).  
**Test count:** 8,849 PHPUnit tests across 3 suites (`Architecture` 323, `Integration` 113, `Unit` 8,413; 101,706 assertions; full suite green). Jest: 41 architecture tests across 2 suites (`tests/js/architecture/`; full suite green).

---

## Legend: measured vs. estimated

Every metric in this report is tagged with its verification methodology:

- **[M]** — *measured* by filesystem inspection, file line counts, or regex over raw source file contents (`preg_match_all`).
- **[A]** — *AST-measured* by the PHP architecture guardrail suite (`tests/Architecture/`, `nikic/php-parser` 5.9 AST traversal via `Source_Scanner` and `Fact_Collector_Visitor`). Authoritative over regex measurements.
- **[J]** — *Jest-measured* by the JavaScript/template architecture ratchet (`tests/js/architecture/`, `@babel/parser` tokens + AST).
- **[V]** — *verified by inspection* (structural fact confirmed by direct code analysis).

> **Status of the guardrail suite after the December 2026 Post-Merge audit:**  
> - **PHP**: **41 rules** in `tests/Architecture/Rules/Layer_Rules.php` — **41 strict / 0 ratchet**.  
> - **Historical Baseline Transition**: At `2cb2682`, the suite enforced 40 rules (39 strict, 1 ratchet) with 352 baseline violations recorded under `all.no_literal_container_keys`. Inside this merge range, commit `350bbb3` added the 41st rule (`all.no_deprecated_template_includes`), retired all 352 container key violations, promoted `all.no_literal_container_keys` to `Rule_Mode::STRICT`, and cleared `tests/Architecture/baseline.json` to `{}`.  
> - `tests/Architecture/baseline.json` is completely empty (**`{}`**) at HEAD `7bc8937`.  
> - The PHP Architecture suite contains **323 tests** executing in ≈4.2s (1,490 assertions).  
> - **JS / Templates**: **3 rules** in `tests/js/architecture/` — all **0 baseline / strict** (`js.jquery_reference`, `templates.inline_event_handler`, `js.window_global_assignment`). `tests/js/architecture/baseline.json` is `{}`.

---

## 1. Executive summary

The post-merge audit evaluates the architectural state of RacketManager following the integration of extensive functionality ported from the legacy 9.7.0 branch (`2cb2682..7bc8937`).

The 9.7.0 merge ported critical operational capabilities across tournament entry allowlists, administrator post-closing entry management, financial fee reconciliation and refunds on partner removal, match-tiebreak (MTB) and abandoned match scoring logic, league-scoped round-robin scheduling, duplicate-team validation, and transactional result submission.

Importantly, rather than re-introducing legacy procedural anti-patterns, the port systematically translated legacy 9.7.0 capabilities into Hexagonal / DDD architectural primitives:
1. **Procedural Validator Elimination**: The legacy procedural validator hierarchy and service-locator bags were eliminated in commit `350bbb3` and replaced with typed application validators under `Application/<Context>/Validators/`.
2. **Domain Encapsulation**: Pure business logic was encapsulated into domain policies (`Event_Eligibility_Policy`, `Championship_Tie_Policy`) and value objects (`Fixture_Date`, `Team_Slot`, `Points`).
3. **Secondary Port Relocation**: Core secondary repository interfaces were relocated from `Repositories/Interfaces/` to `Domain/<Context>/Ports/`.
4. **Baseline Debt Retirement**: In commit `350bbb3`, the remaining 352 ratchet violations under `all.no_literal_container_keys` were eliminated, the rule was promoted to `Rule_Mode::STRICT`, rule `all.no_deprecated_template_includes` was introduced, and `baseline.json` reached `{}`.

However, the audit uncovers critical architectural debt, blind spots in existing guardrails, and transitional artifacts that require urgent remediation:
- **29 compatibility aliases** (24 repository interfaces, 3 services, 1 DTO, 1 admin controller) remain in `src/php/`.
- **23 container alias bridges** remain across 5 service providers.
- **Guardrail Blind Spot**: The strict rule `all.no_alias_class_references` relies on `Alias_Map`, which currently catalogs only 1 of the 29 aliases (`Export_Criteria`), allowing production providers and 38 test files (146 occurrences, or 37 files / 145 occurrences excluding `Alias_Map.php` itself) to reference legacy aliases without tripping guardrails.
- **Broad Procedural Template API Usage**: 79 template files actively invoke global procedural functions from `template-tags.php`, violating the zero-legacy mandate if unaddressed.
- **Synchronous Notification Dispatch**: Tournament entry and payment receipt notification emails execute synchronously inside web request transactions.

---

## 2. Method & codebase size

### 2.1 File Count by Directory (`src/php/…`) **[M]**

| Directory | Post-Merge Dec 2026 (`7bc8937`) | Files with Declared Types | Aliases / Non-Type Files | Pre-Merge Dec 2026 (`2cb2682`) | Net Change | Evolution & Key Components |
|---|---|---|---|---|---|---|
| `Application/` | **424** | 423 | 1 alias (`Export_Criteria`) | 403 | +21 | CQRS Commands, Handlers, Queries, Result DTOs, and newly introduced Context Validators |
| `Domain/` | **240** | 240 | 0 | 197 | +43 | 21 Aggregates/Entities (`private(set)`), Value Objects, Hydration DTOs, Domain Policies, and relocated Domain Ports |
| `Admin/` | **153** | 152 | 1 alias (`Tournament_Contact_Admin_Controller`) | 152 | +1 | Thin screen bridges, view-specific `*_Admin_Controller`s, View Models, Presenters |
| `Infrastructure/` | **120** | 120 | 0 | 120 | 0 | Dedicated Request Parsers, Gateways, Database Mappings, Shortcode Adapters |
| `Services/` | **118** | 115 | 3 aliases (`Schedule_Round_Robin`, `Result_Calculator`, `Result_Factory`) | 127 | -9 | Domain orchestration services (-9 files due to relocation of scheduling/scoring into `Domain/`) |
| `Presentation/` | **82** | 82 | 0 | 82 | 0 | Presenters, View Models, Formatters, Presentation Service Provider |
| `Repositories/` | **58** | 34 | 24 aliases (`Repositories/Interfaces/*`) | 60 | -2 | SQL persistence repositories implementing Domain Ports (-2 files) |
| `Exceptions/` | **48** | 48 | 0 | 48 | 0 | Strongly typed domain and application exception classes |
| Root files | **4** | 4 | 0 | 4 | 0 | `RacketManager.php`, `Admin.php`, `Public_Api.php`, `Activator.php` |
| `Rest/` | **3** | 3 | 0 | 3 | 0 | REST route controllers |
| `Cli/` | **1** | 1 | 0 | 1 | 0 | WP-CLI command integration |
| `Sports/` | **1** | 0 | 1 non-type (`tennis.php` hook definitions) | 1 | 0 | Sport definitions and rule registrations |
| `Public/` | **1** | 1 | 0 | 1 | 0 | Public entry point |
| **Total `src/php`** | **1,253** | **1,223** | **30** (29 aliases + 1 hook file) | **1,199** | **+54** | Net expansion of +54 files from 9.7.0 DDD port |
| `templates/` | **307** (`.php`) / **331** (all) | — | — | 307 | 0 | Modernized templates (all dynamic templates read `$vm`) |
| `src/js/` | **106** (`.js`) / **108** (all) | — | — | 106 | 0 | Native ES modules, native DOM/fetch, zero jQuery dependencies |

### 2.2 Global Functions Count in `template-tags.php` **[M]**
A rigorous regex and structural audit of `template-tags.php` confirms **exactly 68 global procedural functions**:
- **66 Unconditional Functions**: Directly declared at the file level (e.g. `get_league_template`, `show_standings`, `the_match_time`, `get_currency_amount`, `the_currency_amount`, `club`, `league_players`, `match_detail`, etc.).
- **2 Conditionally Guarded Functions**: Declared inside `if ( ! function_exists( ... ) )` guards: `manage_url` (line 467) and `is_manage_portal_context` (line 499).

---

## 3. Layer compliance matrix & Guardrail Evaluation

✅ = 0 violations **[A]** (STRICT mode) · 🔒 = Ratcheted baseline (count / files **[A]**) · — = Not applicable.

| Layer | No `$wpdb` | No `global $racketmanager` | No Superglobals | No Outer-Layer / Pres. Deps | No Concrete Services | No Concrete Repos | No Fallback `?? new` | No Request Parsing / WP Funcs | Ports in Place |
|---|---|---|---|---|---|---|---|---|---|
| `Domain/` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ `Domain/<Context>/Ports/` |
| `Application/` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (`no_request_parsing`) | ✅ Direct Port injection |
| `Services/` | ✅ | ✅ | ✅ | ✅ | — | ✅ (`no_concrete_repositories`) | ✅ | ✅ (`no_wordpress_hooks`) | ✅ Ports used |
| `Repositories/` | — (Owner) | ✅ | ✅ | ✅ (`no_service_imports`) | — | — | ✅ | — | ✅ Implements Ports |
| `Infrastructure/` | ⚠️ Bootstrap only | ✅ | Allowed (Request) | — | — | — | ✅ | Allowed (Parsers) | ✅ Implements Ports |
| `Presentation/` | — | ✅ | ✅ | — | — | — | ✅ | — | ✅ Presenters & VMs |
| `Admin/` | — | ✅ | Allowed (Bridges) | — | — | — | ✅ | — | ✅ Thin controllers |
| `templates/` | ✅ | ✅ | ✅ | ✅ | — | — | — | — | ✅ `$vm` required |
| Container / Providers | — | — | — | — | — | — | — | — | ✅ (Empty baseline `{}`) |

### Critical Guardrail Blind Spot & Audit Findings
While all 41 AST rules in `tests/Architecture/Rules/Layer_Rules.php` pass in `Rule_Mode::STRICT` with an empty baseline `{}`:
1. **Guardrail Blind Spot in `all.no_alias_class_references`**:
   The AST rule `all.no_alias_class_references` inspects `Name` nodes in AST against `Alias_Map::RETIRED_ALIASES` and `Alias_Map::TRANSITIONAL_ALIASES`. However, `Alias_Map` only registers **1 transitional alias** (`Racketmanager\Application\Export\DTO\Export_Criteria`). None of the 24 repository interface aliases, 3 service aliases, or 1 admin controller alias are registered in `Alias_Map`. Consequently, the 23 provider bridges and numerous test files reference legacy aliases completely undetected by the architecture suite.
2. **Actual Usage of Procedural Template APIs**:
   Across the 307 PHP template files, **79 template files** directly invoke procedural functions from `template-tags.php`:
   - `manage_url`: **274 invocations across 66 templates** (e.g. `templates/admin/cup/draw.php`, `templates/admin/club/show-roles.php`, `templates/competition/teams.php`).
   - `is_manage_portal_context`: **15 invocations across 13 templates**.
   - `get_currency_amount`: **6 invocations across 3 templates** (`templates/entry/entry-tournament.php`, `templates/entry/tournament-payment.php`, `templates/email/tournament-partner-removed.php`).
   - `the_currency_amount`: **4 invocations across 2 templates** (`templates/entry/entry-tournament.php`, `templates/entry/tournament-payment.php`).
   - `match_detail`: **3 invocations across 3 templates**.
   - `show_standings`: **2 invocations across 2 templates** (`templates/standings.php`, `templates/competition/overview.php`).
   - `show_message`: **2 invocations across 2 templates**.
   - `league_standings`: **2 invocations across 2 templates**.
   - `last_5_matches`: **1 invocation in 1 template**.
   - `latest_results`: **1 invocation in 1 template**.
3. **Legacy Consumer Inventory Across Tests**:
   The 29 compatibility aliases are still imported or referenced across **38 test files** (146 occurrences, or 37 test files / 145 occurrences excluding `tests/Architecture/Support/Alias_Map.php` which defines the catalog). Key consumer files that must be updated when aliases are removed include:
   - `tests/Unit/Services/Container/Container_Bootstrap_Services_Test.php`: 28 occurrences
   - `tests/Unit/Infrastructure/Wordpress/Shortcodes/League_Shortcode_Handlers_Test.php`: 10 occurrences
   - `tests/Unit/Controllers/Admin/Admin_League_Delivery_Test.php`: 10 occurrences
   - `tests/Helpers/Creates_Admin_Delivery_Container.php`: 9 occurrences
   - `tests/Unit/Infrastructure/Wordpress/Ajax/Ajax_Adapter_Test.php`: 8 occurrences
   - `tests/Unit/Infrastructure/Wordpress/Shortcodes/Shortcode_Adapters_Bootstrap_Test.php`: 7 occurrences
   - `tests/Unit/Controllers/Admin/Admin_Cup_Delivery_Test.php`: 7 occurrences
   - `tests/Unit/Domain/Competition/Event_Mutation_Test.php`: 5 occurrences
   - `tests/Unit/Services/Admin/League/League_Constitution_Action_Dispatcher_Test.php`: 5 occurrences
   - `tests/Unit/Templates/Public_Links_Modernization_Test.php`: 4 occurrences
   - `tests/bootstrap.php`: explicitly requires `src/php/Admin/Controllers/Tournament_Contact_Admin_Controller.php` (lines 62–64; 2 occurrences).

---

## 4. 9.7.0 Port Conformance & Feature Audit

The 35 commits from `2cb2682` to `7bc8937` integrated core functional capabilities while conforming to Hexagonal Architecture:

### 4.1 Commit Sequence & Classification Table (`2cb2682..7bc8937`) **[V]**

| Commit | Category | Touches `src/php/` | Summary & Architectural Relevance |
|---|---|---|---|
| `ea118e2` | UI / Field Normalisation | Yes (3 files) | Normalise league match date picker field naming |
| `20022a0` | Command Normalisation | Yes (2 files) | Normalise result checker moderation command naming |
| `47eca76` | UI / Field Normalisation | Yes (3 files) | Normalise league constitution action field naming |
| `a9b39b1` | Refactoring / Docs | Yes (3 files) | Clean up league constitution command handling and documentation |
| `350bbb3` | **9.7.0 Port Core Refactor** | Yes (288 files) | Replaced `Validator_*` hierarchy with typed application input validators; domain policies; relocated repository ports/schedulers to Domain; Value Objects for Fixture slots/dates/points; transactional safeguards; added `all.no_deprecated_template_includes` rule. Retired 352 container key violations to empty baseline `{}`. |
| `2b5f7c3` | Dependency Bump | No (0 files) | Bump cross-spawn from 7.0.6 to 7.1.2 |
| `2e88c32` | Merge Commit | No (0 files) | Merge pull request #73 (cross-spawn) |
| `b78427b` | CI / Tooling | No (0 files) | Clean up CI workflows and update GitHub actions |
| `ee57e00` | CI / Tooling | No (0 files) | Clean up release workflows and document GitHub Actions |
| `84f2464` | Code Quality / Sonar | Yes (15 files) | Tidy SonarQube warnings and update test cases |
| `c7189ca` | Code Quality / Tooling | Yes (8 files) | Tidy SonarQube warnings and update setup-php |
| `928df7d` | Documentation | Yes (1 file) | Document season service operations |
| `fc2eb6b` | View Model Normalisation | No (0 files) | Normalise tournament match set view-model field naming |
| `6bc33e5` | Admin Refactoring | Yes (3 files) | Refactor admin league schedule presenter and expand test coverage |
| `cff2a26` | Admin Refactoring | Yes (8 files) | Refactor league and tournament admin controllers and redirects |
| `3effa1f` | Test Fix | No (0 files) | Fix team event contact update test data |
| `dde1d64` | Admin Presenter Refactor | Yes (9 files) | Add admin results match DTO and fixture status presenter |
| `bca0392` | Admin Presenter Refactor | Yes (1 file) | Tidy admin results match presenter casts |
| `693ea56` | **9.7.0 Port Feature** | Yes (16 files) | Match Tiebreak (`MTB`) scoring, Short Doubles (`SD`) open-event rubbers, league-scoped scheduling, bye replacements, duplicate-team detection, walkover plate eligibility. |
| `4a3c9fe` | **9.7.0 Port Feature** | Yes (25 files) | Season event allowlists, persistence, validation, cross-event court capacity checks, weekend/weekday boundary regression tests, server-derived club authorization. |
| `00e0434` | **Port Follow-up** | Yes (1 file) | Tidy competition scheduler duplicate-team validation (`Domain/Competition/Scheduling/`) |
| `8bcd73c` | Domain Tidy | Yes (1 file) | Tidy championship fixture notification guard |
| `a62f999` | Test Tidy | No (0 files) | Tidy REST route and architecture tests |
| `4fa5e66` | **9.7.0 Port Feature** | Yes (12 files) | Post-closing entry rules: admin modifications before withdrawal closing, query separation of entry statuses, doubles entry fee/invoice reconciliation, partner-removal event emission. |
| `3c545cc` | Presenter / Loader Tidy | Yes (1 file) | Tidy fixture relation loader hydration |
| `205074d` | Presenter Tidy | Yes (1 file) | Tidy order of play presenter hydration |
| `a9e79bd` | Presenter Tidy | Yes (1 file) | Tidy team match row presenter hydration |
| `4a6dc1c` | Query Tidy | Yes (1 file) | Tidy event partner query object |
| `f6a818c` | Test Tidy | No (0 files) | Tidy test assertions and formatting |
| `09c83dd` | **9.7.0 Port Feature** | Yes (11 files) | Tournament entry and payment notification emails (`Finance_Service`, `Player_Repository`, email command handlers/listeners; synchronous event handling, no async/cron). |
| `651697a` | **Port Follow-up** | Yes (1 file) | Tidy rubber result calculation edge cases (`Domain/Scoring/Services/Result_Calculator.php`) |
| `99bfee5` | Admin Tidy / Docs | Yes (3 files) | Tidy finance invoice admin controller documentation |
| `9468017` | Admin UI Fix | No (0 files) | Fix admin invoice form tab routing (templates only) |
| `c2ef764` | Admin UI Fix | Yes (2 files) | Fix admin invoice edit link routing |
| `7bc8937` | **Port Follow-up** | Yes (14 files) | Fix tournament entry allowlist enforcement in closed entry phase handling |

### 4.2 Concrete Implementation & Test Verification per Feature Cluster **[V]**

Each ported feature cluster was translated into explicit DDD types and validated by dedicated automated tests at HEAD:

1. **Tournament Entry Allowlists & Post-Closing Rules (`4a3c9fe`, `4fa5e66`, `7bc8937`)**:
   - *Production Implementation*:
     - `src/php/Domain/Event/Event_Eligibility_Policy.php`: encapsulates participant event eligibility rules.
     - `src/php/Domain/Tournament/Tournament.php`: tournament aggregate with closing phase checks.
     - `src/php/Application/Tournament/Validators/Tournament_Entry_Input_Validator.php`: entry DTO input validation.
     - `src/php/Application/Tournament/Validators/Tournament_Input_Validator.php`: tournament modification validation.
     - `src/php/Application/Competition/Validators/Competition_Config_Input_Validator.php`: competition config validator.
     - `src/php/Application/Competition/Validators/Competition_Entry_Input_Validator.php`: competition entry validator.
     - `src/php/Application/Tournament/Commands/Withdraw_Tournament_Entry_Handler.php`: withdrawal command handler.
     - `src/php/Application/Competition/Commands/Submit_Club_Entry_Authorizer.php`: entry authorization checks.
     - `src/php/Application/Tournament/DTO/Tournament_Request_DTO.php`: tournament request DTO (raw-request parsing now in `Infrastructure/Wordpress/Request/Tournament/Tournament_Request_Factory.php`).
     - `src/php/Application/Competition/DTO/Cup_Entry_Request_DTO.php` & `League_Entry_Request_DTO.php`.
   - *Test Coverage*:
     - `tests/Unit/Domain/Event/Event_Eligibility_Policy_Test.php`
     - `tests/Unit/Domain/Tournament/Tournament_Test.php`
     - `tests/Unit/Application/Tournament/Validators/Tournament_Entry_Input_Validator_Test.php`
     - `tests/Unit/Application/Tournament/Validators/Tournament_Input_Validator_Test.php`
     - `tests/Unit/Application/Competition/Validators/Competition_Config_Input_Validator_Test.php`
     - `tests/Unit/Application/Competition/Validators/Competition_Entry_Allowlist_Validation_Test.php`
     - `tests/Unit/Application/Tournament/Commands/Tournament_Commands_Test.php`
     - `tests/Unit/Controllers/Admin/Tournament_Admin_Controller_Test.php`

2. **Administrator Post-Closing Entry Rules, Fee Reconciliation & Partner Removal (`4fa5e66`, `09c83dd`)**:
   - *Production Implementation*:
     - `src/php/Admin/Controllers/Tournament_Overview_Admin_Controller.php`: admin overview controller.
     - `src/php/Admin/View_Models/Tournament_Overview_Page_View_Model.php`: overview page view model.
     - `src/php/Domain/Tournament/Events/Tournament_Partner_Removed_Event.php`: domain event emitted on partner removal.
     - `src/php/Application/Tournament/Listeners/Tournament_Partner_Removed_Listener.php`: synchronous listener.
     - `src/php/Repositories/Tournament_Entry_Repository.php`: tournament entry SQL repository.
     - `src/php/Repositories/Tournament_Repository.php`: tournament aggregate repository.
     - `src/php/Services/Finance_Service.php`: fee reconciliation, invoice generation, and partner refunds.
     - `src/php/Services/Tournament_Service.php` & `src/php/Services/Competition_Entry_Service.php`.
   - *Test Coverage*:
     - `tests/Integration/Services/Tournament_Entry_Lifecycle_Integration_Test.php`
     - `tests/Unit/Controllers/Admin/Tournament_Overview_Admin_Controller_Test.php`
     - `tests/Unit/Repositories/Invoice_Repository_Criteria_Test.php`
     - `tests/Unit/Repositories/Tournament_Entry_Repository_Test.php`
     - `tests/Unit/Services/Finance_Service_Test.php`
     - `tests/Unit/Services/Tournament_Service_Test.php`

3. **Match Tiebreak (MTB) & Abandoned Match Scoring (`693ea56`, `651697a`, `350bbb3`)**:
   - *Production Implementation*:
     - `src/php/Domain/Scoring/Services/Result_Calculator.php`: canonical scoring engine calculating rubber and fixture points.
     - `src/php/Domain/Match/Set_Type_Rules.php`: rules for sets, tiebreaks, match tiebreaks (MTB), and short doubles (SD).
     - `src/php/Domain/Fixture/Championship_Tie_Policy.php`: policy determining championship ties and walkover advancement.
     - `src/php/Domain/Fixture/Match_Outcome_Policy.php`: match outcome and walkover policy.
     - `src/php/Services/Validator/Fixture_Result_Validator.php` & `Set_Score_Validator.php`.
   - *Test Coverage*:
     - `tests/Unit/Domain/Scoring/Services/Result_Calculator_Test.php`
     - `tests/Unit/Domain/Scoring/Services/Result_Calculator_Instance_Test.php`
     - `tests/Unit/Domain/Match/Set_Type_Rules_Test.php`
     - `tests/Unit/Domain/Fixture/Championship_Tie_Policy_Test.php`
     - `tests/Unit/Domain/Fixture/Match_Outcome_Policy_Test.php`
     - `tests/Unit/Services/Validator/Fixture_Score_Validator_Match_Test.php`
     - `tests/Unit/Services/Validator/Fixture_Score_Validator_Test.php`

4. **League-Scoped Scheduling & Duplicate Team Detection (`693ea56`, `00e0434`, `350bbb3`)**:
   - *Production Implementation*:
     - `src/php/Domain/Competition/Scheduling/Competition_Scheduler.php`: domain scheduler managing fixtures and byes.
     - `src/php/Domain/Competition/Scheduling/Round_Robin_Scheduler.php`: round robin rotation and pairing.
     - `src/php/Domain/Competition/Scheduling/Schedule_Result_DTO.php`: immutable scheduling result DTO.
     - `src/php/Services/Admin/League/League_Schedule_Service.php`: admin league schedule generation orchestration.
   - *Test Coverage*:
     - `tests/Unit/Domain/Competition/Scheduling/Competition_Scheduler_Test.php`
     - `tests/Unit/Domain/Competition/Competition_Config_Policy_Test.php`
     - `tests/Unit/Services/Admin/League/League_Schedule_Service_Test.php`

5. **Notification Emails & Transactional Safeguards (`09c83dd`)**:
   - *Production Implementation*:
     - `src/php/Application/Tournament/Notifications/Send_Tournament_Partner_Removed_Email_Handler.php`.
     - `src/php/Application/Tournament/Notifications/Send_Tournament_Payment_Receipt_Email_Handler.php`.
     - `src/php/Application/Tournament/Notifications/Send_Tournament_Pending_Entry_Email_Handler.php`.
     - `src/php/Application/Tournament/Notifications/Send_Tournament_Unpaid_Entry_Email_Handler.php`.
   - *Test Coverage*:
     - `tests/Unit/Application/Tournament/Notifications/Send_Tournament_Partner_Removed_Email_Handler_Test.php`
     - `tests/Unit/Application/Tournament/Notifications/Send_Tournament_Payment_Receipt_Email_Handler_Test.php`
     - `tests/Unit/Application/Tournament/Notifications/Send_Tournament_Pending_Entry_Email_Handler_Test.php`
     - `tests/Unit/Application/Tournament/Notifications/Send_Tournament_Unpaid_Entry_Email_Handler_Test.php`
     - `tests/Unit/Templates/Tournament_Email_Template_Test.php`

---

## 5. Catalog of Legacy Patterns & Technical Debt

Despite achieving zero ratchets, the post-merge tree retains **29 compatibility aliases** and related transitional structures that must be retired:

### 5.1 Compatibility Aliases Inventory (29 Files) **[M]**
*Note: All 24 canonical repository interface targets are verified directly from the source `use ... as Canonical_*` imports:*

#### A. 24 Deprecated Repository Interface Aliases (`src/php/Repositories/Interfaces/*`)
All 24 files contain `class_alias` declarations pointing to `\Racketmanager\Domain\<Context>\Ports\*` and are marked `@deprecated 11.0.0`:
1. `Charge_Repository_Interface.php` -> `\Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface`
2. `Club_Repository_Interface.php` -> `\Racketmanager\Domain\Club\Ports\Club_Repository_Interface`
3. `Club_Role_Repository_Interface.php` -> `\Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface`
4. `Competition_Repository_Interface.php` -> `\Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface`
5. `Event_Repository_Interface.php` -> `\Racketmanager\Domain\Competition\Ports\Event_Repository_Interface`
6. `Fixture_Repository_Interface.php` -> `\Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface`
7. `Invoice_Repository_Interface.php` -> `\Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface`
8. `League_Repository_Interface.php` -> `\Racketmanager\Domain\Competition\Ports\League_Repository_Interface`
9. `League_Team_Repository_Interface.php` -> `\Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface`
10. `Message_Repository_Interface.php` -> `\Racketmanager\Domain\Communication\Ports\Message_Repository_Interface`
11. `Player_Error_Repository_Interface.php` -> `\Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface`
12. `Player_Repository_Interface.php` -> `\Racketmanager\Domain\Player\Ports\Player_Repository_Interface`
13. `Player_Statistics_Repository_Interface.php` -> `\Racketmanager\Domain\Player\Ports\Player_Statistics_Repository_Interface`
14. `Registration_Repository_Interface.php` -> `\Racketmanager\Domain\Club\Ports\Registration_Repository_Interface`
15. `Repository_Interface.php` -> `\Racketmanager\Domain\Ports\Repository_Interface`
16. `Result_Repository_Interface.php` -> `\Racketmanager\Domain\Result\Ports\Result_Repository_Interface`
17. `Results_Checker_Repository_Interface.php` -> `\Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface`
18. `Results_Report_Repository_Interface.php` -> `\Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface`
19. `Rubber_Repository_Interface.php` -> `\Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface`
20. `Season_Repository_Interface.php` -> `\Racketmanager\Domain\Season\Ports\Season_Repository_Interface`
21. `Team_Repository_Interface.php` -> `\Racketmanager\Domain\Team\Ports\Team_Repository_Interface`
22. `Tournament_Entry_Repository_Interface.php` -> `\Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface`
23. `Tournament_Repository_Interface.php` -> `\Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface`
24. `User_Repository_Interface.php` -> `\Racketmanager\Domain\Player\Ports\User_Repository_Interface`

#### B. 3 Deprecated Service Aliases (`src/php/Services/*`)
Marked `@deprecated 11.0.0` and autoloaded via `composer.json` `"files"`:
25. `Result_Calculator.php` -> `\Racketmanager\Domain\Scoring\Services\Result_Calculator`
26. `Result_Factory.php` -> `\Racketmanager\Domain\Result\Result_Factory`
27. `Schedule_Round_Robin.php` -> `\Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler`

#### C. 1 Deprecated Application DTO Alias
28. `src/php/Application/Export/DTO/Export_Criteria.php` -> `\Racketmanager\Domain\DTO\Export\Export_Criteria` (marked `@deprecated 11.0.0`)

#### D. 1 Undeprecated Admin Controller Alias
29. `src/php/Admin/Controllers/Tournament_Contact_Admin_Controller.php` -> `Contact_Admin_Controller`.  
*Discrepancy note*: Unlike the other 28 files, this file lacks a `@deprecated 11.0.0` DocBlock annotation despite being a pure `class_alias` stub. Furthermore, it is explicitly loaded in `tests/bootstrap.php` (lines 62–64).

### 5.2 Service Provider Alias Bridges (23 Registrations) **[M]**
Five service providers register backward-compatible container aliases mapping legacy interface names to canonical domain ports:
- `Club_Service_Provider.php`: 4 alias calls
- `Competition_Service_Provider.php`: 6 alias calls
- `Core_Service_Provider.php`: 5 alias calls
- `Fixture_Service_Provider.php`: 5 alias calls
- `Player_Service_Provider.php`: 3 alias calls
*Total*: Exactly 23 container alias bridges.

### 5.3 Synchronous Notification Execution **[V]**
The new notification email features added in `09c83dd` (`Tournament_Partner_Removed_Listener` and `Send_Tournament_Payment_Receipt_Email_Handler`) dispatch WordPress emails (`wp_mail`) synchronously within the web request transaction. This creates potential HTTP response latency during SMTP transport failures.

---

## 6. Prioritized Remediation Roadmap

Per the project directive, **do not leave legacy or deprecated code**. All legacy compatibility stubs, provider bridges, and procedural template-tag usages must be eliminated rather than quietly deferred.

```
+------------------------------------------------------------------------------------+
|                               ROADMAP TO v11.0 / v12.0                             |
+-----------------------------------+------------------------------------------------+
| Priority 1: Zero Legacy Purge     | - Delete 29 legacy class_alias files           |
| (Immediate Deliverable v11.0)     | - Remove 23 container alias bridges in DI      |
|                                   | - Clean composer.json "files" autoload array   |
|                                   | - Migrate 38 test files off legacy aliases     |
|                                   | - Close Alias_Map blind spot & enforce         |
|                                   |   all.no_alias_class_references in STRICT      |
|                                   | - Modernize 79 templates calling procedural    |
|                                   |   template-tags to view models & presenters    |
+-----------------------------------+------------------------------------------------+
| Priority 2: Asynchronous Queue    | - Decouple email notifications via Action      |
| & VO Expansion (v12.0)            |   Scheduler / WP-Cron                          |
|                                   | - Replace scalar IDs with typed Value Objects  |
+-----------------------------------+------------------------------------------------+
```

### Priority 1: Zero Legacy & Deprecation Retirement (Target: Immediate v11.0.0 Milestone)
1. **Delete all 24 legacy repository interface alias files** under `src/php/Repositories/Interfaces/`.
2. **Delete the 3 legacy service alias files** under `src/php/Services/`: `Result_Calculator.php`, `Result_Factory.php`, and `Schedule_Round_Robin.php`.
3. **Purge `composer.json` autoload entries**: Remove the 3 legacy service files from the `"files"` autoload array and regenerate autoloader (`composer dump-autoload`).
4. **Delete legacy application DTO alias**: Remove `src/php/Application/Export/DTO/Export_Criteria.php`.
5. **Delete legacy admin controller alias**: Remove `src/php/Admin/Controllers/Tournament_Contact_Admin_Controller.php` and remove its explicit `require_once` in `tests/bootstrap.php`.
6. **Purge Service Provider alias registrations**: Delete all 23 `$container->alias(\Racketmanager\Repositories\Interfaces\...::class, ...)` calls across `Club_Service_Provider`, `Competition_Service_Provider`, `Core_Service_Provider`, `Fixture_Service_Provider`, and `Player_Service_Provider`.
7. **Migrate Test Consumers**: Update all 38 test files (e.g. `Container_Bootstrap_Services_Test.php`, `Creates_Admin_Delivery_Container.php`) to type-hint and inject canonical domain ports under `Domain/<Context>/Ports/`.
8. **Close Guardrail Blind Spot**: Add all 29 retired symbols into `Alias_Map::RETIRED_ALIASES` so the strict AST rule `all.no_alias_class_references` actively forbids any references to retired legacy symbols.
9. **Modernize Procedural Template Consumers**: Reconcile procedural template APIs against the no-legacy directive by migrating calls in 79 templates (notably `manage_url`, `is_manage_portal_context`, `the_currency_amount`, `get_currency_amount`, and `show_standings`) to typed methods on `$vm` view models and presenters, paving the way for complete retirement of `template-tags.php`.

### Priority 2: Asynchronous Event Dispatching & Domain VO Expansion (Target: v12.0.0)
1. **Asynchronous Notification Queue**: Route outbound notification events (`Tournament_Partner_Removed_Listener`, `Send_Tournament_Payment_Receipt_Email_Handler`) through background jobs (Action Scheduler) to decouple HTTP requests from SMTP execution.
2. **Value Object Internal Widening**: Expand domain value objects across all entity identifiers (`Team_Id`, `Player_Id`, `Money`, `Score`) to completely eliminate primitive obsession.

---

## 7. Architecture Guardrails Catalogue (Appendix A)

### Methodology: AST-Measured Engine Pipeline
Every PHP architecture rule is implemented via `tests/Architecture/Support/Layer_Rule.php` and evaluated through the architecture engine pipeline:
`Source_Scanner` -> `Fact_Collector_Visitor` (AST parsing via `nikic/php-parser` 5.9.0 with `NameResolver`) -> `Source_File` fact objects -> `Rule_Evaluator` (evaluating against 14 distinct `Rule_Kind` cases).

- **AST Evaluation**: Rules inspecting imports (`Use_`), class references (`Name`, `Class_`), constructor parameters (`Param`), variable reads (`Variable`), static calls (`StaticCall`), method calls (`MethodCall`), or functions (`FuncCall`) operate directly on AST nodes.
- **Node-Specific Invariants**: Rules such as `REQUIRE_STRICT_TYPES` and `FORBIDDEN_INCLUDE` are also evaluated on AST nodes:
  - `REQUIRE_STRICT_TYPES` (`all.strict_types`): Evaluated via `enter_declare` examining `Stmt\Declare_` nodes for `strict_types=1`.
  - `FORBIDDEN_INCLUDE` (`all.no_deprecated_template_includes`, `admin.no_template_require`): Evaluated via `enter_include` examining `Expr\Include_` expressions.
All 41 PHP rules are therefore AST-measured (`[A]`), operating over structured syntax trees rather than unstructured token or string scans.

### A.1 PHP Rules (`tests/Architecture/Rules/Layer_Rules.php`) — 41 Rules (41 Strict / 0 Ratchet)

| Rule ID | Mode | Evaluation Kind | Description |
|---|---|---|---|
| `domain.no_wpdb` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Domain code must not touch `$wpdb`. |
| `domain.no_outer_layer_imports` | STRICT | `FORBIDDEN_CLASS_REFERENCE` **[A]** | Domain must not import outer layers (Application, Infrastructure, Repositories, Presentation, Admin). |
| `domain.no_superglobals` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Domain must not read superglobals (`$_POST`, `$_GET`, etc.). |
| `domain.no_wordpress_functions` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Domain must not invoke WordPress runtime functions. |
| `domain.no_util_static` | STRICT | `FORBIDDEN_STATIC_CALL` **[A]** | Domain must not invoke `Util` / `Util_Lookup` static methods. |
| `domain.no_untyped_constructor` | STRICT | `FORBIDDEN_CONSTRUCTOR_PARAM_TYPE` **[A]** | Domain entities must hydrate from typed DTOs. |
| `domain.no_lenient_from_object` | STRICT | `FORBIDDEN_STATIC_CALL` **[A]** | Domain entities must hydrate via validating factories. |
| `domain.no_public_mutable_properties` | STRICT | `FORBIDDEN_PUBLIC_MUTABLE_PROPERTY` **[A]** | Domain entities must not expose public mutable properties. |
| `application.no_wpdb` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Application layer must not touch `$wpdb`. |
| `application.no_global_racketmanager` | STRICT | `FORBIDDEN_GLOBAL` **[A]** | Application must not reference global `$racketmanager`. |
| `application.no_superglobals` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Application must not read superglobals. |
| `application.no_concrete_repositories` | STRICT | `FORBIDDEN_CLASS_REFERENCE` **[A]** | Application must depend on repository interfaces. |
| `application.no_presentation_imports` | STRICT | `FORBIDDEN_DEPENDENCY` **[A]** | Application must not import presentation classes. |
| `application.no_concrete_services` | STRICT | `FORBIDDEN_DEPENDENCY` **[A]** | Application must depend on service ports. |
| `application.no_util_static` | STRICT | `FORBIDDEN_STATIC_CALL` **[A]** | Application must not call `Util` static methods. |
| `application.no_global_wp` | STRICT | `FORBIDDEN_GLOBAL` **[A]** | Application must not access WordPress query globals. |
| `application.no_request_parsing` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Application DTOs must not perform HTTP parsing or sanitization. |
| `services.no_wpdb` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Services must not reference `$wpdb`. |
| `services.no_global_racketmanager` | STRICT | `FORBIDDEN_GLOBAL` **[A]** | Services must not reference global `$racketmanager`. |
| `services.no_presentation_imports` | STRICT | `FORBIDDEN_DEPENDENCY` **[A]** | Services must not import presentation classes. |
| `services.no_concrete_repositories` | STRICT | `FORBIDDEN_CLASS_REFERENCE` **[A]** | Services must depend on repository interfaces. |
| `repositories.no_service_imports` | STRICT | `FORBIDDEN_DEPENDENCY` **[A]** | Repositories must not depend on domain or application services. |
| `services.no_superglobals` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Services must not read superglobals. |
| `services.no_wordpress_hooks` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Services must not register WordPress hooks or routes. |
| `all.no_legacy_helper_calls` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Production code must not call retired root helper functions. |
| `all.no_deprecated_helper_calls` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Production code must not call deprecated helper functions. |
| `all.no_deprecated_template_includes` | STRICT | `FORBIDDEN_INCLUDE` **[A]** | Templates must not include deprecated legacy template files (added in `350bbb3`). |
| `all.no_get_instance_outside_bootstrap` | STRICT | `FORBIDDEN_STATIC_CALL` **[A]** | Production code must not call `get_instance()`. |
| `all.no_alias_class_references` | STRICT | `FORBIDDEN_CLASS_REFERENCE` **[A]** | Production code must not reference alias class names. |
| `all.strict_types` | STRICT | `REQUIRE_STRICT_TYPES` **[A]** | All PHP files must declare `strict_types=1`. |
| `all.no_extract` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | `extract()` is strictly forbidden plugin-wide. |
| `all.no_fallback_construction` | STRICT | `FORBIDDEN_FALLBACK_NEW` **[A]** | Hidden `?? new Collaborator()` fallbacks are forbidden. |
| `all.no_literal_container_keys` | STRICT | `FORBIDDEN_LITERAL_CONTAINER_KEY` **[A]** | String literal container method calls (promoted to STRICT in `350bbb3`; baseline 0). |
| `all.no_literal_resolve_service` | STRICT | `FORBIDDEN_LITERAL_CONTAINER_KEY` **[A]** | Resolving services via literal string tokens is forbidden. |
| `templates.no_globals_or_db` | STRICT | `FORBIDDEN_VARIABLE` **[A]** | Templates must not access `$wpdb` or superglobals. |
| `templates.no_global_racketmanager` | STRICT | `FORBIDDEN_GLOBAL` **[A]** | Templates must not reference global `$racketmanager`. |
| `templates.no_legacy_helper_calls` | STRICT | `FORBIDDEN_FUNCTION_CALL` **[A]** | Templates must not invoke legacy helper functions. |
| `templates.require_vm` | STRICT | `REQUIRE_VARIABLE` **[A]** | Dynamic templates must declare and read the `$vm` view model. |
| `admin.no_template_require` | STRICT | `FORBIDDEN_INCLUDE` **[A]** | Admin screens must not use raw `require` / `include`. |
| `admin.no_admin_display_inheritance` | STRICT | `FORBIDDEN_CLASS_REFERENCE` **[A]** | Legacy `Admin_Display` inheritance is forbidden. |
| `scanner.parse_error` | STRICT | `NO_PARSE_ERRORS` **[A]** | Zero syntax or parse errors across scanned codebase. |

### A.2 JS / Template Rules (`tests/js/architecture/`) — 3 Rules (All Strict)
1. `js.jquery_reference`: Zero jQuery tokens in `src/js/` (baseline: 0) **[J]**.
2. `templates.inline_event_handler`: Zero inline `on*=` handlers in templates (baseline: 0) **[J]**.
3. `js.window_global_assignment`: Zero assignments to `window` or `globalThis` (baseline: 0) **[J]**.

---

## 8. Reproducing the measurements & Audit Logs (Appendix B)

Execute from `wp-content/plugins/racketmanager`:

### 8.1 Verification Commands
```bash
# 1. Run PHP Architecture test suite (323 tests, ~4.2s)
vendor/bin/phpunit --testsuite Architecture

# 2. Run PHP Integration test suite (113 tests, ~0.2s)
vendor/bin/phpunit --testsuite Integration

# 3. Run PHP Unit test suite (8,413 tests, ~8.1s)
vendor/bin/phpunit --testsuite Unit

# 4. List test suites and test counts
vendor/bin/phpunit --list-suites

# 5. Run JavaScript / template architecture suite (41 tests, ~0.6s)
npm test -- tests/js/architecture

# 6. Verify empty PHP architecture baseline
python3 -c 'import json; b = json.load(open("tests/Architecture/baseline.json")); print("Baseline entries:", len(b), b)'

# 7. Verify source file counts by directory in src/php/
python3 -c '
import os
counts = {}
for root, dirs, files in os.walk("src/php"):
    php_files = [f for f in files if f.endswith(".php")]
    if not php_files:
        continue
    rel = os.path.relpath(root, "src/php")
    top = rel.split(os.sep)[0] if rel != "." else "root"
    counts[top] = counts.get(top, 0) + len(php_files)
for k, v in sorted(counts.items(), key=lambda x: x[1], reverse=True):
    print(f"{k:20} {v}")
print(f"Total: {sum(counts.values())}")
'

# 8. Count git range commits and file changes (2cb2682..7bc8937)
git rev-list --count 2cb2682..7bc8937
git diff --shortstat 2cb2682..7bc8937
git diff --name-only 2cb2682..7bc8937 -- src/php | wc -l

# 9. Count global functions in template-tags.php
python3 -c '
import re
with open("template-tags.php") as f:
    text = f.read()
funcs = re.findall(r"function\s+([a-zA-Z0-9_]+)\s*\(", text)
print("Declared functions:", len(funcs))
'

# 10. Audit template files calling template-tags.php functions
python3 -c '
import os, re
template_files = [os.path.join(r, f) for r, d, fs in os.walk("templates") for f in fs if f.endswith(".php")]
funcs = set(re.findall(r"function\s+([a-zA-Z0-9_]+)\s*\(", open("template-tags.php").read()))
usage, calling_templates = {}, set()
for tf in template_files:
    c = open(tf).read()
    for fn in funcs:
        matches = len(re.findall(r"\b" + fn + r"\s*\(", c))
        if matches > 0:
            usage[fn] = usage.get(fn, 0) + matches
            calling_templates.add(tf)
print(f"Calling templates: {len(calling_templates)}/{len(template_files)}")
for fn, cnt in sorted(usage.items(), key=lambda x: x[1], reverse=True):
    files_cnt = sum(1 for tf in template_files if re.search(r"\b" + fn + r"\s*\(", open(tf).read()))
    print(f"  {fn:30}: {cnt:3} calls across {files_cnt:2} files")
'

# 11. Count test files referencing legacy symbols (deduplicated anchored regex)
python3 -c '
import os, re
pattern = re.compile(r"""
    \\?Racketmanager\\Repositories\\Interfaces\\[A-Za-z0-9_]+
    | \\?Racketmanager\\Services\\(Result_Calculator|Result_Factory|Schedule_Round_Robin)\b
    | \\?Racketmanager\\Application\\Export\\DTO\\Export_Criteria\b
    | \\?Racketmanager\\Admin\\Controllers\\Tournament_Contact_Admin_Controller\b
    | (?<![A-Za-z0-9_])Tournament_Contact_Admin_Controller\b
""", re.VERBOSE)
hits = {}
for r, d, fs in os.walk("tests"):
    for f in fs:
        if f.endswith(".php"):
            p = os.path.join(r, f)
            matches = pattern.findall(open(p).read())
            if matches: hits[p] = len(matches)
print("Test files with legacy symbol references:", len(hits))
print("Total occurrences:", sum(hits.values()))
print("Top consumer test files:")
for p, c in sorted(hits.items(), key=lambda x: x[1], reverse=True)[:10]:
    print(f"  {p:75}: {c:2}")
'

# 12. Count service provider container alias bridges
python3 -c '
import re
providers = [
    "src/php/Services/Container/Providers/Club_Service_Provider.php",
    "src/php/Services/Container/Providers/Competition_Service_Provider.php",
    "src/php/Services/Container/Providers/Core_Service_Provider.php",
    "src/php/Services/Container/Providers/Fixture_Service_Provider.php",
    "src/php/Services/Container/Providers/Player_Service_Provider.php"
]
total = sum(len(re.findall(r"\$container->alias\(\s*\\?Racketmanager\\Repositories\\Interfaces\\[^,]+::class", open(p).read())) for p in providers)
print("Provider alias bridges:", total)
'
```

### 8.2 Verbatim Execution Logs
```text
=== PHPUnit Suite Architecture Execution ===
$ vendor/bin/phpunit --testsuite Architecture
PHPUnit 13.4.6 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.27
Configuration: /Users/paulmoffat/Sites/leighandwestclifftennis.local/wp-content/plugins/racketmanager/phpunit.xml.dist

...............................................................  63 / 323 ( 19%)
............................................................... 126 / 323 ( 39%)
............................................................... 189 / 323 ( 58%)
............................................................... 252 / 323 ( 78%)
............................................................... 315 / 323 ( 97%)
........                                                        323 / 323 (100%)

Time: 00:04.391, Memory: 114.00 MB

OK (323 tests, 1490 assertions)

=== PHPUnit Suite Integration Execution ===
$ vendor/bin/phpunit --testsuite Integration
PHPUnit 13.4.6 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.27
Configuration: /Users/paulmoffat/Sites/leighandwestclifftennis.local/wp-content/plugins/racketmanager/phpunit.xml.dist

...............................................................  63 / 113 ( 55%)
..................................................              113 / 113 (100%)

Time: 00:00.135, Memory: 56.50 MB

OK (113 tests, 554 assertions)

=== PHPUnit Suite Unit Execution ===
$ vendor/bin/phpunit --testsuite Unit
PHPUnit 13.4.6 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.27
Configuration: /Users/paulmoffat/Sites/leighandwestclifftennis.local/wp-content/plugins/racketmanager/phpunit.xml.dist

OK (8413 tests, 99662 assertions)

Time: 00:08.119, Memory: 215.00 MB

Total PHPUnit Tests: 8,849 tests, 101,706 assertions (100% green).

=== Jest Architecture Suite Execution ===
$ npm test -- tests/js/architecture

> racketmanager-plugin@10.0.0 test
> jest tests/js/architecture

PASS tests/js/architecture/legacy-patterns.test.js
PASS tests/js/architecture/engine.test.js

Test Suites: 2 passed, 2 total
Tests:       41 passed, 41 total
Snapshots:   0 total
Time:        0.629 s, estimated 1 s
Ran all test suites matching tests/js/architecture.

=== Legacy References Script Execution Output (Script #11) ===
$ python3 -c '...pattern.findall...'
Test files with legacy symbol references: 38
Total occurrences: 146
Top consumer test files:
  tests/Unit/Services/Container/Container_Bootstrap_Services_Test.php        : 28
  tests/Unit/Infrastructure/Wordpress/Shortcodes/League_Shortcode_Handlers_Test.php: 10
  tests/Unit/Controllers/Admin/Admin_League_Delivery_Test.php                : 10
  tests/Helpers/Creates_Admin_Delivery_Container.php                         :  9
  tests/Unit/Infrastructure/Wordpress/Ajax/Ajax_Adapter_Test.php            :  8
  tests/Unit/Infrastructure/Wordpress/Shortcodes/Shortcode_Adapters_Bootstrap_Test.php:  7
  tests/Unit/Controllers/Admin/Admin_Cup_Delivery_Test.php                  :  7
  tests/Unit/Domain/Competition/Event_Mutation_Test.php                      :  5
  tests/Unit/Services/Admin/League/League_Constitution_Action_Dispatcher_Test.php:  5
  tests/Unit/Templates/Public_Links_Modernization_Test.php                  :  4

=== Baseline Status ===
tests/Architecture/baseline.json: {} (0 entries)
tests/js/architecture/baseline.json: {} (0 entries)
```
