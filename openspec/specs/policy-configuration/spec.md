# policy-configuration Specification

## Purpose

Resolve the retention policy of each post type from the site settings and code, so that a configuration mistake never widens deletion.

## Requirements

### Requirement: Opt-in activation
Without a resolved policy, the plugin SHALL leave a post type to native WordPress behaviour and SHALL NOT delete any of its revisions.

#### Scenario: Plugin activated without configuration
- **GIVEN** the option `revision_rotation_policies` does not exist
- **WHEN** the policy of `post` is resolved
- **THEN** no policy applies

#### Scenario: Option holding a non-array value
- **GIVEN** the option `revision_rotation_policies` holds a string
- **WHEN** the policy of `post` is resolved
- **THEN** no policy applies

### Requirement: Default and per post type policies
A post type SHALL use its entry under `post_types` when present, otherwise the `default` policy, otherwise no policy. An entry set to `false` SHALL leave the post type to native behaviour.

#### Scenario: Post type without entry uses the default
- **GIVEN** `default` is `keep_last: 7` and `page` has its own entry
- **WHEN** the policy of `post` is resolved
- **THEN** it keeps the 7 most recent revisions

#### Scenario: Post type entry overrides the default
- **GIVEN** `default` is `keep_last: 7` and `page` is `keep_last: 20`
- **WHEN** the policy of `page` is resolved
- **THEN** it keeps the 20 most recent revisions

#### Scenario: Post type entry set to false
- **GIVEN** `default` is `keep_last: 7` and `page` is `false`
- **WHEN** the policy of `page` is resolved
- **THEN** no policy applies

#### Scenario: Only listed post types are managed without default
- **GIVEN** no `default` and `page` is `keep_last: 3`
- **WHEN** the policies of `page` and `post` are resolved
- **THEN** `page` keeps 3 revisions and no policy applies to `post`

### Requirement: Strict validation
A policy SHALL accept only the rules `keep_last`, `keep_within_days`, `keep_daily`, `keep_weekly`, `keep_monthly` and `keep_yearly`, as non-negative integers or digit strings, with `keep_last` at least 1. A missing rule SHALL default to 1 for `keep_last` and 0 otherwise. An invalid policy SHALL be ignored and reported with `_doing_it_wrong()`.

#### Scenario: Missing rules take their defaults
- **WHEN** an empty policy is configured
- **THEN** it keeps only the newest revision

#### Scenario: Numeric strings are accepted
- **WHEN** a rule is configured as the string "12"
- **THEN** it is read as the integer 12
- **AND** the policy exports back to the same values as integers

#### Scenario: Unknown or misspelt rule is rejected
- **WHEN** a policy contains `keep_mothly` or `keep_hourly`
- **THEN** the policy is rejected

#### Scenario: Out of range value is rejected
- **WHEN** `keep_last` is 0, or any rule is negative
- **THEN** the policy is rejected

#### Scenario: Non integer value is rejected
- **WHEN** a rule is a float, a boolean or a non-numeric string
- **THEN** the policy is rejected

#### Scenario: Invalid policy never deletes
- **GIVEN** `default` is `keep_last: 0`
- **WHEN** the policy of `post` is resolved
- **THEN** no policy applies
- **AND** `_doing_it_wrong()` reports the invalid policy

### Requirement: Programmatic override
The `revision_rotation_policy` filter SHALL receive the resolved policy (or null) and the post type, and its return value SHALL decide the policy. Any value other than a `Policy` SHALL mean no policy.

#### Scenario: Filter sets a policy
- **GIVEN** a filter returning `keep_last: 3` for `product`
- **WHEN** the policy of `product` is resolved
- **THEN** it keeps the 3 most recent revisions

#### Scenario: Filter removes a policy
- **GIVEN** `default` is `keep_last: 7` and a filter returning null for `post`
- **WHEN** the policy of `post` is resolved
- **THEN** no policy applies

#### Scenario: Filter returns an unexpected value
- **GIVEN** a filter returning an array instead of a `Policy`
- **WHEN** the policy of `post` is resolved
- **THEN** no policy applies

### Requirement: Settings per site
On multisite, each site SHALL have its own `revision_rotation_policies` option, and uninstalling the plugin SHALL delete the option on every site.

#### Scenario: Sites of a network have independent policies
- **GIVEN** site A has `default: keep_last: 2` and site B has no configuration
- **WHEN** the policy of `post` is resolved on each site
- **THEN** site A keeps 2 revisions and no policy applies on site B

#### Scenario: Uninstall removes the settings
- **GIVEN** a single site with a configured policy
- **WHEN** the plugin is uninstalled
- **THEN** the option `revision_rotation_policies` no longer exists

#### Scenario: Uninstall removes the settings of every site
- **GIVEN** a network where two sites have a configured policy
- **WHEN** the plugin is uninstalled
- **THEN** the option no longer exists on either site
