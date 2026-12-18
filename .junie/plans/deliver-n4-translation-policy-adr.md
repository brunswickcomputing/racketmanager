---
sessionId: session-261218-095308-2p50
---

# Requirements

### Overview & Goals
N-4 (APP-4) in `docs/ddd-architecture-audit-2026-12-16.md` is the translation policy decision. Its exit criterion is "ADR merged". §5.1 already records Option C as approved (error enums mapped to literal `__()` in presenters/mail templates, no `Translator_Interface`) but says it is "decision recorded only". It is not yet a standalone ADR in `docs/`, and the roadmap row is not marked delivered. N-6 (converting the 651 translation calls) is blocked until this is final.

### Scope
In scope:
- A standalone ADR in `docs/`.
- Status updates in the audit and related docs.
- An optional ratchet rule `application.no_translation_calls` that isolates the 651 translation occurrences. The ADR itself lists it as optional.
- A `make-pot` before count recorded as the baseline for N-6.

Out of scope:
- Converting any call site (N-6).
- Option A's `Rule_Evaluator` exemption. It stays documented as a fallback only.
- Any `Translator_Interface`.

### Functional Requirements
- The ADR states context, decision, conventions, rejected options, consequences, and the N-6 migration and verification procedure.
- The audit shows N-4 as delivered, and the §5.1 status line is no longer "not yet implemented".
- If the new rule is added, `application.no_wordpress_functions` stays a ratchet. The new rule is a ratchet with a baseline of the 651 occurrences, and no existing baseline entries are added.
- `Domain/` still rejects translation calls (`domain.no_wordpress_functions` stays strict and unchanged).

# Technical Design

### Current Implementation
- `tests/Architecture/Rules/Layer_Rules.php` defines `domain.no_wordpress_functions` (line ~453) and `application.no_wordpress_functions` (line ~627). Both use the shared `WORDPRESS_FUNCTIONS` list.
- `tests/Architecture/Support/Rule_Evaluator.php::forbidden_function_calls()` evaluates function-call rules.
- `tests/Architecture/Support_Test/Layer_Rules_Test.php` holds the positive/negative snippets.
- `tests/Architecture/baseline.json` holds the ratchet debt.
- `docs/` already contains ADR-like documents (`dependency-injection.md`, `wp-error-inventory-app-8.md`).

### Key Decisions
- Option C is final, as approved in §5.1. Option A is only a fallback.
- The documentation is the primary deliverable. The rule is the guardrail that makes the 651 count trackable.

### Proposed Changes
1. Create `docs/adr-0001-translation-policy.md`, or follow the existing naming in `docs/`. Its content is §5.1 promoted to a standalone ADR. It includes:
   - Status: Accepted.
   - The enum/exception conventions.
   - The exhaustive-`match` presenter mapping with a per-enum test over `cases()`.
   - The ban on dynamic `__( $code->value )`.
   - The migration checklist.
   - The `make-pot` msgid count (470) as the before count.
2. Update `docs/ddd-architecture-audit-2026-12-16.md`:
   - Mark N-4 as `(**Delivered <date>**)`.
   - Replace the §5.1 "Not yet implemented" status with a link to the ADR.
   - Update the §3.2 APP-4 row, the §7 risk and the dependency note.
3. Add the rule `application.no_translation_calls` to `Layer_Rules.php`.
   - It is a ratchet, scoped to `Application/`.
   - It matches the exact names `__`, `_e`, `_n`, `_x`, `esc_html__`, `esc_attr__`, `esc_html_e`.
   - It reuses the existing function-call rule kind.
4. Add positive/negative snippets to `Layer_Rules_Test.php`.
5. Regenerate the baseline with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`, run twice.
   - The baseline must contain only existing debt, with no change to the other rules.
6. Update the rule count and ratchet figures in `.junie/guidelines.md`, `docs/architecture.md` and `docs/tests.md` where they are quoted. This is 64 rules, 61 strict and 3 ratchet.

### Risks
- The new rule's occurrences overlap the existing `no_wordpress_functions` baseline. This is acceptable, because N-6 shrinks both.
- Counts in docs go stale, so cite the commands used to measure them.

# Testing

### Validation Approach
- Run `./vendor/bin/phpunit --testsuite Architecture`. It must be green, including `Baseline_Integrity_Test` and `Layer_Rules_Test`.
- Run the baseline regeneration twice and confirm the second run produces no diff.
- Run `composer phpcs -- tests/Architecture/Rules/Layer_Rules.php tests/Architecture/Support_Test/Layer_Rules_Test.php`.

### Key Scenarios
- `__()`, `_n()` and `esc_html__()` in an Application snippet violate `application.no_translation_calls`.
- `esc_html()` in an Application snippet does not trigger the new rule, but still triggers `no_wordpress_functions`.
- The same calls in an outer-layer snippet are not flagged.
- `domain.no_wordpress_functions` is unchanged and still strict.

### Edge Cases
- The new baseline total is 651 occurrences, and no entries are added to other rules.
- Docs links resolve.

# Delivery Steps

### ✓ Step 1: Publish the translation-policy ADR
A standalone ADR for N-4 (Option C) is merged in `docs/` and linked from the audit.

- Create the ADR file from §5.1 of `docs/ddd-architecture-audit-2026-12-16.md`, with status Accepted.
- Include context, decision, conventions, rejected Options A and B, consequences, and the N-6 migration and `make-pot` verification steps.
- Record the 470 msgid before count.
- Mark N-4 delivered in the audit, and update the §5.1 status, the §3.2 APP-4 row and the §7 risk.

### ✓ Step 2: Add the translation-call ratchet guardrail
A ratchet rule `application.no_translation_calls` tracks the 651 translation occurrences.

- Add the rule to `tests/Architecture/Rules/Layer_Rules.php`, scoped to `Application/` with exact translation function names.
- Add positive and negative snippets to `tests/Architecture/Support_Test/Layer_Rules_Test.php`.
- Regenerate `tests/Architecture/baseline.json` with `RM_ARCH_UPDATE_BASELINE=1`, run twice, and confirm no other rule gains entries.
- Update the rule counts in `.junie/guidelines.md`, `docs/architecture.md` and `docs/tests.md`.
- Run the Architecture suite and PHPCS on the touched PHP files.