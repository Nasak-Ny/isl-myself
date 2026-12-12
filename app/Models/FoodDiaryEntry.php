<?php

namespace App\Models;

use App\Support\FoodNutritionCalculator;
use App\Support\RecipeNutrition;
use Carbon\CarbonImmutable;
use Database\Factories\FoodDiaryEntryFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @phpstan-import-type FoodSnapshot from FoodNutritionCalculator
 * @phpstan-import-type Portion from FoodNutritionCalculator
 * @phpstan-import-type RecipeSnapshot from RecipeNutrition
 *
 * @property FoodSnapshot|null $food_snapshot
 * @property Portion|null $serving_snapshot
 * @property RecipeSnapshot|null $recipe_snapshot
 * @property array<string, bool>|null $incomplete_nutrients
 * @property CarbonImmutable $diary_date
 * @property string $quantity
 * @property string|null $equivalent_amount
 */
class FoodDiaryEntry extends Model
{
    /** @use HasFactory<FoodDiaryEntryFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const FOOD = 'food';

    public const RECIPE = 'recipe';

    public const MEALS = [
        'breakfast' => 'Breakfast',
        'lunch' => 'Lunch',
        'dinner' => 'Dinner',
        'snacks' => 'Snacks',
    ];

    protected $attributes = ['revision' => 0, 'entry_type' => self::FOOD];

    protected $hidden = ['creation_token', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'diary_date' => 'immutable_date:Y-m-d',
            'food_snapshot' => 'array',
            'serving_snapshot' => 'array',
            'recipe_snapshot' => 'array',
            'incomplete_nutrients' => 'array',
            'quantity' => 'decimal:3',
            'equivalent_amount' => 'decimal:6',
            'calories_kcal' => 'decimal:3',
            'protein_g' => 'decimal:3',
            'carbohydrates_g' => 'decimal:3',
            'fat_g' => 'decimal:3',
            'is_estimated' => 'boolean',
            'revision' => 'integer',
        ];
    }

    protected function setDiaryDateAttribute(DateTimeInterface|string $date): void
    {
        $this->attributes['diary_date'] = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    /**
     * Restore the column scale for numeric SQLite reads before PHP's default float-to-string conversion can shorten them.
     *
     * @param  float|string  $value
     * @param  int  $decimals
     */
    protected function asDecimal(mixed $value, mixed $decimals): string
    {
        return is_float($value) && is_finite($value)
            ? number_format($value, $decimals, '.', '')
            : parent::asDecimal($value, $decimals);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Food, $this> */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /** @return BelongsTo<FoodServing, $this> */
    public function foodServing(): BelongsTo
    {
        return $this->belongsTo(FoodServing::class);
    }

    /** @return BelongsTo<Recipe, $this> */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function isRecipe(): bool
    {
        return $this->entry_type === self::RECIPE;
    }

    /** @param  Builder<FoodDiaryEntry>  $query */
    #[Scope]
    protected function withSharedImage(Builder $query): void
    {
        $query->with(['food' => fn ($foods) => $foods->whereNull('user_id')->whereNull('archived_at')]);
    }

    public function displayName(string $locale): string
    {
        $name = $this->recipe_snapshot['name'] ?? $this->food_snapshot['name'] ?? '';

        return $locale === 'km' && filled($this->food_snapshot['name_km'] ?? null)
            ? $this->food_snapshot['name_km'] : $name;
    }

    public function snapshot(): string
    {
        return hash('sha256', serialize($this->only([
            'revision', 'diary_date', 'quantity', 'meal_type', 'notes', 'entry_type', 'food_snapshot', 'serving_snapshot', 'recipe_snapshot',
        ])));
    }
}
