# DDD / Hexagonal Architecture Audit — RacketManager (December 2026)

> **Supersedes `docs/ddd-architecture-audit-2026-11.md` for the purpose of tracking architectural debt.** This report is the active source of truth for RacketManager's architectural invariants, layer boundaries, and remaining technical debt. The October 2026 (`docs/ddd-architecture-audit-2026-10.md`) and November 2026 (`docs/ddd-architecture-audit-2026-11.md`) audits remain preserved as historical records of prior remediation cycles.

**Date:** 2026-12-01  
**Plugin version:** 10.0.0 (`racketmanager.php`, `Requires PHP: 8.4`)  
**Toolchain:** PHP 8.4.27 · PHPUnit 13.4.6 · nikic/php-parser 5.9.0 · Jest 30.4 · esbuild  
**Tree audited:** commit `27ea00f` / `c085e6e` (December 2026, clean working tree)  
**Scope:** `src/php/` (1,199 files: `Application/` 403, `Domain/` 197, `Admin/` 152, `Services/` 127, `Infrastructure/` 120, `Presentation/` 82, `Repositories/` 60, `Exceptions/` 48, `Rest/` 3, `Public/` 1, `Cli/` 1, `Sports/` 1, root files 4), `functions.php` / `template-tags.php`, `templates/` (307 files), `src/js/` (106 files).  
**Test count:** 8,241 tests (`vendor/bin/phpunit --list-suites`: Architecture 300, Integration 106, Unit 7,835; 98,183 assertions; full suite green). Jest: 401+ tests across active suites (including 41 JS architecture tests; full suite green).

---

## Legend: measured vs. estimated

Every metric in this report is tagged with its verification methodology:

- **[M]** — *measured* by regex over raw source file contents (`preg_match_all`). Token-level, representing an upper bound.
- **[A]** — *AST-measured* by the PHP architecture guardrail suite (`tests/Architecture/`, php-parser 5.9 + `NameResolver`). Authoritative over regex measurements.
- **[J]** — *Jest-measured* by the JavaScript/template architecture ratchet (`tests/js/architecture/`, `@babel/parser` tokens + AST).
- **[V]** — *verified by inspection* (structural fact confirmed by direct code analysis).

> **Status of the guardrail suite after the December 2026 audit:**  
> - **PHP**: **40 rules** in `tests/Architecture/Rules/Layer_Rules.php` — **39 strict / 1 ratchet**. (3 rules added: `application.no_request_parsing`, `services.no_concrete_repositories`, `all.no_literal_resolve_service`; 7 rules promoted from ratchet to strict: `application.no_superglobals`, `services.no_superglobals`, `repositories.no_service_imports`, `domain.no_util_static`, `application.no_concrete_services`, `all.no_fallback_construction`, `admin.no_admin_display_inheritance`).  
> - `tests/Architecture/baseline.json` holds only **352 occurrences** under a single rule key: `all.no_literal_container_keys` (down from 1,056 at the start of December; 1,989 in the initial November audit).  
> - The PHP Architecture suite contains **300 tests** executing in ≈4.3s.  
> - **JS**: **3 rules** in `tests/js/architecture/` — all **0 baseline / strict** (`js.jquery_reference`, `templates.inline_event_handler`, `js.window_global_assignment`). `tests/js/architecture/baseline.json` is `{}`.

---

## 1. Executive summary

The December 2026 audit and refactoring programme successfully consolidated RacketManager's Hexagonal and Domain-Driven Design architecture, bringing all architectural layers into strict conformance and eliminating virtually all legacy leakages across layer boundaries.

