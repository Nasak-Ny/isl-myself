<?php

namespace App\Models;

use Database\Factories\MealTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class MealTemplate extends Model
{
    /** @use HasFactory<MealTemplateFactory> */
    use HasFactory;

    public const MAX_ITEMS = 50;

    protected $attributes = ['revision' => 1];

    protected $hidden = ['creation_token', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'revision' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MealTemplateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MealTemplateItem::class)->orderBy('position');
    }

    /** @param Builder<MealTemplate> $query */
    #[Scope]
    protected function withItemSources(Builder $query, User $owner): void
    {
        $query->with([
            'items.food' => fn ($foods) => $foods->readableBy($owner),
            'items.serving' => fn ($servings) => $servings->where(
                fn ($scope) => $scope->whereNull('user_id')->orWhere('user_id', $owner->id),
            ),
        ]);
    }
}
