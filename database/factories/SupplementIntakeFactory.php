<?php

namespace Database\Factories;

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SupplementIntake> */
class SupplementIntakeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplement_id' => Supplement::factory(), 'creation_token' => (string) Str::uuid(),
            'supplement_name' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->name,
            'amount' => '1.000', 'unit' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->unit,
            'local_date' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->localDate()->toDateString(),
            'recorded_at' => now(), 'revision' => 1,
        ];
    }

    public function planned(SupplementScheduleWindow $window): static
    {
        return $this->state([
            'supplement_id' => $window->supplement_id, 'schedule_window_id' => $window->id, 'slot_key' => $window->slot_key,
            'supplement_name' => $window->supplement_name, 'unit' => $window->unit,
        ]);
    }
}
