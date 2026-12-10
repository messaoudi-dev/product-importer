<?php

namespace Database\Factories;

use App\Enums\ImportLevel;
use App\Models\ImportError;
use App\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportError>
 */
class ImportErrorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_run_id' => ImportRun::factory(),
            'line_number' => fake()->numberBetween(2, 500),
            'field' => 'price',
            'value' => '199.90',
            'level' => ImportLevel::Error,
            'message' => 'The price must use the German format, e.g. 1.299,90.',
        ];
    }

    /**
     * An entry for a line that was imported but is worth mentioning.
     */
    public function warning(): static
    {
        return $this->state(fn (array $attributes): array => [
            'field' => 'sku',
            'value' => 'SKU-1001',
            'level' => ImportLevel::Warning,
            'message' => 'SKU-1001 appears more than once (rows 2 and 17); row 17 was kept.',
        ]);
    }
}
