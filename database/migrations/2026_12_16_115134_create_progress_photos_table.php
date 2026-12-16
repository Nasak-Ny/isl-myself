<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('photo_date');
            $table->enum('angle', ['front', 'side', 'back', 'other']);
            $table->text('notes')->nullable();
            $table->char('storage_key', 32)->unique();
            $table->unsignedSmallInteger('image_width');
            $table->unsignedSmallInteger('image_height');
            $table->unsignedInteger('image_bytes');
            $table->unsignedSmallInteger('thumbnail_width');
            $table->unsignedSmallInteger('thumbnail_height');
            $table->unsignedInteger('thumbnail_bytes');
            $table->unsignedInteger('revision')->default(0);
            $table->uuid('submission_token');
            $table->char('submission_hash', 64);
            $table->timestamps();

            $table->unique(['user_id', 'submission_token']);
            $table->index(['user_id', 'photo_date', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_photos');
    }
};
