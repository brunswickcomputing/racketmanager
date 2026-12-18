---
sessionId: session-261218-220746-1fm2
---

# Requirements

### Overview
Audit item N-14 (DEL-9): replace Bootstrap 4 `data-toggle`/`data-placement` attributes with Bootstrap 5 `data-bs-*` in `templates/admin/players/players.php`.

### Findings
A grep of the plugin's PHP and JS files finds one occurrence, `players.php` line 42: the Filter button has `data-toggle="tooltip" data-placement="left" title="Tooltip on left" data-html="true"`. The title is placeholder text and is not translated.

### Acceptance
- `grep -rn 'data-toggle\|data-placement' templates` returns 0 matches.
- No new baseline entries.
- The audit doc marks N-14 as Delivered.

# Technical Design

### Proposed Changes
- In `players.php`, change `data-toggle` to `data-bs-toggle`, `data-placement` to `data-bs-placement` and `data-html` to `data-bs-html`.
- Before editing, check whether the button needs a tooltip at all. It is a form submit button, and its title reads "Tooltip on left", which is leftover placeholder text. The recommended fix is to remove the tooltip attributes and the title. If a tooltip is wanted, keep the `data-bs-*` attributes and use a translated title through `esc_attr__()`.
- Check that no JS in `src/js` initialises tooltips on this button. Inline scripts and inline handlers are not allowed.
- Update `docs/ddd-architecture-audit-2026-12-16.md` to mark N-14 as Delivered, as the earlier items were.

### Risks
Low. The change is markup only. If Bootstrap 5 tooltips are not initialised, the attribute does nothing.

# Testing

- Run the grep from the Acceptance section over `templates` and `src`.
- Add a small unit test that renders or reads `players.php` and asserts it has no `data-toggle` or `data-placement`, following the N-13 `message.php` test.
- Run `./vendor/bin/phpunit --testsuite Architecture` and `composer phpcs -- templates/admin/players/players.php`.

# Delivery Steps

### ✓ Step 1: Migrate players.php tooltip attributes
`players.php` has no Bootstrap 4 data attributes.

- Check `src/js` for tooltip initialisation that targets the Filter button.
- Remove the placeholder tooltip, or convert it to `data-bs-toggle`, `data-bs-placement` and `data-bs-html` with a translated, escaped title.
- Run the grep for `data-toggle` and `data-placement` over `templates` and expect 0 matches.

### ✓ Step 2: Add regression test and update audit doc
A test guards against the old attributes coming back, and the audit marks N-14 as Delivered.

- Add a unit test asserting that `players.php` contains no `data-toggle` or `data-placement`.
- Mark N-14 as Delivered in `docs/ddd-architecture-audit-2026-12-16.md`.
- Run the Architecture suite, the new test and PHPCS on the touched files.