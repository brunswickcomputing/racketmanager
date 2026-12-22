---
sessionId: session-261221-202204-myod
---

# Requirements

### Overview & Goals
Using `docs/user-needs-9.7.md`, bring the 9.7.14 needs and the 'Unreleased on 9.7.0 (after v9.7.14)' needs onto main, following the DDD layering rules. The 2026-12-19 re-run explicitly excluded these items.

### In scope
- 9.7.14: admin change of tournament entry before withdrawal close (incl. doubles partner swap); refuse team swap once fixtures played; robust Stripe checkout JS.
- Unreleased: partner notified on removal plus fee reconciliation; invoice cancellation with notification; invoice status change with reason (audit).

### Out of scope
- Needs up to 9.7.13 (already re-run). Porting legacy `include/` code verbatim.

### Acceptance
Each need is implemented or confirmed by named tests, and its checkbox in the doc is updated with the test names.

# Technical Design

### Current Implementation (investigated)
- Present on main: `Tournament_Partner_Removed_Event`, `Tournament_Partner_Removed_Listener`, `Send_Tournament_Partner_Removed_Email_Handler`, `Payment_Gateway_Interface` (intent cancel), `Invoice_Status::CANCELLED`, `Invoice::is_cancelled()`, `Finance_Service`.
- Not found in `src/php`: `swap_team`, `swap_doubles_partner`, `has_played_fixtures`, `apply_invoice_status`, `send_cancellation`, `has_cancelled_invoice`, `reconcile_partner_financials`.
- Stripe JS lives under `src/js`; needs a check against `stripe-checkout.js` (`getStripe`, `initialize`, `createPaymentBlock`).

### Proposed Changes
1. **Domain**: add to `Domain/Finance/Invoice` intention-revealing `cancel(reason)` and a guarded status transition (no generic setter), with a reason field. Add a rule that a league team swap is allowed only if no fixtures are played (domain policy using a fixtures port query).
2. **Application**: handlers for Change_Tournament_Entry (admin, before withdrawal close, incl. partner swap), Swap_League_Team, Cancel_Invoice and Set_Invoice_Status (with reason). Cancel_Invoice also cancels the in-flight payment intent through `Payment_Gateway_Interface`, raises an event and a listener sends the cancellation email (follow the `Tournament_Partner_Removed_*` pattern). Partner-removal handling reconciles the partner's invoice (do not charge for a cancelled partner invoice) and reuses the existing partner-removed event.
3. **Infrastructure/Admin**: admin controller actions routed via the Action Dispatcher with PRG and `$vm` (finances invoice/invoices screens, tournament entry screen). Nonce and capability checks in the adapter. Request parsing in `Infrastructure/Wordpress/Request/`. Add an email template for cancellation.
4. **JS**: review/rewrite the Stripe checkout module as ESM (`getStripe`, `initialize`, `createPaymentBlock`), using `data-action`, no jQuery/window globals, no innerHTML from server HTML.
5. Bind new ports in the relevant `*_Service_Provider`. No new baseline entries; keep ports to 10 methods or fewer.

### Risks
- Money flows: refund/intent cancellation races (`succeeded`/`processing`); handle via the gateway's returned status.
- Partner swap affecting invoices and fixtures; wrap multi-aggregate writes in a transaction.
- Architecture ratchet suite, PHPStan and PHPCS must stay clean.

# Testing

### Approach
TDD with PHPUnit unit tests per handler, domain policy and listener (names recorded in the doc checklist), plus the Jest test for the Stripe module.

### Key Scenarios
- Admin changes an entry before withdrawal close: allowed; after close: rejected.
- Team swap refused when any fixture played; allowed otherwise.
- Invoice cancel with reason: status, reason, intent cancel and email; cancelling an already-paid invoice is rejected.
- Partner removal: partner notified and not charged.
- Stripe: init failure shows an error, success mounts the payment block.

### Commands
`./vendor/bin/phpunit`, `--testsuite Architecture`, `composer phpstan`, `composer phpcs -- <files>`, `npm test`, `npm run lint`.

# Delivery Steps

### ✓ Step 1: Verify gaps and mark already-met needs
The 9.7.14 and unreleased needs are classified as met or missing, with evidence.

- Check each need against the main code (partner removal, invoice cancelled status, tournament entry change, Stripe JS).
- Update `docs/user-needs-9.7.md` with a re-run section and tick the items already met, citing tests.
- Add tests for any item found met but untested.

### ✓ Step 2: Implement team swap and admin entry change (9.7.14)
Admins can change an entry before withdrawal close, and a team swap is refused once fixtures have been played.

- Add a domain policy for the played-fixtures rule.
- Add Application handlers for the entry change and the doubles partner swap.
- Add the admin controller action, dispatcher and `$vm` view changes.
- Add unit tests.

### ✓ Step 3: Implement invoice cancellation and status-with-reason
Finance admins can cancel an invoice or change its status with a reason, and the cancelled-entry user is emailed.

- Add guarded `Invoice` domain methods and a reason field (with DB upgrade step if needed).
- Add Cancel_Invoice and Set_Invoice_Status handlers.
- Add the cancel-intent call through `Payment_Gateway_Interface`.
- Add event, listener, email template and handler.
- Update the admin finance invoice screens.
- Add unit tests.

### ✓ Step 4: Reconcile partner fees and harden Stripe checkout
A removed partner is notified and not wrongly charged, and the Stripe checkout is robust.

- Add partner fee reconciliation to the removal flow, reusing `Tournament_Partner_Removed_Event`.
- Rework the Stripe checkout ESM module and payment templates.
- Add PHPUnit and Jest tests.
- Run the full PHPUnit, Architecture, PHPStan, PHPCS and ESLint checks.
- Tick the checklist items in the doc.