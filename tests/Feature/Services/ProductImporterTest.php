<?php

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Models\Category;
use App\Models\ImportError;
use App\Models\ImportRun;
use App\Models\Product;
use App\Services\ProductImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;

afterEach(function () {
    File::deleteDirectory(temporaryCsvDirectory());
});

function importFile(string $path, string $encoding = 'UTF-8'): ImportRun
{
    return app(ProductImporter::class)->import($path, $encoding);
}

function temporaryCsvDirectory(): string
{
    return sys_get_temp_dir().DIRECTORY_SEPARATOR.'product-importer-tests';
}

/**
 * Writes a CSV file with the header "sku;name;price;stock" and the given data lines, and returns its path.
 * The first data line is line 2 of the file.
 *
 * @param  list<string>  $dataLines
 */
function writeCsv(array $dataLines, string $header = 'sku;name;price;stock'): string
{
    File::ensureDirectoryExists(temporaryCsvDirectory());
    $path = tempnam(temporaryCsvDirectory(), 'products_');
    file_put_contents($path, implode("\n", [$header, ...$dataLines])."\n");

    return $path;
}

/**
 * A valid CSV file with the given number of data rows: SKU-1 in line 2, SKU-2 in line 3 and so on.
 */
function writeCsvWithRows(int $rowCount): string
{
    $lines = [];

    for ($row = 1; $row <= $rowCount; $row++) {
        $lines[] = "SKU-{$row};Produkt {$row};9,99;5";
    }

    return writeCsv($lines);
}

/**
 * @return list<string>
 */
function warningMessages(ImportRun $run): array
{
    return $run->importErrors()->where('level', ImportLevel::Warning)->orderBy('id')->pluck('message')->all();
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

it('fails the run and names all missing required columns in one entry in line 0, without reporting it as a bug', function () {
    Exceptions::fake();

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

    Exceptions::assertNothingReported();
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

it('fails the run with an entry in line 0 when the encoding is not supported, without reporting it as a bug', function () {
    Exceptions::fake();

    $run = importFile(fixturePath('products_valid.csv'), 'utf-16')->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->importErrors)->toHaveCount(1)
        ->and($run->importErrors->first()->line_number)->toBe(0)
        ->and($run->importErrors->first()->message)->toContain('Unsupported encoding "utf-16"');

    Exceptions::assertNothingReported();
});

it('fails the run for a path over 255 characters and keeps its end, marked as incomplete, without reporting it as a bug', function () {
    Exceptions::fake();
    $path = temporaryCsvDirectory().'/'.str_repeat('a/', 150).'products.csv';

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

    Exceptions::assertNothingReported();
});

it('measures the path length in characters, not bytes', function () {
    // An absolute path of exactly 250 characters; every ä takes two bytes, so it is far beyond 255 bytes.
    $directory = temporaryCsvDirectory().'/';
    $path = $directory.str_repeat('ä', 250 - mb_strlen($directory) - mb_strlen('/products.csv')).'/products.csv';

    expect(mb_strlen($path))->toBe(250)
        ->and(strlen($path))->toBeGreaterThan(ProductImporter::MAX_FILENAME_LENGTH);

    $run = importFile($path)->fresh();

    // Not rejected as too long: it gets as far as reading the file, which does not exist.
    expect($run->filename)->toBe($path)
        ->and($run->importErrors)->toHaveCount(1)
        ->and($run->importErrors->first()->message)->toContain('does not exist or is not readable');
});

it('stores a relative path as an absolute path, even when the file does not exist', function () {
    $run = importFile('does_not_exist.csv')->fresh();

    expect($run->filename)->toBe(getcwd().DIRECTORY_SEPARATOR.'does_not_exist.csv')
        ->and($run->status)->toBe(ImportStatus::Failed);
});

it('keeps an absolute path as it is', function () {
    $path = fixturePath('products_valid.csv');

    expect(app(ProductImporter::class)->createRun($path)->filename)->toBe($path);
});

it('returns a run with all counters at 0, not missing, when it fails before reading any row', function () {
    // Deliberately without fresh(): callers like the Artisan command use the returned run as it is.
    $run = importFile(fixturePath('products_missing_columns.csv'));

    expect($run->total_rows)->toBe(0)
        ->and($run->imported_rows)->toBe(0)
        ->and($run->failed_rows)->toBe(0)
        ->and($run->overwritten_rows)->toBe(0)
        ->and($run->warning_count)->toBe(0);
});

it('creates a pending run that has not started yet', function () {
    $run = app(ProductImporter::class)->createRun(fixturePath('products_valid.csv'))->fresh();

    expect($run->status)->toBe(ImportStatus::Pending)
        ->and($run->started_at)->toBeNull()
        ->and($run->finished_at)->toBeNull()
        ->and($run->total_rows)->toBe(0)
        ->and(Product::query()->count())->toBe(0);
});

it('processes a pending run created earlier, reading the file from the run', function () {
    $importer = app(ProductImporter::class);
    $run = $importer->createRun(fixturePath('products_windows1252.csv'));

    $run = $importer->processRun($run, 'windows-1252')->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->started_at)->not->toBeNull()
        ->and($run->total_rows)->toBe(3)
        ->and(Product::query()->where('sku', 'SKU-2001')->value('name'))->toBe('Küchenwaage');
});

it('fails a run with a too long path already in createRun, so it never becomes pending', function () {
    $run = app(ProductImporter::class)->createRun(temporaryCsvDirectory().'/'.str_repeat('a/', 150).'products.csv')->fresh();

    // Never started, but finished: the run was rejected before it could begin.
    expect($run->status)->toBe(ImportStatus::Failed)
        ->and($run->started_at)->toBeNull()
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->importErrors)->toHaveCount(1);
});

