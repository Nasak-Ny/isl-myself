<?php

namespace Database\Factories;

use App\Models\Supplement;
use App\Models\SupplementScheduleWindow;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SupplementScheduleWindow> */
class SupplementScheduleWindowFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplement_id' => Supplement::factory(), 'slot_key' => (string) Str::uuid(), 'label' => 'Morning',
            'supplement_name' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->name,
            'amount' => '1.000', 'unit' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->unit,
            'starts_on' => fn (array $attributes): string => Supplement::query()->whereKey($attributes['supplement_id'])->firstOrFail()->localDate()->toDateString(),
        ];
    }
}
