<?php

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Jobs\ImportProductsJob;
use App\Models\ImportError;
use App\Models\ImportRun;
use App\Models\Product;
use App\Services\ProductImporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

/**
 * Replaces the importer with a mock that expects exactly one call and returns the given run.
 * The importer itself is tested with real files in ProductImporterTest.
 */
function importerReturns(ImportRun $run, string $file = 'products.csv', string $encoding = 'UTF-8'): void
{
    $importer = Mockery::mock(ProductImporter::class);
    $importer->shouldReceive('import')->once()->with($file, $encoding)->andReturn($run);

    app()->instance(ProductImporter::class, $importer);
}

/**
 * @return array{0: int, 1: string} exit code and output
 */
function runImportCommand(array $arguments = ['file' => 'products.csv']): array
{
    $exitCode = Artisan::call('products:import', $arguments);

    return [$exitCode, Artisan::output()];
}

it('prints the counters of a clean run and returns 0', function () {
    $run = ImportRun::factory()->completed()->create([
        'filename' => '/data/products.csv',
        'total_rows' => 3,
        'imported_rows' => 3,
    ]);
    importerReturns($run);

    [$exitCode, $output] = runImportCommand();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain("Import run #{$run->id} completed")
        ->and($output)->toMatch('#File\s*\.+\s*/data/products\.csv\s*$#m')
        ->and($output)->toMatch('/Total rows\s*\.+\s*3/')
        ->and($output)->toMatch('/Imported\s*\.+\s*3/')
        ->and($output)->toMatch('/Failed\s*\.+\s*0/')
        ->and($output)->toMatch('/Overwritten\s*\.+\s*0/')
        ->and($output)->toMatch('/Warnings\s*\.+\s*0/')
        ->and($output)->not->toContain('Message');
});

it('returns 0 for a completed run with rejected rows and lists its entries', function () {
    $run = ImportRun::factory()->completed()->create([
        'total_rows' => 2,
        'imported_rows' => 1,
        'failed_rows' => 1,
    ]);
    ImportError::factory()->for($run)->create(['line_number' => 3, 'field' => 'price', 'message' => 'The price is required.']);
    importerReturns($run);

    [$exitCode, $output] = runImportCommand();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain("Import run #{$run->id} completed with 1 failed row")
        ->and($output)->toMatch('/\|\s*3\s*\|\s*error\s*\|\s*price\s*\|\s*The price is required\.\s*\|/')
        ->and($output)->not->toContain('more entries');
});

it('returns 1 for a failed run and shows the entry in line 0', function () {
    $run = ImportRun::factory()->failed()->create();
    ImportError::factory()->for($run)->create([
        'line_number' => 0,
        'field' => null,
        'value' => null,
        'message' => 'Required columns are missing: price, stock.',
    ]);
    importerReturns($run);

    [$exitCode, $output] = runImportCommand();

    expect($exitCode)->toBe(1)
        ->and($output)->toContain("Import run #{$run->id} failed")
        ->and($output)->toMatch('/\|\s*0\s*\|\s*error\s*\|\s*\|\s*Required columns are missing: price, stock\.\s*\|/');
});

it('throws instead of guessing an exit code when a synchronous run is neither completed nor failed', function () {
    importerReturns(ImportRun::factory()->create(['status' => ImportStatus::Running]));

    expect(fn () => runImportCommand())->toThrow(LogicException::class, 'ended with status "running"');
});

it('passes the file and the encoding to the importer', function () {
    importerReturns(ImportRun::factory()->completed()->create(), 'exports/produkte.csv', 'windows-1252');

    [$exitCode] = runImportCommand(['file' => 'exports/produkte.csv', '--encoding' => 'windows-1252']);

    expect($exitCode)->toBe(0);
});

