<?php

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Models\ImportError;
use App\Models\ImportRun;
use App\Models\Product;
use App\Services\ProductImporter;
use Illuminate\Support\Facades\Exceptions;

function importFile(string $path, string $encoding = 'UTF-8'): ImportRun
{
    return app(ProductImporter::class)->import($path, $encoding);
}

/**
 * Writes a valid CSV file with the given number of data rows to the temp directory and returns its path.
 */
function writeCsvWithRows(int $rowCount): string
{
    $path = tempnam(sys_get_temp_dir(), 'products_');
    $lines = ['sku;name;price;stock'];

    for ($row = 1; $row <= $rowCount; $row++) {
        $lines[] = "SKU-{$row};Produkt {$row};9,99;5";
    }

    file_put_contents($path, implode("\n", $lines)."\n");

    return $path;
}

it('completes a run for a valid file and records start, end and the number of rows', function () {
    $path = fixturePath('products_valid.csv');

    $run = importFile($path)->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->filename)->toBe($path)
        ->and($run->total_rows)->toBe(3)
        ->and($run->started_at)->not->toBeNull()
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->importErrors)->toBeEmpty();
});

it('does not count blank lines as rows', function () {
    $run = importFile(fixturePath('products_blank_lines.csv'))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(3);
});

it('reads the header of a file with a BOM without reporting sku as missing', function () {
    $run = importFile(fixturePath('products_bom.csv'))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(3)
        ->and($run->importErrors)->toBeEmpty();
});

it('fails the run and names all missing required columns in one entry in line 0', function () {
    $run = importFile(fixturePath('products_missing_columns.csv'))->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->total_rows)->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and($run->importErrors)->toHaveCount(1);

    $entry = $run->importErrors->first();

    expect($entry->line_number)->toBe(0)
        ->and($entry->level)->toBe(ImportLevel::Error)
        ->and($entry->field)->toBeNull()
        ->and($entry->message)->toBe('Required columns are missing: price, stock.');
});

it('records one warning per unknown column in line 0 and still completes the run', function () {
    $run = importFile(fixturePath('products_unknown_columns.csv'))->fresh();

    $warnings = $run->importErrors()->where('level', ImportLevel::Warning)->orderBy('id')->get();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(1)
        ->and($warnings->pluck('field')->all())->toBe(['farbe', 'gewicht'])
        ->and($warnings->pluck('line_number')->unique()->all())->toBe([0])
        ->and($warnings->first()->message)->toBe('Unknown column "farbe" was ignored.')
        ->and($run->warning_count)->toBe($warnings->count());
});

it('fails the run with an entry in line 0 when the file cannot be read, without reporting it as a bug', function () {
    Exceptions::fake();

    $run = importFile(fixturePath('does_not_exist.csv'))->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->importErrors)->toHaveCount(1)
        ->and($run->importErrors->first()->line_number)->toBe(0)
        ->and($run->importErrors->first()->message)->toContain('does not exist or is not readable');

    Exceptions::assertNothingReported();
});

it('fails the run with an entry in line 0 when the encoding is not supported', function () {
    $run = importFile(fixturePath('products_valid.csv'), 'utf-16')->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->importErrors)->toHaveCount(1)
        ->and($run->importErrors->first()->line_number)->toBe(0)
        ->and($run->importErrors->first()->message)->toContain('Unsupported encoding "utf-16"');
});

it('fails the run for a path over 255 characters and keeps its end, marked as incomplete', function () {
    $path = str_repeat('a/', 150).'products.csv';

    $run = importFile($path)->fresh();
    $entry = $run->importErrors->first();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and(mb_strlen($run->filename))->toBe(255)
        ->and($run->filename)->toStartWith('...')
        ->and($run->filename)->toEndWith('/products.csv')
        ->and($run->importErrors)->toHaveCount(1)
        ->and($entry->line_number)->toBe(0)
        ->and($entry->value)->toBe($path)
        ->and($entry->message)->toBe('The file path must not exceed 255 characters.');
});

it('measures the path length in characters, not bytes', function () {
    // 213 characters, but 413 bytes: strlen() would reject it as too long.
    $path = str_repeat('ä', 200).'/products.csv';

    $run = importFile($path)->fresh();

    expect($run->filename)->toBe($path)
        ->and($run->importErrors->first()->message)->toContain('does not exist or is not readable');
});

it('keeps the entry in line 0 and the committed blocks when an exception aborts the run inside a block', function () {
    Exceptions::fake();
    $path = writeCsvWithRows(ProductImporter::BLOCK_SIZE + 100);

    // Fails while the second block writes its counters, inside its transaction.
    ImportRun::updating(function (ImportRun $run): void {
        if ($run->total_rows > ProductImporter::BLOCK_SIZE) {
            throw new RuntimeException('Simulated database failure.');
        }
    });

    try {
        $run = importFile($path);
    } finally {
        unlink($path);
    }

    $entry = ImportError::query()->where('import_run_id', $run->id)->where('line_number', 0)->first();

    expect($run->fresh()->status)->toBe(ImportStatus::Failed)
        ->and($run->fresh()->total_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($entry)->not->toBeNull()
        ->and($entry->level)->toBe(ImportLevel::Error)
        ->and($entry->message)->toBe('The import was aborted by an unexpected error: Simulated database failure.');

    Exceptions::assertReported(RuntimeException::class);
});
