### RacketManager Plugin Architecture

This document describes the recommended, future‑proof structure for the RacketManager WordPress plugin. It aligns with WordPress best practices and the project’s current move toward modular JavaScript.

### Status & related documents (2026-12)

- **[DDD / Hexagonal Architecture Audit — 9 December 2026](ddd-architecture-audit-2026-12-09.md)** — the active source of truth for remaining technical debt. All 46 PHP rules and 3 JS/template rules are strict with empty baselines, so this report covers what the guardrails do not measure: six live defects (`DEF-1` … `DEF-6`), findings by layer (`DOM-*`, `APP-*`, `INF-*`, `DEL-*`, `JS-*`, `QA-*`), a `P0` … `P3` roadmap, the current rule catalogue (Appendix A) and the rules still to be written (Appendix B).
- **[DDD / Hexagonal Architecture Audit — December 2026 Post-Merge](ddd-architecture-audit-2026-12-post-merge.md)** — historical record of the 9.7.0 branch merge (41 strict rules, empty baseline); its compatibility-alias and `template-tags.php` findings have since been actioned. Superseded for debt tracking by the 9 December 2026 report.
- **[DDD / Hexagonal Architecture Audit — December 2026](ddd-architecture-audit-2026-12.md)** — historical record, superseded for debt tracking by the post-merge and 9 December 2026 reports; the guardrail figures quoted here are as of 1 December. It documents the five delivery stages executed in December 2026 (elimination of superglobals from Application and Services, repository port decoupling, deprecation and alias purges, container FQCN migration, Application DTO immutability, request parsers in `Infrastructure/Wordpress/Request/`, and extensible template tag dispatching). Its Appendix A catalogues the **architecture guardrail suite** — the `tests/Architecture/` PHPUnit ratchet (**40 rules** in `Rules/Layer_Rules.php`, 39 strict / 1 ratchet with only 352 container string keys in `baseline.json`, run with `vendor/bin/phpunit --testsuite Architecture`) and the Jest ratchet for JS/template legacy patterns (3 rules in `tests/js/architecture/`, all 0 baseline / strict, run with `npm test -- tests/js/architecture`).
- **[DDD / Hexagonal Architecture Audit — November 2026](ddd-architecture-audit-2026-11.md)** — historical record of the second tier of debt (N1–N12, D1–D4) and aggregate state hardening across all 21 domain entities (`private(set)`); superseded for debt tracking by the December 2026 report.
- **[DDD / Hexagonal Architecture Audit — October 2026](ddd-architecture-audit-2026-10.md)** — historical record of the initial Hexagonal refactoring and 17-item backlog (P1-1 … P3-17); superseded for debt tracking by the November and December reports.
- Parts of the layout below pre-date the 2026 refactors: there is no `src/php/Ajax/` directory (AJAX lives in `src/php/Infrastructure/Wordpress/Ajax/` as `*_Ajax_Controller` + `*_Ajax_Adapter` pairs registered by `Ajax_Registry`); `Admin` does **not** extend `RacketManager` (see the bootstrap flow below); `Racketmanager_Match` has been removed in favour of `Domain\Fixture\Fixture`; the `Application/` layer (commands, queries, handlers) and `Presentation/` (presenters, view models) sit alongside `Services/`. The "RacketManager Plugin Architecture" / "Top‑Level Layout" sections also appear twice in this file (a historical paste); the first occurrence is canonical.
- **Public API status (11.0.0, audit P3-17):** In v11.0.0, all 29 deprecated procedural helper functions in `functions.php` (`get_league()`, `get_club()`, `seo_url()`, `get_user()`, `get_*_repository_for_helpers()`, …) and runtime class aliases (`src/php/aliases.php`: 63 class aliases; `Legacy_View_Model_Aliases.php`: 2 view-model aliases) have been removed. `Legacy_User` and `Legacy_User_Factory` have been deleted, and `legacy_user_factory` unbound from the container. Supported external theme and plugin integration is provided exclusively through the strongly-typed facade `Racketmanager\Public_Api` (documented in `docs/public-api.md`), providing methods such as `Public_Api::get_user()`, `Public_Api::seo_url()`, `Public_Api::un_seo_url()`, and `Public_Api::get_unread_message_count()`. The sole external consumer (`themes/sydney-child/functions.php`) has been patched to use `Public_Api`. The 65 retired alias names (63 class aliases and 2 view-model aliases) are statically enforced by the strict `all.no_alias_class_references` guardrail (`tests/Architecture/Support/Alias_Map.php`, `RETIRED_ALIASES` / `RETIRED_VIEW_MODEL_ALIASES`). Only 4 un-deprecated plugin plumbing utilities remain in `functions.php` (`debug_to_console()`, `log_trace()`, `create_new_url_querystring()`, `wp_get_current_url()`).
- **Domain purity (10.1.0, audit P1-4):** `src/php/Domain/` calls no WordPress function and the `domain.no_wordpress_functions` guardrail is strict. HTTP request/command DTOs live in `src/php/Infrastructure/Wordpress/Request/<Context>/` (old `Domain\DTO\…` names were aliased until v11.0, when the aliases were removed); entities decode serialised columns with `Domain\Shared\Serialized_Column`, slugs with `Domain\Shared\Slug::normalise()` (a `sanitize_title()` port), and read the time through the `Domain\Ports\Clock_Interface` port — implemented by `Infrastructure\Time\Wordpress_Clock` and available from the container as `clock` (or `Clock_Interface::class`); inject it rather than calling `current_time()` in services.
- **Application & Services layer purity (10.1.0, audit P2-11):** `Application/` and `Services/` are completely decoupled from `Presentation/` and `Admin/` classes. Both `application.no_presentation_imports` and `services.no_presentation_imports` architecture guardrails are strict at 0. Query handlers return typed pure Application DTOs/results; driving shortcode adapters (`Club_Shortcode_Adapter`, `Competition_Shortcode_Adapter`, etc.) and controllers coordinate with presenters to generate view models and render output. `Export_Criteria` lives in `Application\Export\DTO\Export_Criteria` (its former BC alias in `src/php/aliases.php` was retired in v11.0), freeing repositories from service imports. Presentation and admin screen registrations are isolated in dedicated `Presentation_Service_Provider` and `Admin_Screens_Service_Provider`.
- **strict_types (10.1.0, audit P1-5):** every file under `src/php/` declares `strict_types=1` and the `all.strict_types` guardrail is strict — new files must carry the declaration directly after `<?php`, and int/string boundaries (request DTOs, `$wpdb` rows, `season` values) are coerced with explicit casts at the call site rather than by loosening declared types. With this the audit's P1 backlog is closed.
- Earlier DDD notes (`docs/archive/ddd-audit-report.md`, `docs/archive/ddd-architecture-report.md`, `docs/archive/ddd-analysis-2026.md`, `docs/archive/ddd-migration-summary.md`) are kept for history in `docs/archive/`; use the dated audit for current figures.

---

### Top‑Level Layout

wp-content/plugins/racketmanager/
- racketmanager.php               (Plugin bootstrap: headers, constants, hooks, enqueue)
- readme.txt                      (WP.org style readme if applicable)
- composer.json                   (Optional: PSR‑4 autoload for PHP)
- package.json                    (Bundler and tooling)
- qodana.yaml / phpcs.xml         (Quality config; optional)
- languages/                      (Translation files, .mo/.po)
- assets/
  - images/
  - icons/
- templates/
  - includes/                     (Shared partials, modals, etc.)
