---
sessionId: session-261218-205459-1rpu
---

# Requirements

### Overview & Goals
Deliver audit N-12 (APP-4/§5, `docs/ddd-architecture-audit-2026-12-16.md`): add ratchet rule `application.no_wordpress_heavy_class`. It flags any `Application/` class with more than 5 non-translation WordPress function calls.

### Scope
In: new `Rule_Kind`, evaluator and collector support, the rule, a baseline from real output, support tests, and audit and guideline doc updates.
Out: refactoring the flagged classes. N-3 removes `Auth_Service` calls separately.

### Functional Requirements
- Count calls per class to functions in `WORDPRESS_FUNCTIONS`, excluding translation functions (`__`, `_e`, `_n`, `_x`, `esc_html__`, `esc_attr__`, `esc_html_e`).
- A class is a violation when the count is greater than 5. The violation message includes the count.
- Ratchet mode. The baseline comes from the real output and lists `Auth_Service` if it is still over the threshold.
- Running baseline regeneration twice produces no diff.
- The existing rules' baselines do not change.

# Technical Design

### Current Implementation
`Layer_Rules.php` defines `Layer_Rule` entries by `Rule_Kind`. `Rule_Evaluator` evaluates them over facts gathered by `Fact_Collector_Visitor`. `FORBIDDEN_FUNCTION_CALL` reports each call site. `application.no_wordpress_functions` and `application.no_translation_calls` already cover Application. `Baseline.php` and `Baseline_Diff.php` hold the ratchet logic, and `Application_Layer_Test` runs the Application rules.

### Proposed Changes
- Add `Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS` in `Support/Rule_Kind.php`.
- Extend `Layer_Rule` with an optional threshold and exclusion list, kept backwards compatible. If `Layer_Rule` is not suited, pass them through the existing pattern argument.
- In `Rule_Evaluator`, group matching calls by class (from the collected facts, or the file's fully qualified class name if the facts lack a class). Emit one `Violation` per class with count above threshold. The violation key is the class or file, with no line number, so that baseline entries stay stable.
- Append the rule to `application()` in `Layer_Rules.php`: scope `APPLICATION`, functions `WORDPRESS_FUNCTIONS` minus the translation list, threshold 5, `Rule_Mode::RATCHET`. The remediation text points to ports (`Option_Gateway_Interface`, `Clock_Interface`) and to N-3.
- Add the test snippets in `Layer_Rules_Test.php` and `Rule_Evaluator_Test.php`: 5 calls pass, 6 fail, translation calls are ignored, and counts are per class.
- Regenerate the baseline with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`. Check that only the new rule's entries are added, then re-run to confirm there is no diff.
- Update the docs: mark N-12 delivered in the audit, and update the rule counts (70 rules, 65 strict / 5 ratchet) in the guidelines.

### Risks
- Count semantics differ between collectors, for example namespaced calls and method calls. Use the same function-name matching as `FORBIDDEN_FUNCTION_CALL`.
- `Baseline_Integrity_Test` requires that the rule scope matches files and that the baseline is stable.
- Multiple classes in one file, if any, are counted per class.

# Testing

### Validation Approach
- `./vendor/bin/phpunit --testsuite Architecture`.
- `composer phpcs -- <touched files>` and `composer phpstan`.

### Key Scenarios
- Positive and negative evaluator snippets.
- The baseline contains the heavy classes.
- A second regeneration of the baseline produces no diff.
- The full `./vendor/bin/phpunit` run is green.

# Delivery Steps

### ✓ Step 1: Add per-class call-count rule kind to the architecture engine
The engine can evaluate a max-calls-per-class rule.

- Add `Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS` and a threshold and exclusion option on `Layer_Rule`.
- Implement grouping and counting in `Rule_Evaluator` using the collected function-call facts.
- Add evaluator unit tests in `Rule_Evaluator_Test.php`: 5 calls pass, 6 fail, exclusions are ignored.

### ✓ Step 2: Register application.no_wordpress_heavy_class and baseline it
The rule is live as a ratchet with a baseline from real output.

- Append the rule to `Layer_Rules.php`, scope `APPLICATION`, threshold 5, translation functions excluded.
- Add positive and negative snippets to `Layer_Rules_Test.php`.
- Regenerate `tests/Architecture/baseline.json` with `RM_ARCH_UPDATE_BASELINE=1`, check that only the new entries appear, and re-run to confirm there is no diff.
- Run the Architecture suite, phpcs and phpstan.

### ✓ Step 3: Update audit and guideline documentation
The docs record N-12 as delivered.

- Mark N-12 as delivered in `docs/ddd-architecture-audit-2026-12-16.md`, noting the baseline contents.
- Update the rule counts and list in the development guidelines.
- Run the full `./vendor/bin/phpunit`.