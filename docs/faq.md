# FAQ and troubleshooting

## FAQ

### Does activating the plugin delete revisions?

No. Without a policy, the plugin does nothing. With a policy already in the option, activation
still deletes nothing at once: the first daily run happens one day later. Pruning starts on the
next save of each post, or when you run the command.

### Can deleted revisions be restored?

No. Back up the database and run `wp revision-rotation prune --dry-run` before the first prune of
an existing site and after changing a policy.

### How is this different from `WP_POST_REVISIONS`?

`WP_POST_REVISIONS` keeps the N most recent revisions of every post. A post edited ten times in
an afternoon loses its whole history from the day before. Revision Rotation keeps recent work
complete and older history at a lower density: one revision per day, week, month or year. See
[Retention policies](retention-policies.md).

### Does it touch autosaves?

No. Autosaves are excluded from every count and never deleted.

### Does it work with the classic editor, the block editor and the REST API?

Yes. Pruning on save hooks into WordPress core when it stores a revision, whatever saved the
post.

### Does it work with custom post types?

Yes, as long as the post type supports revisions (`'supports' => array( 'revisions' )`). The
`default` policy applies to them unless they have their own entry.

### How much does it cost?

- On save: one query to read the revision dates of the saved post, plus the deletions.
- Daily: one option read on a site without policy. With a policy, at most the time budget
  (20 seconds by default) per run, in WP-Cron.
- Revision dates are read with a direct query rather than `wp_get_post_revisions()`, so the
  content of hundreds of revisions is never loaded in memory.

### Does it reduce the database size?

It deletes rows from `wp_posts`, with their meta and term relationships. MySQL does not always
give the disk space back by itself: run `OPTIMIZE TABLE` on `wp_posts` and `wp_postmeta` after a
large first prune, at a quiet time.

### What happens to revisions when I uninstall the plugin?

Nothing more: uninstall removes the plugin options and its cron event. WordPress manages the
revisions that remain, with its own limit.

## Troubleshooting

### A post type is not pruned

1. Check the policy that applies:

   ```bash
   wp eval 'var_dump( \BeAPI\RevisionRotation\Policies::for_post_type( "page" ) );'
   ```

   `NULL` means the post type is left to WordPress: no `default`, an entry set to `false`, a
   `revision_rotation_policy` callback returning null, or an invalid policy.
2. For an invalid policy, enable `WP_DEBUG` and `WP_DEBUG_LOG`, run the command above again and
   read the `_doing_it_wrong()` notice in `wp-content/debug.log`. See
   [Validation](configuration.md#validation).
3. Check that the post type supports revisions: `wp post-type get page --field=supports`.

### WordPress still deletes old revisions beyond the policy

Another limit runs after the plugin. Look for `wp_revisions_to_keep` callbacks at a priority
above 20, or `wp_{$post_type}_revisions_to_keep` callbacks, in the theme and other plugins:

```bash
wp eval 'global $wp_filter; print_r( array_keys( $wp_filter["wp_revisions_to_keep"]->callbacks ?? array() ) );'
```

See [Interaction with WordPress settings](configuration.md#interaction-with-wordpress-settings).

### No new revisions are stored

Revisions are disabled: `WP_POST_REVISIONS` is `false` or `0`, or a filter returns 0. The plugin
never re-enables them. Check with `wp config get WP_POST_REVISIONS`.

### The daily run never happens

1. Check the event: `wp cron event list --hook=revision_rotation_scheduled_prune`. It should be
   listed with a daily recurrence.
2. Check WP-Cron: `wp cron test`. With `DISABLE_WP_CRON`, a system cron must run
   `wp cron event run --due-now`. See [WP-Cron and system cron](pruning.md#wp-cron-and-system-cron).
3. Check that the run is not disabled by
   [`revision_rotation_scheduled_pruning_enabled`](hooks.md#revision_rotation_scheduled_pruning_enabled).
4. Run it by hand and compare: `wp cron event run revision_rotation_scheduled_prune`.

### The daily run never finishes

Each run prunes for the time budget, then schedules a follow-up five minutes later. If follow-ups
are never executed, the cursor stays in place and the pass resumes from it on the next daily
run, so it still progresses, slowly. Make sure WP-Cron runs often enough (a system cron every
five minutes), or prune the backlog once with the command.

Check the position of the current pass with `wp option get revision_rotation_cursor`: the ID of
the last post visited. No value means no pass is in progress.

### A run is skipped because of the lock

`wp option get revision_rotation_lock` returns the Unix time at which a run took the lock. A run
that died leaves it in place; the next run takes it over once it is ten minutes old. Delete it by
hand only if you are sure no run is in progress:

```bash
wp option delete revision_rotation_lock
```

### The command reports failed deletions

`wp_delete_post_revision()` returned an error for those revisions. Common causes are another
process deleting the same revisions at the same time (a daily run in progress, another command),
or a plugin hooked on revision deletion that fails. Run the command again: revisions already
deleted are no longer counted.
