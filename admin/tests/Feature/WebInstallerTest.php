<?php

namespace Tests\Feature;

use App\Livewire\Install\Installer;
use App\Models\ApiKey;
use App\Models\User;
use App\Services\InstallationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WebInstallerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $marker = storage_path('app/gogate/installed.lock');
        $state = storage_path('app/gogate/installation.json');
        $database = storage_path('app/gogate/database.json');
        foreach ([$marker, $state, $database] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_root_redirects_to_installer_when_not_installed(): void
    {
        $this->get('/')
            ->assertRedirect(route('install'));
    }

    public function test_installer_route_is_blocked_after_marker_is_created(): void
    {
        app(InstallationManager::class)->finalize();

        $this->get('/install')
            ->assertRedirect(route('login'));
    }

    public function test_admin_password_confirmation_is_validated_and_advances(): void
    {
        app(InstallationManager::class)->writeState([
            'locale' => 'pt_BR',
            'step' => 4,
            'completed' => ['1', '2', '3'],
        ]);
        $component = Livewire::test(Installer::class)
            ->set('step', 4)
            ->set('adminName', 'Installation Admin')
            ->set('adminEmail', 'admin@example.com')
            ->set('adminPassword', 'A-very-secure-password-123')
            ->set('adminPasswordConfirmation', 'different-password');

        $component->call('continueFromAdmin')
            ->assertHasErrors(['adminPasswordConfirmation']);

        $component
            ->set('adminPasswordConfirmation', 'A-very-secure-password-123')
            ->call('continueFromAdmin')
            ->assertSet('step', 5);

        $state = app(InstallationManager::class)->readState();
        $this->assertContains('4', $state['completed']);
        $this->assertSame('admin@example.com', $state['admin']['email']);
        $this->assertTrue(password_verify('A-very-secure-password-123', $state['admin']['password_hash']));
    }

    public function test_incomplete_final_state_is_reset_to_step_one(): void
    {
        $manager = app(InstallationManager::class);
        $manager->writeState([
            'locale' => 'pt_BR',
            'step' => 8,
            'completed' => ['2', '3', '4', '5', '6', '7'],
        ]);

        Livewire::test(Installer::class)
            ->assertSet('step', 1)
            ->assertSet('completed', [])
            ->assertSee(__('installer.sequence_reset'));

        $this->assertSame([
            'step' => 1,
            'completed' => [],
        ], $manager->readState());
        $this->assertFalse(is_file(storage_path('app/gogate/installed.lock')));
    }

    public function test_database_state_and_progress_can_be_resumed(): void
    {
        $manager = app(InstallationManager::class);
        $manager->writeState([
            'locale' => 'pt_BR',
            'step' => 5,
            'completed' => ['1', '2', '3', '4'],
        ]);

        Livewire::test(Installer::class)
            ->assertSet('step', 5)
            ->assertSet('completed', ['1', '2', '3', '4']);
    }

    public function test_clean_install_creates_no_demo_entities(): void
    {
        app(InstallationManager::class)->writeState([
            'locale' => 'pt_BR',
            'step' => 7,
            'completed' => ['1', '2', '3', '4', '5', '6'],
        ]);
        Livewire::test(Installer::class)
            ->set('step', 7)
            ->set('demoMode', 'clean')
            ->call('createDemoData')
            ->assertSet('step', 8)
            ->assertSet('demoApiKey', null)
            ->assertSee(__('installer.clean_description'));

        $this->assertDatabaseCount('api_keys', 0);
    }

    public function test_demo_install_creates_disabled_entities_and_plain_key_once(): void
    {
        app(InstallationManager::class)->writeState([
            'locale' => 'pt_BR',
            'step' => 7,
            'completed' => ['1', '2', '3', '4', '5', '6'],
        ]);
        Livewire::test(Installer::class)
            ->set('step', 7)
            ->set('demoMode', 'demo')
            ->call('createDemoData')
            ->assertSet('step', 8)
            ->assertNotSet('demoApiKey', null)
            ->assertSee(__('installer.demo_description'));

        $this->assertDatabaseCount('api_clients', 1);
        $this->assertDatabaseCount('api_keys', 1);
        $this->assertDatabaseCount('upstreams', 1);
        $this->assertDatabaseCount('gateway_routes', 1);

        $key = ApiKey::query()->first();
        $this->assertFalse((bool) $key->is_active);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $key->key_hash);
    }

    public function test_finalization_blocks_installer_and_redirects_login(): void
    {
        $manager = app(InstallationManager::class);
        $manager->writeState([
            'locale' => 'pt_BR',
            'step' => 8,
            'completed' => ['1', '2', '3', '4', '5', '6', '7'],
        ]);

        Livewire::test(Installer::class)
            ->call('finalize');

        $this->assertTrue($manager->isInstalled());
        $this->assertDatabaseHas('installations', [
            'status' => 'installed',
            'current_step' => 8,
        ]);
        $this->get('/install')->assertRedirect(route('login'));
    }

    public function test_existing_super_admin_prevents_duplicate_creation(): void
    {
        $role = Role::findOrCreate('Super Admin', 'web');
        $existing = User::factory()->create(['is_admin' => true]);
        $existing->syncRoles([$role]);

        $this->assertSame(1, $role->users()->count());

        $manager = app(InstallationManager::class);
        $manager->writeState([
            'step' => 5,
            'completed' => ['1', '2', '3', '4'],
            'admin' => [
                'name' => 'Second Admin',
                'email' => 'second@gogate.local',
                'password_hash' => bcrypt('A-very-secure-password-123'),
            ],
        ]);

        Livewire::test(Installer::class)
            ->call('runMigrationsAndSetup');

        $this->assertSame(1, $role->fresh()->users()->count());
        $this->assertDatabaseMissing('users', ['email' => 'second@gogate.local']);
    }
}
