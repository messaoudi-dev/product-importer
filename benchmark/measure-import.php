<?php

/**
 * Measures run time and peak memory of the real products:import command:
 * php benchmark/measure-import.php [<rows> ...]   (default: 10000 50000 100000)
 *
 * For every size: migrate:fresh, then two runs of the same file, first into an empty database (inserts only),
 * then again (updates only). Results are printed after every run, not at the end. Never runs in the CI.
 */

use App\Models\ImportRun;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

const TEST_DATABASE = 'product_importer_test';

$sizes = array_map('intval', array_slice($argv, 1)) ?: [10_000, 50_000, 100_000];

// Set before the application starts: Laravel never overwrites environment variables that already exist,
// so this wins over DB_DATABASE in .env, for this process only.
putenv('DB_DATABASE='.TEST_DATABASE);
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = TEST_DATABASE;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Safety check, before anything else: every size starts with migrate:fresh, which drops all tables.
// Should DB_DATABASE end up pointing anywhere else, e.g. through a cached config, this would wipe the local data.
// Hence: only a database whose name ends in _test, checked against the configuration the application really uses.
$database = (string) config('database.connections.'.config('database.default').'.database');

if (! str_ends_with($database, '_test')) {
    fwrite(STDERR, "Aborted: the database \"{$database}\" does not end in _test. Nothing was changed.\n");
    exit(1);
}

echo 'Date:        '.date('Y-m-d')."\n";
echo 'Environment: '.(getenv('CI') ? 'CI' : 'lokal')."\n";
echo 'PHP:         '.PHP_VERSION."\n";
echo 'MySQL:       '.DB::connection()->getServerVersion()."\n";
echo "Database:    {$database}\n\n";

$tableRows = [];

foreach ($sizes as $rowCount) {
    $path = __DIR__."/../storage/app/benchmark/products_{$rowCount}.csv";

    if (! is_file($path)) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/generate-products-csv.php').' '.$rowCount);
    }

    Artisan::call('migrate:fresh', ['--force' => true]);

    foreach (['leer', 'Update'] as $runType) {
        gc_collect_cycles();
        memory_reset_peak_usage();

        $start = hrtime(true);
        $exitCode = Artisan::call('products:import', ['file' => realpath($path)]);
        $seconds = (hrtime(true) - $start) / 1e9;
        $peakMegabytes = memory_get_peak_usage(true) / 1_048_576;

        $run = ImportRun::query()->latest('id')->first();

        printf(
            "%7d rows, %-6s  %8.1f s  %6.1f MB  exit %d  total %d, imported %d, failed %d, overwritten %d, warnings %d\n",
            $rowCount, $runType, $seconds, $peakMegabytes, $exitCode,
            $run->total_rows, $run->imported_rows, $run->failed_rows, $run->overwritten_rows, $run->warning_count,
        );

        $tableRows[] = sprintf(
            '| %s | %s | %s | %s | %s | %s | %s s | %s MB |',
            date('Y-m-d'),
            getenv('CI') ? 'CI' : 'lokal',
            PHP_VERSION,
            DB::connection()->getServerVersion(),
            number_format($rowCount, 0, ',', '.'),
            $runType,
            number_format($seconds, 1, ',', '.'),
            number_format($peakMegabytes, 1, ',', '.'),
        );
    }
}

echo "\nRows for the table in CLAUDE.md:\n".implode("\n", $tableRows)."\n";
