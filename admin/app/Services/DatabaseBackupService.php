<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class DatabaseBackupService
{
    public const MIN_FREE_BYTES = 50 * 1024 * 1024; // 50 MiB safety floor

    public function run(DatabaseBackup $backup): DatabaseBackup
    {
        $disk = Storage::disk($backup->disk ?: 'local');
        $directory = dirname($backup->path);
        $disk->makeDirectory($directory);
        $absolutePath = $disk->path($backup->path);

        $backup->update([
            'status' => 'running',
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $freeSpace = @disk_free_space(dirname($absolutePath));
            if ($freeSpace !== false && $freeSpace < self::MIN_FREE_BYTES) {
                throw new RuntimeException('Insufficient disk space to create backup.');
            }

            $connectionName = (string) config('database.default');
            $connection = config("database.connections.{$connectionName}", []);
            $driver = (string) ($connection['driver'] ?? '');

            if ($driver !== 'pgsql') {
                throw new RuntimeException("PostgreSQL backups require the 'pgsql' database driver (got '{$driver}').");
            }

            $command = $this->buildPgDumpCommand($connection, $backup, $absolutePath);
            $env = [];
            if (! empty($connection['password'])) {
                $env['PGPASSWORD'] = (string) $connection['password'];
            }

            $process = new Process($command, env: $env, timeout: 600);
            $process->run();

            if (! $process->isSuccessful()) {
                @unlink($absolutePath);
                $error = trim($process->getErrorOutput() ?: $process->getOutput());
                // Redact password if ever echoed.
                if (! empty($connection['password'])) {
                    $error = str_replace((string) $connection['password'], '[REDACTED]', $error);
                }

                throw new RuntimeException($error !== '' ? $error : 'pg_dump failed with exit code '.$process->getExitCode());
            }

            if (! is_file($absolutePath) || filesize($absolutePath) === 0) {
                @unlink($absolutePath);
                throw new RuntimeException('Backup file was not created or is empty.');
            }

            $backup->update([
                'status' => 'completed',
                'size_bytes' => (int) filesize($absolutePath),
                'completed_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            $backup->update([
                'status' => 'failed',
                'error_message' => substr($exception->getMessage(), 0, 2000),
                'completed_at' => now(),
            ]);
        }

        return $backup->fresh();
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<int, string>
     */
    public function buildPgDumpCommand(array $connection, DatabaseBackup $backup, string $outputPath): array
    {
        $command = [
            (string) config('gogate.pg_dump_binary', 'pg_dump'),
            '--format=plain',
            '--no-owner',
            '--no-privileges',
            '--host='.(string) ($connection['host'] ?? '127.0.0.1'),
            '--port='.(string) ($connection['port'] ?? 5432),
            '--username='.(string) ($connection['username'] ?? 'postgres'),
            '--dbname='.(string) ($connection['database'] ?? 'gogate'),
            '--file='.$outputPath,
        ];

        // Preserve table schemas, indexes, constraints and sequences while omitting data when excluded.
        if (! $backup->include_request_logs) {
            $command[] = '--exclude-table-data=public.gateway_request_logs';
        }
        if (! $backup->include_audit_logs) {
            $command[] = '--exclude-table-data=public.audit_logs';
        }

        return $command;
    }

    public function delete(DatabaseBackup $backup): void
    {
        $disk = Storage::disk($backup->disk ?: 'local');
        if ($backup->path && $disk->exists($backup->path)) {
            $disk->delete($backup->path);
        }
        $backup->delete();
    }
}
