---
sessionId: session-261218-164127-15sh
---

# Requirements

### Overview & Goals
Deliver audit item **N-6** (APP-4, Option C of `docs/adr-0001-translation-policy.md`): remove all 651 translation calls (`__()` 641, `esc_html__()` 6, `_n()` 4; 116 baseline keys) from `src/php/Application/`, then flip `application.no_wordpress_functions` and `application.no_translation_calls` to strict.

### Scope
- In: every Application translation call, grouped by bounded context (Admin, Auth/Login, Club, Common, Competition, Event, Finance, Fixture, General, League, Matches, Message, Player, Team, Tournament incl. Notifications, queries and validators).
- Out: adding a `Translator_Interface` (rejected by the ADR), changing `make-pot` tooling, Domain (already strict).

### Functional Requirements
- Errors and validation: string-backed `<Context>_Error` enums plus exceptions or result objects carrying a code and scalar context, with no message text.
- Literal `__()` messages live only in outer-layer presenters or adapters, mapped by an exhaustive `match`. Parameters use `sprintf()` and plurals use `_n()`.
- Labels and notices move to presenters. Email text moves to mail templates.
- User-visible messages must stay identical. The `.pot` msgid count must not fall unless strings are deliberately deleted.
- The baseline only shrinks, and regenerating it twice gives no diff.

# Technical Design

### Current Implementation
- The ADR defines the conventions. Enums go in `Domain/<Context>/` or `Application/<Context>/`. There is one mapping unit test per enum that iterates `cases()`.
- Calls are spread across about 30 Application directories. The densest are `Common` (17 files), `Admin/Commands` (11), `Event/Queries` (11), `Competition/Queries`, `Tournament/Queries` (10 each) and `League/Queries` (9).
- Earlier work to reuse: N-2 added `Validation_Failed_Exception`. N-3 added the Auth ports.
- Rules live in `tests/Architecture/Rules/Layer_Rules.php`. The baseline is `tests/Architecture/baseline.json`.

### Key Decisions
- Work per bounded context, one PR set each. Order: Auth/Login, then Tournament, Season and entry validators, then the remaining contexts, with Common last.
- Classify each call as error (enum), label or notice (presenter), or email (mail template). Where a call site already returns a message array consumed by an adapter, return codes with context and map them in the existing adapter or presenter.
- Where an existing error-handling path wraps messages (for example `Validation_Failed_Exception`), extend it to carry a code and context instead of a string. Keep adapters tolerant while contexts are migrated.
- Take a fresh `make-pot` before count first (the ADR notes the committed `.pot` has 470 msgids), then compare after each PR.

### Proposed Changes per context
1. Add enum cases, update throw or result sites, and add presenter or adapter mappings with a `cases()` test.
2. Update existing unit tests that assert English text so they assert enum codes.
3. Regenerate the baseline with `RM_ARCH_UPDATE_BASELINE=1` after each context, and run it twice.
4. Final step: flip both rules to `Rule_Mode::STRICT` in `Layer_Rules.php`, empty their baseline entries, and update the audit and ADR status.

### Risks
- Lost or changed messages. Mitigate with the exhaustive `match` and the `cases()` tests.
- Dynamic or concatenated strings and plurals need structured context.
- Callers that read message strings (REST, AJAX, admin, JS) need updated mappers.
- Large size. Keep each PR small and green.

# Testing

### Validation Approach
Run `./vendor/bin/phpunit` (Unit and Architecture suites), `composer phpcs -- <files>`, `composer phpstan` and `npm test` after each context.

### Key Scenarios
- Every `<Context>_Error` has a total non-empty mapping.
- Adapter output text is unchanged for existing error paths.
- The baseline count falls monotonically. A second regeneration gives no diff.

### Edge Cases
- Messages with parameters or plurals.
- Email bodies.
- Final state: zero violations, both rules strict, and `Baseline_Integrity_Test` green.

# Delivery Steps

### ✓ Step 1: Establish baseline and shared error infrastructure
Fresh make-pot count is recorded, and shared error plumbing exists.

- Run `wp i18n make-pot` (before count) and record it.
- Extend `Validation_Failed_Exception` or add a shared result type carrying an enum code and scalar context.
- Add the presenter mapping pattern and a reusable `cases()` test helper.
- Convert Auth/Login (`Auth_Service`, Login queries) as the pilot.
- Regenerate the baseline.

### ✓ Step 2: Convert Tournament, Competition, Event and League contexts
Those Application directories have zero translation calls.

- Add `Tournament_Error`, `Competition_Error` and similar enums.
- Convert the validators, commands and queries.
- Move Tournament Notifications email text to mail templates or presenters.
- Add mapping tests, update affected unit tests, and regenerate the baseline.

### * Step 3: Convert Club, Player, Team, Fixture, Matches, Finance, Message, General
Those Application directories have zero translation calls.

- Add per-context enums.
- Move labels and notices to presenters.
- Map codes in the adapters.
- Update tests and regenerate the baseline.

###   Step 4: Convert Admin and Common, then flip rules to strict
Application has zero translation calls and both rules are strict.

- Convert Admin/Commands, Admin/Validation and Common.
- Verify the make-pot after count is not below the before count.
- Set `application.no_wordpress_functions` and `application.no_translation_calls` to STRICT.
- Empty their baseline entries.
- Update the audit and ADR to mark N-6 delivered.
- Run the full phpunit, phpcs, phpstan and Jest suites.