<?php
return [
    'title' => 'Upstreams & Targets', 'edit_upstream' => 'Edit Upstream', 'new_upstream' => 'New Upstream',
    'name' => 'Name', 'algorithm' => 'Load balancing algorithm', 'description' => 'Description',
    'optional_notes' => 'Optional service notes', 'active' => 'Upstream active', 'require_api_key' => 'Require API Key',
    'require_hint' => 'When enabled, every route associated with this Upstream requires a valid API Key.',
    'add_target' => 'Add Target', 'add_target_instance' => 'Add Target instance',
    'select_upstream' => 'Select upstream...', 'target_url' => 'Target URL',
    'weight' => 'Weight', 'priority' => 'Priority', 'initially_healthy' => 'Initially healthy',
    'target_enabled' => 'Target enabled', 'edit_target' => 'Edit Target',
    'individual_rate_limit' => 'Individual Target Rate Limit', 'cumulative_hint' => 'Route and Target policies are cumulative: a request must pass both limits.',
    'configured' => 'Configured Upstreams', 'empty' => 'No upstreams created yet.',
    'no_targets' => 'No targets registered — routes pointing here will not forward traffic.',
    'protected' => 'Protected', 'public' => 'Public', 'confirm_delete' => 'Confirm delete',
    'algorithms' => [
        'round_robin' => 'Round Robin', 'weighted_round_robin' => 'Weighted Round Robin',
        'least_connections' => 'Least Connections', 'random' => 'Random',
        'weighted_random' => 'Weighted Random', 'consistent_hash' => 'Consistent Hash',
    ],
    'algorithm_descriptions' => [
        'round_robin' => 'Distributes sequentially across healthy Targets.',
        'weighted_round_robin' => 'Distributes according to configured weights in sequence.',
        'least_connections' => 'Selects the Target with the fewest active requests.',
        'random' => 'Selects randomly among healthy Targets.',
        'weighted_random' => 'Selects randomly according to Target weights.',
        'ip_hash' => 'Keeps normalized source IP affinity with the same Target.',
        'consistent_hash' => 'Uses consistent hashing to limit redistribution when Targets change.',
    ],
];
