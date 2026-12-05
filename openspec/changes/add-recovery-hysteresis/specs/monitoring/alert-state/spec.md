## Purpose

Defines how incoming monitoring results drive a check configuration's confirmed-down state and when site down and site recovery alerts are dispatched, so that transient failures and flapping sites do not produce noisy alerts.

## ADDED Requirements

### Requirement: Outage confirmation threshold
The system SHALL consider a check configuration confirmed down only after it has received `failure_threshold` consecutive `down` results, and SHALL send exactly one down alert at the moment the configuration first becomes confirmed down. `failure_threshold` defaults to 3 and is configurable per check configuration.

#### Scenario: Failure below threshold
- **WHEN** a configuration with `failure_threshold` 3 that is not confirmed down receives its first or second consecutive `down` result
- **THEN** the consecutive failure count increases by one
- **AND** no down alert is sent

#### Scenario: Threshold reached
- **WHEN** a configuration with `failure_threshold` 3 that is not confirmed down receives its third consecutive `down` result
- **THEN** the configuration becomes confirmed down
- **AND** one down alert is sent

#### Scenario: Further failures while confirmed down
- **WHEN** a configuration that is already confirmed down receives another `down` result
- **THEN** no additional down alert is sent

#### Scenario: Recovery before confirmation
- **WHEN** a configuration that is not confirmed down but has one or more consecutive failures receives an `up` result
- **THEN** the consecutive failure count resets to 0
- **AND** no alert is sent

### Requirement: Recovery confirmation threshold
The system SHALL consider a confirmed-down check configuration recovered only after it has received `recovery_threshold` consecutive `up` results, and SHALL send exactly one recovery alert at that moment. `recovery_threshold` defaults to 2, has a minimum of 1, and is configurable per check configuration. Until recovery is confirmed, the configuration SHALL remain confirmed down.

#### Scenario: First success after confirmed outage
- **WHEN** a confirmed-down configuration with `recovery_threshold` 2 receives one `up` result
- **THEN** the configuration remains confirmed down
- **AND** no recovery alert is sent

#### Scenario: Recovery threshold reached
- **WHEN** a confirmed-down configuration with `recovery_threshold` 2 receives a second consecutive `up` result
- **THEN** the configuration is no longer confirmed down
- **AND** one recovery alert is sent
- **AND** the consecutive success count resets to 0

#### Scenario: Failure interrupts recovery
- **WHEN** a confirmed-down configuration has received one `up` result and then receives a `down` result
- **THEN** the consecutive success count resets to 0
- **AND** the configuration remains confirmed down
- **AND** no down alert and no recovery alert is sent

#### Scenario: Immediate recovery when threshold is 1
- **WHEN** a confirmed-down configuration with `recovery_threshold` 1 receives one `up` result
- **THEN** the configuration is no longer confirmed down
- **AND** one recovery alert is sent

#### Scenario: Successes are not counted outside an outage
- **WHEN** a configuration that is not confirmed down receives `up` results
- **THEN** its consecutive success count stays 0

### Requirement: Slow results are neutral
A `slow` result SHALL NOT change the consecutive failure count, the consecutive success count, or the confirmed-down state, and SHALL NOT trigger any alert.

#### Scenario: Slow result during recovery
- **WHEN** a confirmed-down configuration with `recovery_threshold` 2 receives `up`, then `slow`, then `up`
- **THEN** the configuration is no longer confirmed down after the second `up`
- **AND** exactly one recovery alert is sent

### Requirement: Latest status reflects the raw result
The configuration's latest status and the realtime status broadcast SHALL always reflect the most recent raw result (`up`, `down`, or `slow`), independent of the confirmed-down state.

#### Scenario: Up result while still confirmed down
- **WHEN** a confirmed-down configuration with `recovery_threshold` 2 receives one `up` result
- **THEN** the configuration's latest status is `up`
- **AND** a realtime status update with status `up` is broadcast
