<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Customers\CustomerImporter;
use App\Enums\CustomerImportStatus;
use App\Models\CustomerImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class AggregateCustomerImportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $importId) {}

    public function handle(CustomerImporter $importer): void
    {
        $import = CustomerImport::query()->find($this->importId);
        if ($import === null || $import->status !== CustomerImportStatus::Processing) {
            return;
        }

        $importer->process($import);
    }

    /** The worker died or timed out: mark the import failed and make sure the raw file is gone. */
    public function failed(?Throwable $e): void
    {
        $import = CustomerImport::query()->find($this->importId);
        if ($import === null) {
            return;
        }
        $import->deleteRawFile();
        if ($import->status === CustomerImportStatus::Processing) {
            $import->update(['status' => CustomerImportStatus::Failed, 'error' => 'Aggregation stopped: '.($e?->getMessage() ?? 'the worker stopped.')]);
        }
    }
}
