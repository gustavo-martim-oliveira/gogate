<?php

return [
    'title' => 'Уведомления Slack',
    'description' => 'Получайте операционные оповещения GoGate в Slack асинхронно через очередь Laravel.',
    'configuration' => 'Конфигурация',
    'enabled' => 'Интеграция Slack включена',
    'webhook_url' => 'Incoming Webhook URL',
    'webhook_encrypted_hint' => 'Шифруется при хранении. Полный URL никогда не отображается повторно.',
    'min_severity' => 'Минимальная критичность',
    'throttle_seconds' => 'Окно защиты от флуда (с)',
    'categories' => 'Категории событий',
    'send_test' => 'Отправить тест',
    'saved' => 'Настройки Slack успешно сохранены.',
    'configure_first' => 'Включите интеграцию и укажите корректный Webhook URL перед отправкой теста.',
    'test_dispatched' => 'Тестовое уведомление поставлено в очередь.',
    'recent_deliveries' => 'Последние отправки',
    'no_deliveries' => 'Отправок пока нет.',
    'event' => 'Событие',
    'error' => 'Ошибка',
    'date' => 'Дата',
];
