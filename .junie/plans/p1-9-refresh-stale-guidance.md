---
sessionId: session-261212-010648-1epv
---

# Requirements

### Overview
Implement audit P1-9 (finding QA-3): refresh stale guidance in docs and architecture-test comments. Docs/comments only; no behaviour change.

### In scope
- `docs/architecture.md` ~line 277: the enqueue example shows `['jquery', 'jquery-ui-core']`, which contradicts the no-jQuery policy. Replace with the real dependency list (check `src/php` enqueue code) or `[]`.
- `tests/Architecture/Rules/Layer_Rules.php` line 13: docblock points at `ddd-architecture-audit-2026-11.md` Appendix A.1. Repoint to `docs/ddd-architecture-audit-2026-12-09.md` and this file's live catalogue.
- `tests/Architecture/Ports_Location_Test.php` lines 14-16: the canonical-location list omits `Domain/<Context>/Ports/`. Add it.
- Mark P1-9 and QA-3 as Done (with date) in the audit doc, following the P1-8 style.

### Out of scope
No rule, baseline or production code changes. The audit index and `.junie/guidelines.md` were already refreshed.

# Technical Design

Comment and markdown edits in four files. Also grep `docs/architecture.md` and `tests/Architecture` for other references to superseded audit reports, or to jQuery, and fix any found. Check the real enqueue code first so the example is accurate.

# Delivery Steps

### ✓ Step 1: Fix stale docs and test docblocks
architecture.md and the two architecture test docblocks are accurate.

- Update the enqueue example in `docs/architecture.md` to match production, with no jQuery.
- Repoint the `Layer_Rules.php` docblock to the 2026-12-09 audit.
- Add `Domain/<Context>/Ports/` to the `Ports_Location_Test.php` docblock.
- Grep for other stale audit or jQuery references and fix them.

### ✓ Step 2: Mark P1-9 done and verify
The audit doc records P1-9/QA-3 as done and the Architecture suite is still green.

- Strike through P1-9 in the roadmap and mark QA-3 Done, with the date and a summary.
- Run `./vendor/bin/phpunit --testsuite Architecture`.
- Run `composer phpcs -- tests/Architecture/Rules/Layer_Rules.php tests/Architecture/Ports_Location_Test.php`.