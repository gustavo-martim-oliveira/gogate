<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->index(['created_at', 'id'], 'gateway_request_logs_created_id_index');
            $table->index(['method', 'created_at'], 'gateway_request_logs_method_created_index');
            $table->index(['ip_address', 'created_at'], 'gateway_request_logs_ip_created_index');
            $table->index(['upstream_id', 'created_at'], 'gateway_request_logs_upstream_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->dropIndex('gateway_request_logs_created_id_index');
            $table->dropIndex('gateway_request_logs_method_created_index');
            $table->dropIndex('gateway_request_logs_ip_created_index');
            $table->dropIndex('gateway_request_logs_upstream_created_index');
        });
    }
};
