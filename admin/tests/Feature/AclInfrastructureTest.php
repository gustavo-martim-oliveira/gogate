<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AclInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_cannot_open_user_management(): void
    {
        Permission::findOrCreate('users.view', 'web');
        $viewer = Role::findOrCreate('Viewer', 'web');
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($viewer);

        $this->actingAs($user)
            ->get('/users')
            ->assertForbidden();
    }

    public function test_super_admin_can_open_infrastructure_pages(): void
    {
        foreach (['redis.view', 'database.view', 'reverb.view'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->syncPermissions(['redis.view', 'database.view', 'reverb.view']);

        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($superAdmin);

        $this->actingAs($user)->get('/infra/redis')->assertOk();
        $this->actingAs($user)->get('/infra/database')->assertOk();
        $this->actingAs($user)->get('/infra/reverb')->assertOk();
    }
}
