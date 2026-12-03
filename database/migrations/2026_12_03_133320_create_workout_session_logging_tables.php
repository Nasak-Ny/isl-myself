<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workout_program_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('workout_program_day_id')->nullable()->constrained()->nullOnDelete();
            $table->string('program_name', 120)->nullable();
            $table->string('day_name', 120)->nullable();
            $table->string('name', 120);
            $table->date('workout_date');
            $table->string('timezone', 64);
            $table->string('status', 16)->default('active');
            $table->unsignedTinyInteger('active_slot')->nullable()->storedAs("CASE WHEN status = 'active' THEN 1 ELSE NULL END");
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('rest_ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->uuid('creation_token');
            $table->timestamps();
            $table->unique(['user_id', 'active_slot']);
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'status', 'completed_at', 'id'], 'workout_sessions_owner_completion_index');
        });

        Schema::create('workout_session_exercises', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('workout_program_exercise_id')->nullable()->constrained()->nullOnDelete();
            $table->string('exercise_name', 120);
            $table->string('exercise_name_km', 120)->nullable();
            $table->unsignedSmallInteger('position');
            $table->string('tracking_mode', 24);
            $table->string('load_convention', 32)->nullable();
            $table->string('equipment_type', 32);
            $table->unsignedTinyInteger('planned_sets')->nullable();
            $table->unsignedSmallInteger('planned_reps_min')->nullable();
            $table->unsignedSmallInteger('planned_reps_max')->nullable();
            $table->unsignedSmallInteger('planned_duration_seconds')->nullable();
            $table->decimal('planned_load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->text('prescription_notes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['workout_session_id', 'position']);
            $table->index(['workout_session_id', 'exercise_id'], 'workout_session_exercises_session_catalog_index');
        });

        Schema::create('workout_sets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workout_session_exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('set_type', 12)->default('working');
            $table->string('status', 12)->default('pending');
            $table->decimal('load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['workout_session_exercise_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sets');
        Schema::dropIfExists('workout_session_exercises');
        Schema::dropIfExists('workout_sessions');
    }
};
