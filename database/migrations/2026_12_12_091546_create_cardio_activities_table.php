<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cardio_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('activity_type', 20);
            $table->date('activity_date');
            $table->unsignedInteger('duration_seconds');
            $table->unsignedInteger('distance_metres')->nullable();
            $table->unsignedInteger('activity_count')->nullable();
            $table->unsignedTinyInteger('intensity')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('creation_token');
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'activity_date', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cardio_activities');
    }
};
