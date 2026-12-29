<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\SystemOverview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FoundationHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_dashboard_route_renders_livewire_overview(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('GoGate Control Plane');
    }

    public function test_system_overview_component_displays_runtime_drivers(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        Livewire::actingAs($admin);
        Livewire::test(SystemOverview::class)
            ->assertStatus(200)
            ->assertSee('GoGate Control Plane')
            ->assertSee('Active Routes');
    }
}
