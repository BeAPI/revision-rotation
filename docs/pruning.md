# When pruning runs

Revisions are pruned in three situations. All three apply the same policy and give the same
result. They differ only in which posts they cover and when.

| Trigger | Covers | When |
| --- | --- | --- |
| On save | The post being saved | Each time WordPress stores a new revision. |
| Daily run | Every post that has revisions | Once a day through WP-Cron, starting one day after activation. |
| Command | Every post, one post type or one post | When you run `wp revision-rotation prune`. |

## On save

When WordPress stores a new revision of a post whose post type has a policy, the plugin
immediately prunes the revisions of that post. The cost is one query to read the revision dates
of that post, plus one deletion per revision leaving the policy. On a post with a stable history,
that is usually zero or one deletion per save.

Saving an autosave does not trigger pruning. WordPress only stores a revision when the content
changed, so an "Update" click without changes prunes nothing.

## Daily run

Content nobody edits anymore still has revisions leaving their retention window: a revision kept
by `keep_within_days: 30` must go once it is 31 days old. The daily run handles them.

### Schedule

On each request, the plugin checks that the `revision_rotation_scheduled_prune` event exists and
schedules it when it is missing, to run daily. The check reads the cron option, which WordPress
already loads, so it costs no query.

The first run is one day after the event is created. Activating the plugin, or saving a policy
right after, never deletes anything at once, which leaves time for a dry run. Deactivating the
plugin removes the event.

### What a run does

1. It returns at once when the daily run is disabled
   ([`revision_rotation_scheduled_pruning_enabled`](hooks.md#revision_rotation_scheduled_pruning_enabled))
   or when no post type supporting revisions has a policy. An unconfigured site pays one option
   read per day.
2. It takes a per-site lock. If another run holds it, the run stops without doing anything.
3. It walks the posts that have revisions by ascending ID, in batches of 100, and prunes each one.
4. After each post, it checks the time budget: 20 seconds by default
   ([`revision_rotation_time_budget`](hooks.md#revision_rotation_time_budget)).
   - Budget spent: it saves the ID of the last post in the `revision_rotation_cursor` option and
     schedules a follow-up run five minutes later, which resumes after that ID.
   - Last post reached: it deletes the cursor. The next pass starts from the first post the next
     day.
5. It fires [`revision_rotation_scheduled_run`](hooks.md#revision_rotation_scheduled_run) with
   the totals per post type, then releases the lock.

A large site is therefore pruned over several short runs instead of one long request. The first
pass on a site with years of history can take several follow-up runs; later passes delete little
and finish quickly.

### The lock

The lock is the `revision_rotation_lock` option, written with an atomic `INSERT IGNORE`. A lock
older than ten minutes is considered left by a run that died (a PHP timeout, for example) and is
taken over by the next run, with a compare-and-swap so that only one run can win it. A run only
releases its own lock. The lock does not apply to pruning on save or to the command.

## WP-Cron and system cron

WP-Cron only runs when the site receives requests. That fits most sites, but:

- on a site with little traffic, runs are late;
- on a site where WP-Cron is disabled (`DISABLE_WP_CRON`), nothing runs unless a system cron
  triggers it;
- on a large site, a cron request that prunes for 20 seconds may be unwelcome on a web worker.

### Option 1: trigger WP-Cron from a system cron (recommended)

Keep the daily run and its time budget, and let a system cron call WP-Cron instead of visitors:

```php
// wp-config.php
define( 'DISABLE_WP_CRON', true );
```

```cron
*/5 * * * * cd /var/www/site && wp cron event run --due-now --quiet
```

The follow-up runs, the lock and the hooks work as described above. The same crontab runs every
other cron event of the site, so this is good practice anyway.

### Option 2: replace the daily run with the command

Disable the daily run and call the command at a quiet hour:

```php
// In a must-use plugin.
add_filter( 'revision_rotation_scheduled_pruning_enabled', '__return_false' );
```

```cron
30 3 * * * cd /var/www/site && wp revision-rotation prune --format=json >> /var/log/revision-rotation.log 2>&1
```

The command prunes everything in one go, without time budget or lock. Do not run it while a
daily run is in progress: a revision deleted by one process between the read and the delete of
the other is reported as a failed deletion. The event stays scheduled, but returns at once.

## On demand

`wp revision-rotation prune` applies the policies to existing content, typically right after
configuring a policy on an existing site, or after changing one. See the
[WP-CLI reference](wp-cli.md).
