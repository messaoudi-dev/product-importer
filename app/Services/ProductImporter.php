<?php

namespace App\Services;

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Models\ImportRun;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Imports a product CSV file into the database and records every problem in import_errors.
 * The Artisan command and the queued job only call import(); all import logic lives here.
 */
class ProductImporter
{
    public const int BLOCK_SIZE = 500;

    /**
     * The length of import_runs.filename. Every column we write to is protected against overflow.
     */
    public const int MAX_FILENAME_LENGTH = 255;

    /**
     * Never throws: every abort ends as a failed run with an entry in line 0.
     */
    public function import(string $path, string $encoding = 'UTF-8'): ImportRun
    {
        $run = ImportRun::create([
            'filename' => $this->fitIntoFilenameColumn($path),
            'status' => ImportStatus::Running,
            'started_at' => now(),
        ]);

        try {
            $status = $this->importFile($run, $path, $encoding);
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

    private function importFile(ImportRun $run, string $path, string $encoding): ImportStatus
    {
        if (mb_strlen($path) > self::MAX_FILENAME_LENGTH) {
            $this->addFileError($run, 'The file path must not exceed 255 characters.', $path);

            return ImportStatus::Failed;
        }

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
        $totalRows = 0;
        $blocks = LazyCollection::make(fn (): Generator => $reader->rows())->chunk(self::BLOCK_SIZE);

        foreach ($blocks as $block) {
            // One transaction per block, not per run: an abort rolls back only the current block,
            // and the stored counters always belong to the blocks that were committed.
            DB::transaction(function () use ($run, $block, &$totalRows): void {
                $totalRows += $block->count();

                $run->update(['total_rows' => $totalRows]);
            });
        }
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
        if (mb_strlen($path) <= self::MAX_FILENAME_LENGTH) {
            return $path;
        }

        return '...'.mb_substr($path, -(self::MAX_FILENAME_LENGTH - 3));
    }
}