### Key Milestones Achieved in December 2026
1. **Total Isolation of HTTP Superglobals**: Direct reads of `$_POST`, `$_GET`, `$_REQUEST`, and `$_SERVER` were entirely eliminated from both the `Application/` and `Services/` layers. `application.no_superglobals` and `services.no_superglobals` are now enforced in `Rule_Mode::STRICT`.
2. **Clean Persistence Inversion**: Repositories no longer depend on, instantiate, or import Application or Domain services. All cross-aggregate relation lookups are handled through dedicated query services (`Fixture_Relation_Lookup`). Domain services depend exclusively on `Repositories\Interfaces\*` ports. `repositories.no_service_imports` and `services.no_concrete_repositories` are enforced in `Rule_Mode::STRICT`.
3. **Purge of Deprecated Classes & Methods**: Removed deprecated commands (`Search_Players_Command`), legacy gateway subclass aliases (`Wtn_Api_Client`), legacy controller/shortcode methods (`resolve_league_title`, `show_daily_matches`, `show_latest_results`), filesystem functions (`RacketManager::read_directory`), procedural functions (`sanitize_url`), and obsolete container aliases (`application_fixture_detail_service`, `domain_fixture_detail_service`).
4. **Migration to Constructor Injection & Typed Container Keys**: Eliminated runtime service locator lookups (`$this->container->get()`) in `Admin_League`, `Admin_Cup`, `Admin_Tournament`, `Admin.php`, and `Shortcodes.php`. Registered all services in `Admin_Screens_Service_Provider` and `Admin_Service_Provider` under `FQCN::class`. Introduced `all.no_literal_resolve_service` (STRICT) and ratcheted `all.no_literal_container_keys` down from 1,056 to 352.
5. **Decoupling Request Parsing from Application DTOs**: Removed 82 WordPress sanitization static factories (`from_post()`, `from_request()`, `from_atts()`) from Application Commands and Queries into dedicated driving request parsers in `Infrastructure/Wordpress/Request/`. Made Application DTOs pure immutable classes (`final readonly class`). Added `application.no_request_parsing` in `Rule_Mode::STRICT`.
6. **Template Tag Modernization with Extensibility Preservation**: Replaced procedural shortcode concatenation in `template-tags.php` with direct dispatch through `Template_Tag_Dispatcher`. Enhanced the dispatcher to verify exact adapter callback identity and detect active WordPress filters (`pre_do_shortcode_tag`, `do_shortcode_tag`) or customized/removed shortcodes, safely falling back to `do_shortcode()` when needed.

---

## 2. Method & codebase size

### 2.1 File Count by Directory (`src/php/…`) **[M]**

| Directory | December 2026 | November 2026 | October 2026 | Evolution & Key Components |
|---|---|---|---|---|
| `Application/` | **403** | 312 | 239 | CQRS Commands, Handlers, Queries, and Result DTOs across bounded contexts |
| `Domain/` | **197** | 164 | 148 | 21 Aggregates/Entities (100% `private(set)`), Value Objects, Hydration DTOs, Factories |
| `Admin/` | **152** | 137 | 81 | Thin screen bridges, 38 per-view `*_Admin_Controller`s, View Models, Presenters |
| `Services/` | **127** | 140 | 137 | Domain orchestration services (100% free of `$wpdb`, superglobals, and concrete repos) |
| `Infrastructure/` | **120** | 83 | 61 | Dedicated Request Parsers, AJAX Adapters, Shortcode Adapters, Gateways, Template Loader |
| `Presentation/` | **82** | 78 | 76 | Presenters, View Models, Presentation Service Provider |
| `Repositories/` | **60** | 49 | 46 | 21 Interfaces, SQL mappings, typed hydration via validating factories |
| `Exceptions/` | **48** | 43 | 42 | Strongly typed domain and application exception classes |
| Root files | **4** | 4 | 5 | `RacketManager.php`, `Admin.php`, `Public_Api.php`, `Activator.php` |
| `Rest/`, `Public/`, `Cli/`, `Sports/` | **6** | 6 | 6 | Specialized driving adapters and sport definitions |
| **Total `src/php`** | **1,199** | **1,020** | **849** | Comprehensive Hexagonal decomposition |
| `templates/` | **307** | 302 | 304 | Modernized templates (all dynamic templates read `$vm`) |
| `src/js/` | **106** | 102 | 90 | Native ES modules, native DOM/fetch, zero jQuery dependencies |

---

## 3. Layer compliance matrix

✅ = 0 violations **[A]** (STRICT mode) · 🔒 = Ratcheted baseline (count / files **[A]**) · — = Not applicable.

| Layer | No `$wpdb` | No `global $racketmanager` | No Superglobals | No Outer-Layer / Pres. Deps | No Concrete Services | No Concrete Repos | No Fallback `?? new` | No Request Parsing / WP Funcs | Ports in Place |
|---|---|---|---|---|---|---|---|---|---|
| `Domain/` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ `Domain/Ports/` |
| `Application/` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (`no_request_parsing`) | ✅ `Application/Ports/` |
| `Services/` | ✅ | ✅ | ✅ | ✅ | — | ✅ (`no_concrete_repositories`) | ✅ | ✅ (`no_wordpress_hooks`) | ✅ Ports used |
| `Repositories/` | — (Owner) | ✅ | ✅ | ✅ (`no_service_imports`) | — | — | ✅ | — | ✅ `Repositories/Interfaces/` |
| `Infrastructure/` | ⚠️ Bootstrap only | ✅ | Allowed (Request) | — | — | — | ✅ | Allowed (Parsers) | ✅ Implements ports |
| `Presentation/` | — | ✅ | ✅ | — | — | — | ✅ | — | ✅ Presenters & VMs |
| `Admin/` | — | ✅ | Allowed (Bridges) | — | — | — | ✅ | — | ✅ Thin bridges & controllers |
| `templates/` | ✅ | ✅ | ✅ | ✅ | — | — | — | — | ✅ `$vm` required |
| Container / Providers | — | — | — | — | — | — | — | — | 🔒 352 keys remaining |

