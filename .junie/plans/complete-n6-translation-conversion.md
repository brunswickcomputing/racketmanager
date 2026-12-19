---
sessionId: session-261219-103139-1569
---

# Requirements

### Overview & Goals
Deliver audit N-6 (APP-4, ADR-0001 Option C): remove all `__()`, `esc_html__()` and `_n()` calls from `src/php/Application/`. The baseline for `application.no_wordpress_functions` and `application.no_translation_calls` is 116 keys / 651 occurrences, and the target is zero. Both rules then flip to strict in `tests/Architecture/Rules/Layer_Rules.php`.

### Scope
In scope:
- Convert call sites per bounded context.
- Add error enums, typed exceptions or result objects, and presenter or mail-template mappings.
- Add a `cases()` test per enum.
- Shrink the baselines.
- Update the audit and ADR docs.

Out of scope:
- Adding a `Translator_Interface` (rejected in ADR-0001).
- Changing `make-pot` tooling.
- Option A (permanent exemption), which stays a fallback only.

### Functional Requirements
- User-visible messages stay identical, and each string stays a literal `__()` call in the outer layer.
- The `make-pot` msgid count after each PR must not fall below the count before it, unless strings were deliberately deleted.
- No new baseline entries are allowed.

# Technical Design

### Current Implementation
A quick count found about 42 files with literal calls in `Application/`. The largest areas are `Common` (about 138 calls), `Admin` (about 88), then `Fixture`, `General`, `Matches` and `Message`. The baseline is the authoritative count, so re-measure it at the start. N-3 and N-5 already removed the non-translation WordPress calls and introduced typed exceptions (N-2).

### Key Decisions
- Failures: a string-backed `<Context>_Error` enum plus a typed exception or result object carrying `code` and a scalar `context`. The exception carries no message text.
- Enums live in `Domain/<Context>/` for domain rules and in `Application/<Context>/` for use-case failures.
- Presenters, adapters or mail templates map each case with an exhaustive `match` of literal `__()` calls. `sprintf()` handles parameters and `_n()` handles plurals. A dynamic `__( $code->value )` is forbidden.
- Labels and notices move to presenters, and `Application/` returns data only.
- Email subjects and bodies move to mail templates.

### Proposed Changes
Work one bounded context per PR set, in this order:
1. `Auth_Service`, then tournament, season and entry validation.
2. `Common`.
3. `Admin`.
4. `Fixture`, `Matches`, `Message` and `General`.

For each context:
1. Classify every call site as an error enum, a presenter label or a mail template.
2. Add the enum case, the throw or result site, and the outer-layer mapping.
3. Update the callers that catch the exceptions (the Admin, REST and AJAX adapters).
4. Add a `cases()` totality test per enum.
5. Run `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture` twice and confirm no diff.

At zero, flip `application.no_wordpress_functions` and `application.no_translation_calls` to `Rule_Mode::STRICT`. Update the strict and ratchet counts in the guidelines and audit docs, and mark N-6 delivered.

### Risks
- Behaviour change where callers rely on exception message text. Mitigate by grepping the catch sites and asserting the mapped message in tests.
- Lost or duplicated msgids. Mitigate with the before and after `make-pot` count.
- The size of the work. Mitigate by landing one context per PR with a shrinking baseline.

# Testing

- Run `./vendor/bin/phpunit --testsuite Architecture` and `./vendor/bin/phpunit` after each context.
- Add one unit test per enum that iterates `cases()` and asserts a non-empty message.
- Update the existing handler tests to assert enum codes instead of English text.
- Run `composer phpcs -- <files>` and `composer phpstan` on every file touched.
- Check that regenerating the baseline twice produces no diff.

# Delivery Steps

### ✓ Step 1: Baseline measurement and first slice: Auth and validation
Auth_Service, tournament, season and entry validation have no translation calls.

- Record the fresh `make-pot` before count and the per-file baseline breakdown.
- Add `<Context>_Error` enums and typed exceptions or results.
- Add presenter mappings and `cases()` tests.
- Update the catching adapters.
- Shrink the baseline.

### ✓ Step 2: Convert Common context
The `Application/Common` translation calls (about 138) are gone.

- Classify each call as an error, a label or a mail text.
- Add enums and mappings.
- Move email prose to mail templates.
- Update the handler tests and the baseline.

### ✓ Step 3: Convert Admin context
The `Application/Admin` translation calls (about 88) are gone.

- Add enums and Admin presenter mappings.
- Update the Admin controllers and view models that consume the results.
- Update the tests and the baseline.

### ✓ Step 4: Convert remaining contexts and flip rules to strict
`Application/` has zero translation calls and both rules are strict.

- Convert Fixture, Matches, Message, General and any other remaining files.
- Flip `application.no_wordpress_functions` and `application.no_translation_calls` to STRICT.
- Empty the baseline entries.
- Update `Layer_Rules_Test` snippets, the audit and ADR docs and the guidelines counts.
- Run the final `make-pot` comparison and the full test suites.