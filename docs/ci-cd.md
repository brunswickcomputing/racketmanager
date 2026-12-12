### CI/CD for RacketManager (2025-10-23)

This document describes the CI and CD pipelines configured via GitHub Actions.

---

### Continuous Integration (CI)

Workflow: .github/workflows/ci.yml

Triggers:
- push to: main, master, develop, feature/**
- pull_request to: main, master, develop

Jobs:
- Composer Autoload Smoke Test (Plugin)
- PHPUnit (Tests)
  - Full suite with `--display-all-issues --fail-on-all-issues`
  - Coverage enabled via PCOV (`coverage: pcov`) emitting console text summary and Clover XML (`build/logs/clover.xml`)
  - Informational report uploaded as workflow artifact (`php-coverage-report`)
- Jest (JavaScript Tests)
  - Full suite with coverage reporting enabled (`npm run test:coverage`) emitting console summary table and LCOV/Clover reports
  - Informational report uploaded as workflow artifact (`js-coverage-report`)
- Qodana PHP (Static Analysis) — commented out in `ci.yml`; does not run
  - Linter (if re-enabled): jetbrains/qodana-php:2025.3
  - Config: qodana.yaml
- Qodana JS (ESLint-backed) — commented out in `ci.yml`; does not run
  - Config: qodana-js.yaml
- PHPCS (WordPress Standards) — runs in `ci.yml` on changed PHP files only
  - Blocking check with WordPressCS via phpcs.xml.dist; PHPStan (`composer phpstan`, baseline) and ESLint (`npm run lint`) jobs also run

PHPCS debt strategy:
- The repository-wide ruleset currently reports substantial legacy debt, so CI should run PHPCS on changed PHP files rather than the full tree.
- For pull requests, diff against `github.event.pull_request.base.sha`; for pushes, use `github.event.before`. Check out full history so the comparison base is available, and fall back to the merge-base with the default branch when a push's `before` SHA is all zeroes.
- Use `git diff --name-only --diff-filter=ACMR <base>...HEAD -- '*.php'`, skip PHPCS when the list is empty, and pass the paths to `composer phpcs -- ...`. This keeps the check non-vacuous while requiring every touched PHP file to comply without introducing a repository-wide baseline.

Notes:
- If Qodana jobs are re-enabled, SARIF output is uploaded for code scanning alerts where supported.
- Results are published even if the job fails to ease troubleshooting.

---

### Continuous Delivery (CD)

Workflow: .github/workflows/release.yml

Triggers:
- push tag matching v* (e.g., v1.2.3)
- manual run via workflow_dispatch

Steps:
- Builds a WordPress‑ready plugin zip for wp-content/plugins/racketmanager
- Excludes dev content (.github, docs, qodana configs, etc.)
- Generates a SHA256 checksum
- Creates a GitHub Release and uploads the zip + checksum assets

Notes:
- Relies on GitHub Actions' built‑in GITHUB_TOKEN (no extra secrets required)
- WordPress.org SVN deploy is not included; can be added later if needed

---

### How to use

Local Testing:
- Run PHP test suite without coverage:
  - `composer run test` (or `vendor/bin/phpunit`)
- Run PHP tests with code coverage (requires PCOV or Xdebug extension):
  - `composer run test:coverage`
  - Generates console text summary, Clover XML (`build/logs/clover.xml`), and HTML report (`build/coverage/index.html`).
  - Driver installation note: If no coverage driver is installed in local PHP, install PCOV via PECL (`pecl install pcov`) and ensure `extension=pcov.so` is enabled in `php.ini`.
- Run JavaScript tests without coverage:
  - `npm test`
- Run JavaScript tests with code coverage:
  - `npm run test:coverage`
  - Generates console summary table, LCOV report (`coverage/lcov.info`), Clover XML (`coverage/clover.xml`), and HTML report (`coverage/lcov-report/index.html`).

CI:
- Open a PR – Composer smoke, PHPUnit, PHPCS (changed files), PHPStan, ESLint and Jest jobs run. Qodana is commented out in `ci.yml` and does not run.

CD:
- Create a version tag locally, push it to GitHub:
  - git tag v1.2.3
  - git push origin v1.2.3
- A new Release will be created automatically with the built zip and checksum.

---

### Maintenance
- Periodically update Qodana action versions and linter tags.
- Adjust excludes in release packaging as the repo layout evolves.
- If desired, add a WordPress.org deploy job gated by secrets for SVN creds.
