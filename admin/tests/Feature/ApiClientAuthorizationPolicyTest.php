<?php

namespace Tests\Feature;

use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Dashboard\SystemOverview;
use App\Models\ApiClient;
use App\Models\ApiClientPolicy;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\Upstream;
use App\Models\User;
use App\Services\GatewayConfigBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiClientAuthorizationPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithPermission(string $permission): User
    {
        foreach (['access-admin', $permission] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('Policy Admin', 'web');
        $role->givePermissionTo(['access-admin', $permission]);
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($role);

        return $user;
    }

    public function test_snapshot_includes_only_active_client_policies_and_changes_version(): void
    {
        $upstream = Upstream::query()->create(['name' => 'Orders', 'algorithm' => 'round_robin', 'is_active' => true]);
        $route = GatewayRoute::query()->create([
            'name' => 'orders', 'path' => '/api/orders/*', 'methods' => ['GET'],
            'upstream_id' => $upstream->id, 'strip_prefix' => true, 'is_active' => true,
        ]);
        $client = ApiClient::query()->create(['name' => 'Partner A', 'is_active' => true]);
        $inactiveClient = ApiClient::query()->create(['name' => 'Partner B', 'is_active' => false]);

        $builder = app(GatewayConfigBuilder::class);
        $baseline = $builder->build();
        $this->assertSame([], $baseline['client_policies']);

        $policy = ApiClientPolicy::query()->create([
            'api_client_id' => $client->id,
            'is_active' => true,
            'allowed_upstream_ids' => [$upstream->id],
            'allowed_route_ids' => [$route->id],
            'allowed_methods' => ['GET'],
            'allowed_paths' => ['/api/orders/{id}', '/api/orders/*'],
        ]);
        ApiClientPolicy::query()->create([
            'api_client_id' => $inactiveClient->id,
            'is_active' => true,
            'allowed_methods' => ['DELETE'],
        ]);

        $snapshot = $builder->build();
        $this->assertNotSame($baseline['version'], $snapshot['version']);
        $this->assertCount(1, $snapshot['client_policies']);
        $this->assertSame([
            'api_client_id' => $client->id,
            'is_active' => true,
            'allowed_upstream_ids' => [$upstream->id],
            'allowed_route_ids' => [$route->id],
            'allowed_methods' => ['GET'],
            'allowed_paths' => ['/api/orders/{id}', '/api/orders/*'],
        ], $snapshot['client_policies'][0]);

        $policy->update(['is_active' => false]);
        $this->assertSame([], $builder->build()['client_policies']);
    }

    public function test_clients_component_persists_validates_and_toggles_policies(): void
    {
        $user = $this->adminWithPermission('api_clients.manage');
        $upstream = Upstream::query()->create(['name' => 'Orders', 'algorithm' => 'round_robin', 'is_active' => true]);
        $route = GatewayRoute::query()->create([
            'name' => 'orders', 'path' => '/api/orders/*', 'methods' => ['GET'],
            'upstream_id' => $upstream->id, 'strip_prefix' => true, 'is_active' => true,
        ]);

        Livewire::actingAs($user);

        Livewire::test(ClientsIndex::class)
            ->set('name', 'Partner A')
            ->set('policyEnabled', true)
            ->call('save')
            ->assertHasErrors(['allowedPaths']);

        Livewire::test(ClientsIndex::class)
            ->set('name', 'Partner A')
            ->set('policyEnabled', true)
            ->set('allowedUpstreamIds', '9999')
            ->call('save')
            ->assertHasErrors(['allowedUpstreamIds']);

        Livewire::test(ClientsIndex::class)
            ->set('name', 'Partner A')
            ->set('policyEnabled', true)
            ->set('allowedRouteIds', '9999')
            ->call('save')
            ->assertHasErrors(['allowedRouteIds']);

        Livewire::test(ClientsIndex::class)
            ->set('name', 'Partner A')
            ->set('policyEnabled', true)
            ->set('allowedMethods', 'TRACE')
            ->call('save')
            ->assertHasErrors(['allowedMethods']);

        foreach (['api/orders', '/api/order*', '/api/*/items', '/api/{a{b}}'] as $invalidPath) {
            Livewire::test(ClientsIndex::class)
                ->set('name', 'Partner A')
                ->set('policyEnabled', true)
                ->set('allowedPaths', $invalidPath)
                ->call('save')
                ->assertHasErrors(['allowedPaths']);
        }

        Livewire::test(ClientsIndex::class)
            ->set('name', 'Partner A')
            ->set('policyEnabled', true)
            ->set('allowedUpstreamIds', (string) $upstream->id)
            ->set('allowedRouteIds', (string) $route->id)
            ->set('allowedMethods', 'get, POST')
            ->set('allowedPaths', "/api/orders/{id}\n/api/orders/*")
            ->call('save')
            ->assertHasNoErrors();

        $client = ApiClient::query()->where('name', 'Partner A')->firstOrFail();
        $policy = $client->policy()->firstOrFail();
        $this->assertTrue($policy->is_active);
        $this->assertSame([$upstream->id], $policy->allowed_upstream_ids);
        $this->assertSame([$route->id], $policy->allowed_route_ids);
        $this->assertSame(['GET', 'POST'], $policy->allowed_methods);
        $this->assertSame(['/api/orders/{id}', '/api/orders/*'], $policy->allowed_paths);

        Livewire::test(ClientsIndex::class)
            ->call('togglePolicy', $client->id)
            ->assertSet('feedbackMessage', __('notifications.client_policy_updated', ['name' => $client->name]));
        $this->assertFalse($policy->fresh()->is_active);

        Livewire::test(ClientsIndex::class)
            ->call('togglePolicy', $client->id);
        $this->assertTrue($policy->fresh()->is_active);

        Livewire::test(ClientsIndex::class)
            ->call('edit', $client->id)
            ->assertSet('policyEnabled', true)
            ->assertSet('allowedMethods', 'GET, POST')
            ->assertSet('allowedPaths', "/api/orders/{id}\n/api/orders/*")
            ->set('policyEnabled', false)
            ->call('save');
        $this->assertNull($client->policy()->first());
    }

    public function test_dashboard_exposes_client_filter_and_blocked_requests(): void
    {
        $user = $this->adminWithPermission('dashboard.view');
        $clientA = ApiClient::query()->create(['name' => 'Client A', 'is_active' => true]);
        $clientB = ApiClient::query()->create(['name' => 'Client B', 'is_active' => true]);

        foreach ([
            ['client-a-200', $clientA->id, 200, null],
            ['client-a-403', $clientA->id, 403, 'authorization_denied'],
            ['client-b-200', $clientB->id, 200, null],
        ] as [$requestId, $clientId, $status, $blockReason]) {
            GatewayRequestLog::query()->create([
                'request_id' => $requestId,
                'api_client_id' => $clientId,
                'method' => 'GET',
                'path' => '/api/orders/1',
                'response_status' => $status,
                'block_reason' => $blockReason,
                'response_time_ms' => 50,
                'created_at' => now(),
            ]);
        }

        Livewire::actingAs($user);
        Livewire::test(SystemOverview::class)
            ->assertSee('Client A')
            ->assertSee(__('gateway_logs.block_reason_authorization_denied'))
            ->set('clientFilter', (string) $clientA->id)
            ->assertViewHas('clientConsumption', fn (array $rows): bool => count($rows) === 1 && $rows[0]['client_name'] === 'Client A')
            ->call('clearFilters')
            ->assertSet('clientFilter', '');
    }
}
