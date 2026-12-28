<?php

namespace App\Enums;

enum LoadBalancerAlgorithm: string
{
    case RoundRobin = 'round_robin';
    case WeightedRoundRobin = 'weighted_round_robin';

    public function label(): string
    {
        return match ($this) {
            self::RoundRobin => 'Round Robin',
            self::WeightedRoundRobin => 'Weighted Round Robin',
        };
    }
}
