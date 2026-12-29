<?php
return [
    'database_title' => 'Banco de dados', 'database_description' => 'Diagnóstico somente leitura do PostgreSQL utilizado pelo Control Plane.',
    'redis_title' => 'Redis', 'redis_description' => 'Diagnóstico somente leitura da conexão utilizada pelo GoGate.',
    'reverb_title' => 'Laravel Reverb', 'reverb_description' => 'Verificação real de conectividade TCP e contadores de publicação disponíveis.',
    'driver' => 'Driver', 'database' => 'Banco', 'version' => 'Versão', 'connections' => 'Conexões',
    'active_connections' => 'Conexões ativas', 'idle_connections' => 'Conexões ociosas',
    'size' => 'Tamanho', 'table_sizes' => 'Tamanho das tabelas', 'operational_records' => 'Registros operacionais',
    'endpoint' => 'Endpoint', 'uptime' => 'Tempo ativo', 'used_memory' => 'Memória usada', 'memory_limit' => 'Limite de memória',
    'no_limit' => 'Sem limite', 'clients' => 'Clientes', 'cache' => 'Cache',
    'hit_rate' => 'Taxa de acertos', 'miss_rate' => 'Taxa de erros de cache', 'commands' => 'Comandos processados',
    'project_queues' => 'Filas Redis do projeto', 'state' => 'Estado',
    'published_events' => 'Eventos publicados', 'failures' => 'Falhas',
    'last_event' => 'Último evento', 'no_event' => 'Nenhum evento registrado', 'last_test' => 'Último teste',
];
