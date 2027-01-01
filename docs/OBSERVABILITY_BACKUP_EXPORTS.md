# GoGate — Observability, Slack Notifications, Backups & Data Exports

## 1. Prometheus Scrape Configuration

GoGate Gateway exposes `/metrics` in official Prometheus exposition format (`0.0.4`).

If `GATEWAY_METRICS_TOKEN` is set on the Gateway, scrape requests must include `Authorization: Bearer <token>`.

```yaml
global:
  scrape_interval: 15s

scrape_configs:
  - job_name: gogate-gateway
    metrics_path: /metrics
    # authorization:
    #   credentials: "<GATEWAY_METRICS_TOKEN>"
    static_configs:
      - targets: ["gateway:8080"]
```

### Exposed Metrics

- `gogate_gateway_up` (gauge)
- `gogate_active_connections` (gauge)
- `gogate_requests_total` (counter)
- `gogate_requests_successful_total` (counter)
- `gogate_request_errors_total` (counter)
- `gogate_rate_limit_events_total` (counter)
- `gogate_requests_by_status_class_total{class="2xx|3xx|4xx|5xx"}` (counter)
- `gogate_request_duration_ms` (histogram: `10, 25, 50, 100, 250, 500, 1000, 2500, 5000, 10000, +Inf`)
- Per-target metrics (`target` label): requests, successful, errors, in_progress, timeouts, connection_failures, failover_attempts, latency avg/min/max/p50/p95/p99, healthy, circuit_open.

## 2. Grafana & OpenTelemetry (OTLP)

- **Metrics**: configure a Prometheus data source pointing to the Prometheus server scraping GoGate `/metrics`.
- **Logs**: collect GoGate Gateway structured JSON logs from stdout via Promtail/Alloy and query them in Grafana using a **Loki** data source.
- **OpenTelemetry**: the Control Plane stores OTLP endpoint, protocol (`http/protobuf` or `grpc`), traces/logs toggles, and an encrypted optional API key in `integration_settings`.
  - To avoid duplicating Prometheus metrics or bloating `gateway/go.mod`, native Go OTLP trace/log SDK exporters are planned as the next step; the Control Plane configuration is already in place.

## 3. Slack Notifications

Flow:

1. Go Gateway detects operational errors (`5xx` internal errors, failovers) and emits them asynchronously to `POST /api/internal/gateway/events` with header `X-GoGate-Token` (never calls Slack directly and never blocks proxy traffic).
2. Laravel validates the event, records/updates the incident via `IncidentRecorder`, and dispatches `SendSlackNotificationJob` on the Redis queue.
3. `SlackNotifier` applies:
   - Encrypted Incoming Webhook URL at rest (`integration_settings.secret`).
   - Category and minimum severity filtering (`info`, `warning`, `critical`).
   - Deduplication by `event_id`.
   - Flood protection via Redis `RateLimiter` (`throttle_seconds`).
   - Retry handling (`tries = 3`, backoff `10s / 60s / 180s`) for HTTP `429` and `5xx`.

## 4. PostgreSQL Backups & Restoration

Backups are executed asynchronously via `CreateDatabaseBackupJob` using `pg_dump` (`--format=plain --no-owner --no-privileges`) and stored in `storage/app/private/backups/` (outside `public/`).

When Request Logs or Audit Logs are excluded, GoGate passes:
- `--exclude-table-data=public.gateway_request_logs`
- `--exclude-table-data=public.audit_logs`

This preserves the full database schema, relationships, indexes, constraints, and sequences while omitting only the log table rows.

### Restoring a Backup

```bash
# Always test restoration against a separate database first!
psql -h <host> -p <port> -U <user> -d <target_db> -f gogate-backup-full-YYYYMMDD-HHMMSS.sql
```

> Both `docker/admin/Dockerfile` and `docker/reverb/Dockerfile` include `postgresql-client` so `pg_dump` and `psql` are available after rebuilding the images.

## 5. Filtered Data Exports

Exports run asynchronously via `GenerateDataExportJob` using streaming Eloquent cursors (`cursor()`) to avoid loading large datasets into memory:

- **Request Logs** (`exports.request_logs`): date range, method, status, route, upstream, target, API client, errors only.
- **Audit Logs** (`exports.audit_logs`): date range, user, action, resource type (sensitive metadata keys are redacted).
- **Routes** (`exports.routes`): search (name/path), HTTP method, upstream, active status.

Formats: **CSV** and **JSON**. Files are stored privately in `storage/app/private/exports/` and served through `ExportDownloadController` with per-type permission checks and audit trail logging.

## 6. New Spatie Permissions

- `integrations.manage`
- `slack.manage`
- `backups.create`, `backups.download`, `backups.delete`
- `exports.request_logs`, `exports.audit_logs`, `exports.routes`
