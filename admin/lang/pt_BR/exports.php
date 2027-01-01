<?php

return [
    'title' => 'Exportação de Dados',
    'description' => 'Exporte logs de requisições, auditoria e rotas com filtros aplicados no backend em CSV ou JSON.',
    'dataset' => 'Conjunto de dados',
    'format' => 'Formato',
    'only_errors' => 'Somente erros (status >= 400)',
    'generate' => 'Solicitar exportação',
    'queued' => 'Exportação adicionada à fila para processamento.',
    'history' => 'Exportações recentes',
    'empty' => 'Nenhuma exportação solicitada ainda.',
    'rows' => 'Linhas',
    'types' => [
        'request_logs' => 'Request Logs',
        'audit_logs' => 'Audit Logs',
        'routes' => 'Rotas',
    ],
];
