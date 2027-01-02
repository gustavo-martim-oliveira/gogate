<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_client_metrics', function (Blueprint $table) {
            $table->id();
            $table->timestamp('bucket_at');
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->unsignedBigInteger('requests_total')->default(0);
            $table->unsignedBigInteger('successes')->default(0);
            $table->unsignedBigInteger('errors')->default(0);
            $table->unsignedBigInteger('blocked_total')->default(0);
            $table->unsignedInteger('average_latency_ms')->default(0);
            $table->unsignedInteger('p95_latency_ms')->default(0);

            $table->unique(['bucket_at', 'api_client_id'], 'gateway_client_metrics_bucket_client_unique');
            $table->index(['api_client_id', 'bucket_at'], 'gateway_client_metrics_client_bucket_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_client_metrics');
    }
};
