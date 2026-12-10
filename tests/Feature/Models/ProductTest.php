<?php

use App\Models\Product;

it('treats SKUs that differ only in case as different products', function () {
    // With the default collation utf8mb4_unicode_ci the second insert would violate the unique index.
    Product::factory()->create(['sku' => 'sku-1001']);
    Product::factory()->create(['sku' => 'SKU-1001']);

    expect(Product::query()->where('sku', 'sku-1001')->count())->toBe(1)
        ->and(Product::query()->where('sku', 'SKU-1001')->count())->toBe(1);
});
