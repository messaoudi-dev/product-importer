<?php

use App\Models\Category;
use App\Models\Product;

it('links a category with its products in both directions', function () {
    $category = Category::factory()->create();
    $products = Product::factory()->count(2)->for($category)->create();
    Product::factory()->create();

    expect($category->products->pluck('id')->all())->toEqualCanonicalizing($products->pluck('id')->all())
        ->and($products->first()->category->is($category))->toBeTrue();
});

it('keeps products without a category when their category is deleted', function () {
    $product = Product::factory()->create();

    $product->category->delete();

    expect($product->fresh())->not->toBeNull()
        ->and($product->fresh()->category_id)->toBeNull();
});
