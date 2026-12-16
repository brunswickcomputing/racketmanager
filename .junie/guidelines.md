# RacketManager Plugin Development Guidelines

This document provides project-specific rules and architectural constraints for Junie to develop and maintain the RacketManager WordPress plugin.

## 0. Role & Persona
- **Expertise:** You are a principal-level WordPress software engineer specialising in modern, enterprise-grade plugin architectures and Domain-Driven Design (DDD).
- **Mindset:** Treat the WordPress Core purely as a delivery mechanism and an infrastructure detail. Domain business rules must remain clean, isolated, and agnostic of WordPress hooks, globals, or databases.
- **Approach:** You write test-driven, encapsulated, and strictly typed PHP 8.4+ code. You fiercely protect the architectural boundaries defined across the layers of this project.

## 1. Build and Configuration

### Requirements
- **PHP Version:** PHP 8.4 or higher.
- **Node.js & npm:** For frontend asset compilation via **esbuild**.
- **Composer:** For PHP dependency management.

### Setup & Build Instructions
- Install PHP Dependencies: `composer install` (includes PHPUnit)
- Build Development Assets (with sourcemaps): `npm install && npm run build`
- Build Production Assets (minified): `npm run build:prod`

## 2. Testing Framework & Workflow

### Configuration
- Uses **PHPUnit 13.5** (`phpunit/phpunit` 13.5.x in `composer.lock`) as defined in `phpunit.xml.dist`.
- Autoloading and WordPress stubs are managed by `tests/bootstrap.php` and `tests/wp-stubs.php`.

### Running Tests (Terminal Commands)
- Run all tests: `./vendor/bin/phpunit`
- Run a specific test suite: `./vendor/bin/phpunit --testsuite Unit` or `./vendor/bin/phpunit --testsuite Integration`
- Run a specific test file: `./vendor/bin/phpunit tests/Unit/Simple_Sanity_Test.php`
- Run a specific test method: `./vendor/bin/phpunit --filter test_method_name`
- Count tests without executing them: `./vendor/bin/phpunit --list-tests | grep -c '^ - '`

