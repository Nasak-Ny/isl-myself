<?php

namespace App\Support;

use App\Models\FoodDiaryEntry;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Str;

final class FoodHistory
{
    public const FILTERS = ['search' => '', 'from' => '', 'to' => '', 'meal' => '', 'category' => '', 'estimate' => ''];

    public const ESTIMATES = ['estimated' => 'Estimated', 'not_estimated' => 'Not marked estimated'];

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, FoodDiaryEntry>
     */
    public static function entries(User $owner, array $filters): LengthAwarePaginator
    {
        $query = $owner->foodDiaryEntries()->getQuery()->withSharedImage();
        if ($filters['search'] !== '') {
            $pattern = '%'.strtr(Str::lower($filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $sqlite = $query->getQuery()->getGrammar() instanceof SQLiteGrammar;
            $query->where(function (Builder $names) use ($pattern, $sqlite): void {
                foreach (['name', 'name_km', 'brand'] as $field) {
                    $path = '$.'.$field;
                    if ($sqlite) {
                        $names->orWhereRaw("LOWER(JSON_EXTRACT(food_snapshot, ?)) LIKE ? ESCAPE '!'", [$path, $pattern]);
                    } else {
                        $names->orWhereRaw(
                            "JSON_TYPE(JSON_EXTRACT(food_snapshot, ?)) = 'STRING' AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(food_snapshot, ?))) LIKE ? ESCAPE '!'",
                            [$path, $path, $pattern],
                        );
                    }
                }
            });
        }
        if ($filters['from'] !== '') {
            $query->where('diary_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->where('diary_date', '<=', $filters['to']);
        }
        if ($filters['meal'] !== '') {
            $query->where('meal_type', $filters['meal']);
        }
        if ($filters['category'] !== '') {
            $query->where('food_snapshot->category', $filters['category']);
        }
        if ($filters['estimate'] !== '') {
            $query->where('is_estimated', $filters['estimate'] === 'estimated');
        }

        return $query->latest('diary_date')->latest('id')->paginate(15);
    }
}
