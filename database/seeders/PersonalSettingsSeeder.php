<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;

class PersonalSettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isLocal()) {
            User::factory()
                ->has(UserProfile::factory(), 'profile')
                ->has(UserPreference::factory(), 'preferences')
                ->create();
        }
    }
}
