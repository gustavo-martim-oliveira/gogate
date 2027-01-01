<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DatabaseBackup;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupDownloadController extends Controller
{
    public function __invoke(DatabaseBackup $backup, AuditLogger $audit): StreamedResponse
    {
        abort_unless(Auth::user()?->can('backups.download'), 403);
        abort_unless($backup->status === 'completed', 404);

        $disk = Storage::disk($backup->disk ?: 'local');
        abort_unless($disk->exists($backup->path), 404);

        $audit->record(Auth::user(), 'backup.downloaded', 'database_backup', $backup->id, [
            'filename' => $backup->filename,
            'size_bytes' => $backup->size_bytes,
        ]);

        return $disk->download($backup->path, basename($backup->filename), [
            'Content-Type' => 'application/sql',
        ]);
    }
}