- src/
  - php/                          (If using PSR‑4; otherwise use includes/)
    - Plugin.php                  (Main plugin class / service container — in this project, `RacketManager` boots a small DI container; see docs/dependency-injection.md)
    - Activator.php               (Activation/deactivation hooks handler; PSR‑4 bridge allowed)
    - Admin/                      (Admin‑only screens: `final readonly` bridges + Controllers/ + View_Models/)
    - Public/                     (Frontend hooks, shortcodes/blocks)
    - Rest/                       (REST controllers, if used)
    - Domain/                     (Entities/Models)
      - Ports/                    (Domain ports; e.g., Rating_Gateway_Interface, Clock_Interface)
    - Application/                (Use-case handlers and application ports)
      - Ports/                    (Application ports; e.g., Option_Gateway_Interface)
      - <Context>/Ports/          (Context ports; e.g., Payment/Ports/Payment_Gateway_Interface)
      - Mail/                     (Application mail port; e.g., Mailer_Interface)
    - Infrastructure/             (Driving and driven adapters, external integrations)
      - Wordress/Ajax/           (`*_Ajax_Controller` + `*_Ajax_Adapter` behind `Ajax_Registry`)
      - Wordpress/Shortcodes/     (`*_Shortcode_Adapter`s behind `Shortcode_Registrar`)
      - Wordpress/Request/        (HTTP request/command DTOs — the only place that parses superglobals)
      - Wordpress/Bootstrap/      (`Plugin_Bootstrap` composition root)
      - Gateways/                 (Gateway adapters; e.g., Lta_Wtn_Gateway_Adapter, Wp_Mailer)
    - Presentation/               (Presenters, view models, formatters)
    - Repositories/               (Data access abstraction; Interfaces/ holds the ports)
    - Services/                   (Legacy business logic pending migration; Container/ holds the DI container and providers)
    - Util/                       (Static helper grab-bag — ratcheted, see audit 2026-11 D4)
  - js/
    - index.js                    (Single JS entry point)
    - config/
      - ajax-config.js            (Centralized WordPress AJAX URL + nonce) 
      - constants.js              (Global constants, minimal globals)
    - utils/                      (UI helpers, shared functions)
    - features/
      - ajax/                     (Centralized error handling, etc.)
      - forms/                    (Form UX: password toggle, checkboxes)
      - navigation/               (Navigation, popstate, etc.)
      - autocomplete/
      - teams/
      - favourites/
      - printing/
      - tabdata/
      - tournaments/
      - modals/
        - index.js                (Modals aggregate)
        - modal-utils.js          (Shared modal helpers)
        - match-status-modal.js   (Modular match status modal)
        - po-modal.js
        - po-set-purchase-order.js
      - account/
      - club/
      - player/
    - legacy/                     (Optional, for thin shims only)
- dist/
  - js/
    - racketmanager.js            (Built bundle from src/js/index.js)
  - css/
    - racketmanager.css           (Built CSS)
- scss/                           (If using Sass; otherwise css/)
- js/                             (Legacy file(s) for BC; use only as shims)
  - racketmanager.js              (Thin wrappers delegating to modules)
- docs/
  - architecture.md               (This document)
  - dependency-injection.md       (Lightweight DI container overview and usage)
  - competition-scheduled-events.md (Automated cron events and operational workflows for competitions)

Notes
- Keep business logic in PHP classes under src/php (or includes/ if not using Composer), not inside templates.
- Templates should remain logic‑light and receive data from controllers/services.

---

### PHP Architecture

- Namespace: Racketmanager\ for all PHP classes.
- Autoloading: Prefer Composer PSR‑4 mapping, e.g. "Racketmanager\\": "src/php/". If not using Composer, require files in racketmanager.php.
- Bootstrap flow (racketmanager.php → `Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::launch()`):
  - Define constants: RACKETMANAGER_PATH, RACKETMANAGER_URL, RACKETMANAGER_VER; load the Composer autoloader.
  - `Plugin_Bootstrap::launch()` instantiates exactly one `RacketManager` (`RacketManager::get_instance()`), which builds the DI container through `Container_Bootstrap` (`Services/Container/`) and its `*_Service_Provider`s, and exposes it as `$GLOBALS['racketmanager']` for BC and to `Public_Api::init()`.
  - `Plugin_Bootstrap::boot()` loads the procedural libraries and registers the lifecycle / scheduled-task hooks exactly once per instance.
  - In wp‑admin, `launch()` additionally resolves the **decoupled `Admin` coordinator** (`Admin::get_instance( $container, $app )`). `Admin` does not extend `RacketManager`; its screens are bound by `Admin_Service_Provider` / `Admin_Screens_Service_Provider` and routed through `Admin_Page_Router` to the `final readonly` screen bridges and their `*_Admin_Controller`s.
  - AJAX actions are `Infrastructure/Wordpress/Ajax/*_Ajax_Controller` + `*_Ajax_Adapter` pairs registered by `Ajax_Registry`; shortcodes are `Infrastructure/Wordpress/Shortcodes/*_Shortcode_Adapter`s registered by `Shortcode_Registrar`; REST routes live in `Rest/`.
  - `Plugin_Bootstrap` and `Services/Container/` are the only places allowed to call `get_instance()` / read `$GLOBALS['racketmanager']` (`all.no_get_instance_outside_bootstrap`, `services.no_global_racketmanager`).

Suggested responsibilities
- Public\Assets: Handles enqueueing frontend CSS/JS.
- Admin\Assets: Handles admin CSS/JS.
- Infrastructure\Wordpress\Ajax\*: Each action (e.g. racketmanager_match_status) is a `*_Ajax_Controller` method that validates nonce/capabilities through `Security_Service_Interface`, delegates to a `*_Ajax_Adapter` → Application handler, and responds through `Json_Response_Factory_Interface`; `Ajax_Registry` registers the `wp_ajax_*` hooks.
- Rest\*: For REST endpoints if/when needed.
- Application\*: Use-case handlers (commands, queries), domain-facing orchestration, and application ports (`Application/Ports/`, `Application/<Context>/Ports/`).
- Services\*: Legacy application services, actions, and calculators pending migration into Application/Domain.
- Infrastructure\*: External secondary adapters (WordPress database/options, payment gateways, mailers, remote API clients).
- Repositories\*: Data access abstraction (`Repositories/Interfaces/` ports and concrete implementations).
- Util\*: Pure helpers.

