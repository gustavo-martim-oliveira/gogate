<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upstreams', function (Blueprint $table): void {
            $table->string('failback_strategy', 20)->default('gradual')->after('algorithm');
        });

        Schema::table('upstream_targets', function (Blueprint $table): void {
            $table->timestamp('manual_reintegrated_at')->nullable()->after('last_recovery_at');
        });
    }

    public function down(): void
    {
        Schema::table('upstream_targets', function (Blueprint $table): void {
            $table->dropColumn('manual_reintegrated_at');
        });

        Schema::table('upstreams', function (Blueprint $table): void {
            $table->dropColumn('failback_strategy');
        });
    }
};
