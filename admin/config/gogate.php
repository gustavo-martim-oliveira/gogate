<?php

return [
    'version' => '0.9.0',
    'locale' => env('APP_LOCALE', 'pt_BR'),
    'target_metrics_retention_days' => (int) env('GOGATE_TARGET_METRICS_RETENTION_DAYS', 30),
    'client_metrics_retention_days' => (int) env('GOGATE_CLIENT_METRICS_RETENTION_DAYS', 30),
    'request_log_retention_days' => (int) env('GOGATE_REQUEST_LOG_RETENTION_DAYS', 30),
    'pg_dump_binary' => env('GOGATE_PG_DUMP_BINARY', 'pg_dump'),
];
