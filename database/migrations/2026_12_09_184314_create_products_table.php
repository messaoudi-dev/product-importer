<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // Binary collation: MySQL must see "same SKU" exactly as PHP's duplicate detection does,
            // or utf8mb4_unicode_ci would merge sku-1001 and SKU-1001 into one product and the counters would lie.
            $table->string('sku', 64)->collation('utf8mb4_bin')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->char('currency', 3)->default('EUR');
            $table->unsignedInteger('stock');
            // String, not integer: an EAN may start with zeros, which a number would drop.
            $table->string('ean', 13)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
