# Design: add-revision-rotation

## Retention semantics

Rules are cumulative: a revision is deleted only when no rule keeps it. The semantics are those of
`restic forget`, a widely used and documented backup rotation model, so that operators can reason about
a policy without learning a new one.

- **Only periods that contain revisions are counted.** `keep_monthly: 12` keeps the newest revision of
  the 12 most recent months *that have revisions*, not of the last 12 calendar months. A page edited once
  in 2019 keeps that revision. This avoids mass deletion on rarely edited content, where history matters
  most.
- **The newest revision of a period is kept.** Because the newest revision of a month is also the newest
  of its last day and week, a revision kept by a coarse tier was already kept by the finer tiers: the
  rotation never makes kept revisions "jump" between tiers.
- **Periods use the site timezone** (`wp_timezone()`), so "one per day" matches the editor's day. Weeks
  follow ISO 8601 (Monday start, ISO year).
- **`keep_last` is at least 1.** The newest revision mirrors the current content; the revisions screen
  compares against it.
- **Ties** on the creation time are broken by the highest ID (latest insert).

## Configuration

Option `revision_rotation_policies` (per site), shape:

```php
array(
	'default'    => array( 'keep_last' => 5, 'keep_within_days' => 30, 'keep_monthly' => 12, 'keep_yearly' => 5 ),
	'post_types' => array(
		'page'    => array( 'keep_last' => 20 ),
		'product' => false, // Native WordPress behaviour.
	),
)
```

Then the `revision_rotation_policy` filter (`?Policy $policy, string $post_type`). Validation is strict:
an unknown key (typo) or an out-of-range value disables the policy for that post type and raises
`_doing_it_wrong()`. A configuration mistake must never widen deletion.

## Integration with core

- `wp_revisions_to_keep` returns `-1` for managed post types so that core does not trim what the policy
  keeps. `0` (revisions disabled) is never overridden.
- Pruning hooks `_wp_put_post_revision`, which runs before core's own trimming in
  `wp_save_post_revision()`. Autosaves are skipped.
- Deletion goes through `wp_delete_post_revision()` so that meta, terms, caches and the
  `wp_delete_post_revision` action behave as in core.

## Performance

- Reading a post's revisions selects `ID` and `post_date_gmt` only, never `post_content`: a page with
  500 revisions must not load 500 contents.
- Batch pruning walks parents with an ID cursor (`post_parent > :cursor ORDER BY post_parent LIMIT n`),
  stable while rows are deleted, unlike `OFFSET`, and flushes the runtime object cache between batches.
- Totals are aggregated per post type: memory does not grow with the number of posts.

## Alternatives rejected

- **Sliding windows relative to now** (e.g. "one per 30-day slot since now"): slots move on every run,
  so the kept revision changes and history is churned. Calendar periods are stable.
- **Calendar periods counted even when empty**: deletes the only old revisions of rarely edited content.
- **`wp_get_post_revisions()`** to read revisions: loads full contents.
