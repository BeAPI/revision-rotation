# Contributing

Contributions are welcome through issues and pull requests on
[GitHub](https://github.com/BeAPI/revision-rotation). Everything in the repository is written in
English: code, comments, commit messages, specifications and documentation.

## Development environment

Requirements: Docker, Node.js 22.20+, Composer.

```bash
composer install
npm ci
npm run env:start-ci   # Isolated test site on port 8889
npm run test:php            # Single site
npm run test:php:multisite  # Multisite
npm run env:stop-tests
```

The test site runs on port 8889 with the plugin mounted from the working copy. Log in to
`http://localhost:8889/wp-admin/` with `admin` / `password`.

## Tests

### PHPUnit

Unit and integration tests live in `tests/php/` and run inside wp-env, against the WordPress Core
test library, on single site and multisite.

Coverage report (Xdebug in wp-env):

```bash
npm run env:start-tests
npm run test:php -- --coverage-html=coverage/ --coverage-text
```

### End-to-end tests

End-to-end tests (Playwright, on the same test site):

```bash
npx playwright install chromium
npm run env:start-ci
npm run test:e2e            # Headless
npm run test:e2e-ui         # Playwright UI mode
```

Before each test, the WP-CLI command `wp revision-rotation-e2e seed` (a must-use plugin mapped
from `tests/playwright/mu-plugins/`, test site only) wipes posts, pages and the plugin options,
then creates 3 posts and 3 pages with 200 revisions each, one per day. The specs cover plugin
activation and deactivation from the Plugins screen, saving in the block editor, the
`wp revision-rotation prune` command and the daily cron event.

The fixture in `tests/playwright/utils/fixtures.js` reseeds the site before every test and gives
each test the seeded IDs, a `counts()` helper and a `configure( policy )` helper. Add a spec in
`tests/playwright/specs/` with the `seeded` fixture to get the same isolation.

To run them against another WordPress install, point `WP_BASE_URL` to it and `WP_E2E_CLI` to its
WP-CLI command, for example
`WP_E2E_CLI="wp --path=/srv/wp" WP_BASE_URL=http://localhost:8080 npm run test:e2e`, with the
administrator credentials in `WP_USERNAME` and `WP_PASSWORD` (default `admin` / `password`). The
must-use plugin in `tests/playwright/mu-plugins/` must be installed there too. Never point them at
a site with real content: the seed deletes every post and page.

## Code quality

No WordPress install is needed:

```bash
composer cs           # Coding standards: WPCS + PHPCompatibilityWP
composer cb           # Fix what can be fixed automatically
composer phpstan      # PHPStan, level 9
composer psalm        # Psalm, level 1
composer psalm:taint  # Psalm taint analysis (security)
composer qa           # All of the above, as in CI
```

Psalm needs PHP 8.3.16 or newer to run (the plugin itself supports any PHP 8.3).

[Plugin Check](https://wordpress.org/plugins/plugin-check/) runs in CI on the distributed
package (`git archive` plus `composer install --no-dev`), experimental checks included. The
WordPress.org metadata lives in `readme.txt`: keep `Stable tag` equal to the plugin `Version`
and `Tested up to` on the latest WordPress release.

## Specifications

Behaviour is specified with [OpenSpec](https://github.com/Fission-AI/OpenSpec) in `openspec/`:
requirements and GIVEN/WHEN/THEN scenarios per capability (`retention-policy`,
`policy-configuration`, `revision-pruning`, `batch-pruning`, `scheduled-pruning`). Every scenario is covered by a
PHPUnit test whose docblock carries `Scenario: <name>`; `ScenarioCoverageTest` fails when a
scenario has no test or a test names an unknown scenario.

```bash
npm run spec:validate
```

Every behaviour change goes through an OpenSpec change:

1. Create `openspec/changes/<change-id>/` with `proposal.md` (why, what changes, impact),
   `tasks.md`, and a spec delta in `specs/<capability>/spec.md` (`ADDED`, `MODIFIED` or
   `REMOVED Requirements`, each requirement with GIVEN/WHEN/THEN scenarios).
2. Write the tests first, one per new or modified scenario, with `Scenario: <exact name>` in the
   test docblock. Check that they fail for the expected reason.
3. Implement until the tests pass.
4. Apply the delta to `openspec/specs/` and move the change to
   `openspec/changes/archive/<YYYY-MM-DD>-<change-id>/`.
5. Run `npm run spec:validate`.

## Commits and pull requests

- [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/): `feat`, `fix`, `docs`,
  `test`, `refactor`, `chore`, `ci`, with a scope when it helps (`fix(scheduler): ...`).
- One pull request per change. CI must be green: PHPUnit and E2E on the support matrix, PHPCS,
  PHPStan, Psalm, OpenSpec validation and Plugin Check.
- Update `CHANGELOG.md` under `[Unreleased]`, and the documentation in `docs/` when behaviour,
  options, hooks or commands change.

## Releasing

1. Move the `[Unreleased]` entries of `CHANGELOG.md` to a new version section with the date, and
   update the comparison links.
2. Set the version in the plugin header and the `VERSION` constant of `revision-rotation.php`,
   and in `Stable tag` of `readme.txt`. Add the version to the `readme.txt` changelog.
3. Check `Tested up to` in `readme.txt` against the latest WordPress release.
4. Merge, then tag the merge commit `vX.Y.Z` and publish the GitHub release with the changelog
   section.

The distributed package is `git archive` of the tag plus `composer install --no-dev`: files marked
`export-ignore` in `.gitattributes` (tests, tooling, `docs/`, `openspec/`) are left out.

## Support matrix and tooling choices

Verified on 2026-12-16.

| Item | Choice | Why |
| --- | --- | --- |
| Minimum WordPress | 6.8 | Support policy decided for the project. |
| Minimum PHP | 8.3 | Support policy; supported by WordPress 6.8 and later. |
| CI matrix | WordPress 6.8 and latest stable, PHP 8.3, single site and multisite | Minimum and maximum supported WordPress on the minimum PHP. No intermediate versions. Both suites run in the same job. |
| `@wordpress/env` | 12.4.1 | `--config`, `testsEnvironment: false`, `--env-cwd`, `--xdebug=coverage`; Core test library provided as `WP_TESTS_DIR`. |
| PHPUnit | 9.6 + `yoast/phpunit-polyfills` 4 | PHPUnit major supported by the WordPress Core test library across the matrix. |
| `@fission-ai/openspec` | 2.4.1 (Node 22.20+) | `openspec validate --all --strict` in CI. |
| PHPCS | WPCS 3.4.1 + PHPCompatibilityWP 2.1.8 | `testVersion` 8.3 and `minimum_wp_version` 6.8 follow the support policy. PSR-4 file names instead of `class-*.php`. |
| PHPStan | 2.4.0, level 9 + `szepeviktor/phpstan-wordpress` | Level 9 rejects any use of a `mixed` value before narrowing. Level 10 only adds noise on WordPress globals and filters. |
| Psalm | 7.42.0 (`psalm/phar`), level 1 + taint analysis | The PHAR keeps Psalm's dependencies out of the project. Taint analysis is what Psalm adds over PHPStan. `MixedAssignment` is suppressed, the rest of level 1 applies. |
| WordPress stubs | `php-stubs/wordpress-stubs` 6.8.3, `php-stubs/wp-cli-stubs` 2.12.0 | Static analysis runs against the minimum supported WordPress, so a newer API is reported. |
| Playwright | `@playwright/test` 1.66.0 + `@wordpress/e2e-test-utils-playwright` 3.5.1 | Direct runner, no `@wordpress/scripts`: the plugin has no JavaScript build to share it with. Same WordPress matrix as PHPUnit. |
| JavaScript build | None | The plugin ships no JavaScript. |

Revisit the matrix when the minimum WordPress or PHP version changes.
