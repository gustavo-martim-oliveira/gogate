# Changelog

## [0.5.0] - 2026-12-29

### Added
- Per-Target live metrics for total, successful, errored and in-progress requests.
- Per-Target latency average and P50/P95/P99 percentiles in the Prometheus endpoint and persisted aggregates.
- Timeout, connection failure and failover counters for Targets.
- Target, route, upstream, attempts, failover and error fields in Gateway request logs.
- Persisted hourly Target metrics with configurable PostgreSQL/Redis retention settings.
- Combined Dashboard filters for period, Upstream, route, Target and HTTP status.
- Real Dashboard charts for traffic, HTTP codes and Target load distribution.
- Reproducible concurrent Weighted Round Robin and target metric test coverage.

### Changed
- Gateway request draining now uses Request ID-based replay protection and a Redis dead-letter queue.
- Health synchronization removes stale Target state and preserves administrative separation.
- Gateway request summaries are now recorded independently of route policy evaluation.

### Fixed
- Redis request-log replay and malformed payload handling no longer silently discard or spin indefinitely.
- Operational incident event deduplication uses the existing `event_id` migration consistently.
- Gateway request details now expose the selected Target and proxy diagnostics.

### Performance
- Prometheus Target samples are bounded in memory.
- Target metric aggregation is performed from persisted request logs in hourly buckets.

## [0.4.1] - 2026-12-29

### Added
- Individual Target management for activation, editing, manual connectivity checks, and target-level settings.
- Persisted target-level Rate Limiting policies propagated through Gateway snapshots.
- Target and route Rate Limiting enforcement with Redis-backed counters.
- Explicit Weighted Round Robin handling in the Go router.
- Toastr notifications for administrative success, error, validation, and session feedback.
- Automatic dashboard polling through the existing Livewire component.

### Changed
- Target administrative state is managed independently from health/circuit state.
- Route and Target Rate Limiting policies are cumulative: both applicable limits must pass.
- Dashboard refresh preserves the selected period and existing Livewire interaction state.

### Fixed
- Weighted Round Robin is now explicitly handled and covered by tests.
- Target configuration changes are included in deterministic snapshots and invalidated when values change.
- Administrative feedback no longer depends on a custom in-page alert implementation.

### Performance
- Dashboard metrics use the existing Livewire render cycle with a bounded 5-second polling interval.
