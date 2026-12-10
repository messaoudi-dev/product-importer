<?php

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Jobs\ImportProductsJob;
use App\Models\ImportRun;
use App\Services\ProductImporter;

it('passes the run and the encoding to processRun and does nothing else', function () {
    $run = ImportRun::factory()->create();
    $importer = Mockery::mock(ProductImporter::class);
    $importer->shouldReceive('processRun')
        ->once()
        ->with(Mockery::on(fn (ImportRun $given): bool => $given->is($run)), 'windows-1252')
        ->andReturn($run);
    app()->instance(ProductImporter::class, $importer);

    app()->call([new ImportProductsJob($run, 'windows-1252'), 'handle']);
});

it('is tried once, may run for 30 minutes and is dropped when its run was deleted', function () {
    $job = new ImportProductsJob(ImportRun::factory()->create(), 'UTF-8');

    expect($job->tries)->toBe(1)
        ->and($job->timeout)->toBe(1800)
        ->and($job->deleteWhenMissingModels)->toBeTrue();
});

it('gives the database queue a retry_after greater than the job timeout, so a running job is never handed out twice', function () {
    $job = new ImportProductsJob(ImportRun::factory()->create(), 'UTF-8');

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($job->timeout);
});

it('fails a running run with the reason in line 0 when the job fails', function () {
    $run = ImportRun::factory()->create(['status' => ImportStatus::Running, 'started_at' => now()]);

    (new ImportProductsJob($run, 'UTF-8'))->failed(new RuntimeException('The worker timed out.'));

    $run = $run->fresh();
    $entry = $run->importErrors()->sole();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->finished_at)->not->toBeNull()
        ->and($entry->line_number)->toBe(0)
        ->and($entry->level)->toBe(ImportLevel::Error)
        ->and($entry->message)->toBe('The import job failed: The worker timed out.');
});

it('fails a pending run when the job fails before it could start', function () {
    $run = ImportRun::factory()->create();

    (new ImportProductsJob($run, 'UTF-8'))->failed(new RuntimeException('The worker crashed.'));

    expect($run->fresh()->status)->toBe(ImportStatus::Failed)
        ->and($run->importErrors()->sole()->line_number)->toBe(0);
});

it('leaves a completed run unchanged when the job fails afterwards', function () {
    $run = ImportRun::factory()->create();
    $job = new ImportProductsJob($run, 'UTF-8');

    // The job still holds the run as it was loaded, pending; meanwhile the run completed in the database.
    ImportRun::query()->whereKey($run->id)->update([
        'status' => ImportStatus::Completed,
        'total_rows' => 3,
        'imported_rows' => 3,
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);
    $before = $run->fresh()->toArray();

    $job->failed(new RuntimeException('The worker timed out.'));

    expect($run->fresh()->toArray())->toBe($before)
        ->and($run->importErrors()->count())->toBe(0);
});
