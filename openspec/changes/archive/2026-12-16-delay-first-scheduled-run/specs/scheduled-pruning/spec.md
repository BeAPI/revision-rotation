# Spec Delta

## MODIFIED Requirements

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
