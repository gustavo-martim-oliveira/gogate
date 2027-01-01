<?php

return [
    'title' => 'Резервные копии базы данных',
    'description' => 'Создавайте полные резервные копии PostgreSQL через pg_dump с возможностью исключить данные логов, сохранив схему.',
    'new_backup' => 'Новая копия',
    'include_request_logs' => 'Включить Request Logs',
    'include_audit_logs' => 'Включить Audit Logs',
    'schema_hint' => 'Даже при исключении данных сохраняются схема, индексы и ограничения (--exclude-table-data).',
    'generate' => 'Создать копию',
    'queued' => 'Копия :name поставлена в очередь.',
    'deleted' => 'Копия :name успешно удалена.',
    'history' => 'История резервных копий',
    'empty' => 'Резервные копии ещё не создавались.',
    'file' => 'Файл',
    'mode' => 'Состав',
    'size' => 'Размер',
    'created_at' => 'Создано',
    'download' => 'Скачать',
    'modes' => [
        'complete' => 'Полная',
        'without_request_logs' => 'Без Request Logs',
        'without_audit_logs' => 'Без Audit Logs',
        'without_both' => 'Без логов (core)',
    ],
    'status' => [
        'queued' => 'В очереди',
        'running' => 'Выполняется',
        'processing' => 'Обработка',
        'completed' => 'Готово',
        'failed' => 'Ошибка',
    ],
];
