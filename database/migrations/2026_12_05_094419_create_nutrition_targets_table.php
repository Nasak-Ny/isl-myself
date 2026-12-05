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
        Schema::create('nutrition_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->decimal('calories_kcal', 8, 3)->nullable();
            $table->decimal('protein_g', 8, 3)->nullable();
            $table->decimal('carbohydrates_g', 8, 3)->nullable();
            $table->decimal('fat_g', 8, 3)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('creation_token');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'creation_token'], 'nutrition_targets_owner_token_unique');
            $table->index(['user_id', 'effective_from', 'id'], 'nutrition_targets_effective_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nutrition_targets');
    }
};
