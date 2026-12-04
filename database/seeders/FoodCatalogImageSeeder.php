<?php

namespace Database\Seeders;

use App\Models\Food;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class FoodCatalogImageSeeder extends Seeder
{
    public function run(): void
    {
        $disk = Storage::disk('public');

        foreach (FoodCatalogSeeder::catalogKeys() as $key) {
            $path = "foods/{$key}.png";
            $this->install($disk, $path);

            Food::query()->whereNull('user_id')->where('catalog_key', $key)->whereNull('image_path')
                ->toBase()->update(['image_path' => $path]);
        }
    }

    private function install(Filesystem $disk, string $path): void
    {
        $destination = $disk->path($path);
        if (is_file($destination)) {
            return;
        }

        $contents = File::get(database_path('seeders/assets/'.$path));
        $disk->makeDirectory('foods');
        $target = @fopen($destination, 'xb');
        if ($target === false) {
            if (is_file($destination)) {
                return;
            }

            throw new RuntimeException("Could not create {$path} on the public disk.");
        }

        try {
            if (fwrite($target, $contents) === strlen($contents)) {
                return;
            }
        } finally {
            fclose($target);
        }

        $disk->delete($path);

        throw new RuntimeException("Could not write {$path} to the public disk.");
    }
}
