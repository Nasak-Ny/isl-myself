<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('recovery_date');
            $table->unsignedInteger('sleep_duration_seconds')->nullable();
            $table->unsignedTinyInteger('sleep_quality')->nullable();
            $table->unsignedTinyInteger('energy')->nullable();
            $table->unsignedTinyInteger('muscle_soreness')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'recovery_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_entries');
    }
};
