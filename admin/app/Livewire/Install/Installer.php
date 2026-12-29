<?php

namespace App\Livewire\Install;

use App\Models\ApiClient;
use App\Models\ApiKey;
use App\Models\GatewayRoute;
use App\Models\Installation;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Models\User;
use App\Services\ApiKeyGenerator;
use App\Services\InstallationManager;
use App\Support\LocaleResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Layout('layouts::install')]
#[Title('GoGate')]
class Installer extends Component
{
    public int $step = 1;

    public string $locale = 'pt_BR';

    public array $completed = [];

    public array $requirements = [];

    public array $databaseStatus = [];

    public array $serviceStatus = [];

    public array $migrationStatus = [];

    public array $demoStatus = [];

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public string $dbHost = 'postgres';

    public int $dbPort = 5432;

    public string $dbDatabase = 'gogate';

    public string $dbUsername = 'gogate';

    public string $dbPassword = '';

    public string $adminName = '';

    public string $adminEmail = '';

    public string $adminPassword = '';

    public string $adminPasswordConfirmation = '';

    public string $demoMode = 'clean';

    public ?string $demoApiKey = null;

    public function mount(InstallationManager $installation): void
    {
        if ($installation->isInstalled()) {
            $this->redirectRoute('login', navigate: false);

            return;
        }

        $state = $installation->readState();
        $this->completed = array_values(array_unique(array_map('strval', $state['completed'] ?? [])));
        $requestedStep = (int) ($state['step'] ?? 1);
        $this->locale = $installation->readLocale();
        if (! isset($state['locale'])) {
            $this->completed = array_values(array_unique(array_map(
                fn (string $step): string => (string) ((int) $step + 1),
                $this->completed,
            )));
            $requestedStep = min(8, $requestedStep + 1);
        }
        app()->setLocale($this->locale);
        session()->put('gogate_locale', $this->locale);

        if ($requestedStep === 8 && array_diff(['1', '2', '3', '4', '5', '6', '7'], $this->completed) !== []) {
            $this->resetInstallationState($installation);
            $this->step = 1;
            $this->completed = [];
            $this->errorMessage = __('installer.sequence_reset');
        } else {
            $this->step = $requestedStep;
        }
        $database = $installation->databaseConfig();
        if ($database !== []) {
            $this->dbHost = (string) ($database['host'] ?: $this->dbHost);
            $this->dbPort = (int) ($database['port'] ?: $this->dbPort);
            $this->dbDatabase = (string) ($database['database'] ?: $this->dbDatabase);
            $this->dbUsername = (string) ($database['username'] ?: $this->dbUsername);
            $this->dbPassword = (string) ($database['password'] ?? '');
        }
        $this->refreshRequirements();
    }

    public function selectLocale(InstallationManager $installation, LocaleResolver $resolver): void
    {
        $locale = $resolver->normalize($this->locale);
        if ($locale === null) {
            $this->locale = 'pt_BR';
            $locale = 'pt_BR';
        }
        $this->locale = $locale;
        app()->setLocale($locale);
        session()->put('gogate_locale', $locale);
        $installation->setLocale($locale);
    }

    public function continueFromLanguage(InstallationManager $installation): void
    {
        $this->selectLocale($installation, app(LocaleResolver::class));
        $installation->markStepCompleted(1);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(2, $installation);
    }

    public function refreshRequirements(): void
    {
        $requiredExtensions = [
            'pdo', 'pdo_pgsql', 'openssl', 'mbstring', 'ctype', 'fileinfo',
            'json', 'tokenizer', 'xml', 'bcmath', 'intl', 'zip',
        ];
        $extensionResults = [];
        foreach ($requiredExtensions as $extension) {
            $extensionResults[$extension] = extension_loaded($extension);
        }

        $this->requirements = [
            'php_version' => [
                'ok' => PHP_VERSION_ID >= 80300,
                'message' => 'PHP 8.3+ — '.PHP_VERSION,
                'required' => true,
            ],
            'extensions' => [
                'ok' => ! in_array(false, $extensionResults, true),
                'message' => __('installer.required_extensions').': '.implode(', ', array_keys(array_filter($extensionResults, fn ($ok) => ! $ok))),
                'required' => true,
                'details' => $extensionResults,
            ],
            'storage_writable' => [
                'ok' => is_writable(storage_path()) && is_writable(storage_path('framework')) && is_writable(storage_path('logs')),
                'message' => __('installer.storage_writable'),
                'required' => true,
            ],
            'cache_writable' => [
                'ok' => is_writable(base_path('bootstrap/cache')),
                'message' => __('installer.cache_writable'),
                'required' => true,
            ],
            'app_key' => [
                'ok' => is_string(config('app.key')) && config('app.key') !== '',
                'message' => config('app.key') ? __('installer.app_key_configured') : __('installer.app_key_missing'),
                'required' => true,
            ],
        ];
    }

