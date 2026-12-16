# WP-CLI reference

## `wp revision-rotation prune`

Prunes the revisions of existing posts according to their post type policy. Post types without a
policy are skipped. Autosaves are never touched.

```
wp revision-rotation prune [--post_type=<post-type>] [--post_id=<id>] [--batch-size=<size>] [--dry-run] [--format=<format>]
```

| Option | Default | Description |
| --- | --- | --- |
| `--post_type=<post-type>` | All post types with a policy | Restrict to one post type. Fails when that post type has no policy. |
| `--post_id=<id>` | All posts | Restrict to one parent post. Fails when the post does not exist, or does not match `--post_type`. |
| `--batch-size=<size>` | 100 | Number of parent posts read per query. Must be a positive integer. |
| `--dry-run` | Off | Report what would be deleted, delete nothing. |
| `--format=<format>` | `table` | `table`, `json`, `csv` or `yaml`. |

Posts are visited by ascending ID with keyset pagination, so deleting revisions during the run
never skips a post. The batch size only changes the number of queries, never the result. The
in-memory object cache is flushed after each batch, so memory stays flat on large sites.

### Report

One row per post type that had at least one post visited:

| Column | Meaning |
| --- | --- |
| `post_type` | Post type name. |
| `posts` | Parent posts visited. |
| `revisions` | Revisions found, autosaves excluded. |
| `kept` | Revisions kept by the policy. |
| `deleted` | Revisions deleted, or that would be deleted with `--dry-run`. |
| `failed` | Deletions that failed. |

With `--format=table`, a progress bar is shown when the output is a terminal, and a success line
ends the output. Other formats print the rows only, so the output can be parsed.

### Exit status

- `0`: success, including when there was nothing to prune.
- `1`: invalid arguments (nothing is deleted), or at least one deletion failed. The rows are
  printed before the error, so the report stays complete.

### Examples

Preview on the whole site:

```
$ wp revision-rotation prune --dry-run
+-----------+-------+-----------+------+---------+--------+
| post_type | posts | revisions | kept | deleted | failed |
+-----------+-------+-----------+------+---------+--------+
| post      | 42    | 1830      | 512  | 1318    | 0      |
| page      | 12    | 240       | 120  | 120     | 0      |
+-----------+-------+-----------+------+---------+--------+
Success: Dry run: 1438 revision(s) would be deleted.
```

Prune pages only, with larger batches:

```bash
wp revision-rotation prune --post_type=page --batch-size=500
```

Check one post before and after a policy change:

```bash
wp revision-rotation prune --post_id=123 --dry-run --format=json
```

Prune every site of a network:

```bash
wp site list --field=url | xargs -I {} wp revision-rotation prune --url={}
```

Errors:

```
$ wp revision-rotation prune --post_type=page
Error: No retention policy applies to post type page.

$ wp revision-rotation prune --batch-size=0
Error: The batch size must be a strictly positive integer.
```

## Related commands

The plugin relies on core WP-CLI commands for the rest:

| Task | Command |
| --- | --- |
| Read the policies | `wp option get revision_rotation_policies --format=json` |
| Set the policies | `wp option update revision_rotation_policies --format=json '<json>'` |
| See the next daily run | `wp cron event list --hook=revision_rotation_scheduled_prune` |
| Run the daily pass now | `wp cron event run revision_rotation_scheduled_prune` |
| Count revisions, autosaves included | `wp post list --post_type=revision --post_status=inherit --format=count` |
