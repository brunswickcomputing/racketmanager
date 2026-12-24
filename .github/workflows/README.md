# GitHub Actions Workflows

This directory contains the GitHub Actions CI/CD and security workflows for the `racketmanager` WordPress plugin repository.

---

## Workflow Matrix & Architecture

The workflow architecture separates automated testing, asset build verification, security scanning, and production release distribution into four dedicated, non-overlapping workflows.

| Workflow File | Name | Purpose | When It Runs (Triggers) | Key Outputs & Artifacts |
| :--- | :--- | :--- | :--- | :--- |
| [`ci.yml`](./ci.yml) | Continuous Integration | Autoload smoke test, PHPUnit tests with code coverage, Jest JS tests with coverage, and SonarQube Cloud analysis | • Push: `main`, `master`, `develop`, `feature/**`<br>• PR: targets `main`, `master`, `develop` | • `php-coverage-report` (`clover.xml`, `junit.xml`)<br>• `js-coverage-report` (`coverage/`)<br>• SonarQube Cloud metrics & Quality Gate |
| [`ci-release.yml`](./ci-release.yml) | Build & Verify Assets | Tests production JS/CSS asset build via esbuild and dependency bundling | • Push: `main`, `master`<br>• PR: any target branch<br>• `workflow_dispatch` (manual) | • `racketmanager-dist-js` (`dist/js/racketmanager.js`)<br>• `racketmanager-plugin` (assembled plugin directory) |
| [`release.yml`](./release.yml) | Canonical Release | Official plugin release packaging, checksum generation, and GitHub Release publication | • Push tag: `v*` (e.g. `v10.0.0`)<br>• `workflow_dispatch` with optional `version` input | • `racketmanager-{version}.zip`<br>• `racketmanager-{version}.zip.sha256`<br>• GitHub Release & Git tag pointing to `github.sha` |
| [`codeql.yml`](./codeql.yml) | CodeQL Advanced | Static application security testing (SAST) for vulnerabilities and workflow security | • Push: `main`, `master`, `develop`<br>• PR: targets `main`, `master`, `develop`<br>• Schedule: Friday 22:42 UTC | • Code Scanning alerts (SARIF) in the Security tab, categories `/language:javascript-typescript` and `/language:actions` |

---

## Trigger Decision Tree

```mermaid
graph TD
    A[Git Event] --> B{Event Type}

    B -->|Tag Push 'v*'| C[release.yml]
    C --> C1[Build assets + package zip + sha256 + create GitHub Release]

    B -->|Branch Push| D{Branch Name}
    D -->|main, master| E[ci.yml & ci-release.yml & codeql.yml]
    D -->|develop| F[ci.yml & codeql.yml]
    D -->|feature/**| G[ci.yml]

    B -->|Pull Request| H{Target Branch}
    H -->|main, master, develop| I[ci.yml & ci-release.yml & codeql.yml]
    H -->|other branches| J[ci-release.yml]

    B -->|Schedule: Fri 22:42 UTC| K[codeql.yml]

    B -->|workflow_dispatch| L{Selected Workflow}
    L -->|Release| C
    L -->|CI / Build Plugin Assets| M[ci-release.yml]
```

### Key Trigger Boundaries
- **Release Isolation:** Tag pushes (`v*`) trigger **only** `release.yml`. `ci-release.yml` does **not** listen to tags, eliminating duplicate runs and race conditions during release publication.
- **Fast PR Feedback:** PRs targeting integration branches run automated test suites (`ci.yml`), production asset compilation checks (`ci-release.yml`), and CodeQL security analysis (`codeql.yml`).

---

## Workflow Details

### 1. Continuous Integration (`ci.yml`)
- **Jobs:**
  - `composer-smoke`: Runs on PHP 8.4; installs non-dev Composer dependencies (`composer install --no-dev -o`) and runs a PHP CLI bootstrap that instantiates `RacketManager` (`RacketManager::get_instance()`), then checks that the `Player`, `Club`, `Tournament`, `Charges`, `Invoice` and `Tournament_Entry` classes exist, and that `Player::get_instance` and `Club::get_instance` exist (`class_exists` / `method_exists` only; the other classes are not instantiated).
  - `phpunit`: Runs on PHP 8.4 with PCOV code coverage and the `intl` extension. Generates JUnit XML (`build/logs/junit.xml`) and Clover XML (`build/logs/clover.xml`), uploaded as `php-coverage-report`.
  - `jest`: Runs on Node 24 (`npm ci --ignore-scripts`), executing `npm run test:coverage` to produce LCOV reports (`coverage/lcov.info`), uploaded as `js-coverage-report`.
  - `sonarqube`: Runs after `phpunit` and `jest` succeed. Downloads both coverage artifacts, caches `~/.sonar/cache`, and submits analysis to SonarQube Cloud.
