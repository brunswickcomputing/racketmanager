---
sessionId: session-261214-212142-12cy
---

# Requirements

### Overview & Goals
Audit P2-7 / INF-5: replace the monolithic `Services/Upgrade.php` (24 private `v9_7_0`..`v10_0_23` steps) with one migration class per version, a runner, and typed failure reporting instead of `$GLOBALS['EZSQL_ERROR']` / output-buffer scraping in `Upgrade_Admin_Controller`.

### Scope
In: migration classes, runner, failure exception/result, wiring in `Database_Upgrade_Runner`, `Upgrade_Admin_Controller`, container provider, tests, audit doc update. Out: changing migration behaviour/SQL, other P2 items.

### Functional Requirements
- Each version step runs exactly as before, in order, and only when pending.
- Progress lines still shown to the admin.
- A failing step stops the run and reports version and message via a typed exception.
- `dbversion` option updated only on full success.
- `Services/Upgrade.php` removed (Services is being dissolved).

# Technical Design

### Current Implementation
`Services/Upgrade.php` takes `Option_Service`, `Club_Service`, `wpdb`; `run()` calls each `vX` method, each guarded by `$this->installed`, then sets `dbversion`. `Infrastructure/Wordpress/Admin/Database_Upgrade_Runner` (implements `Application/Admin/Ports/Database_Upgrade_Runner_Interface`) does `new Upgrade(...)`. `Admin/Controllers/Upgrade_Admin_Controller::run_upgrade/detect_failure` uses ob_start and EZSQL_ERROR.

### Key Decisions
- Place in `Infrastructure/Migration/Versions/` (alongside `Serialized_Data_Migration_Service`), since they are `$wpdb` adapters; no new code in `Services/`.
- Interface `Migration_Interface` in `Infrastructure/Migration/` is an infra-internal contract; if the rule `Ports_Location_Test` forbids it, put it in `Application/Admin/Ports/`-style port dir or use an abstract base class `Abstract_Migration` instead.
- Dependencies via constructor injection (`wpdb`, `Option_Service`, club port) — no fallback construction.
- Failure: runner checks `$wpdb->last_error` after each step and catches Throwable, throwing `Migration_Failed_Exception` (in `Infrastructure/Migration/`, carrying version) .

### Proposed Changes
- `Migration_Interface`: `version(): string`, `up(): void`, plus shared helper base for `show_upgrade_step` and `migrate_table_columns_to_json`.
- 24 classes e.g. `Migration_9_7_0` … `Migration_10_0_23`, bodies moved verbatim from the private methods.
- `Migration_Runner`: receives ordered list of migrations (provider-registered), reads installed dbversion, runs those pending, resets/inspects `wpdb->last_error`, collects progress messages in a `Migration_Result` (log lines) instead of echo, writes `dbversion` at end.
- `Database_Upgrade_Runner` delegates to `Migration_Runner`; interface returns result / throws typed exception.
- `Upgrade_Admin_Controller`: drop `ob_start`, `detect_failure`, EZSQL handling; use result lines and catch `Migration_Failed_Exception`.
- Register in the relevant `*_Service_Provider` with `::class` bindings.

### Risks
- Preserving per-step version guard semantics exactly (compare against installed version).
- Steps with echo output → convert to log collection; keep message text.
- Architecture suite rules (strict_types, no `$GLOBALS`, no fallback construction, ports location).

# Testing

- Unit tests for `Migration_Runner`: runs only pending, order, stops on exception, wraps wpdb error, updates dbversion only on success.
- Update `Upgrade_Admin_Controller` tests for the new result/exception path.
- Run `./vendor/bin/phpunit --testsuite Architecture`, full phpunit, `composer phpcs -- <files>`, `composer phpstan`; ensure baselines don't grow.

# Delivery Steps

### ✓ Step 1: Add migration contract, runner and typed failure
Runner executes ordered pending migrations and reports failures with a typed exception.

- Create `Migration_Interface`/base class, `Migration_Runner`, `Migration_Result`, `Migration_Failed_Exception` in `Infrastructure/Migration/`.
- Register in container provider.
- Unit tests for runner.

### ✓ Step 2: Split Upgrade.php into per-version migration classes
All 24 steps live in their own classes and Services/Upgrade.php is deleted.

- Move each `vX_Y_Z` body verbatim into `Infrastructure/Migration/Versions/`.
- Move shared helpers (JSON column migration, step message) to the base.
- Rewire `Database_Upgrade_Runner` to the new runner.

### ✓ Step 3: Replace output scraping in Upgrade_Admin_Controller and update docs
Admin upgrade reports failures from typed results, not EZSQL/output buffers.

- Remove `ob_start`, `detect_failure`, EZSQL logic; use result log lines and exception.
- Update controller tests.
- Mark P2-7 / INF-5 done in the audit doc; run Architecture suite, phpunit, phpcs, phpstan.

### ✓ Step 4: Fix Admin_Upgrade_Delivery_Test database-error tests
Both `Admin_Upgrade_Delivery_Test` database-error tests pass: the flashed message contains the progress line and the database error text.

- Cause: the mocked `wpdb::prepare()` returns null, so `Migration_10_0_18` passes null to the checked database's `trim()` and throws a TypeError before `last_error` is read.
- In `tests/Unit/Controllers/Admin/Admin_Upgrade_Delivery_Test.php` `setUp()`, stub `$this->db->method('prepare')->willReturnCallback(static fn(string $q): string => $q)`, and stub `query` if needed.
- Do not change production code.
- Run the test file, then the Unit suite and `composer phpcs -- <file>`.