<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['status', 'completed_steps', 'current_step', 'installed_at'])]
class Installation extends Model
{
    protected function casts(): array
    {
        return [
            'completed_steps' => 'array',
            'installed_at' => 'datetime',
        ];
    }
}
