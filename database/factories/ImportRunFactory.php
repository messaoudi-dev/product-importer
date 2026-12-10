<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportRun>
 */
class ImportRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'filename' => fake()->slug(2).'.csv',
            'status' => ImportStatus::Pending,
            'total_rows' => 0,
            'imported_rows' => 0,
            'failed_rows' => 0,
            'overwritten_rows' => 0,
            'warning_count' => 0,
            'started_at' => null,
            'finished_at' => null,
        ];
    }
}
