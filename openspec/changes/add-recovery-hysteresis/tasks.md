## 1. Data model

- [ ] 1.1 Create migration adding `consecutive_successes` (unsignedSmallInteger, default 0) and `recovery_threshold` (unsignedSmallInteger, default 2) after `failure_threshold` on `site_check_configurations`, with a `down()` that drops both; verify by reading the generated file (do NOT run `migrate` without explicit user approval)
- [ ] 1.2 Add both columns to `SiteCheckConfiguration::$fillable` and to its factory defaults if the factory sets `failure_threshold`; verify with `grep`

## 2. Repository contract

- [ ] 2.1 Add `int $consecutiveSuccesses` to `SiteRepositoryInterface::updateStatus()` and update the docblock; verify all implementations/callers are found with `grep -rn "updateStatus(" app tests`
- [ ] 2.2 Update `EloquentSiteRepository::updateStatus()` to persist `consecutive_successes`, and `getConfigurationContext()` to select and return `consecutive_successes` (`?? 0`) and `recovery_threshold` (`?? 2`), updating the `@return` array shape; verify via the feature test in 4.3

## 3. Use case logic

- [ ] 3.1 Add `DEFAULT_RECOVERY_THRESHOLD = 2` and rework `ProcessMonitoringResult::computeFailureState()` to return `[failures, successes, confirmedDownAt]` per the transition table in design.md; verify with unit tests in 4.1
- [ ] 3.2 Change `dispatchAlerts()` so the recovery alert fires only when `confirmed_down_at` transitions from set to null; add an info log for "up during outage, recovery N/threshold" and keep the existing logs; verify with unit tests in 4.1
- [ ] 3.3 Pass the new counter through `execute()` → `updateStatus()`; verify `snip -- vendor/bin/sail artisan test --compact --filter=ProcessMonitoringResult` passes

## 4. Tests

- [ ] 4.1 Update `tests/Feature/ProcessMonitoringResultTest.php`: add `consecutive_successes`/`recovery_threshold` to the base context, add the new `updateStatus` argument to all existing expectations, and change "sends a recovery alert when site comes up after a confirmed down" to start from `consecutive_successes = 1`; verify the file passes
- [ ] 4.2 Add unit tests for each spec scenario: first success keeps outage open with no alert; second success recovers and alerts once; `down` mid-recovery resets successes without any alert; `recovery_threshold = 1` recovers immediately; `up` outside an outage keeps successes 0; `up`→`slow`→`up` recovers; raw `up` during outage still broadcasts `SiteStatusUpdated` with `up`; verify all pass
- [ ] 4.3 Add a `ConsumeMonitorResultsTest` feature test with a real DB row confirmed down (`recovery_threshold` 2): first `up` payload sends no notification and leaves `confirmed_down_at` set with `consecutive_successes` 1; second `up` sends `SiteUpNotification` and clears it; verify with `--filter=ConsumeMonitorResults`

## 5. Admin UI

- [ ] 5.1 Add a `recovery_threshold` `TextInput` (numeric, default 2, min 1, helper "Consecutive successful checks before a recovery alert is sent.") next to `failure_threshold` in `ConfigurationsRelationManager`; verify the form renders by loading the site's configurations tab or via an existing Filament test if present

## 6. Finish

- [ ] 6.1 Run `snip -- vendor/bin/sail bin pint --dirty --format agent` and the full suite `snip -- vendor/bin/sail artisan test --compact`; verify both are clean