it('returns a run that is not pending unchanged instead of processing it again', function () {
    $importer = app(ProductImporter::class);
    $run = $importer->import(fixturePath('products_valid.csv'));
    $before = $run->fresh()->toArray();

    $importer->processRun($run);

    expect($run->fresh()->toArray())->toBe($before)
        ->and(ImportError::query()->count())->toBe(0);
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

    $run = importFile($path);

    $entry = ImportError::query()->where('import_run_id', $run->id)->where('line_number', 0)->first();

    expect($run->fresh()->status)->toBe(ImportStatus::Failed)
        ->and($run->fresh()->total_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($entry)->not->toBeNull()
        ->and($entry->level)->toBe(ImportLevel::Error)
        ->and($entry->message)->toBe('The import was aborted by an unexpected error: Simulated database failure.');

    Exceptions::assertReported(RuntimeException::class);
});

it('rolls back the products of the aborted block, not only its counters', function () {
    Exceptions::fake();
    $path = writeCsvWithRows(ProductImporter::BLOCK_SIZE + 100);
    $failingSku = 'SKU-'.(ProductImporter::BLOCK_SIZE + 50);

    // Fails in the middle of the second block, after 49 of its products were already written.
    Product::creating(function (Product $product) use ($failingSku): void {
        if ($product->sku === $failingSku) {
            throw new RuntimeException('Simulated database failure.');
        }
    });

    $run = importFile($path)->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and(Product::query()->count())->toBe(ProductImporter::BLOCK_SIZE)
        ->and(Product::query()->where('sku', 'SKU-'.(ProductImporter::BLOCK_SIZE + 1))->exists())->toBeFalse()
        ->and($run->total_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($run->imported_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($run->importErrors()->where('line_number', 0)->count())->toBe(1);
});

/**
 * Makes writing the product of the given data row throw. Data row n is SKU-n in writeCsvWithRows(), in file line n + 1.
 */
function failWhenWritingDataRow(int $dataRow): void
{
    Product::creating(function (Product $product) use ($dataRow): void {
        if ($product->sku === "SKU-{$dataRow}") {
            throw new RuntimeException("Simulated failure in data row {$dataRow}.");
        }
    });
}

it('imports a file with exactly BLOCK_SIZE data rows completely', function () {
    $run = importFile(writeCsvWithRows(ProductImporter::BLOCK_SIZE))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($run->imported_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($run->total_rows)->toBe($run->imported_rows + $run->failed_rows + $run->overwritten_rows)
        ->and(Product::query()->count())->toBe(ProductImporter::BLOCK_SIZE);
});

it('imports a file with BLOCK_SIZE + 1 data rows completely', function () {
    $run = importFile(writeCsvWithRows(ProductImporter::BLOCK_SIZE + 1))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(ProductImporter::BLOCK_SIZE + 1)
        ->and($run->imported_rows)->toBe(ProductImporter::BLOCK_SIZE + 1)
        ->and($run->total_rows)->toBe($run->imported_rows + $run->failed_rows + $run->overwritten_rows)
        ->and(Product::query()->count())->toBe(ProductImporter::BLOCK_SIZE + 1);
});

it('keeps no product when the last data row of the first block fails', function () {
    Exceptions::fake();
    failWhenWritingDataRow(ProductImporter::BLOCK_SIZE);

    $run = importFile(writeCsvWithRows(ProductImporter::BLOCK_SIZE + 1))->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and(Product::query()->count())->toBe(0)
        ->and($run->total_rows)->toBe(0)
        ->and($run->imported_rows)->toBe(0);
});

it('keeps exactly the first block when the first data row of the second block fails', function () {
    Exceptions::fake();
    failWhenWritingDataRow(ProductImporter::BLOCK_SIZE + 1);

    $run = importFile(writeCsvWithRows(ProductImporter::BLOCK_SIZE + 1))->fresh();

    expect($run->status)->toBe(ImportStatus::Failed)
        ->and(Product::query()->count())->toBe(ProductImporter::BLOCK_SIZE)
        ->and(Product::query()->where('sku', 'SKU-'.ProductImporter::BLOCK_SIZE)->exists())->toBeTrue()
        ->and($run->total_rows)->toBe(ProductImporter::BLOCK_SIZE)
        ->and($run->imported_rows)->toBe(ProductImporter::BLOCK_SIZE);
});

it('completes a file with a header and no data row, with all counters at 0', function () {
    $run = importFile(writeCsvWithRows(0))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->total_rows)->toBe(0)
        ->and($run->imported_rows)->toBe(0)
        ->and($run->failed_rows)->toBe(0)
        ->and($run->overwritten_rows)->toBe(0)
        ->and($run->warning_count)->toBe(0)
        ->and($run->importErrors)->toBeEmpty();
});

it('writes valid rows as products with converted values', function () {
    importFile(fixturePath('products_valid.csv'));

    $product = Product::query()->where('sku', 'SKU-1002')->first();

    expect(Product::query()->count())->toBe(3)
        ->and($product->name)->toBe('Schneidebrett')
        ->and($product->description)->toBeNull()
        ->and($product->price_cents)->toBe(129900)
        ->and($product->stock)->toBe(8)
        ->and($product->currency)->toBe('EUR')
        ->and($product->active)->toBeTrue();
});

it('records one error per invalid row with its line number and imports the other rows', function () {
    $run = importFile(fixturePath('products_invalid_rows.csv'))->fresh();

    $errors = $run->importErrors()->where('level', ImportLevel::Error)->orderBy('line_number')->get();

    expect($errors->map(fn (ImportError $error): array => [$error->line_number, $error->field])->all())
        ->toBe([[3, 'price'], [5, 'stock'], [6, 'ean']])
        ->and(Product::query()->orderBy('sku')->pluck('sku')->all())->toBe(['SKU-7001', 'SKU-7003', 'SKU-7006'])
        ->and($run->failed_rows)->toBe(3)
        ->and($run->imported_rows)->toBe(3);
});

it('records two errors for a row with two invalid fields but counts it as one failed row', function () {
    $run = importFile(writeCsv(['SKU-1;Becher;;-1', 'SKU-2;Teller;5,00;1']))->fresh();

    expect($run->importErrors()->where('line_number', 2)->pluck('field')->sort()->values()->all())->toBe(['price', 'stock'])
        ->and($run->failed_rows)->toBe(1)
        ->and($run->imported_rows)->toBe(1);
});

it('rejects an English price instead of importing it as a hundred times the amount', function () {
    $run = importFile(fixturePath('products_english_price.csv'))->fresh();

    $error = $run->importErrors()->where('line_number', 2)->first();

    expect(Product::query()->where('sku', 'SKU-8001')->exists())->toBeFalse()
        ->and(Product::query()->where('price_cents', 19990)->exists())->toBeFalse()
        ->and($error->field)->toBe('price')
        ->and($error->value)->toBe('199.90')
        ->and(Product::query()->where('sku', 'SKU-8002')->value('price_cents'))->toBe(4990);
});

it('keeps umlauts from a windows-1252 file in the database', function () {
    importFile(fixturePath('products_windows1252.csv'), 'windows-1252');

    $product = Product::query()->where('sku', 'SKU-2001')->first();

    expect($product->name)->toBe('Küchenwaage')
        ->and($product->category->name)->toBe('Küche');
});

it('creates missing categories and links the products to them', function () {
    importFile(fixturePath('products_valid.csv'));

    expect(Category::query()->orderBy('slug')->pluck('name', 'slug')->all())->toBe(['garten' => 'Garten', 'kueche' => 'Küche'])
        ->and(Product::query()->where('sku', 'SKU-1001')->first()->category->slug)->toBe('kueche')
        ->and(Product::query()->where('sku', 'SKU-1002')->first()->category->slug)->toBe('kueche');
});

it('loads the existing categories of a block with a single query', function () {
    Category::factory()->create(['name' => 'Küche', 'slug' => 'kueche']);
    Category::factory()->create(['name' => 'Garten', 'slug' => 'garten']);
    $path = writeCsv(['SKU-1;Becher;1,00;1;Küche', 'SKU-2;Spaten;2,00;1;Garten', 'SKU-3;Teller;3,00;1;Küche'], 'sku;name;price;stock;category');

    $categorySelects = 0;
    DB::listen(function ($query) use (&$categorySelects): void {
        if (str_starts_with($query->sql, 'select') && str_contains($query->sql, '`categories`')) {
            $categorySelects++;
        }
    });

    importFile($path);

    expect($categorySelects)->toBe(1);
});

it('warns once per deviating category spelling and run, at the first line where it appears', function () {
    Category::factory()->create(['name' => 'Küche', 'slug' => 'kueche']);
    $path = writeCsv([
        'SKU-1;Becher;1,00;1;Küche',
        'SKU-2;Teller;1,00;1;Kueche',
        'SKU-3;Schale;1,00;1;Kueche',
        'SKU-4;Tasse;1,00;1;Kueche',
        'SKU-5;Glas;1,00;1;KÜCHE',
        'SKU-6;Krug;1,00;1;Kueche',
    ], 'sku;name;price;stock;category');

    $run = importFile($path)->fresh();
    $warnings = $run->importErrors()->where('level', ImportLevel::Warning)->orderBy('id')->get();

    expect($warnings->map(fn (ImportError $warning): array => [$warning->line_number, $warning->value])->all())
        ->toBe([[3, 'Kueche'], [6, 'KÜCHE']])
        ->and($warnings->first()->field)->toBe('category')
        ->and($warnings->first()->message)->toBe('Category "Kueche" matched existing category "Küche" (slug kueche); the existing name was kept.')
        ->and(Category::query()->count())->toBe(1)
        ->and(Category::query()->first()->name)->toBe('Küche')
        ->and(Product::query()->whereNull('category_id')->count())->toBe(0)
        ->and($run->imported_rows)->toBe(6);
});

it('imports a row without a category and warns once per spelling when the category has an empty slug', function () {
    $path = writeCsv([
        'SKU-1;Becher;1,00;1;!!!',
        'SKU-2;Teller;1,00;1;!!!',
        'SKU-3;Schale;1,00;1;???',
    ], 'sku;name;price;stock;category');

    $run = importFile($path)->fresh();

    expect(warningMessages($run))->toBe([
        'Category "!!!" does not produce a usable slug; the product was imported without a category.',
        'Category "???" does not produce a usable slug; the product was imported without a category.',
    ])
        ->and($run->importErrors()->where('level', ImportLevel::Warning)->pluck('line_number')->all())->toBe([2, 4])
        ->and(Product::query()->whereNull('category_id')->count())->toBe(3)
        ->and(Category::query()->count())->toBe(0)
        ->and($run->imported_rows)->toBe(3);
});

it('imports a row without a category when the slug would be longer than 255 characters', function () {
    // 200 characters pass the field rule, but 'de' turns every ä into ae: a slug of 400 characters.
    $categoryName = str_repeat('ä', 200);

    $run = importFile(writeCsv(["SKU-1;Becher;1,00;1;{$categoryName}"], 'sku;name;price;stock;category'))->fresh();

    expect($run->importErrors()->where('level', ImportLevel::Warning)->count())->toBe(1)
        ->and($run->importErrors()->first()->field)->toBe('category')
        ->and(Product::query()->where('sku', 'SKU-1')->value('category_id'))->toBeNull()
        ->and(Category::query()->count())->toBe(0)
        ->and($run->imported_rows)->toBe(1);
});

it('imports a row with a wrong EAN check digit, keeps the EAN as it is and warns', function () {
    $run = importFile(writeCsv(['SKU-1;Becher;1,00;1;4006381333932'], 'sku;name;price;stock;ean'))->fresh();

    $warning = $run->importErrors()->sole();

    expect(Product::query()->where('sku', 'SKU-1')->value('ean'))->toBe('4006381333932')
        ->and($warning->level)->toBe(ImportLevel::Warning)
        ->and($warning->line_number)->toBe(2)
        ->and($warning->field)->toBe('ean')
        ->and($warning->value)->toBe('4006381333932')
        // Without the expected digit: it would suggest fixing the last digit, whichever digit was mistyped.
        ->and($warning->message)->toBe('The EAN "4006381333932" has an invalid check digit; the product was imported anyway.');
});

it('counts a row with a wrong EAN check digit as imported and keeps the counters balanced', function () {
    $run = importFile(writeCsv(['SKU-1;Becher;1,00;1;4006381333932', 'SKU-2;Teller;1,00;1;'], 'sku;name;price;stock;ean'))->fresh();

    expect($run->status)->toBe(ImportStatus::Completed)
        ->and($run->imported_rows)->toBe(2)
        ->and($run->failed_rows)->toBe(0)
        ->and($run->total_rows)->toBe($run->imported_rows + $run->failed_rows + $run->overwritten_rows)
        ->and($run->warning_count)->toBe(1);
});

it('warns once per row for a wrong EAN check digit, even for the same EAN', function () {
    $run = importFile(writeCsv([
        'SKU-1;Becher;1,00;1;4006381333932',
        'SKU-2;Teller;1,00;1;4006381333932',
    ], 'sku;name;price;stock;ean'))->fresh();

    expect($run->importErrors()->where('field', 'ean')->orderBy('line_number')->pluck('line_number')->all())->toBe([2, 3])
        ->and($run->warning_count)->toBe(2);
});

it('does not warn for an empty EAN or one with a valid check digit', function () {
    $run = importFile(writeCsv([
        'SKU-1;Becher;1,00;1;',
        'SKU-2;Teller;1,00;1;4006381333931',
        'SKU-3;Schale;1,00;1;4006381333900',
    ], 'sku;name;price;stock;ean'))->fresh();

    expect($run->importErrors)->toBeEmpty()
        ->and($run->imported_rows)->toBe(3);
});

it('keeps the EAN warning of a row that a later duplicate overwrites', function () {
    $run = importFile(writeCsv([
        'SKU-1;Becher A;1,00;1;4006381333932',
        'SKU-1;Becher B;1,00;1;4006381333931',
    ], 'sku;name;price;stock;ean'))->fresh();

    expect($run->importErrors()->where('field', 'ean')->sole()->line_number)->toBe(2)
        ->and(Product::query()->sole()->ean)->toBe('4006381333931')
        ->and($run->warning_count)->toBe(2);
});

it('keeps the last of two valid rows with the same SKU and warns with both line numbers', function () {
    $run = importFile(writeCsv(['SKU-1;Becher A;10,00;1', 'SKU-1;Becher B;11,00;2']))->fresh();

    $product = Product::query()->sole();

    expect($product->name)->toBe('Becher B')
        ->and($product->price_cents)->toBe(1100)
        ->and(warningMessages($run))->toBe(['SKU-1 appears more than once (rows 2 and 3); row 3 was kept.'])
        ->and($run->overwritten_rows)->toBe(1)
        ->and($run->imported_rows)->toBe(1);
});

it('warns for every overwrite when a SKU appears in three rows', function () {
    $run = importFile(fixturePath('products_duplicates.csv'))->fresh();

    $skuWarnings = $run->importErrors()->where('value', 'SKU-1001')->orderBy('id')->pluck('message')->all();

    expect($skuWarnings)->toBe([
        'SKU-1001 appears more than once (rows 2 and 5); row 5 was kept.',
        'SKU-1001 appears more than once (rows 5 and 9); row 9 was kept.',
    ])
        ->and(Product::query()->where('sku', 'SKU-1001')->value('name'))->toBe('Becher C');
});

it('counts two overwrites when one SKU appears in three valid rows', function () {
    $run = importFile(writeCsv(['SKU-1;Becher A;1,00;1', 'SKU-1;Becher B;1,00;1', 'SKU-1;Becher C;1,00;1']))->fresh();

    expect($run->overwritten_rows)->toBe(2)
        ->and($run->imported_rows)->toBe(1)
        ->and(warningMessages($run))->toHaveCount(2);
});

it('keeps the earlier value when the later row with the same SKU is invalid', function () {
    $run = importFile(writeCsv(['SKU-1;Becher A;10,00;1', 'SKU-1;Becher B;abc;2']))->fresh();

    expect(Product::query()->sole()->name)->toBe('Becher A')
        ->and($run->importErrors()->where('level', ImportLevel::Error)->pluck('line_number')->all())->toBe([3])
        ->and(warningMessages($run))->toBe([])
        ->and($run->overwritten_rows)->toBe(0);
});

it('imports the later row normally when the earlier row with the same SKU is invalid', function () {
    $run = importFile(writeCsv(['SKU-1;Becher A;abc;1', 'SKU-1;Becher B;11,00;2']))->fresh();

    expect(Product::query()->sole()->name)->toBe('Becher B')
        ->and($run->importErrors()->where('level', ImportLevel::Error)->pluck('line_number')->all())->toBe([2])
        ->and(warningMessages($run))->toBe([])
        ->and($run->overwritten_rows)->toBe(0);
});

it('names the last kept row in the warning when the middle of three rows is invalid', function () {
    $run = importFile(writeCsv([
        'SKU-1;Becher A;1,00;1',
        'SKU-2;Teller;1,00;1',
        'SKU-3;Schale;1,00;1',
        'SKU-1;Becher B;abc;1',
        'SKU-4;Tasse;1,00;1',
        'SKU-5;Glas;1,00;1',
        'SKU-6;Krug;1,00;1',
        'SKU-1;Becher C;1,00;1',
    ]))->fresh();

    expect(warningMessages($run))->toBe(['SKU-1 appears more than once (rows 2 and 9); row 9 was kept.'])
        ->and(Product::query()->where('sku', 'SKU-1')->value('name'))->toBe('Becher C');
});

it('finds a duplicate SKU whose rows are in different blocks', function () {
    $lines = [];

    for ($row = 1; $row <= ProductImporter::BLOCK_SIZE; $row++) {
        $lines[] = "SKU-{$row};Produkt {$row};9,99;5";
    }

    // File line BLOCK_SIZE + 2, the first data row of the second block, repeats the SKU of line 2.
    $lines[] = 'SKU-1;Produkt neu;9,99;5';
    $repeatingLine = ProductImporter::BLOCK_SIZE + 2;

    $run = importFile(writeCsv($lines))->fresh();

    expect(warningMessages($run))->toBe(["SKU-1 appears more than once (rows 2 and {$repeatingLine}); row {$repeatingLine} was kept."])
        ->and($run->overwritten_rows)->toBe(1)
        ->and(Product::query()->where('sku', 'SKU-1')->value('name'))->toBe('Produkt neu');
});

it('balances the counters for the duplicates file', function () {
    $run = importFile(fixturePath('products_duplicates.csv'))->fresh();

    expect($run->total_rows)->toBe(8)
        ->and($run->imported_rows)->toBe(4)
        ->and($run->failed_rows)->toBe(1)
        ->and($run->overwritten_rows)->toBe(3)
        ->and($run->total_rows)->toBe($run->imported_rows + $run->failed_rows + $run->overwritten_rows)
        ->and(Product::query()->count())->toBe($run->imported_rows);
});

it('sets warning_count to the number of warning entries of the run', function () {
    $run = importFile(fixturePath('products_duplicates.csv'))->fresh();

    expect($run->warning_count)->toBe(3)
        ->and($run->warning_count)->toBe($run->importErrors()->where('level', ImportLevel::Warning)->count());
});

it('creates no duplicates when the same file is imported twice', function () {
    importFile(fixturePath('products_valid.csv'));
    $secondRun = importFile(fixturePath('products_valid.csv'))->fresh();

    // Updating a product from an earlier run counts as imported, not as overwritten.
    expect(Product::query()->count())->toBe(3)
        ->and(Category::query()->count())->toBe(2)
        ->and($secondRun->imported_rows)->toBe(3)
        ->and($secondRun->overwritten_rows)->toBe(0)
        ->and($secondRun->warning_count)->toBe(0);
});

it('starts every run with a clean state when the same instance imports twice, as in a queue worker', function () {
    Category::factory()->create(['name' => 'Küche', 'slug' => 'kueche']);
    $header = 'sku;name;price;stock;category';
    $importer = app(ProductImporter::class);

    $firstRun = $importer->import(writeCsv(['SKU-1;Becher A;1,00;1;Kueche', 'SKU-2;Teller;2,00;1;Küche'], $header))->fresh();
    $secondRun = $importer->import(writeCsv(['SKU-1;Becher B;3,00;1;Kueche'], $header))->fresh();

    expect($firstRun->total_rows)->toBe(2)
        ->and($secondRun->total_rows)->toBe(1)
        ->and($secondRun->imported_rows)->toBe(1)
        ->and($secondRun->failed_rows)->toBe(0)
        ->and($secondRun->overwritten_rows)->toBe(0)
        // No duplicate warning for SKU-1 from the first run; the category warning is due again, once per run.
        ->and(warningMessages($secondRun))->toBe([
            'Category "Kueche" matched existing category "Küche" (slug kueche); the existing name was kept.',
        ]);
});

it('updates a product from an earlier run, gives it its category and counts it as imported', function () {
    Product::factory()->withoutCategory()->create(['sku' => 'SKU-1001', 'name' => 'Alter Name', 'price_cents' => 100]);

    $run = importFile(fixturePath('products_valid.csv'))->fresh();
    $product = Product::query()->where('sku', 'SKU-1001')->sole();

    expect($product->name)->toBe('Kaffeebecher')
        ->and($product->price_cents)->toBe(1290)
        ->and($product->category->name)->toBe('Küche')
        ->and(Category::query()->count())->toBe(2)
        ->and($run->imported_rows)->toBe(3)
        ->and($run->overwritten_rows)->toBe(0);
});

it('imports SKUs that differ only in case as two products without a duplicate warning', function () {
    $run = importFile(writeCsv(['sku-1001;Becher klein;1,00;1', 'SKU-1001;Becher gross;2,00;1']))->fresh();

    expect(Product::query()->count())->toBe(2)
        ->and(warningMessages($run))->toBe([])
        ->and($run->imported_rows)->toBe(2);
});
