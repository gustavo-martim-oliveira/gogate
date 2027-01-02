<?php

namespace Tests\Feature;

use App\Livewire\Upstreams\Index;
use App\Models\IntegrationSetting;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UpstreamFailbackAndProxySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_failback_strategy_is_visible_and_can_be_saved_from_upstream_form(): void
    {
        app()->setLocale('en');
        $admin = User::factory()->create(['is_admin' => true]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->assertSee('Failback Strategy')
            ->assertSee('Immediate')
            ->assertSee('Gradual')
            ->assertSee('Manual')
            ->set('name', 'failback-upstream')
            ->set('algorithm', 'round_robin')
            ->set('failbackStrategy', 'manual')
            ->set('isActive', true)
            ->set('requireApiKey', false)
            ->call('saveUpstream')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('upstreams', [
            'name' => 'failback-upstream',
            'failback_strategy' => 'manual',
        ]);
    }

    public function test_trusted_proxy_settings_are_visible_and_persisted(): void
    {
        app()->setLocale('en');
        $admin = User::factory()->create(['is_admin' => true]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->assertSee('Trusted Proxies')
            ->set('trustedProxiesEnabled', true)
            ->set('trustedProxiesCidrs', "10.0.0.0/8\n192.168.1.10")
            ->call('saveTrustedProxies')
            ->assertHasNoErrors();

        $setting = IntegrationSetting::query()->where('key', 'trusted_proxies')->firstOrFail();
        $this->assertTrue($setting->enabled);
        $this->assertSame(['10.0.0.0/8', '192.168.1.10'], $setting->config['cidrs']);
    }

    public function test_manual_failback_exposes_reintegration_action_for_recovering_targets(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $upstream = Upstream::query()->create([
            'name' => 'manual-failback',
            'algorithm' => 'round_robin',
            'failback_strategy' => 'manual',
            'is_active' => true,
        ]);
        UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://target-a.test',
            'weight' => 1,
            'priority' => 100,
            'is_healthy' => false,
            'health_state' => 'RECOVERING',
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->assertSee('Reintegrate');
    }
}
