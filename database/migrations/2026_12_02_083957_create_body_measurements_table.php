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
        Schema::create('body_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('measurement_date');
            foreach ([
                'weight_kg', 'waist_cm', 'body_fat_percentage', 'neck_cm', 'chest_cm', 'hip_cm',
                'left_upper_arm_cm', 'right_upper_arm_cm', 'left_thigh_cm', 'right_thigh_cm',
                'left_calf_cm', 'right_calf_cm',
            ] as $column) {
                $table->decimal($column, 5, 2)->nullable();
            }
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'measurement_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('body_measurements');
    }
};
