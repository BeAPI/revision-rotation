# Spec Delta

## ADDED Requirements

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
