<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataExport;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportDownloadController extends Controller
{
    public function __invoke(DataExport $export, AuditLogger $audit): StreamedResponse
    {
        abort_unless(Auth::user()?->can($export->requiredPermission()), 403);
        abort_unless($export->status === 'completed' && $export->path !== null, 404);

        $disk = Storage::disk($export->disk ?: 'local');
        abort_unless($disk->exists($export->path), 404);

        $audit->record(Auth::user(), 'export.downloaded', 'data_export', $export->id, [
            'export_type' => $export->export_type,
            'format' => $export->format,
            'row_count' => $export->row_count,
        ]);

        $contentType = $export->format === 'json' ? 'application/json' : 'text/csv; charset=utf-8';

        return $disk->download($export->path, basename($export->path), [
            'Content-Type' => $contentType,
        ]);
    }
}
