<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_photo_file_tasks', function (Blueprint $table): void {
            $table->id();
            $table->char('storage_key', 32)->unique();
            $table->enum('kind', ['staging', 'purge']);
            $table->timestamp('available_at');
            $table->unsignedInteger('attempts')->default(0);
            $table->index(['available_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_photo_file_tasks');
    }
};
