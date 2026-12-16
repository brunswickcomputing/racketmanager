---
sessionId: session-261216-132047-1j2j
---

# Requirements

### Overview & Goals
The 9 Dec 2026 audit (`docs/ddd-architecture-audit-2026-12-09.md`) has been largely actioned. Produce a fresh verified review of the current DDD state and a "Now" and "Next" plan, written as a new doc in `docs/`.

### Current state (from the audit's status notes)
- **Closed:** all P0 defects (DEF-1..6). All P1 items (INF-1/2, DEL-4/5, APP-3/5, QA-2/3). P2-2 to P2-8 (ports, `WP_Error`, singleton removal, presenters, folder moves, migrations, async notifications). APP-2 and APP-7 are done.
- **Open:**
  - **APP-1:** god services remain in `Services/`.
  - **APP-4:** about 150 WordPress calls (mostly translation) in the `application.no_wordpress_functions` ratchet baseline, with 154 keys / 697 occurrences.
  - **APP-8:** `return false` / `Throwable` catches, and `WP_Error` in `Tournament_Service`, `Season_Service` and `Auth_Service`.
  - **APP-9:** loose `array` shapes.
  - **Fat ports:** the P2-1 follow-up list (`League_Query_Service_Interface` 21, `Club_Service_Interface` 20, and others).
  - **INF-3:** blanket SQL `phpcs:ignore`.
  - **INF-4, INF-6, INF-8, INF-9.**
  - **DEL-5:** 231 path `require` calls and 166 static calls. **DEL-7:** giant providers. **DEL-8, DEL-9.**
  - **JS-1/2/3.**
  - **QA-1:** no real-database tests.
  - **P3-1..P3-9:** setter-driven entities, aggregate references, `from_object` mapping, events, port split, folders, primitives.

### Scope
- In: re-measure the open findings, reconcile the stale counts (rule counts, baseline sizes), and write a prioritised Now / Next plan.
- Out: any production code changes.

### Deliverable
`docs/ddd-architecture-audit-2026-12-<date>.md`, plus an index update in `docs/architecture.md` and `docs/archive/README.md`. Each item cites a finding id and carries a size, a complexity and an exit criterion (a guardrail rule or a measurable count).

# Proposed Plan

### Now (current sprint) — finish P2 and cheap ratchet wins
1. **Re-baseline:** run `./vendor/bin/phpunit --testsuite Architecture`, `npm test -- tests/js/architecture`, `composer phpstan` and `composer phpcs`. Record the live rule counts and baselines.
2. **Close the APP-8 leftovers:** convert `Tournament_Service::add_tournament`/`update_tournament`/`set_tournament_information` and `Season_Service::create_season` from `WP_Error` to typed exceptions. Add a strict rule once `WP_Error` is at zero in `Services/`.
3. **Shrink the `application.no_wordpress_functions` baseline:** decide on translation. The options are a `Translator_Interface` that keeps the `.pot` extraction working, or a documented permanent allowance for `__()`. Then shrink the non-translation entries.
4. **Split the fat ports** (P2-1 follow-up) by consumer use case, starting with `League_Query_Service_Interface`, `Club_Service_Interface` and `Finance_Service_Interface`.
5. **Finish the APP-10 leftovers:** `Fixture_Result_Manager`, `Results_Checker_Manager` and the withdrawn-team notification move to domain events.
6. **Add the remaining Appendix B rules:** time reads in Domain (DOM-7), `wp_redirect` use (§5), and `Auth_Service` as a WordPress-heavy class inside Application.
7. **Cheap fixes:** DEL-8 (`message.php` iframe), DEL-9 (Bootstrap 4 attributes), INF-9 (Stripe webhook accepts POST only), `Activator::add_option`, `Portal_Page_Router` `wp_safe_redirect`.

### Next (version 11.x to 12.0)
- **P2-1 / APP-1:** dissolve the god services. Order: `Competition_Entry_Service`, `Tournament_Service`, `Competition_Service`, `League_Service`, `Fixture_Result_Manager`, `Finance_Service`. Each becomes per-use-case handlers, with a service-size cap as a new ratchet.
- **INF-3 / INF-4:** adopt `Query_Builder` and `%i`, drop the blanket `phpcs:ignore`, and tighten repository return types.
- **DEL-5 / DEL-7:** replace path `require` with a template renderer, and split the large providers per context.
- **P3 (domain):** P3-1 setters to intention methods (start with `Fixture`, then `Competition`), P3-2 ids instead of aggregate references, P3-3 mapper extraction, P3-4 events, P3-5 read/write port split, P3-6 and P3-7 folders and value objects.
- **P3-9 / QA-1:** add a MySQL service to CI and real-database repository tests.
- **P3-8 / JS:** a REST transport, and replace `innerHTML` with JSON rendering.

### Risks
- Counts in the audit are partly regex-based, so re-measure before committing to sizes.
- Splitting the god services can break behaviour that has no real-database tests, so QA-1 should land early in Next.

# Testing

### Validation Approach
- Documentation only: verify every cited count and path with grep or the architecture suites before it goes in the doc.
- Confirm the PHP Architecture suite, the Jest ratchet and the unit suite are unchanged by the doc edits.

# Delivery Steps

### ✓ Step 1: Re-measure the current architecture state
A verified snapshot of guardrails and open findings exists.

- Run the Architecture suite, the Jest ratchet, PHPStan and PHPCS, and record the results.
- Re-count the open metrics: the `application.no_wordpress_functions` baseline, `set_*` methods in Domain, god service sizes, fat ports, and `WP_Error` / `return false` in `Services/`.
- Mark each audit finding as closed, partly done or open, and flag stale numbers.

### ✓ Step 2: Write the review and Now/Next plan document
A new dated audit doc contains the review and the plan.

- Create `docs/ddd-architecture-audit-2026-12-<date>.md`: status table, Now list (items 2-7 from the plan), Next list (APP-1 dissolution, INF-3/4, DEL-5/7, P3-1..P3-9, QA-1).
- Give each item a finding id, size, complexity, exit criterion and any new guardrail rule.
- Mark the 9 Dec audit as superseded by the new doc.

### ✓ Step 3: Update doc indexes and guidelines references
Docs point to the new audit.

- Update the audit index in `docs/architecture.md` and `docs/archive/README.md`.
- Update the audit reference in `.junie/guidelines.md` if present.
- Confirm no tests or production code were changed.