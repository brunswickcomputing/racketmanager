---
sessionId: session-261216-172051-yn6i
---

# Requirements

### Overview
Audit 2026-12-16 roadmap item **N-1** (Guardrails): flip `repositories.no_global_wpdb` and `all.no_globals_write` from `Rule_Mode::RATCHET` to `Rule_Mode::STRICT`.

### Exit criteria
- `tests/Architecture/Rules/Layer_Rules.php` shows 60 strict / 2 ratchet.
- Both rules have zero baseline entries in `tests/Architecture/baseline.json` (already the case: no entries found).
- Architecture suite and `Baseline_Integrity_Test` green.

### Out of scope
Other N-* items; no new baseline entries.

# Technical Design

### Current state
- `Layer_Rules.php` ~line 734: `repositories.no_global_wpdb` uses `Rule_Mode::RATCHET`.
- `Layer_Rules.php` ~line 943: `all.no_globals_write` uses `Rule_Mode::RATCHET`.
- `baseline.json` has no keys for either rule; positive cases already exist in `tests/Architecture/Support_Test/Layer_Rules_Test.php` (lines ~165, ~181).

### Changes
1. Change the two modes to `Rule_Mode::STRICT` (check Layer_Rule constructor args, e.g. any trailing ratchet-only parameters).
2. Update guideline/docs counts: strict list in `docs/ddd-architecture-audit-2026-12-16.md` (mark N-1 done) and the rule counts (60 strict / 2 ratchet) wherever stated in docs/guidelines.

### Risks
If the real scan finds violations the baseline hid, fix the code (do not add baseline entries). Strict rules must not have baseline entries or `Baseline_Integrity_Test` fails.

# Testing

- `./vendor/bin/phpunit --testsuite Architecture` green.
- `RM_ARCH_UPDATE_BASELINE=1` run twice produces no diff.
- Full `./vendor/bin/phpunit`.
- `composer phpcs -- tests/Architecture/Rules/Layer_Rules.php`.

# Delivery Steps

### ✓ Step 1: Flip the two rules to strict
Both rules are strict and the suite is green.

- Edit `tests/Architecture/Rules/Layer_Rules.php`: `repositories.no_global_wpdb` and `all.no_globals_write` to `Rule_Mode::STRICT`.
- Run the Architecture suite; if violations appear, fix production code rather than baselining.
- Confirm `baseline.json` has no entries for them and baseline regeneration is a no-op.
- Run full PHPUnit and phpcs on the touched file.

### ✓ Step 2: Update documentation counts
Docs reflect 60 strict / 2 ratchet.

- Mark N-1 delivered in `docs/ddd-architecture-audit-2026-12-16.md`.
- Update strict rule list and counts in the guidelines/docs where stated.
- Re-run Architecture suite to confirm nothing else depends on the counts.