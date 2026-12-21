---
sessionId: session-261219-222634-1mlk
---

# Requirements

### Overview & Goals
Implement P1.1 from docs/user-needs-9.7.md: AJAX tab navigation must be filtered by season and by the event allowlist (the 9.7.4 `get_valid_target_season` behaviour). Direct-URL blocking already exists (`Event_Allowlist_Guard`, `resolve_tournament_event`). The AJAX path has no equivalent.

Also: any overview screen that shows a number of events must count only the events included for the selected season.

### Scope
In scope: AJAX tab handlers (`Frontend_Ajax_Adapter`, `Frontend_Ajax_Controller`), season resolution, and the event counts in `Competition_Overview_DTO`, `Competition_Summary_DTO`, `Tournament_Overview_DTO`, `Competition_Overview_View_Model`, `Competition_Shortcode_Presenter` and `Competition_Repository`. The admin `num_events` in `Cup_Plan_Admin_Controller` already uses a season-scoped query, so it only needs checking.
Out of scope: the Stripe composer constraint (P1.2) and other P-items.

### Functional Requirements
- An AJAX tab request names a season and event. If the season is invalid, it falls back to a valid target season for that competition or tournament.
- An event not on the allowlist for the season is rejected, with the same outcome as a direct URL.
- Every event-count figure on an overview equals the number of events allowed for that season.

# Technical Design

### Current Implementation
`Application/Event/Queries/Event_Allowlist_Guard::is_event_allowed()` checks an event against `Competition::is_event_allowed( $event, $season )`. It is used for direct URLs only. AJAX tab handlers sit in `Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php` and `Frontend_Ajax_Controller.php`. Nothing in them validates the season or checks the allowlist.

### Proposed Changes
1. Add an Application query/service, for example `Application/Competition/Queries/Resolve_Valid_Target_Season`. It is injected through constructor and port, with no static or WordPress calls. Given a competition or tournament and a requested season, it returns the requested season if it is valid. Otherwise it returns the latest valid season. It uses the existing season data on the Competition/Tournament domain objects.
2. In the AJAX adapter methods that serve tabs, verify the nonce first, following the existing pattern. Then resolve the season through the new query and run `Event_Allowlist_Guard`. Return a typed failure response if the event is not allowed. Request parsing stays in `Infrastructure/Wordpress/Request/`.
3. Add a season parameter to the event-count paths behind the overview DTOs and `Competition_Repository`, and count only allowed events for that season. Do this by extending existing queries, not by adding methods to the fat ports. Make the presenters and view models pass the resolved season. Templates read the count from `$vm` only.
4. Confirm the first step by reading the AJAX and overview code paths before editing.

### Risks
- Fat repository ports: `ports.max_methods` is a ratchet and must not gain baseline entries.
- Events with no season row must not be dropped or counted by mistake.
- Mixed behaviour between tournaments and competitions.

# Testing

### Validation Approach
Unit tests in tests/Unit, then `./vendor/bin/phpunit` (including the Architecture suite), `composer phpcs -- <files>` and `composer phpstan`.

### Key Scenarios
- The season resolver returns the requested season when valid and the fallback when invalid.
- AJAX tab request with a disallowed event is rejected. An allowed event succeeds.
- Overview with events in several seasons shows only the selected season's count.

### Edge Cases
No seasons, an event in no season, a missing nonce, and an unknown competition.

# Delivery Steps

### ✓ Step 1: Add season resolution query
A tested Application query returns a valid target season for a competition or tournament.

- Create `Resolve_Valid_Target_Season` under `src/php/Application/` with a port if one is needed.
- Bind it in the relevant service provider.
- Add unit tests for valid, invalid and no-season cases.

### ✓ Step 2: Apply season and allowlist filtering to AJAX tab navigation
AJAX tab requests resolve the season and reject events that are not allowed.

- Update the tab methods in `Frontend_Ajax_Adapter` and `Frontend_Ajax_Controller`.
- Check the nonce first, then resolve the season, then run `Event_Allowlist_Guard`.
- Parse the season in the request parser.
- Add tests for allowed, disallowed and invalid-season requests.

### ✓ Step 3: Scope overview event counts to the season
Every overview screen shows only the event count for the selected season.

- Update `Competition_Repository`, `Competition_Overview_DTO`, `Competition_Summary_DTO`, `Tournament_Overview_DTO`, `Competition_Shortcode_Presenter` and the view models.
- Check the `Cup_Plan_Admin_Controller` count is season-scoped.
- Add tests with events across multiple seasons.
- Run PHPUnit, PHPCS and PHPStan, and make sure no baseline entries are added.