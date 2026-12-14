---
sessionId: session-261214-203010-esje
---

# Requirements

### Overview & Goals
Audit P2-6 / INF-7: remove misplaced top-level folders in `src/php/` by folding `Rest/`, `Cli/` and `Sports/` into `Infrastructure/`, and move the 48 context-less classes in `Exceptions/` into their bounded contexts.

### Scope
- In: `Rest/` (Export_Controller, Rest_Resources, Rest_Routes) into `Infrastructure/Wordpress/Rest/`; `Cli/` (2 commands) into `Infrastructure/Wordpress/Cli/`; `Sports/tennis.php` into `Infrastructure/` (Sport definitions); `Exceptions/*` into `Domain/<Context>/Exceptions/` (or `Application/<Context>/Exceptions/` / `Infrastructure/...` where they are infrastructure-specific e.g. Stripe_API_Exception, Template_Not_Found_Exception); empty `sql/` removal; audit doc update.
- `Public/` is already gone; `Public_Api.php` stays (external surface).
- Out: behaviour changes, P2-7.

### Functional Requirements
- No behaviour change; plugin boots, REST routes, WP-CLI commands and sport lookup work.
- Architecture suite stays green with no new baseline entries (Domain must not import outer layers, so exceptions used by Domain live in Domain).
- Audit doc marks P2-6 and INF-7 done.

# Technical Design

### Current Implementation
- `src/php/Rest/*` namespace `Racketmanager\Rest`; `Cli/*` namespace `Racketmanager\Cli`; `Sports/tennis.php` namespace `Racketmanager\Sports`, referenced from `Application/Common/Sport_Lookup.php`, `Plugin_Bootstrap.php`, `Plugin_Bootstrap_Test`, `League_Purity_Test`.
- `Exceptions/` holds 48 classes, imported in ~442 files across src, tests, templates.
- PSR-4 maps `Racketmanager\` to `src/php/`, so namespace must mirror path.

### Key Decisions
- Use IDE rename/move refactoring (or scripted `git mv` plus namespace/`use` rewrite) so references update in src, tests, templates and `racketmanager.php`.
- Exception placement by owner: Club_*/Team_*/Player_*/Fixture_*/Competition_*/League_*/Season_*/Tournament_*/Event_* to matching `Domain/<Context>/Exceptions/`; Invoice_*/Charge_* to `Domain/Finance/Exceptions/`; generic (Plugin_Exception, Invalid_Argument_Exception, Database_Operation_Exception, Interface_Exception) to `Domain/Shared/Exceptions/`; Stripe_API_Exception, WTN_Error_Exception, LTA_* , Template_*_Missing, Repository/Service_Missing, Invalid_Factory to `Infrastructure/...` or `Application/...` after checking importers so no layer rule breaks.

### File Structure
- `Infrastructure/Wordpress/Rest/{Export_Controller,Rest_Resources,Rest_Routes}.php`
- `Infrastructure/Wordpress/Cli/{Export_Command,Migrate_Serialized_Data_Command}.php`
- `Infrastructure/Sports/tennis.php` (namespace `Racketmanager\Infrastructure\Sports`)
- `Domain/<Context>/Exceptions/*.php`; `Exceptions/` and `sql/` removed.

### Risks
- Mass namespace change: string class names, `::class` in providers, `catch` lists, `.pot`/docs paths, phpstan baseline and `tests/Architecture/baseline.json` keys (path-based) need regeneration only for pure renames via `RM_ARCH_UPDATE_BASELINE=1`.
- Domain importing Application/Infrastructure exceptions would break `domain.no_outer_layer_imports`; place accordingly.
- Non-autoloaded `tennis.php` may be `require`d by path; update the path.

# Testing

- `./vendor/bin/phpunit` (all suites incl. Architecture), `npm test`, `composer phpstan`, `composer phpcs -- <moved files>`.
- Verify `grep` finds no `Racketmanager\Exceptions`, `Racketmanager\Rest\`, `Racketmanager\Cli\`, `Racketmanager\Sports\` remaining.
- Baseline regeneration run twice yields no diff.

# Delivery Steps

### ✓ Step 1: Move Rest into Infrastructure
`Rest/` no longer exists at the top level of `src/php/`.

- Move `Export_Controller`, `Rest_Resources`, `Rest_Routes` to `Infrastructure/Wordpress/Rest/`.
- Update namespaces, imports, providers, `Plugin_Bootstrap` and tests.
- Run PHPUnit and phpcs on moved files.

### ✓ Step 2: Move Cli into Infrastructure
`Cli/` no longer exists at the top level of `src/php/`.

- Move `Export_Command` and `Migrate_Serialized_Data_Command` to `Infrastructure/Wordpress/Cli/`.
- Update namespaces, WP-CLI registration, imports and tests.
- Run PHPUnit and phpcs on moved files.

### ✓ Step 3: Move Sports into Infrastructure
`Sports/` no longer exists at the top level of `src/php/`.

- Move `tennis.php` to `Infrastructure/Sports/` (namespace `Racketmanager\Infrastructure\Sports`).
- Update `Sport_Lookup`, `Plugin_Bootstrap`, `Plugin_Bootstrap_Test`, `League_Purity_Test` and any path `require`.
- Run PHPUnit and phpcs on moved files.

### ✓ Step 4: Relocate Exceptions into their contexts
The `Exceptions/` folder is gone and every exception lives in its owning context.

- Classify the 48 classes per importer layer (Domain/Shared, Domain/<Context>, Application, Infrastructure).
- Move with namespace and `use` rewriting across src, tests and templates.
- Fix `catch` blocks and `::class` string references; run Architecture suite and phpstan.

### ✓ Step 5: Update guardrails and audit document
Docs and baselines reflect the new layout.

- Regenerate baselines only for path renames (`RM_ARCH_UPDATE_BASELINE=1`), twice to confirm no diff.
- Mark P2-6 and INF-7 done in `docs/ddd-architecture-audit-2026-12-09.md`; remove empty `sql/`.
- Run full phpunit, jest, phpstan, phpcs.