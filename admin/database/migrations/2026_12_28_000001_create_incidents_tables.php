<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upstream_id')->nullable()->constrained('upstreams')->nullOnDelete();
            $table->foreignId('upstream_target_id')->nullable()->constrained('upstream_targets')->nullOnDelete();
            $table->foreignId('gateway_route_id')->nullable()->constrained('gateway_routes')->nullOnDelete();
            $table->string('title', 180);
            $table->string('service_name', 120)->nullable();
            $table->string('route_path', 255)->nullable();
            $table->string('occurrence_type', 80)->index();
            $table->string('severity', 20)->index();
            $table->string('status', 20)->default('OPEN')->index();
            $table->timestamp('opened_at')->useCurrent()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['upstream_id', 'status']);
            $table->index(['occurrence_type', 'status']);
        });

        Schema::create('incident_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->string('event_type', 80)->index();
            $table->string('severity', 20);
            $table->string('request_id', 64)->nullable()->index();
            $table->string('alternate_target_url', 500)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('result', 40)->nullable();
            $table->text('error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_events');
        Schema::dropIfExists('incidents');
    }
};