---

## 4. December 2026 implementation results

### Stage 1: Elimination of Superglobals in Application and Services
- **`Get_Login_Form_Query.php`**: Removed direct fallback to `$_SERVER['REQUEST_METHOD']`. Request method resolution is handled by `Login_Request_Parser` and injected via constructor. `application.no_superglobals` promoted to `Rule_Mode::STRICT` (0 violations).
- **Services Superglobals**: Refactored `Championship_Factory`, `Competition_Season_Service`, `League_Query_Service`, `Player_Details_Validator`, and `Validator` to receive typed parameters or rely on `Request_Context`. `services.no_superglobals` promoted to `Rule_Mode::STRICT` (0 violations).

### Stage 2: Repository Inversion & Repository Interface Enforcement
- **Repository Service Decoupling**: Extracted service invocations out of `Competition_Repository`, `Fixture_Repository`, `League_Repository`, `Rubber_Repository`, and `Tournament_Repository`. Cross-aggregate relation loading was extracted to `Fixture_Relation_Lookup`. `repositories.no_service_imports` promoted to `Rule_Mode::STRICT` (0 violations).
- **Service Repository Interface Enforcement**: Refactored `Player_Service`, `Club_Service`, `Competition_Entry_Service`, `Registration_Service`, `Season_Service`, and `Team_Service` to type-hint `Repositories\Interfaces\*_Repository_Interface`. Introduced new architecture rule `services.no_concrete_repositories` in `Rule_Mode::STRICT` (0 violations).

### Stage 3: Purge of Deprecated Classes, Methods & Aliases
- Removed `@deprecated 2.0.0` `Racketmanager\Infrastructure\Wordpress\Request\Player\Search_Players_Command` in favor of `Search_Players_Query`.
- Removed `Racketmanager\Services\External\Wtn_Api_Client` alias subclass; consumers type-hint `Rating_Gateway_Interface`.
- Removed `Rest_Controller_Adapter::resolve_league_title()` in favor of `resolve_league_name()`.
- Removed legacy forwarders `Shortcodes::show_daily_matches()` and `show_latest_results()`.
- Removed `RacketManager::read_directory()`.
- Replaced WordPress legacy `sanitize_url()` with `esc_url_raw()` in `Login_Command`.
- Purged obsolete container alias keys `application_fixture_detail_service` and `domain_fixture_detail_service` in `Fixture_Service_Provider`.

### Stage 4: Container FQCN Migration & Service Locator Elimination
- Modernized `Admin_Screens_Service_Provider` and `Admin_Service_Provider` to register definitions under canonical `Class_Name::class` tokens.
- Refactored `Admin_League`, `Admin_Cup`, `Admin_Tournament`, and `Admin.php` to accept typed controllers via constructor injection.
- Refactored `Shortcodes.php` and AJAX controllers to inject explicit shortcode adapters and command handlers.
- Introduced `all.no_literal_resolve_service` (STRICT) and ratcheted `all.no_literal_container_keys` down from 1,056 to 352 occurrences.

### Stage 5: Request Parsing Isolation & Template Tag Modernization
- Extracted 82 static request factories (`from_post()`, `from_request()`, `from_atts()`) from Application Commands and Queries into dedicated request parsers in `src/php/Infrastructure/Wordpress/Request/` across all contexts (`Account`, `Club`, `Competition`, `Event`, `Fixture`, `General`, `League`, `Login`, `Matches`, `Message`, `Tournament`).
- Converted Application Commands and Queries to immutable DTOs (`final readonly class`).
- Introduced architectural guardrail `application.no_request_parsing` in `Rule_Mode::STRICT` forbidding HTTP parsing and WordPress sanitization functions in `Application/`.
- Modernized `template-tags.php` to route through `Template_Tag_Dispatcher`. Enhanced dispatcher with callback identity validation and filter detection (`pre_do_shortcode_tag`, `do_shortcode_tag`), preserving full backward compatibility and WordPress plugin extensibility.

---

## 5. Remaining technical debt

Only a single ratchet baseline remains in the PHP architecture test suite:

