<?php

namespace App\Services;

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Models\Category;
use App\Models\ImportError;
use App\Models\ImportRun;
use App\Models\Product;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Imports a product CSV file into the database and records every problem in import_errors.
 * The Artisan command and the queued job only call import(); all import logic lives here.
 *
 * @phpstan-type RowEntry array{line_number: int, field: ?string, value: ?string, level: ImportLevel, message: string}
 */
class ProductImporter
{
    /**
     * insertEntries() writes all entries of a block with one insert, and MySQL allows at most 65,535 placeholders
     * per statement. Worst case: BLOCK_SIZE rows × 8 entries per row (an invalid row has at most 8 bad fields)
     * × 8 columns per entry = 32,000 at 500. The limit is exceeded from 1,024 on: 1,024 × 8 × 8 = 65,536.
     */
    public const int BLOCK_SIZE = 500;

    /**
     * The length of import_runs.filename. Every column we write to is protected against overflow.
     */
    public const int MAX_FILENAME_LENGTH = 255;

    /**
     * The length of categories.slug.
     */
    public const int MAX_SLUG_LENGTH = 255;

    /**
     * SKU => line number of the row that was kept last. Lives for the whole run, not one block,
     * so a duplicate is found even when its rows are in different blocks. Holds no row data.
     *
     * @var array<string, int>
     */
    private array $lastKeptLineBySku = [];

    /**
     * @var array<string, Category>
     */
    private array $categoriesBySlug = [];

    /**
     * Category spellings that already have a warning in this run: a property of the file, warned once.
     *
     * @var array<string, true>
     */
    private array $warnedCategoryNames = [];

    private int $totalRows = 0;

    private int $importedRows = 0;

    private int $failedRows = 0;

    private int $overwrittenRows = 0;

    public function __construct(
        private readonly ProductRowValidator $validator,
        private readonly Gtin13 $gtin13,
    ) {}

    /**
     * Creates a run and processes it right away. Never throws: every abort ends as a failed run with an entry in line 0.
     */
    public function import(string $path, string $encoding = 'UTF-8'): ImportRun
    {
        return $this->processRun($this->createRun($path), $encoding);
    }

    /**
     * Creates a pending run whose filename is the complete absolute path, so processRun() can read the file
     * from the run alone, even in a queue worker with a different working directory.
     * A path too long for the column cannot be kept complete, so that run is failed at once.
     */
    public function createRun(string $path): ImportRun
    {
        $absolutePath = $this->absolutePath($path);
        $isTooLong = mb_strlen($absolutePath) > self::MAX_FILENAME_LENGTH;

        // refresh() loads the database defaults, so the returned run has its counters at 0 instead of missing.
        $run = ImportRun::create([
            'filename' => $isTooLong ? $this->fitIntoFilenameColumn($absolutePath) : $absolutePath,
            'status' => ImportStatus::Pending,
        ])->refresh();

        if (! $isTooLong) {
            return $run;
        }

        $this->addFileError($run, 'The file path must not exceed 255 characters.', $absolutePath);

        return $this->finish($run, ImportStatus::Failed);
    }

    /**
     * Imports the file of a pending run. A run that is not pending is returned unchanged:
     * it has either failed in createRun() or been processed already.
     * Never throws: every abort ends as a failed run with an entry in line 0.
     */
    public function processRun(ImportRun $run, string $encoding = 'UTF-8'): ImportRun
    {
        if ($run->status !== ImportStatus::Pending) {
            return $run;
        }

        $run->update(['status' => ImportStatus::Running, 'started_at' => now()]);

        try {
            $status = $this->importFile($run, $run->filename, $encoding);
        } catch (Throwable $exception) {
            report($exception);

            // The block transaction is already rolled back here. Reload the counters of the committed blocks,
            // then write the entry outside any transaction, or a rollback would take the reason for "failed" with it.
            $run->refresh();
            $this->addFileError($run, sprintf('The import was aborted by an unexpected error: %s', $exception->getMessage()));
            $status = ImportStatus::Failed;
        }

        return $this->finish($run, $status);
    }

    /**
     * Fails a run whose queued job failed, with the reason in line 0. Only a run that is still pending or running
     * is changed: a finished run keeps its result. The committed blocks stay, as with every other abort.
     */
    public function markAsFailed(ImportRun $run, string $message): ImportRun
    {
        // The job may hold a copy loaded before the run finished; the database decides.
        $run->refresh();

        if (! in_array($run->status, [ImportStatus::Pending, ImportStatus::Running], true)) {
            return $run;
        }

        $this->addFileError($run, $message);

        return $this->finish($run, ImportStatus::Failed);
    }

