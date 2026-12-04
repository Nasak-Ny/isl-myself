<?php

namespace Database\Seeders;

use App\Models\Food;
use App\Models\FoodServing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FoodServingSeeder extends Seeder
{
    /** USDA FoodData Central SR Legacy, April 2018. Portion ID => FDC food ID, label, grams for one portion. */
    private const PORTIONS = [
        92500 => [173424, 'Large egg', '50'],
        95176 => [174924, 'Thin slice', '20'],
        95173 => [174924, 'Large slice', '30'],
        91108 => [172688, 'Slice', '32'],
        93515 => [173944, 'Medium banana', '118'],
        85462 => [169757, 'USDA cup', '158'],
        85378 => [169704, 'USDA cup', '202'],
        85651 => [169910, 'USDA cup of pieces', '165'],
        94032 => [174257, 'USDA cup', '202'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::PORTIONS as $portionId => [$foodId, $name, $grams]) {
                $attribution = 'USDA FoodData Central, SR Legacy (April 2018), FDC ID '.$foodId;
                $food = Food::query()->whereNull('user_id')->whereNull('archived_at')->where('catalog_key', 'usda-sr-'.$foodId)
                    ->where('source_reference', $attribution)->where('reference_unit', 'g')->where('reference_amount', 100)
                    ->lockForUpdate()->first();
                if ($food === null) {
                    continue;
                }

                $key = 'usda-sr-portion-'.$portionId;
                $nameKey = FoodServing::nameKey($name);
                if (FoodServing::query()->where('catalog_key', $key)->exists()
                    || $food->servings()->whereNull('user_id')->whereNull('archived_at')->where('name_key', $nameKey)->exists()) {
                    continue;
                }
                $food->servings()->forceCreate([
                    'catalog_key' => $key, 'name' => $name, 'name_key' => $nameKey,
                    'equivalent_amount' => $grams, ...$food->referenceBasis(),
                    'source_reference' => $attribution.', portion ID '.$portionId, 'is_estimated' => true,
                ]);
            }
        }, attempts: 3);
    }
}
