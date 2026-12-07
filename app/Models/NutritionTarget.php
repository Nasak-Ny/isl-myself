<?php

namespace App\Models;

use App\Support\FoodCatalog;
use App\Support\NutritionTargetEstimator;
use Carbon\CarbonImmutable;
use Database\Factories\NutritionTargetFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CarbonImmutable $effective_from
 * @property string|null $calories_kcal
 * @property string|null $protein_g
 * @property string|null $carbohydrates_g
 * @property string|null $fat_g
 * @property string $source_type
 * @property Snapshot|null $estimation_snapshot
 *
 * @phpstan-import-type Snapshot from NutritionTargetEstimator
 */
class NutritionTarget extends Model
{
    /** @use HasFactory<NutritionTargetFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const EARLIEST_DATE = '1000-01-01';

    public const MIN_AMOUNT = '0.001';

    public const MAX_AMOUNT = '10000';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_ESTIMATED = 'estimated';

    protected $hidden = ['creation_token', 'estimation_snapshot'];

    protected static function booted(): void
    {
        $immutable = static fn (): never => throw new LogicException('Nutrition target revisions are immutable.');
        static::updating($immutable);
        static::deleting($immutable);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date:Y-m-d', 'estimation_snapshot' => 'array']
            + array_fill_keys(array_keys(FoodCatalog::NUTRIENTS), 'decimal:3');
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function effectiveFrom(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<NutritionTarget>  $query */
    #[Scope]
    protected function effectiveOn(Builder $query, string $date): void
    {
        $query->where('effective_from', '<=', $date)->latest('effective_from')->latest('id');
    }

    public static function latestRevisionIdFor(User $owner): ?int
    {
        return $owner->nutritionTargets()->latest('id')->first(['id'])?->id;
    }

    /** @return list<string> */
    public static function dateRules(string $today): array
    {
        return ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST_DATE, 'before_or_equal:'.$today];
    }

    /** @return array<string, ?string> */
    public function values(): array
    {
        return $this->only(array_keys(FoodCatalog::NUTRIENTS));
    }

    public function isStopped(): bool
    {
        return array_filter($this->values(), fn (?string $value): bool => $value !== null) === [];
    }

    public function isEstimated(): bool
    {
        return $this->source_type === self::SOURCE_ESTIMATED;
    }
}