    private function importFile(ImportRun $run, string $path, string $encoding): ImportStatus
    {
        try {
            $reader = ProductCsvReader::open($path, $encoding);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            // A wrong path or encoding is an operator mistake, not a bug: logged for the operator, not reported.
            $this->addFileError($run, $exception->getMessage());

            return ImportStatus::Failed;
        }

        // Checked before rows(), which refuses to read a file with missing required columns.
        $missingColumns = $reader->missingRequiredColumns();

        if ($missingColumns !== []) {
            $this->addFileError($run, sprintf('Required columns are missing: %s.', implode(', ', $missingColumns)));

            return ImportStatus::Failed;
        }

        foreach ($reader->unknownColumns() as $column) {
            $this->addFileEntry($run, ImportLevel::Warning, $column, null, sprintf('Unknown column "%s" was ignored.', $column));
        }

        $this->importRows($run, $reader);

        return ImportStatus::Completed;
    }

    private function importRows(ImportRun $run, ProductCsvReader $reader): void
    {
        // Run state starts empty for every run, even if this instance is used twice.
        $this->lastKeptLineBySku = [];
        $this->categoriesBySlug = [];
        $this->warnedCategoryNames = [];
        $this->totalRows = $this->importedRows = $this->failedRows = $this->overwrittenRows = 0;

        $blocks = LazyCollection::make(fn (): Generator => $reader->rows())->chunk(self::BLOCK_SIZE);

        foreach ($blocks as $block) {
            // One transaction per block, not per run: an abort rolls back only the current block,
            // and the stored counters always belong to the blocks that were committed.
            DB::transaction(fn () => $this->importBlock($run, $block->all()));
        }
    }

    /**
     * @param  array<int, array<string, string>>  $rows  records keyed by line number
     */
    private function importBlock(ImportRun $run, array $rows): void
    {
        $results = array_map(fn (array $row): RowValidationResult => $this->validator->validate($row), $rows);

        $this->loadCategories($results);

        /** @var list<RowEntry> $entries */
        $entries = [];

        foreach ($results as $lineNumber => $result) {
            $this->totalRows++;

            if (! $result->isValid()) {
                foreach ($result->errors as $error) {
                    $entries[] = $this->rowEntry($lineNumber, ImportLevel::Error, $error['field'], $error['value'], $error['message']);
                }

                // Counts rows, not entries: a row with three errors is one failed row.
                $this->failedRows++;

                continue;
            }

            $this->importRow($lineNumber, $result, $entries);
        }

        $this->insertEntries($run, $entries);

        $run->update([
            'total_rows' => $this->totalRows,
            'imported_rows' => $this->importedRows,
            'failed_rows' => $this->failedRows,
            'overwritten_rows' => $this->overwrittenRows,
        ]);
    }

    /**
     * @param  list<RowEntry>  $entries
     */
    private function importRow(int $lineNumber, RowValidationResult $result, array &$entries): void
    {
        $attributes = $result->attributes;
        $sku = $attributes['sku'];
        $categoryId = $this->categoryIdFor($result->categoryName, $lineNumber, $entries);
        $this->checkEanCheckDigit($attributes['ean'], $lineNumber, $entries);

        if (isset($this->lastKeptLineBySku[$sku])) {
            $previousLineNumber = $this->lastKeptLineBySku[$sku];
            $entries[] = $this->rowEntry($lineNumber, ImportLevel::Warning, 'sku', $sku, sprintf(
                '%s appears more than once (rows %d and %d); row %d was kept.',
                $sku,
                $previousLineNumber,
                $lineNumber,
                $lineNumber,
            ));

            // The earlier row moves from imported to overwritten; this row is counted as imported below.
            $this->importedRows--;
            $this->overwrittenRows++;
        }

        Product::updateOrCreate(['sku' => $sku], [...$attributes, 'category_id' => $categoryId]);

        $this->importedRows++;
        $this->lastKeptLineBySku[$sku] = $lineNumber;
    }

    /**
     * A wrong check digit only warns: the row is imported and the EAN stored as it is, so the warnings are the list
     * of EANs to ask the supplier about. One warning per row, not per run: every row is another product.
     * The message does not name the expected digit: it shows only that one of the 13 digits is wrong, not which.
     *
     * @param  list<RowEntry>  $entries
     */
    private function checkEanCheckDigit(?string $ean, int $lineNumber, array &$entries): void
    {
        if ($ean === null || $this->gtin13->hasValidCheckDigit($ean)) {
            return;
        }

        $entries[] = $this->rowEntry($lineNumber, ImportLevel::Warning, 'ean', $ean, sprintf(
            'The EAN "%s" has an invalid check digit; the product was imported anyway.',
            $ean,
        ));
    }

    /**
     * Loads the categories of all valid rows in this block that are not cached yet, with a single query.
     *
     * @param  array<int, RowValidationResult>  $results
     */
    private function loadCategories(array $results): void
    {
        $missingSlugs = [];

        foreach ($results as $result) {
            if (! $result->isValid() || $result->categoryName === null) {
                continue;
            }

            $slug = $this->slugFor($result->categoryName);

            if ($this->isUsableSlug($slug) && ! isset($this->categoriesBySlug[$slug])) {
                $missingSlugs[$slug] = $slug;
            }
        }

        if ($missingSlugs === []) {
            return;
        }

        foreach (Category::query()->whereIn('slug', array_values($missingSlugs))->get() as $category) {
            $this->categoriesBySlug[$category->slug] = $category;
        }
    }

