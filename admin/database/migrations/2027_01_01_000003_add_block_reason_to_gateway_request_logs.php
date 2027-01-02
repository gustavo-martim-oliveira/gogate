<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->string('block_reason', 40)->nullable()->after('response_status');
            $table->index(['api_client_id', 'block_reason', 'created_at'], 'gateway_request_logs_client_reason_idx');
        });
    }

    public function down(): void
    {
        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->dropIndex('gateway_request_logs_client_reason_idx');
            $table->dropColumn('block_reason');
        });
    }
};
