<?php

return [
    'title' => 'Backups do Banco de Dados',
    'description' => 'Gere backups completos do PostgreSQL usando pg_dump com opção de omitir dados de logs preservando o schema.',
    'new_backup' => 'Novo backup',
    'include_request_logs' => 'Incluir Request Logs',
    'include_audit_logs' => 'Incluir Audit Logs',
    'schema_hint' => 'Mesmo quando excluídas, as tabelas preservam schema, índices e constraints (--exclude-table-data).',
    'generate' => 'Gerar backup',
    'queued' => 'Backup :name adicionado à fila para execução.',
    'deleted' => 'Backup :name excluído com sucesso.',
    'history' => 'Histórico de backups',
    'empty' => 'Nenhum backup gerado ainda.',
    'file' => 'Arquivo',
    'mode' => 'Escopo',
    'size' => 'Tamanho',
    'created_at' => 'Criado em',
    'download' => 'Baixar',
    'modes' => [
        'complete' => 'Completo',
        'without_request_logs' => 'Sem Request Logs',
        'without_audit_logs' => 'Sem Audit Logs',
        'without_both' => 'Sem logs (core)',
    ],
    'status' => [
        'queued' => 'Na fila',
        'running' => 'Executando',
        'processing' => 'Processando',
        'completed' => 'Concluído',
        'failed' => 'Falhou',
    ],
];
