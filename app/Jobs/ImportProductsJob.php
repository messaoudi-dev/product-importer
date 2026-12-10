<?php

namespace App\Jobs;

use App\Models\ImportRun;
use App\Services\ProductImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Processes a run that the Artisan command created with --queue. All import logic lives in ProductImporter.
 */
class ImportProductsJob implements ShouldQueue
{
    use Queueable;

    /**
     * No retry: a second attempt would count on top of the counters of the first one.
     */
    public int $tries = 1;

    /**
     * 30 minutes for large files. The queue's retry_after must be greater, or the job is handed out twice.
     */
    public int $timeout = 1800;

    /**
     * A run deleted before the worker got to it has nothing left to import.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ImportRun $run, public string $encoding) {}

    public function handle(ProductImporter $importer): void
    {
        $importer->processRun($this->run, $this->encoding);
    }

    /**
     * Called when the job itself fails, e.g. on a timeout or a crashed worker. Without it the run would stay running forever.
     */
    public function failed(Throwable $exception): void
    {
        app(ProductImporter::class)->markAsFailed($this->run, sprintf('The import job failed: %s', $exception->getMessage()));
    }
}
