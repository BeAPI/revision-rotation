# scheduled-pruning Specification

## Purpose

Prune existing content every day, so that revisions leaving a retention window are deleted even when their post is never edited again.

## Requirements

### Requirement: Daily schedule per site
Each site SHALL have one daily `revision_rotation_scheduled_prune` event while the plugin is active, restored when missing, and removed on deactivation. The first run SHALL be one day after the event is scheduled, so activation never prunes at once.

#### Scenario: Missing event is scheduled
- **GIVEN** no `revision_rotation_scheduled_prune` event is scheduled on the site
- **WHEN** WordPress initialises
- **THEN** one daily event is scheduled
- **AND** its first run is one day later

#### Scenario: Existing event is not duplicated
- **GIVEN** the daily event is already scheduled
- **WHEN** WordPress initialises again
- **THEN** exactly one event remains, at its original time

#### Scenario: Deactivation removes the event
- **GIVEN** the daily event is scheduled
- **WHEN** the plugin is deactivated
- **THEN** no `revision_rotation_scheduled_prune` event remains

### Requirement: Retention applied without edits
The scheduled run SHALL prune every managed post type, so that a revision which no longer matches the policy is deleted without a new edit of its post.

#### Scenario: Revision leaving the recent window is pruned
- **GIVEN** the default policy is `keep_last: 1, keep_within_days: 30`
- **AND** a post last edited 40 days ago with revisions 40, 45 and 50 days old
- **WHEN** the scheduled run executes
- **THEN** only the 40-day-old revision remains

### Requirement: Bounded, resumable runs
A run SHALL stop once its time budget is spent, save the last visited parent as a cursor, and schedule a single follow-up run five minutes later. The next run SHALL resume after the cursor. A pass that reaches the end SHALL reset the cursor and schedule no follow-up.

#### Scenario: Run stops at the time budget
- **GIVEN** three posts with prunable revisions and a time budget spent after the first post
- **WHEN** the scheduled run executes
- **THEN** only the first post is pruned
- **AND** the cursor holds its ID
- **AND** one follow-up event is scheduled five minutes later

#### Scenario: Next run resumes after the cursor
- **GIVEN** the cursor holds the ID of the first of three posts
- **WHEN** the scheduled run executes with enough budget
- **THEN** the second and third posts are pruned and the first is not visited

#### Scenario: Completed pass resets the cursor
- **GIVEN** every post is pruned within the budget
- **WHEN** the scheduled run ends
- **THEN** the cursor is reset to 0
- **AND** no follow-up event is scheduled

### Requirement: One run at a time
A run SHALL hold a per-site lock and SHALL skip when another run holds a lock younger than ten minutes. Only one run SHALL win the takeover of a stale lock. The lock SHALL be released when the run ends, including on failure, unless another run has taken it over in the meantime.

#### Scenario: Run skipped while another run holds the lock
- **GIVEN** a lock taken one minute ago
- **WHEN** the scheduled run executes
- **THEN** nothing is pruned and the lock is unchanged

#### Scenario: Stale lock is taken over
- **GIVEN** a lock taken eleven minutes ago
- **WHEN** the scheduled run executes
- **THEN** the run prunes and releases the lock

#### Scenario: Stale lock taken over by another run first
- **GIVEN** a lock taken eleven minutes ago
- **AND** another run takes it over between the staleness check and the takeover
- **WHEN** the scheduled run executes
- **THEN** nothing is pruned and the other run's lock is unchanged

#### Scenario: Lock released when the run fails
- **GIVEN** a deletion hook that throws an exception
- **WHEN** the scheduled run executes
- **THEN** the exception propagates and the lock no longer exists

#### Scenario: Lock taken over during the run is kept
- **GIVEN** another run takes the lock over while this run prunes
- **WHEN** this run ends
- **THEN** the other run's lock is unchanged

### Requirement: Opt-out and unconfigured sites
The scheduled run SHALL do nothing when the `revision_rotation_scheduled_pruning_enabled` filter returns false, or when no post type supporting revisions has a policy.

#### Scenario: Filter disables scheduled pruning
- **GIVEN** a configured policy and the filter returning false
- **WHEN** the scheduled run executes
- **THEN** nothing is pruned and no lock is taken

#### Scenario: Site without policy does nothing
- **GIVEN** no policy applies to any post type
- **WHEN** the scheduled run executes
- **THEN** nothing is pruned and no lock is taken

### Requirement: Run report
Each run SHALL fire `revision_rotation_scheduled_run` with the totals per post type and whether the pass completed.

#### Scenario: Totals reported after a run
- **GIVEN** the default policy is `keep_last: 1` and a post with three revisions
- **WHEN** the scheduled run executes
- **THEN** the action receives totals showing 2 deleted revisions for `post` and a completed pass

### Requirement: Uninstall removes scheduling state
Uninstalling the plugin SHALL delete the `revision_rotation_cursor` and `revision_rotation_lock` options and the `revision_rotation_scheduled_prune` event on every site.

#### Scenario: Uninstall removes the cursor and the lock
- **GIVEN** a saved cursor, a lock and a scheduled event
- **WHEN** the plugin is uninstalled
- **THEN** neither option exists
- **AND** no `revision_rotation_scheduled_prune` event remains
