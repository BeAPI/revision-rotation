# Proposal: delay-first-scheduled-run

## Why

The end-to-end tests showed that activating the plugin on a site that already has a
policy deleted revisions within seconds: the daily event was scheduled at `time()`,
so the next page load ran it through WP-Cron. An administrator gets no chance to
review the policy or run a dry run first.

## What changes

- The daily event is first scheduled one day after it is created, then runs daily.

## Impact

- `src/Scheduler.php` only. No API, option or hook change.
- Pruning on demand (`wp revision-rotation prune`) is unchanged.
