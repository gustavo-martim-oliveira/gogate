<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('target_id')->nullable()->after('upstream_id');
            $table->string('target_url', 500)->nullable()->after('target_id');
            $table->unsignedSmallInteger('attempts')->default(1)->after('response_time_ms');
            $table->boolean('failover_executed')->default(false)->after('attempts');
            $table->text('error')->nullable()->after('failover_executed');

            $table->index(['target_id', 'created_at'], 'gateway_request_logs_target_created_index');
            $table->index(['target_url', 'created_at'], 'gateway_request_logs_target_url_created_index');
            $table->index(['failover_executed', 'created_at'], 'gateway_request_logs_failover_created_index');
        });

        Schema::create('gateway_target_metrics', function (Blueprint $table) {
            $table->id();
            $table->timestamp('bucket_at');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->unsignedBigInteger('upstream_id')->nullable();
            $table->unsignedBigInteger('route_id')->nullable();
            $table->string('target_url', 500);
            $table->unsignedBigInteger('requests_total')->default(0);
            $table->unsignedBigInteger('successes')->default(0);
            $table->unsignedBigInteger('errors')->default(0);
            $table->unsignedInteger('average_latency_ms')->default(0);
            $table->unsignedInteger('minimum_latency_ms')->default(0);
            $table->unsignedInteger('maximum_latency_ms')->default(0);
            $table->unsignedInteger('p50_latency_ms')->default(0);
            $table->unsignedInteger('p95_latency_ms')->default(0);
            $table->unsignedInteger('p99_latency_ms')->default(0);
            $table->unsignedBigInteger('timeout_count')->default(0);
            $table->unsignedBigInteger('connection_failure_count')->default(0);
            $table->unsignedBigInteger('failover_attempt_count')->default(0);

            $table->index(['bucket_at', 'target_id'], 'gateway_target_metrics_bucket_target_index');
            $table->index(['bucket_at', 'upstream_id'], 'gateway_target_metrics_bucket_upstream_index');
            $table->index(['bucket_at', 'route_id'], 'gateway_target_metrics_bucket_route_index');
            $table->index(['bucket_at', 'target_url'], 'gateway_target_metrics_bucket_target_url_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_target_metrics');

        Schema::table('gateway_request_logs', function (Blueprint $table) {
            $table->dropIndex('gateway_request_logs_target_created_index');
            $table->dropIndex('gateway_request_logs_target_url_created_index');
            $table->dropIndex('gateway_request_logs_failover_created_index');
            $table->dropColumn([
                'target_id',
                'target_url',
                'attempts',
                'failover_executed',
                'error',
            ]);
        });
    }
};
