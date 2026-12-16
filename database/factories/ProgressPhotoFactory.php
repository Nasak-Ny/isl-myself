<?php

namespace Database\Factories;

use App\Models\ProgressPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProgressPhoto> */
final class ProgressPhotoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'photo_date' => now()->toDateString(),
            'angle' => 'front',
            'notes' => null,
            'storage_key' => bin2hex(random_bytes(16)),
            'image_width' => 768, 'image_height' => 1024, 'image_bytes' => 10000,
            'thumbnail_width' => 360, 'thumbnail_height' => 480, 'thumbnail_bytes' => 2000,
            'submission_token' => (string) Str::uuid(),
            'submission_hash' => hash('sha256', Str::random(32)),
        ];
    }
}
