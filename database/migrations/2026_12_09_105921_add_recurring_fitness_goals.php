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
        Schema::table('goals', function (Blueprint $table) {
            $table->string('recurrence_timezone', 64)->nullable();
        });

        Schema::create('goal_schedule_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 16);
            $table->boolean('paused');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->index(['goal_id', 'starts_at', 'id']);
        });

        Schema::create('goal_period_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('revision');
            $table->unique(['goal_id', 'period_start']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goal_period_completions');
        Schema::dropIfExists('goal_schedule_windows');

        Schema::table('goals', function (Blueprint $table) {
            $table->dropColumn('recurrence_timezone');
        });
    }
};
