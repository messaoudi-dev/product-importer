<?php

use App\Enums\ImportLevel;
use App\Enums\ImportStatus;
use App\Models\ImportError;
use App\Models\ImportRun;

it('links an import run with its import errors in both directions', function () {
    $importRun = ImportRun::factory()->create();
    $error = ImportError::factory()->for($importRun)->create();
    $warning = ImportError::factory()->warning()->for($importRun)->create();
    ImportError::factory()->create();

    expect($importRun->importErrors->pluck('id')->all())->toEqualCanonicalizing([$error->id, $warning->id])
        ->and($importRun->importErrors()->where('level', ImportLevel::Warning)->count())->toBe(1)
        ->and($error->importRun->is($importRun))->toBeTrue();
});

it('reads status and level back from the database as enums', function () {
    $importRun = ImportRun::factory()->create(['status' => ImportStatus::Failed]);
    ImportError::factory()->warning()->for($importRun)->create();

    $importRun = $importRun->fresh();

    expect($importRun->status)->toBe(ImportStatus::Failed)
        ->and($importRun->importErrors->first()->level)->toBe(ImportLevel::Warning);
});

it('deletes the import errors together with their import run', function () {
    $importRun = ImportRun::factory()->create();
    ImportError::factory()->count(2)->for($importRun)->create();

    $importRun->delete();

    expect(ImportError::query()->count())->toBe(0);
});
