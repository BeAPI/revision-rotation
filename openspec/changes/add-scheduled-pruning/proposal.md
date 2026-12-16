# Proposal: add-scheduled-pruning

## Why

Pruning currently runs when a revision is saved, or on demand with `wp revision-rotation prune`.
Retention is time-based, though: a revision kept today because it is less than 30 days old must be
deleted next month when it leaves the window, even if nobody edits the post again. Without a schedule,
rarely edited content keeps revisions the policy no longer wants, and the database never converges.

## What changes

- A daily WP-Cron event per site prunes every managed post type, using the existing batch pruning.
- Runs are bounded by a time budget and resume from a cursor, so a site with millions of revisions is
  processed over several runs without timeouts. An unfinished pass schedules a follow-up run.
- A lock prevents concurrent runs on the same site.
- The schedule can be turned off with a filter, for sites that run `wp revision-rotation prune` from a
  system cron instead.
- Each run fires an action with its totals, for logging and monitoring.
- Batch pruning gains a starting cursor and a stop condition (`batch-pruning` delta).

## Capabilities

- New: `scheduled-pruning`.
- Modified: `batch-pruning` (resumable runs).

## Out of scope

- Settings screen for the schedule.
- Action Scheduler integration: WP-Cron is enough for a daily, self-resuming job, and adds no dependency.
- Network-wide orchestration: each site runs its own event.

## Impact

- New options per site: `revision_rotation_cursor` and `revision_rotation_lock`, not autoloaded,
  removed on uninstall.
- Scheduled deletion is irreversible like any pruning; it only applies policies the site already
  configured, and does nothing on a site without a policy.
