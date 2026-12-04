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
        Schema::create('foods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('catalog_key', 100)->nullable()->unique();
            $table->string('name', 120);
            $table->string('name_km', 120)->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('category', 32);
            $table->text('description')->nullable();
            $table->decimal('reference_amount', 8, 3);
            $table->string('reference_unit', 12);
            $table->string('reference_label', 120)->nullable();
            $table->decimal('calories_kcal', 8, 3)->nullable();
            $table->decimal('protein_g', 8, 3)->nullable();
            $table->decimal('carbohydrates_g', 8, 3)->nullable();
            $table->decimal('fat_g', 8, 3)->nullable();
            $table->string('source_type', 20);
            $table->string('source_reference', 500)->nullable();
            $table->json('source_snapshot')->nullable();
            $table->boolean('is_estimated')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'archived_at', 'name'], 'foods_owner_archive_name_index');
            $table->index(['category', 'archived_at'], 'foods_category_archive_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('foods');
    }
};
