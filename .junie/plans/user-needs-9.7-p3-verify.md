---
sessionId: session-261221-163916-5z5e
---

# Requirements

### Overview & Goals
Close the four P3 (verify) items in `docs/user-needs-9.7.md` (re-run section, items 9-12). Each is verified against main with code and tests; real gaps are fixed with tests, and the doc is updated with `[x]` or a recorded gap.

### Scope
In scope:
- 9: Carousel defaults to the current date period (9.7.1). Code is `src/js/features/widgets/widget-carousel.js`, which is a native slider. Check that the initial slide index is the current date period, and where the widget's server-rendered items come from.
- 10: Match day below 5 treated as weekday, numeric captain IDs, empty telephone allowed on admin-completed entries, empty currency code in locale. Locale code is `Infrastructure/Wordpress/Locale/Locale_Adapter`, `Application/Ports/Locale_Currency_Interface` and `Presentation/Formatters/Currency_Formatter`.
- 11: Singles WTN as default in `Domain/Player/Player.php`, plate entry after a round-one walkover, previous-round check, null original PO in the championship.
- 12: `contact_teams` pending-entry filter. Check `Tournament_Contact_Action_Dispatcher` and `Admin_Notification_Sender_Interface`.

Out of scope: 9.7.14 and Unreleased needs; P1 and P2 items.

### Acceptance
- Each item is either confirmed by a named passing test or fixed with a new test.
- No architecture baseline entries are added; PHPCS and PHPStan are clean on touched files.

# Technical Design

### Approach
Verification-first: read the code, write a characterisation test (PHPUnit in `tests/Unit`, Jest in `tests/js` for the carousel) for each need, and fix only where the test fails. Follow the DDD rules: fixes go in Domain or Application, with no WordPress calls in those layers.

### Per item
- Carousel: Jest test for `initializeWidgetCarousel` starting on the current-period item. If the markup lacks a current-period marker, have the widget renderer emit `data-current` and have the JS select it.
- Weekday rule: find the match day to weekday mapping in `Domain` or Competition scheduling and add a test for days 1-4. Captain IDs: check the typed int handling in the club and team input validator and DTO. Empty telephone: check `Tournament_Entry_Input_Validator` for admin entries. Currency: `Locale_Adapter` with an empty currency code must fall back to a default, which needs a test.
- WTN, plate and PO: test `Player` default WTN type is singles. Test the championship plate-eligibility policy for round-one walkover and previous-round check. Test null original PO handling in the draw and bye code.
- `contact_teams`: confirm the dispatcher filters active and pending entries and add a test.

### Risks
- Some legacy behaviour may be intentionally changed on main. Record these in the doc as 'not a gap' with a reason.

# Testing

- Run `./vendor/bin/phpunit` for affected tests, then the Architecture suite.
- Run `npm test` for the carousel and the Jest architecture rules.
- Run `composer phpcs -- <files>` and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Verify carousel and widget current-period default
Carousel behaviour is confirmed or fixed with a test.

- Read `widget-carousel.js` and its server markup.
- Add a Jest test that the initial slide is the current date period.
- Fix the renderer or JS if the test fails.

### ✓ Step 2: Verify and fix input-handling items (match day, captain IDs, telephone, currency)
The four item-10 needs are each covered by a passing test.

- Locate each rule in Domain, Application or Infrastructure.
- Add PHPUnit tests, including the empty currency code in `Locale_Adapter` and `Currency_Formatter`.
- Fix gaps in the proper layer without adding baseline entries.

### ✓ Step 3: Verify and fix player and championship items (WTN, plate, previous round, null PO)
The item-11 needs are each covered by a passing test.

- Test the `Player` singles WTN default.
- Test championship plate entry after a round-one walkover, the previous-round check and null original PO handling.
- Fix gaps in Domain or Application.

### ✓ Step 4: Verify contact_teams pending filter and update docs
The item-12 need is confirmed, and `docs/user-needs-9.7.md` is updated.

- Check the pending-entry filter in the Tournament contact flow and add a test.
- Mark items 9-12 as done or record the remaining gaps in the doc.
- Run phpunit, jest, phpcs and phpstan.