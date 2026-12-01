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
        Schema::create('fitness_goal_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->string('comparison', 16);
            $table->decimal('target_value', 5, 2);
            $table->decimal('target_upper_value', 5, 2)->nullable();
            $table->date('effective_from');
            $table->timestamp('created_at');
            $table->index(['goal_id', 'effective_from', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fitness_goal_targets');
    }
};
