# Design: add-scheduled-pruning

## Scheduling

- Hook: `revision_rotation_scheduled_prune`, recurrence `daily`.
- Scheduled on `init` when missing (`wp_next_scheduled()` reads the autoloaded cron array: no query).
  This covers activation, network activation (each site schedules itself the first time it loads),
  and a cron array that lost the event. Removed on deactivation for the current site.
- Hook `init` rather than an activation hook only, because network activation does not run per site.
- The follow-up of an unfinished pass is a single event on the same hook, five minutes later.
- Uninstall clears the event on every site: after a network deactivation, other sites still hold it.

## Resumable runs

- `BatchPruner` gets `after` (start after this parent ID) and `run()` accepts a stop condition checked
  after each post. It exposes the last visited parent and whether the pass reached the end.
- The scheduled run reads `revision_rotation_cursor`, prunes until the end or the time budget
  (`revision_rotation_time_budget`, default 20 seconds), then:
  - end reached: cursor reset to 0, no follow-up;
  - budget hit: cursor saved, a single follow-up event scheduled 5 minutes later.
- The cursor is an ID: deleted or new posts never make a run skip a post that existed at the start.

## Lock

- `INSERT IGNORE` of the `revision_rotation_lock` option, as `WP_Upgrader::create_lock()` does:
  only one run can create the row. `add_option()` is not usable here, its
  `ON DUPLICATE KEY UPDATE` lets two concurrent runs both succeed.
- The value is the time the lock was taken. A lock older than 10 minutes is considered stale
  (PHP fatal, killed worker) and taken over.
- Released in `finally`, so an exception still frees it.

## Opt-out and cost on unconfigured sites

- Filter `revision_rotation_scheduled_pruning_enabled` (default true).
- Before any query, the run checks that at least one post type supporting revisions has a policy.
  A site that installed the plugin without configuring it pays one option read per day.

## Observability

- Action `revision_rotation_scheduled_run( array $totals, bool $completed )` after each run.
  Logging stays the site's choice (Wonolog, Query Monitor, custom), no log file written by the plugin.
