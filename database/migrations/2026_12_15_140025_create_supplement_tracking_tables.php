<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('creation_token');
            $table->string('name', 120);
            $table->decimal('default_amount', 10, 3);
            $table->string('unit', 8);
            $table->boolean('unit_locked')->default(false);
            $table->string('timezone', 64);
            $table->boolean('schedule_paused')->default(false);
            $table->date('schedule_status_on')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'creation_token']);
            $table->index(['user_id', 'archived_at', 'name', 'id']);
        });

        Schema::create('supplement_schedule_windows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplement_id')->constrained()->cascadeOnDelete();
            $table->uuid('slot_key');
            $table->string('label', 80);
            $table->json('weekdays')->nullable();
            $table->string('supplement_name', 120);
            $table->decimal('amount', 10, 3);
            $table->string('unit', 8);
            $table->boolean('paused')->default(false);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('archive_revision')->nullable();
            $table->unique(['supplement_id', 'slot_key', 'starts_on'], 'supplement_slot_versions_unique');
            $table->unique(['supplement_id', 'id', 'slot_key'], 'supplement_window_identity_unique');
            $table->index(['supplement_id', 'ends_on', 'starts_on'], 'supplement_window_dates_index');
        });

        Schema::create('supplement_intakes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplement_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('schedule_window_id')->nullable();
            $table->uuid('slot_key')->nullable();
            $table->uuid('creation_token');
            $table->date('local_date');
            $table->string('supplement_name', 120);
            $table->decimal('amount', 10, 3)->nullable();
            $table->string('unit', 8);
            $table->timestamp('recorded_at')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['supplement_id', 'slot_key', 'local_date'], 'supplement_planned_intake_unique');
            $table->unique(['supplement_id', 'creation_token'], 'supplement_intake_retries_unique');
            $table->index(['supplement_id', 'local_date'], 'supplement_intake_dates_index');
            $table->foreign(['supplement_id', 'schedule_window_id', 'slot_key'], 'supplement_intake_window_fk')
                ->references(['supplement_id', 'id', 'slot_key'])->on('supplement_schedule_windows')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplement_intakes');
        Schema::dropIfExists('supplement_schedule_windows');
        Schema::dropIfExists('supplements');
    }
};
