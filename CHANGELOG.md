# Changelog

## [0.6.1] - 2027-01-01

### Added
- Shared `authorizePermission` and `authorizeAnyPermission` helpers in `AuthorizesAdminActions` trait for consistent Livewire ACL enforcement.
- Regression test in `AclInfrastructureTest` verifying that a `Viewer` user with `is_admin = true` remains restricted to read-only permissions.

### Changed
- Enforced Spatie permissions directly inside Livewire actions (`mount`, `render`, and mutations) across Dashboard, Routes, Upstreams/Targets, API Clients, API Keys, Rate Limits, Incidents, Audit Logs, and Users.
- Wrapped administrative forms and action buttons in Blade views with `@can` directives matching each module's permissions.
- Updated `gogate.incidents` broadcast channel authorization to check `incidents.manage` permission instead of hardcoded role names.
- Updated `access-admin` gate and login check to support custom roles via `$user->roles()->exists()`.

### Fixed
- Fixed critical ACL bypass where `Gate::before` granted full access to any user with `is_admin = true` even when assigned a restricted role like `Viewer`. Full-access bypass now applies only to `Super Admin` or legacy/bootstrap admin users with no assigned role.
- Fixed `Users/Index::save()` to require `users.update` when editing and `users.create` when creating, instead of accepting either permission for both operations.
- Fixed `Users/Index::mount()` to require `users.view`.

## [0.6.0] - 2026-12-29

### Added
- Brazilian Portuguese, English and Russian locale support through native Laravel translation files.
- Language selection as the first installer step, before database configuration.
- Global language persistence in installation state and individual user locale preference.
- Locale switching in administrative, guest and installer layouts.
- Locale resolver middleware and locale update route.
- Automated locale, UTF-8, Cyrillic, preference and installer coverage tests.
- Contributing, security, support and code-of-conduct documentation.
- GitHub bug, feature request and Pull Request templates.

### Changed
- Application default locale is now Brazilian Portuguese.
- Installer flow now has 8 steps: language, requirements, database, administrator, services, migrations, initial data and completion.
- Administrative navigation and authentication surfaces use translated labels.
- Environment templates now default to `pt_BR`.

### Fixed
- Existing installer state is migrated safely to the new language-first step order.
- Individual user locale preference takes precedence over global and session fallback values.

### Documentation
- README and component documentation updated for v0.6.0 and supported languages.
- Community contribution and vulnerability reporting guidance added.
- License status explicitly documented as pending; no license was selected automatically.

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
