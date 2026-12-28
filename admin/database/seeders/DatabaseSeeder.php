<?php

namespace Database\Seeders;

use App\Enums\LoadBalancerAlgorithm;
use App\Models\ApiClient;
use App\Models\GatewayRoute;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with an initial admin user and sample gateway entities.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@gogate.local'],
            [
                'name' => 'GoGate Admin',
                'password' => 'password',
                'is_admin' => true,
            ]
        );
    }
}