Services vs Application Layering Rules
- **Application (`src/php/Application/`)**: Owns use cases, CQRS commands/queries and their handlers, and driven use-case ports (e.g., `Application/Ports/Option_Gateway_Interface`, `Application/Mail/Mailer_Interface`, `Application/Payment/Ports/Payment_Gateway_Interface`, `Application/Export/Ports/Data_Exporter_Interface`, `Application/Account/Ports/User_Favourites_Gateway_Interface`, `Application/Matches/Ports/Fixture_Listing_Finder_Interface`). Application code interacts with the outside world strictly through ports (`Domain/Ports/`, `Application/Ports/`, `Repositories/Interfaces/`).
- **Services (`src/php/Services/`)**: Legacy application service and workflow orchestrators pending incremental refactoring into `Application/` handlers or `Domain/` model methods. New contracts must never be introduced in `Services/Contracts/` (legacy contracts have been relocated to canonical ports); new business logic must target `Application/` use cases.
- **Domain (`src/php/Domain/`)**: Pure domain models and core ports (`Domain/Ports/Clock_Interface`, `Domain/Ports/Rating_Gateway_Interface`). Strictly isolated from external infrastructure, WordPress globals, and outer layer imports.
- **Infrastructure (`src/php/Infrastructure/`)**: Concrete adapters implementing ports defined by `Domain/Ports/`, `Application/Ports/`, and `Repositories/Interfaces/` (e.g., `Wp_Mailer`, `Wp_Option_Gateway`, `Stripe_Payment_Gateway`, `Lta_Wtn_Gateway_Adapter`), plus the *driving* adapters (`Wordpress/Ajax/`, `Wordpress/Shortcodes/`, `Wordpress/Request/`, `Wordpress/Bootstrap/`). Hook registration (`add_action`, `add_filter`, `add_shortcode`, `add_rewrite_rule`, `register_rest_route`, …) and superglobal parsing belong here and nowhere else.
- **Ports**: new interfaces go to `Domain/Ports/`, `Application/Ports/` or `Application/<Context>/Ports/` (guarded by `tests/Architecture/Ports_Location_Test.php`). The 17 misplaced application interfaces historically declared under `Services/`, `Infrastructure/`, and `Admin/` were migrated to `Application/Ports/` (audit 2026-11, N9, completed 2026-11-16); legitimate infrastructure/presentation contracts (`Service_Provider_Interface`, `Export_Formatter_Interface`, `Shortcode_Adapter_Interface`, `Component_Coordinator_Interface`, and shortcode presenter contracts) are explicitly allow-listed in `Ports_Location_Test`.
- **Dependency injection**: collaborators are constructor-injected and resolved by `Simple_Container` (autowiring by `::class`). Do not declare `?X_Service $x = null` parameters with a `?? new X()` fallback, and do not register or resolve services by string key (`$c->get('league_service')`) — both are prohibited by architecture guardrails (see below).
- **Enforced by `tests/Architecture/Rules/Layer_Rules.php`** (37 rules; `vendor/bin/phpunit --testsuite Architecture`):
  - *Strict (32, must stay at 0):* `domain.no_wpdb`, `domain.no_outer_layer_imports`, `domain.no_superglobals`, `domain.no_wordpress_functions`, `domain.no_untyped_constructor`, `domain.no_lenient_from_object`, `domain.no_public_mutable_properties`, `application.no_wpdb`, `application.no_global_racketmanager`, `application.no_concrete_repositories`, `application.no_presentation_imports`, `application.no_concrete_services`, `application.no_util_static`, `application.no_global_wp`, `services.no_wpdb`, `services.no_global_racketmanager`, `services.no_presentation_imports`, `services.no_wordpress_hooks`, `all.no_legacy_helper_calls`, `all.no_deprecated_helper_calls`, `all.no_get_instance_outside_bootstrap`, `all.no_alias_class_references`, `all.strict_types`, `all.no_extract`, `all.no_fallback_construction`, `templates.no_globals_or_db`, `templates.no_global_racketmanager`, `templates.no_legacy_helper_calls`, `templates.require_vm`, `admin.no_template_require`, `admin.no_admin_display_inheritance`, `scanner.parse_error`.
  - *Ratchet (5, debt frozen in `tests/Architecture/baseline.json`, may only shrink):* `domain.no_util_static`, `application.no_superglobals`, `services.no_superglobals`, `repositories.no_service_imports`, `all.no_literal_container_keys`.

External API clients
- Location and contracts
  - Hexagonal ports live under `Domain/Ports/` (for domain-facing gateways such as `Rating_Gateway_Interface`) or `Application/Ports/`, `Application/<Context>/Ports/`, and dedicated application namespaces like `Application/Mail/Mailer_Interface` (e.g., `Data_Exporter_Interface`, `Option_Gateway_Interface`, `Payment_Gateway_Interface`, `User_Favourites_Gateway_Interface`).
  - Concrete gateway adapters live under `Infrastructure/Gateways/` (e.g., `Infrastructure/Gateways/Rating/Lta_Wtn_Gateway_Adapter`, `Infrastructure/Gateways/Mail/Wp_Mailer`, `Infrastructure/Gateways/Payment/Stripe_Payment_Gateway`).
  - Legacy `Services/Contracts/` interfaces (`Wtn_Api_Client_Interface`, `Data_Exporter_Interface`) and legacy `Gateways/` interfaces were deprecated and aliased via `src/php/aliases.php` until v11.0, when those aliases were removed. New contracts must never be introduced in `Services/Contracts/` or `Gateways/`.
- Usage
  - Domain models and application services should type‑hint canonical port interfaces and receive clients via dependency injection.
  - Concrete adapters encapsulate HTTP and vendor communication details (e.g., `Lta_Wtn_Gateway_Adapter` isolates WTN HTTP transport and HTML parsing).
  - This separation makes external calls mockable and keeps transport concerns out of domain logic.

---

### Using Symfony components in the plugin

You can use individual Symfony components inside this WordPress plugin without adopting the full Symfony framework. Components are installed via Composer and autoloaded through the existing vendor/autoload.php that the plugin already requires.

General guidance
- Prefer using focused components to solve concrete problems; avoid introducing a parallel framework that duplicates WordPress features.
- Keep the integration at the Services layer so templates and controllers remain unaware of implementation details.
- Wrap components behind our existing interfaces to keep them optional and replaceable.

Recommended components and where they fit
- symfony/http-client
  - Purpose: Robust HTTP client for external API calls (timeouts, retries, middleware).
  - Placement: Used inside Infrastructure/Gateways/ adapters (e.g., Lta_Wtn_Gateway_Adapter) to replace wp_remote_* if desired.
  - Mapping: Implement canonical gateway ports (e.g. Rating_Gateway_Interface) and use HttpClient under the hood. Keep the port interface stable so the rest of the plugin is unaffected.
- symfony/cache
  - Purpose: Cache API responses or expensive computations (FilesystemAdapter, RedisAdapter, ArrayAdapter).
  - Placement: Infrastructure/Gateways/ or Services/ where computation caching helps.
  - Mapping: Optionally create a Cache port interface in Application/Ports/ or Domain/Ports/ and an adapter in Infrastructure/ that uses Symfony Cache. Alternatively, back with WordPress object cache/transients where available.
- symfony/serializer
  - Purpose: Serialize/deserialize DTOs and arrays (e.g., Club_Player_DTO) when exchanging structured data.
  - Placement: Services or Repositories that map between arrays and domain objects.
  - Mapping: Optional; the project currently uses simple constructors. Adopt where complex mappings arise.
- symfony/validator
  - Purpose: Declarative validation rules for input data.
  - Placement: Services/Validator or domain services that validate payloads.
  - Mapping: The project already has Services/Validator/Validator. If Symfony Validator is introduced, wrap it behind our Validator to avoid a double system.
- symfony/event-dispatcher
  - Purpose: Internal domain events decoupling.
  - Placement: Services layer to signal events like PlayerRegistered, WtnUpdated.
  - Mapping: Use for internal decoupling. For WordPress-wide events, continue using do_action/apply_filters.
- symfony/rate-limiter
  - Purpose: Throttle calls to external services (e.g., WTN lookups) to respect rate limits.
  - Placement: Services/External around API client calls.
- symfony/filesystem and symfony/finder
  - Purpose: Safer filesystem operations and file discovery (useful in Admin imports/exports).
  - Placement: Admin services (e.g., Admin_Import) and any file‑heavy features.
- symfony/options-resolver
  - Purpose: Robust handling and validation of associative configuration arrays.
  - Placement: Service constructors/configuration parsing.

Less recommended (use WordPress-native first)
- symfony/console: Prefer WP‑CLI for command‑line tasks in WordPress ecosystems.
- symfony/dependency-injection: Possible, but heavy for a WP plugin. If used, keep the container encapsulated and do not leak DI types across the codebase. The current simple constructor‑based DI is adequate.

