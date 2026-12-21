---
sessionId: session-261219-231511-md0c
---

# Requirements

### Overview & Goals
Close the six P2 items in `docs/user-needs-9.7.md` (re-run 2026-12-19, items 3-8). Each item is first verified against `main`. Only real gaps are implemented. Verified items are recorded in the doc with a covering test.

### In Scope
3. Event-specific match day court capacity with no multi-division counter reset (9.7.4).
4. Match tie break selectable as a scoring type in competition settings (9.7.1).
5. Rubbers for mixed/team-style events (`add_rubbers`, `players_involved` equivalents) and open gender events (9.7.1).
6. Scheduler conflict/duplicate formatters and league-scoped resources and byes (9.7.7).
7. Extra rubber for playoffs (9.7.3).
8. Payment checkout and withdrawal invoice/payment status (9.7.13).

### Out of Scope
P1 and P3 items, 9.7.14 and Unreleased needs.

### Acceptance
Each item is either marked `[x]` in the doc with test evidence or implemented with tests. No new architecture baseline entries. PHPUnit, PHPStan and PHPCS (on touched files) pass.

# Technical Design

### Current Implementation (found)
- `Domain/Competition/Scheduling/Competition_Scheduler.php`: the scheduler already exists. It has no `format_conflict_item` or `rank_leagues`.
- `Domain/Fixture/Championship_Tie_Policy::requires_tiebreaker_rubber()` already exists, so item 7 is probably met and only needs to be confirmed as wired.
- Tie break scoring is in `Domain/Match/Set_Type_Rules`, `Set_Info_DTO` and `Services/Validator/Set_Score_Validator`. `Infrastructure/Wordpress/Messages/Scoring_Type_Lookup` lists scoring types.
- `Domain/Fixture/Rubber_Factory` and `Player_Selection_Policy` cover rubbers.
- `Domain/Match/Match_Day` and `Match_Day_Lookup` relate to match days.

### Approach
For each item: (1) trace the legacy behaviour with `git diff v9.7.N^..v9.7.N`; (2) write a failing characterization test; (3) implement the gap in Domain or Application, following the DDD rules (no WordPress in Domain, ports in `Ports/`, no `set_*`, no new baseline entries).

- **Item 3:** add a capacity policy in `Domain/Competition/Scheduling/`. It counts courts per event and match day and does not reset when moving between leagues in the same event. `Competition_Scheduler` uses it.
- **Item 4:** confirm the match tie break value in `Scoring_Type_Lookup` and in the competition settings form and validation. Add the option and the persistence mapping if missing.
- **Item 5:** confirm `Rubber_Factory` and `Player_Selection_Policy` for mixed and team formats. Add the missing domain methods (`players_involved` equivalent). Check that open gender passes event and club eligibility.
- **Item 6:** add presentation-side conflict and duplicate formatters in `Presentation` (not Domain). Scope resources and byes per league in the scheduler input DTO. The rename is already reflected if the code uses "league".
- **Item 7:** test that playoff ties get the extra rubber when `requires_tiebreaker_rubber` is true. Fix the callers if not.
- **Item 8:** trace the tournament withdrawal and checkout handlers. Check that invoice and payment status follow the 9.7.13 rules. Fix the handlers and add tests for the status transitions.

### Risks
- Several items may already be met. Verifying first avoids duplicate work.
- Scheduler changes can alter generated fixtures. Use deterministic tests (the scheduler accepts a seed or clock).

# Testing

### Validation Approach
Add PHPUnit unit tests under `tests/Unit/` per item. Run `./vendor/bin/phpunit`, `./vendor/bin/phpunit --testsuite Architecture`, `composer phpstan` and `composer phpcs -- <files>`.

### Key Scenarios
- Two leagues in one event share the match day court capacity.
- A match tie break set validates and is selectable.
- Mixed and team events produce the right rubbers. An open gender event accepts players of any gender.
- League-scoped resources and byes do not leak between leagues.
- A playoff tie gets the extra rubber.
- Withdrawing and paying leave consistent invoice and payment statuses.

# Delivery Steps

### ✓ Step 1: Verify P2 items and add characterization tests
Each of the six P2 items is classified as met or gap, with tests written.

- Trace legacy tags v9.7.1, v9.7.3, v9.7.4, v9.7.7 and v9.7.13 against `src/php`.
- Write tests for `Championship_Tie_Policy` (item 7), `Scoring_Type_Lookup`/`Set_Type_Rules` (item 4) and `Rubber_Factory` (item 5).
- Mark verified items `[x]` in `docs/user-needs-9.7.md`, with a note of what covers them.

### ✓ Step 2: Implement scheduling gaps (items 3 and 6)
Match day court capacity is event-specific, and scheduler resources and byes are league-scoped.

- Add a capacity policy to `Domain/Competition/Scheduling/` and use it in `Competition_Scheduler`.
- Scope resources and byes per league in the scheduler input.
- Add conflict and duplicate alert formatters on the Presentation side.
- Add unit tests.

### ✓ Step 3: Implement scoring and rubber gaps (items 4, 5 and 7)
Match tie break is selectable, and mixed, team and open gender rubbers and the playoff extra rubber work.

- Fix the settings and validation for the tie break scoring type.
- Add `players_involved`/`add_rubbers` equivalents in the Domain and open gender eligibility.
- Make sure the playoff extra rubber is applied by the callers.
- Add tests.

### ✓ Step 4: Fix payment checkout and withdrawal status (item 8)
Withdrawal and checkout leave invoice and payment statuses consistent.

- Review the tournament withdrawal and payment handlers against 9.7.13.
- Fix any gaps and add tests for the status transitions.
- Update `docs/user-needs-9.7.md`, then run PHPUnit, Architecture, PHPStan and PHPCS.