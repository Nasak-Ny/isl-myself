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
        Schema::create('meal_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedBigInteger('revision')->default(1);
            $table->uuid('creation_token');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'archived_at', 'name', 'id']);
        });

        Schema::create('meal_template_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meal_template_id')->constrained()->cascadeOnDelete();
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
            $table->unique(['meal_template_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meal_template_items');
        Schema::dropIfExists('meal_templates');
    }
};
