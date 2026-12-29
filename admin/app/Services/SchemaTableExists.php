<?php

namespace App\Services;

use Illuminate\Support\Facades\Schema;

class SchemaTableExists
{
    public static function installationTableExists(): bool
    {
        return Schema::hasTable('installations');
    }
}
