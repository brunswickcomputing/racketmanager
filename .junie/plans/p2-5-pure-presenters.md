---
sessionId: session-261214-164017-l0ix
---

# Requirements

### Overview & Goals
Audit P2-5 (closes DEL-3): presenters become pure mappers over read models returned by Application query handlers. No presenter takes a repository port. Rule `presentation.no_repository_ports` goes from ratchet (16 baseline keys) to strict at zero.

### Scope
In: the 8 presenters in `src/php/Presentation/Presenters/` listed in `tests/Architecture/baseline.json`: `Email_Shortcode_Presenter`, `Fixture_Presentation_Adapter` (+ `_Factory`), `Matches_List_Presenter`, `Notification_Presenter` (5 repos), `Order_Of_Play_Presenter`, `Results_Checker_Presenter` (4 repos), `Team_Match_Row_Presenter`.
Out: P2-6..P2-8, other fat ports, entity changes.

### Functional Requirements
- Rendered output and view models are unchanged.
- Data loading moves to Application query handlers or read-model ports; callers (admin bridges, shortcode adapters, notification senders) fetch and pass read models.
- Baseline shrinks only, regenerated with `RM_ARCH_UPDATE_BASELINE=1`.

# Technical Design

### Current Implementation
Presenters are wired in `Presentation_Service_Provider.php` (Notification_Presenter ~l.124-139, Order_Of_Play_Presenter ~l.179-185) and inject `Domain\*\Ports\*_Repository_Interface` to look up clubs, teams, fixtures, rubbers, leagues and players while mapping. Rule is defined in `tests/Architecture/Rules/Layer_Rules.php` (~l.783) as RATCHET.

### Key Decisions
- Follow existing pattern: Application query handler per use case returns a typed read-model DTO in `Application/<Context>/DTO/` (pure, no WP). Presenter signature changes to accept the read model.
- Read-model assemblers depend on repository ports (allowed in Application); new narrow ports only if an existing one is too fat.
- Migrate one presenter at a time; keep the container autowiring via `::class` and constructor injection, no fallbacks.

### Proposed Changes
1. For each presenter, list repository calls it makes; define read-model DTO + query handler returning it.
2. Remove repository constructor params from presenter and its provider binding; update callers to call handler then presenter.
3. Fixture_Presentation_Adapter(+Factory) and Team_Match_Row_Presenter / Matches_List_Presenter: have the fixture query supply rubbers, clubs and leagues in the row read model.
4. Flip `presentation.no_repository_ports` to `Rule_Mode::STRICT`, empty its baseline entries, update `Layer_Rules_Test`, and update audit doc (P2-5 status, DEL-3 resolved, counts 58 strict / 4 ratchet) and the AGENTS guideline counts.

### Risks
- N+1 queries when moving loads into assemblers: batch where lists are rendered.
- Templates relying on lazily loaded data: check `$vm` fields stay equal.

# Testing

### Validation Approach
- Unit tests per new handler and updated presenter tests (mocking handlers/ports, no repositories in presenters).
- `./vendor/bin/phpunit --testsuite Architecture` with rule strict and baseline free of the 16 keys; baseline regeneration twice yields no diff.
- Full `./vendor/bin/phpunit`, `composer phpcs -- <changed files>`, `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Move Notification and Results_Checker presenters to read models
Notification_Presenter and Results_Checker_Presenter take no repositories.

- Add read-model DTOs and query handlers in Application for notification and results-checker data.
- Change presenters to map the read models; update callers and Presentation_Service_Provider wiring.
- Update/add unit tests.

### ✓ Step 2: Move fixture-related presenters to read models
Order_Of_Play, Team_Match_Row, Matches_List, Email_Shortcode presenters and Fixture_Presentation_Adapter(+Factory) take no repositories.

- Extend fixture/league query handlers to return rows with rubbers, clubs, leagues.
- Update presenters, callers and provider bindings.
- Update tests and verify rendered view models are unchanged.

### ✓ Step 3: Make presentation.no_repository_ports strict and update docs
The guardrail is strict at zero and docs reflect P2-5 done.

- Set rule to Rule_Mode::STRICT in Layer_Rules.php; regenerate baseline with RM_ARCH_UPDATE_BASELINE=1 (verify idempotent).
- Update Layer_Rules_Test if needed.
- Update audit doc (P2-5 done, DEL-3 resolved, rule counts) and run phpunit, phpcs, phpstan.