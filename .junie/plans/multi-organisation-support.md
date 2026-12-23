---
sessionId: session-261222-105113-14uy
---

# Requirements

### Overview & Goals
The plugin assumes one association (Leigh and Westcliff LTA). Goal: host several organisations (associations) in one WordPress install. Each organisation has its own data, settings, admins and front-end look and feel. This is a plan only; nothing is implemented now.

### Scope
**In scope**
- An Organisation aggregate and row-level tenancy across all plugin tables.
- Resolving the current organisation on each request.
- Per-organisation options and capabilities.
- Per-organisation theming (CSS variables, logo, templates).
- Data migration of existing data into a default organisation.

**Out of scope**
- WordPress Multisite, which is a different model.
- Cross-organisation reporting.
- Player or user sharing between organisations. Whether to allow it is a decision for the user.

### Functional Requirements
- All queries, ratings, fixtures, invoices, emails and exports are scoped to one organisation.
- An organisation is identified by a URL prefix, a subdomain or a page-tree root.
- Branding is configurable per organisation: colours, logo, fonts, email header, name and contact details.
- Admins manage only their own organisation. Super-admins manage all of them.
- Existing data continues to work unchanged as the default organisation.

# Technical Design

### Current Implementation
- About 23 plugin tables (`racketmanager_clubs`, `_competitions`, `_events`, `_teams`, `_matches`, `_tournaments`, `_invoices`, `_messages` and others) are created in `Activator` and `Infrastructure/Migration`. None has an organisation key.
- Settings are global: the single serialized `racketmanager` option (sections `billing`, `keys`, `rosters`, `display`, `colors`, `checks`, `championship`, per-type sections such as `league`/`cup`/`tournament`, plus `version`/`dbversion`), `blogname` and `admin_email` are read through `Option_Service`, `Option_Gateway_Interface` and `Settings_Service_Interface`.
- The front end is one stylesheet (`css/style.css` built to `dist/css/`), plus `templates/` and `Infrastructure/Wordpress/{Rewrite,Rewrites,Routing,Shortcodes,Templates,Assets,Mail,Notifications}`.
- Repositories live in `src/php/Repositories` and are injected with `wpdb`. Services are autowired by `Simple_Container`.

### Key Decisions
1. **Tenancy is row-level, not multisite.** Add an `organisation_id` column to the root aggregates and scope everything under them by parent id.
   - Add it to competitions (the organisation root), seasons and messages.
   - **Clubs are universal (no `organisation_id`).** A new `racketmanager_organisation_clubs` join table (organisation_id, club_id, status, joined date) makes a club a member of one or more organisations. Club lists for an organisation join through it; club names stay globally unique.
   - **Tournaments and charges are already scoped via their competition.** They get no new column; repositories join through `competition_id` to the competition's `organisation_id`.
   - Events, leagues, teams, matches and invoices inherit scope through their competition. Denormalise only where queries need it.
   - Teams and club roles stay tied to the universal club; competition entry scopes them to an organisation.
   - Players and WordPress users stay global.
   - Rationale: it fits the single-install requirement and the existing repository ports.
2. **Organisation context is a port.** Add `Domain/Organisation/Ports/Organisation_Context_Interface`, with a `Wordpress` implementation under `Infrastructure/Wordpress/Organisation/`.
   - The implementation resolves the organisation from the request and caches it for the request.
   - Repositories, Application handlers and the theme layer get the id through constructor injection. No globals and no `RacketManager::get_instance()`.
   - This keeps the Application and Domain layers WordPress-free, as the architecture rules require.
3. **Enforcement lives in repositories.** Every repository query goes through `Repositories\Support\Query_Builder`, which adds `organisation_id = %d`.
   - Writes stamp the id.
   - A new Architecture rule flags repository SQL that touches a scoped table without the scope clause. It starts as a ratchet with a baseline, then becomes strict.
