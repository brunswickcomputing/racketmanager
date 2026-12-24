---
sessionId: session-261224-210951-1sst
---

# Technical Design

### Cause
`Competition_Season_Modify_Admin_Controller::season_modify_page()` redirects after Update via `Admin_Redirect_Url_Builder::competition_screen( $query, $extra_args )`. That method (line ~404) takes `page` from `$query['page']`, and otherwise falls back to `$extra_args['page'] ?? 'racketmanager-leagues'`.

In the portal (`manage/cups/modify`) there is no `page` query param, so the fallback is `racketmanager-leagues`. `section_from_page()` then maps it to `leagues`, and the redirect goes to `manage/leagues/modify`.

### Fix
- Pass the current section/page to the builder. Options: (a) derive `page` from the resolver's current portal section (`Manage_Url_Resolver_Interface` / `Manage_Route_Mapper`) when `$query['page']` is missing; or (b) have `Admin_Cup`/`Admin_League` supply `page` into the query before `Admin_Competition::handle_display('modify')`.
- Prefer (a), in `competition_screen`: if `page` is absent in portal context, use the current section (cups gives `racketmanager-cups`). This also fixes other callers of this method.
- Do not use `racketmanager-leagues` as a blind default when the competition type is a cup. Fall back to the competition type if the section can't be determined.

### Testing
Add unit tests to `tests/Unit/Controllers/Admin/Admin_Cup_Delivery_Test.php` and `Admin_Competition_Delivery_Test.php`. They should check that a portal cups request redirects to `cups/modify` and a leagues request still redirects to `leagues/modify`. Run `composer phpcs` on the touched files and the Architecture suite.

# Delivery Steps

### ✓ Step 1: Make competition_screen section-aware
Cup season Update redirects stay in the cups section.

- In `Admin_Redirect_Url_Builder::competition_screen`, derive the page/section from the current portal route when `$query['page']` is missing.
- Keep `racketmanager-leagues` only as a last-resort default.
- Check other callers (`Competition_Season_Handler` and similar) for the same fallback.

### ✓ Step 2: Add regression tests and run checks
Tests prove cups and leagues redirect to their own sections.

- Add cases to `Admin_Cup_Delivery_Test` and `Admin_Competition_Delivery_Test` for portal cups and leagues.
- Run PHPUnit (Unit and Architecture suites) and `composer phpcs` on the changed files.