- **Concurrency:** group `ci-${{ github.ref }}` with `cancel-in-progress: true`, so a newer push or PR update to the same ref cancels the in-progress CI run.

### 2. CI / Build Plugin Assets (`ci-release.yml`)
- **Job:** `build`
- **Purpose:** Verifies that production assets compile cleanly on pull requests and main branch commits without creating releases.
- **Verification Steps:**
  - Executes `npm run build:prod` via esbuild.
  - Verifies presence of compiled outputs: `dist/js/racketmanager.js`, `dist/css/style.css`, `dist/css/admin.css`, `dist/css/modal.css`, and `dist/css/print.css`.
  - Stages plugin files including raw development sources (`src/**`, raw JS) for developer artifact inspection.

### 3. Release (`release.yml`)
- **Jobs:**
  - `build-zip`:
    1. Sets up PHP 8.4 and Node 24.
    2. Installs production Composer dependencies (`--no-dev -o`) and builds production assets (`npm run build:prod`).
    3. Validates required `dist/` files.
    4. **Version Extraction & Strict SemVer Validation:**
       - Tag push (`refs/tags/vX.Y.Z`; the trigger matches lowercase `v*` tags only): Extracts version, stripping leading `v`.
       - Manual dispatch with `version` input: Sanitizes version (strips leading `v`). If dispatched on a tag ref with a conflicting input version, the run fails immediately with a clear error.
       - Manual dispatch without `version` input: Reads plugin header `Version:` from `racketmanager.php` and appends `-build.${GITHUB_RUN_NUMBER}` (e.g. `10.0.0-build.42`).
       - Validates final version string against `^[0-9]+\.[0-9]+(\.[0-9]+)?(-[0-9A-Za-z.-]+)?$`.
    5. **Pre-existing Tag Remote Guard (Fails Closed):**
       - On manual dispatch, executes `git ls-remote --exit-code --tags origin "refs/tags/${TAG_NAME}"`.
       - Exit code `0` (tag exists): Rejects run to prevent overwriting an existing tag or release.
       - Exit code `2` (tag absent): Proceeds safely.
       - Any other status (network or authentication failure, e.g. `128`): Fails closed with an error preserving `git ls-remote` diagnostics.
    6. **Packaging Allowlist:** Stages distribution directory `build/racketmanager` including:
       - Root runtime files: `racketmanager.php`, `functions.php`, `template-tags.php`, `uninstall.php`, `readme.txt`, `license.txt`, `composer.json`
       - Directories: `vendor/***`, `templates/***`, `dist/***`, `assets/***`, and `src/***`
       - Explicit exclusion: Raw JavaScript sources (`--exclude='src/js/***'`) are excluded because compiled bundles reside in `dist/`.
    7. **Checksum Generation:** Generates SHA256 checksum (`${zip_name}.sha256`).
  - `create-release`:
    - Downloads build artifacts.
    - Creates GitHub Release via `softprops/action-gh-release@v3.1.0`.
    - Explicitly sets `target_commitish: ${{ github.sha }}` to point new tags to the exact checked-out commit.
    - Marks hyphenated versions (`-build.N`, `-rc1`, `-beta.1`) as `prerelease: true` and `make_latest: false`.

### 4. CodeQL Advanced (`codeql.yml`)
- **Matrix:** Analyzes `javascript-typescript` and `actions` in parallel without manual build steps (`build-mode: none`).
- **Schedule:** Automatically runs weekly every Friday at 22:42 UTC (`cron: '42 22 * * 5'`).
- **Tooling:** Uses `github/codeql-action/*@v4`.

---

## Permissions & Secrets Configuration

### 1. GitHub Token Permissions
The workflows configure minimal least-privilege permissions:

| Workflow | Job | Configured Permissions | Reason |
| :--- | :--- | :--- | :--- |
| `ci.yml` | `composer-smoke`, `phpunit`, `jest` | `contents: read` | Check out code from repository |
| `ci.yml` | `sonarqube` | `contents: read`<br>`id-token: write` | Check out code and request a GitHub OIDC token, which the SonarQube Cloud auth action exchanges for a scan token |
| `ci-release.yml` | `build` | `contents: read` | Check out code from repository |
| `release.yml` | `build-zip` | `contents: read` | Check out code from repository |
| `release.yml` | `create-release` | `contents: write` | Create the Git tag and publish the GitHub Release (`softprops/action-gh-release`) |
| `codeql.yml` | `analyze` | `security-events: write`<br>`packages: read`<br>`actions: read`<br>`contents: read` | Upload CodeQL SARIF scan results to GitHub Security tab |

