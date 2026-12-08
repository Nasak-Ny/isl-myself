<?php

namespace App\Support;

use App\Models\AdminAuditLog;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use Illuminate\Database\Eloquent\Builder;

enum SharedCatalog: string
{
    case Exercise = 'exercises';
    case Food = 'foods';
    case Serving = 'servings';

    public function label(): string
    {
        return match ($this) {
            self::Exercise => __('Shared exercises'),
            self::Food => __('Shared foods'),
            self::Serving => __('Shared servings'),
        };
    }

    public function navigationLabel(): string
    {
        return match ($this) {
            self::Exercise => __('Exercises'),
            self::Food => __('Foods'),
            self::Serving => __('Servings'),
        };
    }

    public function routeName(): string
    {
        return 'admin.'.$this->value.'.index';
    }

    public function subject(): string
    {
        return match ($this) {
            self::Exercise => 'exercise',
            self::Food => 'food',
            self::Serving => 'food_serving',
        };
    }

    /** @return Builder<Exercise>|Builder<Food>|Builder<FoodServing> */
    public function query(): Builder
    {
        return match ($this) {
            self::Exercise => Exercise::query()->whereNull('user_id'),
            self::Food => self::foods(),
            self::Serving => FoodServing::query()->whereNull('user_id')
                ->whereHas('food', fn (Builder $food) => $food->whereNull('user_id')),
        };
    }

    /** @return Builder<Food> */
    public static function foods(): Builder
    {
        return Food::query()->whereNull('user_id');
    }

    /** @return array<string, array<string, string>> */
    public function filters(): array
    {
        $filters = match ($this) {
            self::Exercise => [
                'equipment_type' => ExerciseClassification::EQUIPMENT,
                'muscle' => ExerciseClassification::MUSCLES,
                'tracking_mode' => ExerciseClassification::TRACKING,
            ],
            self::Food => [
                'category' => FoodCatalog::CATEGORIES,
                'source_type' => FoodCatalog::SOURCES,
                'estimated' => ['yes' => 'Estimated', 'no' => 'Not estimated'],
            ],
            self::Serving => [],
        };

        return [...$filters, 'status' => ['active' => 'Active', 'archived' => 'Archived']];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<'name'|'name_km'|'brand'>  $columns
     */
    public static function search(Builder $query, string $term, array $columns): void
    {
        if ($term === '') {
            return;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $query->where(function (Builder $names) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $condition = match ($column) {
                    'name' => "name LIKE ? ESCAPE '!'",
                    'name_km' => "name_km LIKE ? ESCAPE '!'",
                    'brand' => "brand LIKE ? ESCAPE '!'",
                };
                $names->orWhereRaw($condition, [$pattern]);
            }
        });
    }

    public function audit(string $operation): AdminAuditAction
    {
        return AdminAuditAction::from('shared_'.$this->subject().'_'.$operation);
    }

    public function snapshot(Exercise|Food|FoodServing $record, bool $locked = false): string
    {
        $revision = AdminAuditLog::query()->where('subject_type', $this->subject())
            ->where('subject_id', $record->id)->latest('id');

        // Use a current read after the catalog row lock, even under repeatable-read isolation.
        if ($locked) {
            $revision->sharedLock();
        }

        return hash('sha256', serialize([$record->snapshot(), $revision->value('id')]));
    }
}
