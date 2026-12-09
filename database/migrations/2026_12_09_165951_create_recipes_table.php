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
        Schema::create('recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('serving_yield', 8, 3);
            $table->boolean('is_yield_estimated')->default(false);
            $table->unsignedBigInteger('revision')->default(1);
            $table->uuid('creation_token');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'archived_at', 'name', 'id']);
        });

        Schema::create('recipe_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
            $table->foreignId('food_serving_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('food_snapshot');
            $table->json('serving_snapshot')->nullable();
            $table->decimal('quantity', 8, 3);
            $table->string('quantity_unit', 12);
            $table->decimal('equivalent_amount', 11, 6);
            $table->decimal('calories_kcal', 15, 3)->nullable();
            $table->decimal('protein_g', 15, 3)->nullable();
            $table->decimal('carbohydrates_g', 15, 3)->nullable();
            $table->decimal('fat_g', 15, 3)->nullable();
            $table->boolean('is_estimated');
            $table->timestamps();
            $table->unique(['recipe_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recipe_ingredients');
        Schema::dropIfExists('recipes');
    }
};
