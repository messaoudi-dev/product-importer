<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => fake()->unique()->numerify('SKU-#####'),
            'name' => Str::ucfirst(fake()->words(3, true)),
            'description' => fake()->optional()->sentence(),
            'price_cents' => fake()->numberBetween(100, 100_000),
            'currency' => 'EUR',
            'stock' => fake()->numberBetween(0, 500),
            'ean' => fake()->ean13(),
            'category_id' => Category::factory(),
            'active' => true,
        ];
    }

    /**
     * A product without a category, without creating a random category on the side.
     */
    public function withoutCategory(): static
    {
        return $this->state(fn (array $attributes): array => [
            'category_id' => null,
        ]);
    }
}
