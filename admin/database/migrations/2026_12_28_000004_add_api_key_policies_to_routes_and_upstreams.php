<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upstreams', function (Blueprint $table) {
            $table->boolean('require_api_key')->default(false)->after('is_active');
        });

        Schema::table('gateway_routes', function (Blueprint $table) {
            $table->boolean('require_api_key')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('gateway_routes', function (Blueprint $table) {
            $table->dropColumn('require_api_key');
        });

        Schema::table('upstreams', function (Blueprint $table) {
            $table->dropColumn('require_api_key');
        });
    }
};
