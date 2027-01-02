<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_client_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->unique()->constrained('api_clients')->cascadeOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->json('allowed_upstream_ids')->nullable();
            $table->json('allowed_route_ids')->nullable();
            $table->json('allowed_methods')->nullable();
            $table->json('allowed_paths')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_client_policies');
    }
};
