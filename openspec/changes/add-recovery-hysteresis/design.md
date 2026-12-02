## Context

`ProcessMonitoringResult` keeps per-configuration failure state in `site_check_configurations` (`consecutive_failures`, `confirmed_down_at`, `failure_threshold`). It reads that state with `SiteRepositoryInterface::getConfigurationContext()` (a `lockForUpdate` row inside a transaction), computes the new state in `computeFailureState()`, writes it with `updateStatus()`, then decides on alerts in `dispatchAlerts()`. Recovery today is any single `up` while `confirmed_down_at` is set. `NotificationService` additionally dedups alerts per site (1 h for down, 5 min for up); that layer is untouched.

## Goals / Non-Goals

**Goals:**
- Add recovery confirmation as a symmetric counterpart to the existing failure confirmation, keeping all decision logic inside `ProcessMonitoringResult`.
- Keep the change additive and backward compatible: `recovery_threshold = 1` reproduces current behaviour exactly.

**Non-Goals:**
- Retries/re-checks in the Go monitor (separate change in the `monitor` repo).
- "N failures out of last M" windows or flap detection; per-site (cross-configuration) aggregation of alert state.
- Changing ping-specific thresholds or user-facing (non-admin) settings UI/API for thresholds.

## Decisions

**1. Per-configuration `recovery_threshold` column (default 2), not a global config value.**
Mirrors `failure_threshold`, so both live in the same row, are read by the same locked query, and are edited in the same Filament form. A global `config()` value was simpler but would make the two thresholds behave inconsistently and prevent tuning noisy sites individually.

**2. `consecutive_successes` counts only while confirmed down.**
Outside an outage the counter is always written as 0. Counting every `up` would grow without bound (an `unsignedSmallInteger` overflows after ~45 days of 1-minute checks) and carries no meaning when there is nothing to recover from. It is reset to 0 on any `down`, and on confirmed recovery.

**3. State transition table (computed in `computeFailureState`, which now returns failures, successes, confirmedDownAt):**

| Incoming | Confirmed down? | failures | successes | confirmed_down_at | Alert |
|---|---|---|---|---|---|
| `down` | no | +1 | 0 | set if failures ≥ failure_threshold | down, if just set |
| `down` | yes | +1 | 0 | kept | none |
| `up` | no | 0 | 0 | null | none |
| `up` | yes, successes+1 < recovery_threshold | 0 | +1 | kept | none |
| `up` | yes, successes+1 ≥ recovery_threshold | 0 | 0 | null | recovery |
| `slow` | any | kept | kept | kept | none |

`up` while still confirmed down resets `consecutive_failures` to 0 to keep its meaning ("current run of failures"); the outage stays open via `confirmed_down_at`, so a later `down` does not re-alert.

**4. Recovery alert trigger becomes "confirmed_down_at was set and is now cleared"**, the same "state edge" style already used for the down alert ("was null, now set"). `dispatchAlerts()` receives the new `confirmedDownAt` and compares with `$context['confirmed_down_at']` instead of checking the raw `up` status. The "recovered before confirmation" info log is kept; a new info log records "up during outage, recovery N/threshold".

**5. Repository contract:** `updateStatus()` gains an `int $consecutiveSuccesses` parameter; `getConfigurationContext()` additionally returns `consecutive_successes` and `recovery_threshold` (with `?? 0` / `?? 2` fallbacks like the existing `failure_threshold ?? 3`). A `DEFAULT_RECOVERY_THRESHOLD = 2` constant sits next to `DEFAULT_FAILURE_THRESHOLD`.

## Risks / Trade-offs

- [Genuine recoveries are reported one check interval later (~5–6 min)] → acceptable cost; `recovery_threshold = 1` per configuration restores immediate recovery where needed.
- [Site with intermittent failures may stay "confirmed down" for a long time, with no new alerts] → intended: one outage, one down alert, one recovery alert. `last_status` and realtime broadcasts still show the raw result, so the dashboard is not stale.
- [Mock-based tests assert exact `updateStatus` arguments] → all existing expectations need the extra argument; covered in tasks.

## Migration Plan

1. Additive migration: `consecutive_successes` (unsignedSmallInteger, default 0) and `recovery_threshold` (unsignedSmallInteger, default 2) after `failure_threshold`. Existing rows get defaults; configurations already confirmed down at deploy time simply need 2 successes to recover.
2. Deploy code in the same release (code relies on the `??` fallbacks only defensively).
3. Rollback: revert code, then roll back the migration (drops both columns). With reverted code, any configuration left confirmed down recovers on its next `up` as before.
