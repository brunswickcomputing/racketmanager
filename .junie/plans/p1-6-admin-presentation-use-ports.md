---
sessionId: session-261211-180823-1vh0
---

# Requirements

### Overview & Goals
Audit P1-6 (APP-5): Admin controllers and Presentation presenters type-hint `Application/<Context>/Ports/*_Interface`, not concrete `Racketmanager\Services\*` classes.

### Scope
- In: `admin.no_concrete_services` (234 baseline entries) and `presentation.no_concrete_services` (39 entries) in `tests/Architecture/baseline.json`; reduce them, ideally to zero, and flip the rules to strict at zero.
- Out: dissolving `Services/` (P2), moving DTOs (P1-7), and `Simple_Container` use in service providers/bootstrap (these can be allow-listed or kept as the last remaining debt).

### Functional Requirements
- No behaviour change.
- No new baseline entries; baselines are regenerated only after removing debt.
- Most-imported services first: `Competition_Service` (26 Admin imports), `Tournament_Service` (15), `League_Service` (10), `Finance_Service` (4), plus `Admin_Message_Service` and the Fixture services.

### Testing
Run the Architecture suite, the Unit suite and `composer phpcs` on changed files.

# Technical Design

### Current Implementation
The two ratchet rules are defined in `tests/Architecture/Rules/Layer_Rules.php` (lines ~784 and ~1044). Baseline keys have the form `file|depends on Racketmanager\Services\X`. Many `*_Service_Interface` ports already exist under `Application/<Context>/Ports/`, and some concrete services already implement them. The container binds ports in `*_Service_Provider` classes.

### Key Decisions
- For each concrete service, reuse the existing port if it covers the methods used. Otherwise add only the missing methods to the port, or a narrow new port, in `Application/<Context>/Ports/`. Never put interfaces in `Services/`, `Admin/` or `Presentation/` (`Ports_Location_Test`).
- Bind `Port::class => Service::class` in the matching provider (`Presentation_Service_Provider`, Admin provider). The concrete class is then imported only by providers.
- Providers and `Simple_Container` references: decide whether the rule exempts provider files or whether they are handled by the strict flip; do not leave them as new debt.

### Proposed Changes
1. Group the baseline by imported service with a script, to produce an ordered migration list.
2. Change constructor type-hints and `use` statements in controllers and presenters per service.
3. Add missing port methods and provider bindings.
4. Regenerate the baselines with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`. Run it twice to check it is stable.
5. Update the audit doc: mark APP-5 and P1-6 as done, and refresh the baseline counts.

### Risks
- Ports may not expose every method a caller uses; extend the ports rather than casting.
- Container autowire failures; the Composer smoke test and unit container-boot tests catch these.
- Mocks in existing tests that target concrete classes need to be moved to the interfaces.

# Testing

- `./vendor/bin/phpunit --testsuite Architecture`: baselines only shrink, and `Baseline_Integrity_Test` passes.
- `./vendor/bin/phpunit` full suite; container boot test.
- `composer phpcs` on the changed files.
- Re-running baseline regeneration produces no diff.

# Delivery Steps

### ✓ Step 1: Inventory baseline and define ports for Competition, Tournament, League, Finance
A mapping of every baseline entry to a port exists, and the ports for the four heaviest services cover the methods Admin and Presentation call.

- Group `admin.no_concrete_services` and `presentation.no_concrete_services` baseline entries by imported service.
- Reuse existing `Application/<Context>/Ports/*_Interface` ports or extend them with the missing methods.
- Add provider bindings `Port::class => Service::class`.

### ✓ Step 2: Migrate Admin controllers and bridges to ports
Admin code no longer imports concrete `Competition_Service`, `Tournament_Service`, `League_Service`, `Finance_Service` or `Admin_Message_Service`.

- Update constructor type-hints and imports in `Admin/Controllers/*`, bridges and `Admin_*` classes.
- Update affected unit tests to mock the interfaces.
- Regenerate the baseline and check that `admin.no_concrete_services` shrinks.

### ✓ Step 3: Migrate Presentation presenters and providers to ports
Presenters such as `Email_Shortcode_Presenter` and `Fixture_Presentation_Adapter` depend on ports, including the Fixture and Team services and `Settings_Service`.

- Add or extend ports for the Fixture, Team and Settings services.
- Update `Presentation_Service_Provider` wiring.
- Regenerate the baseline and check that `presentation.no_concrete_services` shrinks.

### ✓ Step 4: Flip rules to strict where zero, update the audit doc and verify
The guardrails and the docs match the new state.

- Flip rules that reach zero to strict in `Layer_Rules.php`.
- Mark APP-5 and P1-6 as done in `docs/ddd-architecture-audit-2026-12-09.md` and refresh the baseline counts.
- Run the Architecture and full PHPUnit suites and `composer phpcs`.