    /**
     * Finds the category by slug or creates it. Returns null if the row has no usable category.
     *
     * @param  list<RowEntry>  $entries
     */
    private function categoryIdFor(?string $name, int $lineNumber, array &$entries): ?int
    {
        if ($name === null) {
            return null;
        }

        $slug = $this->slugFor($name);

        // A product without a category is still a valid product, so an unusable slug only warns.
        if (! $this->isUsableSlug($slug)) {
            $this->warnOncePerCategoryName($name, $lineNumber, sprintf(
                'Category "%s" does not produce a usable slug; the product was imported without a category.',
                $name,
            ), $entries);

            return null;
        }

        // Not found by loadCategories(), so it does not exist yet: the first spelling in the file names it.
        $category = $this->categoriesBySlug[$slug] ??= Category::create(['name' => $name, 'slug' => $slug]);

        if ($category->name !== $name) {
            $this->warnOncePerCategoryName($name, $lineNumber, sprintf(
                'Category "%s" matched existing category "%s" (slug %s); the existing name was kept.',
                $name,
                $category->name,
                $slug,
            ), $entries);
        }

        return $category->id;
    }

    /**
     * @param  list<RowEntry>  $entries
     */
    private function warnOncePerCategoryName(string $name, int $lineNumber, string $message, array &$entries): void
    {
        if (isset($this->warnedCategoryNames[$name])) {
            return;
        }

        $this->warnedCategoryNames[$name] = true;
        $entries[] = $this->rowEntry($lineNumber, ImportLevel::Warning, 'category', $name, $message);
    }

    /**
     * 'de' turns "Küche" and "Kueche" into the same slug and keeps "Kuche" apart.
     */
    private function slugFor(string $categoryName): string
    {
        return Str::slug($categoryName, '-', 'de');
    }

    private function isUsableSlug(string $slug): bool
    {
        return $slug !== '' && mb_strlen($slug) <= self::MAX_SLUG_LENGTH;
    }

    /**
     * @return RowEntry
     */
    private function rowEntry(int $lineNumber, ImportLevel $level, ?string $field, ?string $value, string $message): array
    {
        return [
            'line_number' => $lineNumber,
            'field' => $field,
            'value' => $value,
            'level' => $level,
            'message' => $message,
        ];
    }

    /**
     * One insert per block instead of one per entry. insert() bypasses casts and timestamps, so both are set here.
     *
     * @param  list<RowEntry>  $entries
     */
    private function insertEntries(ImportRun $run, array $entries): void
    {
        if ($entries === []) {
            return;
        }

        $now = now();

        ImportError::insert(array_map(fn (array $entry): array => [
            ...$entry,
            'import_run_id' => $run->id,
            'level' => $entry['level']->value,
            'created_at' => $now,
            'updated_at' => $now,
        ], $entries));
    }

    private function finish(ImportRun $run, ImportStatus $status): ImportRun
    {
        $run->update([
            'status' => $status,
            // Counted from the table instead of alongside it, so the two can never drift apart.
            'warning_count' => $run->importErrors()->where('level', ImportLevel::Warning)->count(),
            'finished_at' => now(),
        ]);

        return $run;
    }

    private function addFileError(ImportRun $run, string $message, ?string $value = null): void
    {
        $this->addFileEntry($run, ImportLevel::Error, null, $value, $message);
    }

    /**
     * An entry about the file itself rather than a data line, hence line 0.
     */
    private function addFileEntry(ImportRun $run, ImportLevel $level, ?string $field, ?string $value, string $message): void
    {
        $run->importErrors()->create([
            'line_number' => 0,
            'field' => $field,
            'value' => $value,
            'level' => $level,
            'message' => $message,
        ]);
    }

    /**
     * Keeps the end of an overlong path, where the file name is, and marks it with "..." as incomplete.
     */
    private function fitIntoFilenameColumn(string $path): string
    {
        return '...'.mb_substr($path, -(self::MAX_FILENAME_LENGTH - 3));
    }

    /**
     * Puts the working directory in front of a relative path. Not realpath(): it returns false for a missing file,
     * and then the report would have no path to name.
     */
    private function absolutePath(string $path): string
    {
        // Absolute: "/data/x.csv" on Unix, "C:\data\x.csv" or "C:/data/x.csv" on Windows, "\\server\x.csv" as UNC path.
        if (preg_match('#^([A-Za-z]:)?[/\\\\]#', $path)) {
            return $path;
        }

        $workingDirectory = getcwd();

        // Without a working directory the path stays as it is; reading it then fails with an entry in line 0.
        if ($workingDirectory === false) {
            return $path;
        }

        return $workingDirectory.DIRECTORY_SEPARATOR.$path;
    }
}
