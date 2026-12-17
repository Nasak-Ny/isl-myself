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
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('deletion_identity')->nullable();
        });

        Schema::create('account_data_deletions', function (Blueprint $table): void {
            $table->id();
            $table->enum('kind', ['account', 'progress_photo']);
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('reference', 64);
            $table->timestamp('deleted_at');
            $table->unique(['kind', 'reference']);
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_data_deletions');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('deletion_identity');
        });
    }
};
