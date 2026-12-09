<?php

use App\Models\ImportError;
use App\Models\ImportRun;

it('links an import run with its import errors in both directions', function () {
    $importRun = ImportRun::factory()->create();
    $error = ImportError::factory()->for($importRun)->create();
    $warning = ImportError::factory()->warning()->for($importRun)->create();
    ImportError::factory()->create();

    expect($importRun->importErrors->pluck('id')->all())->toEqualCanonicalizing([$error->id, $warning->id])
        ->and($importRun->importErrors()->where('level', 'warning')->count())->toBe(1)
        ->and($error->importRun->is($importRun))->toBeTrue();
});

it('deletes the import errors together with their import run', function () {
    $importRun = ImportRun::factory()->create();
    ImportError::factory()->count(2)->for($importRun)->create();

    $importRun->delete();

    expect(ImportError::query()->count())->toBe(0);
});
