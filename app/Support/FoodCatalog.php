<?php

namespace App\Support;

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** @phpstan-type SelectedSource array{food_id: int, food_version: string, serving_id: ?int, serving_version: ?string} */
final class FoodCatalog
{
    public const CATEGORIES = [
        'grains_starches' => 'Grains and starches',
        'meat_poultry' => 'Meat and poultry',
        'fish_seafood' => 'Fish and seafood',
        'eggs' => 'Eggs',
        'dairy' => 'Dairy',
        'vegetables' => 'Vegetables',
        'fruits' => 'Fruits',
        'legumes_nuts_seeds' => 'Legumes, nuts and seeds',
        'oils_fats' => 'Oils and fats',
        'beverages' => 'Beverages',
        'snacks_sweets' => 'Snacks and sweets',
        'mixed_meals' => 'Mixed meals',
        'supplements' => 'Supplements',
        'other' => 'Other',
    ];

    public const UNITS = [
        'g' => 'Grams (g)',
        'ml' => 'Millilitres (ml)',
        'serving' => 'Declared serving',
    ];

    public const SOURCES = [
        'database' => 'Published food composition database',
        'label' => 'Product nutrition label',
        'estimate' => 'Personal estimate',
        'other' => 'Other documented source',
        'manual' => 'Catalog correction',
    ];

    public const NUTRIENTS = [
        'calories_kcal' => 'Calories',
        'protein_g' => 'Protein',
        'carbohydrates_g' => 'Carbohydrates',
        'fat_g' => 'Fat',
    ];

    public const MAX_REFERENCE = '10000';

    public const MAX_ENERGY = '99999.999';

    public const MAX_MACRONUTRIENT = '10000';

    public const DECIMAL_PATTERN = '/\A(?:[0-9]+(?:\.[0-9]{1,3})?|\.[0-9]{1,3})\z/';

    public const DECIMAL = 'regex:'.self::DECIMAL_PATTERN;

    public const ACTIVE_SOURCES = [
        'all' => 'All active foods', 'shared' => 'Shared foods', 'personal' => 'My active foods',
    ];

    public const BROWSE_COLUMNS = [
        'id', 'user_id', 'name', 'name_km', 'brand', 'category', 'reference_amount', 'reference_unit', 'reference_label',
        'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'is_estimated', 'archived_at', 'image_path',
    ];

    /**
     * @param  array{search: string, category: string, source: string}  $filters
     * @return Builder<Food>
     */
    public static function browse(User $user, array $filters, string $locale): Builder
    {
        $query = Food::query()->readableBy($user);
        match ($filters['source']) {
            'shared' => $query->whereNull('user_id')->whereNull('archived_at'),
            'personal' => $query->where('user_id', $user->id)->whereNull('archived_at'),
            'archived' => $query->where('user_id', $user->id)->whereNotNull('archived_at'),
            default => $query->whereNull('archived_at'),
        };

        if ($filters['search'] !== '') {
            $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $names) => $names->whereRaw("name LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("name_km LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("brand LIKE ? ESCAPE '!'", [$needle]));
        }
        if ($filters['category'] !== '') {
            $query->where('category', $filters['category']);
        }

        if ($locale === 'km') {
            $query->orderByRaw("COALESCE(NULLIF(name_km, ''), name)");
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id');
    }

    public static function format(string $value): string
    {
        return (string) BigDecimal::of($value)->strippedOfTrailingZeros();
    }

    /** @return list<string> */
    public static function quantityRules(): array
    {
        return ['bail', 'required', 'string', self::DECIMAL, 'numeric', 'min:0.001', 'max:'.self::MAX_REFERENCE];
    }

    public static function activeFood(User $user, int $id, bool $lock = false): ?Food
    {
        $query = Food::query()->readableBy($user)->whereNull('archived_at');
        $food = ($lock ? $query->lockForUpdate() : $query)->find($id);
        if ($food !== null) {
            Gate::forUser($user)->authorize('view', $food);
        }

        return $food;
    }

    public static function activeServing(User $user, Food $food, int $id, bool $lock = false): ?FoodServing
    {
        $query = FoodServing::query()->readableOn($user, $food)->whereNull('archived_at');
        $serving = ($lock ? $query->lockForUpdate() : $query)->find($id);
        if ($serving === null || ! $serving->isCompatibleWith($food)) {
            return null;
        }

        Gate::forUser($user)->authorize('view', [$serving, $food]);

        return $serving;
    }

    /**
     * @param  SelectedSource  $selection
     * @return array{Food, ?FoodServing}
     */
    public static function lockReviewedSelection(User $user, array $selection): array
    {
        $food = self::activeFood($user, $selection['food_id'], lock: true);
        if ($food === null || $food->snapshot() !== $selection['food_version']) {
            throw self::staleSource();
        }

        $serving = null;
        if ($selection['serving_id'] !== null) {
            $serving = self::activeServing($user, $food, $selection['serving_id'], lock: true);
            if ($serving === null || $serving->snapshot() !== $selection['serving_version']) {
                throw self::staleSource();
            }
        }

        return [$food, $serving];
    }

    private static function staleSource(): ValidationException
    {
        return ValidationException::withMessages(['entry' => __('The food or serving changed. Review the current selection before saving.')]);
    }

    public static function quantityLabel(string $value, string $unit): string
    {
        $amount = self::format($value);
        $label = match ($unit) {
            'serving' => $amount === '1' ? __('serving') : __('servings'),
            'portion' => $amount === '1' ? __('portion') : __('portions'),
            default => __($unit),
        };

        return $amount.' '.$label;
    }
}
