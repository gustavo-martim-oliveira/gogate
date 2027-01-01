<?php

return [
    'title' => 'Database Backups',
    'description' => 'Generate complete PostgreSQL backups using pg_dump with options to omit log data while preserving schema.',
    'new_backup' => 'New backup',
    'include_request_logs' => 'Include Request Logs',
    'include_audit_logs' => 'Include Audit Logs',
    'schema_hint' => 'Even when excluded, tables preserve schema, indexes, and constraints (--exclude-table-data).',
    'generate' => 'Generate backup',
    'queued' => 'Backup :name queued for execution.',
    'deleted' => 'Backup :name deleted successfully.',
    'history' => 'Backup history',
    'empty' => 'No backups generated yet.',
    'file' => 'File',
    'mode' => 'Scope',
    'size' => 'Size',
    'created_at' => 'Created at',
    'download' => 'Download',
    'modes' => [
        'complete' => 'Complete',
        'without_request_logs' => 'Without Request Logs',
        'without_audit_logs' => 'Without Audit Logs',
        'without_both' => 'Without logs (core)',
    ],
    'status' => [
        'queued' => 'Queued',
        'running' => 'Running',
        'processing' => 'Processing',
        'completed' => 'Completed',
        'failed' => 'Failed',
    ],
];