4. **Settings are stored at organisation level, except system settings.** Organisation settings live in one `settings_json` column on the organisation record (decided: a single JSON column rather than one column per setting, because the sections are nested, vary by competition type, change often and are only read as a whole per organisation; nothing needs to be queried or indexed by an individual setting). Only the settings adapters read and write the JSON; they map it to typed value objects, apply defaults, and the JSON carries a `schema_version`. Columns stay for fields that are queried, joined or constrained: `slug`, `name`, `domain`, `status`. Billing secrets may be kept out of the shared JSON if they need separate access control or encryption (for example a dedicated `billing_json` column or an autoload-off option `racketmanager_org_{id}_billing`). Access goes through narrow typed settings ports that use `Organisation_Context_Interface`, not through the generic `get_options()` array.
   - **Organisation level:**
     - `billing` (`billingCurrency` and the Stripe credentials). Each organisation has its own Stripe account and currency, so the payment gateway, `Finance_Service`, invoices and the Stripe webhook resolve billing settings by organisation. The webhook must identify the organisation (for example, an organisation id or slug in the endpoint URL) before it verifies the signature.
     - `rosters` (LTA number required, who may update a roster, age limits).
     - `display` and `colors`.
     - `checks`, `championship` and the per-competition-type sections (`resultConfirmationEmail`, `resultTimeout`, and the rest).
     - Organisation name, contact email and the email header, replacing `blogname` and `admin_email` for organisation-scoped mail.
   - **System level (not organisation-scoped):**
     - `keys.googleMapsKey` and other integration keys. One Google Maps key serves every organisation. The reCAPTCHA site and secret keys also stay at system level (decided).
     - `version`, `dbversion` and `textdomain`.
     - WordPress options such as `date_format` and `time_format`.
   - **Fallback and secrets:** an organisation without its own value falls back to the default organisation, except for `billing` credentials, which must be set explicitly per organisation (no fallback to another organisation's Stripe account). Secrets are stored with autoload off. Super-admins edit system settings; organisation admins edit their own organisation's settings.
   - **Migration:** the existing `racketmanager` option sections move to the default organisation's settings; `keys` and the system fields remain in the `racketmanager` option. The migration is idempotent.
5. **Theming.** Use a CSS-variable approach.
   - Refactor `css/style.css` to `var(--rm-primary)` and similar tokens.
   - Output a per-organisation `:root{}` override block, or a `theme.css` enqueued by `Infrastructure/Wordpress/Assets`.
   - Store logo, colours and fonts in the organisation record.
   - Allow optional template overrides by looking in `templates/organisations/<slug>/` first. Email templates use the same lookup.
6. **Resolution strategy.** Resolve in this order: subdomain or domain mapping, then URL prefix (`/{slug}/…`) through `Rewrite`/`Rewrites`, then the page's organisation meta. Fall back to the default organisation.
   - Rewrite rules and the `Page_Installer` pages are created per organisation.
   - Permalinks must be built with the organisation slug.

### Data Models / Contracts
```php
final readonly class Organisation { id, slug, name, domain, settings_json, theme_json, status }
interface Organisation_Context_Interface { public function current_id(): int; public function current(): Organisation; }
interface Organisation_Repository_Interface { find(int), find_by_slug(string), find_by_host(string), all() }
```
The `racketmanager_organisations` table holds these fields. A user-to-organisation role table (`racketmanager_organisation_users`) gives per-organisation admin rights.

`Organisation_Repository_Interface` also exposes `clubs_for(int $organisation_id)` and `organisations_for_club(int $club_id)`, backed by the new `racketmanager_organisation_clubs` join table.

Settings are exposed as typed ports with value objects, split by level:
```php
// Organisation level (resolved through Organisation_Context_Interface)
interface Billing_Settings_Interface { public function for_organisation(int $organisation_id): Billing_Settings; } // currency, Stripe credentials
interface Roster_Policy_Interface { ... }
interface Competition_Rules_Settings_Interface { ... }
// System level (global)
interface Integration_Keys_Interface { public function maps_key(): string; public function recaptcha(): Recaptcha_Keys; }
interface Plugin_Version_Interface { ... }
```

### Architecture Diagram
```mermaid
graph LR
  Req[Request] --> Res[Organisation resolver]
  Res --> Ctx[Organisation_Context]
  Ctx --> Repo[Repositories Query_Builder]
  Ctx --> Set[Option gateway]
  Ctx --> Theme[Asset and template loader]
  Repo --> DB[(Tables with organisation_id)]
```

### Risks
- **Data leaks across organisations.** Mitigate with the Architecture rule, integration tests that seed two organisations, and a default-scope assertion in `Query_Builder`.
- **Large repository surface.** Many repositories need the change. Roll out context by context, behind a single default organisation, so behaviour does not change until a second organisation exists.
- **Hand-written SQL and `ports.max_methods` debt.** Keep the changes narrow and add no new methods to fat ports.
- **Cron, AJAX, REST and CLI have no request host.** They must carry the organisation id explicitly, for example in the scheduled task payload.
- **Unique constraints and URLs.** Club names, season names and slugs become unique per organisation. Existing rewrites and SEO URLs need the organisation prefix.
- **User identity.** WordPress users, emails and the shared login need a clear policy on cross-organisation membership.

# Testing

### Validation Approach
PHPUnit Unit tests with mocked context. Integration tests with two seeded organisations. Architecture suite for the new scope rule. Jest and CSS build checks for theming.

### Key Scenarios
- Queries from organisation A never return B's clubs, matches or invoices.
- Writes stamp the correct `organisation_id`.
- Host and slug resolution select the right organisation, with the default as fallback.
- Settings and theme output differ per organisation.
- Billing settings differ per organisation; the Google Maps key is the same for all.
- A Stripe webhook for organisation B is verified with B's credentials.

### Edge Cases
- Cron and CLI contexts.
- A user with roles in two organisations.
- An unknown host.
- An organisation with no billing settings configured (payments disabled, no fallback to another organisation's credentials).
- The migration run twice (it must be idempotent).

# Delivery Steps

###   Step 0: Typed settings ports (before multi-organisation work)
Settings are read through narrow typed ports instead of string keys. Data stays in the single `racketmanager` option, so behaviour does not change and the step is easy to roll back. Doing it first means Step 3 only changes where the adapters read from, not about 30 callers.

- Add a port, value object and adapter per section in `Infrastructure/Wordpress/Options/`, depending only on `Option_Gateway_Interface`: `Integration_Keys_Interface` (`keys`), `Billing_Settings_Interface` (`billing`), `Roster_Policy_Interface` (`rosters`), `Display_Settings_Interface` (`display`, `colors`), `Competition_Rules_Settings_Interface` (per-type sections, `checks`, `championship`) and `Plugin_Version_Interface` (`version`, `dbversion`).
- Adapters apply defaults and validation in one place; Domain and Application code never see arrays. Writes go through a separate writer port called from an Application handler.
- Bind the ports in a `*_Service_Provider` and migrate callers one section at a time: `keys` first (smallest, holds secrets), then `billing`, then `rosters` and `display`, then the competition sections. If time is short, do only `billing` and `rosters`, the sections that become organisation-level.
- Remove `Option_Service::get_options()`, `get_option()` and `set_options()` once no caller remains.
- Add the `all.no_raw_racketmanager_option` Architecture ratchet rule (baseline = current callers) to block new string-key callers; flip it to strict at zero.
- Add unit tests per adapter (missing keys, wrong types, defaults).
- Do not do a storage split or secrets-via-constants here: the storage split is replaced by the organisation `settings_json` column in Step 3. Secrets-via-constants is independent and can happen at any time.
- This step does not depend on the organisation context and can run in parallel with Steps 1 and 2.

###   Step 1: Introduce Organisation domain, table and context
An Organisation entity, repository and context port exist, and existing data belongs to a default organisation.

- Add `Domain/Organisation` (entity and ports) and the `racketmanager_organisations` and `organisation_users` tables.
- Add a migration under `Infrastructure/Migration/Versions` that creates a default Leigh and Westcliff organisation.
- Add the repository and the WordPress resolver (host, slug, default), and bind them in a service provider.
- Add unit tests.

###   Step 2: Add organisation_id and scope repositories
All repositories read and write only within the current organisation.

- Add `organisation_id` to competitions, seasons and messages only; backfill it. Do not add it to clubs, tournaments or charges.
- Create `racketmanager_organisation_clubs` and enrol every existing club in the default organisation.
- Scope tournament and charge repositories by joining to their competition's organisation.
- Add indexes and per-organisation unique keys.
- Extend `Query_Builder` and the repositories to filter and stamp the column, one bounded context at a time.
- Add the `repositories.organisation_scope` ratchet rule and the baseline.
- Add two-organisation integration tests.

###   Step 3: Per-organisation settings, roles and background contexts
Settings, permissions, mail and background jobs respect the organisation.

- Point the Step 0 adapters for `billing`, `rosters`, `display`, `colors`, `checks`, `championship` and the per-type sections at the organisation's `settings_json` instead of the option; keep `keys` (Google Maps, reCAPTCHA), `version` and `dbversion` at system level.
- Make the Stripe gateway, `Finance_Service`, invoice handlers and the Stripe webhook resolve billing settings by organisation.
- Add an idempotent migration that copies the existing sections into the default organisation's settings.
- Scope `Option_Gateway_Interface` and the settings service per organisation for organisation-level keys only; system keys stay global.
- Add organisation-aware capability checks in the Admin controllers and AJAX adapters.
- Pass the organisation id through scheduled tasks, notifications, invoices and exports.
- Add an admin screen to manage organisations.

###   Step 4: Routing and per-organisation front-end theming
Each organisation has its own URLs and look and feel.

- Add organisation-aware rewrites, permalinks and page installation.
- Refactor `css/style.css` to CSS variables and output the per-organisation theme in `Infrastructure/Wordpress/Assets`.
- Add the template and email override lookup.
- Rebuild `dist` and run the Jest, PHPCS, PHPStan and Architecture suites.