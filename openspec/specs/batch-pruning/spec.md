# batch-pruning Specification

## Purpose

Apply retention policies to the revisions already stored on a site, in bounded batches, from WP-CLI (`wp revision-rotation prune`).

## Requirements

### Requirement: Batch processing of existing content
The system SHALL visit every parent post having revisions, in batches of `--batch-size` parents read by ascending ID cursor, and SHALL prune each one with its post type policy. `--post_type` and `--post_id` SHALL restrict the selection.

#### Scenario: Every managed post type is processed
- **GIVEN** `post` has a policy and `page` is set to `false`
- **AND** posts and pages with revisions
- **WHEN** all content is pruned
- **THEN** posts are pruned and reported
- **AND** pages are neither pruned nor reported

#### Scenario: Restricted to one post type
- **GIVEN** `post` and `page` both have a policy
- **WHEN** the content is pruned with `--post_type=page`
- **THEN** only pages are pruned

#### Scenario: Restricted to one post
- **WHEN** the content is pruned with `--post_id` of one post
- **THEN** only that post is pruned

#### Scenario: Batches do not skip posts while deleting
- **GIVEN** three posts with old revisions
- **WHEN** the content is pruned with `--batch-size=1`
- **THEN** the three posts are pruned

### Requirement: Input validation
The command SHALL refuse to run, without deleting anything, when the batch size is not a strictly positive integer, `--post_id` is given but is not a strictly positive integer, `--post_type` is given but empty, the post does not exist, the post does not match `--post_type`, or `--post_type` has no policy. An empty or malformed restriction SHALL never widen the run to every post.

#### Scenario: Batch size below one
- **WHEN** the batch size is 0
- **THEN** the run is refused

#### Scenario: Malformed post ID
- **WHEN** `--post_id` is empty, `0`, negative, non-numeric or a bare flag
- **THEN** the run is refused

#### Scenario: Empty post type
- **WHEN** `--post_type` is empty or a bare flag
- **THEN** the run is refused

#### Scenario: Batch size not an integer
- **WHEN** the batch size is `1.5` or `1e3`
- **THEN** the run is refused

#### Scenario: Unknown post
- **WHEN** `--post_id` does not exist
- **THEN** the run is refused

#### Scenario: Post of another post type
- **WHEN** `--post_id` is a page and `--post_type=post`
- **THEN** the run is refused

#### Scenario: Post type without policy
- **WHEN** `--post_type=page` and `page` has no policy
- **THEN** the run is refused

### Requirement: Summary per post type
The system SHALL report, per post type, the number of posts, revisions, kept, deleted and failed revisions, and the command SHALL exit with an error when any deletion failed.

#### Scenario: Totals per post type
- **GIVEN** the default policy is `keep_last: 1` and two posts with three revisions each
- **WHEN** all content is pruned
- **THEN** the report for `post` shows 2 posts, 6 revisions, 2 kept, 4 deleted and 0 failed

#### Scenario: Dry run summary deletes nothing
- **GIVEN** the default policy is `keep_last: 1` and a post with three revisions
- **WHEN** all content is pruned in dry run
- **THEN** the report shows 2 deleted
- **AND** the three revisions still exist

#### Scenario: Failed deletions are counted
- **GIVEN** deletions refused by the `pre_delete_post` filter
- **WHEN** all content is pruned
- **THEN** the report counts the refused deletions as failed

### Requirement: Resumable batch runs
Batch pruning SHALL accept a starting cursor and visit only parents with a higher ID, SHALL stop as soon as a stop condition returns true after a post, and SHALL expose the last visited parent and whether the pass reached the end.

#### Scenario: Start after a cursor
- **GIVEN** three posts with revisions
- **WHEN** batch pruning starts after the ID of the first post
- **THEN** only the second and third posts are visited

#### Scenario: Stop condition ends the run early
- **GIVEN** three posts with revisions
- **WHEN** the stop condition returns true after the first post
- **THEN** only the first post is visited
- **AND** the last visited parent is the first post and the pass is not complete

#### Scenario: Pass reaches the end
- **GIVEN** three posts with revisions and no stop condition
- **WHEN** batch pruning runs
- **THEN** the pass is complete