### 2. SonarQube Cloud Authentication (Secretless OIDC)
- The `sonarqube` job runs `SonarSource/sonarqube-auth-action@v1.2`, which exchanges the job's GitHub OIDC token for a short-lived (30-minute), project-scoped SonarQube Cloud token. The action exports it as `SONAR_TOKEN` for the next step.
- **No `SONAR_TOKEN` repository secret is needed or used.** Do not add one for this workflow.
- The `organization` and `project-key` outputs are passed to `SonarSource/sonarqube-scan-action@v8.5.1` via `args`.
- **Prerequisites (configured in SonarQube Cloud, not in GitHub settings):**
  - The GitHub repository is bound to a SonarQube Cloud project through the SonarQube Cloud GitHub integration.
  - An organization administrator has enabled **Secretless analysis for GitHub Actions** in the SonarQube Cloud organization settings.
  - If the organization uses an IP allow list, the runner IP must be allowed. GitHub-hosted runners with shared IP addresses cannot be added to an allow list.
- **Limitation:** GitHub does not grant `id-token: write` to pull requests from forks, so the `sonarqube` job fails for fork PRs (`No GitHub OIDC token is available to this job`). Pushes and same-repository PRs are unaffected.

### 3. Release Publication Secret
- `release.yml` uses the automatic `${{ secrets.GITHUB_TOKEN }}` provided by GitHub Actions runner environment. No manual secret configuration is needed as long as workflow permissions grant `contents: write`.

---

## Release Procedures & Troubleshooting

### Triggering an Official Stable Release
1. Tag the release commit using semantic versioning prefixed with `v`:
   ```bash
   git tag -a v10.0.0 -m "Release v10.0.0"
   git push origin v10.0.0
   ```
2. `release.yml` runs automatically:
   - Builds production JS/CSS assets.
   - Creates `racketmanager-10.0.0.zip` and `racketmanager-10.0.0.zip.sha256`.
   - Creates GitHub Release `v10.0.0` marked as **Latest**.

### Triggering a Manual Release via Workflow Dispatch
1. Navigate to **Actions** → **Release** → **Run workflow**.
2. **Version Input:**
   - **Provided version (e.g. `10.1.0` or `v10.1.0`):** Creates tag `v10.1.0` and archive `racketmanager-10.1.0.zip`.
   - **Empty input:** Automatically reads header version from `racketmanager.php` (e.g. `10.0.0`) and creates prerelease tag `v10.0.0-build.<run_number>` and archive `racketmanager-10.0.0-build.<run_number>.zip`.
3. **Safety Guards & Common Dispatch Errors:**
   - **`Tag 'vX.Y.Z' already exists on remote origin`:** Manual dispatch prevents overwriting existing releases. The guard runs for every manual dispatch, so dispatching from an existing `v*` tag ref always fails here and cannot be used to re-publish. Use a new version instead (e.g. bump the patch number or use a new prerelease suffix).
   - **`Unable to verify whether tag exists on remote origin`:** Network failure or unreachable remote during `git ls-remote`. The workflow fails closed to prevent accidental overwrites.
   - **`Version '...' is invalid`:** The version must match the SemVer pattern `^[0-9]+\.[0-9]+(\.[0-9]+)?(-[0-9A-Za-z.-]+)?$`.
   - **`Workflow dispatched on tag ref ... but conflicting version input ... was provided`:** When dispatching from a tag ref, the version input must be empty or match that tag's version. Note that such a dispatch still fails the existing-tag guard above, so dispatch from a branch with a new version instead.

### Troubleshooting CI & Asset Build Failures
- **Missing compiled assets (`dist/js/racketmanager.js` or `dist/css/*.css`):**
  Check the `npm run build:prod` step. Ensure any newly introduced CSS or JS entrypoints are declared in `esbuild.config.mjs` or build scripts.
- **SonarQube job fails with `No GitHub OIDC token is available to this job`:** the job lacks `id-token: write`, or the run is a pull request from a fork (GitHub never grants OIDC tokens to fork PRs). Analyse from a same-repository branch or after merge.
- **SonarQube job fails with `Access denied`:** an organization administrator has not enabled Secretless analysis for GitHub Actions in SonarQube Cloud.
- **SonarQube job fails with `This repository is not bound to a SonarQube Cloud project`:** bind the repository to a project through the SonarQube Cloud GitHub integration.
- **Scanner fails with `HTTP 403` right after a successful auth step:** the organization IP allow list does not include the runner IP.
- **Failed release run after a tag push:** if the run failed before `create-release` published anything (e.g. a transient build or network error), re-run the failed jobs of that same run. If a GitHub Release was already published, do not re-run to re-publish; mint a new version instead.
- **Never** delete published tags or releases casually to make a dispatch or re-run succeed. If a published version is wrong, mint a new version.
