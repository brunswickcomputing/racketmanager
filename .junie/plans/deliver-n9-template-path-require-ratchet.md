---
sessionId: session-261218-164119-h0fs
---

# Requirements

### Overview & Goals
Audit item N-9 (DEL-5): the audit's 231 path `require` / 166 static-call figures could not be reproduced. Define an AST-based counting rule for `include`/`require` expressions and static calls inside `templates/`, measure it, and enforce it as a ratchet rule `templates.no_path_require` with a committed baseline. The measured count replaces 231 / 166 in the next review.

### Scope
In: new rule, rule tests, baseline, documented definition, audit doc update.
Out: removing the requires (X-5), which later flips the rule to strict.

### Functional Requirements
- The rule counts every `include`/`include_once`/`require`/`require_once` expression in `templates/` and every static call in `templates/`.
- New violations fail the suite. Existing ones are covered by the baseline.
- Running the baseline regeneration twice produces no diff.

# Technical Design

### Current Implementation
`tests/Architecture/Rules/Layer_Rules.php` holds `Layer_Rule` entries. `Rule_Kind::FORBIDDEN_INCLUDE` (evaluated by `Rule_Evaluator::forbidden_includes`) matches literal path fragments. `Rule_Kind::FORBIDDEN_STATIC_CALL` matches by class pattern. Ratchet rules compare against `tests/Architecture/baseline.json`. Existing example: `admin.no_template_require`.

### Key Decisions
- Counting rule: one violation per AST include/require node, plus one per static call node, in files under `templates/`. Use one rule id, `templates.no_path_require`.
- Includes match with the pattern `*`, so any include counts and not only literal paths. Check that `forbidden_includes` also catches dynamic (non-literal) targets. If it does not, extend it minimally.
- Static calls are matched with a `classes` wildcard `*`. Check that `keyed_patterns` supports a bare wildcard. If the evaluator takes one `Rule_Kind` per rule, split into `templates.no_path_require` (includes) and `templates.no_static_call` (static calls), both as ratchets, and report both counts.
- Mode: `Rule_Mode::RATCHET`. Scope: `self::TEMPLATES`.

### Proposed Changes
- Append the rule(s) to `Layer_Rules.php` with a remediation pointing at X-5 (template renderer).
- Add positive and negative cases to `tests/Architecture/Support_Test/Layer_Rules_Test.php` and, if the evaluator changes, to `Rule_Evaluator_Test.php`.
- Generate the baseline with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`, run it twice, and confirm there is no diff.
- Update `docs/ddd-architecture-audit-2026-12-16.md`: mark N-9 delivered, state the counting definition and measured counts, replace 231 / 166, and update the rule counts in the guidelines text (65 → 66 rules, ratchets +1).

### Risks
- Wildcard handling in the evaluator may differ from the assumption above. `Baseline_Integrity_Test` requires the scope to match files.
- Mixed include and static-call semantics in one rule can obscure the counts, hence the split fallback.

# Testing

### Validation Approach
- `./vendor/bin/phpunit --testsuite Architecture` is green.
- The baseline regeneration is idempotent.
- `composer phpcs -- <touched files>` is clean.

### Key Scenarios
- A snippet with `require __DIR__ . '/x.php'` or a static call in a template path is flagged.
- A template with neither is clean.
- A new violation outside the baseline fails the suite.

# Delivery Steps

### ✓ Step 1: Add templates.no_path_require ratchet rule and tests
The Architecture suite defines and enforces a rule counting include/require and static calls in templates/.

- Inspect `Rule_Evaluator::forbidden_includes` and `forbidden_static_calls` for wildcard and dynamic-target support, and extend them minimally if needed.
- Append `templates.no_path_require` (plus `templates.no_static_call` if a split is required) as RATCHET rules scoped to `self::TEMPLATES` in `Layer_Rules.php`.
- Add positive and negative cases to `Layer_Rules_Test.php` (and `Rule_Evaluator_Test.php` if the evaluator changed).

### ✓ Step 2: Generate baseline and record measured counts in the audit
The baseline is committed and the audit document carries the measured numbers and the counting definition.

- Run `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture` twice and confirm there is no diff on the second run.
- Run the full Architecture suite and `composer phpcs` on the touched files.
- Update `docs/ddd-architecture-audit-2026-12-16.md`: mark N-9 delivered, state the counting rule and the measured counts replacing 231 / 166, and note the new ratchet in the rule tallies.