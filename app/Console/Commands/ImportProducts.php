<?php

namespace App\Console\Commands;

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Jobs\ImportProductsJob;
use App\Models\ImportError;
use App\Models\ImportRun;
use App\Services\ProductImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;

/**
 * Runs the product import and prints a summary. All import logic lives in ProductImporter.
 */
#[Signature('products:import
    {file : Path to the CSV file}
    {--encoding=UTF-8 : Encoding of the file: UTF-8, windows-1252 or iso-8859-1}
    {--queue : Queue the import instead of running it now}')]
#[Description('Import products from a CSV file')]
class ImportProducts extends Command
{
    /**
     * More entries would flood the terminal on a large file; the rest is in import_errors.
     */
    public const int MAX_SHOWN_ENTRIES = 10;

    public function handle(ProductImporter $importer): int
    {
        if ($this->option('queue')) {
            return $this->queueImport($importer);
        }

        $run = $importer->import($this->argument('file'), $this->option('encoding'));

        $this->printSummary($run);

        return match ($run->status) {
            ImportStatus::Completed => self::SUCCESS,
            ImportStatus::Failed => self::FAILURE,
            // import() always finishes a run, so any other status is a bug, not something to guess an exit code for.
            default => throw new LogicException(sprintf(
                'Import run #%d ended with status "%s" after a synchronous import.',
                $run->id,
                $run->status->value,
            )),
        };
    }

    /**
     * The command creates the run, not the job: so the run is visible as pending at once,
     * and a run that stays pending shows that no worker is running.
     */
    private function queueImport(ProductImporter $importer): int
    {
        $run = $importer->createRun($this->argument('file'));

        // createRun() has already failed a run whose path is too long; there is nothing to queue.
        if ($run->status === ImportStatus::Failed) {
            $this->printSummary($run);

            return self::FAILURE;
        }

        ImportProductsJob::dispatch($run, $this->option('encoding'));

        $this->components->info("Import run #{$run->id} queued");
        $this->components->twoColumnDetail('File', $run->filename);
        $this->components->twoColumnDetail('Status', $run->status->value);
        $this->line('  Its result will be in import_runs and import_errors once a queue worker has processed it.');

        return self::SUCCESS;
    }

    private function printSummary(ImportRun $run): void
    {
        $this->printStatusLine($run);
        $this->printCounters($run);
        $this->printEntries($run);
    }

    /**
     * The file is not part of this line: the components add a full stop, which would look like part of the file name.
     */
    private function printStatusLine(ImportRun $run): void
    {
        if ($run->status === ImportStatus::Failed) {
            $this->components->error("Import run #{$run->id} failed");

            return;
        }

        if ($run->failed_rows > 0) {
            $this->components->warn(sprintf(
                'Import run #%d completed with %d failed %s',
                $run->id,
                $run->failed_rows,
                Str::plural('row', $run->failed_rows),
            ));

            return;
        }

        $this->components->info("Import run #{$run->id} completed");
    }

    private function printCounters(ImportRun $run): void
    {
        $this->components->twoColumnDetail('File', $run->filename);
        $this->components->twoColumnDetail('Total rows', (string) $run->total_rows);
        $this->components->twoColumnDetail('Imported', (string) $run->imported_rows);
        $this->components->twoColumnDetail('Failed', (string) $run->failed_rows);
        $this->components->twoColumnDetail('Overwritten', (string) $run->overwritten_rows);
        $this->components->twoColumnDetail('Warnings', (string) $run->warning_count);
    }

    private function printEntries(ImportRun $run): void
    {
        $shownEntries = $this->entriesToShow($run);

        if ($shownEntries->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->table(
            ['Line', 'Level', 'Field', 'Message'],
            $shownEntries->map(fn (ImportError $entry): array => [
                $entry->line_number,
                $entry->level->value,
                $entry->field ?? '',
                $entry->message,
            ])->all(),
        );

        $remainingEntries = $run->importErrors()->count() - $shownEntries->count();

        if ($remainingEntries > 0) {
            $this->line(sprintf('... and %d more entries in import_errors for run #%d.', $remainingEntries, $run->id));
        }
    }

    /**
     * Errors first, then warnings, each by line number. Sorted by line alone, twelve early warnings
     * could fill the table and push the only error out of sight.
     *
     * @return Collection<int, ImportError>
     */
    private function entriesToShow(ImportRun $run): Collection
    {
        $errors = $this->firstEntries($run, ImportLevel::Error, self::MAX_SHOWN_ENTRIES);
        $warnings = $this->firstEntries($run, ImportLevel::Warning, self::MAX_SHOWN_ENTRIES - $errors->count());

        return $errors->concat($warnings);
    }

    /**
     * @return Collection<int, ImportError>
     */
    private function firstEntries(ImportRun $run, ImportLevel $level, int $limit): Collection
    {
        if ($limit === 0) {
            return new Collection;
        }

        return $run->importErrors()
            ->where('level', $level)
            ->orderBy('line_number')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->toBase();
    }
}
