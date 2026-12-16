# Revision Rotation

Fine-grained retention for WordPress revisions: count limits per post type, and
backup-style tiered rotation (keep everything recent, then one revision per day,
week, month or year).

WordPress core can only cap the **number** of revisions. Revision Rotation keeps a
long history at a fraction of the rows: recent work stays complete, older history
is thinned out like a backup rotation (GFS).

## Retention model

A policy is a set of cumulative rules. A revision is deleted only when **no rule**
keeps it. The semantics follow `restic forget`:

| Rule | Keeps |
| --- | --- |
| `keep_last` | The N most recent revisions. Minimum 1. |
| `keep_within_days` | Every revision younger than N days. |
| `keep_daily` | For the N most recent days that have revisions, the newest revision of each day. |
| `keep_weekly` | Same, per ISO week. |
| `keep_monthly` | Same, per calendar month. |
| `keep_yearly` | Same, per year. |

Buckets use the site timezone. Only buckets that contain revisions are counted, so a
post edited once in 2019 keeps that revision. Autosaves are never touched.

## Configuration

The plugin does nothing until a policy is configured. Policies live in the
`revision_rotation_policies` option:

```php
update_option(
	'revision_rotation_policies',
	array(
		'default'    => array( 'keep_last' => 5, 'keep_within_days' => 30, 'keep_monthly' => 12, 'keep_yearly' => 5 ),
		'post_types' => array(
			'page'    => array( 'keep_last' => 20 ),
			'product' => false, // Leave to WordPress.
		),
	)
);
```

Or with WP-CLI:

```bash
wp option update revision_rotation_policies --format=json \
  '{"default":{"keep_last":5,"keep_within_days":30,"keep_monthly":12,"keep_yearly":5}}'
```

Policies can also be set in code with the `revision_rotation_policy` filter:

```php
add_filter(
	'revision_rotation_policy',
	static fn( $policy, string $post_type ) => 'post' === $post_type
		? new \BeAPI\RevisionRotation\Policy( keep_last: 10, keep_monthly: 24 )
		: $policy,
	10,
	2
);
```

An invalid policy (unknown rule, negative value, `keep_last` below 1) is ignored and
reported with `_doing_it_wrong()`: it never deletes anything.

## When pruning runs

- **On save**: each new revision prunes the revisions of its parent post.
- **Every day**: a WP-Cron event (`revision_rotation_scheduled_prune`) applies the policies to
  content nobody edits anymore, so that revisions leaving a retention window are deleted.
  The first run happens one day after activation: activating the plugin deletes nothing at
  once, which leaves time for `wp revision-rotation prune --dry-run`.
- **On demand**: `wp revision-rotation prune` applies the policies to existing content.

The daily run is bounded: it stops after 20 seconds (filter `revision_rotation_time_budget`),
saves its position and resumes five minutes later, until the whole site is done. A per-site lock
prevents two runs at once. A site without any policy pays one option read per day and runs no
query. After each run, the action `revision_rotation_scheduled_run( $totals, $completed )`
reports the totals per post type.

WP-Cron depends on traffic. On a site where it is disabled (`DISABLE_WP_CRON`) or on a large
site, either trigger WP-Cron from a system cron, or turn the daily run off and call the command
yourself:

```php
add_filter( 'revision_rotation_scheduled_pruning_enabled', '__return_false' );
```

```bash
# Preview, then prune.
wp revision-rotation prune --dry-run
wp revision-rotation prune --post_type=page --batch-size=200
```

Deleted revisions cannot be restored: back up the database and run `--dry-run`
before the first prune of an existing site. On multisite, run the command per site
with `--url`.

## Specifications

Behaviour is specified with [OpenSpec](https://github.com/Fission-AI/OpenSpec) in `openspec/`:
requirements and GIVEN/WHEN/THEN scenarios per capability (`retention-policy`,
`policy-configuration`, `revision-pruning`, `batch-pruning`, `scheduled-pruning`). Every scenario is covered by a
PHPUnit test whose docblock carries `Scenario: <name>`; `ScenarioCoverageTest` fails when a
scenario has no test or a test names an unknown scenario.

```bash
npm run spec:validate
```

## Requirements

- PHP 8.3 or newer
- WordPress 6.8 or newer

## Development

Requirements: Docker, Node.js 22.20+, Composer.

```bash
composer install
npm ci
npm run env:start-ci   # Isolated test site on port 8889
npm run test:php            # Single site
npm run test:php:multisite  # Multisite
npm run env:stop-tests
```

Coverage report (Xdebug in wp-env):

```bash
npm run env:start-tests
npm run test:php -- --coverage-html=coverage/ --coverage-text
```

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

Code quality (no WordPress install needed):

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

### Support matrix and tooling choices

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

## License

Revision Rotation is free software, released under the GNU General Public License version 2
or (at your option) any later version (`GPL-2.0-or-later`), like WordPress itself. See [LICENSE](LICENSE).
