<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeIngredient extends SavedFoodPortion
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recipe_id' => 'integer', ...parent::casts()];
    }

    /** @return BelongsTo<Recipe, $this> */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
