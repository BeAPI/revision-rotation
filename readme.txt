=== Revision Rotation ===
Contributors: beapi
Tags: revisions, retention, database, cleanup, wp-cli
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Per post type revision limits and backup-style tiered retention: keep recent work complete, thin out older history.

== Description ==

WordPress core can only cap the number of revisions. Revision Rotation keeps a long history at a fraction of the rows: recent revisions stay complete, older history is thinned out like a backup rotation (grandfather-father-son).

A policy is a set of cumulative rules. A revision is deleted only when no rule keeps it:

* `keep_last`: the N most recent revisions (minimum 1).
* `keep_within_days`: every revision younger than N days.
* `keep_daily`, `keep_weekly`, `keep_monthly`, `keep_yearly`: the newest revision of each of the N most recent days, ISO weeks, months or years that have revisions.

Buckets use the site timezone. Autosaves are never touched. The plugin does nothing until a policy is configured.

Pruning runs:

* on save, for the post being edited;
* every day through WP-Cron, in short resumable runs, for content nobody edits anymore;
* on demand with `wp revision-rotation prune` (with `--dry-run`).

Deleted revisions cannot be restored: back up the database and run `wp revision-rotation prune --dry-run` before the first prune of an existing site.

== Installation ==

1. Install and activate the plugin.
2. Configure a policy in the `revision_rotation_policies` option, for example with WP-CLI:

`wp option update revision_rotation_policies --format=json '{"default":{"keep_last":5,"keep_within_days":30,"keep_monthly":12,"keep_yearly":5}}'`

3. Preview, then prune existing content: `wp revision-rotation prune --dry-run`.

== Frequently Asked Questions ==

= Does it delete anything right after activation? =

No. Without a policy the plugin leaves revisions to WordPress. With a policy already configured, the first daily run happens one day after activation; pruning starts on the next save of each post or when you run the command.

= Can I exclude a post type? =

Yes: set it to `false` in the `post_types` entry of the option, or return null from the `revision_rotation_policy` filter.

= Can I turn off the daily run? =

Yes: `add_filter( 'revision_rotation_scheduled_pruning_enabled', '__return_false' );`, then run the WP-CLI command from a system cron.

== Changelog ==

= 0.1.0 =

* Initial release: per post type policies, tiered retention, pruning on save, daily WP-Cron pruning and the `wp revision-rotation prune` command.
