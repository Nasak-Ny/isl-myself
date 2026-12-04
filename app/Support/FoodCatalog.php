<?php

namespace App\Support;

use Brick\Math\BigDecimal;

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

    public static function format(string $value): string
    {
        return (string) BigDecimal::of($value)->strippedOfTrailingZeros();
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
