<?php
return [
    'title' => 'Upstreams e Targets', 'edit_upstream' => 'Editar Upstream', 'new_upstream' => 'Novo Upstream',
    'name' => 'Nome', 'algorithm' => 'Algoritmo de balanceamento', 'description' => 'Descrição',
    'optional_notes' => 'Notas opcionais do serviço', 'active' => 'Upstream ativo', 'require_api_key' => 'Exigir API Key',
    'require_hint' => 'Quando ativado, todas as rotas associadas a este Upstream exigirão uma API Key válida.',
    'add_target' => 'Adicionar Target', 'add_target_instance' => 'Adicionar instância Target',
    'select_upstream' => 'Selecione um Upstream...', 'target_url' => 'URL do Target',
    'weight' => 'Peso', 'priority' => 'Prioridade', 'initially_healthy' => 'Inicialmente saudável',
    'target_enabled' => 'Target ativado', 'edit_target' => 'Editar Target',
    'individual_rate_limit' => 'Rate Limit individual do Target', 'cumulative_hint' => 'Políticas de rota e Target são cumulativas: a requisição precisa passar pelos dois limites.',
    'configured' => 'Upstreams configurados', 'empty' => 'Nenhum Upstream criado.',
    'no_targets' => 'Nenhum Target registrado — rotas apontando aqui não encaminharão tráfego.',
    'protected' => 'Protegido', 'public' => 'Público', 'confirm_delete' => 'Confirmar exclusão',
    'algorithms' => [
        'round_robin' => 'Round Robin', 'weighted_round_robin' => 'Weighted Round Robin',
        'least_connections' => 'Least Connections', 'random' => 'Aleatório',
        'weighted_random' => 'Weighted Random', 'consistent_hash' => 'Consistent Hash',
    ],
    'algorithm_descriptions' => [
        'round_robin' => 'Distribui sequencialmente entre Targets saudáveis.',
        'weighted_round_robin' => 'Distribui proporcionalmente aos pesos em sequência.',
        'least_connections' => 'Seleciona o Target com menos requisições em andamento.',
        'random' => 'Seleciona aleatoriamente entre Targets saudáveis.',
        'weighted_random' => 'Seleciona aleatoriamente conforme o peso dos Targets.',
        'ip_hash' => 'Mantém afinidade do IP normalizado com o mesmo Target.',
        'consistent_hash' => 'Usa hash consistente para limitar redistribuição ao alterar Targets.',
    ],
];
