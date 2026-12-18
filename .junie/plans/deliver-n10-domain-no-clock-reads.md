---
sessionId: session-261218-182111-745r
---

# Requirements

### Overview & Goals
Deliver audit item N-10 (DOM-7): add architecture rule `domain.no_clock_reads` and remove all clock reads from `src/php/Domain/`, so domain logic is deterministic and testable.

### Scope
- In: new rule (ratchet, then strict), fixing all sites, unit tests, updating audit doc and guidelines rule counts.
- Out: other audit items (N-11, N-12).

### Functional Requirements
- Rule flags in `Domain/`: `new DateTime*()` with no argument or a relative string ('now', 'today'), `date`/`gmdate` with a constant format (no timestamp arg), `time()`, `strtotime` relative to now (no base arg), `current_time`.
- Baseline is taken from the rule's real output (not the approximate 10), then driven to 0 and the rule flipped to STRICT.
- Behaviour of callers is unchanged.

# Technical Design

### Current Implementation
Rules live in `tests/Architecture/Rules/Layer_Rules.php` (see `domain.no_stdclass`), evaluated by `tests/Architecture/Support/Rule_Evaluator.php` / `Fact_Collector_Visitor.php` with `Rule_Kind` cases. `Domain\Ports\Clock_Interface` exists, implemented by `Infrastructure/Time/Wordpress_Clock.php`.

Sites found by grep: `Finance/Invoice.php:599`, `Events/Abstract_Domain_Event.php:15`, `Value_Objects/Date_Range.php:88`, `Tournament/Tournament.php:320`, `Competition/Competition.php:1718,1751`, `Player/Player_Age.php:32`, `Player/User.php:446`, `Player/Player.php:877`, `Tournament/Championship_Rating.php:128`, and `Shared/Date_Util.php:26,51,56` (strtotime/gmdate; check whether they take explicit input and are thus compliant).

### Key Decisions
- New `Rule_Kind::CLOCK_READ` (or a dedicated check in `Fact_Collector_Visitor`) because existing kinds cannot detect argument-less `new DateTime` or constant-format `gmdate`.
- Fix style: methods receive a `DateTimeImmutable $now` / `$as_of` parameter (required, no fallback — `all.no_fallback_construction`); the Application layer or callers supply it from `Clock_Interface`. Domain code does not hold a clock.
- `Abstract_Domain_Event`: make `occurred_on` required, with callers passing `$clock->now()`.

### Proposed Changes
1. Add rule + evaluator support; positive/negative snippets in `tests/Architecture/Support_Test/Layer_Rules_Test.php`; ratchet with baseline generated via `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`.
2. Refactor each site to take the time as a parameter and update all callers (grep per method) incl. Application handlers/services/repositories that must obtain the time from `Clock_Interface` (bind in provider if missing).
3. Regenerate baseline to empty, flip rule to STRICT, update audit doc (N-10 Delivered, DOM-7 closed) and rule counts in guidelines/docs.

### Risks
- Wide caller fan-out for `Abstract_Domain_Event` constructors and `Player::age`; mitigate by running the full suite after each batch.
- Timezone differences: `Wordpress_Clock` vs gmdate (UTC); preserve UTC semantics when converting.
- Do not add baseline entries for new code.

# Testing

### Validation Approach
- `./vendor/bin/phpunit --testsuite Architecture` (rule positive/negative, baseline integrity, rerun of regeneration yields no diff).
- `./vendor/bin/phpunit` full run, `composer phpstan`, `composer phpcs -- <touched files>`.

### Test Changes
- Add rule snippets to `Layer_Rules_Test.php`; add/adjust unit tests for refactored domain methods using fixed `DateTimeImmutable` values.

# Delivery Steps

### ✓ Step 1: Add domain.no_clock_reads ratchet rule
Rule exists, detects all clock reads in Domain/, and baseline records current real violations.

- Extend `Rule_Kind`, `Fact_Collector_Visitor` and `Rule_Evaluator` to detect argument-less/relative `new DateTime*`, constant-format `date`/`gmdate`, `time()`, `current_time`, and `strtotime` without base.
- Append rule to `Layer_Rules.php` as ratchet scoped to `Domain/`.
- Add positive/negative cases to `Layer_Rules_Test.php`.
- Generate baseline with `RM_ARCH_UPDATE_BASELINE=1`.

### ✓ Step 2: Remove clock reads from entities and value objects
Time-dependent domain code takes time as a parameter instead of reading the clock.

- Refactor `Invoice`, `Abstract_Domain_Event`, `Date_Range`, `Tournament`, `Competition`, `Player_Age`, `User`, `Player`, `Championship_Rating` and any `Date_Util` hits.
- Update all callers to pass `Clock_Interface->now()` (inject the port; bind in provider if needed).
- Update/add unit tests with fixed dates.

### ✓ Step 3: Flip rule to strict and update docs
Rule is strict with an empty baseline and docs reflect delivery.

- Regenerate baseline (no entries), set `Rule_Mode::STRICT`.
- Run Architecture suite, full PHPUnit, PHPStan, PHPCS on touched files.
- Mark N-10 delivered and DOM-7 closed in `docs/ddd-architecture-audit-2026-12-16.md`; update rule counts in guidelines.