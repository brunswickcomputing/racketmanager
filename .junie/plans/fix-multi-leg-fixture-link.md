---
sessionId: session-261222-183356-1g3b
---

# Investigation

### Root cause (regression from the DDD refactor)
In branch 9.7.0 `include/class-match.php` kept two links: `link_tie` (leg-less) and `link` (`link_tie` + `leg-N/`). `templates/includes/round-draw.php` used `$match->link_tie` for the draw. The leg-less URL gave no `leg` query var, so `Shortcodes_League::show_match` (9.7.0 L486-540) called `$league->get_matches()` without a leg filter. It got 2 matches, did not set a single `match_id`, and fell through to a list of the legs. The user then chose a leg.

In the refactored code the tie link is gone:
- `Services/Fixture/Fixture_Link_Service::generate_standard_fixture_link` (L117-119) always appends `leg-N/`, and there is no `link_tie` equivalent.
- The draw (`Get_Event_Draw_Handler` / `Draw_Presenter`) therefore links to `leg-2/`.
- The leg-less route and the multi-match fallback in `Fixture_Shortcode_Adapter` (reads `leg`, L~100) must be checked, because that fallback may also have been lost.

# Technical Design

### Proposed changes
1. **Tie link**: add `get_tie_link( Fixture, league, home, away )` to `Fixture_Link_Service` and its port. It returns the URL without `leg-N/`. `generate_standard_fixture_link` keeps `leg-N/`, which email and notification code needs. Optionally expose `tie_link` on `Fixture_Details_DTO`, the equivalent of `link_tie`.
2. **Draw**: `Get_Event_Draw_Handler` and `Draw_Presenter` use the tie link for entries that have a leg, as 9.7.0 did.
3. **Leg-less page**: compare the current `Fixture_Shortcode_Adapter` and match page flow with 9.7.0. Restore the behaviour that, when `leg` is empty and the query matches several fixtures, the page shows the list of legs and not one fixture. Keep the `leg-N` and `leg-N/result` rewrite rules in `Rewrite_Rules` unchanged.
4. Do not change the DB schema or add a new page type. Reuse the existing list template, reading only `$vm`.

### Risks
- Bookmarked `leg-N` URLs must keep working.
- Do not add new Architecture baseline entries.
- Single-leg fixtures must be unchanged.

# Testing

- Unit test `Fixture_Link_Service`: `get_tie_link` has no leg segment, and the standard link keeps `leg-N`.
- Draw handler and presenter test: a leg-2 entry links to the tie URL.
- Adapter test: no `leg` with two matching fixtures gives the list. A `leg` or a single fixture gives the single match.
- Run `./vendor/bin/phpunit`, the Architecture suite and `composer phpcs -- <files>`.

# Delivery Steps

### ✓ Step 1: Add a leg-less tie link to the link service
The link service can return the tie URL with no leg segment, and the per-leg URL is unchanged.

- Add `get_tie_link()` to `Fixture_Link_Service` and `Fixture_Link_Service_Interface`.
- Keep `leg-N` generation for email and notification callers.
- Add unit tests.

### ✓ Step 2: Restore the leg list on the leg-less match URL
Opening the tie URL with several matching legs shows a list of the legs.

- Diff `Fixture_Shortcode_Adapter` and the match page flow against 9.7.0.
- Restore the multi-match list fallback when `leg` is null, reading only `$vm`.
- Add adapter tests.

### ✓ Step 3: Point the draw at the tie link
Draw entries for two-legged ties open the leg list and not leg 2.

- Update `Get_Event_Draw_Handler` and `Draw_Presenter` to use the tie link.
- Update the related tests.
- Run PHPUnit, the Architecture suite and PHPCS on the touched files.