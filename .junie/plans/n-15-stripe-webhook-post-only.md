---
sessionId: session-261218-222748-1vn3
---

# Requirements

### Overview & Goals
Audit item N-15 / INF-9: the Stripe webhook route (`Rest_Resources.php:313`) accepts GET and POST. Restrict it to POST (`WP_REST_Server::CREATABLE`).

### Scope
- In: change the route `methods`; add a unit test; mark INF-9 and N-15 delivered in `docs/ddd-architecture-audit-2026-12-16.md`.
- Out: the other routes, the webhook handler logic, and N-16.

### Functional Requirements
- The registered args for route `stripe` have `methods === WP_REST_Server::CREATABLE`.
- WordPress returns 404 `rest_no_route` for a GET. It never returns 405.

# Technical Design

### Current Implementation
`Rest_Resources::register_routes()` registers `/stripe` with `'methods' => array( CREATABLE, READABLE )` and callback `stripe_event`. `tests/Unit/Rest/Rest_Routes_Test.php` already exercises `register_rest_route` through stubs in `tests/wp-stubs.php`.

### Proposed Changes
- Line 313 becomes `'methods' => WP_REST_Server::CREATABLE,`.
- Extend `Rest_Routes_Test` with a case that captures the `stripe` registration and asserts `methods === WP_REST_Server::CREATABLE`.
- Update the audit doc: set INF-9 to Delivered and N-15 to Delivered, matching the format of N-13 and N-14.

### Risks
- Stripe sends webhooks as POST, so there is no impact. The route has no other consumers that use GET.

# Testing

- Run `./vendor/bin/phpunit tests/Unit/Rest/Rest_Routes_Test.php`, then the Unit and Architecture suites.
- Run `composer phpcs -- src/php/Infrastructure/Wordpress/Rest/Rest_Resources.php tests/Unit/Rest/Rest_Routes_Test.php`.

# Delivery Steps

### ✓ Step 1: Restrict Stripe route to POST with unit test
The Stripe webhook route accepts only POST, and a unit test enforces this.

- Change `methods` at `Rest_Resources.php:313` to `WP_REST_Server::CREATABLE`.
- Add a test in `tests/Unit/Rest/Rest_Routes_Test.php` that asserts the registered `stripe` route args.
- Run PHPUnit and PHPCS on the touched files.

### ✓ Step 2: Update audit document
The audit marks N-15 and INF-9 as delivered.

- Edit `docs/ddd-architecture-audit-2026-12-16.md`: set INF-9 to Delivered on line 79 and N-15 to Delivered on line 117.
- Match the wording style of the N-13 and N-14 entries.
- Run the Architecture suite to confirm it is still green.