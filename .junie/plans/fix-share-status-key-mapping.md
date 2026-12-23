---
sessionId: session-261223-100431-mxlz
---

# Requirements

### Overview & Goals
Replace the mix of DB integer, form text and localised label for match/rubber status with one typed model, `Fixture_Result_Status` (status enum + optional side). Text is translated only at the request/response boundary. This removes the "convert if numeric" patches and the 3-vs-share and 0-vs-3 bugs.

### Scope
- In: value object, inbound parsing, entity persistence method, validators/policies, presenters/read models, guard rule, tests.
- Out: DB schema change, JS/form value changes (`share`, `walkover_player1`... stay), UI redesign.

### Functional Requirements
- Saving share/walkover/retired/abandoned/cancelled for a team match or rubber stores the correct code (share = 3) and side in `custom`.
- Reload shows the same form value; no player or score warnings for shared.
- Legacy rows (status 3 without `custom['share']`; walkover/retired without side) still load.

# Technical Design

### Current Implementation
- `Fixture_Status` already has `from_form_value()` / `to_form_value()`.
- Patches that convert numeric to text exist in `Score_Validation_Service::validate`, `Fixture_Result_Validator::handle_match_status_awards`, `Player_Validation_Service::apply_dummy_players`, `Rubber_Result_Manager::handle_rubber_update`, `Player_Selection_Policy::requires_players`, `Fixture_Presenter::resolve_detail_match_status`.
- `Fixture_Result_Manager` and `Rubber_Result_Manager` each set status and `custom` flags separately.

### Key Decisions
- New `Domain/Fixture/Fixture_Result_Status` (readonly): `Fixture_Status $status`, `?string $side` ('home'|'away'). Methods: `from_form_value(?string)`, `from_stored(int, array $custom)`, `to_form_value()`, `is_shared()`, etc.
- The stored code is the source of truth; `custom` keeps only the walkover/retired side. `custom['share']` is still written for compatibility, never required on read.
- Boundary parsers accept either text or numeric code.

### Proposed Changes
1. Add the value object and unit tests.
2. Add `apply_result_status( Fixture_Result_Status )` to `Fixture` and `Rubber` (sets code and writes/clears `share`, `walkover`, `retired`).
3. Request parsers/DTOs (`Team_Result_Update_Request`, `Rubber_Update_Request`) carry `Fixture_Result_Status`; managers call `apply_result_status`.
4. Convert `Player_Selection_Policy`, `Player_Validation_Service`, `Score_Validation_Service`, `Set_Score_Validator`, `Fixture_Result_Validator`, `Rubber_Result_Manager`, `Fixture_Result_Manager` to `match` on the typed status; delete the numeric-conversion patches.
5. Presenters/read models/AJAX responses build status via `from_stored()` and output `to_form_value()` only.
6. Add an Architecture rule forbidding `'share'` / `'walkover_player` literals outside the value object (strict if zero, else ratchet without new baseline entries).

### Risks
- Many call sites and tests assume strings; convert incrementally, keeping suites green each step.
- Legacy walkover/retired rows with no side: default to a defined side and document it.

# Testing

### Key Scenarios
- Round trip for every form value; `from_stored` with and without `custom`.
- Team and rubber save with share stores 3; reload yields `share` with no warnings.
- Walkover/retired sides persist and reload.

### Edge Cases
Numeric input from the browser, empty/unknown status (complete), legacy rows.

Run PHPUnit (Unit, Architecture), PHPCS on touched files, PHPStan.

# Delivery Steps

### ✓ Step 1: Add Fixture_Result_Status value object
A tested typed status model exists.

- Create `Domain/Fixture/Fixture_Result_Status.php` with `from_form_value`, `from_stored`, `to_form_value`.
- Unit tests for round trips and legacy rows.

### ✓ Step 2: Add entity method and switch inbound parsing
Both managers persist status via one method fed by typed requests.

- Add `apply_result_status()` to `Fixture` and `Rubber`.
- Update request parsers/DTOs and `Fixture_Result_Manager` / `Rubber_Result_Manager` saves.
- Tests for share/walkover/retired saves.

### ✓ Step 3: Convert validators and policies to the typed status
No string status comparisons remain in core logic.

- Update `Player_Selection_Policy`, `Player_Validation_Service`, `Score_Validation_Service`, `Set_Score_Validator`, `Fixture_Result_Validator`.
- Remove the numeric-conversion patches; update tests.

### ✓ Step 4: Switch outbound presentation and add guard rule
Reload shows the right value and regressions are blocked.

- Use `from_stored()` / `to_form_value()` in `Fixture_Presenter`, read models and AJAX adapter.
- Add the Architecture rule and its test snippets.
- Run PHPUnit, PHPCS, PHPStan.