Composer installation examples
```
composer require symfony/http-client:^7.0 symfony/cache:^7.0 symfony/rate-limiter:^7.0
# Optional extras depending on needs
composer require symfony/serializer:^7.0 symfony/validator:^7.0 symfony/filesystem:^7.0 symfony/finder:^7.0 symfony/options-resolver:^7.0
```

Example: Using HttpClient inside an alternate WTN gateway adapter
- Create Infrastructure/Gateways/Rating/Wtn_Http_Gateway_Adapter.php implementing Rating_Gateway_Interface.
- Inject Symfony HttpClientInterface.
- Implement fetch_player_rating() using HttpClient. Register this implementation when binding Rating_Gateway_Interface in Core_Service_Provider.

Operational notes
- Error handling: Convert component exceptions to WP_Error or domain exceptions to preserve existing error flows.
- Performance: Be mindful of autoloaded classes on every request. Only require components you use.
- Caching: In shared hosting, FilesystemAdapter is usually safe. Prefer RedisAdapter or APCuAdapter where available.
- Security: Follow WordPress nonces/cap checks for admin actions; Symfony components do not replace WP’s security model.

Decision summary
- Yes, Symfony can be used in this plugin selectively. Use individual components where they provide clear benefits (HTTP, caching, rate limiting, validation, filesystem). Keep them behind our Domain/Ports or Application/Ports interfaces to avoid framework lock‑in and to preserve compatibility with WordPress conventions.

---

### Templates

- templates/ contains all PHP view files. Avoid complex logic; pass data from PHP controllers/services.
- templates/includes/ holds shared partials (modals, alerts, loaders).
- Keep template functions (e.g., the_match_time) in a small view helper class under src/php/Public/ or Util.
- All dynamic application templates (279 files) strictly consume view model data through `$vm` enforced by `templates.require_vm` (303 total templates: 279 dynamic strictly enforced, 24 static fragments, modal shells, email boilerplate, and WordPress Core page/archive templates excluded via `exclude_prefixes`).

---

### JavaScript Architecture

