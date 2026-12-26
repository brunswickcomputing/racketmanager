---
sessionId: session-261226-192456-1bhh
---

# Technical Design

### Cause
`Admin_Championship_Finals_Presenter::present_fixture_details()` (src/php/Admin/Presenters/Admin_Championship_Finals_Presenter.php, ~lines 190-198) builds `$match_link` as a *relative* URL (`admin.php?page=racketmanager-cups&view=match...`). The page is served at `/manage/cups/draw/`, so the browser resolves it to `/manage/cups/draw/admin.php?...`, which is wrong. The same relative form is used for the tournament and league branches.

### Fix
Make all three links root-absolute so they resolve to the admin screen. `Admin_League_Matches_Presenter` (line ~63) already uses `/wp-admin/admin.php?...`. Prefer a presenter-safe approach that follows the Application/Presenter rules (no new WP-heavy calls): prefix with `/wp-admin/`, matching the existing precedent. Also `rawurlencode`/`(int)` the ids.

### Risks
- The `/manage/` path suggests a custom admin URL. A hard-coded `/wp-admin/` might be wrong there. If so, inject an admin URL provider (a port in `Admin/` or `Infrastructure` that wraps `admin_url()`) into the presenter instead.
- Check any template or test that asserts on `match_link`.

# Testing

Add or update a unit test for `Admin_Championship_Finals_Presenter` asserting that cup, tournament and league links start with `/wp-admin/admin.php` (or the admin URL). Run the `Architecture` suite and `composer phpcs -- <file>`.

# Delivery Steps

### ✓ Step 1: Make fixture links absolute in the finals presenter
Cup, tournament and league fixture links resolve to the admin screen.

- Edit `Admin_Championship_Finals_Presenter::present_fixture_details()` to build root-absolute URLs.
- Confirm the correct admin base path for `/manage/` and use an injected admin URL provider if `/wp-admin/` is not valid there.
- Check that `Admin_League_Matches_Presenter` and the templates that consume `match_link` stay consistent.

### ✓ Step 2: Add presenter tests and run guardrails
Tests cover the link format and the guardrails pass.

- Add a unit test in `tests/Unit` for the three link forms.
- Run PHPUnit, the Architecture suite and phpcs on the touched files.