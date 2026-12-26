---
sessionId: session-261226-232439-zgip
---

# Technical Design

### Current Implementation
`src/php/Admin/Controllers/League_Match_Admin_Controller.php`:
- `prepare_finals_matches()` (~l.470) passes `$final = $league->championship->get_finals($final_key)` to `prepare_new_final_fixtures(..., array $final_rounds, ...)` (l.520). `get_finals()` can return null, so a TypeError is thrown.
- `resolve_teams()` (l.158) calls `$league->championship->num_teams_first_round()` as a method. The unit tests stub `Championship` with `__get` returning 8 for the property `num_teams_first_round`. The method is therefore stubbed to 0, so in `populate_finals_round_teams` `away_team = (0+1) - home` is negative and `$teams['-N_']` is missing, giving `away_team = null` (tests at l.770 and l.1241).
- Other production code reads the property: `Get_League_Championship_Handler` uses `$championship->num_teams_first_round`. `Championship` (Domain/Tournament/Championship.php) has a private property exposed through its magic getter.

### Proposed Changes
1. In `prepare_finals_matches`, normalise `$final = $league->championship->get_finals($final_key) ?? array();` so null is never passed to the array parameter (this fixes the TypeError). Check that `isset($context['final'])` in `resolve_teams` still behaves correctly. It would now be true for an empty array, so use `! empty(...)` or keep the nullable value separately.
2. In `resolve_teams`, read the property `(int) $league->championship->num_teams_first_round` instead of calling `num_teams_first_round()`. This matches the rest of the codebase and the test stubs. First confirm that `Championship` has no public `num_teams_first_round()` method; if it does, the alternative is to stub the method in the tests.
3. Re-run the three failing tests and the whole `League_Match_Admin_Controller_Test`, then run the Architecture suite and `composer phpcs -- <file>`.

### Risks
- Changing `$final` from null to an empty array alters the `isset` check. Verify the other tests, including edit mode and the cup single-match tests.
- If a real `num_teams_first_round()` method exists, the property read must still work through `__get`.

# Delivery Steps

### ✓ Step 1: Fix null finals TypeError
Add-mode finals no longer throws a TypeError when the championship returns null finals.

- In `League_Match_Admin_Controller::prepare_finals_matches`, coalesce `get_finals()` to an empty array before calling `prepare_new_final_fixtures`.
- Adjust the `isset($context['final'])` check in `resolve_teams` so its behaviour is unchanged.
- Run `test_get_final_with_add_mode_prepares_blank_fixtures`.

### ✓ Step 2: Fix first-round team count lookup
Seeded first-round fixtures get the correct away team.

- In `resolve_teams`, replace `num_teams_first_round()` with a read of the `num_teams_first_round` property, cast to int, consistent with `Get_League_Championship_Handler` and the test stubs.
- Confirm that `Championship` exposes the property through its magic getter.
- Run the two seeding tests, then the full controller test file, the Architecture suite and `composer phpcs` on the changed file.