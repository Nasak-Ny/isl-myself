<?php

namespace Database\Seeders;

use App\Models\UserFeaturePreference;
use Illuminate\Database\Seeder;

class UserFeaturePreferenceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isLocal()) {
            UserFeaturePreference::factory()->create();
        }
    }
}
