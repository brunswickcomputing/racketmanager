---
sessionId: session-261224-093754-5wrp
---

# Analysis

### Which is correct
`reset_fixture_result` is correct. It is the name the backend uses end to end:
- AJAX action registered in `Component_Coordinator` (`reset_fixture_result`).
- `Fixture_Ajax_Controller::reset_fixture_result` and `Fixture_Ajax_Adapter::reset_fixture_result`. The adapter's `switch` on the option (~line 311) only handles `reset_fixture_result`.
- `templates/match/match-option-modal.php` renders the modal only for `'reset_fixture_result' === $option`.
- `reset-match-result.js` posts `racketmanager_reset_fixture_result`.
- The project is moving from "match" to "fixture" naming (see `docs/archive/ajax-to-DDD.md`).

`reset_match_result` is a stale name. It appears as the `data-match-option` value in:
- `templates/match/match-header.php:119`
- `templates/match-tournament.php:152`

Those menu links open the modal with an option the adapter and modal don't recognise, so the **Reset result menu item is broken** there. Only `templates/match/fragments/header.php` uses the correct value.

### Related, lower priority
`allow_reset_match_result` (`Fixture_Header_Read_Model`, `Fixture_Presenter`, `Tournament_Presenter`, templates, tests) is a view-model flag, not the action name. Renaming it to `allow_reset_fixture_result` is optional and can be a separate follow-up.

# Testing

- Run `./vendor/bin/phpunit --testsuite Unit` (especially the `Match_Detail_And_Tournament_Templates_Test`) and `npm test`.
- Run `grep` for `data-match-option="reset_match_result"`; it should return nothing.
- Add or adjust a template test asserting the menu link uses `reset_fixture_result`.

# Delivery Steps

###   Step 1: Fix stale action name in templates
Both menu links use `reset_fixture_result`.

- Change `data-match-option` to `reset_fixture_result` in `templates/match/match-header.php` and `templates/match-tournament.php`.
- Update the related assertions in `tests/Unit/Templates/Match_Detail_And_Tournament_Templates_Test.php`.

###   Step 2: Optionally rename the view-model flag
The flag `allow_reset_match_result` is renamed to `allow_reset_fixture_result` everywhere (only if wanted).

- Update `Fixture_Header_Read_Model`, `Fixture_Presenter`, `Tournament_Presenter`, the three templates and the tests.
- Run the Unit and Architecture suites, then PHPCS on the touched files.