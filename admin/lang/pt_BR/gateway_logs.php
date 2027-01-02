<?php

return [
    'title' => 'Logs de requisições do Gateway', 'description' => 'Registros reais armazenados no histórico do Gateway.',
    'total' => 'Total', 'success' => 'Sucesso', 'errors' => 'Erros', 'error_rate' => 'Taxa de erro',
    'average_latency' => 'Latência média', 'requests_by_interval' => 'Requisições por intervalo',
    'no_period_records' => 'Nenhum registro no período selecionado.', 'http_codes' => 'Códigos HTTP',
    'http_methods' => 'Métodos HTTP', 'requests_by_upstream' => 'Requisições por Upstream',
    'all_methods' => 'Todos os métodos', 'route' => 'Rota', 'api_client' => 'API Client',
    'only_errors' => 'Somente erros', 'only_failover' => 'Somente Failover',
    'no_filters_records' => 'Nenhuma requisição encontrada para os filtros selecionados.',
    'method' => 'Método', 'request_path' => 'Caminho solicitado', 'http_status' => 'Código HTTP',
    'origin_ip' => 'IP de origem', 'details' => 'Detalhes da requisição',
    'failover_history' => 'Histórico de Failover', 'no_failover' => 'Nenhum evento de Failover associado a esta requisição.',
    'block_reason' => 'Motivo do bloqueio',
    'block_reason_authorization_denied' => 'Negado pela política do API Client',
    'block_reason_rate_limit_exceeded' => 'Limite de requisições excedido',
    'block_reason_target_rate_limit_exceeded' => 'Limite de requisições do Target excedido',
    'block_reason_blocked' => 'Bloqueado pelo Gateway',
];
