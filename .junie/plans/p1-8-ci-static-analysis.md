---
sessionId: session-261212-002326-3587
---

# Requirements

### Overview & Goals
Audit item P1-8 / QA-2: CI (`.github/workflows/ci.yml`) runs Composer smoke, PHPUnit, Jest and SonarQube only. Add PHPCS, PHPStan (with baseline) and ESLint jobs so the project's own standards are enforced.

### Scope
In: new CI jobs, PHPStan config + baseline, ESLint install/script, composer/npm scripts, audit doc update (mark P1-8 done, QA-2). Out: fixing all existing violations (tracked as baseline/debt), Qodana.

### Functional Requirements
- PHPCS job runs `composer phpcs` using `phpcs.xml.dist`.
- PHPStan job runs with `phpstan-baseline.neon`; only new errors fail.
- ESLint job runs `npm run lint` using existing `.eslintrc.json` (currently ESLint not installed).
- Jobs must pass on current main (existing PHPCS/ESLint debt handled by scoping to changed files or by baselines/ignores).

# Technical Design

### Current Implementation
- `.github/workflows/ci.yml`: jobs `composer-smoke`, `phpunit`, jest, sonar; actions pinned by SHA, PHP 8.4 via `shivammathur/setup-php`.
- `composer.json`: has `phpcs` script, `php-stubs/wordpress-stubs`, no PHPStan.
- `package.json`: no eslint; `.eslintrc.json` and `.eslintignore` exist (legacy eslintrc format).

### Key Decisions
- PHPStan: add `phpstan/phpstan` (+ `szepeviktor/phpstan-wordpress`) as dev deps, `phpstan.neon.dist` level starting modest (e.g. 5) with `paths: src/php`, WordPress stubs, and generated `phpstan-baseline.neon`.
- ESLint: add devDependency pinned to a version supporting eslintrc (v8) so `.eslintrc.json` is reused; script `lint`: `eslint src/js`.
- PHPCS: run on whole tree if currently clean; otherwise run on files changed in the PR (`git diff` list) to avoid blocking on debt.
- Separate parallel jobs `phpcs`, `phpstan`, `eslint` in ci.yml, with same pinned-action and `permissions: contents: read` conventions; update header comment.

### Risks
Large baseline for PHPStan; ESLint errors in existing JS (resolve by fixing trivial ones or downgrading rules to warn); pinned action SHAs must be copied from existing steps (checkout, setup-php; setup-node SHA from the jest job).

# Testing

- Run `composer phpcs`, `vendor/bin/phpstan analyse` (green with baseline; regenerating twice yields no diff) and `npm run lint` locally.
- Run `./vendor/bin/phpunit --testsuite Architecture` and `npm test` to confirm no regression.
- Validate ci.yml YAML syntax.

# Delivery Steps

### ✓ Step 1: Add PHPStan with baseline
`composer phpstan` passes locally with a committed baseline.

- Require `phpstan/phpstan` and WordPress extension in `composer.json` require-dev; update lock.
- Create `phpstan.neon.dist` (paths `src/php`, WP stubs, level) and generate `phpstan-baseline.neon`.
- Add `phpstan` composer script.

### ✓ Step 2: Add ESLint and PHPCS readiness
`npm run lint` and `composer phpcs` run cleanly (or scoped) locally.

- Add eslint devDependency and `lint` script in `package.json`.
- Fix or relax rules in `.eslintrc.json` so existing code passes.
- Check PHPCS state; decide full-tree vs changed-files scope.

### ✓ Step 3: Wire jobs into CI and update docs
CI runs PHPCS, PHPStan and ESLint jobs alongside existing ones.

- Add `phpcs`, `phpstan`, `eslint` jobs to `.github/workflows/ci.yml` with pinned actions and read-only permissions; update header comment.
- Update `docs/ddd-architecture-audit-2026-12-09.md` (P1-8 done, QA-2) and the guideline note that CI doesn't run PHPCS.
- Run Architecture suite and Jest to confirm no regressions.