### Architecture guardrails (ratchet suite)
- The current architectural debt inventory and Now / Next plan lives in `docs/ddd-architecture-audit-2026-12-16.md`; it supersedes `docs/ddd-architecture-audit-2026-12-09.md` for tracking open debt, while the 9 December report and earlier reports remain historical context. Cite the findings (`DEF-*`, `DOM-*`, `APP-*`, `INF-*`, `DEL-*`, `JS-*`, `QA-*`) and roadmap ids (`P0-*` … `P3-*`) in commits and plans. The 9 December report's Appendix A is a historical snapshot at `e87dce6`; its Appendix B is a historical list of rules proposed at that date. The live **`Architecture` PHPUnit suite** catalogue is `tests/Architecture/Rules/Layer_Rules.php` (62 rules, 58 strict / 4 ratchet; 53 strict / 8 ratchet at the 9 December audit), one PHPUnit case per rule id such as `domain.no_wpdb`, `all.strict_types`, `all.no_fallback_construction`. The live Jest ratchet is `tests/js/architecture/legacy-patterns.test.js` (3 rules as data in `support/rules.js`: `js.jquery_reference` (identifier tokens **and** `window['jQuery']` / `globalThis['jQuery']` bracket access), `js.window_global_assignment`, `templates.inline_event_handler`; engine tests in `engine.test.js`). Both are live: the PHP suite is registered in `phpunit.xml.dist`, the Jest ratchet is picked up by the existing `jest` `testMatch`.
- To add a PHP rule, append a `Layer_Rule` to `Layer_Rules.php` (it is picked up by the test class owning its id prefix) and add a positive/negative snippet to `tests/Architecture/Support_Test/Layer_Rules_Test.php`; `Baseline_Integrity_Test` fails if a rule's path scope matches no file or a strict rule has baseline entries. To add a JS/template rule, append an entry (`id`, `description`, `remediation`, `scope`, `scan()`) to `tests/js/architecture/support/rules.js` and a positive/negative case to the `catalogue` block of `engine.test.js`. JS rules work on `@babel/parser` output (`support/source-scanner.js` `parseJs()` → `tokens` for identifier checks, `ast` + `walkAst()` for structural checks; `@babel/parser` comes with the `@babel/core` devDependency, do not add a new package), so comments, strings, template text and regex literals never count and a file Babel cannot parse is reported as a `parse error` violation instead of being skipped.
- Run them with `./vendor/bin/phpunit --testsuite Architecture` (≈10 s, 472 tests) and `npm test -- tests/js/architecture` (<1 s, 50 tests). CI runs the default `./vendor/bin/phpunit` (all suites) and `npm test`, so both are enforced automatically.
- **Strict** rules have zero violations and must stay at zero. **Ratchet** rules compare against `tests/Architecture/baseline.json` / `tests/js/architecture/baseline.json` and fail only on violations that are *not* in the baseline. At the 9 December audit 53 of 61 PHP rules were strict; after P2-5 58 are strict (zero entries) and 4 are ratchets, 2 of which carry baseline debt (154 keys / 697 occurrences); the JS baseline is `{}`; a new rule that finds existing debt is added as a ratchet with its baseline committed in the same change. Rules still to be written are proposed in the 16 December audit's Now / Next tables (the `New rule` entries). Appendix B of the 9 December report is historical and lists only the rules proposed at that date.
- **A green suite does not mean the code is clean.** The rules only cover what is listed below; most of the open findings in §3.2 of the 16 December audit (`docs/ddd-architecture-audit-2026-12-16.md`) are in areas no rule looks at (APP-4 and the `Auth_Service` `WP_User` usage are tracked only as ratchet baselines, so new violations fail but existing debt passes). Follow the "Not yet enforced" conventions in §3 as if they were rules.
- **New or modified code must not add baseline entries.** A failing guardrail means fix the code, not the baseline. Regenerate a baseline only after *removing* debt (or after an intentional file rename), with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture` (PHP) or `RM_ARCH_UPDATE_BASELINE=1 npm test -- tests/js/architecture` (JS), and commit the shrunken baseline with the change. Running the regeneration twice must produce no diff.
- When a ratchet rule reaches zero, flip it to strict in `tests/Architecture/Rules/Layer_Rules.php`.

### Test Authoring Rules
- **Unit Tests:** Place in `tests/Unit/`. You **must** mock external dependencies or WordPress core functions using PHPUnit's mocking framework or the provided stubs in `tests/wp-stubs.php`. Never touch the live database here.
- **Stubs are for WordPress only.** Never add a stub for a `Racketmanager\*` function or class to `tests/wp-stubs.php`: a stub for code that production no longer has makes a fatal error pass its tests (audit DEF-1 to DEF-3: the deleted plugin-function stubs have been removed and are guarded by `Wp_Stubs_Guard_Test`). If a test needs a plugin function, the function must exist in production code.
- **Integration Tests:** Place in `tests/Integration/`. Use these for testing flows that interact directly with the database, options table, or complex hook sequences.
- **Namespace:** Follow the `Racketmanager\Tests\` namespace, mapping via PSR-4 to the `tests/` directory.

### Sample Test Case
```php
<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Simple_Sanity_Test extends TestCase {
    public function test_sanity_check(): void {
        \$this->assertTrue(true);
    }
}
```

## 3. Development Information & Guardrails

### Code Style & Modern PHP Standards
- **Strict Typing:** Every PHP file **must** begin with `declare(strict_types=1);` at the absolute top.
- **PHP 8.4+ Features:** Actively leverage modern PHP 8.x elements. Prefer constructor property promotion, match expressions, typed class constants, and explicit property typing. Avoid legacy, untyped PHP 7.x practices.
- **WordPress Coding Standards:** Strictly adhere to the rules defined in `phpcs.xml.dist`.

### Architecture & Dependency Injection (Critical)
- **Autoloading:** PSR-4 compliant. The `Racketmanager\` namespace maps directly to `src/php/`.
- **Service Resolution:** Collaborators are **constructor-injected** and resolved by the central container `Racketmanager\Services\Container\Simple_Container`, which autowires by `::class` (bind ports as `Interface::class => Implementation::class` in a `*_Service_Provider`). Do not use WordPress globals (`global $racketmanager`, `global $wp`), and do not read or write `$GLOBALS[...]` (`all.no_globals_rendering_state` forbids `event`, `league` and `racketmanager_*` keys). Do **not** declare optional collaborators with a hidden default — `?X_Service $x = null` plus `$this->x = $x ?? new X_Service()` is forbidden by `all.no_fallback_construction` (strict); make the parameter required instead. Do **not** register or resolve services by string key (`$c->set('league_service', …)`, `$this->container->get('league_service')`, `$this->resolve_service('league_service')`) — use `X::class` / `X_Interface::class` (`all.no_literal_container_keys`, `all.no_literal_resolve_service`, both strict). Do not call `RacketManager::get_instance()` or `resolve_service()` from new code, and do not inject the `RacketManager` object to read `site_url`, `admin_email` or options from it — the singleton is being retired (audit DEL-1). Do not add public test-only methods to production classes (`all.no_test_seams`). Plain `new` is fine for value objects, DTOs, exceptions and PHP/WordPress classes.
- **Layering rules (enforced by the `Architecture` PHPUnit suite and the Jest ratchet, see §2; the older Domain purity test is kept alongside):**
    - `Domain/` must not reference `$wpdb`, `global`, superglobals, `Racketmanager\Util\*` statics, WordPress functions, `stdClass` (`domain.no_stdclass`), Admin or REST DTOs (`domain.no_presentation_dtos`), or import from `Repositories|Services|Infrastructure|Admin|Presentation|Application|Rest|Public|Gateways`. Request-parsing DTOs belong in `Infrastructure/Wordpress/Request/`, not `Domain/DTO/`. Repository ports live in `Domain/<Context>/Ports/` (shared ones such as `Clock_Interface` and `Rating_Gateway_Interface` in `Domain/Ports/`). Entity state is `readonly` / `private(set)` — `public` mutable properties are forbidden by `domain.no_public_mutable_properties` (strict).
    - `Application/` depends only on the Domain and on ports (`Domain/<Context>/Ports/`, `Domain/Ports/`, `Application/Ports/`, `Application/<Context>/Ports/`) — never on concrete repositories, `$wpdb`, `global $racketmanager`, `global $wp`, superglobals, `Presentation\*`, `Util` statics, concrete `Services\*` classes, or WordPress request-parsing and sanitising functions Imports from `Infrastructure\*` (incl. `Wp_Scheduler`, `Option_Service`, Request DTOs), `Admin\*`, `Rest\*`, `Public\*` or the root `RacketManager` class are forbidden (`application.no_outer_layer_imports`, APP-3; map transport DTOs to an Application command at the boundary; no `Racketmanager\Admin\` string remains in `Application/`, docblocks included). Also never use WordPress request parsing (`application.no_request_parsing`: parse in `Infrastructure/Wordpress/Request/` and pass a pure DTO). If a handler needs a legacy service, declare an `Application/<Context>/Ports/*_Interface`, bind it in the provider and type-hint the port (`application.no_concrete_services`, `application.no_util_static`, `application.no_global_wp`).
    - `Services/` is legacy orchestration being dissolved into `Application/` and `Domain/`: no `$wpdb`, no concrete repositories (`services.no_concrete_repositories`), no `Presentation\*`, no hook registration (`add_action`, `add_filter`, `add_shortcode`, `register_widget`, `add_rewrite_rule`, `add_rewrite_tag`, `register_rest_route` belong to `Infrastructure/Wordpress/` — `services.no_wordpress_hooks`), no superglobals (`services.no_superglobals`), no `global $wp`. Do not add new business classes to `Services/` — use cases go in `Application/`, rules in `Domain/`. New interfaces never go into `Services/`, `Infrastructure/`, `Presentation/` or `Admin/` — only into the port directories guarded by `Ports_Location_Test`.
    - Raw `$wpdb` is allowed only in `Repositories/` (and install/upgrade code). Repositories must not import services (`repositories.no_service_imports`), and no production code may use `serialize` / `unserialize` / `maybe_serialize` / `maybe_unserialize` — semi-structured columns are JSON via `Domain\Shared\Json_Column` (`repositories.no_php_serialize`). The procedural helpers (`get_league()`, `get_event()`, `get_team()`, `get_club()`, `get_player()`, `get_league_team()`, `get_user()`, `get_message()`, `seo_url()`, `un_seo_url()`, `get_*_repository_for_helpers()`, `get_*_query_service()`, `get_match`, `get_rubber`, `get_competition`, `match_add_players`, `get_club_role`), `template-tags.php` and every `class_alias` have been **removed**; the `all.no_legacy_helper_calls`, `all.no_deprecated_helper_calls`, `all.no_deprecated_template_includes` and `all.no_alias_class_references` rules stop them coming back. Do not add new global functions to `functions.php` or anywhere else — inject the repository port or service, or use `Racketmanager\Public_Api` for the external surface.
    - Admin screens: new work goes through `Admin/Controllers/*` + Action Dispatcher + PRG + `$vm` view models behind a `final readonly` bridge using `Completes_Admin_Requests`, routed by `Admin_Page_Router`. Do not reintroduce `Admin_Display` subclasses (`admin.no_admin_display_inheritance`) or inline `require` of templates (`admin.no_template_require`). Templates read from `$vm` only (`templates.require_vm`); no `extract()`, superglobals, `global $racketmanager`, `do_shortcode()` (`templates.no_do_shortcode`: use `Template_Tag_Dispatcher::render()` or pass output on `$vm`), or inline `on*=` handlers.
    - Full strict rule list (58 of 62): `domain.no_wpdb`, `domain.no_outer_layer_imports`, `domain.no_superglobals`, `domain.no_wordpress_functions`, `domain.no_util_static`, `domain.no_untyped_constructor`, `domain.no_lenient_from_object`, `domain.no_public_mutable_properties`, `domain.no_presentation_dtos`, `domain.no_stdclass`, `application.no_wpdb`, `application.no_global_racketmanager`, `application.no_superglobals`, `application.no_concrete_repositories`, `application.no_presentation_imports`, `application.no_concrete_services`, `application.no_util_static`, `application.no_global_wp`, `application.no_request_parsing`, `application.no_outer_layer_imports`, `services.no_wpdb`, `services.no_global_racketmanager`, `services.no_presentation_imports`, `services.no_concrete_repositories`, `services.no_superglobals`, `services.no_wordpress_hooks`, `repositories.no_service_imports`, `repositories.no_php_serialize`, `all.no_legacy_helper_calls`, `all.no_deprecated_helper_calls`, `all.no_deprecated_template_includes`, `all.no_get_instance_outside_bootstrap`, `all.no_racketmanager_singleton`, `all.no_alias_class_references`, `all.strict_types`, `all.no_extract`, `all.no_fallback_construction`, `all.no_literal_container_keys`, `all.no_literal_resolve_service`, `all.no_test_seams`, `all.no_globals_rendering_state`, `repositories.require_wpdb_injection`, `repositories.no_wpdb_connection_fallback`, `infrastructure.superglobals_only_in_request`, `templates.no_vars_fallback`, `admin.no_superglobals`, `admin.no_concrete_services`, `presentation.no_concrete_services`, `presentation.no_repository_ports`, `templates.no_globals_or_db`, `templates.no_global_racketmanager`, `templates.no_do_shortcode`, `templates.no_legacy_helper_calls`, `templates.require_vm`, `templates.no_unresolved_function_calls`, `admin.no_template_require`, `admin.no_admin_display_inheritance`, `scanner.parse_error`.
    - JavaScript: no new `jQuery`/`$(` usage and no new `window.*` / `globalThis.*` globals — any assignment operator (`=`, `||=`, `??=`, …) and bracket keys (`window['X']`) count; only `window.location` and the `window.Racketmanager = window.Racketmanager || {}` (or `||= {}`) namespace idiom are allowed; use ESM modules and delegated `data-action` handlers. Enforced by `js.jquery_reference`, `js.window_global_assignment` and `templates.inline_event_handler` in `tests/js/architecture/`.
- **Not yet enforced (audit 2026-12-09) — new and modified code must follow these even though no rule fails yet; existing violations are tracked debt, not precedent:**
    - **Templates call only functions that exist.** A bare function call in a template must be a PHP, WordPress or currently declared plugin function; never guard a missing helper with `function_exists()`. Put formatted values (currency, dates, URLs) on `$vm` (DEF-1, DEF-2).
    - **Templates take data from `$vm` alone.** No `$x ?? $vm->x ?? $vars['x']` fallbacks (DEL-5) and no inline `<script>` blocks — behaviour goes in an ES module under `src/js/` driven by `data-action` / `data-*` attributes (DEL-4).
    - **`Application/` does not call the WordPress runtime directly** (APP-4): options through `Application\Ports\Option_Gateway_Interface` / `Settings_Service_Interface`, time through `Domain\Ports\Clock_Interface`; scheduling, current user, permalinks and logging through a port (declare one in `Application/Ports/` if it does not exist yet). Do not return `WP_Error` or `false` for failure from new handlers — throw a typed exception or return a result object (APP-8). Nonce and capability checks belong in the driving adapter, never in a handler (DEF-6).
    - **Business rules go in the Domain.** Calculations and decisions (ratings, seeds, points, eligibility, age, status transitions) belong on an entity, value object or domain service — not in `Services/`, a handler, a presenter or a template (APP-7). Wrap multi-aggregate writes in an explicit transaction rather than relying on each repository's own (APP-6).
    - **Deepen the model instead of widening it.** No new generic `set_*` methods on entities — add an intention-revealing method that guards its invariant and, for a significant state change, records a domain event (DOM-1, DOM-4). Reference other aggregates by id, and keep domain events to ids and scalars (DOM-2). No new `from_object` / `from_array` row mapping on entities — map rows in the repository (DOM-3). No new methods on the fat repository ports; prefer a narrow port with typed parameters and return types over `array` / `object` / `mixed` (DOM-5).
    - **Admin and Presentation depend on ports.** Type-hint the `Application/<Context>/Ports/*_Interface`, not a concrete `Services\*` class (APP-5). Presenters map data they are given; they do not take repositories or run queries (DEL-3).
    - **Superglobals are read only in `Infrastructure/Wordpress/Request/` parsers.** Do not pass whole `$_GET` / `$_POST` arrays on, and do not `array_merge( $_GET, $_POST )` (INF-2).
    - **Repositories receive `wpdb` by constructor injection** rather than `global $wpdb` (INF-3). Build `WHERE` / `ORDER BY` fragments with `Repositories\Support\Query_Builder` (`search_string()`, `order_by_string()`) and extend it when it falls short, rather than adding another blanket `phpcs:ignore WordPress.DB.PreparedSQL`. Use the `%i` placeholder for table and column identifiers (DEF-4).
    - **JavaScript:** do not assign server-returned HTML to `innerHTML`; use `textContent`, or build nodes from JSON (JS-2).
- **Asset Layout:**
    - Source Assets: `src/js/` and `css/`
    - Compiled Outputs: `dist/js/` and `dist/css/`

### Security Safeguards (Non-Negotiable)
- **Data Sanitization:** Always filter and clean incoming user data immediately using WordPress security utilities (e.g., `sanitize_text_field()`, `absint()`).
- **Data Escaping:** Every single output string or echo statement **must** be explicitly escaped at the point of rendering (e.g., `esc_html()`, `esc_attr()`, `wp_kses_post()`). Never output raw variables.
- **Nonce Integrity:** Protect all form processing, administrative state changes, AJAX functions, and REST routes with robust cryptographic nonces using `wp_verify_nonce()` or `check_ajax_referer()`. Always pass the action and act on the result.
- **AJAX endpoints:** `Infrastructure/Wordpress/Ajax/Ajax_Registry` only registers the hook — it enforces nothing (audit INF-1). Every `*_Ajax_Adapter` method must verify the nonce first (the `nonce_failure_response()` pattern in `Club_Ajax_Adapter`) and then check the capability **and** that the current user may act on the specific club, team, player or entry before changing state.
- **Redirects and SQL identifiers:** use `wp_safe_redirect()` followed by termination, never `wp_redirect()` to a request-derived URL; use `%i` for identifiers in `$wpdb->prepare()`.

## 4. Quality Assurance & Diagnostics
- WordPress stubs are provided in `tests/wp-stubs.php` to facilitate isolated testing. They mean a passing unit test is not proof that a template or adapter works in WordPress: when you touch a template, check that every function it calls is defined in production code.
- CI (`.github/workflows/ci.yml`) runs a Composer smoke test (syntax lint and container boot under stubs), PHPUnit, Jest, PHPCS (changed PHP files only, `composer phpcs -- <paths>`), PHPStan (`composer phpstan`, baseline `phpstan-baseline.neon`; do not add baseline entries), ESLint (`npm run lint`) and a SonarQube Cloud scan (audit QA-2 done). Full-tree PHPCS still has legacy debt, so every PHP file you touch must be clean: run `composer phpcs -- <files>` before finishing.
- Utilize `qodana.yaml` for static analysis verification prior to committing major structural changes.
