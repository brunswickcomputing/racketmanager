---
sessionId: session-261211-125343-7xes
---

# Requirements

### Overview & Goals
Audit P1-5 ("Stop writing `$GLOBALS`; inject `$wpdb` into repositories", DEL-2 / INF-3) is marked Done in `docs/ddd-architecture-audit-2026-12-09.md`, and repositories already take a required `wpdb`. The audit and the code still show residual `$GLOBALS` and `wpdb`-fallback use. This plan closes those residuals and locks them in with guardrails.

### Scope
In scope:
- Remove the `$GLOBALS['racketmanager_*_callback']` test seams in `Frontend_Ajax_Adapter` (~l.603-610) and `Tournament_Ajax_Adapter` (~l.268). This also satisfies `all.no_test_seams`.
- Remove the optional/global `wpdb` fallbacks in `Serialized_Data_Migration_Service::__construct(?wpdb $wpdb = null)` (l.81), `Cli/Migrate_Serialized_Data_Command` (l.45) and `Upgrade_Admin_Controller` (`$this->wpdb ?? $GLOBALS['wpdb']`, l.88).
- Make the `$GLOBALS['event']` / `$GLOBALS['league']` reads in `Event_Shortcode_Adapter`, `League_Shortcode_Adapter`, `Template_Tag_Dispatcher` and `Public/Shortcodes` (~l.339) explicit, so nothing reads or writes them.
- Add strict architecture rules so none of this comes back. Update the audit doc.

Out of scope:
- `Plugin_Bootstrap` setting `$GLOBALS['racketmanager']` (DEL-1, P2-4).
- `Upgrade_Admin_Controller`'s read of `$GLOBALS['EZSQL_ERROR']` (INF-5).
- The blanket SQL `phpcs:ignore` suppressions.

### Functional Requirements
- Behaviour is unchanged. AJAX tab and modal rendering still go through `Template_Tag_Dispatcher::render()`.
- `wpdb` is constructor-injected and required, and is bound in the container.
- The existing `Architecture` suite stays green with an empty baseline.

# Technical Design

### Current Implementation
- The two AJAX adapters check `$GLOBALS[...callback]` before falling back to `Template_Tag_Dispatcher::render()`. These are test seams.
- `Serialized_Data_Migration_Service` and the migrate CLI command fall back to `$GLOBALS['wpdb']`.
- `Upgrade_Admin_Controller` takes a nullable `wpdb` and falls back to `$GLOBALS['wpdb']`.
- `Core_Service_Provider::resolve_wpdb()` already binds `wpdb`.
- The shortcode adapters read `$GLOBALS['event']` / `$GLOBALS['league']` as a last resort for the id.

### Proposed Changes
1. **AJAX seams.** Delete the callback branches and always call `Template_Tag_Dispatcher::render()`. Rewrite the tests that set the globals to stub the dispatcher or assert on rendered output.
2. **wpdb.**
   - Make `Serialized_Data_Migration_Service(wpdb $wpdb)` required.
   - Bind the service in the provider (autowired via `wpdb::class`).
   - The CLI command resolves it from the container only.
   - `Upgrade_Admin_Controller` takes a required `wpdb`; update its provider wiring.
3. **Globals reads.** Remove the `$GLOBALS['event']` / `$GLOBALS['league']` fallbacks. Check each caller first. The id then comes from query vars or shortcode args only. Where a caller truly needs context, pass it as an argument.
4. **Guardrails.** Add strict `Layer_Rule`s to `tests/Architecture/Rules/Layer_Rules.php`, each with a positive and negative snippet in `Layer_Rules_Test`:
   - `all.no_globals_rendering_state`: no `$GLOBALS['event'|'league'|'racketmanager_*']`.
   - Extend `repositories.require_wpdb_injection` to cover `Infrastructure/Migration`.
5. **Docs.** Update the DEL-2 and INF-3 rows and the P1-5 row, and the rule counts in the audit and `AGENTS` guidelines.

### Risks
- Some templates or legacy callers may rely on the `$GLOBALS['event']` / `$GLOBALS['league']` fallback. Grep `templates/` and `src/php` before removing it.
- Tests that use the callback globals must be migrated, not deleted.

# Testing

- `./vendor/bin/phpunit --testsuite Architecture` passes with an empty baseline.
- `./vendor/bin/phpunit` (all suites) passes.
- Unit tests cover the AJAX adapters rendering via the dispatcher, and the required-`wpdb` constructors.
- `composer phpcs` on the changed files.

# Delivery Steps

### ✓ Step 1: Remove AJAX callback test seams
AJAX adapters render only via `Template_Tag_Dispatcher`.

- Remove the `$GLOBALS['racketmanager_*_callback']` branches in `Frontend_Ajax_Adapter` and `Tournament_Ajax_Adapter`.
- Rewrite the affected unit tests to stub the dispatcher or assert the output.

### ✓ Step 2: Make wpdb injection strict outside repositories
No `$GLOBALS['wpdb']` fallback remains in the migration service, CLI command or upgrade controller.

- Make `wpdb` required in `Serialized_Data_Migration_Service` and `Upgrade_Admin_Controller`.
- Update the provider bindings.
- Resolve it from the container in `Migrate_Serialized_Data_Command`.
- Update the tests.

### ✓ Step 3: Eliminate event/league global reads
Shortcode adapters, `Template_Tag_Dispatcher` and `Public/Shortcodes` no longer read `$GLOBALS['event']` / `$GLOBALS['league']`.

- Audit the callers and templates.
- Remove the fallbacks, or pass the context explicitly.
- Update the tests.

### ✓ Step 4: Add strict guardrail rules and update audit doc
New rules prevent regressions, and the audit reflects the real state.

- Add the `Layer_Rule`s and `Layer_Rules_Test` snippets.
- Extend the wpdb rule scope.
- Run the Architecture suite, the full PHPUnit run and phpcs.
- Update the DEL-2 / INF-3 / P1-5 rows and the rule counts in the docs.