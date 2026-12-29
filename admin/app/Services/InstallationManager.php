<?php

namespace App\Services;

use App\Models\Installation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Throwable;

class InstallationManager
{
    private string $directory;

    private string $markerPath;

    private string $statePath;

    private string $databasePath;

    public function __construct()
    {
        $this->directory = storage_path('app/gogate');
        $this->markerPath = $this->directory.'/installed.lock';
        $this->statePath = $this->directory.'/installation.json';
        $this->databasePath = $this->directory.'/database.json';
    }

    public function isInstalled(): bool
    {
        $marker = $this->readMarker();
        if (($marker['status'] ?? null) === 'installed') {
            return true;
        }

        try {
            if (SchemaTableExists::installationTableExists()) {
                $installed = Installation::query()->where('status', 'installed')->exists();
                if ($installed) {
                    $this->finalize(['source' => 'database']);
                }

                return $installed;
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    public function readMarker(): array
    {
        if (! is_file($this->markerPath)) {
            return [];
        }

        try {
            $data = json_decode((string) file_get_contents($this->markerPath), true);

            return is_array($data) ? $data : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function readState(): array
    {
        if (! is_file($this->statePath)) {
            return ['step' => 1, 'completed' => []];
        }

        try {
            $data = json_decode((string) file_get_contents($this->statePath), true);

            return is_array($data) ? array_replace(['step' => 1, 'completed' => []], $data) : ['step' => 1, 'completed' => []];
        } catch (Throwable) {
            return ['step' => 1, 'completed' => []];
        }
    }

    public function writeState(array $state): void
    {
        $this->ensureDirectory();
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $temporary = $this->statePath.'.tmp';
        file_put_contents($temporary, $json ?: '{}', LOCK_EX);
        chmod($temporary, 0600);
        rename($temporary, $this->statePath);
    }

    public function setLocale(string $locale): void
    {
        $state = $this->readState();
        $state['locale'] = $locale;
        $this->writeState($state);
    }

    public function readLocale(): string
    {
        $state = $this->readState();
        $locale = (string) ($state['locale'] ?? '');

        return in_array($locale, ['pt_BR', 'en', 'ru'], true) ? $locale : 'pt_BR';
    }

    public function markStepCompleted(int|string $step): void
    {
        $state = $this->readState();
        $completed = array_values(array_unique(array_merge($state['completed'] ?? [], [(string) $step])));
        $state['completed'] = $completed;
        $this->writeState($state);
    }

    public function setStep(int $step): void
    {
        $state = $this->readState();
        $state['step'] = $step;
        $this->writeState($state);
    }

    public function setDatabaseConfig(array $database): void
    {
        $this->ensureDirectory();
        $payload = [
            'host' => (string) ($database['host'] ?? ''),
            'port' => (string) ($database['port'] ?? '5432'),
            'database' => (string) ($database['database'] ?? ''),
            'username' => (string) ($database['username'] ?? ''),
            'password' => (string) ($database['password'] ?? ''),
        ];
        $temporary = $this->databasePath.'.tmp';
        file_put_contents($temporary, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        chmod($temporary, 0600);
        rename($temporary, $this->databasePath);

        config()->set('database.default', 'pgsql');
        config()->set('database.connections.pgsql.host', $payload['host']);
        config()->set('database.connections.pgsql.port', $payload['port']);
        config()->set('database.connections.pgsql.database', $payload['database']);
        config()->set('database.connections.pgsql.username', $payload['username']);
        config()->set('database.connections.pgsql.password', $payload['password']);
        putenv('DB_CONNECTION=pgsql');
        putenv('DB_HOST='.$payload['host']);
        putenv('DB_PORT='.$payload['port']);
        putenv('DB_DATABASE='.$payload['database']);
        putenv('DB_USERNAME='.$payload['username']);
        putenv('DB_PASSWORD='.$payload['password']);
        DB::purge('pgsql');
    }

    public function testPostgres(array $database): array
    {
        $host = trim((string) ($database['host'] ?? ''));
        $port = (int) ($database['port'] ?? 5432);
        $name = trim((string) ($database['database'] ?? ''));
        $username = trim((string) ($database['username'] ?? ''));
        $password = (string) ($database['password'] ?? '');

        if ($host === '' || $name === '' || $username === '' || $port < 1) {
            return ['status' => 'error', 'message' => __('installer.postgres_failed')];
        }

        try {
            $pdo = new \PDO(
                "pgsql:host={$host};port={$port};dbname={$name}",
                $username,
                $password,
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_TIMEOUT => 3,
                ],
            );
            $version = (string) $pdo->query('select version()')->fetchColumn();

            return ['status' => 'ok', 'message' => __('installer.postgres_connected'), 'version' => $version];
        } catch (Throwable $exception) {
            return ['status' => 'error', 'message' => __('installer.postgres_failed').' -> '.$exception->getMessage()];
        }
    }

    public function testRedis(): array
    {
        try {
            $pong = (string) Redis::connection()->ping();

            return ['status' => 'ok', 'message' => 'Redis respondeu: '.$pong];
        } catch (Throwable) {
            return ['status' => 'error', 'message' => __('errors.communication_failed').' (Redis)'];
        }
    }

    public function testReverb(): array
    {
        $host = (string) config('broadcasting.connections.reverb.options.host');
        $port = (int) config('broadcasting.connections.reverb.options.port', 8081);
        if ($host === '' || $port < 1) {
            return ['status' => 'warning', 'message' => 'Reverb', 'configured' => false];
        }

        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, 2);
        if (! is_resource($socket)) {
            return ['status' => 'warning', 'message' => 'Reverb', 'configured' => true];
        }
        fclose($socket);

        return ['status' => 'ok', 'message' => 'Reverb OK', 'configured' => true];
    }

    public function testGateway(): array
    {
        $url = rtrim((string) config('services.gateway.public_url', 'http://gateway:8080'), '/');
        try {
            $response = Http::timeout(2)->get($url.'/health');
            if ($response->successful()) {
                return ['status' => 'ok', 'message' => 'Data Plane respondeu.', 'body' => $response->json()];
            }

            return ['status' => 'warning', 'message' => 'Gateway HTTP '.$response->status()];
        } catch (Throwable) {
            return ['status' => 'warning', 'message' => __('errors.communication_failed').' (Gateway)'];
        }
    }

    public function resetInstallation(): void
    {
        $this->ensureDirectory();
        foreach ([$this->markerPath, $this->statePath, $this->databasePath] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->writeState([
            'step' => 1,
            'completed' => [],
        ]);

        try {
            if (SchemaTableExists::installationTableExists()) {
                Installation::query()->delete();
            }
        } catch (Throwable) {
            // A PostgreSQL indisponível não impede o reinício seguro do assistente local.
        }
    }

    public function finalize(array $summary = []): void
    {
        $this->ensureDirectory();
        $state = $this->readState();
        $summary['locale'] = (string) ($state['locale'] ?? 'pt_BR');
        $marker = [
            'status' => 'installed',
            'installed_at' => now()->toIso8601String(),
            'summary' => $summary,
        ];
        $temporary = $this->markerPath.'.tmp';
        file_put_contents($temporary, json_encode($marker, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        chmod($temporary, 0600);
        rename($temporary, $this->markerPath);
    }

    public function databaseConfig(): array
    {
        if (! is_file($this->databasePath)) {
            return [];
        }
        try {
            $data = json_decode((string) file_get_contents($this->databasePath), true);

            return is_array($data) ? $data : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function ensureDirectory(): void
    {
        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0700, true);
        }
        chmod($this->directory, 0700);
    }
}
