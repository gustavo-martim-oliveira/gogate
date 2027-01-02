 [0.9.0] - 2027-01-02

### Added
- Trusted proxy configuration for safe client IP affinity behind proxies (X-Forwarded-For/X-Real-IP).
- Failback strategies (Immediate, Gradual, Manual) with manual target reintegration.
- Gateway support for failback strategy and manual reintegration timestamp propagation.
- Admin UI controls and translations (pt_BR, en, ru).

# Changelog

## [Unreleased]

### Added
- Visible Failback strategy selector in the Upstream create/edit form, with localized descriptions in pt_BR, en and ru.
- Manual Target reintegration action in the Upstream Target list when the Upstream uses the Manual strategy.
- Trusted Proxies configuration panel in the Upstreams administration screen, including CIDR/IP validation feedback and localized labels.
- Feature tests covering Failback UI persistence, Manual reintegration visibility and Trusted Proxies settings persistence.

### Changed
- Clarified the Gradual failback description: the current Gateway behavior waits for consecutive successful checks and a stabilization window; it does not yet progressively ramp traffic. True gradual traffic reintegration remains pending.
- Updated ROADMAP.md to distinguish implemented configuration plumbing from incomplete gradual traffic ramp-up and outstanding API Key scoping.


## [0.8.0] - 2027-01-01

### Added
- Granular per-API Client access policies (`api_client_policies` table, `ApiClientPolicy` model, `GatewayConfigBuilder` snapshot propagation, and Go `authorizeClient` enforcement) supporting allowed Upstreams, allowed Routes, allowed HTTP methods, and allowed path patterns (reusing `router.PathMatcher`).
- Deterministic fail-closed policy evaluation precedence in Go (`route/method` > `API Key auth + upstream inheritance` > `ApiClientPolicy` > `Redis rate limiting`), preserving backward compatibility for clients without active policies.
- Per-API Client consumption metrics in Go (`gogate_client_authenticated_requests_total`, `gogate_client_authorization_denied_total`, `gogate_client_requests_by_status_class_total`) and in Laravel (`gateway_client_metrics` table, `GatewayClientMetric` model, `GatewayClientMetricsAggregator`, `GatewayRequestLogAnalytics::clients()`, and Dashboard client filter/metrics).
- `block_reason` tracking on `gateway_request_logs` and `DrainGatewayRequestLogs` (`authorization_denied`, `rate_limit_exceeded`, `target_rate_limit_exceeded`).
- Complete `pt_BR`, `en`, and `ru` translations for API Client policies, block reasons, and client consumption metrics.
- Automated Go (`path_matcher_test.go`, `authorization_test.go`, `syncer_test.go`) and Laravel (`ApiClientAuthorizationPolicyTest.php`, `GatewayClientMetricsTest.php`) tests.
- Security and client policy documentation in `docs/SECURITY_CLIENT_POLICIES.md`.

## [0.7.1] - 2027-01-01

### Changed
- Completed operational Docker stack documentation in `docker/README.md` (prerequisites, manual `.env` workflow, startup ordering, initial `/install` flow, volumes, stop/restart, upgrade, backup/recovery, logs, troubleshooting, and basic maintenance).

### Fixed
- Removed automatic `.env.example` → `.env` copy from `docker/admin/entrypoint.sh` so startup strictly enforces the manual `.env` creation workflow and fails with a clear error message if `.env` is missing or mounted as a directory.

## [0.7.0] - 2027-01-01

### Added
- Enhanced Go Gateway `/metrics` Prometheus exposition format (`0.0.4`) with `gogate_active_connections`, `gogate_requests_successful_total`, `gogate_rate_limit_events_total`, `gogate_requests_by_status_class_total`, `gogate_request_duration_ms` histogram, deduplicated `# HELP`/`# TYPE` headers, and optional Bearer token protection (`GATEWAY_METRICS_TOKEN`).
- Non-blocking Go-to-Laravel operational event sender (`gateway/internal/observability/events.go`) and protected `POST /api/internal/gateway/events` endpoint.
- Encrypted `integration_settings` table and Observability & Integrations UI (Prometheus, OpenTelemetry OTLP config, Grafana reference).
- Slack notifications via Redis queue (`SlackNotifier`, `SendSlackNotificationJob`, `notification_deliveries` table, `/slack` UI) with encrypted webhook URL, severity/category filtering, flood protection, deduplication by `event_id`, and retries.
- PostgreSQL `pg_dump` backup module (`database_backups`, `DatabaseBackupService`, `CreateDatabaseBackupJob`, `BackupDownloadController`, `/backups` UI) supporting all 4 combinations of Request Logs and Audit Logs inclusion while preserving table schemas via `--exclude-table-data`.
- Streaming filtered data export module (`data_exports`, `DataExportService`, `GenerateDataExportJob`, `ExportDownloadController`, `/exports` UI) supporting CSV and JSON for Request Logs, Audit Logs, and Routes.
- New Spatie permissions (`integrations.manage`, `slack.manage`, `backups.create`, `backups.download`, `backups.delete`, `exports.request_logs`, `exports.audit_logs`, `exports.routes`).
- Full `pt_BR`, `en`, and `ru` translations for all new modules and navigation items.
- Operational documentation in `docs/OBSERVABILITY_BACKUP_EXPORTS.md`.
- Feature tests in `ObservabilitySlackBackupExportTest`.

### Changed
- Added `postgresql-client` to `docker/admin/Dockerfile` and `docker/reverb/Dockerfile` for `pg_dump`/`psql` availability.
- Updated `IncidentRecorder` to also dispatch `SendSlackNotificationJob` on newly opened incidents.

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
