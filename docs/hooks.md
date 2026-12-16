# Hooks reference

## Filters

### `revision_rotation_policy`

Filters the retention policy of a post type.

```php
apply_filters( 'revision_rotation_policy', ?Policy $policy, string $post_type )
```

| Parameter | Description |
| --- | --- |
| `$policy` | Policy resolved from the `revision_rotation_policies` option, or null when the option leaves the post type to WordPress or holds an invalid policy. |
| `$post_type` | Post type name. |

Return a `BeAPI\RevisionRotation\Policy` to apply it, or null to leave the post type to
WordPress. Any other value is treated as null.

The filter runs each time a policy is needed: on every revision save, and for every post visited
by the daily run and the command. Keep callbacks cheap and free of queries.

```php
use BeAPI\RevisionRotation\Policy;

// Products are synced from an ERP: their history has no value.
add_filter(
	'revision_rotation_policy',
	static fn( ?Policy $policy, string $post_type ): ?Policy => 'product' === $post_type ? new Policy( keep_last: 3 ) : $policy,
	10,
	2
);
```

`Policy` is an immutable value object:

```php
new Policy(
	keep_last: 1,        // At least 1.
	keep_within_days: 0,
	keep_daily: 0,
	keep_weekly: 0,
	keep_monthly: 0,
	keep_yearly: 0,
);

Policy::from_array( array( 'keep_last' => 5, 'keep_monthly' => 12 ) ); // Same validation as the option.
$policy->to_array(); // array( 'keep_last' => 5, ... ) with every rule.
```

Both constructors throw `InvalidArgumentException` on an invalid value.

### `revision_rotation_scheduled_pruning_enabled`

Filters whether the daily run prunes on this site.

```php
apply_filters( 'revision_rotation_scheduled_pruning_enabled', bool $enabled = true )
```

Return false to rely on the command from a system cron instead, or to pause the daily run during
a migration. Only a strict `true` enables the run. Pruning on save and the command are not
affected.

```php
add_filter( 'revision_rotation_scheduled_pruning_enabled', '__return_false' );
```

### `revision_rotation_time_budget`

Filters the time a daily run may spend pruning, in seconds.

```php
apply_filters( 'revision_rotation_time_budget', int $budget = 20 )
```

The run checks the budget after each post, so it can exceed it by the time needed to prune one
post. When the budget is spent, the run saves its position and resumes five minutes later.
Negative values count as 0, which prunes one post per run.

```php
// System cron with a long PHP timeout: prune for up to two minutes per run.
add_filter( 'revision_rotation_time_budget', static fn(): int => 120 );
```

Keep the budget well below `max_execution_time` when WP-Cron runs in web requests.

## Actions

### `revision_rotation_scheduled_run`

Fires at the end of each daily run, including follow-up runs.

```php
do_action( 'revision_rotation_scheduled_run', array $totals, bool $completed )
```

| Parameter | Description |
| --- | --- |
| `$totals` | Totals per post type, keyed by post type: `post_type`, `posts`, `revisions`, `kept`, `deleted`, `failed`. Same columns as the [command report](wp-cli.md#report). Empty when no post was visited. |
| `$completed` | True when the run reached the last post, false when it stopped on the time budget and scheduled a follow-up. |

It does not fire when the run is disabled, when no policy applies, or when another run holds the
lock.

```php
// Log each run, and alert on failed deletions.
add_action(
	'revision_rotation_scheduled_run',
	static function ( array $totals, bool $completed ): void {
		$deleted = array_sum( array_column( $totals, 'deleted' ) );
		$failed  = array_sum( array_column( $totals, 'failed' ) );

		error_log( sprintf( 'Revision Rotation: %d deleted, %d failed, %s.', $deleted, $failed, $completed ? 'pass complete' : 'resuming' ) );
	},
	10,
	2
);
```

## WordPress hooks used by the plugin

To understand interactions with other plugins:

| Hook | Use |
| --- | --- |
| `wp_revisions_to_keep` (filter, priority 20) | Returns -1 (unlimited) for post types with a policy, so WordPress does not delete revisions the policy keeps. Leaves 0 (revisions disabled) untouched. |
| `_wp_put_post_revision` (action) | Prunes the parent post after a new revision is stored. |
| `init` (action) | Schedules the daily event when missing. |
| `revision_rotation_scheduled_prune` (cron event) | Runs the daily pass. |
| `wp_delete_post_revision` (fired by core) | Fires for each revision the plugin deletes, since deletion goes through `wp_delete_post_revision()`. |