    public function continueFromRequirements(InstallationManager $installation): void
    {
        $this->refreshRequirements();
        foreach ($this->requirements as $requirement) {
            if (($requirement['required'] ?? false) && ! ($requirement['ok'] ?? false)) {
                $this->errorMessage = __('installer.required_pending');

                return;
            }
        }

        $installation->markStepCompleted(2);
        $this->completed = array_values($installation->readState()['completed'] ?? []);
        $this->goToStep(3, $installation);
    }

    public function testDatabase(InstallationManager $installation): void
    {
        $this->resetMessages();
        $this->databaseStatus = $installation->testPostgres([
            'host' => $this->dbHost,
            'port' => $this->dbPort,
            'database' => $this->dbDatabase,
            'username' => $this->dbUsername,
            'password' => $this->dbPassword,
        ]);
        if (($this->databaseStatus['status'] ?? '') === 'ok') {
            $this->feedbackMessage = __('installer.postgres_connected');
        } else {
            $this->errorMessage = $this->databaseStatus['message'] ?? __('installer.postgres_failed');
        }
    }

    public function continueFromDatabase(InstallationManager $installation): void
    {
        $this->resetMessages();
        $validated = $this->validate([
            'dbHost' => ['required', 'string', 'max:255'],
            'dbPort' => ['required', 'integer', 'between:1,65535'],
            'dbDatabase' => ['required', 'string', 'max:255'],
            'dbUsername' => ['required', 'string', 'max:255'],
            'dbPassword' => ['required', 'string', 'max:1024'],
        ]);

        $status = $installation->testPostgres([
            'host' => $validated['dbHost'],
            'port' => $validated['dbPort'],
            'database' => $validated['dbDatabase'],
            'username' => $validated['dbUsername'],
            'password' => $validated['dbPassword'],
        ]);
        if (($status['status'] ?? '') !== 'ok') {
            $this->databaseStatus = $status;
            $this->errorMessage = $status['message'] ?? __('installer.postgres_failed');

            return;
        }

        $installation->setDatabaseConfig([
            'host' => $validated['dbHost'],
            'port' => $validated['dbPort'],
            'database' => $validated['dbDatabase'],
            'username' => $validated['dbUsername'],
            'password' => $validated['dbPassword'],
        ]);
        $this->databaseStatus = $status;
        $installation->markStepCompleted(3);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(4, $installation);
    }

    public function continueFromAdmin(InstallationManager $installation): void
    {
        $this->resetMessages();
        $this->validate([
            'adminName' => ['required', 'string', 'max:120'],
            'adminEmail' => ['required', 'email', 'max:255'],
            'adminPassword' => ['required', 'string', 'min:12'],
            'adminPasswordConfirmation' => ['required', 'string', 'same:adminPassword'],
        ]);

        $state = $installation->readState();
        $state['admin'] = [
            'name' => trim($this->adminName),
            'email' => strtolower(trim($this->adminEmail)),
            'password_hash' => Hash::make($this->adminPassword),
        ];
        $installation->writeState($state);
        $installation->markStepCompleted(4);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(5, $installation);
    }

    public function testServices(InstallationManager $installation): void
    {
        $this->resetMessages();
        $this->serviceStatus = [
            'postgresql' => $installation->testPostgres($installation->databaseConfig()),
            'redis' => $installation->testRedis(),
            'reverb' => $installation->testReverb(),
            'gateway' => $installation->testGateway(),
        ];
    }

