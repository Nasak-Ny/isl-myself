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
        Schema::create('food_diary_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
            $table->foreignId('food_serving_id')->nullable()->constrained()->nullOnDelete();
            $table->date('diary_date');
            $table->string('meal_type', 12);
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
            $table->text('notes')->nullable();
            $table->uuid('creation_token');
            $table->timestamps();
            $table->unique(['user_id', 'creation_token'], 'food_diary_owner_token_unique');
            $table->index(['user_id', 'diary_date', 'meal_type', 'id'], 'food_diary_daily_meal_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_diary_entries');
    }
};
