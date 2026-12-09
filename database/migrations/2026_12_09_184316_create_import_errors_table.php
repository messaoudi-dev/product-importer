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
        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_run_id')->constrained()->cascadeOnDelete();
            // Not row_number: that is a reserved word in MySQL 8.
            // 0 marks entries about the file itself (header), not about a data line.
            $table->unsignedInteger('line_number');
            // Nullable: a header entry can name several missing columns at once.
            $table->string('field')->nullable();
            $table->text('value')->nullable();
            $table->string('level', 10);
            $table->text('message');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_errors');
    }
};
