# Proposal: add-revision-rotation

## Why

WordPress can only cap the **number** of revisions (`WP_POST_REVISIONS`, `wp_revisions_to_keep`).
Large sites face two bad options:

- no limit: `wp_posts` grows without bound, with hundreds of revisions per page;
- a low limit: old history is lost, so the state of a page six months ago cannot be recovered.

Content teams need the same trade-off as backups: keep everything recent, then fewer and fewer
snapshots as they age (grandfather-father-son rotation). Existing plugins cover a count per post type
(WP Revisions Control) or a single maximum age (Revision Retention, Time-based Revision Cleanup);
none offers tiered retention.

## What changes

- A retention policy made of cumulative rules: `keep_last`, `keep_within_days`, `keep_daily`,
  `keep_weekly`, `keep_monthly`, `keep_yearly` (`restic forget` semantics).
- Policies per post type with a default, stored in an option and overridable by a filter. Opt-in:
  nothing is deleted until a policy is configured.
- Pruning of a post's revisions each time a revision is saved, autosaves excluded.
- `wp revision-rotation prune` to apply policies to existing content in batches, with `--dry-run`.
- Settings removed on uninstall, on every site of a network.

## Capabilities

- `retention-policy`: which revisions a policy keeps (pure selection).
- `policy-configuration`: how a post type gets its policy.
- `revision-pruning`: how and when stored revisions are deleted.
- `batch-pruning`: pruning existing content from WP-CLI.

## Out of scope

- Scheduled pruning of revisions that age without a new edit (next change: `add-scheduled-pruning`).
- Settings screen.
- Network-wide pruning in a single command (loop over `wp site list` meanwhile).
- Restoring deleted revisions.

## Impact

- New plugin, no schema change, no custom table, no production dependency.
- Supported: PHP 8.3+, WordPress 6.8+. CI covers WordPress 6.8 and latest stable on PHP 8.3, single site
  and multisite.
- Risk: deletion is irreversible. Mitigations: opt-in, strict validation, `--dry-run`, newest revision
  always kept, autosaves and undated revisions never deleted.
