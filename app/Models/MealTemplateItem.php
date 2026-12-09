<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealTemplateItem extends SavedFoodPortion
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meal_template_id' => 'integer', ...parent::casts()];
    }

    /** @return BelongsTo<MealTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MealTemplate::class, 'meal_template_id');
    }
}
