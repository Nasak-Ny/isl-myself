<?php

namespace App\Models;

use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @phpstan-import-type FoodSnapshot from FoodNutritionCalculator
 * @phpstan-import-type Portion from FoodNutritionCalculator
 *
 * @property FoodSnapshot $food_snapshot
 * @property Portion|null $serving_snapshot
 * @property string $quantity
 */
class MealTemplateItem extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'meal_template_id' => 'integer', 'food_id' => 'integer', 'food_serving_id' => 'integer', 'position' => 'integer',
            'food_snapshot' => 'array', 'serving_snapshot' => 'array', 'quantity' => 'decimal:3',
            'equivalent_amount' => 'decimal:6', 'is_estimated' => 'boolean',
        ] + array_fill_keys(array_keys(FoodCatalog::NUTRIENTS), 'decimal:3');
    }

    /** @return BelongsTo<MealTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MealTemplate::class, 'meal_template_id');
    }

    /** @return BelongsTo<Food, $this> */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /** @return BelongsTo<FoodServing, $this> */
    public function serving(): BelongsTo
    {
        return $this->belongsTo(FoodServing::class, 'food_serving_id');
    }

    public function displayName(string $locale): string
    {
        return $locale === 'km' && filled($this->food_snapshot['name_km'])
            ? $this->food_snapshot['name_km'] : $this->food_snapshot['name'];
    }

    public function sourceState(): string
    {
        $food = $this->food;
        $serving = $this->serving;
        if ($food === null || $food->archived_at !== null || (($this->serving_snapshot !== null || $this->food_serving_id !== null)
                && ($serving === null || $serving->archived_at !== null || ! $serving->isCompatibleWith($food)
                    || ($serving->user_id === null && ! $food->isShared())))) {
            return 'unavailable';
        }

        return $this->food_snapshot == FoodNutritionCalculator::foodSnapshot($food)
            && ($serving === null || $this->serving_snapshot == FoodNutritionCalculator::servingSnapshot($serving))
            ? 'current' : 'changed';
    }
}
