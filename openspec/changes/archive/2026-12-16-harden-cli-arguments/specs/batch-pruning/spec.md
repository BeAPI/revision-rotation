# Spec Delta

## MODIFIED Requirements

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
