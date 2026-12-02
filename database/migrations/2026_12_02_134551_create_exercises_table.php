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
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('catalog_key', 100)->nullable()->unique();
            $table->string('name', 120);
            $table->string('name_km', 120)->nullable();
            $table->string('equipment_type', 32);
            $table->string('tracking_mode', 24);
            $table->string('load_convention', 32)->nullable();
            $table->text('instructions')->nullable();
            $table->text('instructions_km')->nullable();
            $table->text('common_mistakes')->nullable();
            $table->text('common_mistakes_km')->nullable();
            $table->string('demonstration_file', 140)->nullable();
            $table->string('demonstration_poster', 140)->nullable();
            $table->timestamp('demonstration_reviewed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'archived_at', 'name'], 'exercises_owner_archive_name');
            $table->index(['equipment_type', 'archived_at']);
        });

        Schema::create('exercise_muscles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->string('muscle_key', 32);
            $table->string('role', 12);
            $table->unique(['exercise_id', 'muscle_key']);
            $table->index(['muscle_key', 'role', 'exercise_id'], 'exercise_muscles_filter_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise_muscles');
        Schema::dropIfExists('exercises');
    }
};
