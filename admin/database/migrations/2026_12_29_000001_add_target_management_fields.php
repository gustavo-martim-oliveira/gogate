<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upstream_targets', function (Blueprint $table) {
            $table->boolean('rate_limit_enabled')->default(false)->index();
            $table->unsignedInteger('rate_limit_max_requests')->nullable();
            $table->unsignedInteger('rate_limit_window_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('upstream_targets', function (Blueprint $table) {
            $table->dropColumn([
                'rate_limit_enabled',
                'rate_limit_max_requests',
                'rate_limit_window_seconds',
            ]);
        });
    }
};
