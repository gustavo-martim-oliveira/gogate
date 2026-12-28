<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upstreams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->string('algorithm', 40)->default('round_robin');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('upstream_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upstream_id')->constrained('upstreams')->cascadeOnDelete();
            $table->string('url', 500);
            $table->unsignedInteger('weight')->default(1);
            $table->boolean('is_healthy')->default(true)->index();
            $table->timestamps();

            $table->index(['upstream_id', 'is_healthy']);
        });

        Schema::create('rate_limit_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->unsignedInteger('max_requests');
            $table->unsignedInteger('window_seconds');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('gateway_routes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('path', 255);
            $table->json('methods');
            $table->foreignId('upstream_id')->constrained('upstreams')->restrictOnDelete();
            $table->foreignId('rate_limit_policy_id')->nullable()->constrained('rate_limit_policies')->nullOnDelete();
            $table->boolean('strip_prefix')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'path']);
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('key_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['api_client_id', 'is_active']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('resource_type', 80)->index();
            $table->string('resource_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('gateway_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id', 64)->index();
            $table->foreignId('route_id')->nullable()->constrained('gateway_routes')->nullOnDelete();
            $table->foreignId('upstream_id')->nullable()->constrained('upstreams')->nullOnDelete();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->string('method', 10);
            $table->string('path', 500);
            $table->unsignedSmallInteger('response_status');
            $table->unsignedInteger('response_time_ms');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['response_status', 'created_at']);
            $table->index(['route_id', 'created_at']);
            $table->index(['api_client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_request_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('gateway_routes');
        Schema::dropIfExists('rate_limit_policies');
        Schema::dropIfExists('upstream_targets');
        Schema::dropIfExists('upstreams');
    }
};
