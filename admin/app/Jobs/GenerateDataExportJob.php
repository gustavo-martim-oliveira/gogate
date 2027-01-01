<?php

namespace App\Jobs;

use App\Models\DataExport;
use App\Services\DataExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateDataExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $exportId) {}

    public function handle(DataExportService $service): void
    {
        $export = DataExport::query()->find($this->exportId);
        if (! $export) {
            return;
        }

        $service->run($export);
    }
}
