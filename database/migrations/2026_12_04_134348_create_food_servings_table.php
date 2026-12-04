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
        Schema::create('food_servings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('catalog_key', 100)->nullable()->unique();
            $table->string('name', 120);
            $table->string('name_km', 120)->nullable();
            $table->char('name_key', 64);
            $table->decimal('equivalent_amount', 8, 3);
            $table->decimal('reference_amount', 8, 3);
            $table->string('reference_unit', 12);
            $table->string('reference_label', 120)->nullable();
            $table->decimal('measure_amount', 8, 3)->nullable();
            $table->string('measure_unit', 12)->nullable();
            $table->string('source_reference', 500)->nullable();
            $table->boolean('is_estimated')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('owner_scope')->storedAs('COALESCE(user_id, 0)');
            $table->char('active_name_key', 64)->nullable()->storedAs('CASE WHEN archived_at IS NULL THEN name_key ELSE NULL END');
            $table->unique(['food_id', 'owner_scope', 'active_name_key'], 'food_servings_active_name_unique');
            $table->index(['food_id', 'user_id', 'archived_at', 'id'], 'food_servings_catalog_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_servings');
    }
};