it('shows errors before warnings, so a late error is not hidden behind early warnings', function () {
    $run = ImportRun::factory()->completed()->create(['total_rows' => 13, 'imported_rows' => 12, 'failed_rows' => 1]);

    foreach (range(2, 13) as $lineNumber) {
        ImportError::factory()->warning()->for($run)->create([
            'line_number' => $lineNumber,
            'message' => "Warning in line {$lineNumber}.",
        ]);
    }

    ImportError::factory()->for($run)->create(['line_number' => 400, 'message' => 'The only error, in line 400.']);
    importerReturns($run);

    [, $output] = runImportCommand();

    // One error plus the first nine warnings by line number make ten; warnings in lines 11 to 13 remain.
    expect($output)->toContain('The only error, in line 400.')
        ->and(strpos($output, 'The only error'))->toBeLessThan(strpos($output, 'Warning in line 2.'))
        ->and($output)->toContain('Warning in line 10.')
        ->and($output)->not->toContain('Warning in line 11.')
        ->and($output)->toContain("... and 3 more entries in import_errors for run #{$run->id}.");
});

it('orders the warnings by line number', function () {
    $run = ImportRun::factory()->completed()->create();

    foreach ([9, 4, 7] as $lineNumber) {
        ImportError::factory()->warning()->for($run)->create([
            'line_number' => $lineNumber,
            'message' => "Warning in line {$lineNumber}.",
        ]);
    }

    importerReturns($run);

    [, $output] = runImportCommand();

    expect(strpos($output, 'Warning in line 4.'))->toBeLessThan(strpos($output, 'Warning in line 7.'))
        ->and(strpos($output, 'Warning in line 7.'))->toBeLessThan(strpos($output, 'Warning in line 9.'));
});

it('returns a non-zero exit code for a file with a missing required column and prints its counters as 0', function () {
    [$exitCode, $output] = runImportCommand(['file' => fixturePath('products_missing_columns.csv')]);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('Required columns are missing: price, stock.')
        ->and($output)->toMatch('/Total rows\s*\.+\s*0\s*$/m')
        ->and($output)->toMatch('/Imported\s*\.+\s*0\s*$/m')
        ->and($output)->toMatch('/Failed\s*\.+\s*0\s*$/m')
        ->and($output)->toMatch('/Overwritten\s*\.+\s*0\s*$/m');
});

it('returns 0 for a file that runs through and rejects some rows', function () {
    $this->artisan('products:import', ['file' => fixturePath('products_invalid_rows.csv')])
        ->expectsOutputToContain('completed with 3 failed rows')
        ->expectsOutputToContain('The price is required.')
        ->assertExitCode(0);

    expect(ImportRun::query()->sole()->status)->toBe(ImportStatus::Completed)
        ->and(ImportError::query()->where('level', ImportLevel::Error)->count())->toBe(3);
});

it('queues the job with the run and the encoding, prints the run number and returns 0', function () {
    Queue::fake();

    [$exitCode, $output] = runImportCommand([
        'file' => fixturePath('products_windows1252.csv'),
        '--encoding' => 'windows-1252',
        '--queue' => true,
    ]);

    $run = ImportRun::query()->sole();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain("Import run #{$run->id} queued")
        ->and($output)->toMatch('/Status\s*\.+\s*pending\s*$/m');

    Queue::assertPushedTimes(ImportProductsJob::class, 1);
    Queue::assertPushed(
        ImportProductsJob::class,
        fn (ImportProductsJob $job): bool => $job->run->is($run) && $job->encoding === 'windows-1252',
    );
});

it('leaves a queued run pending without writing any product', function () {
    Queue::fake();

    runImportCommand(['file' => fixturePath('products_valid.csv'), '--queue' => true]);

    $run = ImportRun::query()->sole();

    expect($run->status)->toBe(ImportStatus::Pending)
        ->and($run->started_at)->toBeNull()
        ->and(Product::query()->count())->toBe(0);
});

it('queues nothing and returns a non-zero exit code when the path is too long', function () {
    Queue::fake();

    [$exitCode, $output] = runImportCommand([
        'file' => sys_get_temp_dir().'/'.str_repeat('a/', 150).'products.csv',
        '--queue' => true,
    ]);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('The file path must not exceed 255 characters.')
        ->and(ImportRun::query()->sole()->status)->toBe(ImportStatus::Failed);

    Queue::assertNothingPushed();
});
