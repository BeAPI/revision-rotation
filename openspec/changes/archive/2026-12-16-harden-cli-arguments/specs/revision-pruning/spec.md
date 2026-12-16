# Spec Delta

## MODIFIED Requirements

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
