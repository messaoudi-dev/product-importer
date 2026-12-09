<?php

use Illuminate\Support\Facades\DB;

/**
 * Guards the rule from CLAUDE.md: tests run against MySQL and the separate
 * test schema, never against SQLite and never against product_importer.
 */
test('tests run against the mysql test database', function () {
    $connection = DB::connection();

    expect($connection->getDriverName())->toBe('mysql')
        ->and($connection->getDatabaseName())->toBe('product_importer_test')
        ->and($connection->getPdo())->toBeInstanceOf(PDO::class);
});
