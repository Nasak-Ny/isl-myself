<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_diary_entries', function (Blueprint $table): void {
            $table->json('food_snapshot')->nullable()->change();
            $table->decimal('equivalent_amount', 11, 6)->nullable()->change();
        });

        Schema::table('food_diary_entries', function (Blueprint $table): void {
            $table->enum('entry_type', ['food', 'recipe'])->default('food');
            $table->foreignId('recipe_id')->nullable()->constrained()->nullOnDelete();
            $table->json('recipe_snapshot')->nullable();
            $table->json('incomplete_nutrients')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('food_diary_entries')->where('entry_type', 'recipe')->exists()) {
            throw new RuntimeException('Recipe diary entries must be preserved before rolling back this migration.');
        }

        Schema::table('food_diary_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recipe_id');
            $table->dropColumn(['entry_type', 'recipe_snapshot', 'incomplete_nutrients']);
        });

        Schema::table('food_diary_entries', function (Blueprint $table): void {
            $table->json('food_snapshot')->change();
            $table->decimal('equivalent_amount', 11, 6)->change();
        });
    }
};
