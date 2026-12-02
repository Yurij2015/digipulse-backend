## Why

Flapping sites (e.g. intermittent `EOF` from a WAF or overloaded server) produce noisy "site down" → "site up" alert pairs roughly one check interval apart. Confirming an outage requires `failure_threshold` (default 3) consecutive failures, but a single successful check immediately clears the outage and sends a recovery alert. On the testing server on 2026-10-27, `cucowin.com` alone produced 21 alerts this way. Users perceive these as false alarms.

## What Changes

- A confirmed-down check configuration is considered recovered only after `recovery_threshold` consecutive successful (`up`) results instead of one.
- New per-configuration `recovery_threshold` setting (default `2`, minimum `1`), mirroring the existing `failure_threshold`. Setting it to `1` keeps today's behaviour.
- New `consecutive_successes` counter on each check configuration, tracking recovery progress: the current run of `up` results while the configuration is confirmed down. A `down` result resets it to `0`, and it stays `0` while the configuration is not confirmed down.
- The recovery (site up) alert is sent and `confirmed_down_at` is cleared only when the counter reaches `recovery_threshold`.
- No new down alert is sent while a configuration is confirmed down but not yet recovered (a `down` result during the recovery streak keeps the existing outage open).
- `recovery_threshold` is editable in the Filament admin next to `failure_threshold`.
- Unchanged: confirmation of an outage (`failure_threshold`), handling of failures that recover before confirmation, `slow` results (neutral – they neither advance nor reset counters), the per-result `last_status` and realtime `SiteStatusUpdated` broadcast (still reflect the raw latest result).

## Capabilities

### New Capabilities
- `monitoring/alert-state`: How monitoring results drive a check configuration's confirmed-down state and when down/recovery alerts are dispatched (failure confirmation threshold, recovery confirmation threshold, counters).

### Modified Capabilities
<!-- None: no specs exist yet in openspec/specs/. -->

## Impact

- **Database**: migration adding `consecutive_successes` (unsigned small int, default 0) and `recovery_threshold` (unsigned small int, default 2) to `site_check_configurations`.
- **Domain**: `ProcessMonitoringResult` (state computation and alert dispatch), `SiteRepositoryInterface::updateStatus` / `getConfigurationContext` signatures.
- **Infrastructure**: `EloquentSiteRepository`, `SiteCheckConfiguration` model (`$fillable`), Filament `ConfigurationsRelationManager`.
- **Tests**: `tests/Feature/ProcessMonitoringResultTest.php` (mock expectations change because of the new `updateStatus` argument), `tests/Feature/Console/ConsumeMonitorResultsTest.php`.
- **Go monitor**: no change; the `CheckResult` payload is unaffected.
- **User-visible**: recovery alerts arrive one check interval later (≈5–6 min with default settings) for genuine recoveries; flapping sites stop producing immediate down/up pairs.