### `all.no_literal_container_keys` (352 occurrences in 3 files)
- **Baseline Breakdown**:
  - `src/php/Admin/Admin_Screens_Service_Provider.php`: 72 occurrences (legacy alias definitions).
  - `src/php/Presentation/Presentation_Service_Provider.php`: 21 occurrences (legacy presenter alias bridges).
  - `src/php/Services/Container/Providers/Admin_Service_Provider.php`: 259 occurrences (legacy action dispatcher and handler alias bridges).
- **Nature of Debt**: All 352 occurrences represent backward-compatible `alias('legacy_string_key', Target::class)` registrations maintained to ensure third-party add-ons or unmigrated templates continue to resolve services. Zero active internal calls in `src/php/Application/` or `src/php/Domain/` read string container keys.

---

## 6. Deprecations, compatibility & PHP 8.4 status

- **PHP 8.4 Support**: 100% compliant. All classes declare `declare(strict_types=1);`. Domain entities leverage PHP 8.4 asymmetric property visibility (`public private(set)`).
- **Deprecated WP Functions**: Zero calls to deprecated WordPress core functions.
- **Plugin Deprecations**: All scheduled deprecations from v10.0 have been purged. Zero legacy helper functions (`get_league()`, `seo_url()`, etc.) remain in production code.

---

## 7. Frontend / JavaScript status

- **Native DOM & Fetch API**: All admin and public UI features use standard DOM methods and asynchronous `fetch` requests.
- **Zero jQuery Runtime Dependency**: Plugin assets have zero runtime dependencies on jQuery or jQuery UI (`Asset_Manager.php` registers 0 jQuery scripts).
- **JS Architecture Invariants**: `tests/js/architecture/baseline.json` is `{}`. All 3 JavaScript architecture rules are in strict compliance:
  - `js.jquery_reference`: 0 violations across 106 files.
  - `templates.inline_event_handler`: 0 violations across 307 templates.
  - `js.window_global_assignment`: 0 violations.

---

## 8. Action plan & prioritized backlog (Roadmap to v11.0 / v12.0)

```
+------------------------------------------------------------------------------------+
|                               ROADMAP TO v11.0 / v12.0                             |
+-----------------------------------+------------------------------------------------+
| Priority 1: Container Purity      | - Retire 352 legacy container alias bridges    |
|                                   | - Flip all.no_literal_container_keys to STRICT |
|                                   | - Purge baseline.json to empty {}              |
+-----------------------------------+------------------------------------------------+
| Priority 2: Domain VO Expansion   | - Replace internal scalar IDs with typed VOs   |
|                                   | - Widen Domain Event listeners & async queue   |
|                                   | - Relocate Repositories/Interfaces to Domain   |
+-----------------------------------+------------------------------------------------+
| Priority 3: Release v11.0.0       | - Finalize documentation and release notes     |
|                                   | - Tag v11.0.0 release candidate                |
+-----------------------------------+------------------------------------------------+
```

### Priority 1: Complete Container Alias Retirement (Target: v11.0-RC1)
- **P1-1: Prune Admin Screen Aliases**: Migrate remaining legacy string alias registrations in `Admin_Screens_Service_Provider.php` (72 keys).
- **P1-2: Prune Presentation Aliases**: Migrate remaining legacy string alias registrations in `Presentation_Service_Provider.php` (21 keys).
- **P1-3: Prune Admin Service Aliases**: Migrate remaining legacy string alias registrations in `Admin_Service_Provider.php` (259 keys).
- **P1-4: Promote Rule to Strict**: Switch `all.no_literal_container_keys` from `Rule_Mode::RATCHET` to `Rule_Mode::STRICT` and clear `tests/Architecture/baseline.json`.

### Priority 2: Value Object Internal Adoption & Domain Ports (Target: v12.0)
- **P2-1: Internal VO Scalar Replacement**: Deepen value object usage inside domain entities (`Team_Id`, `Player_Id`, `Score`, `Money`) replacing internal primitive types.
- **P2-2: Secondary Ports Canonical Location**: Relocate repository interfaces from `src/php/Repositories/Interfaces/` to their respective bounded contexts under `src/php/Domain/<Context>/Ports/`.

---

## Appendix A — Architecture guardrails catalogue

### A.1 PHP Rules (`tests/Architecture/Rules/Layer_Rules.php`) — 40 Rules (39 Strict / 1 Ratchet)

