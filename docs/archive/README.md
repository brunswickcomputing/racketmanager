# Documentation Archive

This directory archives historical proposals, conceptual designs, deprecation audits, and migration roadmaps produced during the evolution of the RacketManager plugin toward Domain-Driven Design (DDD), Hexagonal Architecture, and native frontend standards.

These documents are preserved to maintain full historical traceability and architectural context. For all current architectural standards, guidelines, and active debt tracking, consult the living documentation located at the `docs/` root.

---

## Living Documentation Reference

The following canonical documents remain active at the top level of `docs/`:

| Document | Purpose |
|---|---|
| [`architecture.md`](../architecture.md) | Canonical architectural specification, layer boundaries, and Hexagonal design. |
| [`public-api.md`](../public-api.md) | Stable public API reference for third-party consumers and extensions. |
| [`ddd-architecture-audit-2026-12.md`](../ddd-architecture-audit-2026-12.md) | Active dated architecture audit, ratchet metrics, and technical debt backlog. |
| [`ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md) | Previous dated architecture audit (November 2026), superseded as active baseline by the 2026-12 audit. |
| [`ddd-architecture-audit-2026-10.md`](../ddd-architecture-audit-2026-10.md) | Previous dated architecture audit (October 2026), superseded as active baseline by the 2026-11 and 2026-12 audits. |
| [`ci-cd.md`](../ci-cd.md) | CI/CD pipeline, automation workflows, and test execution standards. |
| [`controller-architecture.md`](../controller-architecture.md) | Controller patterns, request dispatching, and PRG/flash workflows. |
| [`database-schematic.md`](../database-schematic.md) | Database schema reference and table relationships. |
| [`dependency-injection.md`](../dependency-injection.md) | DI container configuration, service providers, and dependency wiring. |
| [`favourites-presentation.md`](../favourites-presentation.md) | View models, presenters, and presentation layer decoupling guidelines. |
| [`include-only-classes.md`](../include-only-classes.md) | Inventory and status of legacy non-PSR-4 classes in `include/`. |
| [`tests.md`](../tests.md) | Manual smoke-test checklist for public and admin-adjacent features. |

---

## Index of Archived Documents

| File Name | Original Date / Scope | Superseded By / Current Status |
|---|---|---|
| [`adapter-patterns-audit-and-migration-plan.md`](./adapter-patterns-audit-and-migration-plan.md) | created 2026-10: Phased audit and delivery plan for Hexagonal adapter boundaries (WordPress hooks, AJAX, shortcodes, CLI, controllers). | Superseded by canonical specification in [`docs/architecture.md`](../architecture.md), [`docs/controller-architecture.md`](../controller-architecture.md), and completed adapters in `src/php/Infrastructure/`. |
| [`admin-controller-migration-next-steps.md`](./admin-controller-migration-next-steps.md) | created 2026-03: Follow-on migration plan for tournament admin views to controller-service + dispatcher + PRG/flash pattern. | Completed; superseded by [`docs/controller-architecture.md`](../controller-architecture.md) and tournament admin controllers in `src/php/Admin/Controllers/`. |
| [`ajax-to-DDD.md`](./ajax-to-DDD.md) | created 2026-04: Conceptual plan for migrating legacy inheritance-based AJAX handlers (`Ajax_Fixture`) to decoupled DDD adapters. | Completed; superseded by Hexagonal AJAX/REST adapters in `src/php/Infrastructure/Wordpress/Ajax/`, native fetch migration in `src/js/features/`, and audit item P3-17. |
| [`club-presenter-pattern.md`](./club-presenter-pattern.md) | created 2026-02: Architectural review proposing separation of domain logic from templates using view models and presenters. | Completed; superseded by canonical presentation patterns in [`docs/favourites-presentation.md`](../favourites-presentation.md) and presenters in `src/php/Presentation/`. |
| [`ddd-analysis-2026.md`](./ddd-analysis-2026.md) | August 2026: Compliance evaluation of domain entities against DDD principles, highlighting God Objects (`Racketmanager_Match`). | Superseded by living architectural blueprint in [`docs/architecture.md`](../architecture.md) and dated audits ([`2026-10`](../ddd-architecture-audit-2026-10.md), [`2026-11`](../ddd-architecture-audit-2026-11.md)). |
| [`ddd-architecture-report.md`](./ddd-architecture-report.md) | created 2026-04: Early architectural report proposing migration roadmap to full DDD using `Results_Checker` as a blueprint. | Completed; superseded by canonical architecture in [`docs/architecture.md`](../architecture.md) and dated audits ([`2026-10`](../ddd-architecture-audit-2026-10.md), [`2026-11`](../ddd-architecture-audit-2026-11.md)). |
| [`ddd-audit-report.md`](./ddd-audit-report.md) | created 2026-02: Initial audit evaluating transition from legacy Active Record / Transaction Script pattern toward Layered Architecture. | Superseded by dated audits ([`docs/ddd-architecture-audit-2026-10.md`](../ddd-architecture-audit-2026-10.md), [`docs/ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md)). |
| [`ddd-migration-and-architecture-plan.md`](./ddd-migration-and-architecture-plan.md) | created 2026-10: Master migration plan for replacing legacy God Objects (`Racketmanager_Match`) and direct `$wpdb` access with DDD aggregates. | Completed; all P1–P3 backlog milestones delivered as tracked in [`docs/ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md); architecture codified in [`docs/architecture.md`](../architecture.md). |
| [`ddd-migration-summary.md`](./ddd-migration-summary.md) | created 2026-10: Requirements and context summary of the architectural transformation to Hexagonal/DDD architecture. | Superseded by living architecture specification in [`docs/architecture.md`](../architecture.md) and the November 2026 audit ([`docs/ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md)). |
| [`ddd-refactoring-suggestions-2026.md`](./ddd-refactoring-suggestions-2026.md) | August 2026: Tactical refactoring recommendations for domain modeling, service extraction, and decoupling legacy dependencies. | Completed; superseded by canonical architecture in [`docs/architecture.md`](../architecture.md) and completed refactorings tracked across P1–P3 in [`docs/ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md). |
| [`ddd-shortcode-architecture.md`](./ddd-shortcode-architecture.md) | created 2026-04: Hexagonal architecture design for WordPress shortcodes and UI components acting as thin infrastructure adapters. | Completed; codified in [`docs/architecture.md`](../architecture.md) and implemented across `src/php/Infrastructure/Wordpress/Shortcodes/`. |
| [`fixture-header.md`](./fixture-header.md) | created 2026-08: Component pattern design for reusable, AJAX-refreshable fixture headers with dedicated read models and views. | Completed; implemented in fixture presentation view models/presenters (`src/php/Presentation/`) and documented in [`docs/favourites-presentation.md`](../favourites-presentation.md). |
| [`fixture-shortcode-migration-plan.md`](./fixture-shortcode-migration-plan.md) | created 2026-08: Migration plan for transitioning the legacy `[match]` shortcode (`Shortcodes_League::show_match`) to a DDD controller/adapter. | Completed; superseded by `Fixture_Shortcode_Controller` implementation and active controller architecture in [`docs/controller-architecture.md`](../controller-architecture.md). |
| [`fixture_shortcode.md`](./fixture_shortcode.md) | created 2026-08: Hexagonal architecture design note proposing thin adapter delegating to application query handlers for fixture shortcodes. | Completed; codified in [`docs/architecture.md`](../architecture.md) and implemented in `src/php/Infrastructure/Wordpress/Shortcodes/`. |
| [`get-competition-migration-plan-2026.md`](./get-competition-migration-plan-2026.md) | created 2026-09: Multi-phase plan to deprecate and eliminate procedural service-locator function `get_competition()` in favor of DI service. | Completed; global `get_competition()` removed; callers resolve `Competition_Service` (`src/php/Services/Competition_Service.php`) via the DI container. |
| [`match-migration-audit-2026-04.md`](./match-migration-audit-2026-04.md) | created 2026-04: Inventory and usage audit of legacy `Racketmanager_Match` methods across the codebase. | Completed; `Racketmanager_Match` and legacy match classes were fully retired, replaced by domain entities/services under `src/php/Domain/`, and tracked in [`docs/ddd-architecture-audit-2026-11.md`](../ddd-architecture-audit-2026-11.md). |
| [`match-migration-plan.md`](./match-migration-plan.md) | created 2026-04: Progress tracking document for migrating `Racketmanager_Match` and `Rubber` methods to domain services. | Completed; legacy match classes completely eliminated; modern match/fixture domain services codified in [`docs/architecture.md`](../architecture.md). |
| [`migration-next-steps.md`](./migration-next-steps.md) | created 2026-03: Analysis of `Racketmanager_Match` usages across entry points, admin templates, and cron jobs. | Completed; legacy entry points eliminated or refactored into controllers; architecture codified in [`docs/architecture.md`](../architecture.md). |
| [`migration-plan.md`](./migration-plan.md) | created 2025-10: Frontend migration plan outlining phased modularization of `js/racketmanager.js` into `src/js/` features. | Completed; modular ES6+ architecture established under `src/js/features/` and full jQuery runtime retirement delivered in P3-17 (`8ce1a7d`, `d86c322`, `0c27ebd`). |
| [`move-away-from-match-class-map.md`](./move-away-from-match-class-map.md) | created 2026-03: Proposed PHP class map organizing competition concepts by entrant type (team vs player) and format (league vs knockout). | Completed; implemented across `src/php/Domain/Competition/`, `src/php/Domain/Fixture/`, and codified in [`docs/architecture.md`](../architecture.md). |
| [`move-away-from-match.md`](./move-away-from-match.md) | created 2026-03: Strategic proposal outlining domain model organization around contest/fixture/result language on PHP 8.4. | Completed; domain entities and services implemented under `src/php/Domain/` and codified in [`docs/architecture.md`](../architecture.md). |
| [`phpunit-13-migration-audit.md`](./phpunit-13-migration-audit.md) | created 2026-10: Compatibility baseline, deprecation inventory, and upgrade path from PHPUnit 12 to PHPUnit 13 under PHP 8.4. | Completed; test suite migrated to PHPUnit 13 with zero deprecation warnings. The project now resolves PHPUnit 13.4.6 (`composer.lock`). |
| [`psr4-relocation-plan.md`](./psr4-relocation-plan.md) | created 2025-10: Plan to migrate legacy classes from `include/` to PSR-4 compliant namespaces under `src/php/`. | Completed; core classes migrated to PSR-4 namespaces; remaining include-only classes inventoried in [`docs/include-only-classes.md`](../include-only-classes.md). |
| [`tournament-bounded-contexts.md`](./tournament-bounded-contexts.md) | created 2026-02: Conceptual proposal defining bounded contexts for Tournaments across scheduling, entry, and finance. | Completed; implemented in `src/php/Domain/Tournament/` and documented in [`docs/architecture.md`](../architecture.md). |
