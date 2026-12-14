---
sessionId: session-261214-124712-xpid
---

# Requirements

### Overview & Goals
Implement audit roadmap item **P2-4** (findings DEL-1, DEL-6): retire the `Racketmanager\RacketManager` singleton/service locator and `functions.php`, and move the rewrite tags to `Infrastructure/Wordpress/`.

### Scope
In: remove `RacketManager::get_instance()`/`resolve_service()`, move its hook callbacks to Infrastructure adapters, stop setting `$GLOBALS['racketmanager']`, delete `functions.php` (dead `debug_to_console`, `log_trace`, `wp_get_current_url`) and register the 28 rewrite tags from an Infrastructure class. Update the audit doc and architecture rules.
Out: other P2 items (P2-5 presenters), dissolving remaining `Services/` classes.

### Functional Requirements
- Plugin behaviour is unchanged: same hooks, same priorities, same rewrite tags, templates, widgets, mail filters, exports, login redirect.
- No production code references `RacketManager` class, `get_instance()` or `$GLOBALS['racketmanager']`.
- `functions.php` no longer exists or is loaded.
- No new baseline entries.

# Technical Design

### Current Implementation
- `src/php/RacketManager.php` (562 lines): `get_instance()`, `resolve_service()`, public mutable props, hook callbacks (`set_page_title`, `chase_pending_*`, `add_racketmanager_templates`, `racketmanager_load_template`, `register_widget`, `init_components`, `handle_exports`, `load_shortcodes`, `load_scripts/styles`, `racketmanager_locale`, `racketmanager_mail`, `redirect_to_login`, `get_options/set_options`, `set_message`, `get_season`, etc.).
- `Plugin_Bootstrap.php` sets `$GLOBALS['racketmanager']` (l.147), falls back to `RacketManager::get_instance()` (l.166), requires `functions.php` (l.324).
- Type references to `RacketManager` exist in Admin, Ajax controllers, `Component_Coordinator(_Interface)`, `Export_Delivery_Adapter`, `Rest/*`, `Public/Shortcodes`, `Presentation_Service_Provider`, `Repositories/Club_Repository`, several `Services/*` and container providers.
- `functions.php` registers 28 rewrite tags on `init` via `create_new_url_querystring`.

### Key Decisions
- Each singleton responsibility moves to a small constructor-injected class in `Infrastructure/Wordpress/<Area>/` (hooks registered there, logic delegating to existing Application ports/services), registered in a `*_Service_Provider` and booted by `Plugin_Bootstrap`.
- Rewrite tags go to `Infrastructure/Wordpress/Rewrite/Rewrite_Tag_Registrar` with a typed constant map.
- Dead helpers are deleted, not migrated.
- Consumers that read options/site data use `Option_Service`/settings ports, not the singleton.

### Proposed Changes
1. Inventory every use of `RacketManager` (grep for type hints, `$racketmanager`, `get_instance`, `resolve_service`) and map each method to its new home.
2. Add `Rewrite_Tag_Registrar`; hook on `init` from bootstrap.
3. Extract hook-callback groups (templates, assets/locale, mail/login redirect, widgets/shortcodes/components/exports, pending-result chasing) into Infrastructure adapters.
4. Replace consumers' `RacketManager` dependencies with the specific ports; update providers and `Component_Coordinator(_Interface)`.
5. Delete `RacketManager.php` and `functions.php`; drop `require_once` and `$GLOBALS['racketmanager']` in `Plugin_Bootstrap`; update `racketmanager.php`.
6. Add strict rule(s) e.g. `all.no_racketmanager_singleton` in `tests/Architecture/Rules/Layer_Rules.php` with positive/negative cases in `Layer_Rules_Test.php`; clean `Dead_Code_Decisions.php` and baselines (shrink only); update audit doc status for DEL-1, DEL-6, P2-4.

### Risks
- Hook order/priority regressions: preserve registration timing in bootstrap and add tests per adapter.
- Third-party theme/plugins or templates using `global $racketmanager`: grep templates and `Public_Api`; keep `Public_Api` as the external surface.
- Circular dependencies when removing the locator: resolve via constructor injection of narrow ports.

# Testing

### Validation Approach
- `./vendor/bin/phpunit` (all suites incl. Architecture), `npm test`, `composer phpcs -- <touched files>`, `composer phpstan`.

### Key Scenarios
- Unit tests per new adapter assert the hooks registered and delegation.
- Rewrite tag registrar registers all 28 tags with the same patterns.
- Container boot smoke test passes without `RacketManager`.

### Edge Cases
- New rule fails on a snippet referencing `RacketManager::get_instance()`; `Baseline_Integrity_Test` passes; baseline regeneration twice gives no diff.

# Delivery Steps

### ✓ Step 1: Move rewrite tags and delete functions.php
Rewrite tags are registered from Infrastructure and `functions.php` is gone.

- Add `Infrastructure/Wordpress/Rewrite/Rewrite_Tag_Registrar` with the 28 tags and a unit test.
- Register it on `init` from `Plugin_Bootstrap`.
- Delete `functions.php` and its `require_once`; remove dead helpers and fix tests/dead-code decisions referencing it.

### ✓ Step 2: Extract RacketManager hook callbacks into Infrastructure adapters
Every hook callback formerly on `RacketManager` lives in an injected Infrastructure class.

- Create adapters for templates, assets/locale, mail/login redirect, widgets/shortcodes/components/exports, and pending-result chasing under `Infrastructure/Wordpress/`.
- Register them in service providers and boot them from `Plugin_Bootstrap` with unchanged hook names/priorities.
- Add unit tests for each adapter.

### ✓ Step 3: Replace RacketManager consumers with ports
No class depends on `RacketManager` any more.

- Update Admin, Ajax controllers, `Component_Coordinator(_Interface)`, `Export_Delivery_Adapter`, Rest, `Public/Shortcodes`, `Club_Repository`, `Services/*` and providers to take specific ports/`Option_Service`.
- Fix affected tests.

### ✓ Step 4: Delete singleton, add guardrail and update audit
The singleton is removed and the rule keeps it from returning.

- Delete `RacketManager.php`, `$GLOBALS['racketmanager']` and `get_instance()` fallback in `Plugin_Bootstrap`; update `racketmanager.php`.
- Add strict architecture rule with positive/negative tests.
- Update the audit doc (DEL-1, DEL-6, P2-4 status, rule counts) and guidelines counts.
- Run phpunit, jest, phpcs, phpstan.