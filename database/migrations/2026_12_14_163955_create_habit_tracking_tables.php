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
        Schema::create('habits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('creation_token');
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('category', 60)->nullable();
            $table->string('timezone', 64);
            $table->enum('status', ['active', 'paused', 'archived'])->default('active');
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'status', 'name', 'id']);
        });

        Schema::create('habit_schedule_windows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('habit_id')->constrained()->cascadeOnDelete();
            $table->enum('mode', ['daily', 'weekdays', 'weekly_target']);
            $table->json('weekdays')->nullable();
            $table->unsignedTinyInteger('weekly_target')->nullable();
            $table->boolean('paused')->default(false);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->index(['habit_id', 'starts_at', 'id']);
        });

        Schema::create('habit_completions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('habit_id')->constrained()->cascadeOnDelete();
            $table->date('local_date');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['habit_id', 'local_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('habit_completions');
        Schema::dropIfExists('habit_schedule_windows');
        Schema::dropIfExists('habits');
    }
};
