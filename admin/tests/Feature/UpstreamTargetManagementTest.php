<?php

namespace Tests\Feature;

use App\Livewire\Upstreams\Index;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class UpstreamTargetManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_edit_and_disable_a_target_with_individual_rate_limit(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $upstream = Upstream::query()->create([
            'name' => 'collaborators',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $target = UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://target-a.test',
            'weight' => 1,
            'priority' => 100,
            'is_healthy' => true,
            'health_state' => 'HEALTHY',
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('editTarget', $target->id)
            ->set('editingTargetUrl', 'http://target-b.test')
            ->set('editingTargetWeight', 5)
            ->set('editingTargetPriority', 20)
            ->set('editingTargetActive', false)
            ->set('editingTargetRateLimitEnabled', true)
            ->set('editingTargetRateLimitMaxRequests', 30)
            ->set('editingTargetRateLimitWindowSeconds', 60)
            ->call('updateTarget')
            ->assertHasNoErrors()
            ->assertSee('Target configuration updated.');

        $target->refresh();
        $this->assertSame('http://target-b.test', $target->url);
        $this->assertSame(5, $target->weight);
        $this->assertSame(20, $target->priority);
        $this->assertFalse($target->is_active);
        $this->assertTrue($target->rate_limit_enabled);
        $this->assertSame(30, $target->rate_limit_max_requests);
        $this->assertSame(60, $target->rate_limit_window_seconds);
    }

    public function test_target_connection_check_reports_real_http_result_and_latency(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $upstream = Upstream::query()->create([
            'name' => 'connectivity',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $target = UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://target.test/health',
            'weight' => 1,
            'priority' => 100,
            'is_healthy' => true,
            'health_state' => 'HEALTHY',
            'is_active' => true,
        ]);

        Http::fake([
            'http://target.test/health' => Http::response(['status' => 'ok'], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('checkTargetConnection', $target->id)
            ->assertSet('targetConnectionResult.status', 'connected')
            ->assertSee('Target connection successful');

        $this->assertSame('HEALTHY', $target->fresh()->health_state);
    }

    public function test_target_rate_limit_requires_limit_and_window_when_enabled(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $upstream = Upstream::query()->create([
            'name' => 'validation',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $target = UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://target.test',
            'weight' => 1,
            'priority' => 100,
            'is_healthy' => true,
            'health_state' => 'HEALTHY',
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('editTarget', $target->id)
            ->set('editingTargetRateLimitEnabled', true)
            ->set('editingTargetRateLimitMaxRequests', null)
            ->set('editingTargetRateLimitWindowSeconds', null)
            ->call('updateTarget')
            ->assertHasErrors([
                'editingTargetRateLimitMaxRequests',
                'editingTargetRateLimitWindowSeconds',
            ]);
    }
}
