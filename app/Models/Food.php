<?php

namespace App\Models;

use App\Support\FoodCatalog;
use Database\Factories\FoodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $reference_amount
 * @property string|null $calories_kcal
 * @property string|null $protein_g
 * @property string|null $carbohydrates_g
 * @property string|null $fat_g
 * @property array{type: string, reference: ?string, nutrition: array<string, ?string>}|null $source_snapshot
 */
#[Fillable([
    'name', 'name_km', 'brand', 'category', 'description', 'reference_amount', 'reference_unit',
    'reference_label', 'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'source_type',
    'source_reference', 'is_estimated',
])]
class Food extends Model
{
    /** @use HasFactory<FoodFactory> */
    use HasFactory;

    protected $table = 'foods';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'reference_amount' => 'decimal:3',
            'calories_kcal' => 'decimal:3',
            'protein_g' => 'decimal:3',
            'carbohydrates_g' => 'decimal:3',
            'fat_g' => 'decimal:3',
            'is_estimated' => 'boolean',
            'source_snapshot' => 'array',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<FoodServing, $this> */
    public function servings(): HasMany
    {
        return $this->hasMany(FoodServing::class);
    }

    /** @param Builder<Food> $query */
    #[Scope]
    protected function readableBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where(fn (Builder $shared) => $shared->whereNull('user_id')->whereNull('archived_at'))
            ->orWhere('user_id', $user->id));
    }

    public function isShared(): bool
    {
        return $this->user_id === null;
    }

    public function displayName(string $locale): string
    {
        return $locale === 'km' && filled($this->name_km) ? $this->name_km : $this->name;
    }

    public function illustrationPath(): ?string
    {
        $path = $this->image_path;
        if (! $this->isShared() || $path === null || ! preg_match('~\Afoods/[a-z0-9][a-z0-9_-]{0,149}\.png\z~', $path)) {
            return null;
        }

        return $path;
    }

    public function imageUrl(): ?string
    {
        $path = $this->illustrationPath();
        if ($path === null) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->fileExists($path) ? $disk->url($path) : null;
    }

    public function referenceQuantity(): string
    {
        return __('Per :quantity', ['quantity' => FoodCatalog::quantityLabel($this->reference_amount, $this->reference_unit)]);
    }

    /** @return array{reference_amount: string, reference_unit: string, reference_label: ?string} */
    public function referenceBasis(): array
    {
        return [
            'reference_amount' => $this->reference_amount,
            'reference_unit' => $this->reference_unit,
            'reference_label' => $this->reference_unit === 'serving' ? $this->reference_label : null,
        ];
    }

    /** @return array<string, ?string> */
    public function nutritionReference(): array
    {
        return [
            ...$this->referenceBasis(),
            'calories_kcal' => $this->calories_kcal,
            'protein_g' => $this->protein_g,
            'carbohydrates_g' => $this->carbohydrates_g,
            'fat_g' => $this->fat_g,
        ];
    }

    /** @return array{type: string, reference: ?string, nutrition: array<string, ?string>} */
    public function sourceSnapshot(): array
    {
        return $this->source_snapshot ?? [
            'type' => $this->source_type,
            'reference' => $this->source_reference,
            'nutrition' => $this->nutritionReference(),
        ];
    }

    public function hasModifiedNutrition(): bool
    {
        if ($this->source_snapshot === null) {
            return false;
        }

        $original = $this->source_snapshot['nutrition'];
        foreach ($this->nutritionReference() as $field => $value) {
            if ($original[$field] !== $value) {
                return true;
            }
        }

        return false;
    }

    public function snapshot(): string
    {
        $attributes = $this->getRawOriginal();
        ksort($attributes);

        return hash('sha256', serialize($attributes));
    }
}
