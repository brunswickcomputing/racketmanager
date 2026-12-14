---
sessionId: session-261213-002741-tlfc
---

# Requirements

### Overview & Goals
Answer: are all P0 and P1 items in section 6 (Roadmap) of `docs/ddd-architecture-audit-2026-12-09.md` complete? Produce an evidence-based item-by-item verdict.

### Preliminary findings (from doc and spot checks)
- **P1-1 to P1-9**: the doc marks each Done, with dates and guardrails. P1-3 and P1-4 are marked Done but have no date or evidence. The doc line 198 also says the Appendix B rules must be added as ratchets; this needs a check against `Layer_Rules.php`.
- **P0-1 to P0-8**: the doc has **no Done marker** on any of them, but spot checks suggest most are implemented. `get_currency_amount` and `show_invoice` no longer appear in templates. `uninstall.php` uses `%i`, deletes transients and unschedules cron hooks. `templates.no_unresolved_function_calls` exists (P0-7).
- **Possible gaps to confirm**: `tests/wp-stubs.php` still references `Racketmanager\\RacketManager` and `Racketmanager\\Services\\*` (P0-3, which says to delete plugin stubs). The CI smoke test (P0-5) and `Get_League_Matches_Handler` (P0-6) need checking. Stale `template-tags` tests (P0-8) need checking.
- Also stale: section 7 still lists P0-1 to P0-3 as next steps.

### Deliverable
A status table (item, evidence, verdict) plus a list of remaining work. Doc status markers are updated only if you ask.

# Technical Design

### Approach
Read-only audit. For each item, verify against code and tests:
- P0-1/2: grep `templates/` and `src/php` for `get_currency_amount`, `show_invoice`, and check the invoice presenter use.
- P0-3: review `tests/wp-stubs.php` for `Racketmanager\\*` stubs, `Wp_Stubs_Guard_Test`, and run the full suite.
- P0-4: read `uninstall.php`.
- P0-5: inspect the smoke step in `.github/workflows/ci.yml`.
- P0-6: read `Get_League_Matches_Handler`.
- P0-7: confirm the rule and its test in `Layer_Rules.php` and `Layer_Rules_Test.php`.
- P0-8: search `tests/` for `template-tags`.
- P1: confirm the Appendix B ratchets exist; confirm the inline `<script>` count, `?? $vars[` fallbacks and `$GLOBALS` writes are zero; run `./vendor/bin/phpunit --testsuite Architecture`, `npm test -- tests/js/architecture`, `composer phpstan`.

### Risks
The doc may be stale relative to the code; the code is treated as the source of truth.

# Testing

Run `./vendor/bin/phpunit` (all suites), `npm test` and the Architecture suites. A green run is evidence for P0-3 and the guardrail items, but not proof for the template and adapter items, which need direct inspection.

# Delivery Steps

### ✓ Step 1: Verify P0 items against code
Each of P0-1 to P0-8 has a verdict backed by file evidence.

- Grep templates and src for removed helpers (P0-1, P0-2, P0-8).
- Inspect `tests/wp-stubs.php` for remaining `Racketmanager\\*` stubs (P0-3).
- Read `uninstall.php`, the `ci.yml` smoke step and `Get_League_Matches_Handler` (P0-4 to P0-6).
- Confirm the `templates.no_unresolved_function_calls` rule and its tests (P0-7).

### ✓ Step 2: Verify P1 items and run test suites
Each of P1-1 to P1-9 has a verdict, backed by suite results.

- Check the Appendix B ratchets in `Layer_Rules.php` and the baselines.
- Count inline scripts, `$vars[` fallbacks and `$GLOBALS` writes.
- Check the `ci.yml` jobs and the `docs/architecture.md` refresh.
- Run the PHPUnit, Jest, PHPStan and PHPCS checks.

### * Step 3: Report status and remaining work
The user gets a table of the P0 and P1 items with verdicts, plus a list of the gaps found.

- Flag doc inconsistencies: missing P0 Done markers and the stale section 7.
- Offer to update the audit doc markers.