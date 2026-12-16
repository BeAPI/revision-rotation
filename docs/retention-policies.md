# Retention policies

A policy is a set of cumulative rules applied to the revisions of one post. Each rule selects
revisions to keep; a revision is deleted only when **no rule** keeps it. Adding a rule can only
keep more revisions, never fewer.

The semantics follow `restic forget` and other backup tools that implement
grandfather-father-son (GFS) rotation.

## Rules

| Rule | Default | Keeps |
| --- | --- | --- |
| `keep_last` | 1 | The N most recent revisions. Minimum 1. |
| `keep_within_days` | 0 | Every revision created less than N days ago. |
| `keep_daily` | 0 | For each of the N most recent days that have revisions, the newest revision of that day. |
| `keep_weekly` | 0 | Same, per ISO week (Monday to Sunday). |
| `keep_monthly` | 0 | Same, per calendar month. |
| `keep_yearly` | 0 | Same, per calendar year. |

A rule set to 0, or left out, keeps nothing on its own.

### Why `keep_last` is at least 1

The newest revision mirrors the current content of the post. WordPress uses it on the revisions
screen to compare the current version with older ones, so the plugin never deletes it.

### Buckets count revisions, not calendar time

`keep_monthly: 12` means "the newest revision of each of the 12 most recent months **that have
revisions**", not "the last 12 calendar months". A post edited in March 2019 and never since
keeps its March 2019 revision whatever the date. Long gaps never empty a post's history.

### Timezone

Days, weeks, months and years are computed in the site timezone (Settings, General). A revision
saved at 23:30 in Paris belongs to that day in Paris, even though its UTC date is the next day.
`keep_within_days` counts exact 24-hour periods from now and does not depend on the timezone.

### What is never deleted

- Autosaves. WordPress manages them separately; the plugin does not read them.
- Revisions whose stored date cannot be read. They cannot be placed in time, so they are kept
  outside the rotation.
- Revisions of post types without a policy. See [Configuration](configuration.md).

## Worked example

A post edited once a day, every day, from 18 December 2023 to 16 December 2026: 1,095 revisions.
Site timezone UTC, policy:

```json
{ "keep_last": 5, "keep_within_days": 30, "keep_monthly": 12, "keep_yearly": 5 }
```

| Rule | Selects |
| --- | --- |
| `keep_last: 5` | 12 to 16 December 2026. |
| `keep_within_days: 30` | Every revision since 17 November 2026: 30 revisions, including the 5 above. |
| `keep_monthly: 12` | The newest revision of each of the 12 most recent months: 16 December 2026 and 30 November 2026 (already kept), then the last day of each month from October 2026 back to January 2026. |
| `keep_yearly: 5` | The newest revision of each year that has revisions: 2026 (already kept), 31 December 2025, 31 December 2024, 31 December 2023. Only three years remain, so fewer than 5. |

Result: 44 revisions kept, 1,051 deleted. A year from now, the same post keeps about the same
number: the window moves, and the oldest monthly revisions fall out of `keep_monthly` while
`keep_yearly` keeps one per year.

## Choosing a policy

Other policies on the same post (1,095 daily revisions):

| Goal | Policy | Kept |
| --- | --- | --- |
| Same as the core constant `WP_POST_REVISIONS = 10` | `{"keep_last": 10}` | 10 |
| Recent work only | `{"keep_last": 5, "keep_within_days": 30}` | 31 |
| Short undo history, then a long sparse history | `{"keep_last": 3, "keep_daily": 7, "keep_weekly": 4, "keep_monthly": 12}` | 20 |
| Editorial default | `{"keep_last": 5, "keep_within_days": 30, "keep_monthly": 12, "keep_yearly": 5}` | 44 |

Guidelines:

- Start from what editors actually restore. Most restores happen within days of an edit:
  `keep_within_days` or `keep_daily` covers them completely.
- Add `keep_monthly` and `keep_yearly` when you need to answer "what did this page say last
  year?", for compliance or for disputes. They cost one revision per bucket.
- Use `keep_last` alone only for content whose history has no value, such as products synced
  from an external system.
- Leave content that must keep a full history to WordPress: see
  [Configuration](configuration.md#leave-a-post-type-to-wordpress).

Preview any policy with `wp revision-rotation prune --dry-run` before relying on it.
