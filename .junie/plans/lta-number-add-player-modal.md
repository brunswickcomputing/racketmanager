---
sessionId: session-270101-134116-4fj3
---

# Proposal

## Requirements
### Goal
When the add-player modal finds a player that already exists on the system (local LTA number lookup hit), submitting must not create a new player, but changed details must update the existing player record. The club player entry is then created (existing approval/pending rules apply).

### Acceptance
- A local lookup hit returns the player's id; the modal keeps it in a hidden `playerId` field sent on submit.
- With `playerId` sent, the backend verifies the player exists, validates the details, skips `add_player`, updates the record via `Player_Service::update_player` (a 'No changes to update' result is success), then runs the existing club-registration logic.
- A remote (LTA) hit or a manual entry sends no `playerId`, so the current create-player path is unchanged.
- 'Search again' and modal reset clear `playerId`.

## Technical Design
### Current
- `Club_Ajax_Adapter::club_player_lookup` returns firstname, surname, gender and year of birth for a local hit, but no id.
- `Club_Ajax_Adapter::club_player_request` calls `Registration_Service::register_player_to_club`, which always runs `player_service->validate_player()` (name, gender, email, BTM rules) and only skips `add_player` if the validator resolved an id (`playerId` or a name match).

### Changes
- `club_player_lookup`: add `player_id` to the local-hit response. It is only returned after the club-authorisation and already-registered checks.
- `templates/club/players.php` and `club-player-request.js`: add a hidden `playerId` input in `#playerRequestFrm`. Set it from `player_id` on a local hit; clear it on remote hit, Search again and modal reset.
- `Registration_Service::register_player_to_club`: if the request has a positive `playerId`, load it with `player_repository->find()`, throw `Player_Not_Found_Exception` if missing, validate the details, skip `add_player`, and call `Player_Service::update_player( $id, $validated )` (ignore only 'No changes to update'). Otherwise keep the existing flow. The existing `find_by_club_and_player` duplicate check, status, email and event code is shared by both paths.
- `Club_Ajax_Adapter::club_player_request`: also catch `Player_Not_Found_Exception` and return the standard registration error (currently uncaught).
- Security: `playerId` is `absint`'d and the endpoint already checks the nonce; add a club-level `can_user_update_players` check in `club_player_request` if not already present, since the id now bypasses validation.

### Risks
- A tampered `playerId` registers an arbitrary player to a club the user manages; acceptable because the user could already look up any LTA number, but the club authorisation check must apply.
- Lookup returns no email/contact, so update overwrites stored values with submitted ones; the validator must reject empty email and accept the player's own email/BTM.

### Tests
- PHPUnit: `Registration_Service` with `playerId` (no validate/add called, registers, not found, already registered); `Club_Ajax_Adapter_Test` lookup returns `player_id`, request catches not found.
- Jest: hidden field set on local hit, cleared on remote hit/reset/Search again and submitted with the form.

# Delivery Steps

### ✓ Step 1: Return and carry the existing player id
A local lookup hit puts the player id into the submitted form.

- Add `player_id` to the local-hit response in `Club_Ajax_Adapter::club_player_lookup`.
- Add the hidden `playerId` input in `templates/club/players.php`.
- Set and clear it in `club-player-request.js` (local hit, remote hit, Search again, reset).
- Add Jest and adapter/template tests.

### ✓ Step 2: Register existing players, updating their changed details
Submitting with a `playerId` updates the existing player's changed details, then creates the club player entry.

- Branch in `Registration_Service::register_player_to_club` to skip `add_player` when `playerId` is present; validate the details and call `Player_Service::update_player`, ignoring only the 'No changes to update' `Player_Not_Updated_Exception`.
- Check `Player_Details_Validator` accepts the player's own email/BTM without duplicate errors, and that a player already in the club is rejected before any update.
- Catch `Player_Not_Found_Exception` and ensure the club authorisation check in `Club_Ajax_Adapter::club_player_request`.
- Add PHPUnit tests; run Jest, PHPCS on touched files, the Architecture suite and `build:prod`/`build`.