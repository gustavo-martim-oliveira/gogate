<?php

namespace App\Enums;

enum LoadBalancerAlgorithm: string
{
    case RoundRobin = 'round_robin';
    case WeightedRoundRobin = 'weighted_round_robin';
    case LeastConnections = 'least_connections';
    case Random = 'random';
    case WeightedRandom = 'weighted_random';
    case IpHash = 'ip_hash';
    case ConsistentHash = 'consistent_hash';

    public function label(): string
    {
        return match ($this) {
            self::RoundRobin => 'Round Robin',
            self::WeightedRoundRobin => 'Weighted Round Robin',
            self::LeastConnections => 'Least Connections',
            self::Random => 'Random',
            self::WeightedRandom => 'Weighted Random',
            self::IpHash => 'IP Hash',
            self::ConsistentHash => 'Consistent Hash',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RoundRobin => 'Distribui sequencialmente entre targets saudáveis.',
            self::WeightedRoundRobin => 'Distribui proporcionalmente aos pesos em sequência.',
            self::LeastConnections => 'Seleciona o target com menos requisições em andamento.',
            self::Random => 'Seleciona aleatoriamente entre targets saudáveis.',
            self::WeightedRandom => 'Seleciona aleatoriamente conforme o peso dos targets.',
            self::IpHash => 'Mantém afinidade do IP normalizado com o mesmo target.',
            self::ConsistentHash => 'Usa hash consistente para limitar redistribuição ao alterar targets.',
        };
    }
}
