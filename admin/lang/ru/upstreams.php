<?php
return [
    'title' => 'Upstreams и Targets', 'edit_upstream' => 'Изменить Upstream', 'new_upstream' => 'Новый Upstream',
    'name' => 'Название', 'algorithm' => 'Алгоритм балансировки', 'description' => 'Описание',
    'optional_notes' => 'Необязательные заметки о службе', 'active' => 'Upstream активен', 'require_api_key' => 'Требовать API-ключ',
    'require_hint' => 'При включении все маршруты этого Upstream требуют действительный API-ключ.',
    'add_target' => 'Добавить Target', 'add_target_instance' => 'Добавить экземпляр Target',
    'select_upstream' => 'Выберите Upstream...', 'target_url' => 'URL Target',
    'weight' => 'Вес', 'priority' => 'Приоритет', 'initially_healthy' => 'Изначально исправен',
    'target_enabled' => 'Target включён', 'edit_target' => 'Изменить Target',
    'individual_rate_limit' => 'Индивидуальное ограничение Target', 'cumulative_hint' => 'Политики маршрута и Target суммируются: запрос должен пройти оба ограничения.',
    'configured' => 'Настроенные Upstreams', 'empty' => 'Upstreams ещё не создан.',
    'no_targets' => 'Targets не зарегистрированы — маршруты не смогут пересылать сюда запросы.',
    'protected' => 'Защищён', 'public' => 'Публичный', 'confirm_delete' => 'Подтвердить удаление',
    'algorithms' => [
        'round_robin' => 'Round Robin', 'weighted_round_robin' => 'Weighted Round Robin',
        'least_connections' => 'Least Connections', 'random' => 'Случайный',
        'weighted_random' => 'Weighted Random', 'consistent_hash' => 'Consistent Hash',
    ],
    'algorithm_descriptions' => [
        'round_robin' => 'Последовательно распределяет запросы между исправными Targets.',
        'weighted_round_robin' => 'Распределяет запросы пропорционально настроенным весам.',
        'least_connections' => 'Выбирает Target с наименьшим числом активных запросов.',
        'random' => 'Случайно выбирает один из исправных Targets.',
        'weighted_random' => 'Случайно выбирает Target пропорционально его весу.',
        'ip_hash' => 'Сохраняет привязку нормализованного IP-адреса к одному Target.',
        'consistent_hash' => 'Использует согласованное хеширование для ограничения перераспределения при изменении Targets.',
    ],
];
