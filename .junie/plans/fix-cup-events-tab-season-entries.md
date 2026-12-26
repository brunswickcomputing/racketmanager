---
sessionId: session-261226-215518-1qqg
---

# Technical Design

### Draw size bug (current task)
- `Cup_Overview_Admin_Controller::resolve_league_draw_size()` returns `$league->championship->num_teams_first_round` for championship leagues, else calls `League_Match_Query_Interface::set_num_matches($league, true)` and uses `num_matches_total`.
- `Championship_Factory::create()` builds `num_teams_first_round` from the hydrated `$league->num_teams_total` (current season) and `current_season->num_match_days`, so draw size is for the current season, not the requested one.
- Fix: in `Cup_Overview_Admin_Controller`, for championship leagues compute the draw size from the season entry count already fetched via `League_Season_Entry_Count_Interface::count_for_season()`. Add a pure domain helper (e.g. a static method on `Championship` or a small domain policy next to `Seeding_Policy`) that reproduces the standard rule: `2 ** ceil(log2(max(1, teams)))`, using `num_match_days` from the requested season config when the competition is not active or complete and teams do not exceed `2 ** num_match_days`. Reuse that helper from `Championship_Factory::build_standard_progression()` so the rule has one home. Do not mutate cached entities.
- For non-championship leagues, season-scope the matches count (check `League_Match_Query_Interface` for a season-aware query; add a narrow typed port method if needed).
- Expose the result through the existing `draw_sizes` map on `Cup_Overview_Page_View_Model`; the template is unchanged.
- Tests: controller test with season 2024 where hydrated draw size differs from the season-derived one; domain helper unit tests; run Unit and Architecture suites and PHPCS on touched files.

### Previous Implementation (entry counts, done)
- `Cup_Overview_Admin_Controller::overview_page()` receives `season` (e.g. 2025) and passes it to the overview query, so the overview tab is correct.
- The events tab (`templates/admin/cup/events.php`) prints `$league->num_teams_total`.
- Leagues come from `Event_Query_Service::get_leagues()`, which calls `League_Repository::find_by_id()` -> `hydrate_league()`. That sets `num_teams_total` from `query_league_teams(count, season = $league->current_season['name'])`. This is always the current season, and the requested season is never applied.

### Key Decisions
- Leave the default hydration alone, because other screens rely on it.
- Recompute the count for the requested season in the cup overview controller, and put it on the view model for the template to read.

### Proposed Changes
1. In `Cup_Overview_Admin_Controller::populate_events_and_resolve_draw_sizes()`, take the season. For each league, get the entry count for that season through a narrow, typed port. Prefer an existing Application port that exposes `League_Repository::query_league_teams` count semantics (check `League_Match_Query_Interface` / `Event_League_Club_Query_Interface`). If none exists, add a small method to an existing league-team query port and bind it in the provider.
2. Build a map `entry_counts[league_id] => int` and pass it to `Cup_Overview_Page_View_Model` as a new property. Use `$league->set_num_teams_total()` only if the entity is not shared elsewhere.
3. In `templates/admin/cup/events.php`, read the count from `$vm->entry_counts[$league_id]`, not `$league->num_teams_total`.
4. Check for the same problem in `templates/admin/tournament/events.php` and the league overview, and fix it the same way if it is present.

### Risks
- Entities in the repository cache carry the current-season total. Do not mutate cached entities unless the change is safe.
- Guardrails: no new baseline entries, constructor injection only, and templates read from `$vm` only.

# Testing

- Unit test for `Cup_Overview_Admin_Controller` with a mocked port. It checks that the counts for the requested season (2025) end up on the VM and differ from the current-season value.
- Run `./vendor/bin/phpunit --testsuite Unit` and `--testsuite Architecture`.
- Run `composer phpcs -- <touched files>`.

# Delivery Steps

### ✓ Step 1: Add season-aware draw size rule in the domain
A tested pure helper gives the first-round draw size for a given team count and season config.

- Extract the standard progression rule from `Championship_Factory::build_standard_progression()` into a domain helper.
- Have the factory call it, with behaviour unchanged.
- Add unit tests for the helper.

### ✓ Step 2: Use season entry counts for draw size in the cup overview controller
The events tab draw size reflects the selected season.

- Update `resolve_league_draw_size()` in `Cup_Overview_Admin_Controller` to use the season entry count and the helper for championship leagues.
- Season-scope the matches-count path for non-championship leagues via a narrow typed port.
- Add a controller regression test with differing hydrated and season values.
- Run the Unit and Architecture suites and PHPCS on touched files.

### Done: earlier entry-count steps

### ✓ Step 3: Compute season-specific entry counts in the cup overview controller
The controller supplies per-league entry counts for the requested season.

- Add or reuse a typed port for the season league-team count.
- Update `Cup_Overview_Admin_Controller` to build the `entry_counts` map.
- Add the `entry_counts` property to `Cup_Overview_Page_View_Model`.
- Add a unit test for the controller.

### ✓ Step 4: Render season counts in the events tab
The events tab shows the same counts as the overview tab for the selected season.

- Update `templates/admin/cup/events.php` to read `$vm->entry_counts`.
- Check the tournament and league events templates for the same issue and fix them if affected.
- Run the Unit and Architecture suites and PHPCS on the touched files.