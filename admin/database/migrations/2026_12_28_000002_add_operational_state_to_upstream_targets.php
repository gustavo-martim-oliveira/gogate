<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upstream_targets', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('priority')->default(100)->index();
            $table->string('health_state', 20)->default('UNKNOWN')->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_recovery_at')->nullable();
            $table->unsignedInteger('last_latency_ms')->nullable();
        });

        DB::table('upstream_targets')
            ->where('is_healthy', true)
            ->update(['health_state' => 'HEALTHY']);
        DB::table('upstream_targets')
            ->where('is_healthy', false)
            ->update(['health_state' => 'UNHEALTHY']);
    }

    public function down(): void
    {
        Schema::table('upstream_targets', function (Blueprint $table) {
            $table->dropColumn([
                'is_active',
                'priority',
                'health_state',
                'last_checked_at',
                'last_failed_at',
                'last_error',
                'consecutive_failures',
                'last_recovery_at',
                'last_latency_ms',
            ]);
        });
    }
};
