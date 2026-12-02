<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->uuid('creation_token')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'archived_at', 'name']);
            $table->unique(['user_id', 'creation_token']);
        });

        Schema::create('workout_program_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_program_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->unsignedSmallInteger('position');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['workout_program_id', 'position']);
        });

        Schema::create('workout_program_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_program_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('tracking_mode', 24);
            $table->string('load_convention', 32)->nullable();
            $table->string('equipment_type', 32);
            $table->unsignedTinyInteger('planned_sets');
            $table->unsignedSmallInteger('planned_reps_min')->nullable();
            $table->unsignedSmallInteger('planned_reps_max')->nullable();
            $table->unsignedSmallInteger('planned_duration_seconds')->nullable();
            $table->decimal('planned_load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['workout_program_day_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_program_exercises');
        Schema::dropIfExists('workout_program_days');
        Schema::dropIfExists('workout_programs');
    }
};
