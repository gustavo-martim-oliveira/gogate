<?php

namespace App\Enums;

enum FailbackStrategy: string
{
    case Immediate = 'immediate';
    case Gradual = 'gradual';
    case Manual = 'manual';

    public function label(): string
    {
        return __('upstreams.failback_strategies.'.$this->value.'.label');
    }

    public function description(): string
    {
        return __('upstreams.failback_strategies.'.$this->value.'.description');
    }
}
