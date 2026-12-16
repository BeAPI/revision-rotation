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

## Requirements

- PHP 8.3 or newer
- WordPress 6.8 or newer

## Documentation

Full documentation lives in [`docs/`](docs/README.md):

- [Getting started](docs/getting-started.md)
- [Retention policies](docs/retention-policies.md), with worked examples
- [Configuration](docs/configuration.md)
- [When pruning runs](docs/pruning.md), including system cron setups
- [WP-CLI reference](docs/wp-cli.md)
- [Hooks reference](docs/hooks.md)
- [Multisite](docs/multisite.md)
- [FAQ and troubleshooting](docs/faq.md)
- [Contributing](docs/contributing.md): development environment, tests, specifications

Changes are listed in [CHANGELOG.md](CHANGELOG.md). Behaviour is specified with
[OpenSpec](https://github.com/Fission-AI/OpenSpec) in [`openspec/specs/`](openspec/specs/).

## License

Revision Rotation is free software, released under the GNU General Public License version 2
or (at your option) any later version (`GPL-2.0-or-later`), like WordPress itself. See [LICENSE](LICENSE).
