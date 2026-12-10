<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Database\Factories\ImportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'filename',
    'status',
    'total_rows',
    'imported_rows',
    'failed_rows',
    'overwritten_rows',
    'warning_count',
    'started_at',
    'finished_at',
])]
class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
            'overwritten_rows' => 'integer',
            'warning_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Named importErrors rather than errors, so it cannot be mistaken for validation errors.
     *
     * @return HasMany<ImportError, $this>
     */
    public function importErrors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }
}
