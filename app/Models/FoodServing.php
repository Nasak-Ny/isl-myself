<?php

namespace App\Models;

use Database\Factories\FoodServingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property string $equivalent_amount
 * @property string $reference_amount
 * @property string|null $measure_amount
 */
#[Fillable(['name', 'name_km', 'equivalent_amount', 'measure_amount', 'measure_unit', 'source_reference', 'is_estimated'])]
class FoodServing extends Model
{
    /** @use HasFactory<FoodServingFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'food_id' => 'integer',
            'user_id' => 'integer',
            'equivalent_amount' => 'decimal:3',
            'reference_amount' => 'decimal:3',
            'measure_amount' => 'decimal:3',
            'is_estimated' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Food, $this> */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<FoodServing> $query */
    #[Scope]
    protected function readableOn(Builder $query, User $user, Food $food): void
    {
        $query->where('food_id', $food->id)->where(function (Builder $scope) use ($user, $food): void {
            $scope->where('user_id', $user->id);
            if ($food->isShared()) {
                $scope->orWhere(fn (Builder $shared) => $shared->whereNull('user_id')->whereNull('archived_at'));
            }
        });
    }

    public static function nameKey(string $name): string
    {
        return hash('sha256', Str::lower(Str::squish($name)));
    }

    /** @return list<string> */
    public static function measureUnits(string $referenceUnit): array
    {
        return match ($referenceUnit) {
            'g' => ['ml'],
            'ml' => ['g'],
            'serving' => ['g', 'ml'],
            default => [],
        };
    }

    public function displayName(string $locale): string
    {
        return $locale === 'km' && filled($this->name_km) ? $this->name_km : $this->name;
    }

    public function isCompatibleWith(Food $food): bool
    {
        $basis = $food->referenceBasis();

        return $this->food_id === $food->id
            && $this->reference_unit === $basis['reference_unit']
            && ($this->reference_unit !== 'serving' || $this->referenceBasis() === $basis);
    }

    /** @return array{reference_amount: string, reference_unit: string, reference_label: ?string} */
    public function referenceBasis(): array
    {
        return [
            'reference_amount' => $this->reference_amount,
            'reference_unit' => $this->reference_unit,
            'reference_label' => $this->reference_label,
        ];
    }

    public function snapshot(): string
    {
        $attributes = $this->getRawOriginal();
        ksort($attributes);

        return hash('sha256', serialize($attributes));
    }
}