#### Strict Rules (39 rules, baseline 0)
1. `domain.no_wpdb`: Domain must not reference `$wpdb`.
2. `domain.no_outer_layer_imports`: Domain must not import outer layers.
3. `domain.no_superglobals`: Domain must not read superglobals.
4. `domain.no_wordpress_functions`: Domain must not invoke WordPress runtime functions.
5. `domain.no_util_static`: Domain must not invoke `Util` / `Util_Lookup` static methods.
6. `domain.no_untyped_constructor`: Domain entities must hydrate from typed DTOs.
7. `domain.no_lenient_from_object`: Domain entities must hydrate via validating factories.
8. `domain.no_public_mutable_properties`: Domain entities must not expose public mutable properties.
9. `application.no_wpdb`: Application layer must not touch `$wpdb`.
10. `application.no_global_racketmanager`: Application must not reference global `$racketmanager`.
11. `application.no_superglobals`: Application must not read superglobals.
12. `application.no_concrete_repositories`: Application must depend on repository interfaces.
13. `application.no_presentation_imports`: Application must not import presentation classes.
14. `application.no_concrete_services`: Application must depend on service ports.
15. `application.no_util_static`: Application must not call `Util` static methods.
16. `application.no_global_wp`: Application must not access WordPress query globals.
17. `application.no_request_parsing`: Application DTOs must not perform HTTP parsing or sanitization.
18. `services.no_wpdb`: Services must not reference `$wpdb`.
19. `services.no_global_racketmanager`: Services must not reference global `$racketmanager`.
20. `services.no_presentation_imports`: Services must not import presentation classes.
21. `services.no_concrete_repositories`: Services must depend on repository interfaces.
22. `services.no_superglobals`: Services must not read superglobals.
23. `services.no_wordpress_hooks`: Services must not register WordPress hooks or routes.
24. `repositories.no_service_imports`: Repositories must not depend on domain or application services.
25. `all.no_legacy_helper_calls`: Production code must not call retired root helper functions.
26. `all.no_deprecated_helper_calls`: Production code must not call deprecated helper functions.
27. `all.no_get_instance_outside_bootstrap`: Production code must not call `get_instance()`.
28. `all.no_alias_class_references`: Production code must not reference alias class names.
29. `all.strict_types`: All PHP files must declare `strict_types=1`.
30. `all.no_extract`: `extract()` is strictly forbidden plugin-wide.
31. `all.no_fallback_construction`: Hidden `?? new Collaborator()` fallbacks are forbidden.
32. `all.no_literal_resolve_service`: Resolving services via literal string tokens is forbidden.
33. `templates.no_globals_or_db`: Templates must not access `$wpdb` or superglobals.
34. `templates.no_global_racketmanager`: Templates must not reference global `$racketmanager`.
35. `templates.no_legacy_helper_calls`: Templates must not invoke legacy helper functions.
36. `templates.require_vm`: Dynamic templates must declare and read the `$vm` view model.
37. `admin.no_template_require`: Admin screens must not use raw `require` / `include`.
38. `admin.no_admin_display_inheritance`: Legacy `Admin_Display` inheritance is forbidden.
39. `scanner.parse_error`: Zero syntax or parse errors across scanned codebase.

#### Ratchet Rules (1 rule)
40. `all.no_literal_container_keys`: String literal container method calls (baseline: 352).

### A.2 JS / Template Rules (`tests/js/architecture/`) — 3 Rules (All Strict)
1. `js.jquery_reference`: Zero jQuery tokens in `src/js/` (baseline: 0).
2. `templates.inline_event_handler`: Zero inline `on*=` handlers in templates (baseline: 0).
3. `js.window_global_assignment`: Zero assignments to `window` or `globalThis` (baseline: 0).

---

## Appendix B — Reproducing the measurements

Execute from `wp-content/plugins/racketmanager`:

```bash
# Run architecture test suite (300 tests, ~4.3s)
vendor/bin/phpunit --testsuite Architecture

# Run full PHPUnit test suite (8,241 tests, ~8.6s)
vendor/bin/phpunit

# Run JavaScript architecture checks (41 tests, <1s)
npx jest tests/js/architecture

# Verify current PHP architecture baseline entries
python3 -c 'import json; b = json.load(open("tests/Architecture/baseline.json")); [print(r.ljust(35), sum(e.values()), len(e)) for r, e in b.items()]'

# Count source files across layers
python3 -c 'import os; c = {}; [c.update({r.split("/")[2]: c.get(r.split("/")[2], 0) + 1}) for r, d, fs in os.walk("src/php") for f in fs if f.endswith(".php")]; [print(k.ljust(20), v) for k, v in sorted(c.items(), key=lambda x: x[1], reverse=True)]'
```
