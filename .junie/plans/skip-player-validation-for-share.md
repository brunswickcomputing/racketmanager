---
sessionId: session-261222-200518-1chz
---

# Requirements

### Overview
When a team match status is 'share' (Not played), saving a result returns 'Player not selected' for every player. Players must not be required for shared matches (behaviour per branch 9.7.0).

### Functional Requirements
- Follow 9.7.0 (`include/class-match.php` ~L3128): player validation runs only when the status is not share, not withdrawn and not cancelled.
- Share, withdrawn and cancelled: no player errors, no player selection needed.
- Walkover (`walkover_player1|2`): dummy players are applied first (winner gets walkover dummies if empty, loser gets no-player dummies), so no 'Player not selected' is returned.
- Any other status where 9.7.0 did not require players behaves the same way.
- Normal played results still require players.

# Technical Design

### Current Implementation
- `Services/Validator/Player_Validation_Service.php`: `apply_dummy_players()` maps 'share' to `apply_share_dummy_players()`, which sets roster IDs from `$dummy_players['home'|'away']['share'][gender]`, defaulting to 0 when missing.
- `validate_players_involved()` -> `validate_team_players()` adds `Player_Selection_Result::REASON_NOT_SELECTED` when `Player_Selection_Policy::is_valid_player_ref()` fails or the registration is not found.
- Likely cause: dummy share players missing (ID 0), or validation run on the raw request before dummies are applied.
- Callers: `Services/Validator/Fixture_Result_Validator.php`, `Services/Result/Rubber_Result_Manager.php`, `Services/Fixture/Fixture_Result_Manager.php`.

### Proposed Changes
1. Port the 9.7.0 rule: add a predicate (e.g. `Player_Validation_Service::requires_players( string $status ): bool`, false for share, withdrawn and cancelled) and use it in `Rubber_Result_Manager::handle_rubber_update` and the fixture/rubber loops in `Fixture_Result_Validator` / `Fixture_Result_Manager` before `validate_players_involved`.
2. Make sure `apply_dummy_players` runs before validation in every caller so walkover dummies are used. In `Rubber_Result_Manager` the dummy-applied `$players` is currently discarded and `$request->players` is validated; validate `$players` instead.
3. Make `apply_share_dummy_players` and `apply_walkover_dummy_players` robust: a missing dummy must not produce 'Player not selected' for share or walkover.
4. Check withdrawn / cancelled handling against 9.7.0 in the same callers.
4. Keep the domain free of WordPress calls and follow the Architecture suite rules.

### Risks
- Normal played results must still validate players.
- Dummy players missing in the DB: skip validation for walkover rather than error.
- Rubber-level 'share' status (`Rubber::is_shared`) must also skip.

# Testing

- Unit tests in `tests/Unit` for `Player_Validation_Service` / `Fixture_Result_Validator`: share status with empty players gives no errors; normal and walkover statuses still error on missing players.
- Also cover withdrawn, cancelled and walkover (with and without dummies): no player errors.
- Run `./vendor/bin/phpunit` and `composer phpcs -- <files>`.

# Delivery Steps

### ✓ Step 1: Align with 9.7.0 and skip player validation for share
Shared matches no longer produce 'Player not selected'.

- Add the `requires_players` predicate mirroring 9.7.0.
- Skip `validate_players_involved` for share, withdrawn and cancelled in `Fixture_Result_Validator` and the rubber result path.
- Apply dummies before validation so walkovers pass.
- Harden share and walkover dummy handling for missing dummies.

### ✓ Step 2: Add unit tests and run quality checks
Behaviour is covered by tests and the code is clean.

- Add tests for share, withdrawn, cancelled and walkover (no errors) and for normal played results (errors retained).
- Run PHPUnit, the Architecture suite and PHPCS on the touched files.