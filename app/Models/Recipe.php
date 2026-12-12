<?php

namespace App\Models;

use Database\Factories\RecipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $serving_yield */
#[Fillable(['name', 'serving_yield', 'is_yield_estimated'])]
class Recipe extends Model
{
    /** @use HasFactory<RecipeFactory> */
    use HasFactory;

    public const MAX_INGREDIENTS = 50;

    protected $attributes = ['revision' => 1, 'is_yield_estimated' => false];

    protected $hidden = ['creation_token', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'serving_yield' => 'decimal:3', 'is_yield_estimated' => 'boolean',
            'revision' => 'integer', 'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<RecipeIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class)->orderBy('position');
    }

    /** @param Builder<Recipe> $query */
    #[Scope]
    protected function withIngredientSources(Builder $query, User $owner): void
    {
        $query->with([
            'ingredients.food' => fn ($foods) => $foods->readableBy($owner),
            'ingredients.serving' => fn ($servings) => $servings->where(
                fn ($scope) => $scope->whereNull('user_id')->orWhere('user_id', $owner->id),
            ),
        ]);
    }
}
