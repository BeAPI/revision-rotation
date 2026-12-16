# revision-pruning Specification

## Purpose

Delete the stored revisions of a post that its post type policy does not keep, without interfering with core features that rely on revisions.

## Requirements

### Requirement: Native limit lifted for managed post types
For a post type with a policy, `wp_revisions_to_keep` SHALL return -1 so that core does not delete revisions the policy keeps. Other post types SHALL keep the native value, and a value of 0 (revisions disabled) SHALL never be changed.

#### Scenario: Managed post type has no native limit
- **GIVEN** `page` has a policy
- **WHEN** core asks how many revisions to keep for a page
- **THEN** the answer is -1

#### Scenario: Unmanaged post type keeps the native limit
- **GIVEN** `post` has no policy and the native limit is 5
- **WHEN** core asks how many revisions to keep for a post
- **THEN** the answer is 5

#### Scenario: Disabled revisions stay disabled
- **GIVEN** `post` has a policy and revisions are disabled (0)
- **WHEN** core asks how many revisions to keep for a post
- **THEN** the answer is 0

### Requirement: Pruning on save
When a revision is saved, the system SHALL prune the revisions of its parent post. Saving an autosave SHALL NOT trigger pruning.

#### Scenario: Saving a post prunes its revisions
- **GIVEN** the default policy is `keep_last: 2`
- **WHEN** a post is updated four times with different content
- **THEN** two revisions remain
- **AND** the newest one holds the latest content

#### Scenario: Saving an autosave does not prune
- **GIVEN** the default policy is `keep_last: 1` and a post with two old revisions
- **WHEN** an autosave of that post is saved
- **THEN** both revisions remain

#### Scenario: Post type without policy is left untouched
- **GIVEN** no policy applies to `post`
- **WHEN** a post with two revisions is pruned
- **THEN** nothing is reported and both revisions remain

### Requirement: Policy of the parent post type
The policy applied to a post's revisions SHALL be the policy of the parent post type.

#### Scenario: Page revisions follow the page policy
- **GIVEN** `default` is `keep_last: 1` and `page` is `keep_last: 3`
- **WHEN** a page with three revisions is pruned
- **THEN** the three revisions remain

### Requirement: Autosaves are excluded
Autosaves SHALL NOT be counted by any rule nor deleted. A revision is an autosave when its name starts with `{parent ID}-autosave`, as `wp_is_post_autosave()` decides, including legacy autosaves without a `-v1` suffix.

#### Scenario: Old autosave survives pruning
- **GIVEN** the default policy is `keep_last: 1`
- **AND** a post with a 90-day-old autosave and two revisions
- **WHEN** the post is pruned
- **THEN** the autosave and the newest revision remain

#### Scenario: Legacy autosave survives pruning
- **GIVEN** the default policy is `keep_last: 1`
- **AND** a post with a 90-day-old autosave named `{parent ID}-autosave`, without suffix, and two revisions
- **WHEN** the post is pruned
- **THEN** the autosave and the newest revision remain

### Requirement: Revisions without a valid date are kept
A revision whose creation date cannot be read SHALL be kept and SHALL NOT count towards any rule.

#### Scenario: Undated revision does not displace the newest
- **GIVEN** the default policy is `keep_last: 1`
- **AND** a revision with a zero `post_date_gmt`, a 30-day-old revision and a 1-hour-old revision
- **WHEN** the post is pruned
- **THEN** the undated revision and the 1-hour-old revision remain

### Requirement: Deletion through core
Revisions SHALL be deleted with `wp_delete_post_revision()`. A deletion that fails SHALL be reported as failed, not as deleted.

#### Scenario: Deleted revisions go through core
- **GIVEN** the default policy is `keep_last: 1` and a post with three revisions
- **WHEN** the post is pruned
- **THEN** the `wp_delete_post_revision` action fires twice
- **AND** the meta of the deleted revisions is removed

#### Scenario: Failed deletion is reported
- **GIVEN** the default policy is `keep_last: 1` and a deletion refused by the `pre_delete_post` filter
- **WHEN** a post with two revisions is pruned
- **THEN** the older revision is reported as failed and still exists

### Requirement: Dry run
In dry run, the system SHALL report the revisions it would keep and delete without deleting anything.

#### Scenario: Dry run reports without deleting
- **GIVEN** the default policy is `keep_last: 1` and a post with two revisions
- **WHEN** the post is pruned in dry run
- **THEN** the older revision is reported as deleted
- **AND** both revisions still exist

### Requirement: Only existing posts are pruned
Pruning SHALL do nothing for a missing post or for a revision passed as the parent.

#### Scenario: Missing post
- **WHEN** a post ID that does not exist is pruned
- **THEN** nothing is reported

#### Scenario: Revision passed as parent
- **WHEN** the ID of a revision is pruned as if it were a post
- **THEN** nothing is reported and nothing is deleted
