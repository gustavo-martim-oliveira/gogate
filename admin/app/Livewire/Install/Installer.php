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
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Layout('layouts::install')]
#[Title('Instalar GoGate')]
class Installer extends Component
{
    public int $step = 1;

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

        if ($requestedStep === 7 && array_diff(['1', '2', '3', '4', '5', '6'], $this->completed) !== []) {
            $this->resetInstallationState($installation);
            $this->step = 1;
            $this->completed = [];
            $this->errorMessage = 'A instalação foi reiniciada porque uma etapa obrigatória não havia sido concluída.';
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
                'message' => 'Extensões PHP requeridas: '.implode(', ', array_keys(array_filter($extensionResults, fn ($ok) => ! $ok))),
                'required' => true,
                'details' => $extensionResults,
            ],
            'storage_writable' => [
                'ok' => is_writable(storage_path()) && is_writable(storage_path('framework')) && is_writable(storage_path('logs')),
                'message' => 'Diretórios storage possuem permissão de escrita.',
                'required' => true,
            ],
            'cache_writable' => [
                'ok' => is_writable(base_path('bootstrap/cache')),
                'message' => 'bootstrap/cache possui permissão de escrita.',
                'required' => true,
            ],
            'app_key' => [
                'ok' => is_string(config('app.key')) && config('app.key') !== '',
                'message' => config('app.key') ? 'APP_KEY configurada.' : 'APP_KEY não configurada.',
                'required' => true,
            ],
        ];
    }

    public function continueFromRequirements(InstallationManager $installation): void
    {
        $this->refreshRequirements();
        foreach ($this->requirements as $requirement) {
            if (($requirement['required'] ?? false) && ! ($requirement['ok'] ?? false)) {
                $this->errorMessage = 'Existem requisitos obrigatórios pendentes.';

                return;
            }
        }

        $installation->markStepCompleted(1);
        $this->completed = array_values($installation->readState()['completed'] ?? []);
        $this->goToStep(2, $installation);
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
            $this->feedbackMessage = 'Conexão PostgreSQL estabelecida.';
        } else {
            $this->errorMessage = $this->databaseStatus['message'] ?? 'Falha na conexão PostgreSQL.';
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
            $this->errorMessage = $status['message'] ?? 'Falha na conexão PostgreSQL.';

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
        $installation->markStepCompleted(2);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(3, $installation);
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
        $installation->markStepCompleted(3);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(4, $installation);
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
            $this->errorMessage = 'PostgreSQL e Redis são obrigatórios.';

            return;
        }

        $installation->markStepCompleted(4);
        $this->completed = $installation->readState()['completed'] ?? $this->completed;
        $this->goToStep(5, $installation);
    }

    public function runMigrationsAndSetup(InstallationManager $installation): void
    {
        $this->resetMessages();
        $this->migrationStatus = [];

        try {
            $database = $installation->databaseConfig();
            if ($database === []) {
                throw new \RuntimeException('Configure o banco antes das migrations.');
            }
            $installation->setDatabaseConfig($database);

            $exitCode = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
            $this->migrationStatus[] = [
                'step' => 'migrations',
                'status' => $exitCode === 0 ? 'ok' : 'error',
                'message' => trim(Artisan::output()) ?: 'Migrations concluídas.',
            ];
            if ($exitCode !== 0) {
                throw new \RuntimeException('Falha ao executar migrations.');
            }

            $exitCode = Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true, '--no-interaction' => true]);
            $this->migrationStatus[] = [
                'step' => 'roles_permissions',
                'status' => $exitCode === 0 ? 'ok' : 'error',
                'message' => trim(Artisan::output()) ?: 'Roles e permissões configuradas.',
            ];
            if ($exitCode !== 0) {
                throw new \RuntimeException('Falha ao configurar roles e permissões.');
            }

            $state = $installation->readState();
            $admin = $state['admin'] ?? null;
            if (! is_array($admin) || empty($admin['email']) || empty($admin['password_hash'])) {
                throw new \RuntimeException('Dados do administrador não encontrados.');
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
                'message' => 'Super Admin configurado.',
            ];

            Installation::query()->updateOrCreate(
                ['id' => 1],
                [
                    'status' => 'in_progress',
                    'current_step' => 5,
                    'completed_steps' => $installation->readState()['completed'] ?? [],
                ],
            );

            $installation->markStepCompleted(5);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(6, $installation);
            $this->feedbackMessage = 'Migrations e configuração inicial concluídas.';
        } catch (\Throwable $exception) {
            $this->migrationStatus[] = [
                'step' => 'installation',
                'status' => 'error',
                'message' => 'Falha durante a configuração inicial.',
            ];
            $this->errorMessage = 'Não foi possível concluir esta etapa. Os dados existentes não foram removidos.';
        }
    }

    public function createDemoData(InstallationManager $installation): void
    {
        $this->resetMessages();

        if ($this->demoMode === 'clean') {
            $installation->markStepCompleted(6);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(7, $installation);
            $this->demoStatus = ['status' => 'ok', 'message' => 'Instalação limpa selecionada. Nenhum dado demonstrativo foi criado.'];

            return;
        }

        try {
            $client = ApiClient::query()->updateOrCreate(
                ['name' => 'Demo Mobile App'],
                ['description' => 'Dados demonstrativos identificados pelo nome Demo.', 'is_active' => false],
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
                    'description' => 'Upstream demonstrativo; permanece inativo.',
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
                'message' => 'Dados demonstrativos criados como inativos.',
            ];
            $installation->markStepCompleted(6);
            $this->completed = $installation->readState()['completed'] ?? $this->completed;
            $this->goToStep(7, $installation);
        } catch (\Throwable) {
            $this->demoStatus = ['status' => 'error', 'message' => 'Não foi possível criar os dados demonstrativos.'];
            $this->errorMessage = 'Falha ao criar dados demonstrativos.';
        }
    }

    public function finalize(InstallationManager $installation): void
    {
        $this->resetMessages();
        $required = ['1', '2', '3', '4', '5', '6'];
        $completed = array_values(array_unique(array_map('strval', $installation->readState()['completed'] ?? [])));
        if (array_diff($required, $completed) !== []) {
            $this->resetInstallationState($installation);
            $this->errorMessage = 'A instalação foi revertida ao início porque existiam etapas obrigatórias pendentes.';

            return;
        }

        try {
            $installationRecord = Installation::query()->first();
            if ($installationRecord) {
                $installationRecord->update([
                    'status' => 'installed',
                    'current_step' => 7,
                    'completed_steps' => $required,
                    'installed_at' => now(),
                ]);
            } else {
                Installation::query()->create([
                    'status' => 'installed',
                    'current_step' => 7,
                    'completed_steps' => $required,
                    'installed_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            $this->errorMessage = 'Não foi possível registrar o estado permanente da instalação.';

            return;
        }

        $installation->finalize([
            'postgresql' => 'connected',
            'redis' => 'verified',
            'administrator' => 'created',
            'roles_permissions' => 'configured',
            'demo_mode' => $this->demoMode,
        ]);
        $this->goToStep(7, $installation);
        $this->feedbackMessage = 'GoGate instalado com sucesso.';
    }

    public function goToStep(int $step, InstallationManager $installation): void
    {
        $completed = array_values(array_unique(array_map('strval', $installation->readState()['completed'] ?? [])));
        $requiredBeforeStep = array_map('strval', range(1, max(0, $step - 1)));
        if ($step > 1 && array_diff($requiredBeforeStep, $completed) !== []) {
            $this->resetInstallationState($installation);
            $this->errorMessage = 'A instalação foi revertida ao início porque uma etapa foi acessada fora da sequência.';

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
