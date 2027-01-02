<?php

return [
    'title' => 'Журналы запросов Gateway', 'description' => 'Реальные записи, сохранённые в истории Gateway.',
    'total' => 'Всего', 'success' => 'Успешно', 'errors' => 'Ошибки', 'error_rate' => 'Доля ошибок',
    'average_latency' => 'Средняя задержка', 'requests_by_interval' => 'Запросы по интервалам',
    'no_period_records' => 'Нет записей за выбранный период.', 'http_codes' => 'HTTP-коды',
    'http_methods' => 'HTTP-методы', 'requests_by_upstream' => 'Запросы по Upstream',
    'all_methods' => 'Все методы', 'route' => 'Маршрут', 'api_client' => 'API-клиент',
    'only_errors' => 'Только ошибки', 'only_failover' => 'Только Failover',
    'no_filters_records' => 'По выбранным фильтрам запросы не найдены.',
    'method' => 'Метод', 'request_path' => 'Запрошенный путь', 'http_status' => 'HTTP-статус',
    'origin_ip' => 'Исходный IP', 'details' => 'Сведения о запросе',
    'failover_history' => 'История Failover', 'no_failover' => 'С этим запросом не связано событий Failover.',
    'block_reason' => 'Причина блокировки',
    'block_reason_authorization_denied' => 'Запрещено политикой API-клиента',
    'block_reason_rate_limit_exceeded' => 'Превышен лимит запросов',
    'block_reason_target_rate_limit_exceeded' => 'Превышен лимит запросов к Target',
    'block_reason_blocked' => 'Заблокировано Gateway',
];
