# retention-policy Specification

## Purpose

Decide which revisions of a post a retention policy keeps, from their creation times only. The selection is pure: it never reads nor deletes anything.

## Requirements

### Requirement: Cumulative retention rules
A policy SHALL keep a revision when at least one of its rules keeps it, and SHALL drop a revision only when no rule keeps it.

#### Scenario: Rules combine like a backup rotation
- **GIVEN** now is 2026-12-16 12:00 UTC and the policy is `keep_last: 1, keep_within_days: 30, keep_monthly: 5, keep_yearly: 3`
- **AND** revisions dated 2026-12-16, 2026-12-10, 2026-11-20, 2026-11-10, 2026-10-31, 2026-10-01, 2026-01-15, 2025-12-20, 2025-11-20, 2024-04-01, 2024-02-01 and 2022-01-01
- **WHEN** the policy is applied
- **THEN** the revisions of 2026-12-16, 2026-12-10, 2026-11-20 (within 30 days), 2026-10-31, 2026-01-15, 2025-12-20 (newest of the 5 most recent months with revisions) and 2024-04-01 (newest of 2024) are kept
- **AND** all other revisions are dropped

#### Scenario: A rule set to zero is disabled
- **GIVEN** the policy `keep_last: 1, keep_daily: 0`
- **AND** three revisions on three different days
- **WHEN** the policy is applied
- **THEN** only the newest revision is kept

#### Scenario: Post without revisions
- **WHEN** a policy is applied to an empty list of revisions
- **THEN** nothing is kept and nothing is dropped

### Requirement: Most recent revisions are always kept
A policy SHALL keep its `keep_last` most recent revisions, and `keep_last` SHALL be at least 1 so that the revision mirroring the current content is never dropped.

#### Scenario: Keep the N most recent revisions
- **GIVEN** the policy `keep_last: 2` and five revisions listed in random order
- **WHEN** the policy is applied
- **THEN** the two most recent revisions are kept, most recent first

#### Scenario: Newest revision kept when no other rule applies
- **GIVEN** the default policy (`keep_last: 1`, every other rule at 0)
- **AND** two revisions dated 2015 and 2016
- **WHEN** the policy is applied
- **THEN** the 2016 revision is kept

#### Scenario: Equal creation times favour the latest insert
- **GIVEN** the policy `keep_last: 1` and two revisions created at the same second
- **WHEN** the policy is applied
- **THEN** the revision with the highest ID is kept

### Requirement: Recent window
With `keep_within_days: N`, a policy SHALL keep every revision created at most N days before now.

#### Scenario: Revisions inside the window are kept
- **GIVEN** now is 2026-12-16 12:00 UTC and the policy `keep_last: 1, keep_within_days: 30`
- **AND** revisions 1 day, 29 days, 31 days and 106 days old
- **WHEN** the policy is applied
- **THEN** the revisions 1 day and 29 days old are kept
- **AND** the older ones are dropped

#### Scenario: Window boundary is inclusive
- **GIVEN** now is 2026-12-16 12:00 UTC and the policy `keep_last: 1, keep_within_days: 30`
- **WHEN** a revision was created on 2026-11-16 12:00 UTC, exactly 30 days earlier
- **THEN** it is kept

#### Scenario: Revision dated in the future is kept
- **GIVEN** now is 2026-12-16 12:00 UTC and the policy `keep_last: 1, keep_within_days: 30`
- **WHEN** a revision is dated 2026-12-16 13:00 UTC (clock skew) and another one 2026-12-15
- **THEN** both are kept

### Requirement: One revision per calendar period
With `keep_daily`, `keep_weekly`, `keep_monthly` or `keep_yearly` set to N, a policy SHALL keep the newest revision of each of the N most recent days, ISO weeks, months or years that contain at least one revision.

#### Scenario: Newest revision of each day
- **GIVEN** the policy `keep_last: 1, keep_daily: 2`
- **AND** revisions at 09:00 and 11:00 on 2026-12-16, at 08:00 and 18:00 on 2026-12-14, and one on 2026-12-10
- **WHEN** the policy is applied
- **THEN** the 11:00 revision of 2026-12-16 and the 18:00 revision of 2026-12-14 are kept

#### Scenario: Weeks start on Monday
- **GIVEN** the policy `keep_last: 1, keep_weekly: 3`
- **AND** revisions on Monday 2026-12-14, Sunday 2026-12-13, Monday 2026-12-07 and Sunday 2026-12-06
- **WHEN** the policy is applied
- **THEN** the revisions of 2026-12-14, 2026-12-13 and 2026-12-06 are kept

#### Scenario: ISO week spanning two calendar years
- **GIVEN** the policy `keep_last: 1, keep_weekly: 5`
- **AND** revisions on 2027-01-01 and 2026-12-28 (both ISO week 53 of 2026) and on 2026-12-27 (ISO week 52)
- **WHEN** the policy is applied
- **THEN** the revisions of 2027-01-01 and 2026-12-27 are kept

#### Scenario: Newest revision of each month
- **GIVEN** the policy `keep_last: 1, keep_monthly: 2`
- **AND** revisions on 2026-12-01, 2026-11-25, 2026-11-03 and 2026-10-15
- **WHEN** the policy is applied
- **THEN** the revisions of 2026-12-01 and 2026-11-25 are kept

#### Scenario: Newest revision of each year
- **GIVEN** the policy `keep_last: 1, keep_yearly: 3`
- **AND** revisions on 2026-03-01, 2025-11-01, 2025-02-01, 2023-07-01 and 2021-07-01
- **WHEN** the policy is applied
- **THEN** the revisions of 2026-03-01, 2025-11-01 and 2023-07-01 are kept

#### Scenario: Only periods with revisions are counted
- **GIVEN** the policy `keep_last: 1, keep_monthly: 3`
- **AND** revisions in December 2026, June 2026 (two), January 2020 and May 2019
- **WHEN** the policy is applied
- **THEN** the newest revisions of December 2026, June 2026 and January 2020 are kept
- **AND** a rarely edited post keeps history older than three calendar months

#### Scenario: Fewer periods than the limit
- **GIVEN** the policy `keep_last: 1, keep_daily: 7`
- **AND** five revisions spread over two days
- **WHEN** the policy is applied
- **THEN** the newest revision of each of the two days is kept

### Requirement: Periods follow the site timezone
Day, week, month and year boundaries SHALL be computed in the site timezone.

#### Scenario: Month boundary in a timezone ahead of UTC
- **GIVEN** the policy `keep_last: 1, keep_monthly: 2`
- **AND** revisions at 2026-06-30 22:30 UTC and 2026-06-30 20:00 UTC
- **WHEN** the site timezone is UTC
- **THEN** only the 22:30 revision is kept, both being in June
- **AND** when the site timezone is Europe/Paris, both are kept, the 22:30 revision being on 1 July
