---
sessionId: session-261218-164319-zujw
---

# Requirements

### Goal
Deliver audit N-7 (docs/ddd-architecture-audit-2026-12-16.md, P2-1 follow-up): split the three fat ports by consumer use case so each resulting port has ≤ 10 methods, and add the `ports.max_methods` architecture rule.

### Targets
- `Application/League/Ports/League_Query_Service_Interface` (21 methods)
- `Application/Club/Ports/Club_Service_Interface` (20)
- `Application/Ports/Finance_Service_Interface` (17)

### Constraints
- No new methods on existing ports.
- New interfaces go only in the port directories guarded by `Ports_Location_Test`.
- New rule `ports.max_methods` is a ratchet with threshold 10. Its baseline holds the remaining fat ports (e.g. Event 28, League 27, Fixture 24, which X-11 later shrinks).
- No baseline entries are added for the new or split ports.
- Behaviour is unchanged.

### Out of scope
Splitting repository ports (X-11). Business logic changes.

# Technical Design

### Approach
1. For each interface, list its methods and group them by consumer. About 80 files reference the three interfaces. Group by which handlers, presenters, controllers and adapters call which methods.
2. Create narrow interfaces named for the use case, e.g. `League_Standings_Query_Interface`, `Club_Membership_Service_Interface`, `Invoice_Service_Interface`. Each has ≤ 10 methods.
3. The existing concrete service (e.g. `League_Query_Service`) implements all the new interfaces. Bind each interface in the relevant `*_Service_Provider` to the same implementation. Autowiring is by `::class`, with no fallback construction.
4. Change each consumer's constructor type-hint to the narrowest interface it needs.
5. Remove the old fat interface once nothing uses it. If a consumer genuinely needs several groups, inject several narrow ports. Do not keep a composite interface that extends them all, because that would keep the old port's method count.

### Rule `ports.max_methods`
- Append a `Layer_Rule` to `tests/Architecture/Rules/Layer_Rules.php`. It counts the methods of interfaces under the port directories and flags those with more than 10.
- Add a positive and a negative snippet to `tests/Architecture/Support_Test/Layer_Rules_Test.php`.
- Generate the baseline with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture`. It must list only the other remaining fat ports, not the three split ones. Running the regeneration twice must produce no diff.
- Update the rule counts in the guidelines and in the audit doc (mark N-7 as Delivered).

### Risks
- The 80 consumer files make this a large change, so deliver one port per stage.
- Unit tests that mock the old interface need updating to mock the narrow ports.
- Check that the container boots under stubs.

# Testing

- Run `./vendor/bin/phpunit` (all suites) and `npm test`.
- Run `./vendor/bin/phpunit --testsuite Architecture` and confirm that `ports.max_methods` fails on a synthetic 11-method interface.
- Run `composer phpcs -- <touched files>` and `composer phpstan`, without adding baseline entries.
- Update the container and provider tests to resolve each new port.

# Delivery Steps

### ✓ Step 1: Add ports.max_methods ratchet rule
The architecture suite flags any port with more than 10 methods, with a baseline that lists the current fat ports.

- Add the rule to `Layer_Rules.php`.
- Add the positive and negative cases to `Layer_Rules_Test.php`.
- Generate `tests/Architecture/baseline.json` and check the regeneration is idempotent.

### ✓ Step 2: Define and bind the narrow Finance ports
The 17 Finance methods are grouped by consumer into new interfaces of ≤ 10 methods, and the container resolves each.

- Map each method to its callers (handlers, presenters, controllers, adapters).
- Create the new interfaces in `Application/Ports/`.
- Make the concrete finance service implement them and bind each in its `*_Service_Provider`.
- Keep `Finance_Service_Interface` in place for now.

### ✓ Step 3: Retarget Finance consumers and remove the old port
Nothing references `Finance_Service_Interface`, and it is deleted.

- Change constructor type-hints to the narrowest port.
- Update unit tests and mocks.
- Delete the old interface.
- Run PHPUnit, PHPCS on touched files and PHPStan.

### ✓ Step 4: Define and bind the narrow Club ports
The 20 Club methods are grouped by consumer into new interfaces of ≤ 10 methods, and the container resolves each.

- Map each method to its callers.
- Create the new interfaces in `Application/Club/Ports/`.
- Make the concrete club service implement them and bind each in the provider.

### ✓ Step 5: Retarget Club consumers and remove the old port
Nothing references `Club_Service_Interface`, and it is deleted.

- Change constructor type-hints.
- Update tests and mocks.
- Delete the old interface.
- Run PHPUnit, PHPCS and PHPStan.

### ✓ Step 6: Split League_Query_Service_Interface
`League_Query_Service_Interface` is replaced by narrow ports of ≤ 10 methods, with all consumers retargeted.

- Group the 21 methods by consumer.
- Create the new interfaces in `Application/League/Ports/`.
- Make `League_Query_Service` implement them and bind each in the provider.
- Retarget consumers and tests, then delete the old interface.

### ✓ Step 7: Regenerate baseline and close out docs
The baseline holds no split ports, and N-7 is marked delivered.

- Regenerate the baseline twice and confirm no diff.
- Run the full PHPUnit, `npm test`, PHPCS and PHPStan.
- Mark N-7 as delivered in the audit doc and update the rule counts in the guidelines.