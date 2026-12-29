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
            self::RoundRobin => __('upstreams.algorithms.round_robin'),
            self::WeightedRoundRobin => __('upstreams.algorithms.weighted_round_robin'),
            self::LeastConnections => __('upstreams.algorithms.least_connections'),
            self::Random => __('upstreams.algorithms.random'),
            self::WeightedRandom => __('upstreams.algorithms.weighted_random'),
            self::IpHash => 'IP Hash',
            self::ConsistentHash => __('upstreams.algorithms.consistent_hash'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RoundRobin => __('upstreams.algorithm_descriptions.round_robin'),
            self::WeightedRoundRobin => __('upstreams.algorithm_descriptions.weighted_round_robin'),
            self::LeastConnections => __('upstreams.algorithm_descriptions.least_connections'),
            self::Random => __('upstreams.algorithm_descriptions.random'),
            self::WeightedRandom => __('upstreams.algorithm_descriptions.weighted_random'),
            self::IpHash => __('upstreams.algorithm_descriptions.ip_hash'),
            self::ConsistentHash => __('upstreams.algorithm_descriptions.consistent_hash'),
        };
    }
}
