# Configuration

The plugin has no settings screen. Policies live in one option, and can be set or overridden in
code with a filter.

## The `revision_rotation_policies` option

```php
array(
	'default'    => array( 'keep_last' => 5, 'keep_within_days' => 30, 'keep_monthly' => 12, 'keep_yearly' => 5 ),
	'post_types' => array(
		'page'    => array( 'keep_last' => 20, 'keep_yearly' => 10 ),
		'product' => false,
	),
)
```

| Key | Type | Meaning |
| --- | --- | --- |
| `default` | array of rules | Policy of every post type that has no entry in `post_types`. Optional. |
| `post_types` | array | One entry per post type name. Optional. |
| `post_types.<name>` | array of rules | Policy of that post type, replacing `default` entirely (rules are not merged). |
| `post_types.<name>` | `false` | Leave that post type to WordPress, even when `default` is set. |

The rules are described in [Retention policies](retention-policies.md). Values are non-negative
integers; numeric strings such as `"12"` are accepted.

How a post type is resolved:

1. An entry in `post_types`, if any: its rules, or nothing when it is `false`.
2. Otherwise `default`, if set.
3. Otherwise nothing: the post type is left to WordPress.

Without `default` and without entries, the plugin does nothing.

### Set it with WP-CLI

```bash
wp option update revision_rotation_policies --format=json '{
  "default": { "keep_last": 5, "keep_within_days": 30, "keep_monthly": 12, "keep_yearly": 5 },
  "post_types": { "page": { "keep_last": 20, "keep_yearly": 10 }, "product": false }
}'

wp option get revision_rotation_policies --format=json
```

### Set it in PHP

```php
update_option(
	'revision_rotation_policies',
	array(
		'default' => array( 'keep_last' => 5, 'keep_within_days' => 30 ),
	)
);
```

## Leave a post type to WordPress

Set its entry to `false`. WordPress then applies its own limit (`WP_POST_REVISIONS` or the
`wp_revisions_to_keep` filters) and the plugin never prunes that post type, on save, daily or
from the command.

```bash
wp option patch insert revision_rotation_policies post_types legal_notice false --format=json
```

`wp option patch insert` fails with `Cannot create key` when the option has no `post_types` key
yet: set the whole value with `wp option update` in that case.

## Set a policy in code

The `revision_rotation_policy` filter receives the policy resolved from the option, or null, and
the post type name. Return a `Policy` to apply it, or null to leave the post type to WordPress.
Code wins over the option, which suits policies that must not be changed from the database.

```php
use BeAPI\RevisionRotation\Policy;

add_filter(
	'revision_rotation_policy',
	static function ( ?Policy $policy, string $post_type ): ?Policy {
		return match ( $post_type ) {
			'post'         => new Policy( keep_last: 10, keep_within_days: 30, keep_monthly: 24 ),
			'legal_notice' => null,
			default        => $policy,
		};
	},
	10,
	2
);
```

`Policy::from_array( array( 'keep_last' => 10 ) )` builds a policy from an array and validates it
the same way as the option. See [Hooks reference](hooks.md#revision_rotation_policy).

## Validation

A policy is rejected when it has an unknown rule, a value that is not an integer, a negative
value, or `keep_last` below 1. A rejected policy never deletes anything: the post type falls back
to WordPress, and the plugin reports the error with `_doing_it_wrong()`:

```
Function BeAPI\RevisionRotation\Policies::for_post_type was called incorrectly.
Invalid policy for post type post: Unknown retention rule(s): keep_mothly.
```

The notice is only raised with `WP_DEBUG` on: it then appears in the PHP error log and in
Query Monitor. With `WP_DEBUG` off, the post type silently falls back to WordPress, so check the
dry run report after changing a policy. Unknown rules
are rejected on purpose: a typo such as `keep_mothly` must not silently turn into "keep nothing
monthly".

A `Policy` returned by the filter is always valid: its constructor throws on invalid values. Any
other return value is treated as null.

## Interaction with WordPress settings

For a post type with a policy, the plugin lifts the WordPress count limit (it returns -1 from
`wp_revisions_to_keep`, at priority 20). WordPress then stores every revision, and the policy
decides what to delete.

- `WP_POST_REVISIONS` set to `false` or `0`, or `wp_revisions_to_keep` returning 0, disables
  revisions. The plugin never re-enables them: no new revision is stored. Revisions that already
  exist are still pruned by the daily run and the command.
- A `wp_revisions_to_keep` callback at a priority above 20, or a
  `wp_{$post_type}_revisions_to_keep` filter, runs after the plugin. If it returns a positive
  count, WordPress deletes the oldest revisions beyond that count on every save, whatever the
  policy keeps. Remove such filters for post types that have a policy.
- A post type without revision support (`supports` without `revisions`) stores no revisions, so
  there is nothing to prune. The daily run does not start at all when no post type supporting
  revisions has a policy.
