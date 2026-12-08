<?php

namespace Database\Seeders;

use App\Models\Food;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FoodCatalogSeeder extends Seeder
{
    private const KEY_PREFIX = 'usda-sr-';

    /** USDA FoodData Central SR Legacy, April 2018. FDC ID => name, category, kcal, protein, carbs, fat per 100 g. */
    private const FOODS = [
        169757 => ['White long-grain rice, cooked without salt', 'grains_starches', '130', '2.69', '28.17', '0.28'],
        169756 => ['White long-grain rice, raw', 'grains_starches', '365', '7.13', '79.95', '0.66'],
        169704 => ['Brown long-grain rice, cooked', 'grains_starches', '123', '2.74', '25.58', '0.97'],
        173424 => ['Whole egg, hard-boiled', 'eggs', '155', '12.58', '1.12', '10.61'],
        171477 => ['Chicken breast meat, roasted', 'meat_poultry', '165', '31.02', '0', '3.57'],
        168250 => ['Lean pork tenderloin, roasted', 'meat_poultry', '143', '26.17', '0', '3.51'],
        175177 => ['Tilapia, cooked with dry heat', 'fish_seafood', '128', '26.15', '0', '2.65'],
        171986 => ['Light tuna, canned in water, drained, no added salt', 'fish_seafood', '116', '25.51', '0', '0.82'],
        171971 => ['Shrimp, cooked with moist heat', 'fish_seafood', '119', '22.78', '1.52', '1.7'],
        174924 => ['White bread, commercial', 'grains_starches', '266', '8.85', '49.42', '3.33'],
        172688 => ['Whole-wheat bread, commercial', 'grains_starches', '252', '12.45', '42.71', '3.5'],
        171265 => ['Whole milk, 3.25% fat, vitamin D added', 'dairy', '61', '3.15', '4.8', '3.25'],
        171284 => ['Plain whole-milk yogurt', 'dairy', '61', '3.47', '4.66', '3.25'],
        173944 => ['Banana, raw', 'fruits', '89', '1.09', '22.84', '0.33'],
        169910 => ['Mango, raw', 'fruits', '60', '0.82', '14.98', '0.38'],
        169926 => ['Papaya, raw', 'fruits', '43', '0.47', '10.82', '0.26'],
        169124 => ['Pineapple, raw', 'fruits', '50', '0.54', '13.12', '0.12'],
        167765 => ['Watermelon, raw', 'fruits', '30', '0.61', '7.55', '0.15'],
        168409 => ['Cucumber with peel, raw', 'vegetables', '15', '0.65', '3.63', '0.11'],
        169975 => ['Cabbage, raw', 'vegetables', '25', '1.28', '5.8', '0.1'],
        170393 => ['Carrot, raw', 'vegetables', '41', '0.93', '9.58', '0.24'],
        170457 => ['Red ripe tomato, raw', 'vegetables', '18', '0.88', '3.89', '0.2'],
        168484 => ['Sweet potato, boiled without skin', 'grains_starches', '76', '1.37', '17.72', '0.14'],
        174257 => ['Mung beans, boiled without salt', 'legumes_nuts_seeds', '105', '7.02', '19.15', '0.38'],
        172475 => ['Firm tofu with calcium sulfate, raw', 'legumes_nuts_seeds', '144', '17.27', '2.78', '8.72'],
        170162 => ['Cashews, raw', 'legumes_nuts_seeds', '553', '18.22', '30.19', '43.85'],
        171411 => ['Soybean oil', 'oils_fats', '884', '0', '0', '100'],
        171412 => ['Coconut oil', 'oils_fats', '892', '0', '0', '99.06'],
    ];

    /** @return list<string> */
    public static function catalogKeys(): array
    {
        return array_map(static fn (int $id): string => self::KEY_PREFIX.$id, array_keys(self::FOODS));
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::FOODS as $id => [$name, $category, $calories, $protein, $carbohydrates, $fat]) {
                $key = self::KEY_PREFIX.$id;
                $food = Food::query()->whereNull('user_id')->where('catalog_key', $key)->first() ?? new Food;
                if ($food->exists) {
                    continue;
                }
                $food->forceFill([
                    'catalog_key' => $key,
                    'name' => $name,
                    'category' => $category,
                    'reference_amount' => '100',
                    'reference_unit' => 'g',
                    'calories_kcal' => $calories,
                    'protein_g' => $protein,
                    'carbohydrates_g' => $carbohydrates,
                    'fat_g' => $fat,
                    'source_type' => 'database',
                    'source_reference' => 'USDA FoodData Central, SR Legacy (April 2018), FDC ID '.$id,
                    'is_estimated' => true,
                ])->save();
            }
        }, attempts: 3);
    }
}