    public function continueFromServices(InstallationManager $installation): void
    {
        $this->testServices($installation);
        $postgresOk = ($this->serviceStatus['postgresql']['status'] ?? '') === 'ok';
        $redisOk = ($this->serviceStatus['redis']['status'] ?? '') === 'ok';
        if (! $postgresOk || ! $redisOk) {
            $this->errorMessage = __('installer.postgres_required');

            return;
        }

        $installation->markStepCompleted(5);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(6, $installation);
    }

    public function runMigrationsAndSetup(InstallationManager $installation): void
    {
        $this->resetMessages();
        $this->migrationStatus = [];

        try {
            $database = $installation->databaseConfig();
            if ($database === []) {
                throw new \RuntimeException(__('installer.database_before_migrations'));
            }
            $installation->setDatabaseConfig($database);

            $exitCode = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
            $this->migrationStatus[] = [
                'step' => 'migrations',
                'status' => $exitCode === 0 ? 'ok' : 'error',
                'message' => trim(Artisan::output()) ?: __('installer.migrations_description'),
            ];
            if ($exitCode !== 0) {
                throw new \RuntimeException(__('installer.migrations_failed'));
            }

            $exitCode = Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true, '--no-interaction' => true]);
            $this->migrationStatus[] = [
                'step' => 'roles_permissions',
                'status' => $exitCode === 0 ? 'ok' : 'error',
                'message' => trim(Artisan::output()) ?: __('roles.description'),
            ];
            if ($exitCode !== 0) {
                throw new \RuntimeException(__('installer.seeding_failed'));
            }

            $state = $installation->readState();
            $admin = $state['admin'] ?? null;
            if (! is_array($admin) || empty($admin['email']) || empty($admin['password_hash'])) {
                throw new \RuntimeException(__('installer.admin_not_found'));
            }

            $superAdmin = Role::findOrCreate('Super Admin', 'web');
            $allPermissions = Permission::query()->pluck('name')->all();
            $superAdmin->syncPermissions($allPermissions);

            $existingSuperAdmin = $superAdmin->users()->exists();
            if (! $existingSuperAdmin) {
                $user = User::query()->updateOrCreate(
                    ['email' => $admin['email']],
                    [
                        'name' => $admin['name'],
                        'password' => $admin['password_hash'],
                        'is_admin' => true,
                    ],
                );
                $user->syncRoles([$superAdmin]);
            }

            $this->migrationStatus[] = [
                'step' => 'administrator',
                'status' => 'ok',
                'message' => __('installer.super_admin_configured'),
            ];

            Installation::query()->updateOrCreate(
                ['id' => 1],
                [
                    'status' => 'in_progress',
                    'current_step' => 6,
                    'completed_steps' => $installation->readState()['completed'] ?? [],
                ],
            );

