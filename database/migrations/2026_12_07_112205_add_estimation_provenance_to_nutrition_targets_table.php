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
        Schema::table('nutrition_targets', function (Blueprint $table): void {
            $table->string('source_type', 16)->default('manual');
            $table->json('estimation_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nutrition_targets', function (Blueprint $table): void {
            $table->dropColumn(['source_type', 'estimation_snapshot']);
        });
    }
};
