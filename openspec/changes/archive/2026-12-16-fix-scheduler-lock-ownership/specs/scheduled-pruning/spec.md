# Spec Delta

## MODIFIED Requirements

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