            $installation->markStepCompleted(6);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(7, $installation);
            $this->feedbackMessage = __('installer.migrations_description');
        } catch (\Throwable $exception) {
            $this->migrationStatus[] = [
                'step' => 'installation',
                'status' => 'error',
                'message' => __('installer.initial_setup_failed'),
            ];
            $this->errorMessage = __('installer.preserved_data_error');
        }
    }

    public function createDemoData(InstallationManager $installation): void
    {
        $this->resetMessages();

        if ($this->demoMode === 'clean') {
            $installation->markStepCompleted(7);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(8, $installation);
            $this->demoStatus = ['status' => 'ok', 'message' => __('installer.clean_description')];

            return;
        }

        try {
            $client = ApiClient::query()->updateOrCreate(
                ['name' => 'Demo Mobile App'],
                ['description' => __('installer.demo_description'), 'is_active' => false],
            );
            $generator = app(ApiKeyGenerator::class);
            $credential = $generator->generate();
            $apiKey = ApiKey::query()->updateOrCreate(
                ['api_client_id' => $client->id, 'name' => 'Demo API Key'],
                ['key_hash' => $credential['hash'], 'is_active' => false, 'expires_at' => now()->addDays(30)],
            );

            $policy = RateLimitPolicy::query()->updateOrCreate(
                ['name' => 'Demo Rate Limit'],
                ['max_requests' => 100, 'window_seconds' => 60, 'is_active' => false],
            );

            $upstream = Upstream::query()->updateOrCreate(
                ['name' => 'Demo Upstream'],
                [
                    'description' => __('installer.demo_description'),
                    'algorithm' => 'round_robin',
                    'is_active' => false,
                    'require_api_key' => true,
                ],
            );
            $target = UpstreamTarget::query()->updateOrCreate(
                ['upstream_id' => $upstream->id, 'url' => 'http://demo-target.invalid'],
                ['weight' => 1, 'priority' => 100, 'is_healthy' => false, 'is_active' => false, 'health_state' => 'UNHEALTHY'],
            );

            GatewayRoute::query()->updateOrCreate(
                ['name' => 'demo-route'],
                [
                    'path' => '/demo',
                    'methods' => ['GET'],
                    'upstream_id' => $upstream->id,
                    'rate_limit_policy_id' => $policy->id,
                    'strip_prefix' => false,
                    'is_active' => false,
                    'require_api_key' => true,
                ],
            );

            $this->demoApiKey = $credential['plain'];
            $this->demoStatus = [
                'status' => 'ok',
                'message' => __('installer.demo_description'),
            ];
            $installation->markStepCompleted(7);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(8, $installation);
        } catch (\Throwable) {
            $this->demoStatus = ['status' => 'error', 'message' => __('installer.demo_create_failed')];
            $this->errorMessage = __('installer.demo_create_failed');
        }
    }

    public function finalize(InstallationManager $installation): void
    {
        $this->resetMessages();
        $required = ['1', '2', '3', '4', '5', '6', '7'];
        $completed = array_values(array_unique(array_map('strval', $installation->readState()['completed'] ?? [])));
        if (array_diff($required, $completed) !== []) {
            $this->resetInstallationState($installation);
            $this->errorMessage = __('installer.required_pending');

            return;
        }

        try {
            $installationRecord = Installation::query()->first();
            if ($installationRecord) {
                $installationRecord->update([
                    'status' => 'installed',
                    'current_step' => 8,
                    'completed_steps' => $required,
                    'installed_at' => now(),
                ]);
            } else {
                Installation::query()->create([
                    'status' => 'installed',
                    'current_step' => 8,
                    'completed_steps' => $required,
                    'installed_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            $this->errorMessage = __('errors.server_error');

            return;
        }

        $installation->finalize([
            'postgresql' => 'connected',
            'redis' => 'verified',
            'administrator' => 'created',
            'roles_permissions' => 'configured',
            'demo_mode' => $this->demoMode,
        ]);
        $this->goToStep(8, $installation);
        $this->feedbackMessage = __('installer.installed_success');
    }

    public function goToStep(int $step, InstallationManager $installation): void
    {
        $completed = array_values(array_unique(array_map('strval', $installation->readState()['completed'] ?? [])));
        $requiredBeforeStep = array_map('strval', range(1, max(0, $step - 1)));
        if ($step > 1 && array_diff($requiredBeforeStep, $completed) !== []) {
            $this->resetInstallationState($installation);
            $this->errorMessage = __('installer.sequence_reset');

            return;
        }

        $this->step = $step;
        $installation->setStep($step);
    }

    public function back(InstallationManager $installation): void
    {
        $this->step = max(1, $this->step - 1);
        $installation->setStep($this->step);
    }

    public function render(): View
    {
        return view('livewire.install.installer');
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }

    private function resetInstallationState(InstallationManager $installation): void
    {
        $installation->resetInstallation();
        $this->step = 1;
        $this->completed = [];
        $this->requirements = [];
        $this->databaseStatus = [];
        $this->serviceStatus = [];
        $this->migrationStatus = [];
        $this->demoStatus = [];
        $this->demoApiKey = null;
        $this->feedbackMessage = null;
        $this->adminName = '';
        $this->adminEmail = '';
        $this->adminPassword = '';
        $this->adminPasswordConfirmation = '';
        $this->demoMode = 'clean';
        $this->refreshRequirements();
    }
}
