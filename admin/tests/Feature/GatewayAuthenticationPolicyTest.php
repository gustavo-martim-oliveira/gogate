<?php

namespace Tests\Feature;

use App\Livewire\Routes\Index as RoutesIndex;
use App\Livewire\Upstreams\Index as UpstreamsIndex;
use App\Models\GatewayRoute;
use App\Models\Upstream;
use App\Models\User;
use App\Services\GatewayConfigBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class GatewayAuthenticationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_contains_upstream_and_route_api_key_policies(): void
    {
        $publicUpstream = Upstream::query()->create([
            'name' => 'public-upstream',
            'algorithm' => 'round_robin',
            'is_active' => true,
            'require_api_key' => false,
        ]);
        $protectedUpstream = Upstream::query()->create([
            'name' => 'protected-upstream',
            'algorithm' => 'round_robin',
            'is_active' => true,
            'require_api_key' => true,
        ]);

        GatewayRoute::query()->create([
            'name' => 'public-route',
            'path' => '/public',
            'methods' => ['GET'],
            'upstream_id' => $publicUpstream->id,
            'is_active' => true,
            'require_api_key' => false,
        ]);
        GatewayRoute::query()->create([
            'name' => 'route-protected',
            'path' => '/route-protected',
            'methods' => ['GET'],
            'upstream_id' => $publicUpstream->id,
            'is_active' => true,
            'require_api_key' => true,
        ]);
        GatewayRoute::query()->create([
            'name' => 'upstream-protected',
            'path' => '/upstream-protected',
            'methods' => ['GET'],
            'upstream_id' => $protectedUpstream->id,
            'is_active' => true,
            'require_api_key' => false,
        ]);

        $snapshot = app(GatewayConfigBuilder::class)->build();
        $upstreams = collect($snapshot['upstreams'])->keyBy('id');
        $routes = collect($snapshot['routes'])->keyBy('name');

        $this->assertFalse($upstreams[$publicUpstream->id]['require_api_key']);
        $this->assertTrue($upstreams[$protectedUpstream->id]['require_api_key']);
        $this->assertFalse($routes['public-route']['require_api_key']);
        $this->assertTrue($routes['route-protected']['require_api_key']);
        $this->assertFalse($routes['upstream-protected']['require_api_key']);
    }

    public function test_livewire_forms_persist_policy_and_show_inherited_protection(): void
    {
        $admin = User::query()->create([
            'name' => 'Gateway Admin',
            'email' => 'gateway-admin@example.test',
            'password' => Hash::make('test-password'),
            'is_admin' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(UpstreamsIndex::class)
            ->set('name', 'private-service')
            ->set('algorithm', 'round_robin')
            ->set('requireApiKey', true)
            ->call('saveUpstream')
            ->assertHasNoErrors();

        $upstream = Upstream::query()->where('name', 'private-service')->firstOrFail();
        $this->assertTrue($upstream->require_api_key);

        Livewire::actingAs($admin)
            ->test(RoutesIndex::class)
            ->set('name', 'private-route')
            ->set('path', '/private')
            ->set('methods', ['GET'])
            ->set('upstreamId', $upstream->id)
            ->set('requireApiKey', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Protegido')
            ->assertSee('Herdado');

        $route = GatewayRoute::query()->where('name', 'private-route')->firstOrFail();
        $this->assertFalse($route->require_api_key);
        $this->assertTrue($route->upstream->require_api_key);
    }
}