- Single entry point: src/js/index.js initializes all features on document ready and on ajaxComplete.
- Features are organized by domain under src/js/features/* with their own initialize* functions.
- Use centralized AJAX helpers only:
  - getAjaxUrl() and getAjaxNonce() from src/js/config/ajax-config.js.
- Keep globals minimal. window.Racketmanager exists only for legacy compatibility, exposing thin shims where needed.
- Use data‑action hooks and delegated events (e.g., [data-action="open-match-status-modal"]) instead of inline onclick handlers.
- Error handling centralized in src/js/features/ajax/handle-ajax-error.js.

Legacy JS migration strategy
- Keep js/racketmanager.js but reduce it to shims that delegate to modules (as already done for statusModal).
- Gradually move each legacy function into src/js/features/* with an initialize function and, if necessary, a global shim.

---

### CSS/SCSS and Assets

- Author styles in scss/ and compile to dist/css/.
- Images, icons, and static assets live under assets/.
- Reference assets via RACKETMANAGER_URL in PHP templates or import in JS/CSS when bundled.

---

### Build & Distribution

- Use a bundler to compile src/js/index.js to dist/js/racketmanager.js and process CSS into dist/css/.
- Produce source maps in development and minified assets in production.
- Version assets with the plugin version via wp_enqueue_script/style (add a version argument) to bust caches.

Current setup (2025-11-04)
- JS build: esbuild bundles src/js/index.js → dist/js/racketmanager.js (package.json scripts: build, build:prod).
- CSS build: esbuild copies/minifies css/style.css, css/admin.css, css/modal.css, css/print.css → dist/css/*.css.
- Run locally:
  - npm install
  - npm run build (dev) or npm run build:prod (prod)
- CI: .gitHub/workflows/ci-release.yml runs npm run build:prod and verifies dist/js/racketmanager.js and dist/css/*.css exist; artifacts include dist/** and assets/**.

Example enqueue (frontend)
- In a Public\Assets class:

  public function enqueue() {
      wp_enqueue_style(
          'racketmanager',
          RACKETMANAGER_URL . 'dist/css/racketmanager.css',
          [],
          RACKETMANAGER_VER
      );

      wp_enqueue_script(
          'racketmanager',
          RACKETMANAGER_URL . 'dist/js/racketmanager.js',
          ['jquery', 'jquery-ui-core'],
          RACKETMANAGER_VER,
          true
      );

      wp_localize_script(
          'racketmanager',
          'ajax_var',
          [
              'url' => admin_url('admin-ajax.php'),
              'ajax_nonce' => wp_create_nonce('racketmanager_nonce'),
          ]
      );
  }

- The JS should only ever read AJAX details via getAjaxUrl()/getAjaxNonce().

---

### AJAX & REST

- Use dedicated controllers (src/php/Ajax/*) for admin-ajax actions. Validate nonces and capabilities.
- Return structured JSON: { message/msg, data, status, err_flds/err_msgs } so the centralized JS error handler can display field errors.
- If the plugin adds a REST API, mirror the structure under src/php/Rest/*.

---

### Coding Conventions

- PHP: PSR‑12 style, strict types when possible, namespaced classes, small single‑responsibility classes.
- JS: ES modules, no direct window.ajax_var usage outside ajax-config.js, favor feature initialize* functions.
- Templates: minimal logic, escape output properly (esc_html, esc_attr, esc_url, etc.).
- Naming: kebab‑case for files in assets, dash‑separated template names, PascalCase for PHP classes.

---

### Testing & Quality

- Linters: ESLint + Prettier for JS; PHP_CodeSniffer with WordPress ruleset for PHP.
- Optional unit tests: PHPUnit for PHP, Jest/Vitest for JS.
- Smoke tests for critical user flows (match status modal, purchase orders, match updates).

---

### Migration Checklist (Incremental)

1) JS
- Keep src/js/index.js as the single entry point.
- Migrate functions from js/racketmanager.js into src/js/features/*.
- Provide legacy shims until templates are fully decoupled from globals.

2) PHP
- Introduce Composer autoload (optional). Move classes under src/php and namespaced Racketmanager\\.
- Centralize hooks in a Plugin class and split Admin/Public concerns.

3) Templates
- Remove inline JS handlers over time; favor data-action hooks.
- Keep includes/ for shared partials.

4) Build
- Add a bundler config and output to dist/.
- Update enqueue to load dist assets and localize ajax_var once.

5) Docs & QA
- Maintain this architecture document.
- Add CONTRIBUTING.md with setup, build and coding standards.

---

### Current Project Alignment

- The repository already uses src/js/index.js and modular features (e.g., modals/match-status-modal.js), with centralized AJAX helpers. Continue this direction.
- js/racketmanager.js should remain only as a compatibility layer while features are migrated.
- Templates have started using data-action hooks. Maintain this pattern to reduce JS coupling.

This structure keeps the plugin maintainable, testable, and consistent with WordPress standards while enabling gradual migration from legacy code.

---

### Backward Compatibility Policy Update

As of the latest changes, legacy global JavaScript hooks for match rubber status have been removed:

- Removed global Racketmanager.setMatchRubberStatus and any delegated handlers tied to data-action="set-match-rubber-status".
- The supported pattern is the modular, delegated approach provided by src/js/features/match/rubber-status-modal.js:
  - Open modal: [data-action="open-rubber-status-modal"]
  - Save status: [data-action="set-rubber-status"]

Templates must not use inline onclick handlers. Instead, render semantic buttons/links with the appropriate data-action attributes inside the correct modal/form.

This keeps the codebase consistent with the modular architecture and avoids reliance on global shims.

Additionally, the UI helpers for updating rubber status messages and classes are now modular:
- src/js/features/match/rubber-status-ui.js exports setRubberStatusMessages, setRubberStatusClasses, and setTeamMessage.
- The legacy implementations Racketmanager.setRubberStatusMessages, Racketmanager.setRubberStatusClasses, and Racketmanager.setTeamMessage have been removed from js/racketmanager.js.
- Modular callers (rubber-status-modal.js and set-match-status.js) import and use these helpers directly.


---

### Auth (Login & Reset Password)

- Modular JS modules handle login and reset password under src/js/features/auth/:
  - src/js/features/auth/login.js exports initializeLogin() and submitLogin().
  - src/js/features/auth/reset-password.js exports initializeResetPassword() and submitResetPassword().
- Delegated data-action hooks (no inline onclick):
  - Login submit button: [data-action="login-submit"]
  - Reset password submit button: [data-action="reset-password"]
- Both modules use centralized AJAX helpers (getAjaxUrl/getAjaxNonce) and the shared error handler.

Legacy removal
- Removed global functions from js/racketmanager.js:
  - Racketmanager.login
  - Racketmanager.resetPassword
- Templates must not use inline handlers like onclick="Racketmanager.login(this)". Render semantic buttons with data-action attributes instead.



---

### Finalized JavaScript Policy (2025-10-23)

- No legacy JS enqueue
  - The legacy file js/racketmanager.js is no longer enqueued. All frontend behavior lives under src/js/ with a single entry point at src/js/index.js.
  - Do not reintroduce legacy globals or inline scripts.

- Delegated event handlers by default
  - Use data-action attributes and delegated handlers bound to document with a namespaced event (e.g., .racketmanager.feature).
  - Avoid inline onclick/onchange in templates. Prefer semantic attributes (data-*) that modules subscribe to.

- Centralized AJAX error handling
  - Use src/js/features/ajax/handle-ajax-error.js for all AJAX failures. It renders messages into provided containers and applies field-level validation when available.

- Minimal globals policy
  - Only window.Racketmanager.loadingModal is supported for compatibility with templates that reference the loading modal selector.
  - Do not expose new globals. Features should be imported and initialized via src/js/index.js.

- Rollback strategy removed
  - The temporary rollback path that conditionally enqueued the legacy file has been decommissioned. Do not rely on legacy functions.
  - All features must operate via modular modules and delegated handlers.

- Dynamic content and re-initialization
  - Delegated handlers naturally support dynamically injected content via AJAX.
  - For components that require direct bindings (e.g., certain checkboxes or third-party widgets), re-run their initialize* functions from the ajaxComplete re-initializer in src/js/index.js.

- Adding new features
  - Create a module under src/js/features/<area>/ and export an initialize* function.
  - Import and invoke the initializer from src/js/index.js on document ready (and optionally on ajaxComplete if needed).
  - Use centralized utilities (ajax-config, handle-ajax-error, logger/telemetry if enabled) and follow the data-action + delegated handler pattern.


---

### Current setup vs architecture (2025-11-04)

This section summarizes how the current codebase aligns with the architecture described above and highlights any gaps or intentional deviations.

Alignment highlights
- Bootstrap (racketmanager.php)
  - Uses an ABSPATH guard and defines core constants (RACKETMANAGER_PATH/URL/VERSION/etc.).
  - Loads Composer’s autoloader if present: vendor/autoload.php. ✓ See racketmanager.php lines 45–51.
  - Registers activation/deactivation hooks to Racketmanager\Activator. ✓
  - Defers initialization to hooks (plugins_loaded) and limits work at file load. ✓
  - Loads i18n via load_plugin_textdomain(). ✓
- Autoloading and namespaces
  - Composer configured with PSR‑4 for "Racketmanager\\" → "src/php/" and no classmap. ✓ See composer.json.
  - Legacy include/ shims exist only to forward external direct requires to PSR‑4 classes (Admin, Activator, RacketManager). ✓ Intentional, to be removed after a stable cycle.
- Core structure under src/php/
  - Central class Racketmanager\RacketManager used as the main service/container. ✓
  - Admin class Racketmanager\Admin extends RacketManager but is instantiated only in admin context and handles admin UI screens and assets. ✓
  - AJAX controllers under src/php/Ajax/ (e.g., Ajax_Tournament) register endpoints and return JSON. ✓
  - Services under src/php/Services/ (e.g., Validator, Stripe_Settings) implement business logic. ✓
  - Domain models and utilities exist under src/php/Domain and src/php/Util respectively. ✓
  - Sports: class files live in src/php/sports and registrar scripts (lowercase) are loaded manually by RacketManager::load_libraries() as documented. ✓
- REST layer
  - Rest_Routes class is referenced and initialized via Rest_Routes::single(). ✓ (REST usage present if routes are defined there.)
- Templates
  - PHP templates are in templates/ with shared partials under templates/includes/ (e.g., templates/includes/team.php). ✓
  - Template helpers remain in template-tags.php and functions.php; they are included from RacketManager::load_libraries(). ✓
- JavaScript
  - Modular source exists under src/js/ with index.js, utils/, and features/. There is no core/ module: the unused empty placeholders (core/initialisation.js, core/ajax-complete.js) were removed. ✓
  - A documented migration plan exists for moving legacy JS into modules (docs/archive/migration-plan.md). ✓
  - A legacy script exists at js/racketmanager.legacy.js, acting as compatibility glue. ✓

Notable differences or open items
- Service container naming
  - The architecture.md suggests a src/php/Plugin.php acting as the main container. The project uses src/php/RacketManager.php for this role. This is functionally equivalent and aligned; no change required. (Doc already treats naming as advisory.)
- Admin dependency on WP admin helpers
  - Admin::__construct() requires ABSPATH . 'wp-admin/includes/template.php' to access meta box helpers. This is an acceptable admin‑only dependency and is documented inline. ✓
- JS build artifacts
  - Build configured: src/js/index.js is bundled by esbuild to dist/js/racketmanager.js (see package.json). RacketManager::load_scripts() enqueues the dist bundle via wp_register_script_module. CSS build remains TODO if/when a Sass pipeline is added.
- Legacy shims
  - include/ contains thin shims for a few classes. This is intentional for a stabilization period and noted in docs/archive/psr4-relocation-plan.md. Removal is planned after one stable release without external direct requires. ✓/TODO later.
- Repositories layer
  - The architecture outlines a Repositories/ layer as optional. If data access abstractions are mixed into Services/ or Domain/ today, consider extracting to Repositories/ incrementally. TODO (as needed).

Recent confirmations (2025‑11‑28)
- Single‑instance bootstrap is implemented: Admin is the only instance in dashboard; RacketManager otherwise. This resolved duplicate hooks (e.g., racketmanager_mail) caused by double instantiation. ✓
- calculate_player_ratings flow moved to Player_Management_Service with RacketManager delegating; it uses Club_Player_Management_Service::get_registered_players_list() to determine the player set. ✓
- External API client architecture established: Rating_Gateway_Interface (Domain/Ports) and Lta_Wtn_Gateway_Adapter (Infrastructure/Gateways/Rating); services inject canonical ports. ✓

Verification pointers
- Composer autoload works end‑to‑end: vendor/autoload.php is loaded by racketmanager.php; classes resolve via PSR‑4; Stripe SDK is required via composer.json and used via \Stripe\StripeClient in Ajax_Tournament. ✓
- Sports registrars load as per design (lowercase non‑class .php files), while sports classes autoload lazily via PSR‑4. ✓
- Admin loads only in dashboard context; public hooks and shortcodes are wired in RacketManager initialization. ✓

Next small steps (non‑blocking)
- JS build outputs: verify bundler configuration outputs to dist/js and dist/css and that enqueue handles production/minified assets.
- Begin pruning legacy include/ shims after one stable release window without external direct requires.
- Consider introducing a Repositories/ namespace for complex data access patterns to decouple from Services/.



---

### How the JavaScript build step is triggered (2025-11-04)

There is no automatic PHP-side build. The JavaScript bundle is produced on demand using the NPM scripts defined in package.json.

- Local development:
  - From the plugin directory (wp-content/plugins/racketmanager):
    - npm install
    - npm run build        # fast build with sourcemap
    - npm run build:prod   # minified build for release
- What it does:
  - Bundles src/js/index.js and its imports into dist/js/racketmanager.js (ESM). Racketmanager\RacketManager::load_scripts() enqueues this file via wp_register_script_module.
- CI/release recommendations:
  - Run npm ci && npm run build:prod as part of your release or deployment pipeline so dist/js/racketmanager.js is present on the server.
- Verifying:
  - Load any front-end page and check the Network tab for /wp-content/plugins/racketmanager/dist/js/racketmanager.js. The console should be free of module load errors.
- Notes:
  - If dist/js/racketmanager.js is missing, the front-end module will not load. Build the assets using the commands above.


### RacketManager Plugin Architecture

This document describes the recommended, future‑proof structure for the RacketManager WordPress plugin. It aligns with WordPress best practices and the project’s current move toward modular JavaScript.

---

### Top‑Level Layout

wp-content/plugins/racketmanager/
- racketmanager.php               (Plugin bootstrap: headers, constants, hooks, enqueue)
- readme.txt                      (WP.org style readme if applicable)
- composer.json                   (Optional: PSR‑4 autoload for PHP)
- package.json                    (Bundler and tooling)
- qodana.yaml / phpcs.xml         (Quality config; optional)
- languages/                      (Translation files, .mo/.po)
- assets/
  - images/
  - icons/
- templates/
  - includes/                     (Shared partials, modals, etc.)
- src/
  - php/                          (If using PSR‑4; otherwise use includes/)
    - Plugin.php                  (Main plugin class / service container)
    - Activator.php               (Activation/deactivation hooks handler; PSR‑4 bridge allowed)
    - Admin/                      (Admin‑only screens, settings pages)
    - Public/                     (Frontend hooks, shortcodes/blocks)
    - Ajax/                       (AJAX controllers for wp‑ajax)
    - Rest/                       (REST controllers, if used)
    - Domain/                     (Entities/Models, Ports/ for Domain_Ports)
    - Application/                (Use-case handlers, Ports/ for Application_Ports)
    - Infrastructure/             (Concrete adapters and external integrations in Gateways/)
    - Repositories/               (Data access abstraction)
    - Services/                   (Legacy business logic, helpers pending migration)
    - Util/                       (Utility classes)
  - js/
    - index.js                    (Single JS entry point)
    - config/
      - ajax-config.js            (Centralized WordPress AJAX URL + nonce) 
      - constants.js              (Global constants, minimal globals)
    - utils/                      (UI helpers, shared functions)
    - features/
      - ajax/                     (Centralized error handling, etc.)
      - forms/                    (Form UX: password toggle, checkboxes)
      - navigation/               (Navigation, popstate, etc.)
      - autocomplete/
      - teams/
      - favourites/
      - printing/
      - tabdata/
      - tournaments/
      - modals/
        - index.js                (Modals aggregate)
        - modal-utils.js          (Shared modal helpers)
        - match-status-modal.js   (Modular match status modal)
        - po-modal.js
        - po-set-purchase-order.js
      - account/
      - club/
      - player/
    - legacy/                     (Optional, for thin shims only)
- dist/
  - js/
    - racketmanager.js            (Built bundle from src/js/index.js)
  - css/
    - racketmanager.css           (Built CSS)
- scss/                           (If using Sass; otherwise css/)
- js/                             (Legacy file(s) for BC; use only as shims)
  - racketmanager.js              (Thin wrappers delegating to modules)
- docs/
  - architecture.md               (This document)

Notes
- Keep business logic in PHP classes under src/php (or includes/ if not using Composer), not inside templates.
- Templates should remain logic‑light and receive data from controllers/services.

---

### PHP Architecture

- Namespace: Racketmanager\ for all PHP classes.
- Autoloading: Prefer Composer PSR‑4 mapping, e.g. "Racketmanager\\": "src/php/". If not using Composer, require files in racketmanager.php.
- Bootstrap flow (racketmanager.php):
  - Define constants: RACKETMANAGER_PATH, RACKETMANAGER_URL, RACKETMANAGER_VER.
  - Load autoloader (Composer) or requires.
  - Instantiate a Plugin (service) class that:
    - Registers hooks for activation/deactivation.
    - Wires Admin and Public components.
    - Registers AJAX/REST controllers.

Suggested responsibilities
- Public\Assets: Handles enqueueing frontend CSS/JS.
- Admin\Assets: Handles admin CSS/JS.
- Ajax\*: Each action (e.g. racketmanager_match_status) has a controller method that validates nonce/capabilities and returns wp_send_json_* responses.
- Rest\*: For REST endpoints if/when needed.
- Services\*: Reusable business logic.
- Repositories\*: Data access (WP_Query, custom tables, etc.).
- Util\*: Pure helpers.

---

### Templates

- templates/ contains all PHP view files. Avoid complex logic; pass data from PHP controllers/services.
- templates/includes/ holds shared partials (modals, alerts, loaders).
- Keep template functions (e.g., the_match_time) in a small view helper class under src/php/Public/ or Util.

---

### JavaScript Architecture

- Single entry point: src/js/index.js initializes all features on document ready and on ajaxComplete.
- Features are organized by domain under src/js/features/* with their own initialize* functions.
- Use centralized AJAX helpers only:
  - getAjaxUrl() and getAjaxNonce() from src/js/config/ajax-config.js.
- Keep globals minimal. window.Racketmanager exists only for legacy compatibility, exposing thin shims where needed.
- Use data‑action hooks and delegated events (e.g., [data-action="open-match-status-modal"]) instead of inline onclick handlers.
- Error handling centralized in src/js/features/ajax/handle-ajax-error.js.

Legacy JS migration strategy
- Keep js/racketmanager.js but reduce it to shims that delegate to modules (as already done for statusModal).
- Gradually move each legacy function into src/js/features/* with an initialize function and, if necessary, a global shim.

---

This structure keeps the plugin maintainable, testable, and consistent with WordPress standards while enabling gradual migration from legacy code.

---

### Backward Compatibility Policy Update

As of the latest changes, legacy global JavaScript hooks for match rubber status have been removed:

- Removed global Racketmanager.setMatchRubberStatus and any delegated handlers tied to data-action="set-match-rubber-status".
- The supported pattern is the modular, delegated approach provided by src/js/features/match/rubber-status-modal.js:
  - Open modal: [data-action="open-rubber-status-modal"]
  - Save status: [data-action="set-rubber-status"]

Templates must not use inline onclick handlers. Instead, render semantic buttons/links with the appropriate data-action attributes inside the correct modal/form.

This keeps the codebase consistent with the modular architecture and avoids reliance on global shims.

Additionally, the UI helpers for updating rubber status messages and classes are now modular:
- src/js/features/match/rubber-status-ui.js exports setRubberStatusMessages, setRubberStatusClasses, and setTeamMessage.
- The legacy implementations Racketmanager.setRubberStatusMessages, Racketmanager.setRubberStatusClasses, and Racketmanager.setTeamMessage have been removed from js/racketmanager.js.
- Modular callers (rubber-status-modal.js and set-match-status.js) import and use these helpers directly.


---

### Auth (Login & Reset Password)

- Modular JS modules handle login and reset password under src/js/features/auth/:
  - src/js/features/auth/login.js exports initializeLogin() and submitLogin().
  - src/js/features/auth/reset-password.js exports initializeResetPassword() and submitResetPassword().
- Delegated data-action hooks (no inline onclick):
  - Login submit button: [data-action="login-submit"]
  - Reset password submit button: [data-action="reset-password"]
- Both modules use centralized AJAX helpers (getAjaxUrl/getAjaxNonce) and the shared error handler.

Legacy removal
- Removed global functions from js/racketmanager.js:
  - Racketmanager.login
  - Racketmanager.resetPassword
- Templates must not use inline handlers like onclick="Racketmanager.login(this)". Render semantic buttons with data-action attributes instead.



---

### Finalized JavaScript Policy (2025-10-23)

- No legacy JS enqueue
  - The legacy file js/racketmanager.js is no longer enqueued. All frontend behavior lives under src/js/ with a single entry point at src/js/index.js.
  - Do not reintroduce legacy globals or inline scripts.

- Delegated event handlers by default
  - Use data-action attributes and delegated handlers bound to document with a namespaced event (e.g., .racketmanager.feature).
  - Avoid inline onclick/onchange in templates. Prefer semantic attributes (data-*) that modules subscribe to.

- Centralized AJAX error handling
  - Use src/js/features/ajax/handle-ajax-error.js for all AJAX failures. It renders messages into provided containers and applies field-level validation when available.

- Minimal globals policy
  - Only window.Racketmanager.loadingModal is supported for compatibility with templates that reference the loading modal selector.
  - Do not expose new globals. Features should be imported and initialized via src/js/index.js.

- Rollback strategy removed
  - The temporary rollback path that conditionally enqueued the legacy file has been decommissioned. Do not rely on legacy functions.
  - All features must operate via modular modules and delegated handlers.

- Dynamic content and re-initialization
  - Delegated handlers naturally support dynamically injected content via AJAX.
  - For components that require direct bindings (e.g., certain checkboxes or third-party widgets), re-run their initialize* functions from the ajaxComplete re-initializer in src/js/index.js.

- Adding new features
  - Create a module under src/js/features/<area>/ and export an initialize* function.
  - Import and invoke the initializer from src/js/index.js on document ready (and optionally on ajaxComplete if needed).
  - Use centralized utilities (ajax-config, handle-ajax-error, logger/telemetry if enabled) and follow the data-action + delegated handler pattern.


---

### Current setup vs architecture (2025-11-04)

This section summarizes how the current codebase aligns with the architecture described above and highlights any gaps or intentional deviations.

Alignment highlights
- Bootstrap (racketmanager.php)
  - Uses an ABSPATH guard and defines core constants (RACKETMANAGER_PATH/URL/VERSION/etc.).
  - Loads Composer’s autoloader if present: vendor/autoload.php. ✓ See racketmanager.php lines 45–51.
  - Registers activation/deactivation hooks to Racketmanager\Activator. ✓
  - Defers initialization to hooks (plugins_loaded) and limits work at file load. ✓
  - Loads i18n via load_plugin_textdomain(). ✓
- Autoloading and namespaces
  - Composer configured with PSR‑4 for "Racketmanager\\" → "src/php/" and no classmap. ✓ See composer.json.
  - Legacy include/ shims exist only to forward external direct requires to PSR‑4 classes (Admin, Activator, RacketManager). ✓ Intentional, to be removed after a stable cycle.
- Core structure under src/php/
  - Central class Racketmanager\RacketManager used as the main service/container. ✓
  - Admin class Racketmanager\Admin extends RacketManager but is instantiated only in admin context and handles admin UI screens and assets. ✓
  - AJAX controllers under src/php/Ajax/ (e.g., Ajax_Tournament) register endpoints and return JSON. ✓
  - Services under src/php/Services/ (e.g., Validator, Stripe_Settings) implement business logic. ✓
  - Domain models and utilities exist under src/php/Domain and src/php/Util respectively. ✓
  - Sports: class files live in src/php/sports and registrar scripts (lowercase) are loaded manually by RacketManager::load_libraries() as documented. ✓
- REST layer
  - Rest_Routes class is referenced and initialized via Rest_Routes::single(). ✓ (REST usage present if routes are defined there.)
- Templates
  - PHP templates are in templates/ with shared partials under templates/includes/ (e.g., templates/includes/team.php). ✓
  - Template helpers remain in template-tags.php and functions.php; they are included from RacketManager::load_libraries(). ✓
- JavaScript
  - Modular source exists under src/js/ with index.js, utils/, and features/. There is no core/ module: the unused empty placeholders (core/initialisation.js, core/ajax-complete.js) were removed. ✓
  - A documented migration plan exists for moving legacy JS into modules (docs/archive/migration-plan.md). ✓
  - A legacy script exists at js/racketmanager.legacy.js, acting as compatibility glue. ✓

Notable differences or open items
- Service container naming
  - The architecture.md suggests a src/php/Plugin.php acting as the main container. The project uses src/php/RacketManager.php for this role. This is functionally equivalent and aligned; no change required. (Doc already treats naming as advisory.)
- Admin dependency on WP admin helpers
  - Admin::__construct() requires ABSPATH . 'wp-admin/includes/template.php' to access meta box helpers. This is an acceptable admin‑only dependency and is documented inline. ✓
- JS build artifacts
  - Build configured: src/js/index.js is bundled by esbuild to dist/js/racketmanager.js (see package.json). RacketManager::load_scripts() enqueues the dist bundle via wp_register_script_module. CSS build remains TODO if/when a Sass pipeline is added.
- Legacy shims
  - include/ contains thin shims for a few classes. This is intentional for a stabilization period and noted in docs/archive/psr4-relocation-plan.md. Removal is planned after one stable release without external direct requires. ✓/TODO later.
- Repositories layer
  - The architecture outlines a Repositories/ layer as optional. If data access abstractions are mixed into Services/ or Domain/ today, consider extracting to Repositories/ incrementally. TODO (as needed).

Verification pointers
- Composer autoload works end‑to‑end: vendor/autoload.php is loaded by racketmanager.php; classes resolve via PSR‑4; Stripe SDK is required via composer.json and used via \Stripe\StripeClient in Ajax_Tournament. ✓
- Sports registrars load as per design (lowercase non‑class .php files), while sports classes autoload lazily via PSR‑4. ✓
- Admin loads only in dashboard context; public hooks and shortcodes are wired in RacketManager initialization. ✓

Next small steps (non‑blocking)
- JS build outputs: verify bundler configuration outputs to dist/js and dist/css and that enqueue handles production/minified assets.
- Begin pruning legacy include/ shims after one stable release window without external direct requires.
- Consider introducing a Repositories/ namespace for complex data access patterns to decouple from Services/.

---

### How the JavaScript build step is triggered (2025-11-04)

There is no automatic PHP-side build. The JavaScript bundle is produced on demand using the NPM scripts defined in package.json.

- Local development:
  - From the plugin directory (wp-content/plugins/racketmanager):
    - npm install
    - npm run build        # fast build with sourcemap
    - npm run build:prod   # minified build for release
- What it does:
  - Bundles src/js/index.js and its imports into dist/js/racketmanager.js (ESM). Racketmanager\RacketManager::load_scripts() enqueues this file via wp_register_script_module.
- CI/release recommendations:
  - Run npm ci && npm run build:prod as part of your release or deployment pipeline so dist/js/racketmanager.js is present on the server.
- Verifying:
  - Load any front-end page and check the Network tab for /wp-content/plugins/racketmanager/dist/js/racketmanager.js. The console should be free of module load errors.
- Notes:
  - If dist/js/racketmanager.js is missing, the front-end module will not load. Build the assets using the commands above.

#### CI configuration (GitHub Actions)
- This repository includes a workflow that runs the JS build during CI:
  - File: wp-content/plugins/racketmanager/.github/workflows/ci-release.yml
  - It performs: composer install --no-dev -o, npm ci, npm run build:prod, verifies dist/js/racketmanager.js exists, and uploads build artifacts.
- To trigger:
  - Push to main/master, open a pull request, tag a release like v10.0.0, or run manually via workflow_dispatch.


---

### Exceptions

- Location: src/php/Exceptions/
- Namespace: Racketmanager\\Exceptions\\ (PSR-4 is already configured in composer.json).
- Base class: Create a minimal base exception, e.g., Racketmanager\\Exceptions\\Plugin_Exception extends \\RuntimeException. Use this as the parent for plugin-specific errors.
- Sub-namespaces: For clarity you may organize exceptions by area, e.g., Exceptions\\Domain, Exceptions\\Services, Exceptions\\Repositories.
- Usage guidance:
  - Throw domain-/service-specific exceptions rather than generic Exception.
  - Catch and translate exceptions at boundaries (AJAX/REST controllers) into appropriate wp_send_json_* responses.
  - Keep exceptions thin (no heavy logic); include actionable messages and codes where appropriate.

The architectural relationship between these components in a proper Domain-Driven Design (DDD) approach ensures a clear separation of concerns, improved testability, and a robust data flow. Based on the recent refactoring of the `Results_Checker` module, here is the established relationship and the role of each component:

### 1. Domain Objects (Entities)
Entities represent the **core business concepts** and their state.
- **Role**: They hold the "source of truth" for the domain's data and internal business rules.
- **Relationship**:
  - They should be decoupled from the database and presentation layers.
  - To remain "lightweight," they should store **IDs of related objects** (e.g., `$match_id`, `$player_id`) rather than the full objects themselves. This prevents deep, unnecessary hydration of the object graph when only the core entity is needed.
  - They are often instantiated from a **DTO** or an array of data.

### 2. Data Transfer Objects (DTOs)
DTOs are simple, typed containers used to **move data between layers**.
- **Role**: They act as a "contract" for data passing, ensuring that the receiver gets exactly what it expects without needing to know about the source (e.g., a database row or a form submission).
- **Relationship**:
  - **Repository → Entity**: The Repository fetches raw data, maps it to a DTO (like `Results_Checker_Data`), and passes that DTO to the Entity's constructor.
  - **Service → Repository**: When creating or updating, a Service might pass a DTO to the Repository to ensure type-safe data persistence.

### 3. View Models
View Models are **pure data structures** designed specifically for the template/UI.
- **Role**: They contain only the final, formatted strings and booleans needed for display (e.g., `$formatted_date`, `$match_link`).
- **Relationship**:
  - They contain **zero logic**. If a template needs to decide whether to show a button or how to format a URL, that logic should have already been processed and stored in the View Model.
  - They are the output of a **Presenter**.

### 4. Presenters
Presenters are services that bridge the gap between **Domain Entities** and **View Models**.
- **Role**: They handle the "translation" and "hydration" logic required for display.
- **Relationship**:
  - **Entity + Repositories → View Model**: The Presenter takes a Domain Entity, uses various Repositories to fetch related objects (like a `Fixture` or `Player` based on IDs in the entity), formats the data (dates, URLs, translations), and returns a populated **View Model**.
  - This keeps the Domain Entity clean and the Template logic-less.

### 5. Enums
Enums provide **type-safety and semantic meaning** to statuses and categories.
- **Role**: They replace "magic numbers" (like `status = 1`) with human-readable, typed constants (like `Results_Checker_Status::APPROVED`).
- **Relationship**:
  - Used by the **Entity** to enforce valid states.
  - Used by the **Presenter** (often via a `match` expression) to determine which human-readable label or CSS class to include in the **View Model**.

---

### Recent Refactorings (2026-04)

The project has undergone several key refactorings to improve maintainability, reduce complexity, and enforce stricter coding standards:

#### 1. Results Checker Presentation Layer
- **Cognitive Complexity & Return Limits**: The `Results_Checker_Presenter` has been refactored to strictly adhere to a maximum of **3 return statements per method**. Logic was extracted into private helper methods (`resolve_match_link`, `generate_match_title`, etc.) to keep methods focused and readable.
- **Constant Management**: Introduced class constants (`MATCH_URL`, `LEAGUE_URL`, etc.) for repeated URL-related literals to improve maintainability and follow WordPress translation standards.
- **Link Generation Logic**: The logic for generating match links (Box leagues, Tournaments, Standard leagues) has been fully modernized, mirroring and decoupling from legacy `Racketmanager_Match::set_link()`.

#### 2. Notification Service
- **Logic Deduplication**: Extracted shared logic for fixture-related notifications (league retrieval, fixture validation, email header preparation) into a new private helper method `prepare_notification_base_data`, significantly reducing code duplication between `send_next_match_notification` and `send_date_change_notification`.
- **Result Error Notifications**: Updated `send_result_error_notification` to correctly identify and notify both the team captain and the club's match secretary, replacing reliance on the legacy `home_captain` property while maintaining it as a fallback.

#### 3. Container Bootstrap
- **Modular Service Registration**: The `Container_Bootstrap::register_services` method was refactored into focused sub-methods (`register_core_services`, `register_fixture_services`, `register_result_services`) to adhere to line length limits (under 150 lines) and improve readability.
- **Provider Refactoring (Historical)**: Previously used `Repository_Provider` and `Fixture_Service_Provider` as service-locator bags; these were decommissioned in December 2026 in favor of explicit typed constructor-based dependency injection.
- **Circular Dependency Resolution**: Refactored `Fixture_Service`, `Fixture_Permission_Service`, and `Fixture_Detail_Service` to use explicit constructor-based dependency injection. This broke infinite recursion loops in the service container caused by indirect circular lookups via the `Fixture_Service_Provider`.

---

### Summary of the Flow

#### 1. Command / Write Flow
1. **Controller / Shortcode Adapter** receives HTTP request / input.
2. **Controller / Adapter** maps input into a typed Command DTO and invokes the **Command Handler** in `Application/`.
3. **Command Handler** loads Domain Entities via **Repository Interfaces**, invokes Domain business logic / policies, and persists changes through Repository Interfaces.
4. **Command Handler** returns an Application Result / status DTO.

#### 2. Query / Read & Presentation Flow
1. **Driving Adapter** (e.g., Shortcode Adapter, REST Controller, Admin Controller) dispatches a Query to the matching **Query Handler** in `Application/`.
2. **Query Handler** interacts with Repository Interfaces and Domain Services to fetch entities or project read data.
3. **Query Handler** returns a pure, typed Application Result DTO (e.g. `Club_Competitions_Result`, `League_Standings_Result`, `Tournament_Overview_Result`), completely free of `Presentation\` view models or presenters.
4. **Driving Adapter** passes the Application Result DTO to a **Presenter** in `Presentation/Presenters/` (e.g. `Club_Presenter`, `Match_Shortcode_Presenter`).
5. **Presenter** hydrates related display data (URLs, dates, translations) and formats into an immutable **View Model** (e.g. `Shortcode_View_Model`, `Tournament_Draw_Page_View_Model`).
6. **Adapter** passes the View Model to the **Renderer** (`Shortcode_Template_Renderer`) or template, which simply echoes its properties.

This structure ensures that your **Domain Entity** and **Application Handler** stay pure, your **Repository** handles persistence, your **Presenter** handles formatting, and your **View Model** ensures the UI is decoupled from the underlying domain and application logic.
