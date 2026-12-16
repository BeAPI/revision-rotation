# Changelog

All notable changes to Revision Rotation are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
The WordPress.org changelog in `readme.txt` carries the same entries in short form.

## [Unreleased]

First public release, to be tagged as `0.1.0`.

### Added

- Retention policies per post type, stored in the `revision_rotation_policies` option, with a
  `default` policy and per post type overrides (`false` leaves a post type to WordPress).
- Cumulative retention rules following `restic forget`: `keep_last`, `keep_within_days`,
  `keep_daily`, `keep_weekly`, `keep_monthly` and `keep_yearly`. Calendar buckets use the site
  timezone; autosaves are never touched.
- Strict validation: an unknown rule, a negative value or `keep_last` below 1 disables the policy
  and is reported with `_doing_it_wrong()`, so a typo never widens deletion.
- `revision_rotation_policy` filter to set or override a policy in code.
- Pruning on save: each new revision prunes the revisions of its parent post.
- Daily pruning through WP-Cron (`revision_rotation_scheduled_prune`), for content nobody edits
  anymore. The first run happens one day after the event is scheduled, so activation never
  deletes anything at once. Runs are bounded by a time budget, resume from an ID cursor five
  minutes later, and hold an atomic per-site lock that only one run can take over when stale.
- `revision_rotation_scheduled_pruning_enabled` and `revision_rotation_time_budget` filters, and
  the `revision_rotation_scheduled_run` action.
- `wp revision-rotation prune` command with `--post_type`, `--post_id`, `--batch-size`,
  `--dry-run` and `--format`.
- Multisite support: policies, schedule and lock per site; uninstall cleans every site.
- Documentation in `docs/`, OpenSpec specifications in `openspec/`.

[Unreleased]: https://github.com/BeAPI/revision-rotation/commits/main
