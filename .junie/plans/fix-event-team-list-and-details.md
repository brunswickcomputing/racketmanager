---
sessionId: session-261224-152901-j4l0
---

# Requirements

### Overview
Cup and league event team lists render through different templates, cup team links don't refresh content, and a directly loaded cup team page lacks club details and match time.

### Findings
1. **Two templates**: leagues use `templates/teams-list.php` (rows from `Team_Details_Presenter::present_team_rows`, `includes/team.php`); cups use `templates/event/teams.php`, which loops `$event->teams` with `$team_links`. `templates/event/teams-list.php` just requires `teams-list.php`, so the event path can use either depending on `$result->template`.
2. **No refresh on click**: in `event/teams.php` the team `<a>` has no `tabDataLink` class or `data-*` attributes (only the club link has them). `tab-data.js` binds `.tabDataLink`, so a plain link is handled by something else that updates history but doesn't swap content.
3. **Missing details on direct URL**: `Event_Shortcode_Adapter::present_teams()` passes only `event`, `tab`, `curr_season`, `team_rows` and `team_links`. `team-details.php` reads `team_details`, `club_link`, `match_time_formatted`, `standings_link`, `player_links`, `user_can_edit_team`, `calendar_url` and similar from `$vm`. `League_Shortcode_Adapter` (~l.529-581) builds these. For events they are empty, so the club block and match time are blank.

### Goals
- Event-level team list stays a separate template for leagues vs cups (league events keep `teams-list.php`; cup events keep `event/teams.php`).
- The cup event team list is restyled to look the same as the team list of an individual league within an event (same markup/columns/classes as `teams-list.php` rows).
- The single team page looks the same for cups and leagues, except the standings section only shows for leagues.
- Clicking a team name in a cup event updates the content in place.
- The event team page shows club details and match time whether loaded by click or direct URL.

### Out of scope
Admin screens, league behaviour changes.

# Technical Design

### Proposed Changes
- **Keep two templates**: `Event_Shortcode_Adapter::present_teams` continues to choose `teams-list` (league) or `teams` (cup) from `$result->template`. Do not delete `templates/event/teams.php`.
- **Restyle cup list**: rewrite `templates/event/teams.php` markup to match the per-league list in `templates/teams-list.php` (same table/list structure and CSS classes), still iterating cup teams via `$vm` (reuse `team_rows` from `Team_Details_Presenter::present_team_rows` or `team_links`). Keep the league column that cups need.
- **Standings only for leagues**: in `templates/team-details.php` render the standings block only when `$vm->standings_link`/league context is present (e.g. `show_standings` flag from presenter); cups get everything else identical.
- **Link refresh**: ensure team row links in `includes/team.php` carry `tabDataLink` + `data-type=event`, `data-type-id`, `data-season`, `data-link`, `data-link-id`, `data-link-type=teams`. Verify `tab-data.js` `tabDataLink` handles `teams` link type and that the server handler returns the team fragment for events.
- **Team details**: extract the `$vm` building in `League_Shortcode_Adapter` for team-details into a shared presenter method on `Team_Details_Presenter` (details, club_link, match_time_formatted, standings_link, player_links, calendar_url, edit flag). Call it from `present_teams` when `$team` is set. Also pass `object`, `team`, `club` as `teams-list.php` does. Make the data load (club, match time) happen in the event teams query handler if the team object lacks them.
- Keep templates reading from `$vm` only; no new baseline entries.

### Risks
- Cup teams may not have league/standing data that `team-details.php` expects; guard with null-safe presenter defaults.
- Event team rows previously showed league and player count; preserve or consciously drop.

### Testing
- Unit tests for `Event_Shortcode_Adapter::present_teams` (team set: vm contains club_link and match_time; list: team_rows) and the presenter method.
- Run `phpunit`, `--testsuite Architecture`, `npm test`, phpcs on touched files.
- Manual: cup team link click swaps content; direct URL shows club and time; league unchanged.

# Delivery Steps

### ✓ Step 1: Share team-details view model between league and event
Event team page receives club details and match time on direct URL load.

- Extract team-details `$vm` construction from `League_Shortcode_Adapter` into a `Team_Details_Presenter` method.
- Use it in `Event_Shortcode_Adapter::present_teams` when a team is selected.
- Ensure the event teams query supplies club and match time data.
- Add unit tests.

### ✓ Step 2: Restyle cup team list and fix in-page refresh
Cup team list looks like a league's team list (separate template kept), clicking a team updates content in place, and standings show only for leagues.

- Restyle `templates/event/teams.php` to match `templates/teams-list.php` markup; keep both templates.
- Add `show_standings` to the team-details VM and guard the standings section in `team-details.php`.
- Add `tabDataLink` attributes to team links in `includes/team.php`.
- Verify `tab-data.js` and the server fragment handler for event team links; fix if needed.
- Run PHPUnit, Architecture, Jest and phpcs.